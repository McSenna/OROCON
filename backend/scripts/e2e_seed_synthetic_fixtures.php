<?php

declare(strict_types=1);

require_once __DIR__ . '/../helpers/MaintenanceScript.php';
if (!MaintenanceScript::enter(__FILE__, true, true)) {
    return;
}

/**
 * OROCONNECT Phase 2D.2A - synthetic fixture seeding (CLI only, TEST DB ONLY).
 *
 * Inserts ONLY fictional fixtures into `oroconnect_e2e_test` using the
 * dedicated least-privilege test account:
 *   - one test administrator (fictional credentials, @example.test)
 *   - one uniquely matching unlinked resident (POSSIBLE_MATCH case)
 *   - no row for the no-match case (absence IS the fixture)
 *   - two ambiguous rows sharing one 5-field identity (AMBIGUOUS_MATCH case)
 *   - one already-linked resident + owner account (ALREADY_LINKED case)
 *
 * Safeguards: refuses non-CLI, refuses any database other than the disposable
 * test database, refuses to seed twice, never touches the main database, and
 * never uses real names, IDs, photos, or the official masterlist.
 */

const E2E_SEED_DB = 'oroconnect_e2e_test';

function seedFail(string $message): never
{
    fwrite(STDERR, '[e2e-seed] FAILED: ' . $message . PHP_EOL);
    exit(1);
}

function seedSay(string $message): void
{
    fwrite(STDOUT, '[e2e-seed] ' . $message . PHP_EOL);
}

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}

$configPath = __DIR__ . '/../config/e2e_test.local.php';
if (!is_file($configPath)) {
    seedFail('Machine-local test config missing. Run e2e_setup_test_database.php first.');
}
$config = require $configPath;
if (!is_array($config) || ($config['db_name'] ?? '') !== E2E_SEED_DB) {
    seedFail('Test config does not target the disposable test database. STOP.');
}

try {
    $pdo = new PDO(
        sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $config['db_host'],
            $config['db_port'],
            $config['db_name']
        ),
        $config['db_user'],
        $config['db_pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
} catch (Throwable $e) {
    seedFail('Cannot connect with the dedicated test account: ' . $e->getMessage());
}

if ((string) $pdo->query('SELECT DATABASE()')->fetchColumn() !== E2E_SEED_DB) {
    seedFail('Connected database is not the disposable test database. STOP.');
}

$users = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$residents = (int) $pdo->query('SELECT COUNT(*) FROM residents')->fetchColumn();
$baseAdmin = $pdo->query("SELECT email FROM users WHERE email = 'admin@oroconnect.local' LIMIT 1")->fetchColumn();
// Clean schema basis = exactly the schema-seeded System Admin row, zero residents.
if ($users !== 1 || $baseAdmin !== 'admin@oroconnect.local' || $residents !== 0) {
    seedFail('Test database is not at the clean schema basis (users=' . $users . ', residents=' . $residents . '). Refusing to seed twice. STOP.');
}

// Fictional temp passwords for the LOCAL test db only (never real credentials).
$adminPassword = password_hash('E2Eadmin!test01', PASSWORD_DEFAULT);
$ownerPassword = password_hash('E2Eowner!test01', PASSWORD_DEFAULT);

$pdo->beginTransaction();
try {
    // 1. Test administrator.
    $adminStmt = $pdo->prepare(
        "INSERT INTO users (name, email, password, role, phone_number, verification_status)
         VALUES ('E2E Test Admin', 'e2e.admin@example.test', :password, 'admin', '09000000001', 'verified')"
    );
    $adminStmt->execute([':password' => $adminPassword]);
    $adminId = (int) $pdo->lastInsertId();

    // 2. Uniquely matching unlinked resident (single official candidate).
    $uniqueStmt = $pdo->prepare(
        "INSERT INTO residents
            (user_id, first_name, middle_name, last_name, suffix, birthdate, address, purok,
             contact_number, record_source, masterlist_status, verification_status)
         VALUES (NULL, 'E2E', 'Unique', 'Matchy', 'Jr.', '1990-01-15',
                 'E2E Synthetic Street 1', 'Purok 90', '09000000002',
                 'admin_entry', 'active', 'pending')"
    );
    $uniqueStmt->execute();
    $uniqueId = (int) $pdo->lastInsertId();

    // 3. No-match case needs no row: applicant 'E2E NoMatch Zzzquill' matches nothing.

    // 4. Ambiguous pair: two rows, identical five-field identity.
    $ambigStmt = $pdo->prepare(
        "INSERT INTO residents
            (user_id, first_name, middle_name, last_name, suffix, birthdate, address, purok,
             contact_number, record_source, masterlist_status, verification_status)
         VALUES (NULL, 'E2E', 'Ambig', 'Twins', NULL, '1992-05-20',
                 'E2E Synthetic Street 2', 'Purok 91', '09000000003',
                 'admin_entry', 'active', 'pending')"
    );
    $ambigStmt->execute();
    $ambigIdA = (int) $pdo->lastInsertId();
    $ambigStmt->execute();
    $ambigIdB = (int) $pdo->lastInsertId();

    // 5. Already-linked resident + synthetic owner account.
    $ownerStmt = $pdo->prepare(
        "INSERT INTO users (name, email, password, role, phone_number, verification_status)
         VALUES ('E2E Linked Owner', 'e2e.linked.owner@example.test', :password, 'resident', '09000000005', 'verified')"
    );
    $ownerStmt->execute([':password' => $ownerPassword]);
    $ownerId = (int) $pdo->lastInsertId();
    $linkedStmt = $pdo->prepare(
        "INSERT INTO residents
            (user_id, first_name, middle_name, last_name, suffix, birthdate, address, purok,
             contact_number, record_source, masterlist_status, verification_status)
         VALUES (:user_id, 'E2E', 'Linked', 'Solo', 'Jr.', '1988-11-30',
                 'E2E Synthetic Street 3', 'Purok 92', '09000000005',
                 'admin_entry', 'active', 'verified')"
    );
    $linkedStmt->execute([':user_id' => $ownerId]);
    $linkedId = (int) $pdo->lastInsertId();

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    seedFail('Fixture insert failed and was rolled back: ' . $e->getMessage());
}

seedSay('Seeded test admin id=' . $adminId . ' (e2e.admin@example.test).');
seedSay('Seeded unique-match resident id=' . $uniqueId . ' (E2E Unique Matchy Jr., Purok 90).');
seedSay('No-match fixture: no row by design (E2E NoMatch Zzzquill matches nothing).');
seedSay('Seeded ambiguous pair ids=' . $ambigIdA . ',' . $ambigIdB . ' (E2E Ambig Twins, Purok 91).');
seedSay('Seeded already-linked resident id=' . $linkedId . ' owned by user id=' . $ownerId . '.');
seedSay('Done. No real data used; main database untouched.');
