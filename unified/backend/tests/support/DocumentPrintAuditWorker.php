<?php
declare(strict_types=1);
// Isolated SQLite only. Never loads the application's real database/configuration.
if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== ['sqlite'] || extension_loaded('curl')) exit(78);
$base = realpath($argv[1] ?? '');
$fixture = json_decode((string) file_get_contents($argv[2] ?? ''), true);
if (!$base || basename($base) !== 'sandbox' || !is_array($fixture)) exit(78);
ini_set('error_log', $base.'/worker-errors.log');
ini_set('log_errors', '1');
final class PrintAuditPdo extends PDO
{
    public bool $readOnly = false;
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->readOnly && !preg_match('/^\s*SELECT\b/i', $query)) throw new RuntimeException('Unexpected print write.');
        return parent::prepare($query, $options);
    }
    public function exec(string $statement): int|false
    {
        if ($this->readOnly) throw new RuntimeException('Unexpected print write.');
        return parent::exec($statement);
    }
}
$db = new PrintAuditPdo('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$fields = ['first_name','middle_name','last_name','suffix','address','house_no','birthdate','place_of_birth','gender','civil_status','height','weight','weight_unit','educational_attainment','purok'];
$db->exec('CREATE TABLE residents (id INTEGER PRIMARY KEY, user_id INTEGER, '.implode(',', array_map(static fn($f) => $f.' TEXT', $fields)).')');
$db->exec('CREATE TABLE document_requests (id INTEGER PRIMARY KEY, resident_id INTEGER, user_id INTEGER, document_type TEXT, purpose TEXT, status TEXT)');
if (!($fixture['omit_resident'] ?? false)) {
    $s = $db->prepare('INSERT INTO residents VALUES ('.implode(',', array_fill(0,count($fields)+2,'?')).')');
    $s->execute(array_merge([202,array_key_exists('resident_account_id',$fixture)?$fixture['resident_account_id']:101], array_map(static fn($f) => $fixture['resident'][$f] ?? null, $fields)));
}
if (!($fixture['omit_request'] ?? false)) {
    $db->prepare('INSERT INTO document_requests VALUES (42,?,?,?,?,?)')->execute([
        $fixture['resident_id'] ?? (($fixture['null_resident'] ?? false) ? null : 202),
        array_key_exists('request_account_id',$fixture)?$fixture['request_account_id']:101,
        $fixture['document_type'], $fixture['purpose'] ?? 'Synthetic sample purpose', 'pending',
    ]);
}
$before = $db->query('SELECT total_changes()')->fetchColumn();
$db->readOnly = true;
$GLOBALS['db'] = $db;
$GLOBALS['fixture'] = $fixture;
$GLOBALS['admin_checks'] = 0;
http_response_code(200);
register_shutdown_function(static function() use ($db,$before): void {
    fwrite(STDERR, json_encode(['status'=>http_response_code(),
        'data_unchanged'=>$db->query('SELECT total_changes()')->fetchColumn()===$before,
        'admin_checks'=>$GLOBALS['admin_checks']])."\n");
});
$_SERVER['REQUEST_METHOD'] = $fixture['method'] ?? 'GET';
require $base.'/controllers/DocumentController.php';
$method = $fixture['handler'];
if (!in_array($method,['clearancePdf','certificationPdf','indigencyPdf','clearancePreview'],true)) exit(78);
DocumentController::$method($fixture['id'] ?? 42);
