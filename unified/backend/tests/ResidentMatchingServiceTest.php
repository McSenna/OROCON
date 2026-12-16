<?php
/**
 * OROCONNECT - deterministic resident matching checks (four comparison fields).
 *
 * Matching compares LastName, FirstName, MiddleName and ExtName (suffix)
 * ignoring case/whitespace, without granting identity authority. Purok and Barangay are
 * resident attributes only and never influence matching. Blank matches
 * blank only; a missing MiddleName or ExtName is never a wildcard.
 *
 * Pure classification checks use synthetic candidate rows. The live database
 * section uses one synthetic fixture inside a rolled-back transaction.
 */

declare(strict_types=1);

require_once __DIR__ . '/../services/ResidentMatchingService.php';
// The default historical database mode still requires its own authorization.
// --pure never loads the functional bootstrap, credentials or evidence.
$pure = ($argv[1] ?? '') === '--pure';
if (!$pure) require_once __DIR__ . '/support/FunctionalDatabase.php';

$passed = 0;
$failed = 0;

function expectMatch(string $case, string $actual, string $expected): void
{
    global $passed, $failed;
    if ($actual === $expected) {
        $passed++;
        echo "PASS: {$case}\n";
        return;
    }
    $failed++;
    echo "FAIL: {$case} expected {$expected}, got {$actual}\n";
}

function expectTrue(string $case, bool $actual): void
{
    expectMatch($case, $actual ? 'true' : 'false', 'true');
}

$unlinked = [
    'id' => 101,
    'user_id' => null,
    'first_name' => ' Noel ',
    'middle_name' => 'Serrano',
    'last_name' => 'Abordo',
    'suffix' => 'Jr.',
    'purok' => ' Purok 2 ',
    'record_source' => 'admin_entry',
    'masterlist_status' => 'active',
];

$linked = $unlinked;
$linked['id'] = 102;
$linked['user_id'] = 77;

expectMatch(
    'normalizes names and whitespace',
    ResidentMatchingService::normalizeName('  Noel   SERRANO '),
    'noel serrano'
);
expectMatch(
    'normalizes dates only in ISO format',
    ResidentMatchingService::normalizeDate('2004-10-15'),
    '2004-10-15'
);
expectMatch(
    'rejects non-ISO dates',
    ResidentMatchingService::normalizeDate('10/15/2004'),
    ''
);

