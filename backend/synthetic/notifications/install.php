<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
if (realpath((string)($_SERVER['SCRIPT_FILENAME']??''))!==__FILE__ || array_slice($argv,1)!==['--install-approved-synthetic-ledger']) {
    fwrite(STDERR,"Explicit synthetic ledger installation argument required.\n"); exit(1);
}
require_once __DIR__ . '/../../tests/support/FunctionalDatabase.php';
$stage='identity';
try {
    oc05FunctionalDatabase();
    // DDL uses the existing isolated administrative connection only. No grant
    // changes and no fallback to the application/protected database config.
    $pdo=new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',
        getenv('OROCONNECT_SNAPSHOT_DB_USER') ?: 'root', (string)(getenv('OROCONNECT_SNAPSHOT_DB_PASS') ?: ''),
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $identity=$pdo->query('SELECT @@port AS port,DATABASE() AS db,@@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
    if ((int)$identity['port']!==3307 || $identity['db']!=='oroconnect_func_test'
        || strtolower(str_replace('\\','/',$identity['datadir']))!=='c:/users/user/documents/oroconnect_recovery_isolated_3307/data/') throw new RuntimeException();
    $version=(string)$pdo->query('SELECT VERSION()')->fetchColumn();
    if (!str_contains($version,'MariaDB') || version_compare($version,'10.2','<')) throw new RuntimeException();
    $q=$pdo->query("SELECT table_name,column_name,column_type FROM information_schema.columns WHERE table_schema=DATABASE() AND ((table_name='notification_logs' AND column_name IN ('id','retry_of_id')) OR (table_name='scheduled_notifications' AND column_name='id'))");
    $columns=$q->fetchAll(PDO::FETCH_ASSOC);
    if (count($columns)!==3) throw new RuntimeException();
    foreach ($columns as $column) if (!preg_match('/^int\(\d+\) unsigned$/',$column['column_type'])) throw new RuntimeException();
    $stage='proposal-match';
    $sql=file_get_contents(__DIR__ . '/ledger.sql');
    $proposal=file_get_contents(__DIR__ . '/../../../docs/security/phase5f-delivery-attempt-proposal.md');
    preg_match('/```sql\s*(.*?)```/s',$proposal,$match);
    if (preg_replace('/\s+/','',trim($sql))!==preg_replace('/\s+/','',trim($match[1]??''))) throw new RuntimeException();
    if ((int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='notification_delivery_attempts'")->fetchColumn()!==0) {
        fwrite(STDERR,"Ledger already exists; no DDL executed.\n"); exit(1);
    }
    $before=hash('sha256',serialize([$pdo->query('SELECT * FROM notification_logs ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),$pdo->query('SELECT * FROM scheduled_notifications ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)]));
    $stage='approved-create';
    $pdo->exec($sql);
    $stage='history-verification';
    $after=hash('sha256',serialize([$pdo->query('SELECT * FROM notification_logs ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),$pdo->query('SELECT * FROM scheduled_notifications ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)]));
    if (!hash_equals($before,$after)) throw new RuntimeException();
    echo 'Installed approved additive ledger on isolated functional database. MariaDB version: ', $version, "\nExisting notification histories unchanged.\n";
} catch (Throwable $e) { fwrite(STDERR,'Synthetic ledger installation failed at ' . $stage . ($e instanceof PDOException ? ' [SQLSTATE ' . preg_replace('/[^A-Z0-9]/','',(string)$e->getCode()) . ']' : '') . "; no fallback or additional migration attempted.\n"); exit(1); }
