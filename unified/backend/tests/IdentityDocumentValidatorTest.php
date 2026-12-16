<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) exit(2);
require_once __DIR__.'/../services/IdentityDocumentValidator.php';
require_once __DIR__.'/support/SyntheticIdDocuments.php';
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void { if (!$ok) throw new RuntimeException('FAIL: '.$label); ++$checks; };
$refuse = static function (string $raw, string $selected, string $outcome) use ($check): void {
    try { IdentityDocumentValidator::requireMatch($raw, $selected); }
    catch (IdentityDocumentException $e) { $check($e->httpStatus === 422 && $e->outcome === $outcome, 'expected refusal '.$outcome.' got '.$e->outcome); return; }
    throw new RuntimeException('Invalid document accepted.');
};
$documents = syntheticIdDocuments();
foreach ($documents as $type => $text) {
    $fields = IdentityDocumentValidator::requireMatch($text, $type);
    $check($fields['full_name'] === 'TEST RESIDENT SAMPLE' && $fields['birthdate'] === '2000-01-01', 'labeled fields preserved '.$type);
    foreach (array_diff(IdentityDocumentValidator::TYPES, [$type]) as $selected) $refuse($text, $selected, 'document_type_mismatch');
$check($fields['identification_type'] === $type, 'identification type is returned without authenticity claims '.$type);
}
$nationalFields = IdentityDocumentValidator::requireMatch($documents['national_id'], 'national_id');
$check($nationalFields['first_name'] === 'TEST', 'National ID Given Names are separated');
$check($nationalFields['middle_name'] === 'RESIDENT', 'National ID Middle Name is separated');
$check($nationalFields['last_name'] === 'SAMPLE', 'National ID Last Name is separated');
$refuse('', 'national_id', 'document_unreadable');
foreach (['SYNTHETIC FACE ONLY', 'SYNTHETIC LANDSCAPE PHOTO', 'NAME: TEST RESIDENT SAMPLE', "NAME: TEST RESIDENT SAMPLE\nDATE OF BIRTH: 01 JAN 2000\nID NUMBER: 1234567890123456", 'NATIONAL ID', 'PCN: 1234-5678-9012-3456'] as $text) {
    $refuse($text, 'national_id', 'document_not_id');
}
$refuse('PASSPORT NAME: TEST SAMPLE', 'national_id', 'document_unsupported');
$refuse($documents['national_id']."\nPOSTAL IDENTITY CARD", 'national_id', 'document_ambiguous');
$refuse(str_replace('REPUBLIKA NG PILIPINAS', '', str_replace('REPUBLIC OF THE PHILIPPINES', '', $documents['national_id'])), 'national_id', 'document_ambiguous');
foreach (['LAST NAME: SAMPLE', 'GIVEN NAMES: TEST', 'DATE OF BIRTH: 01 JAN 2000'] as $remove) {
    $refuse(str_replace($remove, '', $documents['national_id']), 'national_id', 'document_ambiguous');
}
foreach (['', '1234-5678-9012', 'ABC1234567'] as $number) {
    $refuse(str_replace('1234-5678-9012-3456', $number, $documents['national_id']), 'national_id', 'document_fields_incomplete');
}
foreach (['31 FEB 2000', '2099-01-01', '01/02/2000', 'not a date'] as $date) {
    $refuse(str_replace('01 JAN 2000', $date, $documents['national_id']), 'national_id', 'document_fields_incomplete');
}
$refuse(str_replace('PRN: 123456789012P', 'ID NUMBER: 123456789012P', $documents['postal_id']), 'postal_id', 'document_fields_incomplete');
$refuse(str_replace('N04-18-123456', '123456', $documents['drivers_license']), 'drivers_license', 'document_fields_incomplete');
$refuse($documents['national_id'], 'passport', 'invalid_id_type');
$refuse("\xff", 'national_id', 'document_ambiguous');
$refuse(str_repeat('x',100001), 'national_id', 'document_ambiguous');
foreach (['1234-56 78-9012-3456','1234 - 5678 - 9012 - 3456'] as $number) {
    $fields=IdentityDocumentValidator::requireMatch(str_replace('1234-5678-9012-3456',$number,$documents['national_id']),'national_id');
    $check($fields['id_number']==='1234-5678-9012-3456','spacing normalization never invents digits');
}
foreach (['1234-5678-9012-3456-7', '1234-5678-9O12-3456'] as $number) {
    $refuse(str_replace('1234-5678-9012-3456',$number,$documents['national_id']),'national_id','document_fields_incomplete');
}
$refuse($documents['national_id']."\n9999-8888-7777-6666",'national_id','document_fields_incomplete');
echo "$checks database-free real document-classifier checks passed. No images, network or database used.\n";
