<?php
declare(strict_types=1);
// Test transport/fault injection cannot be activated through ordinary HTTP/CLI.
$mode=getenv('OROCONNECT_ADMIN_OTP_TEST');
if (PHP_SAPI!=='cgi-fcgi' || !str_starts_with($_SERVER['REMOTE_ADDR']??'','phase3d-')
    || !in_array($mode,['capture','delivery_failure','consume_failure','commit_failure','attempt_failure','issue_failure',
        'login_capture','login_delay','login_lock_probe','login_count_failure','login_write_failure','login_reset_failure','login_lock_failure','login_release_failure','login_commit_failure'],true)) {
    http_response_code(403); exit;
}
require_once __DIR__ . '/../../helpers/func_test_guard.php';
$config=oroconnect_func_boot();
if ($config['db_host']!=='127.0.0.1' || realpath(dirname(session_save_path()))!==realpath($config['upload_root'])
    || !str_starts_with(basename(session_save_path()),'phase3d_sessions_')) { http_response_code(403); exit; }
require_once __DIR__ . '/../../controllers/AuthController.php';
require_once __DIR__ . '/../../helpers/csrf.php';
oroconnect_csrf_require();
$identity=getDatabase()->query('SELECT @@port AS port,DATABASE() AS db,@@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
if ((int)$identity['port']!==3307 || $identity['db']!=='oroconnect_func_test'
    || strtolower(str_replace('\\','/',$identity['datadir']))!=='c:/users/user/documents/oroconnect_recovery_isolated_3307/data/') { http_response_code(403); exit; }

final class AdminOtpFaultPdo extends PDO
{
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        $mode=getenv('OROCONNECT_ADMIN_OTP_TEST');
        if (($mode==='consume_failure' && str_contains($query,'AND attempts<5'))
            || ($mode==='attempt_failure' && str_contains($query,'SET attempts='))
            || ($mode==='issue_failure' && str_contains($query,'INSERT INTO admin_login_otps'))) {
            throw new PDOException('Injected authentication persistence failure.');
        }
        return parent::prepare($query,$options);
    }
    public function commit(): bool {
        if (getenv('OROCONNECT_ADMIN_OTP_TEST')==='commit_failure') throw new PDOException('Injected authentication commit failure.');
        return parent::commit();
    }
}
final class LoginThrottleFaultPdo extends PDO
{
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        $mode=getenv('OROCONNECT_ADMIN_OTP_TEST');
        if ($mode==='login_lock_probe' && str_contains($query,'GET_LOCK(')) file_put_contents(session_save_path().'/login_lock_entered','ready');
        if (($mode==='login_count_failure' && str_contains($query,'SELECT COUNT(*) FROM rate_limit_events'))
            || ($mode==='login_write_failure' && str_contains($query,'INSERT INTO rate_limit_events'))
            || ($mode==='login_reset_failure' && str_contains($query,'DELETE FROM rate_limit_events'))
            || ($mode==='login_lock_failure' && str_contains($query,'GET_LOCK('))
            || ($mode==='login_release_failure' && str_contains($query,'RELEASE_LOCK('))) {
            file_put_contents(session_save_path() . '/login_fault_reached.txt',$mode,LOCK_EX);
            throw new PDOException('Injected login storage failure.');
        }
        return parent::prepare($query,$options);
    }
    public function commit(): bool {
        if (getenv('OROCONNECT_ADMIN_OTP_TEST')==='login_commit_failure') {
            file_put_contents(session_save_path() . '/login_fault_reached.txt','login_commit_failure',LOCK_EX);
            return false;
        }
        return parent::commit();
    }
}
final class AdminOtpTestController extends AuthController
{
    protected static function loginDatabase(): PDO {
        $mode=getenv('OROCONNECT_ADMIN_OTP_TEST');
        if (!str_starts_with($mode,'login_') || $mode==='login_capture') return getDatabase();
        $config=oroconnect_func_load_config();
        return new LoginThrottleFaultPdo('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',
            $config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    }
    protected static function verifyLoginPassword(#[SensitiveParameter] string $password,#[SensitiveParameter] string $hash): bool {
        if (str_starts_with(getenv('OROCONNECT_ADMIN_OTP_TEST'),'login_')) {
            if (file_put_contents(session_save_path() . '/login_verify_calls.txt',"1\n",FILE_APPEND|LOCK_EX)===false) throw new RuntimeException('Verification probe failed.');
        }
        if (getenv('OROCONNECT_ADMIN_OTP_TEST')==='login_delay') {
            file_put_contents(session_save_path().'/proof_entered','ready');$until=microtime(true)+15;
            do {clearstatcache(true,session_save_path().'/proof_hold');if (!is_file(session_save_path().'/proof_hold')) break;
                if(microtime(true)>$until) throw new RuntimeException('Synthetic proof barrier unavailable.');usleep(10000);
            } while(true);
        }
        return parent::verifyLoginPassword($password,$hash);
    }
    protected static function deliverAdminOtp(string $to,#[SensitiveParameter] string $code): bool {
        if (getenv('OROCONNECT_ADMIN_OTP_TEST')==='delivery_failure') return false;
        // Synthetic capture only, inside this client's protected owned session directory.
        return file_put_contents(session_save_path() . '/admin_otp_capture.json',json_encode(['code'=>$code]),LOCK_EX)!==false;
    }
    protected static function adminOtpDatabase(): PDO {
        if (in_array(getenv('OROCONNECT_ADMIN_OTP_TEST'),['capture','delivery_failure'],true)
            || str_starts_with(getenv('OROCONNECT_ADMIN_OTP_TEST'),'login_')) return getDatabase();
        $config=oroconnect_func_load_config();
        return new AdminOtpFaultPdo('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',
            $config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    }
}
switch ($_SERVER['PATH_INFO']??'') {
    case '/login': AdminOtpTestController::login(); break;
    case '/admin/auth/verify-otp': AdminOtpTestController::verifyAdminOtp(); break;
    case '/admin/auth/resend-otp': AdminOtpTestController::resendAdminOtp(); break;
    default: http_response_code(404); exit;
}
