<?php
/**
 * OROCONNECT — OCR controller (ID upload → Tesseract → parsed fields).
 *
 * Endpoint:
 *   POST /ocr/extract-id   (multipart/form-data: image, id_type)
 */

declare(strict_types=1);
require_once __DIR__ . '/../services/IdentityUploadService.php';

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/exception.php';
require_once __DIR__ . '/../services/OCRService.php';
require_once __DIR__ . '/../services/IdentityDocumentValidator.php';
require_once __DIR__ . '/../helpers/OcrLogsSchema.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/session.php';
require_once __DIR__ . '/../helpers/rate_limit.php';
require_once __DIR__ . '/../helpers/paths.php';

class OcrController
{
    private const ALLOWED_ID_TYPES = ['national_id', 'postal_id', 'drivers_license'];
    private const ALLOWED_EXT = ['jpg', 'jpeg', 'png'];
    private const MAX_BYTES = 5_000_000; // 5MB
    private const RATE_LIMIT_MAX_PER_MIN = 12; // scaffold/placeholder

    private static function requireSessionUserId(): int
    {
        $id = oroconnect_session_user_id();
        if ($id === null) {
            self::ocrJson(false, 'Unauthorized session.', [
                'full_name' => '',
                'address' => '',
                'birthdate' => '',
                'id_number' => '',
            ], '', 'low', null, 401);
        }
        return $id;
    }

    public static function extractId(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            self::ocrJson(false, 'Method not allowed', [
                'full_name' => '',
                'address' => '',
                'birthdate' => '',
                'id_number' => '',
            ], '', 'low', null, 405);
        }

        // Authenticate first
        $authenticatedUserId = self::requireSessionUserId();

        // Check if user_id is also supplied in POST/body
        if (isset($_POST['user_id']) && !is_scalar($_POST['user_id'])) {
            self::ocrJson(false, 'Invalid account scope.', ['full_name'=>'','address'=>'','birthdate'=>'','id_number'=>''], '', 'low', null, 422);
        }
        $bodyUserId = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
        // If user_id is supplied in body, it must match authenticated user
        if ($bodyUserId > 0 && $bodyUserId !== $authenticatedUserId) {
            self::ocrJson(false, 'Forbidden request scope.', [
                'full_name' => '',
                'address' => '',
                'birthdate' => '',
                'id_number' => '',
            ], '', 'low', null, 403);
        }

