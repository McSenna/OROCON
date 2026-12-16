<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationGenuineRuntime.php';

/** EXPLICIT FICTIONAL-ACCOUNT TEST DOUBLE. Never constructs AWS/SMTP clients,
 * never writes mocked scores into genuine verification columns. Not PAD or KYC.
 */
final class SyntheticRegistrationProvider implements RegistrationKycProvider
{
    public function __construct(private readonly string $fixture){}
    public function create(string $token):array{$s=bin2hex(random_bytes(16));return ['SessionId'=>substr($s,0,8).'-'.substr($s,8,4).'-'.substr($s,12,4).'-'.substr($s,16,4).'-'.substr($s,20,12)];}
    public function results(string $session):array{return ['SessionId'=>$session,'Status'=>'SUCCEEDED','Confidence'=>99,'ReferenceImage'=>['Bytes'=>$this->fixture]];}
    public function faces(string $image):array{if(!hash_equals(hash('sha256',$this->fixture),hash('sha256',$image)))throw new RegistrationKycException('KYC_SYNTHETIC_FIXTURE_REQUIRED',403);return ['FaceDetails'=>[['Confidence'=>99]]];}
    public function compare(string $a,string $b):array{$this->faces($a);$this->faces($b);return ['FaceMatches'=>[['Similarity'=>99]],'UnmatchedFaces'=>[]];}
}

final class UnifiedSyntheticApprovalAuthority implements IntakeSyntheticDatabaseAuthority
{
    public function __construct(private readonly RegistrationKycDatabaseBoundary $scope,private readonly IntakeAutomaticApprovalAuthority $base){}
    public function verify(PDO $db):void{$this->scope->verify($db);}
    public function verifySyntheticDatabase(PDO $db):void
    {
        $this->verify($db);
        if((int)$db->query("SELECT COUNT(*) FROM users WHERE email NOT LIKE '%@fixture.invalid' OR role NOT IN ('resident','admin')")->fetchColumn()!==0)
            throw new RegistrationKycException('APPROVAL_FICTIONAL_DATABASE_REQUIRED',503);
    }
    public function now():int{return time();}
    public function facts(PDO $db,array $intake,array $attempt):array{$this->verifySyntheticDatabase($db);return $this->base->facts($db,$intake,$attempt);}
}

/** Built-in composition for the same private disposable unified lab. No external
 * PHP factory is necessary. Admission needs a reviewed synthetic fixture manifest,
 * separate explicit opt-in, encrypted owned evidence and fictional DB contents.
 */
