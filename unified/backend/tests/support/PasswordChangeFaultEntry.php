<?php
declare(strict_types=1);
$mode=getenv('OROCONNECT_PASSWORD_FAULT');
if (PHP_SAPI!=='cgi-fcgi' || !str_starts_with($_SERVER['REMOTE_ADDR']??'','phase3d-') || !in_array($mode,['update','commit_before','commit_lost'],true)) {http_response_code(403);exit;}
require_once __DIR__.'/../../helpers/func_test_guard.php';$config=oroconnect_func_boot();
if (realpath(dirname(session_save_path()))!==realpath($config['upload_root']) || !str_starts_with(basename(session_save_path()),'phase3d_sessions_')) {http_response_code(403);exit;}
require_once __DIR__.'/../../helpers/exception.php';oroconnect_install_error_handlers();
require_once __DIR__.'/../../helpers/csrf.php';oroconnect_csrf_require();
require_once __DIR__.'/../../controllers/ProfileController.php';
final class PasswordControllerFaultPdo extends PDO {
    private int $commits=0;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if (getenv('OROCONNECT_PASSWORD_FAULT')==='update' && str_starts_with($query,'UPDATE users')) throw new RuntimeException('Synthetic sensitive failure.');
        return parent::prepare($query,$options);
    }
    public function commit(): bool {
        $this->commits++;$mode=getenv('OROCONNECT_PASSWORD_FAULT');
        if ($this->commits===2 && $mode==='commit_before') return false;
        $result=parent::commit();
        return $this->commits===2 && $mode==='commit_lost'?false:$result;
    }
}
final class PasswordFaultController extends ProfileController {
    protected static function database(): PDO {
        $config=oroconnect_func_load_config();oroconnect_func_assert_config($config);
        $pdo=new PasswordControllerFaultPdo('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',$config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
        $r=$pdo->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
        if ($r['db']!=='oroconnect_func_test' || (int)$r['port']!==3307 || strtolower(str_replace('\\','/',$r['datadir']))!=='c:/users/user/documents/oroconnect_recovery_isolated_3307/data/') throw new RuntimeException('Synthetic target refused.');
        return $pdo;
    }
}
PasswordFaultController::changePassword();
