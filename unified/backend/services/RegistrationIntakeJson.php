<?php
declare(strict_types=1);

/**
 * Pure A1 request decoder; no input stream, configuration, logging or I/O.
 * Success returns the decoded request (including secrets) to the caller only.
 * Do not log/persist that value. Objects remain stdClass, never coerced to arrays.
 * This checks closed request shapes, not authentication, consent or evidence truth.
 */
final class RegistrationIntakeJson
{
    public const MAX_BYTES = 131072;
    /** Maximum simultaneously open object/array containers; the root counts as 1. */
    public const MAX_DEPTH = 16;
    public const DETAIL_FIELDS = [
        'first_name', 'middle_name', 'last_name', 'suffix', 'email', 'phone_number',
        'birthdate', 'place_of_birth', 'gender', 'house_no', 'address', 'purok', 'id_number',
    ];
    public const CORRECTION_FIELDS = [
        'first_name', 'middle_name', 'last_name', 'suffix', 'birthdate', 'place_of_birth',
        'gender', 'house_no', 'address', 'purok', 'id_number',
    ];
    private const SUBMIT_FIELDS = [
        'schema_version', 'intake_id', 'revision', 'request_id', 'extraction_result_sha256',
        'details', 'password', 'registration_challenge_id', 'registration_attempt_id',
        'information_confirmed', 'submission_consent', 'corrections',
    ];

    private int $position = 0;
    private readonly int $length;

