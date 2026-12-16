<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }

// Intentionally independent of application getDatabase(): fixed main DB,
// fixed isolated port, and SELECT statements only. Never print row contents.
$pdo = new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_db;charset=utf8mb4',
    getenv('OROCONNECT_SNAPSHOT_DB_USER') ?: 'root', (string) (getenv('OROCONNECT_SNAPSHOT_DB_PASS') ?: ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$identity = $pdo->query('SELECT @@port AS port, DATABASE() AS db, @@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
if ((int) $identity['port'] !== 3307 || $identity['db'] !== 'oroconnect_db'
    || strtolower(str_replace('\\', '/', $identity['datadir'])) !== 'c:/users/user/documents/oroconnect_recovery_isolated_3307/data/') {
    throw new RuntimeException('Main database server identity refused.');
}
$tables = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
$counts = [];
$digest = hash_init('sha256');
foreach ($tables as $table) {
    if (!preg_match('/^[a-zA-Z0-9_]+$/D', $table)) { throw new RuntimeException('Unexpected table identifier.'); }
    $rows = $pdo->query('SELECT * FROM `' . $table . '`')->fetchAll(PDO::FETCH_ASSOC);
    $counts[$table] = count($rows);
    $hashes = array_map(static fn(array $row): string => hash('sha256', serialize($row)), $rows);
    sort($hashes, SORT_STRING);
    hash_update($digest, $table . ':' . implode('', $hashes));
}
$result = [
    'server' => $identity,
    'tables' => count($tables),
    'official_residents' => (int) $pdo->query("SELECT COUNT(*) FROM residents WHERE record_source='existing_system' AND masterlist_status='active'")->fetchColumn(),
    'administrators' => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn(),
    'official_resident_user_links' => (int) $pdo->query("SELECT COUNT(*) FROM residents WHERE record_source='existing_system' AND masterlist_status='active' AND user_id IS NOT NULL")->fetchColumn(),
    'dangling_resident_user_links' => (int) $pdo->query('SELECT COUNT(*) FROM residents r LEFT JOIN users u ON u.id=r.user_id WHERE r.user_id IS NOT NULL AND u.id IS NULL')->fetchColumn(),
    'table_counts' => $counts,
    'content_sha256' => hash_final($digest),
];
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
if ($result['tables'] !== 24 || $result['official_residents'] !== 1977 || $result['administrators'] < 1
    || $result['official_resident_user_links'] !== 0 || $result['dangling_resident_user_links'] !== 0) { exit(1); }
if (isset($argv[1]) && !hash_equals($argv[1], $result['content_sha256'])) {
    fwrite(STDERR, "FAIL: main database content differs from supplied baseline.\n"); exit(1);
}
