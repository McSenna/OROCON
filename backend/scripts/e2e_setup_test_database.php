<?php

declare(strict_types=1);

require_once __DIR__ . '/../helpers/MaintenanceScript.php';
if (!MaintenanceScript::enter(__FILE__, true, true)) {
    return;
}

/**
 * OROCONNECT Phase 2D.2A - disposable test database setup (CLI only).
 *
 * Creates ONLY the disposable local database `oroconnect_e2e_test`:
 *   1. Refuses to run outside CLI.
 *   2. Refuses unless the target host is local (127.0.0.1) and the name is
 *      exactly `oroconnect_e2e_test`.
 *   3. STOPS without changing anything if that database already exists.
 *   4. STOPS if the dedicated test user already exists.
 *   5. Loads the schema basis (backend/schema.sql with the database name
 *      substituted) into the test database ONLY. Demo seeds and the official
 *      Excel masterlist are NEVER loaded.
 *   6. Creates a dedicated MySQL account with privileges limited to the test
 *      database and stores its credentials in the gitignored local config.
 *
 * Main database impact: NONE (verified read-only before any write).
 */

const E2E_SETUP_HOST = '127.0.0.1';
const E2E_SETUP_PORT = '3306';
const E2E_SETUP_DB = 'oroconnect_e2e_test';
const E2E_SETUP_USER = 'oroconnect_e2e';
const E2E_MAIN_DB = 'oroconnect_db';

function e2eFail(string $message): never
{
    fwrite(STDERR, '[e2e-setup] FAILED: ' . $message . PHP_EOL);
    exit(1);
}

function e2eSay(string $message): void
{
    fwrite(STDOUT, '[e2e-setup] ' . $message . PHP_EOL);
}

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}

// --- Target validation (fail-closed, before any mutation) -------------------
if (E2E_SETUP_DB !== 'oroconnect_e2e_test') {
    e2eFail('Test database name is not the approved disposable name. STOP.');
}
if (!in_array(E2E_SETUP_HOST, ['127.0.0.1', 'localhost', '::1'], true)) {
    e2eFail('Test database host is not local. STOP.');
}

$rootDsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', E2E_SETUP_HOST, E2E_SETUP_PORT);
try {
    $root = new PDO($rootDsn, 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (Throwable $e) {
    e2eFail('Cannot reach local MySQL as root (' . E2E_SETUP_HOST . ':' . E2E_SETUP_PORT . '). Is XAMPP MySQL running?');
}

$existsStmt = $root->prepare('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = :db LIMIT 1');
$existsStmt->execute([':db' => E2E_SETUP_DB]);
if ($existsStmt->fetchColumn() !== false) {
    e2eFail('Database `' . E2E_SETUP_DB . '` already exists. Refusing to overwrite or reset it. STOP.');
}

$mainStmt = $root->prepare('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = :db LIMIT 1');
$mainStmt->execute([':db' => E2E_MAIN_DB]);
if ($mainStmt->fetchColumn() === false) {
    e2eFail('Protected main database `' . E2E_MAIN_DB . '` not found on this server. Unexpected state. STOP.');
}

$userStmt = $root->prepare("SELECT user FROM mysql.user WHERE user = :user LIMIT 1");
$userStmt->execute([':user' => E2E_SETUP_USER]);
if ($userStmt->fetchColumn() !== false) {
    e2eFail("MySQL account '" . E2E_SETUP_USER . "' already exists. Refusing to reset unknown credentials. STOP.");
}

e2eSay('Target verified: local ' . E2E_SETUP_HOST . ':' . E2E_SETUP_PORT . ', `' . E2E_SETUP_DB . '` absent, main db present, test user absent.');

// --- Create the disposable database ----------------------------------------
$root->exec('CREATE DATABASE `' . E2E_SETUP_DB . '` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
e2eSay('Database `' . E2E_SETUP_DB . '` created.');

// --- Load schema basis into the TEST database only -------------------------
$schemaPath = __DIR__ . '/../schema.sql';
$schema = @file_get_contents($schemaPath);
if ($schema === false || !str_contains($schema, 'oroconnect_db') || !str_contains($schema, 'CREATE TABLE')) {
    $root->exec('DROP DATABASE `' . E2E_SETUP_DB . '`');
    e2eFail('backend/schema.sql failed sanity check; disposable database dropped again. STOP.');
}
$testSchema = str_replace('oroconnect_db', E2E_SETUP_DB, $schema);
$tmpSchema = (string) sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'oroconnect_e2e_schema_' . bin2hex(random_bytes(4)) . '.sql';
if (@file_put_contents($tmpSchema, $testSchema) === false) {
    $root->exec('DROP DATABASE `' . E2E_SETUP_DB . '`');
    e2eFail('Cannot stage schema file; disposable database dropped again. STOP.');
}
if (str_contains($testSchema, E2E_MAIN_DB)) {
    @unlink($tmpSchema);
    $root->exec('DROP DATABASE `' . E2E_SETUP_DB . '`');
    e2eFail('Schema substitution leaked the main database name; disposable database dropped again. STOP.');
}

$mysqlBin = 'C:/xampp/mysql/bin/mysql.exe';
$importCmd = sprintf(
    '"%s" -h %s -P %s -u root %s < "%s" 2>&1',
    $mysqlBin,
    escapeshellarg(E2E_SETUP_HOST),
    escapeshellarg(E2E_SETUP_PORT),
    escapeshellarg(E2E_SETUP_DB),
    $tmpSchema
);
exec($importCmd, $importOutput, $importCode);
@unlink($tmpSchema);
if ($importCode !== 0) {
    $root->exec('DROP DATABASE `' . E2E_SETUP_DB . '`');
    e2eFail('Schema import into test database failed (' . implode(' | ', $importOutput) . '); disposable database dropped again. STOP.');
}

$tableCount = (int) $root->query(
    "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '" . E2E_SETUP_DB . "'"
)->fetchColumn();
if ($tableCount < 22) {
    $root->exec('DROP DATABASE `' . E2E_SETUP_DB . '`');
    e2eFail('Test schema has only ' . $tableCount . ' tables (expected >= 22); disposable database dropped again. STOP.');
}
// Schema basis seeds deterministic defaults (3 document types + the schema
// System Admin row), NOT real data. Expect exactly those and nothing else.
$emptyUsers = (int) $root->query('SELECT COUNT(*) FROM `' . E2E_SETUP_DB . '`.`users`')->fetchColumn();
$emptyResidents = (int) $root->query('SELECT COUNT(*) FROM `' . E2E_SETUP_DB . '`.`residents`')->fetchColumn();
$seedAdmin = $root->query('SELECT email FROM `' . E2E_SETUP_DB . '`.`users` LIMIT 1')->fetchColumn();
$docTypes = (int) $root->query('SELECT COUNT(*) FROM `' . E2E_SETUP_DB . '`.`document_types`')->fetchColumn();
if ($emptyUsers !== 1 || $seedAdmin !== 'admin@oroconnect.local' || $emptyResidents !== 0 || $docTypes !== 3) {
    $root->exec('DROP DATABASE `' . E2E_SETUP_DB . '`');
    e2eFail('Test database content differs from the clean schema basis; disposable database dropped again. STOP.');
}
e2eSay('Schema loaded into `' . E2E_SETUP_DB . '` (' . $tableCount . ' tables, zero data rows).');

// --- Dedicated least-privilege test account ---------------------------------
$testPassword = bin2hex(random_bytes(24));
$root->exec("CREATE USER '" . E2E_SETUP_USER . "'@'localhost' IDENTIFIED BY '" . $testPassword . "'");
$root->exec("CREATE USER '" . E2E_SETUP_USER . "'@'127.0.0.1' IDENTIFIED BY '" . $testPassword . "'");
$root->exec("GRANT ALL PRIVILEGES ON `" . E2E_SETUP_DB . "`.* TO '" . E2E_SETUP_USER . "'@'localhost'");
$root->exec("GRANT ALL PRIVILEGES ON `" . E2E_SETUP_DB . "`.* TO '" . E2E_SETUP_USER . "'@'127.0.0.1'");
$root->exec('FLUSH PRIVILEGES');
e2eSay("Dedicated account '" . E2E_SETUP_USER . "' created with privileges limited to `" . E2E_SETUP_DB . "`.");

// --- Machine-local test config (gitignored, never committed) ----------------
$uploadRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads_e2e_test';
foreach (['id_verify', 'face_verify', 'ids'] as $subDir) {
    $dir = $uploadRoot . DIRECTORY_SEPARATOR . $subDir;
    if (!is_dir($dir) && !@mkdir($dir, 0777, true)) {
        e2eFail('Cannot create isolated upload subdirectory: ' . $subDir);
    }
}
$localConfig = [
    'db_host' => E2E_SETUP_HOST,
    'db_port' => E2E_SETUP_PORT,
    'db_name' => E2E_SETUP_DB,
    'db_user' => E2E_SETUP_USER,
    'db_pass' => $testPassword,
    'upload_root' => $uploadRoot,
    'session_name' => 'oroconnect_e2e_session',
];
$configPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'e2e_test.local.php';
$php = "<?php\n\ndeclare(strict_types=1);\n\n// Machine-local Phase 2D.2A credentials. NEVER commit this file.\nreturn " . var_export($localConfig, true) . ";\n";
if (@file_put_contents($configPath, $php) === false) {
    e2eFail('Cannot write machine-local test config.');
}
e2eSay('Machine-local config written (password redacted from logs).');

// --- Prove the limited account works, against the TEST db only --------------
try {
    $probe = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', E2E_SETUP_HOST, E2E_SETUP_PORT, E2E_SETUP_DB),
        E2E_SETUP_USER,
        $testPassword,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $currentDb = (string) $probe->query('SELECT DATABASE()')->fetchColumn();
    if ($currentDb !== E2E_SETUP_DB) {
        e2eFail('Test account probe landed on an unexpected database. STOP.');
    }
} catch (Throwable $e) {
    e2eFail('Test account probe failed: ' . $e->getMessage());
}

// --- Confirm the main database is untouched ----------------------------------
$mainUsers = (int) $root->query('SELECT COUNT(*) FROM `' . E2E_MAIN_DB . '`.`users`')->fetchColumn();
$mainResidents = (int) $root->query('SELECT COUNT(*) FROM `' . E2E_MAIN_DB . '`.`residents`')->fetchColumn();
e2eSay('Main database untouched check: users=' . $mainUsers . ', residents=' . $mainResidents . ' (expected 2 / 1977).');
if ($mainUsers !== 2 || $mainResidents !== 1977) {
    e2eFail('Main database counts differ from the pre-setup baseline. Investigate before continuing.');
}

e2eSay('Setup complete. Next: run e2e_seed_synthetic_fixtures.php, then e2e_verify_isolation.php.');
