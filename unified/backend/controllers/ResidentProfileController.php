<?php
/**
 * OROCONNECT — resident profile bundle for mobile (session + OCR + face + timeline).
 *
 * GET /resident/profile/{user_id}
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/session.php';
require_once __DIR__ . '/../helpers/OcrLogsSchema.php';
require_once __DIR__ . '/../services/VerificationService.php';

final class ResidentProfileController
{
    public static function profile(int $userId): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        if ($userId < 1) {
            jsonResponse(false, 'Invalid user id.', [], 400);
        }

        $requester = oroconnect_current_user();
        if ($requester === null) {
            jsonResponse(false, 'Unauthorized.', [], 401);
        }
        $role = strtolower((string) ($requester['role'] ?? ''));
        $requesterId = (int) $requester['id'];
        if ($role !== 'admin' && $requesterId !== $userId) {
            jsonResponse(false, 'Forbidden.', [], 403);
        }

        try {
            $pdo = getDatabase();
            OcrLogsSchema::ensure($pdo);
            $nameOnlyApproval = $role !== 'admin'
                && VerificationService::hasNameOnlyApproval($pdo, $userId);
            $canReadMasterlistResident = !$nameOnlyApproval;

            $stmt = $pdo->prepare(
                'SELECT id, name, email, phone_number, role, profile_photo,
                        verification_status, verification_updated_at, verification_notes,
                        created_at
                 FROM users WHERE id = :id LIMIT 1'
            );
            $stmt->execute([':id' => $userId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$user) {
                jsonResponse(false, 'User not found.', [], 404);
            }

            $resident = null;
            if ($canReadMasterlistResident) {
                $residentStmt = $pdo->prepare(
                    'SELECT address, contact_number, face_image, verification_status AS resident_verification_status
                     FROM residents WHERE user_id = :id LIMIT 1'
                );
                $residentStmt->execute([':id' => $userId]);
                $resident = $residentStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            }

            $ocrStmt = $pdo->prepare(
                'SELECT id, id_type, extracted_name, extracted_address, extracted_birthdate,
                        extracted_id_number, confidence, status, image_path, created_at
                 FROM ocr_logs
                 WHERE user_id = :id
                 ORDER BY created_at DESC
                 LIMIT 1'
            );
            $ocrStmt->execute([':id' => $userId]);
            $latestOcr = $ocrStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            $faceStmt = $pdo->prepare(
                'SELECT id, selfie_path, liveness_passed, match_confidence, verification_status,
                        failure_reason, created_at
                 FROM face_verification_logs
                 WHERE user_id = :id
                 ORDER BY created_at DESC
                 LIMIT 1'
            );
            $faceStmt->execute([':id' => $userId]);
            $latestFace = $faceStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            $timeline = VerificationService::getTimelineForUser($pdo, $userId);
            if (count($timeline) > 8) {
                $timeline = array_slice($timeline, -8);
            }

            jsonResponse(true, 'Profile loaded.', [
                'user' => $user,
                'resident' => $resident,
                'identity_assurance' => $nameOnlyApproval ? 'name_only' : null,
                'resident_access_restricted' => $nameOnlyApproval,
                'latest_ocr' => $latestOcr,
                'latest_face' => $latestFace,
                'timeline' => $timeline,
            ]);
        } catch (\Throwable $e) {
            error_log('[Resident profile] ' . 'Operation failed.');
            jsonResponse(false, 'Could not load profile.', [], 500);
        }
    }
}
