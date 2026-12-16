<?php
declare(strict_types=1);
require_once __DIR__.'/LocalKycAssessment.php';
require_once __DIR__.'/../IdentityUploadService.php';
require_once __DIR__.'/../IdentityRequestLimits.php';
require_once __DIR__.'/../DocumentImageQualityProcess.php';
require_once __DIR__.'/../kyc/RegistrationKycEvidenceEnvelope.php';

interface LocalKycHttpOperations
{
    public function session(int $user,string $attempt):array;
    public function upload(int $user,array $fields,array $files,array $server):array;
    public function cancel(int $user,string $attempt):array;
}

/** Real PHP upload inspection + existing encrypted KYC evidence codec. Private
 * persistence is the EXISTING evidence owner port. No new storage/DB/approval
 * system. authorizeContent MUST enforce the approved synthetic fixture manifest.
 * Default production/real-data processing remains disabled by the boundary. */
final class LocalKycCaptureOperations implements LocalKycHttpOperations
{
    public function __construct(private readonly RegistrationKycService $service,
        private readonly LocalKycAssessment $assessment,private readonly RegistrationKycEvidenceEnvelope $codec,
        private readonly Closure $authorizeContent,private readonly Closure $persistEnvelope,
        private readonly ?Closure $inspectForSyntheticTests=null,private readonly bool $syntheticOnly=true)
    {
        if(!$syntheticOnly&&$inspectForSyntheticTests!==null)throw new RegistrationKycException('LOCAL_GENUINE_INSPECTOR_REQUIRED',503);
    }
    public function session(int $user,string $attempt):array
    {
        $v=$this->service->status($user,$attempt);
        if($v['synthetic_only']!==$this->syntheticOnly||$v['state']!=='capture_pending')throw new RegistrationKycException('LOCAL_CAPTURE_NOT_AVAILABLE');
        return ['attempt_id'=>$attempt,'expires_at'=>$v['expires_at'],'expected_version'=>$v['attempt_version'],
            'synthetic_only'=>$this->syntheticOnly,'capture_mode'=>'local_advisory','automatic_activation'=>false];
    }
    public function upload(int $user,array $fields,array $files,array $server):array
    {
        RegistrationIntakePersistenceData::keys($fields,['attempt_id','request_id','challenge_nonce','expected_version']);
        foreach(['attempt_id'=>32,'request_id'=>32,'challenge_nonce'=>64]as $k=>$n)RegistrationIntakePersistenceData::hex($fields[$k]??null,$n);
        if(!is_string($fields['expected_version']??null)||!preg_match('/^[1-9][0-9]{0,6}$/D',$fields['expected_version']))throw new RegistrationKycException('LOCAL_VERSION_REQUIRED',422);
        $this->session($user,$fields['attempt_id']); // Ownership/consent/expiry before bytes.
        if(!is_string($server['CONTENT_LENGTH']??null)||!preg_match('/^[1-9][0-9]{0,8}$/D',$server['CONTENT_LENGTH'])
            ||(int)$server['CONTENT_LENGTH']>IdentityRequestLimits::MAX_MULTIPART_BYTES
            ||IdentityRequestLimits::exceeded($server,(string)ini_get('post_max_size')))throw new RegistrationKycException('LOCAL_UPLOAD_SIZE',413);
        if(array_keys($files)!==['selfie']||!is_array($files['selfie']))throw new RegistrationKycException('LOCAL_SELFIE_REQUIRED',422);
        $file=$files['selfie'];
        if(array_diff(array_keys($file),['name','full_path','type','tmp_name','error','size'])!==[]
            ||!is_int($file['error']??null)||!is_int($file['size']??null)||!is_string($file['type']??null))throw new RegistrationKycException('LOCAL_SELFIE_INVALID',422);
        try{$image=$this->inspectForSyntheticTests===null?IdentityUploadService::inspect($file,4000000,false):($this->inspectForSyntheticTests)($file);}
        catch(Throwable){throw new RegistrationKycException('LOCAL_SELFIE_INVALID',422);}
        if(!is_array($image)||!is_string($image['bytes']??null)||strlen($image['bytes'])<1||strlen($image['bytes'])>4000000
            ||!in_array($image['mime']??null,['image/jpeg','image/png'],true)||$image['mime']!==$file['type']
            ||!hash_equals(hash('sha256',$image['bytes']),$image['hash']??''))throw new RegistrationKycException('LOCAL_SELFIE_INVALID',422);
        if(($this->authorizeContent)($image['hash'])!==true)throw new RegistrationKycException('LOCAL_SYNTHETIC_CONTENT_REQUIRED',403);
        if($this->inspectForSyntheticTests===null){
            $quality=DocumentImageQualityProcess::assess($image['bytes'],DocumentImageQuality::developmentPolicy());
            if($quality['decision']!=='measured_checks_pass')throw new RegistrationKycException('LOCAL_SELFIE_QUALITY',422);
        }
        $capture=['evidence_id'=>bin2hex(random_bytes(16)),'attempt_id'=>$fields['attempt_id'],'user_id'=>$user,
            'sha256'=>$image['hash'],'mime'=>$image['mime'],'byte_count'=>strlen($image['bytes']),'synthetic_only'=>$this->syntheticOnly];
        $request=$fields;$request['expected_version']=(int)$fields['expected_version'];$request['capture_evidence_id']=$capture['evidence_id'];
        return $this->assessment->assessUpload($user,$request,$capture,function(array $reserved)use($image,$capture):void{
            $c=$reserved['context'];$binding=['user_id'=>$reserved['user_id'],'intake_id'=>$c['intake_id'],'revision'=>$c['revision'],
                'attempt_id'=>$reserved['attempt_id'],'evidence_id'=>$capture['evidence_id'],'purpose'=>'liveness_reference'];
            $sealed=$this->codec->seal($image['bytes'],$binding);
            // The trusted writer must exclusively persist and verify the existing
            // private owned derivative. LocalOwnedEvidence reads/authenticates it.
            ($this->persistEnvelope)($sealed,$binding,$capture);
        })+['synthetic_only'=>$this->syntheticOnly];
    }
    public function cancel(int $user,string $attempt):array{return $this->assessment->cancel($user,$attempt);}
}
