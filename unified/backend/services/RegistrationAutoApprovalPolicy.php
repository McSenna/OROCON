<?php

declare(strict_types=1);

require_once __DIR__ . '/ResidentMatchingService.php';
require_once __DIR__ . '/RegistrationAutoApprovalConfiguration.php';

final class RegistrationAutoApprovalPolicy
{
    public const AUTOMATIC_APPROVAL_ENABLED = false;
    public const INDEPENDENT_IDENTITY_ASSURANCE_AVAILABLE = false;

    /**
     * Normal local enablement is explicit and independently identity/schema gated.
     * DB-RECOVERY-13C.4 compatibility: the existing isolated test path requires
     * BOTH a machine-local flag file (outside Git, outside web root)
     * AND the disposable functional-test database, so it can never activate
     * the normal backend (restore_test) or any other database.
     */
    public static function isEnabled(?PDO $pdo = null): bool
    {
        if (in_array(strtolower(trim((string)getenv('OROCONNECT_ENV'))),['production','prod'],true)) return false;
        // Explicit disabled/invalid settings never fall back to a test flag.
        if (getenv('OROCONNECT_REGISTRATION_AUTO_APPROVAL')!==false)
            return RegistrationAutoApprovalConfiguration::status($pdo)['enabled'];

        $override = trim((string) getenv('OROCONNECT_AUTO_APPROVAL_TEST_FLAG'));
        $flagPath = $override !== ''
            ? $override
            : 'C:/Users/USER/Documents/oroconnect_recovery_isolated_3307/auto_approval_test.flag';
        if (!is_file($flagPath)
            || getenv('OROCONNECT_TEST_DB_HOST') !== '127.0.0.1'
            || getenv('OROCONNECT_TEST_DB_PORT') !== '3307'
            || getenv('OROCONNECT_TEST_DB_NAME') !== 'oroconnect_func_test'
            || !($pdo instanceof PDO)
        ) {
            return false;
        }

        try {
            $identity = $pdo->query(
                'SELECT DATABASE() AS database_name, @@port AS port, @@datadir AS data_directory'
            )->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return false;
        }

        if (!is_array($identity)) {
            return false;
        }

        $dataDirectory = strtolower(str_replace('\\', '/', (string) ($identity['data_directory'] ?? '')));
        return ($identity['database_name'] ?? null) === 'oroconnect_func_test'
            && (int) ($identity['port'] ?? 0) === 3307
            && $dataDirectory === 'c:/users/user/documents/oroconnect_recovery_isolated_3307/data/'
            && RegistrationAutoApprovalConfiguration::hasUniqueMasterlistLink($pdo);
    }

