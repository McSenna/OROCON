<?php
declare(strict_types=1);

require_once __DIR__ . '/RegistrationNameInput.php';
require_once __DIR__ . '/RegistrationIntakeJson.php';
require_once __DIR__ . '/DemoAccountPolicy.php';

/**
 * Database-free Revision 2 scalar/closed-DTO validation, NOT submission approval.
 * No policy file, session, OTP service, upload, clock configuration or DB bootstrap.
 * Caller must decode with RegistrationIntakeJson before calling validate().
 * Success includes confirmed details only; never password/OTP/consent input copies.
 * A2 must separately verify ownership, approved profiles/notices, OTP, immutable
 * evidence, correction authority and all account-state/Module01B activation gates.
 */
final class RegistrationIntakeFieldPolicy
{
    public const SCHEMA_VERSION = 'registration-intake.v1';
    public const ID_TYPES = ['national_id', 'postal_id', 'drivers_license'];
    private const OPTIONAL_LIMITS = [
        'place_of_birth' => 150, 'gender' => 20, 'house_no' => 50,
        'address' => 2000, 'purok' => 100, 'id_number' => 100,
    ];
    private const CORRECTION_REASONS = ['ocr_reading_error', 'information_changed', 'not_on_id', 'other'];

    /**
     * $now is an optional trusted server clock for deterministic tests.
     * $idType is optional SERVER-owned profile context, never a substitute for
     * approved-profile/evidence validation. Submit DTO deliberately has no id_type.
     * @return array{valid:bool,http_status:int,code:?string,errors:array,data:mixed}
     */
    public static function validate(
        #[SensitiveParameter] mixed $request,
        string $operation = 'submit',
        ?DateTimeImmutable $now = null,
        ?string $idType = null
    ): array {
        $shape = RegistrationIntakeJson::validateShape($request, $operation);
        if (!$shape['valid']) {
            return $shape;
        }
        if ($idType !== null && !in_array($idType, self::ID_TYPES, true)) {
            return RegistrationIntakeJson::failure(503, 'invalid_profile_context',
                ['_request' => 'The approved identity profile is unavailable.']);
        }
        $errors = [];
        $data = [];
        self::token($request, 'request_id', '/^[a-f0-9]{32}$/D', $errors);
        if (in_array($operation, ['intake', 'submit', 'resubmit'], true)) {
            if (($request->schema_version ?? null) !== self::SCHEMA_VERSION) {
                $errors['schema_version'] = 'Use the supported registration intake version.';
            }
        }
        if ($operation === 'intake') {
            if (!is_string($request->id_type ?? null) || !in_array($request->id_type, self::ID_TYPES, true)) {
                $errors['id_type'] = "Select National ID, Postal ID or Driver's License.";
            }
            self::requiredText($request, 'profile_id', $errors);
            self::consent($request->upload_consent ?? null, 'upload_consent', $errors);
        } else {
            self::token($request, 'intake_id', '/^[a-f0-9]{32}$/D', $errors);
            self::revision($request, $operation === 'revision' ? 'expected_revision' : 'revision', $errors);
            if ($operation === 'ocr') {
                self::token($request, 'evidence_id', '/^[a-f0-9]{32}$/D', $errors);
            } elseif ($operation === 'revision') {
                if (!is_string($request->reason ?? null) || !in_array($request->reason,
                    ['retake', 'change_supported_profile', 'staff_correction'], true)) {
                    $errors['reason'] = 'Select a supported revision reason.';
                }
                self::requiredText($request, 'profile_id', $errors);
                if (property_exists($request, 'correction_request_id')) {
                    self::token($request, 'correction_request_id', '/^[a-f0-9]{32}$/D', $errors);
                } elseif (($request->reason ?? null) === 'staff_correction') {
                    $errors['correction_request_id'] = 'Provide the current correction request identifier.';
                }
                // Whether a case was submitted and which targets are open is A2 state.
            } else {
                self::token($request, 'extraction_result_sha256', '/^[a-f0-9]{64}$/D', $errors);
                $details = self::validateDetails($request->details ?? null, $now, $idType);
                $errors += $details['errors'];
                if ($details['valid']) {
                    $data = $details['data'];
                }
                if ($operation === 'submit') {
                    self::password($request->password ?? null, $errors);
                    self::token($request, 'registration_challenge_id', '/^[1-9][0-9]{0,19}$/D', $errors);
                    self::token($request, 'registration_attempt_id', '/^[a-f0-9]{64}$/D', $errors);
                } else {
                    self::token($request, 'correction_request_id', '/^[a-f0-9]{32}$/D', $errors);
                    self::revision($request, 'expected_parent_revision', $errors);
                }
                if (($request->information_confirmed ?? null) !== true) {
                    $errors['information_confirmed'] = 'Review and confirm the current registration information.';
                }
                self::consent($request->submission_consent ?? null, 'submission_consent', $errors);
                self::corrections($request->corrections ?? null, $errors);
            }
        }
        return self::result($errors, $data);
    }

