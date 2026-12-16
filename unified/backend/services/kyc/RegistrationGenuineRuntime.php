<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationRuntimeConfiguration.php';
require_once __DIR__.'/RegistrationTrialQuota.php';
require_once __DIR__.'/RegistrationTrustedIdentityFacts.php';
require_once __DIR__.'/RegistrationAuthorityExchange.php';
require_once __DIR__.'/RegistrationKycPdoBoundary.php';
require_once __DIR__.'/RegistrationKycProfilePortrait.php';
require_once __DIR__.'/RegistrationKycAuthentication.php';
require_once __DIR__.'/RegistrationKycNativeSessionBroker.php';
require_once __DIR__.'/ApprovalAssessmentAdapter.php';
require_once __DIR__.'/TrustedApprovalAuthority.php';
require_once __DIR__.'/RegistrationKycHttp.php';

final class UnifiedRegistrationDatabaseBoundary implements RegistrationKycDatabaseBoundary
{
    public function __construct(private readonly array $configuration){}
    public function verify(PDO $db):void{UnifiedDevelopment::verifyDatabase($db,$this->configuration);}
}

/** Owned sealed originals, reauthorized independently from any mobile request.
 * Portrait layout/quality decisions are still supplied by approved D02 artifacts.
 */
final class RegistrationOwnedDocument implements RegistrationKycDocumentSource
{
    public function __construct(private readonly PDO $db,private readonly RegistrationKycDatabaseBoundary $scope,
        private readonly int $principal,private readonly IdentityEvidenceCipher $cipher,private readonly array $profiles){}
    public function ownedDocument(int $user,string $intake,int $revision):array
    {
        $this->scope->verify($this->db);
        if($user!==$this->principal)throw new RegistrationKycException('KYC_PORTRAIT_OWNERSHIP',404);
        $q=$this->db->prepare("SELECT e.*,r.profile_id,r.id_type,i.public_id AS intake_public FROM registration_intakes i JOIN users u ON u.id=i.user_id JOIN registration_intake_revisions r ON r.intake_id=i.id AND r.revision=i.current_revision JOIN registration_intake_evidence e ON e.revision_id=r.id WHERE i.public_id=? AND i.user_id=? AND i.current_revision=? AND i.owner_session_hash IS NULL AND i.workflow_state='awaiting_biometrics' AND u.verification_status='pending' AND e.retention_state='retained'");
        $q->execute([$intake,$user,$revision]);$rows=array_values(array_filter($q->fetchAll(PDO::FETCH_ASSOC),fn($r)=>isset($this->profiles[$r['profile_id']])&&$r['side']===$this->profiles[$r['profile_id']]['side']));
        if(count($rows)!==1)throw new RegistrationKycException('KYC_PORTRAIT_OWNERSHIP',404);$e=$rows[0];
        if(!isset($this->profiles[$e['profile_id']])||$this->profiles[$e['profile_id']]['id_type']!==$e['id_type'])throw new RegistrationKycException('KYC_PROFILE_NOT_APPROVED',503);
        require_once __DIR__.'/../DocumentImageQualityAttestation.php';
        DocumentImageQualityAttestation::assertRevision($this->db,(int)$e['revision_id'],$this->profiles[$e['profile_id']]['image_quality']??[]);
        $bytes=IdentityUploadService::verifiedEvidence($e,['intake_id'=>$intake,'revision'=>$revision,'side'=>$e['side']],$this->cipher);
        require_once __DIR__.'/../RegistrationDocumentImage.php';
        $upright=RegistrationDocumentImage::upright($bytes);
        return ['user_id'=>$user,'intake_id'=>$intake,'revision'=>$revision,'profile_id'=>$e['profile_id'],'id_type'=>$e['id_type'],
            'evidence_id'=>$e['public_id'],'side'=>$e['side'],'bytes'=>$upright,'sha256'=>hash('sha256',$upright),
            'original_sha256'=>bin2hex($e['content_sha256']),'normalization'=>'server_upright_v1','synthetic_only'=>false];
    }
}

/** The ONE genuine-development composition. Does not run unless private reviewed
 * configuration, live DB identity, explicit dispatch gate and all artifacts pass.
 * No application or HTTP supplied resolver/provider/score/approval flag is used.
 */
