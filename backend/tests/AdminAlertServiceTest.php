<?php
declare(strict_types=1);
// Disposable, in-memory schema only. No application bootstrap or credentials.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../services/AdminAlertService.php';
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->sqliteCreateFunction('UNIX_TIMESTAMP', static fn($date) => strtotime($date . ' UTC'));
$pdo->exec('PRAGMA foreign_keys=ON');
$pdo->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,verification_status TEXT)');
$pdo->exec("INSERT INTO users VALUES (1,'admin','verified'),(2,'admin','verified'),(3,'resident','verified'),(4,'admin','suspended')");
foreach (AdminAlertService::SOURCES as [$table]) {
    $pdo->exec("CREATE TABLE $table (id INTEGER PRIMARY KEY,created_at TEXT NOT NULL,private_content TEXT DEFAULT 'NEVER_EXPOSE_PRIVATE_CONTENT')");
}
$pdo->exec('CREATE TABLE admin_alert_reads(admin_id INTEGER NOT NULL REFERENCES users(id),source_type TEXT NOT NULL,source_id INTEGER NOT NULL,read_at TEXT DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(admin_id,source_type,source_id))');
$pdo->exec('CREATE TABLE notification_logs(id INTEGER PRIMARY KEY,message TEXT)');
$pdo->exec('CREATE TABLE user_notifications(id INTEGER PRIMARY KEY,message TEXT)');
$pdo->exec("INSERT INTO notification_logs VALUES(1,'UNCHANGED_DELIVERY'); INSERT INTO user_notifications VALUES(1,'UNCHANGED_RESIDENT')");
$checks = 0; $snapshots = [];
function check(bool $ok, string $name): void { global $checks; if (!$ok) throw new RuntimeException($name); $checks++; }
function rejects(callable $fn, string $class, string $label): void {
    try { $fn(); } catch (Throwable $e) { check($e instanceof $class, $label); return; }
    throw new RuntimeException('Expected refusal: ' . $label);
}
$empty = AdminAlertService::listing($pdo, 1, $snapshots);
check($empty['alerts'] === [] && $empty['unread_count'] === 0, 'empty is truly empty');
foreach (AdminAlertService::SOURCES as $type => [$table, $title, $destination]) {
    $pdo->exec("INSERT INTO $table(id,created_at) VALUES(1,'2026-01-01 01:00:00')");
}
$pdo->beginTransaction();
$pdo->exec("INSERT INTO appointments(id,created_at) VALUES(2,'2026-01-01 02:00:00')");
$pdo->rollBack();
$before = AdminAlertService::listing($pdo, 1, $snapshots);
check(count($before['alerts']) === 4 && $before['unread_count'] === 4, 'four committed sources, rolled-back insert absent');
check(!str_contains(json_encode($before), 'NEVER_EXPOSE'), 'no private source fields');
foreach ($before['alerts'] as $item) {
    check($item['destination'] === AdminAlertService::SOURCES[$item['type']][2], 'fixed existing module destination');
    check($item['read'] === false && is_int($item['age_seconds']), 'unread with server-relative time');
}
AdminAlertService::acknowledge($pdo, 1, ['type' => 'appointment', 'id' => 1], $snapshots);
AdminAlertService::acknowledge($pdo, 1, ['type' => 'appointment', 'id' => 1], $snapshots);
check((int)$pdo->query('SELECT COUNT(*) FROM admin_alert_reads')->fetchColumn() === 1, 'idempotent single read');
check(AdminAlertService::listing($pdo, 1, $snapshots)['unread_count'] === 3, 'read persists across fresh requests');
check(AdminAlertService::listing($pdo, 2, $snapshots)['unread_count'] === 4, 'different admin remains unread');
$pdo->exec("INSERT INTO complaints(id,created_at) VALUES(2,'2026-01-02 02:00:00')");
AdminAlertService::acknowledge($pdo, 1, ['all' => true, 'snapshot'=>$before['snapshot']], $snapshots);
check(AdminAlertService::listing($pdo, 1, $snapshots)['unread_count'] === 1, 'arrival after displayed snapshot stays unread');
AdminAlertService::acknowledge($pdo, 1, ['snapshot'=>$before['snapshot'], 'all' => true], $snapshots);
check(AdminAlertService::listing($pdo, 1, $snapshots)['unread_count'] === 1, 'repeated mark-all harmless, JSON key order irrelevant');
$next = AdminAlertService::listing($pdo, 1, $snapshots);
AdminAlertService::acknowledge($pdo, 1, ['all' => true, 'snapshot'=>$next['snapshot']], $snapshots);
check(AdminAlertService::listing($pdo, 1, $snapshots)['unread_count'] === 0, 'all current sources read');
foreach ([0,3,4] as $actor) {
    rejects(fn() => AdminAlertService::listing($pdo, $actor, $snapshots), DomainException::class, 'non-admin/missing/suspended denied list');
    rejects(fn() => AdminAlertService::acknowledge($pdo, $actor, ['type'=>'document','id'=>1], $snapshots), DomainException::class, 'non-admin/missing/suspended denied write');
}
foreach ([['type'=>'users; DROP TABLE users','id'=>1], ['type'=>'document','id'=>'1'], ['type'=>'document','id'=>-1], ['type'=>'document','id'=>4294967296], ['all'=>true,'fences'=>[]], ['type'=>'document','id'=>1,'admin_id'=>2], ['all'=>true,'snapshot'=>str_repeat('z',64)]] as $bad) {
    rejects(fn() => AdminAlertService::acknowledge($pdo, 1, $bad, $snapshots), InvalidArgumentException::class, 'untrusted payload refused');
}
rejects(fn() => AdminAlertService::acknowledge($pdo, 1, ['type'=>'document','id'=>999], $snapshots), DomainException::class, 'missing destination refused');
check(!$pdo->inTransaction(), 'failure rolls back');
// Database failure midway through mark-all must not leave partial receipts.
$adminTwoSnapshot = AdminAlertService::listing($pdo, 2, $snapshots);
$pdo->exec("CREATE TRIGGER refuse_document_read BEFORE INSERT ON admin_alert_reads WHEN NEW.source_type='document' BEGIN SELECT RAISE(ABORT,'synthetic storage failure'); END");
rejects(fn() => AdminAlertService::acknowledge($pdo, 2, ['all'=>true,'snapshot'=>$adminTwoSnapshot['snapshot']], $snapshots), PDOException::class, 'receipt storage failure propagates');
check((int)$pdo->query('SELECT COUNT(*) FROM admin_alert_reads WHERE admin_id=2')->fetchColumn() === 0, 'failed mark-all atomic');
$pdo->exec('DROP TRIGGER refuse_document_read');
for ($i=2;$i<=40;$i++) $pdo->exec("INSERT INTO appointments(id,created_at) VALUES($i,'2026-02-01 01:00:00')");
$many = AdminAlertService::listing($pdo, 2, $snapshots);
check(count($many['alerts']) === 30 && $many['unread_count'] === 44, 'bounded feed, exact count across entire source history');
check(count(array_unique(array_map(fn($a) => $a['type'].':'.$a['id'], $many['alerts']))) === 30, 'event keys never duplicated');
check($pdo->query('SELECT message FROM notification_logs')->fetchColumn() === 'UNCHANGED_DELIVERY', 'delivery logs untouched');
check($pdo->query('SELECT message FROM user_notifications')->fetchColumn() === 'UNCHANGED_RESIDENT', 'Android notification rows untouched');
check((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 4, 'source users unchanged');
$routes = require __DIR__ . '/../routes/api.php';
check($routes['GET']['admin/alerts'] === ['AdminAlertController','index'] && $routes['POST']['admin/alerts/read'] === ['AdminAlertController','read'], 'new routes registered');
check($routes['GET']['notifications/my'] === ['ResidentNotificationController','mine'] && $routes['POST']['notifications/retry'] === ['NotificationController','retry'], 'legacy routes preserved');
// Exercise the actual existing admin helper without sessions or a real database.
class Refusal extends RuntimeException {}
function oroconnect_current_user(): ?array { return $GLOBALS['test_session'] ?? null; }
function jsonResponse(bool $success, string $message, array $data=[], int $httpCode=200): void { throw new Refusal((string)$httpCode); }
$adminSource = file_get_contents(__DIR__ . '/../helpers/admin.php');
$adminSource = preg_replace('/^<\?php|^declare\(strict_types=1\);|^require_once .*;\R?/m', '', $adminSource);
eval($adminSource);
foreach ([null,['id'=>3,'role'=>'resident']] as $session) {
    $GLOBALS['test_session'] = $session;
    rejects(fn()=>oroconnect_require_admin(), Refusal::class, 'actual session authorization helper rejects unauthorized actor');
}
$GLOBALS['test_session'] = ['id'=>1,'role'=>'admin'];
check(oroconnect_require_admin()['id'] === 1, 'session-derived actor, no client admin id');
$controller = file_get_contents(__DIR__ . '/../controllers/AdminAlertController.php');
$controller = preg_replace('/^<\?php|^declare\(strict_types=1\);|^require_once .*;\R?/m', '', $controller);
eval($controller);
foreach ([['GET',null,'index','401'], ['GET',['id'=>3,'role'=>'resident'],'index','403'], ['POST',null,'read','401'], ['GET',['id'=>1,'role'=>'admin'],'read','405']] as [$method,$session,$action,$status]) {
    $_SERVER['REQUEST_METHOD'] = $method; $GLOBALS['test_session'] = $session;
    try { AdminAlertController::$action(); throw new RuntimeException('Missing controller denial'); }
    catch (Refusal $e) { check($e->getMessage() === $status, 'actual controller denies before database access'); }
}
$csrf = file_get_contents(__DIR__ . '/../helpers/csrf.php');
$csrf = preg_replace('/^<\?php|^declare\(strict_types=1\);|^require_once .*;\R?/m', '', $csrf);
eval($csrf);
$config = ['api_origin'=>'https://admin.synthetic.invalid','cors_origins'=>[]];
$server = ['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>$config['api_origin'],'HTTP_X_CSRF_TOKEN'=>str_repeat('a',64)];
check(oroconnect_csrf_valid($server, ['csrf_token'=>str_repeat('a',64)], $config), 'existing CSRF proof accepts trusted mutation');
check(!oroconnect_csrf_valid($server, [], $config), 'existing CSRF proof rejects absent session token');
$server['HTTP_ORIGIN'] = 'https://untrusted.invalid';
check(!oroconnect_csrf_valid($server, ['csrf_token'=>str_repeat('a',64)], $config), 'existing CSRF proof rejects untrusted origin');
// A lower ID arriving after the captured membership must never be acknowledged
// by that older snapshot. Native tests exercise actual uncommitted inserts.
$pdo->exec("INSERT INTO appointments(id,created_at) VALUES(200,'2026-03-01 00:00:00')");
$captured = AdminAlertService::listing($pdo, 1, $snapshots);
$pdo->exec("INSERT INTO appointments(id,created_at) VALUES(199,'2026-03-01 00:00:00')");
AdminAlertService::acknowledge($pdo, 1, ['all'=>true,'snapshot'=>$captured['snapshot']], $snapshots);
check((int)$pdo->query("SELECT COUNT(*) FROM admin_alert_reads WHERE admin_id=1 AND source_type='appointment' AND source_id=199")->fetchColumn() === 0, 'lower-ID arrival outside snapshot remains unread');
check((int)$pdo->query("SELECT COUNT(*) FROM admin_alert_reads WHERE admin_id=1 AND source_type='appointment' AND source_id=200")->fetchColumn() === 1, 'captured member is acknowledged');
AdminAlertService::acknowledge($pdo, 1, ['all'=>true,'snapshot'=>$captured['snapshot']], $snapshots);
check(AdminAlertService::listing($pdo, 1, $snapshots)['unread_count'] === 1, 'replaying snapshot cannot absorb a new arrival');
rejects(fn()=>AdminAlertService::acknowledge($pdo, 2, ['all'=>true,'snapshot'=>$captured['snapshot']], $snapshots), DomainException::class, 'snapshot cannot cross administrator ownership');
$anotherSession = [];
rejects(fn()=>AdminAlertService::acknowledge($pdo, 1, ['all'=>true,'snapshot'=>$captured['snapshot']], $anotherSession), DomainException::class, 'snapshot cannot cross sessions');
rejects(fn()=>AdminAlertService::acknowledge($pdo, 1, ['all'=>true,'snapshot'=>str_repeat('f',64)], $snapshots), DomainException::class, 'invented token cannot acknowledge current events');
$snapshots[$captured['snapshot']]['expires'] = time()-1;
rejects(fn()=>AdminAlertService::acknowledge($pdo, 1, ['all'=>true,'snapshot'=>$captured['snapshot']], $snapshots), DomainException::class, 'expired snapshot fails closed');
for ($i=0;$i<AdminAlertService::MAX_SNAPSHOTS+1;$i++) AdminAlertService::listing($pdo, 1, $snapshots);
check(count($snapshots) === AdminAlertService::MAX_SNAPSHOTS, 'server session snapshot storage bounded');
check(!isset($snapshots[$captured['snapshot']]), 'old snapshot removed without granting additional reads');
echo "$checks administrator alert checks passed (disposable SQLite; no production or transports).\n";