    /**
     * Closed details object only; optional strings become null when truly blank.
     * Nonblank confirmed name/address/ID spelling, whitespace and case are retained.
     * Email and phone have explicit legacy-compatible normalization in returned data.
     */
    public static function validateDetails(
        #[SensitiveParameter] mixed $details,
        ?DateTimeImmutable $now = null,
        ?string $idType = null
    ): array {
        $wrapper = new stdClass();
        $wrapper->details = $details;
        $shape = RegistrationIntakeJson::validateShape($wrapper, 'submit');
        if (!$shape['valid']) {
            return $shape;
        }
        if ($idType !== null && !in_array($idType, self::ID_TYPES, true)) {
            return RegistrationIntakeJson::failure(503, 'invalid_profile_context',
                ['_request' => 'The approved identity profile is unavailable.']);
        }
        $input = get_object_vars($details);
        $errors = [];
        $normalized = [];
        $names = [];
        foreach (['first_name', 'middle_name', 'last_name', 'suffix'] as $field) {
            $required = in_array($field, ['first_name', 'last_name'], true);
            if (!array_key_exists($field, $input)) {
                if (!$required) {
                    $names[$field] = null;
                }
                continue;
            }
            $value = $input[$field];
            if ($value !== null && (!is_string($value) || !self::safeText($value))) {
                $errors['details.' . $field] = 'Enter a valid text value without control characters.';
                continue;
            }
            $names[$field] = !$required && ($value === null || self::blank($value)) ? null : $value;
        }
        // Reuse current scalar/name bounds without importing its DB-backed callers.
        [$nameValues, $nameErrors] = RegistrationNameInput::validate($names);
        foreach ($nameErrors as $field => $message) {
            $errors['details.' . $field] ??= $message;
        }
        $normalized += $nameValues;
        $composed = null;
        if (!array_intersect(array_keys($errors), ['details.first_name', 'details.middle_name', 'details.last_name', 'details.suffix'])) {
            $parts = array_values(array_filter(array_map(static fn (string $key): ?string => $nameValues[$key] ?? null,
                ['first_name', 'middle_name', 'last_name', 'suffix']), static fn (?string $value): bool => $value !== null && $value !== ''));
            $composed = implode(' ', $parts);
            if (self::length($composed) > 120) {
                $errors['details.name_legacy_composed'] = 'Your full name must fit within 120 characters. Review the name fields.';
            }
        }

        $email = $input['email'] ?? null;
        if (!is_string($email) || !self::safeText($email) || self::length($email) > 150 || DemoAccountPolicy::reserved($email)
            || filter_var(strtolower(trim($email)), FILTER_VALIDATE_EMAIL) === false) {
            $errors['details.email'] = 'Enter a valid email address of no more than 150 characters and verify it.';
        } else {
            $normalized['email'] = strtolower(trim($email));
        }
        $phone = $input['phone_number'] ?? null;
        // Match existing AuthController digit normalization; do not claim ownership.
        $digits = is_string($phone) ? preg_replace('/\D+/', '', $phone) : '';
        if (!is_string($phone) || !self::safeText($phone) || self::length($phone) > 20
            || preg_match('/^(?:09[0-9]{9}|639[0-9]{9})$/D', $digits ?? '') !== 1) {
            $errors['details.phone_number'] = 'Enter a valid Philippine mobile number such as 09XXXXXXXXX.';
        } else {
            $normalized['phone_number'] = $digits;
        }
        foreach (self::OPTIONAL_LIMITS as $field => $limit) {
            $value = $input[$field] ?? null;
            if ($value === null) {
                $normalized[$field] = null;
            } elseif (!is_string($value) || !self::safeText($value) || self::length($value) > $limit) {
                $errors['details.' . $field] = 'Enter a valid text value of no more than ' . $limit . ' characters without control characters.';
            } else {
                $normalized[$field] = self::blank($value) ? null : $value;
            }
        }
        // Only a PCN is accepted when the caller supplies trusted National ID context.
        // No PSN or OCR character repair. Other profile formats remain reviewable.
        if ($idType === 'national_id' && isset($normalized['id_number'])
            && preg_match('/^[0-9 -]+$/D', $normalized['id_number']) === 1) {
            $pcn = preg_replace('/[ -]/', '', $normalized['id_number']);
            if (strlen($pcn ?? '') !== 16) {
                $errors['details.id_number'] = 'Enter a 16-digit National ID PCN, not a PSN.';
            }
        } elseif ($idType === 'national_id' && isset($normalized['id_number'])) {
            $errors['details.id_number'] = 'Enter a 16-digit National ID PCN, not a PSN.';
        }
        $birthdate = $input['birthdate'] ?? null;
        if ($birthdate === null || $birthdate === '') {
            $normalized['birthdate'] = null;
        } else {
            $match = [];
            $today = ($now ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))
                ->setTimezone(new DateTimeZone('Asia/Manila'))->format('Y-m-d');
            if (!is_string($birthdate) || preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $birthdate, $match) !== 1
                || !checkdate((int) $match[2], (int) $match[3], (int) $match[1]) || $birthdate > $today) {
                $errors['details.birthdate'] = 'Enter a valid birthdate in YYYY-MM-DD format that is not in the future.';
            } else {
                $normalized['birthdate'] = $birthdate;
            }
        }
        return self::result($errors, ['details' => $normalized, 'name_legacy_composed' => $composed]);
    }

    private static function password(#[SensitiveParameter] mixed $password, array &$errors): void
    {
        // Latest owner decision: 8 Unicode CODE POINTS minimum; legacy PHP still
        // uses strlen >= 8 bytes and is deliberately unchanged by this helper.
        // No trimming, truncation, hashing, storage or fast derivative here.
        if (!is_string($password) || !self::safeText($password) || self::length($password) < 8 || strlen($password) > 72) {
            $errors['password'] = 'Use at least 8 Unicode characters and no more than 72 UTF-8 bytes without control characters.';
        }
    }

    private static function token(#[SensitiveParameter] stdClass $object, string $key, string $pattern, array &$errors): void
    {
        if (!is_string($object->{$key} ?? null) || preg_match($pattern, $object->{$key}) !== 1) {
            $errors[$key] = 'Provide a valid current identifier or digest.';
        }
    }

    private static function revision(#[SensitiveParameter] stdClass $object, string $key, array &$errors): void
    {
        if (!is_int($object->{$key} ?? null) || $object->{$key} < 1 || $object->{$key} > 2147483647) {
            $errors[$key] = 'Provide a positive revision integer no greater than 2147483647.';
        }
    }

    private static function requiredText(#[SensitiveParameter] stdClass $object, string $key, array &$errors): void
    {
        if (!is_string($object->{$key} ?? null) || !self::safeText($object->{$key}) || self::blank($object->{$key})) {
            $errors[$key] = 'Provide a nonblank valid text value without control characters.';
        }
    }

    private static function consent(#[SensitiveParameter] mixed $value, string $path, array &$errors): void
    {
        if (!$value instanceof stdClass) {
            $errors[$path] = 'Provide the current notice acknowledgement object.';
            return;
        }
        $local = [];
        self::requiredText($value, 'notice_version', $local);
        self::token($value, 'notice_sha256', '/^[a-f0-9]{64}$/D', $local);
        if (($value->accepted ?? null) !== true) {
            $local['accepted'] = 'Explicit acknowledgement is required.';
        }
        foreach ($local as $field => $message) {
            $errors[$path . '.' . $field] = $message;
        }
        // Syntax only: no actual notice version/hash/purpose is approved by A1.
    }

    private static function corrections(#[SensitiveParameter] mixed $value, array &$errors): void
    {
        if (!$value instanceof stdClass) {
            $errors['corrections'] = 'Provide a corrections object, empty when no corrections are declared.';
            return;
        }
        foreach (RegistrationIntakeJson::CORRECTION_FIELDS as $field) {
            if (!property_exists($value, $field)) {
                continue;
            }
            $entry = $value->{$field};
            if (!$entry instanceof stdClass) {
                $errors['corrections.' . $field] = 'Provide a correction reason object.';
                continue;
            }
            if (!is_string($entry->reason ?? null) || !in_array($entry->reason, self::CORRECTION_REASONS, true)) {
                $errors['corrections.' . $field . '.reason'] = 'Select a supported correction reason.';
            }
            if (property_exists($entry, 'note') && (!is_string($entry->note) || !self::safeText($entry->note) || self::length($entry->note) > 300)) {
                $errors['corrections.' . $field . '.note'] = 'Enter a note of no more than 300 characters without control characters.';
            }
        }
    }

    private static function safeText(#[SensitiveParameter] string $value): bool
    {
        return preg_match('//u', $value) === 1 && preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $value) === 0;
    }

    private static function blank(#[SensitiveParameter] string $value): bool
    {
        return preg_match('/^[\p{Z}\s]*$/uD', $value) === 1;
    }

    private static function length(#[SensitiveParameter] string $value): int
    {
        $length = preg_match_all('/./us', $value);
        return $length === false ? PHP_INT_MAX : $length;
    }

    private static function result(array $errors, #[SensitiveParameter] array $data): array
    {
        if ($errors !== []) {
            return RegistrationIntakeJson::failure(422, 'validation_failed', $errors);
        }
        return ['valid' => true, 'http_status' => 200, 'code' => null, 'errors' => [], 'data' => $data];
    }
}