$exactInput = [
    'first_name' => ' Noel ',
    'middle_name' => 'Serrano',
    'last_name' => 'Abordo',
    'suffix' => 'Jr.',
];
expectMatch(
    'exact four-field unique record is possible_match',
    ResidentMatchingService::classifyCandidates($exactInput, [$unlinked])['classification'],
    ResidentMatchingService::POSSIBLE_MATCH
);
expectMatch(
    'exact four-field match is strong',
    (string) ResidentMatchingService::classifyCandidates($exactInput, [$unlinked])['strong_candidate_count'],
    '1'
);
expectMatch(
    'exact four-field match sets the four-field indicator',
    ResidentMatchingService::classifyCandidates($exactInput, [$unlinked])['candidates'][0]['exact_four_field_name_match'] ?? false ? 'true' : 'false',
    'true'
);
expectMatch(
    'legacy existing_system provenance is eligible',
    ResidentMatchingService::classifyCandidates(
        $exactInput,
        [[...$unlinked, 'record_source' => 'existing_system']]
    )['classification'],
    ResidentMatchingService::POSSIBLE_MATCH
);
expectMatch(
    'case and repeated whitespace differences propose the same resident',
    ResidentMatchingService::classifyCandidates([
        'first_name' => '  NOEL ',
        'middle_name' => '  SERRANO   ',
        'last_name' => ' abordo  ',
        'suffix' => 'JR.',
    ], [$unlinked])['classification'],
    ResidentMatchingService::POSSIBLE_MATCH
);
expectMatch(
    'Jr and JR period formatting normalize',
    ResidentMatchingService::normalizeSuffix(' Jr. '),
    'jr'
);
expectMatch(
    'Purok difference does not affect a unique four-field match',
    ResidentMatchingService::classifyCandidates(
        $exactInput,
        [[...$unlinked, 'purok' => 'Purok 9']]
    )['classification'],
    ResidentMatchingService::POSSIBLE_MATCH
);
expectMatch(
    'missing input Purok still matches a populated official Purok',
    ResidentMatchingService::classifyCandidates(
        [...$exactInput, 'purok' => 'Purok 9'],
        [$unlinked]
    )['classification'],
    ResidentMatchingService::POSSIBLE_MATCH
);
expectMatch(
    'linked exact candidate is already_linked',
    ResidentMatchingService::classifyCandidates($exactInput, [$linked])['classification'],
    ResidentMatchingService::ALREADY_LINKED
);
expectMatch(
    'linked exact candidate is not an unlinked candidate',
    (string) ResidentMatchingService::classifyCandidates($exactInput, [$linked])['unlinked_candidate_count'],
    '0'
);
expectMatch(
    'linked and unlinked exact candidates are ambiguous',
    ResidentMatchingService::classifyCandidates($exactInput, [$linked, $unlinked])['classification'],
    ResidentMatchingService::AMBIGUOUS_MATCH
);
expectMatch(
    'duplicate exact official records are ambiguous',
    ResidentMatchingService::classifyCandidates($exactInput, [$unlinked, [...$unlinked, 'id' => 103]])['classification'],
    ResidentMatchingService::AMBIGUOUS_MATCH
);
expectMatch(
    'identical four names in different Puroks are ambiguous, not separate identities',
    ResidentMatchingService::classifyCandidates($exactInput, [
        $unlinked,
        [...$unlinked, 'id' => 104, 'purok' => 'Purok 9'],
    ])['classification'],
    ResidentMatchingService::AMBIGUOUS_MATCH
);
expectMatch(
    'blank submitted middle name against populated middle requires identity review',
    ResidentMatchingService::classifyCandidates(
        [...$exactInput, 'middle_name' => ''],
        [$unlinked]
    )['classification'],
    ResidentMatchingService::CONFLICTING_IDENTITY
);
expectMatch(
    'populated submitted middle name against blank middle requires identity review',
    ResidentMatchingService::classifyCandidates(
        $exactInput,
        [[...$unlinked, 'middle_name' => null]]
    )['classification'],
    ResidentMatchingService::CONFLICTING_IDENTITY
);
expectMatch(
    'blank extension against populated extension requires identity review',
    (string) ResidentMatchingService::classifyCandidates(
        [...$exactInput, 'suffix' => 'None'],
        [$unlinked]
    )['classification'],
    ResidentMatchingService::CONFLICTING_IDENTITY
);
expectMatch(
    'populated extension against blank extension requires identity review',
    ResidentMatchingService::classifyCandidates(
        $exactInput,
        [[...$unlinked, 'suffix' => null]]
    )['classification'],
    ResidentMatchingService::CONFLICTING_IDENTITY
);
$blankOptionalFields = [...$unlinked, 'middle_name' => null, 'suffix' => null];
expectMatch(
    'both blank middle and extension values match exactly',
    (string) ResidentMatchingService::classifyCandidates(
        [...$exactInput, 'middle_name' => '', 'suffix' => ''],
        [$blankOptionalFields]
    )['strong_candidate_count'],
    '1'
);
expectMatch(
    'both blank middle and extension values are possible_match',
    ResidentMatchingService::classifyCandidates(
        [...$exactInput, 'middle_name' => '', 'suffix' => ''],
        [$blankOptionalFields]
    )['classification'],
    ResidentMatchingService::POSSIBLE_MATCH
);
expectMatch(
    'different populated middle name requires identity review',
    ResidentMatchingService::classifyCandidates(
        [...$exactInput, 'middle_name' => 'Different'],
        [$unlinked]
    )['classification'],
    ResidentMatchingService::CONFLICTING_IDENTITY
);
expectMatch(
    'different populated extension requires identity review',
    ResidentMatchingService::classifyCandidates(
        [...$exactInput, 'suffix' => 'Sr.'],
        [$unlinked]
    )['classification'],
    ResidentMatchingService::CONFLICTING_IDENTITY
);
expectMatch(
    'inactive official record is excluded',
    ResidentMatchingService::classifyCandidates(
        $exactInput,
        [[...$unlinked, 'masterlist_status' => 'inactive']]
    )['classification'],
    ResidentMatchingService::NO_MATCH
);
expectMatch(
    'online registration row is excluded',
    ResidentMatchingService::classifyCandidates(
        $exactInput,
        [[...$unlinked, 'record_source' => 'online_registration']]
    )['classification'],
    ResidentMatchingService::NO_MATCH
);
expectMatch(
    'different first name has no match',
    ResidentMatchingService::classifyCandidates(
        [...$exactInput, 'first_name' => 'Maria'],
        [$unlinked]
    )['classification'],
    ResidentMatchingService::NO_MATCH
);
expectMatch(
    'one-character first-name difference has no match',
    ResidentMatchingService::classifyCandidates(
        [...$exactInput, 'first_name' => 'Noelx'],
        [$unlinked]
    )['classification'],
    ResidentMatchingService::NO_MATCH
);
expectMatch(
    'missing first name has no match',
    ResidentMatchingService::classifyCandidates(
        [...$exactInput, 'first_name' => ''],
        [$unlinked]
    )['classification'],
    ResidentMatchingService::NO_MATCH
);

