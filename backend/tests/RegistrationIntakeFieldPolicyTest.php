<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) {
    fwrite(STDERR, "Run with php -n and no database drivers.\n");
    exit(2);
}
require_once __DIR__ . '/../services/RegistrationIntakeFieldPolicy.php';

$checks = 0;
$failed = 0;
$check = static function (bool $condition, string $label) use (&$checks, &$failed): void {
    ++$checks;
    if (!$condition) {
        ++$failed;
        fwrite(STDERR, 'FAIL: ' . $label . "\n");
    }
};
// Any warning/type coercion during adversarial validation is a test failure.
set_error_handler(static function (): never { throw new ErrorException('Unexpected runtime diagnostic.'); });
$now = new DateTimeImmutable('2026-11-29T10:00:00Z');
$details = static fn (): stdClass => (object) [
    'first_name' => 'A', 'last_name' => '李', 'email' => 'resident@synthetic.invalid',
    'phone_number' => '09000000000',
];
$notice = static fn (): stdClass => (object) [
    'notice_version' => 'synthetic-not-approved', 'notice_sha256' => str_repeat('a', 64), 'accepted' => true,
];
$submit = static fn (): stdClass => (object) [
    'schema_version' => 'registration-intake.v1', 'intake_id' => str_repeat('a', 32),
    'revision' => 1, 'request_id' => str_repeat('b', 32), 'extraction_result_sha256' => str_repeat('c', 64),
    'details' => $details(), 'password' => 'test-password', 'registration_challenge_id' => '1',
    'registration_attempt_id' => str_repeat('d', 64), 'information_confirmed' => true,
    'submission_consent' => $notice(), 'corrections' => new stdClass(),
];
$intake = static fn (): stdClass => (object) [
    'schema_version' => 'registration-intake.v1', 'request_id' => str_repeat('b', 32),
    'id_type' => 'national_id', 'profile_id' => 'synthetic-layout-not-approved', 'upload_consent' => $notice(),
];
$validate = static fn (mixed $value, string $operation = 'submit', ?string $idType = null): array =>
    RegistrationIntakeFieldPolicy::validate($value, $operation, $now, $idType);
$invalidField = static function (array $result, string $field) use ($check): void {
    $check($result['valid'] === false && $result['http_status'] === 422 && $result['code'] === 'validation_failed'
        && isset($result['errors'][$field]) && $result['data'] === null, 'field-specific safe rejection: ' . $field);
};