final class RegistrationSyntheticRuntime
{
    /** Read/reasoned task access to the existing fictional attempt store only.
     * No SyntheticRegistrationProvider is constructed and no scores are made.
     */
    public static function admin(PDO $db,array $c,int $actor):RegistrationKycAdminReview
    {
        require_once __DIR__.'/RegistrationKycAdminReview.php';
        self::assertAdminConfiguration($c,$actor);
        $scope=new UnifiedRegistrationDatabaseBoundary($c);$scope->verify($db);
        if((int)$db->query("SELECT COUNT(*) FROM users WHERE email NOT LIKE '%@fixture.invalid' OR role NOT IN ('resident','admin')")->fetchColumn()!==0)
            throw new RegistrationKycException('APPROVAL_FICTIONAL_DATABASE_REQUIRED',503);
        $manifest=$c['private_root'].DIRECTORY_SEPARATOR.'fixtures'.DIRECTORY_SEPARATOR.'manifest.json';
        $raw=RegistrationRuntimeConfiguration::privateBytes($manifest,65536);
        if(!hash_equals($c['synthetic_admin_review']['fixture_manifest_sha256'],hash('sha256',$raw)))throw new RegistrationKycException('KYC_SYNTHETIC_FIXTURE_REQUIRED',503);
        $fixtures=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
        if(!is_array($fixtures)||array_column($fixtures,'sha256')===[])throw new RegistrationKycException('KYC_SYNTHETIC_FIXTURE_REQUIRED',503);
        $key=RegistrationRuntimeConfiguration::privateBytes($c['kyc_metadata_key_file']??'',32);
        if(strlen($key)!==32)throw new RegistrationKycException('KYC_EVIDENCE_KEY_UNAVAILABLE',503);
        $store=new RegistrationKycPdoStore($db,new RegistrationKycEvidenceEnvelope($key,$c['kyc_metadata_key_id']??''),$scope);
        $notices=[];
        foreach(RegistrationKycService::PURPOSES as $purpose){$body='SYNTHETIC FICTIONAL KYC TEST ONLY - NOT A LEGAL NOTICE';$notices[$purpose]=['version'=>'fictional-kyc-v1','sha256'=>hash('sha256',$body),'body'=>$body];}
        $boundary=new RegistrationKycPdoBoundary($db,$scope,$actor,['mode'=>'synthetic','synthetic_authorized'=>true,'manual_review_authorized'=>true,'provider_processing_authorized'=>false,'notices'=>$notices]);
        $boundary->requireReviewer($actor);
        return new RegistrationKycAdminReview($db,$store,$boundary,new RegistrationKycService($boundary,$store),$actor);
    }
    /** Testable pre-database admission;no caller can supply these via HTTP. */
    public static function assertAdminConfiguration(array $c,int $actor):void
    {
        $s=$c['synthetic_admin_review']??[];
        if(($c['environment']??null)!=='isolated-development'||($c['production_enabled']??null)!==false
            ||($c['provider_dispatch_enabled']??null)!==false||($c['mail_transport']??null)!=='fake'
            ||isset($c['_official_release'])||($s['enabled']??null)!==true||($s['provider_enabled']??null)!==false||($s['account_activation_enabled']??null)!==false
            ||!is_string($s['fixture_manifest_sha256']??null)||preg_match('/^[a-f0-9]{64}$/D',$s['fixture_manifest_sha256'])!==1)
            throw new RegistrationKycException('KYC_SYNTHETIC_COMPOSITION_DISABLED',503);
        if($actor<1||!is_array($c['synthetic_reviewer_ids']??null)||!in_array($actor,$c['synthetic_reviewer_ids'],true))
            throw new RegistrationKycException('KYC_REVIEW_FORBIDDEN',403);
    }
    public static function dispatcher(PDO $db,array $c):RegistrationKycHttp
    {
        $s=$c['synthetic_approval']??[];
        if($c['environment']!=='isolated-development'||$c['provider_dispatch_enabled']!==false||$c['mail_transport']!=='fake'
            ||($s['enabled']??null)!==true||!is_string($s['fixture_manifest_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$s['fixture_manifest_sha256']))throw new RegistrationKycException('KYC_SYNTHETIC_COMPOSITION_DISABLED',503);
        $manifest=$c['private_root'].DIRECTORY_SEPARATOR.'fixtures'.DIRECTORY_SEPARATOR.'manifest.json';
        $raw=RegistrationRuntimeConfiguration::privateBytes($manifest,65536);
        if(!hash_equals($s['fixture_manifest_sha256'],hash('sha256',$raw)))throw new RegistrationKycException('KYC_SYNTHETIC_FIXTURE_REQUIRED',503);
        $fixtures=json_decode($raw,true,12,JSON_THROW_ON_ERROR);$hashes=array_column($fixtures,'sha256');
        if(count($hashes)<1)throw new RegistrationKycException('KYC_SYNTHETIC_FIXTURE_REQUIRED',503);
        $scope=new UnifiedRegistrationDatabaseBoundary($c);$scope->verify($db);$cipher=UnifiedDevelopment::identityCipher();
        $key=RegistrationRuntimeConfiguration::privateBytes($c['kyc_metadata_key_file']??'',32);
        if(strlen($key)!==32)throw new RegistrationKycException('KYC_EVIDENCE_KEY_UNAVAILABLE',503);
        $store=new RegistrationKycPdoStore($db,new RegistrationKycEvidenceEnvelope($key,$c['kyc_metadata_key_id']??''),$scope);
        require_once __DIR__.'/../../integration/Authorization.php';$notices=(new Module01AAuthorization())->notices();
        foreach(RegistrationKycService::PURPOSES as $purpose){$body='SYNTHETIC FICTIONAL KYC TEST ONLY - NOT A LEGAL NOTICE';$notices[$purpose]=['version'=>'fictional-kyc-v1','sha256'=>hash('sha256',$body),'body'=>$body];}
        $policy=['environment'=>'disposable-synthetic','synthetic_approval_enabled'=>true,'genuine_approval_enabled'=>false,'production_activation_enabled'=>false,
            'policy_version'=>'fictional-test-v1','eligibility_version'=>'fictional-test-v1','calibration_sha256'=>$s['fixture_manifest_sha256'],
            'eligibility_sha256'=>$s['fixture_manifest_sha256'],'liveness_threshold'=>95,'face_threshold'=>95]; // Fixture expectations, NOT genuine thresholds.
        $auth=new RegistrationKycAuthentication($db,$scope,static fn():bool=>session_regenerate_id(true),static fn():int=>time());
        $factory=static function(int $user)use($db,$scope,$cipher,$hashes,$store,$policy,$notices):array{
            $q=$db->prepare("SELECT i.public_id,u.email,e.* FROM registration_intakes i JOIN users u ON u.id=i.user_id JOIN registration_intake_revisions r ON r.intake_id=i.id AND r.revision=i.current_revision JOIN registration_intake_evidence e ON e.revision_id=r.id AND e.side='front' WHERE i.user_id=? AND i.workflow_state='awaiting_biometrics' AND u.verification_status='pending'");$q->execute([$user]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
            if(count($rows)!==1||!str_ends_with($rows[0]['email'],'@fixture.invalid')||!in_array(bin2hex($rows[0]['content_sha256']),$hashes,true))throw new RegistrationKycException('KYC_SYNTHETIC_FIXTURE_REQUIRED',403);
            $e=$rows[0];$q=$db->prepare('SELECT public_id,current_revision FROM registration_intakes WHERE user_id=?');$q->execute([$user]);$i=$q->fetch(PDO::FETCH_ASSOC);
            $bytes=IdentityUploadService::verifiedEvidence($e,['intake_id'=>$i['public_id'],'revision'=>(int)$i['current_revision'],'side'=>'front'],$cipher);
            $portrait=['bytes'=>$bytes,'sha256'=>hash('sha256',$bytes),'source_evidence_id'=>$e['public_id'],'source_sha256'=>bin2hex($e['content_sha256']),'synthetic_only'=>true];
            $boundary=new RegistrationKycPdoBoundary($db,$scope,$user,['mode'=>'synthetic','synthetic_authorized'=>true,'provider_processing_authorized'=>true,'notices'=>$notices],static fn(int $u,array $ctx):array=>$portrait);
            $service=new RegistrationKycService($boundary,$store);$assessment=new RegistrationKycAssessment($boundary,$store,new SyntheticRegistrationProvider($bytes));
            $base=new TrustedIntakeApprovalAuthority($scope,static fn(PDO $d,array $in,array $at):array=>['identity_evidence_valid'=>true,'document_profile_approved'=>true,
                'document_authenticity_passed'=>true,'eligibility_policy_passed'=>true,'fraud_review_clear'=>true,'calibration_artifact_verified'=>true,
                'calibration_sha256'=>$policy['calibration_sha256'],'eligibility_sha256'=>$policy['eligibility_sha256'],'policy_version'=>$policy['policy_version'],
                'eligibility_version'=>$policy['eligibility_version'],'fixture_authorized'=>true,'fictional_account'=>true],$notices);
            $authority=new UnifiedSyntheticApprovalAuthority($scope,$base);$authority->verifySyntheticDatabase($db);
            $approval=new IntakeAutomaticApproval($db,$store,$authority,new IntakeAutomaticApprovalPolicy($policy),$cipher);
            return ['service'=>$service,'assessment'=>ApprovalAssessmentAdapter::compose($assessment,$approval,$i['public_id']),
                'notices'=>array_intersect_key($notices,array_flip(RegistrationKycService::PURPOSES)),'synthetic_only'=>true];
        };
        return new RegistrationKycHttp($auth,$factory,static fn():bool=>true);
    }
}
