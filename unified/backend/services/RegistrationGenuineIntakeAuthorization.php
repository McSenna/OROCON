<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeSubmissionAuthorization.php';
require_once __DIR__.'/RegistrationIntakeOcrAuthorization.php';
require_once __DIR__.'/RegistrationApprovedDocumentParser.php';
require_once __DIR__.'/RegistrationSmtpTransport.php';
require_once __DIR__.'/kyc/RegistrationTrialQuota.php';
require_once __DIR__.'/kyc/RegistrationTrialParticipant.php';

/** Genuine-development adapter over the EXISTING A1-E contracts. No genuine
 * layout/notices/retention/SMTP defaults; synthetic fixture authorization is kept
 * separate. Construction itself performs no mail/provider call or account write.
 */
final class RegistrationGenuineIntakeAuthorization implements RegistrationIntakeSubmissionAuthorization,RegistrationIntakeOcrAuthorization
{
    public function __construct(private readonly array $c,private readonly array $a,private readonly string $participantHash){}
    public static function fromHttp(array $c):self
    {
        $a=RegistrationRuntimeConfiguration::load($c);
        $path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
        if(is_string($path)&&str_starts_with($path,'/api/index.php/admin/registration-intake/')){
            $user=oroconnect_require_admin();
            $db=getDatabase();$q=$db->prepare("SELECT id,email FROM users WHERE id=? AND role='admin' AND verification_status='verified'");$q->execute([$user['id']]);$r=$q->fetch(PDO::FETCH_ASSOC);
            if(!$r||!in_array((int)$r['id'],$a['trial']['reviewer_user_ids']??[],true))throw new RegistrationKycException('KYC_REVIEW_FORBIDDEN',403);
            return new self($c,$a,hash('sha256',$r['email']));
        }
        if(isset($c['_official_release']))return new self($c,$a,'official-registration');
        $key=RegistrationRuntimeConfiguration::privateBytes($c['trial_grant_key_file']??'',32);
        $hash=RegistrationTrialParticipant::verify($_SERVER['HTTP_X_OROCONNECT_TRIAL_GRANT']??'',$key,$a,time());
        return new self($c,$a,$hash);
    }
    public function assertBoundary(PDO $db):void
    {
        RegistrationRuntimeConfiguration::load($this->c);UnifiedDevelopment::verifyDatabase($db,$this->c);
        if(realpath(oroconnect_uploads_root())!==realpath($this->c['private_root'].'/private-images'))throw new RuntimeException('REGISTRATION_PRIVATE_STORAGE_REQUIRED');
    }
    public function notices():array{return array_intersect_key($this->a['notices']['purposes'],array_flip(['upload_ocr','registration_submission']));}
    public function imageQualityPolicy(string $profile):array
    {
        require_once __DIR__.'/DocumentImageQuality.php';
        return DocumentImageQuality::validatePolicy($this->a['profiles']['variants'][$profile]['image_quality']??[],true);
    }
    public function parser():RegistrationApprovedDocumentParser{return new RegistrationApprovedDocumentParser($this->a['profiles']['variants']);}
    public function codec():RegistrationIntakePersistenceData
    {
        $n=$this->notices();$p=[];foreach($this->a['profiles']['variants']as $id=>$v)$p[$id]=['id_type'=>$v['id_type'],'sides'=>$v['sides']];
        return new RegistrationIntakePersistenceData(['field_version'=>'registration-fields-r2','profile_version'=>$this->a['profiles']['version'],
            'parser_version'=>RegistrationApprovedDocumentParser::VERSION,'upload_notice'=>['version'=>$n['upload_ocr']['version'],'sha256'=>$n['upload_ocr']['sha256']],
            'submission_notice'=>['version'=>$n['registration_submission']['version'],'sha256'=>$n['registration_submission']['sha256']],'profiles'=>$p]);
    }
    public function operationKey():string{return $this->c['review_key'];}
    public function rateKey():string{return 'trial:'.$this->participantHash;}
    public function authorize(PDO $db,array $scope,array $case,array $revision,string $operation):void
    {
        $this->assertBoundary($db);
        if(!isset($this->c['_official_release'])&&!in_array($this->participantHash,$this->a['trial']['participant_email_sha256'],true))throw new RegistrationIntakePersistenceException('INTAKE_PARTICIPANT_REQUIRED',403);
        if($operation==='submitted_replay')return;
        if(!in_array($operation,['upload','read','ocr','review','submit_prepare'],true))throw new RegistrationIntakePersistenceException('INTAKE_OPERATION_FORBIDDEN',403);
        $profile=$this->a['profiles']['variants'][$revision['profile_id']]??null;
        if(!is_array($profile)||$profile['id_type']!==$revision['id_type'])throw new RegistrationIntakePersistenceException('INTAKE_PROFILE_NOT_READY',503);
        if($operation!=='upload'){
            require_once __DIR__.'/DocumentImageQualityAttestation.php';
            try{DocumentImageQualityAttestation::assertRevision($db,(int)$revision['id'],$this->imageQualityPolicy($revision['profile_id']));}
            catch(Throwable){throw new RegistrationIntakePersistenceException('INTAKE_QUALITY_RETAKE_REQUIRED',409);}
        }
        $receipt=json_decode($revision['upload_consent_json'],true,16,JSON_THROW_ON_ERROR);$notice=$this->notices()['upload_ocr'];
        if(($receipt['purpose']??null)!=='upload_ocr'||($receipt['notice_version']??null)!==$notice['version']||($receipt['notice_sha256']??null)!==$notice['sha256']
            ||($receipt['affirmative_action']??null)!==true||($receipt['revision']??null)!==(int)$revision['revision']
            ||($receipt['recorded_at']??null)!==str_replace(' ','T',$revision['created_at']).'Z')throw new RegistrationIntakePersistenceException('INTAKE_SERVER_CONSENT_REQUIRED',403);
    }
    public function authorizeContent(string $hash):void
    {RegistrationRuntimeConfiguration::load($this->c);if(!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new RegistrationIntakePersistenceException('INTAKE_CONTENT_INVALID',422);}
    public function scratchDirectory():string{return $this->c['private_root'].DIRECTORY_SEPARATOR.'scratch';}
    public function preserveSyntheticText(string $operationId,string $hash,string $text):void
    { $this->authorizeContent($hash); /* No genuine raw OCR archive is enabled. */ }
    public function deliverSyntheticOtp(#[SensitiveParameter]string $email,#[SensitiveParameter]string $code):bool
    {
        if(!isset($this->c['_official_release'])&&!hash_equals($this->participantHash,hash('sha256',$email)))return false;
        return self::deliver($this->c,$email,$code);
    }
    public static function deliver(array $c,#[SensitiveParameter]string $email,#[SensitiveParameter]string $code,bool $operator=false):bool
    {
        try{$a=RegistrationRuntimeConfiguration::load($c);
            if(($operator||!isset($c['_official_release']))&&!in_array(hash('sha256',$email),$a['trial'][$operator?'operator_email_sha256':'participant_email_sha256'],true))return false;
            $quota=new RegistrationTrialQuota($c['private_root'].DIRECTORY_SEPARATOR.'dispatch-quota',$a);
            $transport=new RegistrationSmtpTransport($c['smtp']??[],static function()use($c,$quota):void{RegistrationRuntimeConfiguration::load($c);$quota->reserve('otp','sendRegistrationOtp');});
            return $transport->deliver($email,$code);
        }catch(Throwable){return false;}
    }
    public function policyView():array
    {
        $profiles=[];foreach($this->a['profiles']['variants']as $id=>$p)$profiles[]=['id_type'=>$p['id_type'],'profile_id'=>$id,'required_sides'=>$p['sides']];
        return ['schema_version'=>'registration-intake.v1','synthetic_only'=>false,'notices'=>$this->notices(),
            'parser_version'=>RegistrationApprovedDocumentParser::VERSION,'profiles'=>$profiles,'blocked_profiles'=>array_values(array_diff(['national_id','postal_id','drivers_license'],array_column($profiles,'id_type'))),'automatic_activation'=>false];
    }
}