try {
    $timezoneBefore = date_default_timezone_get();
    foreach ([null, [], 'not an object', 1, true] as $badRoot) {
        $invalidField($validate($badRoot), '_request');
    }
    $check($validate($submit())['valid'], 'minimal required fields and single-character Unicode names');
    $decoded = RegistrationIntakeJson::decode(json_encode($submit(), JSON_THROW_ON_ERROR));
    $check($decoded['valid'] && $validate($decoded['data'])['valid'], 'strict decoder to scalar validator handoff');
    foreach (['request_id' => 32, 'registration_attempt_id' => 64, 'registration_challenge_id' => 20] as $field => $size) {
        $p = $submit(); $body = json_encode($p, JSON_THROW_ON_ERROR);
        $body = str_replace('"' . $field . '":"' . $p->{$field} . '"', '"' . $field . '":' . str_repeat('9', $size), $body);
        $decoded = RegistrationIntakeJson::decode($body);
        $check($decoded['valid'] && !is_string($decoded['data']->{$field}), 'JSON number retains numeric type through decoding');
        $invalidField($validate($decoded['data']), $field);
    }
    foreach (get_object_vars($submit()) as $key => $_) {
        $p = $submit(); unset($p->{$key});
        $expected = $key === 'submission_consent' ? 'submission_consent' : $key;
        $invalidField($validate($p), $expected);
    }
    foreach (['first_name', 'last_name', 'email', 'phone_number'] as $key) {
        $p = $submit(); unset($p->details->{$key});
        $invalidField($validate($p), 'details.' . $key);
    }
    foreach (['middle_name', 'suffix', 'birthdate', 'place_of_birth', 'gender', 'house_no', 'address', 'purok', 'id_number'] as $key) {
        foreach ([null, ''] as $value) {
            $p = $submit(); $p->details->{$key} = $value; $r = $validate($p);
            $check($r['valid'] && $r['data']['details'][$key] === null, 'optional absent/null/empty semantics: ' . $key);
        }
    }
    foreach (['middle_name', 'suffix', 'address'] as $key) {
        $p = $submit(); $p->details->{$key} = " \u{00A0}\u{3000} "; $r = $validate($p);
        $check($r['valid'] && $r['data']['details'][$key] === null, 'optional Unicode blank is null: ' . $key);
    }
    $p = $submit(); $p->details->middle_name = 'None'; $p->details->suffix = 'None';
    $check($validate($p)['data']['details']['middle_name'] === 'None'
        && $validate($p)['data']['details']['suffix'] === 'None', 'literal None is preserved, never manufactured/erased');
    $p = $submit(); $p->details->first_name = "  Ana \u{00C9}  "; $p->details->middle_name = " Mari\u{0301}a ";
    $p->details->last_name = " O'Neil-Santos "; $p->details->suffix = ' Jr. ';
    $before = serialize($p); $r = $validate($p);
    $check($r['valid'] && serialize($p) === $before && $r['data']['details']['first_name'] === $p->details->first_name
        && $r['data']['details']['middle_name'] === $p->details->middle_name, 'no input mutation or hidden name normalization');
    $check($r['data']['name_legacy_composed'] === implode(' ', [$p->details->first_name, $p->details->middle_name,
        $p->details->last_name, $p->details->suffix]), 'derived name follows current deterministic composition');
    foreach (['first_name' => 100, 'middle_name' => 100, 'last_name' => 100, 'suffix' => 20,
        'place_of_birth' => 150, 'gender' => 20, 'house_no' => 50, 'address' => 2000, 'purok' => 100, 'id_number' => 100] as $field => $limit) {
        $p = $submit(); $p->details->first_name = 'A'; $p->details->last_name = 'B';
        $p->details->{$field} = str_repeat('界', $limit);
        $check($validate($p)['valid'], 'Unicode code-point limit inclusive: ' . $field);
        $p->details->{$field} .= '界';
        $invalidField($validate($p), 'details.' . $field);
    }
    $p = $submit(); $p->details->first_name = str_repeat('界', 59); $p->details->last_name = str_repeat('B', 60);
    $check($validate($p)['valid'], 'derived name exactly120 code points');
    $p->details->last_name .= 'B'; $invalidField($validate($p), 'details.name_legacy_composed');
    $p = $submit(); $p->details->first_name = "𠮷";
    $check($validate($p)['valid'], 'supplementary Unicode name is one code point');
    foreach (['', ' ', "\u{00A0}\u{3000}", null] as $bad) {
        $p = $submit(); $p->details->first_name = $bad; $invalidField($validate($p), 'details.first_name');
    }
    foreach (RegistrationIntakeJson::DETAIL_FIELDS as $field) {
        foreach ([false, true, 0, 1.25, [], new stdClass(), "bad\xFF", "bad\x00", "bad\tvalue", "bad\u{0085}", "bad\u{2028}"] as $bad) {
            $p = $submit(); $p->details->{$field} = $bad; $invalidField($validate($p), 'details.' . $field);
        }
    }
    $p = $submit(); $p->details->email = '  Resident@Synthetic.Invalid  ';
    $check($validate($p)['data']['details']['email'] === 'resident@synthetic.invalid', 'existing lowercase/trim email normalization');
    $p->details->email = str_repeat('a', 64) . '@' . str_repeat('b', 63) . '.' . str_repeat('c', 21);
    $check(strlen($p->details->email) === 150 && $validate($p)['valid'], 'email exactly150 characters');
    $p->details->email .= 'c'; $invalidField($validate($p), 'details.email');
    foreach (['not-an-email', 'missing@', '', null, 'reserved@demo.invalid', '  Reserved@DEMO.INVALID  '] as $bad) {
        $p = $submit(); $p->details->email = $bad; $invalidField($validate($p), 'details.email');
    }
    foreach (['09000000000', '639000000000', '+63 900 000 0000'] as $phone) {
        $p = $submit(); $p->details->phone_number = $phone; $r = $validate($p);
        $check($r['valid'] && $r['data']['details']['phone_number'] === preg_replace('/\D+/', '', $phone), 'legacy-compatible PH normalization');
    }
    foreach (['0900000000', '091234567890', '6309000000000', '00123456789', '', str_repeat(' ', 21) . '09000000000'] as $bad) {
        $p = $submit(); $p->details->phone_number = $bad; $invalidField($validate($p), 'details.phone_number');
    }
    foreach ([['1234567', false], ['12345678', true], [str_repeat('x', 72), true], [str_repeat('x', 73), false],
        [str_repeat('é', 7), false], [str_repeat('é', 8), true], [str_repeat('é', 36), true], [str_repeat('é', 37), false],
        [str_repeat('😀', 18), true], [str_repeat('😀', 19), false], ['😀abcd', false], [str_repeat("a\u{0301}", 4), true],
        ['        ', true], ['  abcdef  ', true], ["1234567\xFF", false], ["1234567\0", false],
        [false, false], [12345678, false], [[], false], [new stdClass(), false], [null, false]] as [$password, $expected]) {
        $p = $submit(); $p->password = $password; $before = serialize($p); $r = $validate($p);
        $check($r['valid'] === $expected && serialize($p) === $before, 'password code-point/UTF8-byte/type boundary without mutation');
        if (!$expected) { $invalidField($r, 'password'); }
    }
    $p = $submit(); $r = $validate($p);
    $safe = json_encode($r, JSON_THROW_ON_ERROR);
    $check(!str_contains($safe, $p->password) && !str_contains($safe, $p->registration_attempt_id)
        && !array_key_exists('password', $r['data']), 'field success never returns password or OTP credential');
    foreach (['2000-02-29', '1800-01-01', '0001-01-01', '2026-11-29'] as $date) {
        $p = $submit(); $p->details->birthdate = $date; $check($validate($p)['valid'], 'real historical/today date, no invented age gate');
    }
    foreach (['1900-02-29', '2026-02-30', '2026-11-30', '01/02/2000', '2000-1-01', '0000-01-01', '2000-01-01T00:00:00Z', ' 2000-01-01'] as $date) {
        $p = $submit(); $p->details->birthdate = $date; $invalidField($validate($p), 'details.birthdate');
    }
    $p = $submit(); $p->details->birthdate = '2026-11-30';
    $check(RegistrationIntakeFieldPolicy::validate($p, 'submit', new DateTimeImmutable('2026-11-29T16:00:00Z'))['valid'], 'date uses Manila rollover, not UTC');
    foreach (RegistrationIntakeFieldPolicy::ID_TYPES as $type) {
        $p = $intake(); $p->id_type = $type; $check($validate($p, 'intake')['valid'], 'exact accepted ID identifier: ' . $type);
    }
    foreach (['passport', 'umid', 'philhealth', 'National_ID', 'drivers-license', '', null, 1, true, [], new stdClass()] as $type) {
        $p = $intake(); $p->id_type = $type; $invalidField($validate($p, 'intake'), 'id_type');
    }
    foreach (array_keys(get_object_vars($intake())) as $key) {
        $p = $intake(); unset($p->{$key}); $invalidField($validate($p, 'intake'), $key);
    }
    foreach ([false, 1, 'true', null] as $bad) {
        $p = $submit(); $p->information_confirmed = $bad; $invalidField($validate($p), 'information_confirmed');
        $p = $submit(); $p->submission_consent->accepted = $bad; $invalidField($validate($p), 'submission_consent.accepted');
    }
    foreach (['notice_version', 'notice_sha256', 'accepted'] as $key) {
        $p = $submit(); unset($p->submission_consent->{$key}); $invalidField($validate($p), 'submission_consent.' . $key);
    }
    foreach ([['notice_version', ''], ['notice_version', true], ['notice_version', "bad\x01"],
        ['notice_sha256', str_repeat('A', 64)], ['notice_sha256', str_repeat('a', 63)], ['notice_sha256', 1]] as [$key, $bad]) {
        $p = $submit(); $p->submission_consent->{$key} = $bad; $invalidField($validate($p), 'submission_consent.' . $key);
    }
    foreach ([null, '', 1, false, "bad\nprofile"] as $bad) {
        $p = $intake(); $p->profile_id = $bad; $invalidField($validate($p, 'intake'), 'profile_id');
    }
    $p = $submit(); $p->details->gender = 'Owner-entered'; $p->details->purok = 'Not a configured list';
    $check($validate($p)['valid'], 'no invented demographic vocabulary or location eligibility list');
    $p = $submit(); $p->corrections->first_name = (object) ['reason' => 'ocr_reading_error', 'note' => str_repeat('界', 300)];
    $check($validate($p)['valid'], 'bounded correction reason and optional private note');
    $p->corrections->first_name->note .= '界'; $invalidField($validate($p), 'corrections.first_name.note');
    $p->corrections->first_name = (object) ['reason' => 'approved_by_client']; $invalidField($validate($p), 'corrections.first_name.reason');
    foreach (['role', 'user_id', 'verification_status', 'selfie_image', 'livenessPassed_local_flag', 'real_face_comparison_and_pad_proof',
        'eligibility_decision', 'government_id_image', 'ocr_data', 'email_otp', 'confirmPassword', 'name_legacy_composed'] as $field) {
        $p = $submit(); $p->{$field} = 'synthetic-forged-claim'; $invalidField($validate($p), '_unknown');
    }
    $p = $submit(); $p->details->verification_status = 'verified'; $invalidField($validate($p), 'details._unknown');
    foreach (['intake_id', 'request_id', 'extraction_result_sha256', 'registration_challenge_id', 'registration_attempt_id'] as $field) {
        foreach (['', '0', ' 1', 1, false, str_repeat('F', 64)] as $bad) {
            $p = $submit(); $p->{$field} = $bad; $invalidField($validate($p), $field);
        }
    }
    $p = $submit(); $p->registration_challenge_id = str_repeat('9', 20); $check($validate($p)['valid'], 'OTP challenge20-digit syntax only, no proof of existence');
    $p->registration_challenge_id .= '9'; $invalidField($validate($p), 'registration_challenge_id');
    foreach ([0, -1, 2147483648, 1.0, '1', true, null] as $bad) {
        $p = $submit(); $p->revision = $bad; $invalidField($validate($p), 'revision');
    }
    $p = $submit(); $p->revision = 2147483647; $check($validate($p)['valid'], 'revision exact upper bound');
    $p = $submit(); $p->details->id_number = '1111-2222-3333-4444';
    $check($validate($p, 'submit', 'national_id')['valid'], 'trusted National profile context permits PCN syntax without altering it');
    foreach (['111122223333', '11112222333344445', 'IIII-2222-3333-4444'] as $bad) {
        $p->details->id_number = $bad; $invalidField($validate($p, 'submit', 'national_id'), 'details.id_number');
    }
    $check($validate($submit(), 'submit', 'invented-profile-type')['http_status'] === 503, 'invalid server profile context fails closed');
    $p = $submit(); unset($p->password, $p->registration_challenge_id, $p->registration_attempt_id);
    $p->correction_request_id = str_repeat('e', 32); $p->expected_parent_revision = 1;
    $check($validate($p, 'resubmit')['valid'], 'resubmit has no credential fields');
    foreach (['password', 'registration_challenge_id', 'registration_attempt_id'] as $field) {
        $q = clone $p; $q->{$field} = 'forbidden'; $invalidField($validate($q, 'resubmit'), '_unknown');
    }
    $ocr = (object) ['intake_id' => str_repeat('a', 32), 'revision' => 1, 'request_id' => str_repeat('b', 32), 'evidence_id' => str_repeat('c', 32)];
    $check($validate($ocr, 'ocr')['valid'], 'OCR reference syntax only; no OCR processing invoked');
    $revision = (object) ['intake_id' => str_repeat('a', 32), 'expected_revision' => 1, 'request_id' => str_repeat('b', 32),
        'reason' => 'retake', 'profile_id' => 'synthetic-not-approved'];
    $check($validate($revision, 'revision')['valid'], 'draft revision syntax');
    $revision->reason = 'staff_correction'; $invalidField($validate($revision, 'revision'), 'correction_request_id');
    $revision->correction_request_id = str_repeat('c', 32); $check($validate($revision, 'revision')['valid'], 'correction syntax never proves staff authorization');
    foreach (['first_name', 'password'] as $field) {
        $p = $submit();
        if ($field === 'password') { $p->password = "SECRET\xFF"; } else { $p->details->first_name = "PRIVATE\xFF"; }
        $r = $validate($p); $encoded = json_encode($r, JSON_THROW_ON_ERROR);
        $check(!str_contains($encoded, 'SECRET') && !str_contains($encoded, 'PRIVATE'), 'error never reflects request content');
    }
    $p = $submit(); $p->details->first_name = ''; $p->password = 'short';
    $first = $validate($p); $reordered = (object) array_reverse(get_object_vars($p), true);
    $check($first === $validate($p) && $first === $validate($reordered), 'deterministic sorted error structure independent of top key order');
    $check(date_default_timezone_get() === $timezoneBefore, 'Manila validation does not modify the global timezone');
    $check($validate($submit(), 'unknown-contract')['http_status'] === 503, 'unsupported operation cannot select permissive schema');
    $included = array_map('basename', get_included_files());
    $check(array_diff($included, [basename(__FILE__), 'RegistrationIntakeFieldPolicy.php', 'RegistrationIntakeJson.php', 'RegistrationNameInput.php', 'DemoAccountPolicy.php']) === [],
        'only pure declarations loaded, no config/controller/DB bootstrap');
} finally {
    restore_error_handler();
}
echo "$checks A1 field-policy checks; $failed failures; database drivers absent; no network or production operations.\n";
exit($failed === 0 ? 0 : 1);
