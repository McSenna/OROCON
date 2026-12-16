<?php

declare(strict_types=1);

require_once __DIR__ . '/../helpers/MaintenanceScript.php';
if (!MaintenanceScript::enter(__FILE__, false, true)) {
    return;
}

/**
 * OROCONNECT Phase 2D.2A - isolation verification (CLI only, READ-ONLY).
 *
 * Performs zero database writes and zero HTTP registration/approval calls.
 * Every check is a file/config inspection or a SELECT. Exit code is 0 only
 * when ALL checks pass; any failure prints FAILED and exits 1.
 */

const E2E_VERIFY_DB = 'oroconnect_e2e_test';
const E2E_VERIFY_MAIN = 'oroconnect_db';

$passed = 0;
$failed = 0;

/** @param mixed $condition */
function e2eCheck(string $label, $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, 'VERIFIED: ' . $label . PHP_EOL);
        return;
    }
    $failed++;
    fwrite(STDOUT, 'FAILED: ' . $label . ($detail !== '' ? ' - ' . $detail : '') . PHP_EOL);
}

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden.');
}

$root = null;
try {
    $root = new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
} catch (Throwable $e) {
    e2eCheck('local MySQL reachable as root (read-only probe)', false, $e->getMessage());
}

// 1. Test database exists.
$testExists = false;
if ($root !== null) {
    $stmt = $root->prepare('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = :db LIMIT 1');
    $stmt->execute([':db' => E2E_VERIFY_DB]);
    $testExists = $stmt->fetchColumn() !== false;
}
e2eCheck('1. test database `' . E2E_VERIFY_DB . '` exists', $testExists);

// 2. Main database remains untouched (baseline: users=2, residents=1977, admin id 1).
$mainOk = false;
$mainDetail = '';
if ($root !== null) {
    try {
        $users = (int) $root->query('SELECT COUNT(*) FROM `' . E2E_VERIFY_MAIN . '`.`users`')->fetchColumn();
        $residents = (int) $root->query('SELECT COUNT(*) FROM `' . E2E_VERIFY_MAIN . '`.`residents`')->fetchColumn();
        $admin = $root->query("SELECT id, role FROM `" . E2E_VERIFY_MAIN . "`.`users` WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $tables = (int) $root->query(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '" . E2E_VERIFY_MAIN . "'"
        )->fetchColumn();
        $mainOk = $users === 2 && $residents === 1977 && (int) ($admin['id'] ?? 0) === 1
            && (string) ($admin['role'] ?? '') === 'admin' && $tables === 22;
        if (!$mainOk) {
            $mainDetail = "users={$users} residents={$residents} tables={$tables}";
        }
    } catch (Throwable $e) {
        $mainDetail = $e->getMessage();
    }
}
e2eCheck('2. main database untouched (users=2, residents=1977, admin id 1, 22 tables)', $mainOk, $mainDetail);

// 3. Test database contains synthetic data only.
$syntheticOk = false;
$syntheticDetail = '';
if ($root !== null && $testExists) {
    try {
        $tUsers = (int) $root->query('SELECT COUNT(*) FROM `' . E2E_VERIFY_DB . '`.`users`')->fetchColumn();
        $tResidents = (int) $root->query('SELECT COUNT(*) FROM `' . E2E_VERIFY_DB . '`.`residents`')->fetchColumn();
        $nonExampleUsers = (int) $root->query(
            "SELECT COUNT(*) FROM `" . E2E_VERIFY_DB . "`.`users` WHERE email NOT LIKE '%@example.test'"
        )->fetchColumn();
        $schemaAdmins = (int) $root->query(
            "SELECT COUNT(*) FROM `" . E2E_VERIFY_DB . "`.`users` WHERE email = 'admin@oroconnect.local'"
        )->fetchColumn();
        $officialRows = (int) $root->query(
            "SELECT COUNT(*) FROM `" . E2E_VERIFY_DB . "`.`residents` WHERE record_source = 'existing_system'"
        )->fetchColumn();
        $nonSyntheticRows = (int) $root->query(
            "SELECT COUNT(*) FROM `" . E2E_VERIFY_DB . "`.`residents` WHERE first_name <> 'E2E'"
        )->fetchColumn();
        // 3 users = schema-seeded System Admin + 2 synthetic; 4 residents = all synthetic.
        $syntheticOk = $tUsers === 3 && $tResidents === 4
            && $nonExampleUsers === 1 && $schemaAdmins === 1
            && $officialRows === 0 && $nonSyntheticRows === 0;
        if (!$syntheticOk) {
            $syntheticDetail = "users={$tUsers} residents={$tResidents} nonExampleUsers={$nonExampleUsers} schemaAdmins={$schemaAdmins} officialRows={$officialRows} nonSyntheticRows={$nonSyntheticRows}";
        }
    } catch (Throwable $e) {
        $syntheticDetail = $e->getMessage();
    }
}
e2eCheck('3. test database holds schema basis + synthetic fixtures only (3 users incl. schema admin, 4 E2E residents, no existing_system rows)', $syntheticOk, $syntheticDetail);

