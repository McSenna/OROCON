<?php
declare(strict_types=1);

/** Canonical allowlist and provisional purpose labels for new document requests. */
final class DocumentRequestCatalog
{
    private const SERVICES = [
        'Barangay Business Clearance' => [
            'description' => 'Business permit and compliance clearance.',
            'purposes' => [
                ['value' => 'new_business_registration', 'label' => 'New Business Registration'],
                ['value' => 'business_permit_renewal', 'label' => 'Business Permit Renewal'],
                ['value' => 'mayors_permit_requirement', 'label' => "Mayor's Permit Requirement"],
                ['value' => 'business_location_verification', 'label' => 'Business Location Verification'],
                ['value' => 'business_compliance', 'label' => 'Business Compliance'],
                ['value' => 'change_of_business_address', 'label' => 'Change of Business Address'],
                ['value' => 'other', 'label' => 'Other (Specify)', 'custom' => true],
            ],
        ],
        'Barangay Certification' => [
            'description' => 'Barangay certification for an approved purpose.',
            'purposes' => [
                ['value' => 'proof_of_residency', 'label' => 'Proof of Residency'],
                ['value' => 'employment_requirement', 'label' => 'Employment Requirement'],
                ['value' => 'school_requirement', 'label' => 'School Requirement'],
                ['value' => 'scholarship_application', 'label' => 'Scholarship Application'],
                ['value' => 'government_transaction', 'label' => 'Government Transaction'],
                ['value' => 'financial_assistance', 'label' => 'Financial Assistance'],
                ['value' => 'legal_requirement', 'label' => 'Legal Requirement'],
                ['value' => 'other', 'label' => 'Other (Specify)', 'custom' => true],
            ],
        ],
        'Certificate of Indigency' => [
            'description' => 'Certificate of indigency for an approved purpose.',
            'purposes' => [
                ['value' => 'medical_assistance', 'label' => 'Medical Assistance'],
                ['value' => 'educational_assistance', 'label' => 'Educational Assistance'],
                ['value' => 'scholarship_application', 'label' => 'Scholarship Application'],
                ['value' => 'financial_assistance', 'label' => 'Financial Assistance'],
                ['value' => 'burial_assistance', 'label' => 'Burial Assistance'],
                ['value' => 'hospital_requirement', 'label' => 'Hospital Requirement'],
                ['value' => 'social_welfare_assistance', 'label' => 'Social Welfare Assistance'],
                ['value' => 'legal_assistance', 'label' => 'Legal Assistance'],
                ['value' => 'government_aid', 'label' => 'Government Aid'],
                ['value' => 'other', 'label' => 'Other (Specify)', 'custom' => true],
            ],
        ],
    ];

    public static function services(): array
    {
        return self::SERVICES;
    }

    public static function isProvisional(): bool
    {
        return true;
    }

    public static function canonicalType(string $type): ?string
    {
        foreach (array_keys(self::SERVICES) as $name) {
            if (strcasecmp(trim($type), $name) === 0) { return $name; }
        }
        return null;
    }

    public static function isRequestable(string $type): bool
    {
        return self::canonicalType($type) !== null;
    }

    /** Existing activation controls apply; unsupported records remain historical only. */
    public static function administration(array $type): array
    {
        $canonical=self::canonicalType((string)($type['name']??''));
        return array_replace($type,[
            'canonical_name'=>$canonical,
            'is_supported'=>$canonical!==null,
            'is_requestable'=>$canonical!==null && (int)($type['is_active']??0)===1,
            'name_editable'=>false,
        ]);
    }

    /** @return array{ok:bool,purpose:?string,error:?string} */
    public static function resolvePurpose(string $type, mixed $purposeCode, mixed $customPurpose): array
    {
        $canonicalType = self::canonicalType($type);
        if ($canonicalType === null) {
            return ['ok' => false, 'purpose' => null, 'error' => 'This document service is not available for new requests.'];
        }
        if (!is_string($purposeCode) || $purposeCode === '') {
            return ['ok' => false, 'purpose' => null, 'error' => 'Select a purpose for this request.'];
        }
        foreach (self::SERVICES[$canonicalType]['purposes'] as $option) {
            if ($option['value'] !== $purposeCode) { continue; }
            if (!empty($option['custom'])) {
                if (!is_string($customPurpose)) {
                    return ['ok' => false, 'purpose' => null, 'error' => 'Enter the purpose in the Other (Specify) field.'];
                }
                $custom = trim($customPurpose);
                if ($custom === '' || mb_strlen($custom) > 2000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $custom) === 1) {
                    return ['ok' => false, 'purpose' => null, 'error' => 'Enter a valid purpose of at most 2000 characters.'];
                }
                return ['ok' => true, 'purpose' => $custom, 'error' => null];
            }
            if ($customPurpose !== null && $customPurpose !== '') {
                return ['ok' => false, 'purpose' => null, 'error' => 'Custom purpose is only allowed with Other (Specify).'];
            }
            return ['ok' => true, 'purpose' => $option['label'], 'error' => null];
        }
        return ['ok' => false, 'purpose' => null, 'error' => 'Select a supported purpose for this document service.'];
    }
}