final class RegistrationGenuineRuntime
{
    public static function admin(PDO $db,array $c,array $a,int $actor):RegistrationKycAdminReview
    {
        require_once __DIR__.'/RegistrationKycAdminReview.php';RegistrationRuntimeConfiguration::load($c);
        if(!in_array($actor,$a['trial']['reviewer_user_ids']??[],true))throw new RegistrationKycException('KYC_REVIEW_FORBIDDEN',403);
        $scope=new UnifiedRegistrationDatabaseBoundary($c);$scope->verify($db);
        $key=RegistrationRuntimeConfiguration::privateBytes($c['kyc_metadata_key_file']??'',32);
        if(strlen($key)!==32)throw new RegistrationKycException('KYC_EVIDENCE_KEY_UNAVAILABLE',503);
        $store=new RegistrationKycPdoStore($db,new RegistrationKycEvidenceEnvelope($key,$c['kyc_metadata_key_id']??''),$scope);
        $profiles=[];foreach($a['profiles']['variants']as $id=>$p)$profiles[$p['id_type'].':'.$id]=$p;
        $boundary=new RegistrationKycPdoBoundary($db,$scope,$actor,['mode'=>'genuine-development','genuine_data_and_charges_authorized'=>true,
            'authorization_sha256'=>$a['pins']['trial'],'manual_review_authorized'=>true,'notices'=>$a['notices']['purposes'],'approved_profiles'=>$profiles]);
        $boundary->requireReviewer($actor);
        return new RegistrationKycAdminReview($db,$store,$boundary,new RegistrationKycService($boundary,$store,180,true,new RegistrationKycVerificationPolicy(RegistrationRuntimeConfiguration::policy($a))),$actor);
    }
    public static function dispatcher(PDO $db,array $c,array $a):RegistrationKycHttp
    {
        RegistrationRuntimeConfiguration::validate($a,time());
        require_once __DIR__.'/../RegistrationRecoveryRuntime.php';
        RegistrationRecoveryRuntime::journal($c)->snapshot(); // before any SDK/provider preparation
        $scope=new UnifiedRegistrationDatabaseBoundary($c);$scope->verify($db);
        $cipher=UnifiedDevelopment::identityCipher();
        $metadata=RegistrationRuntimeConfiguration::privateBytes($c['kyc_metadata_key_file']??'',32);
        if(strlen($metadata)!==32)throw new RegistrationKycException('KYC_EVIDENCE_KEY_UNAVAILABLE',503);
        $store=new RegistrationKycPdoStore($db,new RegistrationKycEvidenceEnvelope($metadata,$c['kyc_metadata_key_id']??''),$scope);
        $quota=new RegistrationTrialQuota($c['private_root'].DIRECTORY_SEPARATOR.'dispatch-quota',$a);
        // SDK autoloading is deployment bootstrap; no credentials are accepted in JSON/Android.
        if(!class_exists('Aws\\Rekognition\\RekognitionClient')||!class_exists('Aws\\Sts\\StsClient')){
            $ref=$c['aws_sdk_autoload']??[];
            if(!is_string($ref['path']??null)||!is_string($ref['sha256']??null))throw new RegistrationKycException('KYC_PROVIDER_SDK_UNAVAILABLE',503);
            $raw=RegistrationRuntimeConfiguration::privateBytes($ref['path'],65536);
            if(!hash_equals(hash('sha256',$raw),$ref['sha256']))throw new RegistrationKycException('KYC_PROVIDER_SDK_INTEGRITY',503);
            require_once $ref['path'];
            if(!class_exists('Aws\\Rekognition\\RekognitionClient')||!class_exists('Aws\\Sts\\StsClient'))throw new RegistrationKycException('KYC_PROVIDER_SDK_UNAVAILABLE',503);
        }
        $permit=static function(string $operation)use($c,$a,$quota):void{
            RegistrationRuntimeConfiguration::load($c);RegistrationRecoveryRuntime::journal($c)->snapshot();$quota->reserve('provider',$operation);
        };
        $provider=AwsRekognitionKycProvider::forApprovedServerDeployment($a['trial']['aws_region'],$permit);
        $issuer=AwsKycTemporaryCredentials::forApprovedRole($a['trial']['aws_region'],$a['trial']['aws_native_role_arn'],$permit);
        $policyConfiguration=RegistrationRuntimeConfiguration::policy($a);$policy=new RegistrationKycVerificationPolicy($policyConfiguration);
        $notices=$a['notices']['purposes'];$variants=$a['profiles']['variants'];
        $authority=new RegistrationAuthorityExchange($c['private_root'].DIRECTORY_SEPARATOR.'authority-facts',$a['sources'],$a['pins']['sources']);
        $auth=new RegistrationKycAuthentication($db,$scope,static fn():bool=>session_regenerate_id(true),static fn():int=>time());
        $factory=static function(int $user)use($db,$scope,$cipher,$variants,$provider,$issuer,$policy,$policyConfiguration,$notices,$a,$store,$authority,$c):array{
            $q=$db->prepare("SELECT i.public_id,u.email FROM registration_intakes i JOIN users u ON u.id=i.user_id WHERE i.user_id=? AND i.workflow_state='awaiting_biometrics' AND u.verification_status='pending'");$q->execute([$user]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
            if(count($rows)!==1||(!isset($c['_official_release'])&&!in_array(hash('sha256',$rows[0]['email']),$a['trial']['participant_email_sha256'],true)))throw new RegistrationKycException('KYC_PARTICIPANT_NOT_AUTHORIZED',403);
            $intake=$rows[0]['public_id'];
            $portrait=new RegistrationKycProfilePortrait($variants,new RegistrationOwnedDocument($db,$scope,$user,$cipher,$variants),$provider);
            $approved=[];foreach($variants as $id=>$p)$approved[$p['id_type'].':'.$id]=$p;
            $boundary=new RegistrationKycPdoBoundary($db,$scope,$user,['mode'=>'genuine-development','genuine_data_and_charges_authorized'=>true,
                'authorization_sha256'=>$a['pins']['trial'],'provider_processing_authorized'=>true,'notices'=>$notices,'approved_profiles'=>$approved],
                static fn(int $u,array $context):array=>$portrait->extract($u,$context['intake_id'],$context['revision']));
            $service=new RegistrationKycService($boundary,$store,180,true,$policy);
            $authority->request($boundary->ownedPendingIntake($user,$intake),time());
            $assessment=new RegistrationKycAssessment($boundary,$store,$provider,true,$policy);
            $approvalAuthority=new TrustedIntakeApprovalAuthority($scope,static function(PDO $db,array $i,array $attempt)use($authority,$a,$policyConfiguration,$variants,$c):array{
                RegistrationRuntimeConfiguration::load($c);
                require_once __DIR__.'/../DocumentImageQualityAttestation.php';
                $qualityRevision=$db->prepare('SELECT id FROM registration_intake_revisions WHERE intake_id=? AND revision=?');$qualityRevision->execute([$i['id'],$i['current_revision']]);
                DocumentImageQualityAttestation::assertRevision($db,(int)$qualityRevision->fetchColumn(),$variants[$attempt['context']['profile_id']]['image_quality']??[]);
                $facts=$authority->resolve($attempt['context'],time());$profile=$variants[$attempt['context']['profile_id']]??null;
                return $facts+['identity_evidence_valid'=>$facts['document_authenticity_passed'],'document_profile_approved'=>is_array($profile),
                    'deployment_acceptance_sha256'=>$a['_official_release']['acceptance_sha256']??null,
                    'calibration_artifact_verified'=>true,'calibration_sha256'=>$a['pins']['calibration'],
                    'policy_version'=>$policyConfiguration['policy_version'],'fixture_authorized'=>false,'fictional_account'=>false];
            },$notices);
            $approval=new IntakeAutomaticApproval($db,$store,$approvalAuthority,new IntakeAutomaticApprovalPolicy($policyConfiguration),$cipher);
            return ['service'=>$service,'assessment'=>ApprovalAssessmentAdapter::compose($assessment,$approval,$intake),
                'broker'=>new RegistrationKycNativeSessionBroker($assessment,$store,$boundary,$issuer,$policy),
                'notices'=>array_intersect_key($notices,array_flip(RegistrationKycService::PURPOSES)),'synthetic_only'=>false];
        };
        return new RegistrationKycHttp($auth,$factory,static function()use($c):bool{RegistrationRuntimeConfiguration::load($c);return true;});
    }
}
