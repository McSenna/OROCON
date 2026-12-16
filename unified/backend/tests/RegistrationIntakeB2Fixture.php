<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeB2Scope.php';
require_once __DIR__.'/RegistrationIntakeA2Fixture.php';
require_once __DIR__.'/../services/RegistrationIntakeEvidenceService.php';

/** Test-only gate: exact disposable DB, private lab, synthetic byte allowlist,
 * private server authorization grant + receipt. NEVER a production adapter.
 */
final class RegistrationIntakeB2SyntheticAuthorization implements RegistrationIntakeEvidenceAuthorization
{
    public function __construct(private readonly bool $consent=true,private readonly bool $enabled=true) {}
    public function assertBoundary(PDO $db): void
    {
        RegistrationIntakeB2Scope::verify($db);
        $private=realpath(oroconnect_uploads_root());
        $fixtureRoot=realpath(RegistrationIntakeB2Scope::root().DIRECTORY_SEPARATOR.'private-images');
        if (!$this->enabled || getenv('OROCONNECT_ENV')!=='b2-synthetic-test'
            || $private===false || $fixtureRoot===false || $private!==$fixtureRoot)
            throw new RegistrationIntakePersistenceException('INTAKE_EVIDENCE_DISABLED',503);
    }
    public function authorize(PDO $db,array $scope,array $case,array $revision,string $operation): void
    {
        $grant=json_decode((string)file_get_contents(RegistrationIntakeB2Scope::root().'/server-grants.json'),true,16,JSON_THROW_ON_ERROR);
        $ack=json_decode($revision['upload_consent_json'],true,16,JSON_THROW_ON_ERROR);
        $created=str_replace(' ','T',$revision['created_at']).'Z';
        if (!$this->consent || !in_array($operation,['upload','read'],true)
            || !in_array($case['public_id'],$grant['authorized_intakes'],true)
            || ($ack['purpose']??null)!=='upload_ocr' || ($ack['notice_version']??null)!=='synthetic-upload-not-approved'
            || ($ack['notice_sha256']??null)!==str_repeat('a',64) || ($ack['affirmative_action']??null)!==true
            || ($ack['revision']??null)!==(int)$revision['revision'] || ($ack['recorded_at']??null)!==$created
            || ($ack['origin']??null)!=='android_intake_v1') throw new RegistrationIntakePersistenceException('INTAKE_SERVER_CONSENT_REQUIRED',403);
    }
    public function authorizeContent(string $sha256): void
    {
        $grant=json_decode((string)file_get_contents(RegistrationIntakeB2Scope::root().'/server-grants.json'),true,16,JSON_THROW_ON_ERROR);
        if (!in_array($sha256,$grant['synthetic_hashes'],true)) throw new RegistrationIntakePersistenceException('INTAKE_SYNTHETIC_ONLY',403);
    }
}

final class RegistrationIntakeB2Fixture
{
    public static function codec(): RegistrationIntakePersistenceData
    {
        return new RegistrationIntakePersistenceData([
            'field_version'=>'synthetic-field-v1','profile_version'=>'synthetic-profile-v1','parser_version'=>'synthetic-parser-v1',
            'upload_notice'=>['version'=>'synthetic-upload-not-approved','sha256'=>str_repeat('a',64)],
            'submission_notice'=>['version'=>'synthetic-submit-not-approved','sha256'=>str_repeat('b',64)],
            'profiles'=>[
                'synthetic-national-front'=>['id_type'=>'national_id','sides'=>['front']],
                'synthetic-driver-front'=>['id_type'=>'drivers_license','sides'=>['front']],
                // A2 fixture ONLY: B2 service still denies Postal without a layout.
                'synthetic-postal-two'=>['id_type'=>'postal_id','sides'=>['front','back']],
            ],
        ]);
    }
    public static function repository(PDO $db): RegistrationIntakeRepository
    { return new RegistrationIntakeRepository($db,self::codec()); }
    public static function service(PDO $db,string $mode='enabled'): RegistrationIntakeEvidenceService
    { return new RegistrationIntakeEvidenceService($db,self::codec(),$mode==='default'?null:new RegistrationIntakeB2SyntheticAuthorization($mode!=='no-consent',$mode!=='disabled')); }
    public static function scope(string $owner): array
    {
        if (!in_array($owner,['owner-a','owner-b','owner-c','owner-d','owner-e','owner-f','owner-g','owner-h','owner-i','owner-j','owner-k','owner-l'],true)) throw new RuntimeException('B2_OWNER_FIXTURE_REQUIRED');
        return ['session_hash'=>hash('sha256','B2-SYNTHETIC-'.$owner)];
    }
}

/** Actual PDO transactions, controlled fault at the persistence boundary only. */
final class RegistrationIntakeB2FaultPDO extends PDO
{
    public string $fault='';
    public function prepare(string $query,array $options=[]): PDOStatement|false
    {
        if ($this->fault==='rollback-after-store' && str_starts_with($query,'INSERT INTO registration_intake_evidence'))
            throw new PDOException('SYNTHETIC_ATTACHMENT_FAILURE');
        return parent::prepare($query,$options);
    }
    public function commit(): bool
    {
        $ok=parent::commit();
        return $this->fault==='ambiguous-commit'?false:$ok;
    }
}
