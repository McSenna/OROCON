<?php
/** Test-only real multipart entry. Ordinary Apache/CLI requests cannot activate it. */
declare(strict_types=1);
if (PHP_SAPI!=='cgi-fcgi' || getenv('OC08_AUDIT_FAILURE_TEST')!=='1' || !str_starts_with($_SERVER['REMOTE_ADDR']??'','phase3d-')) { http_response_code(403); exit; }
require_once __DIR__ . '/../../helpers/func_test_guard.php';
require_once __DIR__ . '/../../services/ComplaintWorkflowService.php';
$config=oroconnect_func_boot();
if ($config['db_host']!=='127.0.0.1') { http_response_code(403); exit; }
final class Oc08CgiFailurePdo extends PDO {
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if (str_contains($query,'INSERT INTO admin_action_audit_logs')) throw new RuntimeException('Injected audit outage.');
        return parent::prepare($query,$options);
    }
}
$pdo=new Oc08CgiFailurePdo('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',$config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$identity=$pdo->query('SELECT @@port AS port,DATABASE() AS db,@@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
if ((int)$identity['port']!==3307 || $identity['db']!=='oroconnect_func_test'
    || strtolower(str_replace('\\','/',$identity['datadir']))!=='c:/users/user/documents/oroconnect_recovery_isolated_3307/data/') { http_response_code(403); exit; }
header('Content-Type: application/json');
try { ComplaintWorkflowService::create($pdo,(int)($_POST['user_id']??0),$_POST,$_FILES['image']??null); http_response_code(500); echo '{"success":false,"message":"Expected test fault did not occur."}'; }
catch (Throwable $e) {
    $injected=$e->getMessage()==='Injected audit outage.';
    http_response_code($injected?503:500);
    echo json_encode(['success'=>false,'audit_fault_reached'=>$injected]);
}