    private function __construct(#[SensitiveParameter] private readonly string $body)
    {
        $this->length = strlen($body);
    }

    /** @return array{valid:bool,http_status:int,code:?string,errors:array,data:mixed} */
    public static function decode(
        #[SensitiveParameter] string $body,
        string $operation = 'submit',
        string $contentType = 'application/json'
    ): array {
        if (strlen($body) > self::MAX_BYTES) {
            return self::failure(413, 'request_too_large', ['_request' => 'The JSON request is too large.']);
        }
        // Only the documented media type, optionally declaring its UTF-8 charset.
        if (preg_match('~^application/json(?:[ \t]*;[ \t]*charset[ \t]*=[ \t]*(?:utf-8|"utf-8"))?[ \t]*$~iD', $contentType) !== 1) {
            return self::failure(400, 'invalid_content_type', ['_request' => 'Send an application/json request.']);
        }
        if (preg_match('//u', $body) !== 1) {
            return self::failure(400, 'invalid_json', ['_request' => 'Send a valid UTF-8 JSON object.']);
        }
        $reader = new self($body);
        try {
            $reader->scanValue(0);
            $reader->whitespace();
            if ($reader->position !== $reader->length) {
                throw new RuntimeException('invalid_json');
            }
            // Do not use JSON_BIGINT_AS_STRING: a numeric token could then pass
            // a string-only request/OTP identifier check. Out-of-range integers
            // remain numeric floats and fail the later exact field-type checks.
            $value = json_decode($body, false, self::MAX_DEPTH + 2, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return self::failure(400, 'invalid_json', ['_request' => 'Send a valid UTF-8 JSON object.']);
        } catch (RuntimeException $error) {
            $code = $error->getMessage();
            $messages = [
                'duplicate_json_key' => 'JSON object keys must be unique at every level.',
                'json_too_deep' => 'The JSON request is nested too deeply.',
            ];
            return self::failure(400, isset($messages[$code]) ? $code : 'invalid_json',
                ['_request' => $messages[$code] ?? 'Send a valid UTF-8 JSON object.']);
        }
        if (!$value instanceof stdClass) {
            return self::failure(400, 'invalid_json_object', ['_request' => 'Send a JSON object.']);
        }
        $shape = self::validateShape($value, $operation);
        return $shape['valid'] ? self::success($value) : $shape;
    }

    /**
     * Public for already-decoded pure unit inputs; DOES NOT replace decode().
     * Duplicate keys have already been lost if a caller used ordinary json_decode.
     * Unknown input key names are never reflected in errors (they can contain PII).
     */
    public static function validateShape(#[SensitiveParameter] mixed $value, string $operation): array
    {
        $fields = match ($operation) {
            'document_pdf_generate' => ['request_id','operation_id','expected_artifact_id','refresh_authoritative','correction_reason'],
            'document_pdf_decision' => ['request_id','artifact_id','pdf_sha256','decision','reason','operation_id'],
            'document_pdf_output' => ['request_id','artifact_id','pdf_sha256','kind','operation_id'],
            'basic_manual_review' => ['intake_id','revision','request_id','decision','reason','resident_id','identity_document_reviewed','residency_verified','masterlist_match_confirmed','manual_photo_reviewed'],
            'complaint_create' => ['user_id','category','subject','complaint_text','request_key'],
            'complaint_status' => ['id','expected_revision','status','reason','resolution','closure_reason'],
            'complaint_response' => ['id','expected_revision','response'],
            'intake' => ['schema_version', 'request_id', 'id_type', 'profile_id', 'upload_consent'],
            'review' => ['intake_id','revision','request_id','evidence_id','extraction_id','result_sha256','previous_review_id','details','corrections','information_confirmed','submission_consent'],
            'otp_request' => ['email','registration_challenge_id','registration_attempt_id'],
            'otp_verify' => ['email','otp','registration_challenge_id','registration_attempt_id'],
            'login' => ['email','password'],
            'kyc_begin' => ['request_id','consents'],
            'kyc_attempt' => ['attempt_id'],
            'kyc_empty' => [],
            'kyc_manual_review' => ['attempt_id','expected_version','outcome','reason'],
            'intake_cancel' => ['intake_id','revision','request_id'],
            'correction_request' => ['intake_id','revision','request_id','fields','sides','instruction'],
            'correction_begin' => ['intake_id','revision','request_id','upload_consent'],
            'resubmit_verified' => array_merge(array_values(array_diff(self::SUBMIT_FIELDS,['password'])),['correction_request_id','expected_parent_revision']),
            'admin_otp' => ['otp'],
            'legacy_mutation' => ['verification_id','user_id','review_notes','reason','revision','action'],
            'ocr' => ['intake_id', 'revision', 'request_id', 'evidence_id'],
            'submit' => self::SUBMIT_FIELDS,
            'resubmit' => array_merge(array_values(array_diff(self::SUBMIT_FIELDS,
                ['password', 'registration_challenge_id', 'registration_attempt_id'])),
                ['correction_request_id', 'expected_parent_revision']),
            'revision' => ['intake_id', 'expected_revision', 'request_id', 'correction_request_id', 'reason', 'profile_id'],
            'finance_fee' => ['document_type','amount_centavos','policy_ref','operation_id'],
            'finance_requester' => ['request_id','outcome','reason_code','policy_ref','operation_id','stage','attendee_type','proof_codes','requirements','expected_check_id'],
            'finance_receipt' => ['request_id','payment_reference','operation_id'],
            'finance_cash_payment' => ['request_id','amount_received_centavos','cash_received_confirmed','operation_id'],
            'finance_cash_reconcile' => ['receipt_id','kind','reason_code','physical_action_confirmed','operation_id'],
            'finance_reconcile' => ['receipt_id','kind','ledger_reference','reason_code','operation_id'],
            'service_assistant' => ['question','context_service'],
            'document_create' => ['user_id','resident_id','document_type','document_type_id','purpose_code','custom_purpose','request_key','expected_fee_version','expected_policy_sha256','application_type','business_name','business_location','owner_manager','postal_address'],
            'document_status' => ['id','status','expected_status','admin_notes'],
            'document_type' => ['id','name','description','is_active'],
            'document_eligibility' => ['request_id','operation_id'],
            default => null,
        };
        if ($fields === null) {
            return self::failure(503, 'unsupported_intake_contract', ['_request' => 'The intake contract is unavailable.']);
        }
        $errors = [];
        self::closedObject($value, $fields, '', $errors);
        if (!$value instanceof stdClass) {
            return self::failure(422, 'validation_failed', $errors);
        }
        foreach ($fields as $key) {
            if (!in_array($key, ['details', 'corrections', 'upload_consent', 'submission_consent','consents',...($operation==='correction_request'?['fields','sides']:[]),...($operation==='finance_requester'?['proof_codes','requirements']:[])], true)
                && property_exists($value, $key) && (is_array($value->{$key}) || is_object($value->{$key}))) {
                $errors[$key] = 'Enter the documented scalar value.';
            }
        }
        if($operation==='kyc_begin' && property_exists($value,'consents')){
            self::closedObject($value->consents,['facial_capture','facial_processing'],'consents',$errors);
            if($value->consents instanceof stdClass)foreach(['facial_capture','facial_processing'] as $purpose){
                $ack=$value->consents->{$purpose}??null;
                self::closedObject($ack,['notice_version','notice_sha256','accepted'],'consents.'.$purpose,$errors);
                self::scalarProperties($ack,['notice_version','notice_sha256','accepted'],'consents.'.$purpose,$errors);
            }
        }
        foreach (['upload_consent', 'submission_consent'] as $key) {
            if (property_exists($value, $key) && in_array($key, $fields, true)) {
                self::closedObject($value->{$key}, ['notice_version', 'notice_sha256', 'accepted'], $key, $errors);
                self::scalarProperties($value->{$key}, ['notice_version', 'notice_sha256', 'accepted'], $key, $errors);
            }
        }
        if (property_exists($value, 'details') && in_array('details', $fields, true)) {
            self::closedObject($value->details, self::DETAIL_FIELDS, 'details', $errors);
            self::scalarProperties($value->details, self::DETAIL_FIELDS, 'details', $errors);
        }
        if (property_exists($value, 'corrections') && in_array('corrections', $fields, true)) {
            self::closedObject($value->corrections, self::CORRECTION_FIELDS, 'corrections', $errors);
            if ($value->corrections instanceof stdClass) {
                foreach (self::CORRECTION_FIELDS as $field) {
                    if (property_exists($value->corrections, $field)) {
                        self::closedObject($value->corrections->{$field}, ['reason', 'note'], 'corrections.' . $field, $errors);
                        self::scalarProperties($value->corrections->{$field}, ['reason', 'note'], 'corrections.' . $field, $errors);
                    }
                }
            }
        }
        return $errors === [] ? self::success(null) : self::failure(422, 'validation_failed', $errors);
    }

    private static function closedObject(#[SensitiveParameter] mixed $value, array $allowed, string $path, array &$errors): void
    {
        if (!$value instanceof stdClass) {
            $errors[$path === '' ? '_request' : $path] = 'Enter a JSON object.';
            return;
        }
        foreach ($value as $key => $_) {
            if (!in_array((string) $key, $allowed, true)) {
                $errors[$path === '' ? '_unknown' : $path . '._unknown'] = 'This object contains unsupported fields.';
            }
        }
    }

    private static function scalarProperties(#[SensitiveParameter] mixed $value, array $fields, string $path, array &$errors): void
    {
        if (!$value instanceof stdClass) {
            return;
        }
        foreach ($fields as $key) {
            if (property_exists($value, $key) && (is_array($value->{$key}) || is_object($value->{$key}))) {
                $errors[$path . '.' . $key] = 'Enter the documented scalar value.';
            }
        }
    }

    public static function failure(int $status, string $code, array $errors): array
    {
        ksort($errors, SORT_STRING);
        return ['valid' => false, 'http_status' => $status, 'code' => $code, 'errors' => $errors, 'data' => null];
    }

    private static function success(#[SensitiveParameter] mixed $data): array
    {
        return ['valid' => true, 'http_status' => 200, 'code' => null, 'errors' => [], 'data' => $data];
    }

    private function whitespace(): void
    {
        while ($this->position < $this->length && str_contains(" \t\r\n", $this->body[$this->position])) {
            ++$this->position;
        }
    }

    /** Recursive descent over JSON grammar; dictionaries are per object. */
    private function scanValue(int $depth): void
    {
        $this->whitespace();
        $token = $this->body[$this->position] ?? '';
        if ($token === '{' || $token === '[') {
            if ($depth >= self::MAX_DEPTH) {
                throw new RuntimeException('json_too_deep');
            }
            $object = $token === '{';
            $close = $object ? '}' : ']';
            ++$this->position;
            $this->whitespace();
            if (($this->body[$this->position] ?? '') === $close) {
                ++$this->position;
                return;
            }
            $seen = [];
            while (true) {
                if ($object) {
                    $this->whitespace();
                    $key = $this->scanString();
                    // Prefix/encode so PHP numeric-string key conversion cannot merge names.
                    $identity = 'k:' . base64_encode($key);
                    if (isset($seen[$identity])) {
                        throw new RuntimeException('duplicate_json_key');
                    }
                    $seen[$identity] = true;
                    $this->whitespace();
                    if (($this->body[$this->position++] ?? '') !== ':') {
                        throw new RuntimeException('invalid_json');
                    }
                }
                $this->scanValue($depth + 1);
                $this->whitespace();
                $next = $this->body[$this->position++] ?? '';
                if ($next === $close) {
                    return;
                }
                if ($next !== ',') {
                    throw new RuntimeException('invalid_json');
                }
            }
        }
        if ($token === '"') {
            $this->scanString();
            return;
        }
        foreach (['true', 'false', 'null'] as $literal) {
            if (substr_compare($this->body, $literal, $this->position, strlen($literal)) === 0) {
                $this->position += strlen($literal);
                return;
            }
        }
        if (preg_match('/\G-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?/', $this->body, $match, 0, $this->position) === 1) {
            $this->position += strlen($match[0]);
            return;
        }
        throw new RuntimeException('invalid_json');
    }

    /** json_decode validates each string's escapes, UTF-8 and surrogate pairs. */
    private function scanString(): string
    {
        $start = $this->position;
        if (($this->body[$this->position++] ?? '') !== '"') {
            throw new RuntimeException('invalid_json');
        }
        while ($this->position < $this->length) {
            $byte = $this->body[$this->position++];
            if ($byte === '"') {
                return json_decode(substr($this->body, $start, $this->position - $start), false, 2, JSON_THROW_ON_ERROR);
            }
            if ($byte === '\\') {
                ++$this->position; // Skip escaped byte; full string decoding validates it.
            } elseif (ord($byte) < 32) {
                throw new RuntimeException('invalid_json');
            }
        }
        throw new RuntimeException('invalid_json');
    }
}