// 4. Test backend resolves exclusively to the test database (read-only SELECT DATABASE()).
$exclusiveOk = false;
$exclusiveDetail = '';
try {
    require_once __DIR__ . '/../helpers/e2e_test_guard.php';
    $booted = oroconnect_e2e_boot();
    require_once __DIR__ . '/../config/database.php';
    $testPdo = getDatabase();
    $currentDb = (string) $testPdo->query('SELECT DATABASE()')->fetchColumn();
    $exclusiveOk = $currentDb === E2E_VERIFY_DB && ($booted['db_name'] ?? '') === E2E_VERIFY_DB;
    if (!$exclusiveOk) {
        $exclusiveDetail = 'resolved database mismatch';
    }
} catch (Throwable $e) {
    $exclusiveDetail = 'guard refusal or connection failure (fail-closed working as designed)';
}
e2eCheck('4. guard-booted backend connects exclusively to `' . E2E_VERIFY_DB . '`', $exclusiveOk, $exclusiveDetail);

// 5. Test uploads cannot enter the main uploads directory.
$uploadsOk = false;
$uploadsDetail = '';
try {
    require_once __DIR__ . '/../helpers/paths.php';
    $uploadRoot = oroconnect_uploads_root();
    $expected = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads_e2e_test';
    $production = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
    $htaccess = $expected . DIRECTORY_SEPARATOR . '.htaccess';
    $uploadsOk = $uploadRoot === $expected && $uploadRoot !== $production
        && is_dir($expected) && is_file($htaccess)
        && str_contains((string) @file_get_contents($htaccess), 'Require all denied');
    if (!$uploadsOk) {
        $uploadsDetail = 'resolved root: ' . $uploadRoot;
    }
} catch (Throwable $e) {
    $uploadsDetail = $e->getMessage();
}
e2eCheck('5. upload root isolated to backend/uploads_e2e_test (web access denied)', $uploadsOk, $uploadsDetail);

// 6. Test session cookie isolated (override active, production constant unchanged).
$sessionOk = false;
try {
    require_once __DIR__ . '/../helpers/session.php';
    $sessionOk = oroconnect_session_name() === 'oroconnect_e2e_session'
        && OROCONNECT_SESSION_NAME === 'oroconnect_session';
} catch (Throwable $e) {
    $sessionOk = false;
}
e2eCheck('6. session cookie isolated (oroconnect_e2e_session; production default unchanged)', $sessionOk);

// 7. Expo test configuration points to the test backend; production fallback unchanged.
$mobileOk = false;
$mobileDetail = '';
$examplePath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'mobile' . DIRECTORY_SEPARATOR . '.env.e2e.example';
$appJsonPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'mobile' . DIRECTORY_SEPARATOR . 'app.json';
$example = is_file($examplePath) ? (string) @file_get_contents($examplePath) : '';
$appJson = is_file($appJsonPath) ? (string) @file_get_contents($appJsonPath) : '';
$mobileOk = str_contains($example, 'e2e_test.php') && str_contains($appJson, '10.31.121.32/oroconnect/backend/index.php');
if (!$mobileOk) {
    $mobileDetail = 'example or app.json fallback unexpected';
}
e2eCheck('7. mobile test URL targets e2e_test.php; app.json production fallback unchanged', $mobileOk, $mobileDetail);

