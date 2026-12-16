<?php
/**
 * OROCONNECT - official masterlist XLSX export checks (synthetic only).
 *
 * DB-RECOVERY-13E: eligible official rows with live approved values only.
 * Pending/rejected/conflicting/superseded proposals never reach the export.
 * Database phases use synthetic fixtures inside rolled-back transactions on
 * the isolated functional database. The ZIP reader below is test-only code
 * that proves real XLSX output (central directory + well-formed sheet XML).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/MasterlistExportService.php';

$passed = 0;
$failed = 0;

function checkXl(string $case, bool $condition, string $detail = ''): void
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

/**
 * Minimal stored-ZIP reader (test-only): returns [path => bytes].
 *
 * @return array<string, string>
 */
function xlUnzip(string $blob): array
{
    $eocdPos = strrpos($blob, "PK\x05\x06");
    if ($eocdPos === false) {
        throw new RuntimeException('Missing end-of-central-directory.');
    }
    $eocd = unpack('Vsig/vdisk/vcdisk/vcount1/vcount2/Vcsize/Voffset/vcommentlen', substr($blob, $eocdPos, 22));
    if ($eocd === false || (int) $eocd['sig'] !== 0x06054B50) {
        throw new RuntimeException('Corrupt end-of-central-directory.');
    }
    $files = [];
    $pos = (int) $eocd['offset'];
    for ($i = 0; $i < (int) $eocd['count1']; $i++) {
        $head = unpack('Vsig/vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnamelen/vextralen/vcommentlen/vdisk/vintattr/Vextattr/Voffset', substr($blob, $pos, 46));
        if ($head === false || (int) $head['sig'] !== 0x02014B50) {
            throw new RuntimeException('Corrupt central directory.');
        }
        $name = substr($blob, $pos + 46, (int) $head['namelen']);
        $localPos = (int) $head['offset'];
        $local = unpack('Vsig/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnamelen/vextralen', substr($blob, $localPos, 30));
        if ($local === false || (int) $local['sig'] !== 0x04034B50) {
            throw new RuntimeException('Corrupt local header.');
        }
        if ((int) $local['method'] !== 0) {
            throw new RuntimeException('Only stored entries are supported by this reader.');
        }
        $dataPos = $localPos + 30 + (int) $local['namelen'] + (int) $local['extralen'];
        $data = substr($blob, $dataPos, (int) $local['usize']);
        if ((crc32($data) & 0xFFFFFFFF) !== ((int) $local['crc'] & 0xFFFFFFFF)) {
            throw new RuntimeException('CRC mismatch for ' . $name);
        }
        $files[$name] = $data;
        $pos += 46 + (int) $head['namelen'] + (int) $head['extralen'] + (int) $head['commentlen'];
    }
    return $files;
}

/**
 * @return array<string, array{type:string, text:string}> cell ref => cell
 */
function xlSheetCells(string $sheetXml): array
{
    $xml = simplexml_load_string($sheetXml);
    if ($xml === false) {
        throw new RuntimeException('Sheet XML is not well-formed.');
    }
    $xml->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $cells = [];
    foreach ($xml->xpath('//m:sheetData/m:row/m:c') ?: [] as $cell) {
        $ref = (string) ($cell['r'] ?? '');
        $type = (string) ($cell['t'] ?? '');
        // XPath prefix bindings do not inherit onto child elements, so
        // re-register before querying below each cell.
        $cell->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $texts = [];
        foreach ($cell->xpath('.//m:t') ?: [] as $t) {
            $texts[] = (string) $t;
        }
        $cells[$ref] = ['type' => $type, 'text' => implode('', $texts)];
    }
    return $cells;
}

// Header order, barangay provenance, and cell hygiene (no database needed).
checkXl('original six-column order preserved', array_slice(MasterlistExportService::HEADERS, 0, 6) === ['Barangay', 'Purok', 'LastName', 'FirstName', 'MiddleName', 'ExtName']);
checkXl('additional columns correct', array_slice(MasterlistExportService::HEADERS, 6) === ['Birthdate', 'PlaceOfBirth', 'Gender', 'Address', 'HouseNo', 'ContactNumber', 'MasterlistStatus', 'VerificationState']);
checkXl('barangay value matches the recovered source workbook', MasterlistExportService::OFFICIAL_BARANGAY_NAME === 'BARANGAY 34-ORO SITE');
checkXl('null renders as blank', MasterlistExportService::cellText(null) === '');