    /**
     * Evaluate registration eligibility without changing account or resident state.
     *
     * @param array<string, mixed> $match
     * @param array<string, mixed> $submission
     * @param array<string, mixed> $evidence Optional PDO connection is used only
     *                                        to verify the isolated test database.
     * @return array{eligible:bool, pre_identity_criteria_met:bool, enabled:bool, reasons:list<string>}
     */
    public static function evaluate(array $match, array $submission, array $evidence): array
    {
        $enabled = self::isEnabled($evidence['pdo'] ?? null);
        $reasons = [];
        $classification = (string) ($match['classification'] ?? '');
        $candidates = $match['candidates'] ?? null;
        $candidate = is_array($candidates) && count($candidates) === 1 && is_array($candidates[0])
            ? $candidates[0]
            : null;

        if ($classification !== ResidentMatchingService::POSSIBLE_MATCH) {
            $reasons[] = 'not_a_unique_possible_match';
        }
        if ((int) ($match['strong_candidate_count'] ?? 0) !== 1) {
            $reasons[] = 'not_exactly_one_strong_candidate';
        }
        if ((int) ($match['candidate_count'] ?? 0) !== 1 || $candidate === null) {
            $reasons[] = 'candidate_not_unique';
        }

        if ($candidate !== null) {
            $normalizedMatch = ($candidate['normalized_four_field_name_match'] ?? null) === true;
            $exactMatch = ($candidate['exact_four_field_name_match'] ?? null) === true;
            if (!$normalizedMatch && !$exactMatch) {
                $reasons[] = 'four_field_name_match_incomplete';
            } elseif (!$exactMatch && (int) ($candidate['corroboration_count'] ?? 0) < 1) {
                $reasons[] = 'normalized_match_requires_corroboration';
            }
            if (!ResidentMatchingService::isEligibleOfficialRecord($candidate)) {
                $reasons[] = 'candidate_not_active_official_masterlist';
            }
            if (($candidate['user_id'] ?? null) !== null) {
                $reasons[] = 'candidate_already_linked';
            }
        }

        // DB-RECOVERY-13B: Purok is a resident attribute, not a matching
        // prerequisite. Only the four name fields gate name-match eligibility.
        foreach (['submitted_name', 'first_name', 'last_name', 'email', 'phone_number'] as $field) {
            if (ResidentMatchingService::normalizeName($submission[$field] ?? null) === '') {
                $reasons[] = 'incomplete_submission_' . $field;
            }
        }
        if ($candidate !== null) {
            $submittedBirthdate = ResidentMatchingService::normalizeDate($submission['birthdate'] ?? null);
            $candidateBirthdate = ResidentMatchingService::normalizeDate($candidate['birthdate'] ?? null);
            if ($submittedBirthdate !== '' && $candidateBirthdate !== '' && $submittedBirthdate !== $candidateBirthdate) {
                $reasons[] = 'birthdate_corroboration_conflict';
            }

            $submittedAddress = ResidentMatchingService::normalizeAddress(
                $submission['address'] ?? null,
                $submission['house_no'] ?? null,
                $submission['purok'] ?? null
            );
            $candidateAddress = ResidentMatchingService::normalizeAddress(
                $candidate['address'] ?? null,
                $candidate['house_no'] ?? null,
                $candidate['purok'] ?? null
            );
            if ($submittedAddress !== '' && $candidateAddress !== '' && $submittedAddress !== $candidateAddress) {
                $reasons[] = 'address_corroboration_conflict';
            }
        }

        if (!filter_var((string) ($submission['email'] ?? ''), FILTER_VALIDATE_EMAIL)) {
            $reasons[] = 'invalid_submission_email';
        }
        $phoneDigits = preg_replace('/\D+/', '', (string) ($submission['phone_number'] ?? '')) ?? '';
        if (!preg_match('/^(09\d{9}|639\d{9})$/', $phoneDigits)) {
            $reasons[] = 'invalid_submission_phone_number';
        }
        // Optional names may be NULL or empty; the exact matcher has already
        // compared them. No sentinel (including "None") is an empty value.
        if ((int) ($submission['user_id'] ?? 0) < 1) {
            $reasons[] = 'missing_submission_owner';
        }

        foreach (['selfie_path', 'government_id_path'] as $field) {
            if (trim((string) ($evidence[$field] ?? '')) === '') {
                $reasons[] = 'missing_' . $field;
            }
        }
        if ((int) ($evidence['verification_log_id'] ?? 0) < 1) {
            $reasons[] = 'missing_verification_log';
        }
        if (strtolower(trim((string) ($evidence['verification_status'] ?? ''))) !== 'pending') {
            $reasons[] = 'verification_not_pending';
        }
        if (!in_array(strtolower(trim((string) ($evidence['government_id_type'] ?? ''))), [
            'national_id', 'postal_id', 'drivers_license',
        ], true)) {
            $reasons[] = 'invalid_government_id_type';
        }
        if ((int) ($evidence['user_id'] ?? 0) < 1 || (int) ($evidence['user_id'] ?? 0) !== (int) ($submission['user_id'] ?? 0)) {
            $reasons[] = 'evidence_owner_mismatch';
        }

        $preIdentityCriteriaMet = $reasons === [];
        // OTP proves email control only. It never establishes resident identity.
        if (empty($evidence['email_ownership_verified'])) {
            $reasons[] = 'email_ownership_unverified';
        }
        if (!$enabled) {
            $reasons[] = 'automatic_approval_disabled';
        }

        return [
            'eligible' => $reasons === [],
            'pre_identity_criteria_met' => $preIdentityCriteriaMet,
            'enabled' => $enabled,
            'reasons' => array_values(array_unique($reasons)),
        ];
    }
}
