<?php

declare(strict_types=1);

require_once __DIR__ . '/../services/OfficialMasterlistImportService.php';
require_once __DIR__ . '/../config/database.php';

$passed = 0;
$failed = 0;

function checkImport(string $case, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "PASS: {$case}\n";
        return;
    }
    $failed++;
    echo 'FAIL: ' . $case . ($detail !== '' ? ' - ' . $detail : '') . "\n";
}

function syntheticImportRow(int $sourceRow, string $first, string $last, string $middle, string $suffix, string $purok): array
{
    return [
        'source_row' => $sourceRow,
        'Purok' => $purok,
        'LastName' => $last,
        'FirstName' => $first,
        'MiddleName' => $middle,
        'ExtName' => $suffix,
    ];
    $blankSuffix = OfficialMasterlistImportService::mapWorksheetRow(syntheticImportRow(18, 'SYNTHETIC', 'NOEXT', 'TEST', '', 'Purok 94'));
    checkImport('blank extension stays null rather than being invented', $blankSuffix['suffix'] === null);

    $incompletePlan = OfficialMasterlistImportService::plan([
        syntheticImportRow(19, '', 'Missing', 'Name', '', 'Purok 93'),
    ], []);
    checkImport('incomplete required name values are routed to review', count($incompletePlan['proposed_inserts']) === 0
        && count($incompletePlan['review_required']) === 1);
}

$mapped = OfficialMasterlistImportService::mapWorksheetRow(syntheticImportRow(17, 'SYNTHETIC', 'IMPORT', 'TEST', 'Jr.', 'PUROK 99'));
checkImport('worksheet columns map to resident fields without adding personal data',
    $mapped['source_row'] === 17
    && $mapped['first_name'] === 'SYNTHETIC'
    && $mapped['last_name'] === 'IMPORT'
    && $mapped['middle_name'] === 'TEST'
    && $mapped['suffix'] === 'Jr.'
    && $mapped['purok'] === 'PUROK 99'
    && !array_key_exists('birthdate', $mapped)
    && !array_key_exists('address', $mapped));

$syntheticRows = [
    syntheticImportRow(3, 'SYNTHETIC', 'UNIQUE', 'CASE', '', 'Purok 98'),
    syntheticImportRow(4, ' Synthetic ', ' Unique ', ' Case ', 'None', ' PUROK   98 '),
    syntheticImportRow(5, 'Different', 'Fixture', 'Only', '', 'Purok 97'),
];
$plan = OfficialMasterlistImportService::plan($syntheticRows, []);
checkImport('duplicate source identities are grouped for review, not imported',
    count($plan['proposed_inserts']) === 1
    && count($plan['review_required']) === 1
    && $plan['review_required'][0]['reason'] === 'duplicate_identity_in_workbook'
    && $plan['review_required'][0]['source_rows'] === [3, 4]);

