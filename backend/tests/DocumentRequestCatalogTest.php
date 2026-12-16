<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/../services/DocumentRequestCatalog.php';

$checks = 0;
$check = static function (bool $condition, string $message) use (&$checks): void {
    if (!$condition) { throw new RuntimeException('FAIL: ' . $message); }
    $checks++;
};

$expected = [
    'Barangay Business Clearance' => [
        'new_business_registration' => 'New Business Registration',
        'business_permit_renewal' => 'Business Permit Renewal',
        'mayors_permit_requirement' => "Mayor's Permit Requirement",
        'business_location_verification' => 'Business Location Verification',
        'business_compliance' => 'Business Compliance',
        'change_of_business_address' => 'Change of Business Address',
        'other' => 'Other (Specify)',
    ],
    'Barangay Certification' => [
        'proof_of_residency' => 'Proof of Residency',
        'employment_requirement' => 'Employment Requirement',
        'school_requirement' => 'School Requirement',
        'scholarship_application' => 'Scholarship Application',
        'government_transaction' => 'Government Transaction',
        'financial_assistance' => 'Financial Assistance',
        'legal_requirement' => 'Legal Requirement',
        'other' => 'Other (Specify)',
    ],
    'Certificate of Indigency' => [
        'medical_assistance' => 'Medical Assistance',
        'educational_assistance' => 'Educational Assistance',
        'scholarship_application' => 'Scholarship Application',
        'financial_assistance' => 'Financial Assistance',
        'burial_assistance' => 'Burial Assistance',
        'hospital_requirement' => 'Hospital Requirement',
        'social_welfare_assistance' => 'Social Welfare Assistance',
        'legal_assistance' => 'Legal Assistance',
        'government_aid' => 'Government Aid',
        'other' => 'Other (Specify)',
    ],
];

$catalog = DocumentRequestCatalog::services();
$check(array_keys($catalog) === array_keys($expected), 'only the three approved service names are requestable');
$check(DocumentRequestCatalog::isProvisional(), 'suggested purposes are explicitly provisional');
foreach ($expected as $type => $purposes) {
    $actual = $catalog[$type]['purposes'] ?? [];
    $check(array_column($actual, 'label', 'value') === $purposes, $type . ' purpose values and readable labels match the approved list');
    $check(($actual[array_key_last($actual)]['custom'] ?? false) === true, $type . ' identifies Other (Specify) as a custom purpose');
    foreach ($purposes as $value => $label) {
        if ($value === 'other') { continue; }
        $resolved = DocumentRequestCatalog::resolvePurpose($type, $value, null);
        $check($resolved['ok'] && $resolved['purpose'] === $label, $type . ' maps ' . $value . ' to its canonical stored label');
    }
    $custom = DocumentRequestCatalog::resolvePurpose($type, 'other', '  Synthetic custom purpose  ');
    $check($custom['ok'] && $custom['purpose'] === 'Synthetic custom purpose', $type . ' trims and stores a nonempty custom purpose');
    $check(!DocumentRequestCatalog::resolvePurpose($type, 'other', '  ')['ok'], $type . ' rejects empty custom purpose');
    $check(!DocumentRequestCatalog::resolvePurpose($type, 'other', ['not', 'text'])['ok'], $type . ' rejects malformed custom purpose');
    $check(!DocumentRequestCatalog::resolvePurpose($type, 'unknown', null)['ok'], $type . ' rejects unsupported purpose code');
}
$check(!DocumentRequestCatalog::isRequestable('Barangay Clearance'), 'legacy Barangay Clearance is not requestable for new requests');
$check(!DocumentRequestCatalog::isRequestable('Certificate of Residency'), 'legacy Certificate of Residency is not requestable for new requests');
$check(!DocumentRequestCatalog::isRequestable('Arbitrary document'), 'unknown document type is not requestable');
$check(DocumentRequestCatalog::isRequestable('barangay certification'), 'service matching is case-insensitive');
$check(!DocumentRequestCatalog::resolvePurpose('Barangay Certification', 'proof_of_residency', 'forged custom text')['ok'], 'custom text is not accepted for a fixed purpose');
$check(!DocumentRequestCatalog::resolvePurpose('Barangay Business Clearance', 'business_compliance', 'custom text')['ok'], 'fixed purpose rejects extraneous custom text');
$check(DocumentRequestCatalog::resolvePurpose('Certificate of Indigency', 'medical_assistance', null)['ok'], 'valid selected purpose is accepted without custom text');
$check(!DocumentRequestCatalog::resolvePurpose('Unknown', 'medical_assistance', null)['ok'], 'unknown service purpose is rejected');
$tooLong = str_repeat('x', 2001);
$check(!DocumentRequestCatalog::resolvePurpose('Certificate of Indigency', 'other', $tooLong)['ok'], 'custom purpose above the persisted limit is rejected');

echo 'PASS: ' . $checks . ' database-free document request catalog checks' . PHP_EOL;
