<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) {
    fwrite(STDERR, "Run with php -n and no database drivers.\n");
    exit(2);
}
require_once __DIR__ . '/../services/RegistrationIntakeJson.php';
$checks = 0;
$failed = 0;
$check = static function (bool $condition, string $label) use (&$checks, &$failed): void {
    ++$checks;
    if (!$condition) {
        ++$failed;
        fwrite(STDERR, 'FAIL: ' . $label . "\n");
    }
};
$expect = static function (string $body, int $status, string $code, string $operation = 'submit') use ($check): array {
    $result = RegistrationIntakeJson::decode($body, $operation);
    $check(!$result['valid'] && $result['http_status'] === $status && $result['code'] === $code
        && $result['data'] === null && $result['errors'] !== [], 'bounded safe rejection: ' . $code);
    return $result;
};
set_error_handler(static function (): never { throw new ErrorException('Unexpected decoder diagnostic.'); });
try {
    $r = RegistrationIntakeJson::decode('{}');
    $check($r['valid'] && $r['data'] instanceof stdClass && $r['errors'] === [], 'empty JSON object preserved, required fields belong to field policy');
    $r = RegistrationIntakeJson::decode(" \t\r\n{\"details\":{\"first_name\":\"李\",\"middle_name\":null},\"corrections\":{}}\n");
    $check($r['valid'] && $r['data']->details instanceof stdClass && $r['data']->details->first_name === '李', 'Unicode/null/nested object preservation');
    $body = '{"details":{"first_name":"A"},"corrections":{"first_name":{"reason":"other"}}}';
    $check(RegistrationIntakeJson::decode($body)['valid'], 'same key in distinct objects is not a duplicate');
    foreach (['', ' ', '{', '[', '}', '{"revision":}', '{"revision":01}', '{"revision":+1}', '{"revision":.1}',
        '{"revision":1.}', '{"revision":1e}', '{"revision":NaN}', '{"revision":Infinity}', '{"revision":undefined}',
        '{"revision":true,}', '{"revision":false "request_id":"a"}', '{"details":[1,]}',
        '{"details":{"first_name":"a",}}', '{"revision":1}//comment', '{}{}', '{"revision":1}true',
        '{revision:1}', "{'revision':1}", '{"details":{"first_name":"unterminated}}',
        '{"details":{"first_name":"bad\xescape"}}', '{"details":{"first_name":"\uD800"}}',
        '{"details":{"first_name":"\uDC00"}}', "{\"details\":{\"first_name\":\"bad\nvalue\"}}",
        "\xEF\xBB\xBF{}", "{\"details\":{\"first_name\":\"\xFF\"}}"] as $bad) {
        $expect($bad, 400, 'invalid_json');
    }
    foreach (['[]', '[{}]', 'null', 'true', 'false', '0', '"text"', '1.25'] as $bad) {
        $expect($bad, 400, 'invalid_json_object');
    }
    foreach (['{"revision":1,"revision":2}', '{"revision":1,"\u0072evision":2}',
        '{"details":{"first_name":"A","first_name":"B"}}',
        '{"details":{"first_name":"A","first\u005fname":"B"}}',
        '{"corrections":{"first_name":{"reason":"other","reason":"not_on_id"}}}',
        '{"revision":[{"x":1,"x":2}]}', '{"revision":[{"x":[{"q":1,"q":2}]}]}',
        '{"0":1,"0":2}', '{"":1,"":2}', '{"a/b":1,"a\/b":2}',
        '{"\uD83D\uDE00":1,"😀":2}', '{"\u00e9":1,"é":2}',
        '{"submission_consent":{"accepted":true,"\u0061ccepted":false}}'] as $duplicate) {
        $expect($duplicate, 400, 'duplicate_json_key');
    }
    $r = $expect('{"0":1,"00":2}', 422, 'validation_failed');
    $check(isset($r['errors']['_unknown']), 'numeric-looking distinct keys not merged during duplicate scan');
    $expect('{"é":1,"e\u0301":2}', 422, 'validation_failed');
    foreach (['role', 'user_id', 'resident_id', 'verification_status', 'approval_state', 'liveness_passed',
        'livenessPassed', 'authenticity_verified', 'confidence', 'selfie_image', 'government_id_image',
        'ocr_data', 'email_otp', 'confirmPassword', 'name', 'name_legacy_composed'] as $key) {
        $expect(json_encode([$key => 'synthetic-forgery'], JSON_THROW_ON_ERROR), 422, 'validation_failed');
        $expect(json_encode(['details' => [$key => 'synthetic-forgery']], JSON_THROW_ON_ERROR), 422, 'validation_failed');
    }
    foreach (['{"details":[]}', '{"details":{"first_name":{"role":"admin"}}}',
        '{"details":{"first_name":["A"]}}', '{"corrections":[]}',
        '{"corrections":{"email":{"reason":"other"}}}', '{"corrections":{"first_name":{"note":{"role":"admin"}}}}',
        '{"corrections":{"first_name":{"role":"admin"}}}', '{"submission_consent":{"verification_status":"verified"}}',
        '{"submission_consent":[]}', '{"submission_consent":{"accepted":{"role":"admin"}}}',
        '{"password":{"role":"admin"}}', '{"revision":[]}', '{"registration_attempt_id":{}}'] as $wrongShape) {
        $expect($wrongShape, 422, 'validation_failed');
    }
    // Generate an independent valid-string corpus through the native JSON encoder.
    foreach (['', 'a"b', 'a\\b', 'a/b', "\b\f\n\r\t", "𠮷😀", "\u{0000}", "é", "e\u{0301}",
        '{"role":"text only"}', 'trailing\\', '\\"{}[],true:null'] as $text) {
        $encoded = json_encode((object) ['details' => (object) ['address' => $text]], JSON_THROW_ON_ERROR);
        $result = RegistrationIntakeJson::decode($encoded);
        $check($result['valid'] && $result['data']->details->address === $text, 'valid JSON string escapes preserved (scalar policy is separate)');
    }
    foreach ([0, -1, 12345, 1.25, 1e10, true, false, null] as $number) {
        $result = RegistrationIntakeJson::decode(json_encode((object) ['revision' => $number], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
        $check($result['valid'] && $result['data']->revision === $number, 'valid scalar JSON grammar; semantic revision checks remain separate');
    }
    $r = RegistrationIntakeJson::decode('{"revision":9999999999999999999999999999999999}');
    $check($r['valid'] && is_float($r['data']->revision), 'large numeric tokens never become trusted string identifiers');
    $expect('{"revision":' . str_repeat('[', 15) . '0' . str_repeat(']', 15) . '}', 422, 'validation_failed');
    $expect('{"revision":' . str_repeat('[', 16) . '0' . str_repeat(']', 16) . '}', 400, 'json_too_deep');
    $expect(str_repeat('{"x":', 17) . '0' . str_repeat('}', 17), 400, 'json_too_deep');
    $exact = '{}' . str_repeat(' ', RegistrationIntakeJson::MAX_BYTES - 2);
    $check(RegistrationIntakeJson::decode($exact)['valid'], 'exact131072-byte body accepted');
    $expect($exact . ' ', 413, 'request_too_large');
    $expect(str_repeat('x', RegistrationIntakeJson::MAX_BYTES + 1), 413, 'request_too_large');
    $many = []; for ($i = 0; $i < 1500; ++$i) { $many[] = '"k' . $i . '":0'; }
    $expect('{' . implode(',', $many) . ',"k1499":1}', 400, 'duplicate_json_key');
    foreach (['application/json', 'APPLICATION/JSON', 'application/json; charset=UTF-8', 'application/json; charset="utf-8"'] as $type) {
        $check(RegistrationIntakeJson::decode('{}', 'submit', $type)['valid'], 'documented JSON media type with optional UTF8 charset');
    }
    foreach (['', 'text/plain', 'application/x-www-form-urlencoded', 'application/json; charset=latin1', "application/json\r\nX-Test:1"] as $type) {
        $r = RegistrationIntakeJson::decode('{}', 'submit', $type);
        $check(!$r['valid'] && $r['code'] === 'invalid_content_type', 'no content-sniffing/form fallback');
    }
    $r = RegistrationIntakeJson::decode('{"PRIVATE-KEY-SENTINEL":"SECRET-PASSWORD-SENTINEL","details":{"PRIVATE-NESTED":"ID-SENTINEL"}}');
    $encoded = json_encode($r, JSON_THROW_ON_ERROR);
    foreach (['PRIVATE-KEY-SENTINEL', 'SECRET-PASSWORD-SENTINEL', 'PRIVATE-NESTED', 'ID-SENTINEL'] as $secret) {
        $check(!str_contains($encoded, $secret), 'unknown key and value are not echoed');
    }
    $r = $expect('{"PRIVATE-KEY-SENTINEL":1,"PRIVATE-KEY-SENTINEL":2}', 400, 'duplicate_json_key');
    $check(!str_contains(json_encode($r, JSON_THROW_ON_ERROR), 'PRIVATE-KEY-SENTINEL'), 'duplicate-key diagnostics do not disclose the key');
    foreach (['intake', 'ocr', 'submit', 'resubmit', 'revision'] as $operation) {
        $check(RegistrationIntakeJson::decode('{}', $operation)['valid'], 'known closed request shape: ' . $operation);
    }
    $expect('{"password":"not-allowed"}', 422, 'validation_failed', 'resubmit');
    $expect('{"id_type":"national_id"}', 422, 'validation_failed', 'submit');
    $expect('{}', 503, 'unsupported_intake_contract', 'invented-open-schema');
    $first = RegistrationIntakeJson::decode('{"role":"admin","details":{"confidence":1}}');
    $second = RegistrationIntakeJson::decode('{"details":{"confidence":1},"role":"admin"}');
    $check($first === $second, 'error shape and ordering deterministic across key ordering');
    $check(array_map('basename', get_included_files()) === [basename(__FILE__), 'RegistrationIntakeJson.php'],
        'decoder loads no other code or bootstrap');
} finally {
    restore_error_handler();
}
echo "$checks A1 strict-JSON checks; $failed failures; database drivers absent; no network or production operations.\n";
exit($failed === 0 ? 0 : 1);