$hostile = [
    '=HYPERLINK("http://evil.invalid")',
    '+2+2',
    '-2+3',
    '@SUM(A1:A2)',
    '09170000001',
    '007',
    '  spaced  ',
];
$hostileBook = MasterlistExportService::buildXlsx([array_merge(
    [MasterlistExportService::OFFICIAL_BARANGAY_NAME, 'Purok 9', 'Hostile', 'Formula', 'Test', 'Jr.'],
    [$hostile[0], '', '', $hostile[1], '', $hostile[4], 'active', 'pending']
)]);
try {
    $parts = xlUnzip($hostileBook);
    checkXl('workbook is a real ZIP package', isset($parts['[Content_Types].xml'], $parts['xl/workbook.xml'], $parts['xl/worksheets/sheet1.xml']));
    $cells = xlSheetCells($parts['xl/worksheets/sheet1.xml']);
    $allInline = true;
    foreach ($cells as $cell) {
        if ($cell['type'] !== 'inlineStr') {
            $allInline = false;
        }
    }
    checkXl('every cell is an inline string (never a formula)', $allInline);
    checkXl('formula-prefix address preserved byte-exact', ($cells['G2']['text'] ?? null) === $hostile[0]);
    checkXl('plus-prefix value preserved byte-exact', ($cells['J2']['text'] ?? null) === $hostile[1]);
    checkXl('leading-zero contact preserved', ($cells['L2']['text'] ?? null) === $hostile[4]);
    $hasFormulaElement = str_contains($parts['xl/worksheets/sheet1.xml'], '<f>') || str_contains($parts['xl/worksheets/sheet1.xml'], '<f ');
    checkXl('no formula elements anywhere in the sheet', !$hasFormulaElement);
} catch (Throwable $e) {
    checkXl('hostile workbook parses', false, $e->getMessage());
}

$pdo = getDatabase();
$before = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM residents) AS residents_count'
)->fetch(PDO::FETCH_ASSOC);

// Eligible-only scoping, live values, proposal exclusion (rolled back).
$pdo->beginTransaction();
try {
    $seed = $pdo->prepare(
        "INSERT INTO residents (user_id, first_name, middle_name, last_name, suffix, purok, birthdate, address, contact_number, record_source, masterlist_status, verification_status)
          VALUES (NULL, :first_name, :middle_name, :last_name, :suffix, :purok, :birthdate, :address, :contact, :source, :status, 'verified')"
    );
    $seed->execute([
        ':first_name' => 'XL', ':middle_name' => 'Synthetic', ':last_name' => 'Eligible', ':suffix' => null,
        ':purok' => 'Purok 9', ':birthdate' => '1991-02-03', ':address' => 'Applied Official Address',
        ':contact' => '09170000009', ':source' => 'admin_entry', ':status' => 'active',
    ]);
    $eligibleId = (int) $pdo->lastInsertId();
    // Ineligible rows: inactive official, non-official source.
    $seed->execute([
        ':first_name' => 'XL', ':middle_name' => 'Synthetic', ':last_name' => 'Inactive', ':suffix' => 'Jr.',
        ':purok' => 'Purok 9', ':birthdate' => null, ':address' => null,
        ':contact' => null, ':source' => 'admin_entry', ':status' => 'inactive',
    ]);
    $seed->execute([
        ':first_name' => 'XL', ':middle_name' => 'Synthetic', ':last_name' => 'Online', ':suffix' => null,
        ':purok' => 'Purok 9', ':birthdate' => null, ':address' => null,
        ':contact' => null, ':source' => 'online_registration', ':status' => 'active',
    ]);
    // A pending proposal for a different value must never leak into the export.
    $pdo->prepare(
        "INSERT INTO resident_field_history (resident_id, user_id, verification_log_id, field_name, previous_value, proposed_value, applied, status, source, approval_method, admin_id)
          VALUES (:resident_id, NULL, NULL, 'address', 'Applied Official Address', 'Unapproved Proposal Address', 0, 'pending', 'registration_snapshot', 'automatic', NULL)"
    )->execute([':resident_id' => $eligibleId]);

    $rows = MasterlistExportService::fetchRows($pdo);
    $byLast = [];
    foreach ($rows as $row) {
        $byLast[$row[2]] = $row;
    }
    checkXl('eligible official row is exported', isset($byLast['Eligible']));
    checkXl('inactive official row is excluded', !isset($byLast['Inactive']));
    checkXl('non-official row is excluded', !isset($byLast['Online']));
    $exported = $byLast['Eligible'] ?? [];
    checkXl('approved enrichment values included',
        ($exported[6] ?? null) === '1991-02-03'
        && ($exported[9] ?? null) === 'Applied Official Address'
        && ($exported[11] ?? null) === '09170000009');
    checkXl('pending proposal values excluded', ($exported[9] ?? null) !== 'Unapproved Proposal Address');
    checkXl('blank suffix remains blank', ($exported[5] ?? 'x') === '');
    checkXl('official names and Purok unchanged',
        ($exported[1] ?? '') === 'Purok 9' && ($exported[2] ?? '') === 'Eligible'
        && ($exported[3] ?? '') === 'XL' && ($exported[4] ?? '') === 'Synthetic');
    checkXl('barangay column uses the official value', ($exported[0] ?? '') === 'BARANGAY 34-ORO SITE');

    // Full-workbook round trip over the live query shape.
    $book = MasterlistExportService::buildXlsx($rows);
    $sheetCells = xlSheetCells(xlUnzip($book)['xl/worksheets/sheet1.xml']);
    checkXl('header row present in packaged workbook', ($sheetCells['A1']['text'] ?? '') === 'Barangay' && ($sheetCells['N1']['text'] ?? '') === 'VerificationState');
    $foundEligible = false;
    foreach ($sheetCells as $ref => $cell) {
        if ($cell['text'] === 'Eligible' && str_starts_with($ref, 'C')) {
            $foundEligible = true;
        }
    }
    checkXl('exported fixture survives the packaging round trip', $foundEligible);

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    checkXl('database export checks complete', false, $e->getMessage());
}

