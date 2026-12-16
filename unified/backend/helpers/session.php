<?php

/**
 * OroConnect server-side session foundation.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/credential_version.php';

const OROCONNECT_SESSION_NAME = 'oroconnect_session';
const OROCONNECT_SESSION_PATH = '/oroconnect/backend';

/**
 * Phase 2D.2A: the isolated test backend uses a separate session cookie so
 * test logins can never collide with production sessions. Production default
 * is unchanged unless OROCONNECT_TEST_SESSION_NAME is explicitly set.
 */
function oroconnect_session_name(): string
{
    if(defined('OROCONNECT_UNIFIED_ACTIVE') && OROCONNECT_UNIFIED_ACTIVE===true){
        $c=UnifiedDevelopment::configuration();$mode=$c['environment']==='genuine-development'?'genuine':'development';
        return 'oroconnect_unified_'.$mode.'_'.substr(hash('sha256',$c['db_name']),0,16);
    }
    if(getenv('OROCONNECT_MODULE01A_PROFILE')==='synthetic-integration-v1'){Module01AProfile::root();return 'oroconnect_module01a_integration';}
    if (defined('OROCONNECT_LOCAL_APACHE_ACTIVE') && OROCONNECT_LOCAL_APACHE_ACTIVE === true) {
        return 'oroconnect_local_apache_session';
    }
    $override = trim((string) getenv('OROCONNECT_TEST_SESSION_NAME'));
    if ($override !== '' && preg_match('/^[A-Za-z0-9_]{1,64}$/', $override) === 1) {
        return $override;
    }

    return OROCONNECT_SESSION_NAME;
}

function oroconnect_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    oroconnect_require_transport();
    ini_set('session.use_strict_mode','1');
    ini_set('session.use_only_cookies','1');
    ini_set('session.use_trans_sid','0');
    session_name(oroconnect_session_name());
    session_set_cookie_params(oroconnect_cookie_options());
    if (!session_start()) throw new RuntimeException('Session unavailable.');
}

function oroconnect_session_user_id(): ?int
{
    oroconnect_session_start();
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId < 1) {
        return null;
    }

    // Live eligibility is mandatory even on services using only session IDs.
    // Applicant status capabilities never populate this normal user_id slot.
    try {
        $pdo = getDatabase();
        if (!CredentialVersion::current($pdo,$userId,$_SESSION['auth_version']??null)) {
            oroconnect_session_destroy();return null;
        }
        $statusStmt = $pdo->prepare('SELECT role,verification_status FROM users WHERE id = :id LIMIT 1');
        $statusStmt->execute([':id' => $userId]);
        $account=$statusStmt->fetch(PDO::FETCH_ASSOC);
        if (!$account || $account['verification_status']==='suspended') {
            oroconnect_session_destroy();
            return null;
        }
        if ($account['role']==='resident' && $account['verification_status']!=='verified') {
            oroconnect_registration_status_session($userId,$_SESSION['auth_version']??null);
            return null;
        }
    } catch (\Throwable $e) {
        error_log('[session] Status check unavailable.');
        return null;
    }

    return $userId;
}

/** A separate, read-only capability; it never authorizes normal service APIs. */
function oroconnect_session_rotate(): bool
{
    oroconnect_session_start();
    // Clear before calling the storage handler: PHP warnings can throw through
    // the API error boundary, bypassing cleanup placed after regeneration.
    $_SESSION=[];
    try { return session_regenerate_id(true); }
    catch (Throwable $e) { error_log('[session] Session rotation unavailable.'); return false; }
}

function oroconnect_registration_status_session(int $userId,mixed $provedVersion=null): void
{
    oroconnect_session_start();
    if (!oroconnect_session_rotate()) throw new RuntimeException('Session rotation unavailable.');
    $_SESSION=['registration_status_user_id'=>$userId,'registration_status_issued_at'=>time()];
    if ($provedVersion!==null) $_SESSION['auth_version']=$provedVersion;
}

function oroconnect_require_session_user_id(): int
{
    $userId = oroconnect_session_user_id();
    if ($userId === null) {
        require_once __DIR__ . '/response.php';
        jsonResponse(false, 'Unauthorized session.', [], 401);
    }

    return $userId;
}

function oroconnect_assert_session_owns_user(int $userId): void
{
    if (oroconnect_require_session_user_id() !== $userId) {
        require_once __DIR__ . '/response.php';
        jsonResponse(false, 'Forbidden request scope.', [], 403);
    }
}

/**
 * @return array<string, mixed>|null
 */
function oroconnect_current_user(): ?array
{
    $userId = oroconnect_session_user_id();
    if ($userId === null) {
        return null;
    }

    try {
        $pdo = getDatabase();
            $stmt = $pdo->prepare(
                'SELECT id, name, email, phone_number, role, profile_photo,
                        verification_status, verification_updated_at, verification_notes, created_at
                 FROM users WHERE id = :id LIMIT 1'
            );
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && strtolower((string) ($user['role'] ?? '')) === 'admin') {
            $lastActivity = (int) ($_SESSION['last_activity'] ?? 0);
            if ($lastActivity > 0 && time() - $lastActivity > 1800) {
                oroconnect_session_destroy();
                return null;
            }
            $_SESSION['last_activity'] = time();
        }

        return $user ?: null;
    } catch (Throwable $e) {
        error_log('[session] Current user lookup unavailable.');
        return null;
    }
}

function oroconnect_session_destroy(): bool
{
    oroconnect_session_start();
    $_SESSION = [];

    $options=oroconnect_cookie_options();unset($options['lifetime']);$options['expires']=time()-42000;
    setcookie(oroconnect_session_name(), '', $options);
    return session_destroy();
}
