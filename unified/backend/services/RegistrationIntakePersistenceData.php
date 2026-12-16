<?php
declare(strict_types=1);
require_once __DIR__ . '/RegistrationIntakeFieldPolicy.php';

/** Closed metadata codecs; no raw JSON, paths from clients, credentials or scores. */
final class RegistrationIntakePersistenceData
{
    public function __construct(private readonly array $policy)
    {
        self::keys($policy, ['field_version','profile_version','parser_version','upload_notice','submission_notice','profiles']);
        foreach (['field_version','profile_version','parser_version'] as $key) self::text($policy[$key] ?? null, 64);
        foreach (['upload_notice','submission_notice'] as $key) {
            self::keys($policy[$key] ?? [], ['version','sha256']);
            self::text($policy[$key]['version'] ?? null, 64);
            self::hex($policy[$key]['sha256'] ?? null, 64);
        }
        if (!is_array($policy['profiles'] ?? null) || $policy['profiles'] === []) self::invalid();
        foreach ($policy['profiles'] as $id => $profile) {
            self::text($id, 64);
            self::keys($profile, ['id_type','sides']);
            if (!in_array($profile['id_type'] ?? null, RegistrationIntakeFieldPolicy::ID_TYPES, true)
                || !is_array($profile['sides'] ?? null) || !array_is_list($profile['sides'])
                || count($profile['sides']) < 1 || count($profile['sides']) > 2
                || count(array_unique($profile['sides'], SORT_REGULAR)) !== count($profile['sides'])) self::invalid();
            foreach ($profile['sides'] as $side) if (!in_array($side, ['front','back'], true)) self::invalid();
        }
    }

    public function version(string $key): string { return $this->policy[$key]; }

    public function profile(string $id, string $type): array
    {
        $profile = $this->policy['profiles'][$id] ?? null;
        if ($profile === null || $profile['id_type'] !== $type) self::invalid();
        return $profile;
    }

    public function checkNotice(#[SensitiveParameter] mixed $ack, string $purpose): void
    {
        if (!$ack instanceof stdClass) self::invalid();
        self::keys(get_object_vars($ack), ['notice_version','notice_sha256','accepted']);
        $notice = $this->policy[$purpose === 'upload_ocr' ? 'upload_notice' : 'submission_notice'];
        if (($ack->accepted ?? null) !== true || ($ack->notice_version ?? null) !== $notice['version']
            || ($ack->notice_sha256 ?? null) !== $notice['sha256']) self::invalid();
    }

    public function receipt(string $purpose, int $revision, string $recordedAt): string
    {
        $notice = $this->policy[$purpose === 'upload_ocr' ? 'upload_notice' : 'submission_notice'];
        return self::json(['purpose'=>$purpose,'notice_version'=>$notice['version'],'notice_sha256'=>$notice['sha256'],
            'affirmative_action'=>true,'recorded_at'=>str_replace(' ', 'T', $recordedAt).'Z',
            'revision'=>$revision,'origin'=>'android_intake_v1']);
    }

    /** Internal storage metadata only; no file read/write or acceptance of uploaded bytes. */
    public static function evidence(#[SensitiveParameter] array $metadata): array
    {
        self::keys($metadata, ['side','storage_reference','mime','byte_count','content_sha256','declared_capture_source']);
        if (!in_array($metadata['side'] ?? null, ['front','back'], true)
            || !in_array($metadata['mime'] ?? null, ['image/jpeg','image/png'], true)
            || !is_int($metadata['byte_count'] ?? null) || $metadata['byte_count'] < 1 || $metadata['byte_count'] > 4000000
            || !in_array($metadata['declared_capture_source'] ?? null, ['camera','gallery','unverified'], true)) self::invalid();
        // Existing private IdentityUploadService reference format, not an arbitrary URL/path.
        if (!is_string($metadata['storage_reference'] ?? null)
            || preg_match('~^uploads/id_verify/[a-f0-9]{64}\.(?:jpg|png)$~D', $metadata['storage_reference']) !== 1) self::invalid();
        self::hex($metadata['content_sha256'] ?? null, 64);
        return $metadata;
    }

    /** Per-field OCR observations are typed/provenanced, never client verification. */
    public function extraction(#[SensitiveParameter] array $data, string $evidenceId, string $side, string $type): array
    {
        self::keys($data, ['outcome','recognized_type','fields','issues','completeness_label','processing_ms']);
        if (!in_array($data['outcome'] ?? null, ['content_recognized','review_required'], true)
            || !array_key_exists('recognized_type', $data)
            || ($data['recognized_type'] !== null && $data['recognized_type'] !== $type)
            || !in_array($data['completeness_label'] ?? null, ['high','medium','low'], true)
            || !is_int($data['processing_ms'] ?? null) || $data['processing_ms'] < 0 || $data['processing_ms'] > 25000) self::invalid();
        $fieldNames = ['full_name','first_name','middle_name','last_name','suffix','address','birthdate','id_number','gender'];
        if (!is_array($data['fields'] ?? null)) self::invalid();
        self::keys($data['fields'], $fieldNames);
        foreach ($data['fields'] as $name => $field) {
            if (!is_array($field)) self::invalid();
            self::keys($field, ['value','quality','source']);
            if (!array_key_exists('value',$field) || !in_array($field['quality'] ?? null,['observed','ambiguous','missing'],true)) self::invalid();
            if ($field['value'] !== null) self::text($field['value'], $name === 'address' ? 2000 : 120);
            if ($field['quality'] === 'missing' && $field['value'] !== null) self::invalid();
            if ($field['quality'] === 'observed' && $field['value'] === null) self::invalid();
            if ($name==='id_number' && $type==='national_id' && $field['value']!==null
                && (preg_match('/^[0-9 -]+$/D',$field['value'])!==1 || strlen(str_replace([' ','-'],'',$field['value']))!==16)) self::invalid();
            $source = $field['source'] ?? null;
            if (!is_array($source)) self::invalid();
            self::keys($source, ['evidence_id','side','label','line']);
            if (($source['evidence_id'] ?? null) !== $evidenceId || ($source['side'] ?? null) !== $side
                || !array_key_exists('label',$source) || !array_key_exists('line',$source)) self::invalid();
            if ($source['label'] !== null) self::text($source['label'],120);
            if ($source['line'] !== null && (!is_int($source['line']) || $source['line'] < 0 || $source['line'] > 100000)) self::invalid();
        }
        if (!is_array($data['issues'] ?? null) || !array_is_list($data['issues']) || count($data['issues']) > 64) self::invalid();
        foreach ($data['issues'] as $code) self::code($code);
        return $data;
    }

    public static function json(#[SensitiveParameter] mixed $data): string
    {
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > 60000) self::invalid(); // TEXT is bytes, not code points.
        return $json;
    }
    public static function keys(#[SensitiveParameter] array $data, array $allowed): void
    {
        if (array_diff(array_keys($data), $allowed) !== []) self::invalid();
    }
    public static function hex(#[SensitiveParameter] mixed $value, int $length): void
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{'.$length.'}$/D',$value) !== 1) self::invalid();
    }
    public static function text(#[SensitiveParameter] mixed $value, int $max): void
    {
        if (!is_string($value) || preg_match('//u',$value) !== 1 || preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u',$value)
            || preg_match('/^[\p{Z}\s]*$/uD',$value) || preg_match_all('/./us',$value) > $max) self::invalid();
    }
    public static function code(#[SensitiveParameter] mixed $value): void
    {
        if (!is_string($value) || preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$value) !== 1) self::invalid();
    }
    private static function invalid(): never { throw new InvalidArgumentException('INTAKE_METADATA_INVALID'); }
}
