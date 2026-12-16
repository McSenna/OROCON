<?php
/**
 * OROCONNECT — resident self-service profile surface.
 *
 * - POST /profile/photo            (multipart, field `photo`): upload/replace cosmetic avatar
 * - POST /profile/photo/remove     : clear cosmetic avatar only
 * - GET  /profile/photo            : serve own cosmetic avatar bytes (session owner)
 * - POST /profile/change-password  (JSON): verify current + set new password
 *
 * The cosmetic `users.profile_photo` is fully separate from identity-verification
 * assets (residents.face_image, face_verification_logs, ocr_logs). None of those
 * are read or written here.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/session.php';
require_once __DIR__ . '/../services/IdentityUploadService.php';
require_once __DIR__ . '/../services/PasswordChangeService.php';

class ProfileController
{
    private const PHOTO_BUCKET = 'profile_photos';
    private const MAX_PHOTO_BYTES = 5 * 1024 * 1024;

    protected static function database(): PDO
    {
        return getDatabase();
    }

    /**
     * @return array<string,mixed>
     */
    private static function input(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $json = json_decode($raw, true);
        if (is_array($json)) {
            return array_merge($_POST, $json);
        }
        return $_POST;
    }

    private static function lockPhotoOwner(PDO $pdo, int $userId): bool
    {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1 FOR UPDATE');
        if ($stmt === false || !$stmt->execute([':id' => $userId])) {
            throw new RuntimeException('Could not lock profile owner.');
        }
        return $stmt->fetch(PDO::FETCH_ASSOC) !== false;
    }

    /** Only a confirmed rollback permits deleting a newly owned upload. */
    private static function rollbackPhotoTransaction(?PDO $pdo, bool $owned): bool
    {
        if (!$owned || $pdo === null) {
            return false;
        }
        try {
            return $pdo->inTransaction() && $pdo->rollBack() === true;
        } catch (Throwable $e) {
            return false;
        }
    }

    private static function currentPhoto(PDO $pdo, int $userId): ?string
    {
        $stmt = $pdo->prepare('SELECT profile_photo FROM users WHERE id = :id LIMIT 1');
        if ($stmt === false || !$stmt->execute([':id' => $userId])) {
            throw new RuntimeException('Could not read profile photo.');
        }
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            jsonResponse(false, 'Account not found.', [], 404);
        }
        $photo = (string) ($row['profile_photo'] ?? '');
        return $photo !== '' ? $photo : null;
    }

    /**
     * POST /profile/photo — multipart field `photo`. Authenticated resident only.
     */
    public static function uploadPhoto(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'POST') !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        $userId = oroconnect_require_session_user_id();
        if (!isset($_FILES['photo']) || !is_array($_FILES['photo'])) {
            jsonResponse(false, 'Photo upload is required.', [], 422);
        }

        $pdo = null;
        $stored = null;
        $ownedTransaction = false;
        $missingAccount = false;
        try {
            $inspected = IdentityUploadService::inspect($_FILES['photo'], self::MAX_PHOTO_BYTES, true);
            $pdo = static::database();
            if ($pdo->inTransaction() || $pdo->beginTransaction() !== true) {
                throw new RuntimeException('Could not start profile transaction.');
            }
            $ownedTransaction = true;
            if (!self::lockPhotoOwner($pdo, $userId)) {
                $missingAccount = true;
                throw new RuntimeException('Account not found.');
            }
            $stored = IdentityUploadService::store($inspected, self::PHOTO_BUCKET);
            $upd = $pdo->prepare('UPDATE users SET profile_photo = :photo WHERE id = :id LIMIT 1');
            if ($upd === false || !$upd->execute([':photo' => $stored->reference, ':id' => $userId])) {
                throw new RuntimeException('Could not update profile photo.');
            }
            if ($pdo->commit() !== true) {
                throw new RuntimeException('Profile transaction was not confirmed.');
            }
            $ownedTransaction = false;
            $stored->retain();
        } catch (Throwable $e) {
            $rolledBack = self::rollbackPhotoTransaction($pdo, $ownedTransaction);
            if ($stored !== null) {
                if ($rolledBack) {
                    $stored->discard();
                } else {
                    // A lost commit acknowledgement or failed rollback may leave a live reference.
                    $stored->retain();
                }
            }
            if ($e instanceof IdentityUploadException) {
                jsonResponse(false, $e->getMessage(), [], $e->httpStatus);
            }
            if ($missingAccount) {
                jsonResponse(false, 'Account not found.', [], 404);
            }
            error_log('[Profile photo] Update failed.');
            jsonResponse(false, 'Could not update profile photo. Please try again later.', [], 500);
        }

        jsonResponse(true, 'Profile photo updated.', ['profile_photo' => $stored->reference]);
    }

    /**
     * POST /profile/photo/remove — clears only users.profile_photo for the session user.
     */
    public static function removePhoto(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'POST') !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        $userId = oroconnect_require_session_user_id();

        $pdo = null;
        $ownedTransaction = false;
        $missingAccount = false;
        try {
            $pdo = static::database();
            if ($pdo->inTransaction() || $pdo->beginTransaction() !== true) {
                throw new RuntimeException('Could not start profile transaction.');
            }
            $ownedTransaction = true;
            if (!self::lockPhotoOwner($pdo, $userId)) {
                $missingAccount = true;
                throw new RuntimeException('Account not found.');
            }
            $upd = $pdo->prepare('UPDATE users SET profile_photo = NULL WHERE id = :id LIMIT 1');
            if ($upd === false || !$upd->execute([':id' => $userId])) {
                throw new RuntimeException('Could not clear profile photo.');
            }
            if ($pdo->commit() !== true) {
                throw new RuntimeException('Profile transaction was not confirmed.');
            }
            $ownedTransaction = false;
        } catch (Throwable $e) {
            self::rollbackPhotoTransaction($pdo, $ownedTransaction);
            if ($missingAccount) {
                jsonResponse(false, 'Account not found.', [], 404);
            }
            error_log('[Profile photo] Removal failed.');
            jsonResponse(false, 'Database error. Please try again later.', [], 500);
        }

        jsonResponse(true, 'Profile photo removed.', ['profile_photo' => null]);
    }

    /**
     * GET /profile/photo — serve the session user's own cosmetic avatar bytes.
     */
    public static function servePhoto(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        $userId = oroconnect_require_session_user_id();

        try {
            $pdo = static::database();
            $relative = self::currentPhoto($pdo, $userId);
        } catch (Throwable $e) {
            error_log('[Profile photo] Read failed.');
            jsonResponse(false, 'Database error. Please try again later.', [], 500);
        }

        if (!isset($relative) || $relative === null) {
            jsonResponse(false, 'No profile photo on file.', [], 404);
        }
        $image = IdentityUploadService::resolve($relative, self::PHOTO_BUCKET);
        if ($image === null) {
            jsonResponse(false, 'Profile photo missing.', [], 404);
        }

        header('Content-Type: ' . $image['mime']);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($image['path']);
        exit;
    }

    /**
     * POST /profile/change-password — JSON {current_password, new_password}.
     * Identity comes from the session only; client user_id is never accepted.
     */
    public static function changePassword(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'POST') !== 'POST') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        $userId = oroconnect_require_session_user_id();

        $input = self::input();
        $current = is_string($input['current_password']??null)?$input['current_password']:'';
        $next = is_string($input['new_password']??null)?$input['new_password']:'';

        if ($current === '' || $next === '') {
            jsonResponse(false, 'Current password and new password are required.', [], 422);
        }
        if (strlen($next) < 8) {
            jsonResponse(false, 'New password must be at least 8 characters.', [], 422);
        }
        if (hash_equals($current, $next)) {
            jsonResponse(false, 'New password must be different from the current password.', [], 422);
        }

        try {
            $result=PasswordChangeService::change(static::database(),$userId,$current,$next);
        } catch (PasswordChangeUnconfirmed $e) {
            try {oroconnect_session_destroy();} catch (Throwable $ignored) {error_log('[password change] Session cleanup unavailable.');}
            jsonResponse(false,'Password change could not be confirmed. Sign in again before retrying.',['code'=>'PASSWORD_CHANGE_UNCONFIRMED','reauthenticate'=>true],503);
        } catch (Throwable $e) {
            error_log('[password change] Operation unavailable.');
            jsonResponse(false,'Password change is temporarily unavailable. Please try again later.',[],503);
        }
        if (!$result['ok']) {
            $data=[];
            if (isset($result['retry_after'])) {header('Retry-After: '.$result['retry_after']);$data['retry_after']=$result['retry_after'];}
            jsonResponse(false,$result['message'],$data,$result['status']);
        }
        $revoked=false;
        try {$revoked=oroconnect_session_destroy();} catch (Throwable $e) {error_log('[password change] Session cleanup unavailable.');}
        jsonResponse(true,$result['message'],['reauthenticate'=>true,'current_session_revoked'=>$revoked,'other_sessions_revoked'=>$result['global_revocation']??false]);
    }
}
