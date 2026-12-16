<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/../controllers/ResidentController.php';

// Reproduces OC-05 through the real controller validator without opening a DB.
$validate = new ReflectionMethod(ResidentController::class, 'validatePayload');
$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    $checks++;
    if (!$condition) { fwrite(STDERR, "FAIL: $label\n"); exit(1); }
};
[$values, $errors] = $validate->invoke(null, ['contact_number' => '  09000000000  '], false);
$check($errors === [] && $values === ['contact_number' => '09000000000'], 'one supplied field must not erase omitted columns or default status');
[$values, $errors] = $validate->invoke(null, [], false);
$check($values === [] && $errors !== [], 'empty profile update is rejected');
foreach (['first_name', 'last_name', 'middle_name', 'suffix', 'purok', 'barangay',
    'FirstName', 'LastName', 'MiddleName', 'ExtName', 'Barangay', 'Purok',
    'masterlist_status', 'verification_status', 'user_id', 'record_source', 'face_image', 'unknown_field'] as $field) {
    [$values, $errors] = $validate->invoke(null, [$field => null, 'occupation' => 'Synthetic job'], false);
    $check(isset($errors[$field]), 'protected or unknown field is rejected: ' . $field);
}
foreach (['birthdate' => '2026-02-30', 'weight' => 'not-a-number', 'gender' => ['invalid'],
    'occupation' => true, 'place_of_birth' => str_repeat('x', 151), 'address' => null,
    'contact_number' => "invalid\xB1\x31"] as $field => $value) {
    [, $errors] = $validate->invoke(null, [$field => $value, 'nationality' => 'Synthetic'], false);
    $check(isset($errors[$field]), 'invalid explicit value is rejected: ' . $field);
}
foreach (['birthdate', 'weight', 'occupation', 'contact_number', 'middle_name'] as $field) {
    foreach ([null, ''] as $value) {
        [$values, $errors] = $validate->invoke(null, [$field => $value], false);
        $check($field === 'middle_name' ? isset($errors[$field]) : ($errors === [] && $values === [$field => null]),
            'field-specific clearing: ' . $field);
    }
}
[$values, $errors] = $validate->invoke(null, ['weight' => '65.25', 'occupation' => '  Synthetic   role '], false);
$check($errors === [] && $values === ['weight' => 65.25, 'occupation' => 'Synthetic role'], 'valid explicit values normalize without defaults');
echo "PASS: $checks resident update validation checks; no database access.\n";