// Endpoint + data-safety wiring.
$serviceSource = (string) file_get_contents(__DIR__ . '/../services/MasterlistExportService.php');
checkXl('export reads live values only, never proposals', !str_contains($serviceSource, 'resident_field_history'));
checkXl('export performs no database writes', !preg_match('/->(exec|prepare)\s*\(\s*.(INSERT|UPDATE|DELETE|CREATE|ALTER|DROP)\b/i', $serviceSource));
$controllerSource = (string) file_get_contents(__DIR__ . '/../controllers/MasterlistExportController.php');
checkXl('export endpoint requires an administrator first', strpos($controllerSource, 'oroconnect_require_admin();') !== false
    && strpos($controllerSource, 'oroconnect_require_admin();') < strpos($controllerSource, 'fetchRows'));
checkXl('export sends the XLSX content type', str_contains($controllerSource, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
checkXl('export uses a safe generated filename', str_contains($controllerSource, 'oroconnect-masterlist-') && str_contains($controllerSource, "date('Ymd-His')"));
checkXl('export sets no-store cache control', str_contains($controllerSource, 'no-store'));
checkXl('export failures stay generic', str_contains($controllerSource, 'Could not generate the masterlist export.'));
$routes = (string) file_get_contents(__DIR__ . '/../routes/api.php');
checkXl('export route is a GET route', str_contains($routes, "'admin/masterlist/export'"));
$exportedSource = $serviceSource . $controllerSource;
foreach (['password', 'otp_hash', 'submitted_id_number', 'ocr_data', 'selfie_path', 'government_id_path', 'metadata_json'] as $forbidden) {
    checkXl('no ' . $forbidden . ' reference in the export path', stripos($exportedSource, $forbidden) === false);
}
$uiSource = (string) file_get_contents(__DIR__ . '/../../frontend/src/pages/Residents.jsx');
checkXl('admin page offers the download', str_contains($uiSource, '/admin/masterlist/export') && str_contains($uiSource, 'Download Updated Masterlist'));

$after = $pdo->query(
    'SELECT (SELECT COUNT(*) FROM residents) AS residents_count'
)->fetch(PDO::FETCH_ASSOC);
checkXl('export performs no database writes (counts unchanged)', (int) $after['residents_count'] === (int) $before['residents_count']);

echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