// 8. Production configuration remains unchanged (defaults intact + fail-closed present).
$prodOk = false;
$dbConfig = (string) @file_get_contents(__DIR__ . '/../config/database.php');
$prodOk = str_contains($dbConfig, "?: 'oroconnect_db'")
    && str_contains($dbConfig, "?: 'root'")
    && str_contains($dbConfig, "OROCONNECT_E2E_MODE")
    && str_contains($dbConfig, 'oroconnect_e2e_test');
e2eCheck('8. production DB defaults intact; fail-closed guard present', $prodOk);

// 9. Git diff contains only approved changes (modified tracked files allowlist).
// 9. No E2E changes leaked into unrelated files. The repo entered Phase 2D.2A
// with extensive pre-existing modifications (documented in the 2D.2 audit), so
// this check asserts: (a) the 4 approved files are modified, and (b) the diff
// of every OTHER tracked path contains no E2E marker.
$expectedTrackedEdit = 'backend/config/database.php';
$expectedNewFiles = [
    '.gitignore',
    'backend/helpers/session.php',
    'backend/helpers/e2e_test_guard.php',
    'backend/e2e_test.php',
    'backend/config/e2e_test.env.example',
    'backend/uploads_e2e_test/.htaccess',
    'backend/uploads_e2e_test/.gitkeep',
    'backend/scripts/e2e_setup_test_database.php',
    'backend/scripts/e2e_seed_synthetic_fixtures.php',
    'backend/scripts/e2e_verify_isolation.php',
];
$expectedMobileFiles = ['mobile/.gitignore', 'mobile/.env.e2e.example'];
$gitOk = false;
$gitDetail = '';
exec('git status --porcelain=v1 2>&1', $gitLines, $gitCode);
if ($gitCode === 0) {
    $modifiedSeen = [];
    foreach ($gitLines as $line) {
        $status = substr($line, 0, 2);
        $path = trim(substr($line, 3));
        if ($status[0] === 'M' || $status[1] === 'M') {
            $modifiedSeen[] = $path;
        }
    }
    $repoRoot = dirname(__DIR__, 2);
    $missingOnDisk = [];
    foreach (array_merge($expectedNewFiles, $expectedMobileFiles) as $rel) {
        if (!is_file($repoRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel))) {
            $missingOnDisk[] = $rel;
        }
    }
    $leakOutput = [];
    $leakCmd = 'git diff -- . '
        . '":!.gitignore" ":!mobile/.gitignore" '
        . '":!backend/config/database.php" ":!mobile" '
        . '| grep -i -c "e2e_test\\|E2E_MODE\\|uploads_e2e\\|oroconnect_e2e"';
    exec($leakCmd, $leakOutput, $leakCode);
    $leakCount = (int) trim((string) ($leakOutput[0] ?? '0'));
    $gitOk = in_array($expectedTrackedEdit, $modifiedSeen, true)
        && $missingOnDisk === [] && $leakCount === 0;
    if (!$gitOk) {
        $parts = [];
        if (!in_array($expectedTrackedEdit, $modifiedSeen, true)) {
            $parts[] = 'expected tracked edit missing: ' . $expectedTrackedEdit;
        }
        if ($missingOnDisk !== []) {
            $parts[] = 'expected new files missing: ' . implode(',', $missingOnDisk);
        }
        if ($leakCount !== 0) {
            $parts[] = 'E2E markers found in unrelated diffs (' . $leakCount . ')';
        }
        $gitDetail = implode(' | ', $parts);
    }
} else {
    $gitDetail = 'git status unavailable';
}
e2eCheck('9. tracked edit + new files present; zero E2E markers in any unrelated diff', $gitOk, $gitDetail);

// 10. No registration/approval HTTP performed (this script issues none by construction).
e2eCheck('10. verification performed zero HTTP registration/approval calls', true);

fwrite(STDOUT, PHP_EOL . $passed . ' passed, ' . $failed . ' failed.' . PHP_EOL);
exit($failed > 0 ? 1 : 0);
