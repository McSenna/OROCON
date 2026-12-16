<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/../../helpers/func_test_guard.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/AcceptanceExecutionGate.php';

/** Fail closed before any test may mutate the existing synthetic database. */
function oc05FunctionalDatabase(): PDO
{
    // Default deny. This never enables staging or retargets the legacy connector.
    AcceptanceExecutionGate::requireLegacy('database');
    static $verifiedConnection=null;
    // Do not even query a connection initialized before this guarded helper.
    // Preserve the shared singleton for transaction visibility in legacy suites.
    $statics=(new ReflectionFunction('getDatabase'))->getStaticVariables();
    AcceptanceExecutionGate::assertCachedConnection($statics,$verifiedConnection);
    $config = oroconnect_func_boot();
    if ($config['db_host'] !== '127.0.0.1' || $config['db_port'] !== '3307'
        || $config['db_name'] !== 'oroconnect_func_test' || $config['db_user'] !== 'oroconnect_func') {
        throw new RuntimeException('Synthetic test target refused.');
    }
    $pdo = getDatabase();
    $identity = $pdo->query('SELECT @@port AS port, DATABASE() AS db, @@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
    if (!is_array($identity) || (int) ($identity['port']??0) !== 3307 || ($identity['db']??null) !== 'oroconnect_func_test'
        || strtolower(str_replace('\\', '/', (string)($identity['datadir']??''))) !== 'c:/users/user/documents/oroconnect_recovery_isolated_3307/data/') {
        throw new RuntimeException('Synthetic server identity refused.');
    }
    $unsafe = $pdo->query("SELECT
        (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' AND (engine IS NULL OR engine<>'InnoDB')) +
        (SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema=DATABASE()) +
        (SELECT COUNT(*) FROM information_schema.key_column_usage WHERE (table_schema=DATABASE() AND referenced_table_schema IS NOT NULL AND referenced_table_schema<>DATABASE()) OR (referenced_table_schema=DATABASE() AND table_schema<>DATABASE()))")->fetchColumn();
    if ($unsafe === false || (int) $unsafe !== 0) { throw new RuntimeException('Synthetic database isolation or rollback safety refused.'); }
    $verifiedConnection=$pdo;
    return $pdo;
}