        // Use authenticated user_id for the rest of the flow
        $userId = $authenticatedUserId;
        self::processExtraction($userId, true);
    }

    /**
     * Guest-only registration OCR. It deliberately never accepts account ownership fields.
     */
    public static function registerExtractId(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            self::ocrJson(false, 'Method not allowed', [
                'full_name' => '',
                'address' => '',
                'birthdate' => '',
                'id_number' => '',
            ], '', 'low', null, 405);
        }

        foreach (['user_id', 'resident_id', 'role'] as $field) {
            if (array_key_exists($field, $_POST)) {
                self::ocrJson(false, 'Registration OCR does not accept account ownership fields.', [
                    'full_name' => '',
                    'address' => '',
                    'birthdate' => '',
                    'id_number' => '',
                ], '', 'low', null, 400);
            }
        }

        self::processExtraction(null, false);
    }

    private static function registrationClientKey(): string
    {
        $remoteAddress = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        return 'ip:' . hash('sha256', $remoteAddress !== '' ? $remoteAddress : 'unknown');
    }

    /**
     * @param int|null $userId Authenticated user, or null for the isolated guest registration flow.
     */
    private static function processExtraction(?int $userId, bool $retainImage): void
    {
        $start = microtime(true);
        $stored = null;
        $stage = 'input';
        try {
            $value = $_POST['id_type'] ?? null;
            if (!is_string($value) || !in_array(strtolower(trim($value)), self::ALLOWED_ID_TYPES, true)) {
                throw new IdentityUploadException('Select National ID, Postal ID or Driver\'s License.');
            }
            $idType = strtolower(trim($value));
            $file = $_FILES['image'] ?? [];
            if (!is_array($file)) throw new IdentityUploadException('Select one supported image.');
            $stage = 'inspect';
            $inspected=IdentityUploadService::inspect($file,self::MAX_BYTES);
            $stage = 'rate_limit';
            try {
                $allowed = $userId === null
                    ? oroconnect_rate_limit_allow('registration_ocr', self::registrationClientKey(), 6, 60, true, true)
                    : oroconnect_rate_limit_allow('ocr_extract_id', 'user:' . $userId, self::RATE_LIMIT_MAX_PER_MIN, 60, true, true);
            } catch (Throwable $e) {
                oroconnect_log_controller_exception($e, 'OCR:rate_limit');
                throw new IdentityUploadException('ID scanning is temporarily unavailable. Please retry later.', 503);
            }
            if (!$allowed) throw new IdentityUploadException('Too many OCR requests. Please wait and try again.', 429);
            $stage = 'decode_store';
            $stored=IdentityUploadService::store($inspected,'ids');
            $stage = 'resolve';
            $resolved=IdentityUploadService::resolve($stored->reference,'ids');
            if ($resolved===null) { throw new IdentityUploadException('Image storage unavailable.',503); }
            $dest=$resolved['path']; $relativeImagePath=$stored->reference;
        } catch (IdentityUploadException $e) {
            if ($stored !== null) $stored->discard();
            if ($e->httpStatus >= 500) oroconnect_log_controller_exception($e, 'OCR:'.$stage);
            self::ocrJson(false,$e->getMessage(),['full_name'=>'','address'=>'','birthdate'=>'','id_number'=>''],'','low',null,$e->httpStatus);
        } catch (Throwable $e) {
            if ($stored !== null) $stored->discard();
            oroconnect_log_controller_exception($e, 'OCR:'.$stage);
            self::ocrJson(false,'ID scanning could not be completed. Please retry later.',['full_name'=>'','address'=>'','birthdate'=>'','id_number'=>''],'','low',null,500);
        }
        $raw = '';
        $data = [
            'full_name' => '',
            'address' => '',
            'birthdate' => '',
            'id_number' => '',
        ];
        $confidence = 'low';
        $status = 'failed';
        $processingMs = null;

        try {
            $stage = 'tesseract';
            $raw = static::runOcr($dest);
            if ($userId !== null) {
                error_log('[OCR] Authenticated extraction completed.');
            } else {
                error_log('[OCR] registration extraction completed type=' . $idType);
            }

            if (trim($raw) === '') {
                $stored->discard();
                if ($userId !== null) {
                    self::logScan($userId, $idType, $data, 'low', $raw, self::durationMs($start), 'failed', null);
                }
                self::ocrJson(false, 'Unable to extract text. Please retake photo.', $data, '', 'low', self::durationMs($start), 422,
                    ['outcome'=>'document_unreadable', 'recognized_type'=>null, 'authenticity_verified'=>false]);
            }

            $stage = 'parse';
            $data = IdentityDocumentValidator::requireMatch($raw, $idType);
            $confidence = OCRService::calculateConfidence($data);

            $status = 'success';
            $processingMs = self::durationMs($start);
            if ($userId !== null) {
                self::logScan($userId, $idType, $data, $confidence, $raw, $processingMs, $status, $relativeImagePath);
                try {
                    require_once __DIR__ . '/../services/VerificationService.php';
                    $pdoTl = getDatabase();
                    VerificationService::logTimelineEvent(
                        $pdoTl,
                        $userId,
                        null,
                        'ocr_completed',
                        'Government ID scanned',
                        'OCR extracted ID fields with ' . $confidence . ' confidence. Please review before continuing.'
                    );
                } catch (\Throwable $e) {
                    error_log('[OCR] timeline: ' . 'Operation failed.');
                }
            } elseif (!$retainImage) {
                $stored->discard();
            }
            if ($userId !== null || $retainImage) { $stored->retain(); }
            error_log('[OCR] extraction completed.');
            self::ocrJson(true, 'ID content recognized. Review the extracted details; authenticity and ownership are not verified.', $data, $raw, $confidence, $processingMs);
        } catch (IdentityDocumentException $e) {
            $stored->discard();
            self::ocrJson(false, $e->getMessage(), ['full_name'=>'','address'=>'','birthdate'=>'','id_number'=>''], '', 'low', self::durationMs($start), 422,
                ['outcome'=>$e->outcome, 'recognized_type'=>$e->recognizedType, 'authenticity_verified'=>false]);
        } catch (\Throwable $e) {
            oroconnect_log_controller_exception($e, 'OCR:'.$stage.($e instanceof OCRRuntimeException ? ':'.$e->category : ''));
            $stored->discard();
            if ($userId !== null) {
                self::logScan($userId, $idType, [
                    'full_name' => '',
                    'address' => '',
                    'birthdate' => '',
                    'id_number' => '',
                ], 'low', $raw, self::durationMs($start), 'failed', null);
            }
            self::ocrJson(false, 'ID scanning is temporarily unavailable. Please retry later.', [
                'full_name' => '',
                'address' => '',
                'birthdate' => '',
                'id_number' => '',
            ], '', 'low', self::durationMs($start), $e instanceof OCRRuntimeException ? 503 : 500);
        }
    }

    /**
     * Custom response envelope to match required format (includes raw_text).
     *
     * @param array{full_name:string,address:string,birthdate:string,id_number:string} $data
     */
    private static function ocrJson(bool $success, string $message, array $data, string $rawText, string $confidence, ?int $processingTimeMs, int $statusCode = 422, ?array $documentValidation = null): void
    {
        http_response_code($success ? 200 : $statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(
            [
                'success' => $success,
                'message' => $message,
                'data' => $data,
                'confidence' => $confidence,
                'raw_text' => $rawText,
                'processing_time_ms' => $processingTimeMs,
                'document_validation' => $documentValidation ?? ($success ? ['outcome'=>'content_recognized', 'recognized_type'=>strtolower(trim((string)($_POST['id_type'] ?? ''))), 'authenticity_verified'=>false] : null),
                ...(!$success && $statusCode >= 500 ? ['reference'=>oroconnect_exception_reference()] : []),
            ],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        exit;
    }

    private static function durationMs(float $start): int
    {
        return (int) ((microtime(true) - $start) * 1000);
    }



    /**
     * Persist OCR scan log (best-effort; never blocks response).
     *
     * @param array{full_name:string,address:string,birthdate:string,id_number:string} $data
     * @param 'high'|'medium'|'low' $confidence
     * @param 'success'|'failed' $status
     */
    private static function logScan(
        int $userId,
        string $idType,
        array $data,
        string $confidence,
        string $rawText,
        int $processingMs,
        string $status,
        ?string $imagePath
    ): void {
        try {
            $pdo = getDatabase();
            OcrLogsSchema::ensure($pdo);
            $stmt = $pdo->prepare(
                'INSERT INTO ocr_logs
                    (user_id, id_type, extracted_name, extracted_address, extracted_birthdate, extracted_id_number,
                     confidence, raw_text, image_path, processing_time_ms, status)
                 VALUES
                    (:user_id, :id_type, :name, :address, :birthdate, :id_number, :confidence, :raw_text, :image_path, :ms, :status)'
            );

            $birthdate = trim((string) ($data['birthdate'] ?? ''));
            $birthdateDb = $birthdate !== '' ? $birthdate : null; // expects YYYY-MM-DD

            $stmt->execute([
                ':user_id' => $userId,
                ':id_type' => $idType,
                ':name' => ($data['full_name'] ?? '') !== '' ? $data['full_name'] : null,
                ':address' => ($data['address'] ?? '') !== '' ? $data['address'] : null,
                ':birthdate' => $birthdateDb,
                ':id_number' => ($data['id_number'] ?? '') !== '' ? $data['id_number'] : null,
                ':confidence' => $confidence,
                ':raw_text' => $rawText !== '' ? $rawText : null,
                ':image_path' => $imagePath !== null && $imagePath !== '' ? $imagePath : null,
                ':ms' => $processingMs,
                ':status' => $status,
            ]);
            error_log('[OCR] DB insert success user_id=' . $userId);
        } catch (\Throwable $e) {
            error_log('[OCR] log insert failed: ' . 'Operation failed.');
        }
    }

    protected static function runOcr(string $path): string { return OCRService::runOCR($path); }
}