if ($pure) {
    echo "$passed pure matching checks passed; $failed failed.\n";
    exit($failed ? 1 : 0);
}
$pdo = oc05FunctionalDatabase();
$residentCountBefore = (int) $pdo->query('SELECT COUNT(*) FROM residents')->fetchColumn();
$pdo->beginTransaction();
try {
    $fixture = $pdo->prepare(
        'INSERT INTO residents
            (first_name, middle_name, last_name, suffix, purok, record_source, masterlist_status)
         VALUES (:first_name, :middle_name, :last_name, :suffix, :purok, :record_source, :masterlist_status)'
    );
    $fixture->execute([
        ':first_name' => 'R2A Fixture',
        ':middle_name' => 'Synthetic',
        ':last_name' => 'Resident',
        ':suffix' => 'Jr.',
        ':purok' => 'Purok 98',
        ':record_source' => 'admin_entry',
        ':masterlist_status' => 'active',
    ]);
    $fixtureId = (int) $pdo->lastInsertId();
    // Four-field input only: Purok is stored on the row but never a criterion.
    $fixtureInput = [
        'first_name' => 'R2A Fixture',
        'middle_name' => 'Synthetic',
        'last_name' => 'Resident',
        'suffix' => 'Jr.',
    ];
    $databaseMatch = ResidentMatchingService::classify($pdo, $fixtureInput);
    expectMatch('database matcher finds the synthetic official row', $databaseMatch['classification'], ResidentMatchingService::POSSIBLE_MATCH);
    expectTrue('database matcher identifies only the synthetic fixture', (int) $databaseMatch['candidates'][0]['id'] === $fixtureId);
    // Same four names with a non-matching Purok hint still resolve: Purok is ignored.
    $databasePurokMismatch = ResidentMatchingService::classify($pdo, [...$fixtureInput, 'purok' => 'Purok 1']);
    expectMatch('database matcher ignores Purok for the synthetic fixture', $databasePurokMismatch['classification'], ResidentMatchingService::POSSIBLE_MATCH);
    $pdo->rollBack();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    expectTrue('synthetic matching fixture completed', false);
    error_log('[ResidentMatchingServiceTest] ' . $e->getMessage());
}

$residentCountAfter = (int) $pdo->query('SELECT COUNT(*) FROM residents')->fetchColumn();
expectTrue('synthetic matching fixture rollback restores resident count', $residentCountAfter === $residentCountBefore);
echo 'COUNTS: ' . json_encode(['residents_count' => $residentCountAfter], JSON_UNESCAPED_SLASHES) . "\n";
echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
