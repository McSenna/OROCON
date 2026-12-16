<?php
/**
 * OROCONNECT — OCR parser unit checks (synthetic fixtures only).
 *
 * No real resident data. Run:  php tests/OcrParserTest.php
 * Exit code 0 = all pass, 1 = at least one failure.
 *
 * Principle under test: wrong/uncertain → blank/manual review, never guessed.
 */

declare(strict_types=1);

require_once __DIR__ . '/../services/OCRService.php';

$passed = 0;
$failed = 0;

/**
 * @param array<string,string> $expected
 */
function check(string $case, string $idType, string $raw, array $expected): void
{
    global $passed, $failed;
    $actual = OCRService::parseText($raw, $idType);
    $errors = [];
    foreach ($expected as $field => $want) {
        $got = $actual[$field] ?? null;
        if ($got !== $want) {
            $errors[] = "  field '{$field}': expected " . var_export($want, true) . ", got " . var_export($got, true);
        }
    }
    if ($errors === []) {
        $passed++;
        echo "PASS: {$case}\n";
    } else {
        $failed++;
        echo "FAIL: {$case}\n" . implode("\n", $errors) . "\n";
    }
}

// 1. Correct National ID labels and values.
check(
    'national_id labels compose Given Middle Last',
    'national_id',
    "REPUBLIKA NG PILIPINAS\nPAMBANSANG PAGKAKAKILANLAN\nApelyido / Last Name\nDELA CRUZ\nMga Pangalan / Given Names\nJUAN\nGitnang Apelyido / Middle Name\nSANTOS\nAddress\n123 Mabini St., Brgy 526, Sampaloc, Manila\nDate of Birth\n15 JUN 1990\nPSN\n1234-5678-9012-3456",
    [
        'full_name' => 'JUAN SANTOS DELA CRUZ',
        'address' => '123 Mabini St., Brgy 526, Sampaloc, Manila',
        'birthdate' => '1990-06-15',
        'id_number' => '1234-5678-9012-3456',
    ]
);

// 2. Header text before the person's name must never become the name.
check(
    'national_id heading is not returned as name',
    'national_id',
    "REPUBLIKA NG PILIPINAS\nREPUBLIC OF THE PHILIPPINES\nPHILIPPINE IDENTIFICATION CARD\nMARIA CLARA SANTOS\n456 Rizal Avenue, Legazpi City, Albay",
    [
        'full_name' => 'MARIA CLARA SANTOS',
        'address' => '456 Rizal Avenue, Legazpi City, Albay',
        'birthdate' => '',
        'id_number' => '',
    ]
);

// 3. Multi-line address is combined, nothing truncated from the front.
check(
    'national_id multi-line address preserved',
    'national_id',
    "Apelyido\nREYES\nMga Pangalan\nJOSE\nGitnang Apelyido\nRAMOS\nAddress\n833 Sisa St., Brgy 526, Zone 52\nSampaloc, Manila\nDate of Birth\n02/28/1985",
    [
        'full_name' => 'JOSE RAMOS REYES',
        'address' => '833 Sisa St., Brgy 526, Zone 52, Sampaloc, Manila',
        'birthdate' => '1985-02-28',
        'id_number' => '',
    ]
);

// 4. Missing ID number → blank (never a date or fragment).
check(
    'national_id missing id number stays blank',
    'national_id',
    "Apelyido\nAQUINO\nMga Pangalan\nANA\nAddress\n78 Bonifacio Road, Baguio City\nDate of Birth\n1999-12-01",
    [
        'full_name' => 'ANA AQUINO',
        'address' => '78 Bonifacio Road, Baguio City',
        'birthdate' => '1999-12-01',
        'id_number' => '',
    ]
);

// 5. OCR spacing mistakes still parse.
check(
    'national_id tolerates extra spacing',
    'national_id',
    "Apelyido  :   VILLANUEVA\nMga Pangalan:  MARK   ANTHONY\nAddress:  12  Luna  St.,  Naga  City\nDate of Birth : 07-04-1992",
    [
        'full_name' => 'MARK ANTHONY VILLANUEVA',
        'address' => '12 Luna St., Naga City',
        // Ambiguous numerics keep strtotime semantics (slashes month-first,
        // dashes day-first); labeled birthdates always win over other dates.
        'birthdate' => '1992-04-07',
        'id_number' => '',
    ]
);

// 6. Mixed capitalization keeps real casing (no forced lowercase).
check(
    'postal_id mixed case preserved',
    'postal_id',
    "Republic of the Philippines\nPhilippine Postal ID\nName: Juan Dela Cruz\nAddress: 45 Magsaysay Ave., Naga City\nBirthdate: January 5, 1988\nID Number: AB1234567",
    [
        'full_name' => 'Juan Dela Cruz',
        'address' => '45 Magsaysay Ave., Naga City',
        'birthdate' => '1988-01-05',
        'id_number' => 'AB1234567',
    ]
);

// 7. Birthdate near issue/expiry dates picks the birthdate.
check(
    'drivers_license birthdate not confused with expiry',
    'drivers_license',
    "Republic of the Philippines\nDepartment of Transportation\nDRIVER'S LICENSE\nLicense No. N04-18-123456\nLicensee: SANTOS, MIGUEL TORRES\nAddress: 9 JP Rizal St., Tabaco City, Albay\nBirthdate: 11/20/1980\nValid Until: 11/20/2030\nDate Issued: 03/01/2021",
    [
        'full_name' => 'MIGUEL TORRES SANTOS',
        'address' => '9 JP Rizal St., Tabaco City, Albay',
        'birthdate' => '1980-11-20',
        'id_number' => 'N04-18-123456',
    ]
);

// 8. Missing name field → blank, other fields still extracted.
check(
    'postal_id missing name stays blank',
    'postal_id',
    "Philippine Postal ID\nAddress: 7 Peñafrancia Ave., Naga City\nBirthdate: 1995-05-05",
    [
        'full_name' => '',
        'address' => '7 Peñafrancia Ave., Naga City',
        'birthdate' => '1995-05-05',
        'id_number' => '',
    ]
);

// 9. Noisy unrelated text does not become a name or ID number.
check(
    'generic noise yields blanks, not guesses',
    '',
    "THIS IS A TEST SCAN\nSAMPLE 123\n!!! ###\n12",
    [
        'full_name' => '',
        'address' => '',
        'birthdate' => '',
        'id_number' => '',
    ]
);

// 10. Birthdate numeric day-first near expiry date.
check(
    'national_id day-first date with expiry present',
    'national_id',
    "Apelyido\nMENDOZA\nMga Pangalan\nLIZA\nAddress\nBlock 3 Lot 8, Villa Grande, Daraga, Albay\nDate of Birth\n28/02/1985\nValid Until\n28/02/2035",
    [
        'full_name' => 'LIZA MENDOZA',
        'address' => 'Block 3 Lot 8, Villa Grande, Daraga, Albay',
        'birthdate' => '1985-02-28',
        'id_number' => '',
    ]
);

echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