$existing = [
    'id' => 777001,
    'user_id' => null,
    'first_name' => 'DIFFERENT',
    'middle_name' => 'ONLY',
    'last_name' => 'FIXTURE',
    'suffix' => null,
    'purok' => 'Purok 97',
    'record_source' => 'existing_system',
    'masterlist_status' => 'active',
];
$firstPlan = OfficialMasterlistImportService::plan([
    syntheticImportRow(6, 'SYNTHETIC', 'REPEAT', 'TEST', '', 'Purok 96'),
], []);
$pdo = getDatabase();
$pdo->beginTransaction();
try {
    $beforeCount = (int) $pdo->query('SELECT COUNT(*) FROM residents')->fetchColumn();
    checkImport('synthetic unique row plans one insert', count($firstPlan['proposed_inserts']) === 1);
        $pdoSecond = new PDO(
            'mysql:host=127.0.0.1;port=3306;dbname=oroconnect_db;charset=utf8mb4',
            'root',
            '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
        );
        checkImport('first importer acquires the shared advisory lock', OfficialMasterlistImportService::acquireImportLock($pdo, 1));
        checkImport('concurrent importer cannot acquire the same lock', !OfficialMasterlistImportService::acquireImportLock($pdoSecond, 0));
        OfficialMasterlistImportService::releaseImportLock($pdo);
        checkImport('waiting importer can acquire lock after release', OfficialMasterlistImportService::acquireImportLock($pdoSecond, 0));
        OfficialMasterlistImportService::releaseImportLock($pdoSecond);
    $inserted = OfficialMasterlistImportService::insert($pdo, $firstPlan['proposed_inserts']);
    $afterInsertCount = (int) $pdo->query('SELECT COUNT(*) FROM residents')->fetchColumn();
    $rerunResidents = $pdo->query(
        'SELECT id, user_id, first_name, middle_name, last_name, suffix, purok,
                record_source, masterlist_status FROM residents'
    )->fetchAll(PDO::FETCH_ASSOC);
    $secondPlan = OfficialMasterlistImportService::plan([
        syntheticImportRow(6, 'SYNTHETIC', 'REPEAT', 'TEST', '', 'Purok 96'),
    ], $rerunResidents);
    checkImport('first synthetic execution inserts one unlinked active official row',
        $inserted === 1 && $afterInsertCount === $beforeCount + 1
        && $rerunResidents[array_key_last($rerunResidents)]['record_source'] === 'existing_system'
        && $rerunResidents[array_key_last($rerunResidents)]['masterlist_status'] === 'active'
        && $rerunResidents[array_key_last($rerunResidents)]['user_id'] === null);
    checkImport('repeat execution skips the exact record without another insert',
        count($secondPlan['proposed_inserts']) === 0
        && count($secondPlan['skips']) === 1
        && $secondPlan['skips'][0]['reason'] === 'exact_identity_already_exists');

    $matching = ResidentMatchingService::classifyCandidates([
        'first_name' => 'synthetic',
        'middle_name' => 'test',
        'last_name' => 'repeat',
        'suffix' => 'None',
        'purok' => 'PUROK 96',
    ], [$rerunResidents[array_key_last($rerunResidents)]]);
    checkImport('imported official row remains compatible with Phase 2A matching',
        $matching['classification'] === ResidentMatchingService::POSSIBLE_MATCH
        && $matching['strong_candidate_count'] === 1);

    $duplicateExisting = [$existing, [...$existing, 'id' => 777002]];
    $duplicatePlan = OfficialMasterlistImportService::plan([
        syntheticImportRow(7, 'Different', 'Fixture', 'Only', '', 'Purok 97'),
    ], $duplicateExisting);
    checkImport('duplicate existing resident identity is held for review',
        count($duplicatePlan['proposed_inserts']) === 0
        && $duplicatePlan['review_required'][0]['reason'] === 'multiple_existing_resident_records');

    $pdo->rollBack();
    checkImport('transaction rollback removes synthetic import row',
        (int) $pdo->query('SELECT COUNT(*) FROM residents')->fetchColumn() === $beforeCount);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    checkImport('rollback and idempotency checks completed', false, $e->getMessage());
}

$ambiguous = OfficialMasterlistImportService::plan([
    syntheticImportRow(8, 'ONLINE', 'COLLISION', 'TEST', '', 'Purok 95'),
], [[
    'id' => 777003,
    'user_id' => 44,
    'first_name' => 'ONLINE',
    'middle_name' => 'TEST',
    'last_name' => 'COLLISION',
    'suffix' => null,
    'purok' => 'PUROK 95',
    'record_source' => 'online_registration',
    'masterlist_status' => 'active',
]]);
checkImport('exact match to a non-official resident is held for review',
    count($ambiguous['proposed_inserts']) === 0
    && $ambiguous['review_required'][0]['reason'] === 'existing_exact_identity_not_active_official_masterlist');

echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);