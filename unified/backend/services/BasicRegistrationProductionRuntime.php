<?php
declare(strict_types=1);
require_once __DIR__.'/BasicRegistrationPrivatePolicy.php';
require_once __DIR__.'/BasicRegistrationManualReview.php';
require_once __DIR__.'/BasicRegistrationMailQuota.php';
require_once __DIR__.'/RegistrationIntakeSubmissionAuthorization.php';
require_once __DIR__.'/RegistrationIntakeOcrAuthorization.php';
require_once __DIR__.'/RegistrationSmtpTransport.php';
require_once __DIR__.'/DocumentImageQualityAttestation.php';

/** Independent approved basic adapter,selected only by pinned basic release scope.
 * No local fixture adapter,facial/AWS provider or default grant. Automatic approval
 * exists only in the separately approved,pinned hybrid mode (HybridRegistrationAutoApproval).
 * Runtime construction requires private approval,actual native HTTPS admission,
 * encrypted storage/key/Tesseract/SMTP custody and explicit reviewer assignments.
 */
final class BasicRegistrationProductionRuntime implements BasicRegistrationReviewAuthority,RegistrationIntakeBoundOtpDelivery,RegistrationIntakeOcrAuthorization,RegistrationIntakeManualMode,RegistrationIntakeAutomaticApproval
{
    private function __construct(private readonly BasicRegistrationPrivatePolicy $policy){}
    public static function httpAdmitted(array $c,array $server,string $sapi,string $approvalSha256):bool
    {
        if(!in_array($sapi,['apache2handler','fpm-fcgi'],true)||$sapi!==($c['backend_sapi']??null)||($c['release_scope']??null)!==BasicRegistrationProductionPolicy::SCOPE
            ||($server['HTTPS']??null)!=='on'||(string)($server['SERVER_PORT']??'')!=='443'||($server['SERVER_NAME']??null)!=='oroconnect.tech'
            ||!is_string($server['REMOTE_ADDR']??null)||filter_var($server['REMOTE_ADDR'],FILTER_VALIDATE_IP)===false
            ||preg_match('/^[a-f0-9]{64}$/D',$approvalSha256)!==1)return false;
        $marker=hash('sha256','oroconnect-basic-registration:'.$approvalSha256.':'.($c['db_name']??''));
        if(!is_string($server['OROCONNECT_BASIC_VHOST']??null)||!hash_equals($marker,$server['OROCONNECT_BASIC_VHOST']))return false;
        if(isset($server['HTTP_ORIGIN'])&&$server['HTTP_ORIGIN']!=='https://oroconnect.tech')return false;
        foreach(['OROCONNECT_MODULE01A_PROFILE','OROCONNECT_STAGING_PROFILE','OROCONNECT_LINUX_ACCEPTANCE_PROFILE']as $key)if(!empty($server[$key]))return false;
        return true;
    }
    public static function fromServer():self
    {
        $self=new self(BasicRegistrationPrivatePolicy::fromServer());$self->assertCurrent();return $self;
    }
    private function assertCurrent():void
    {
        $current=BasicRegistrationPrivatePolicy::fromServer();$c=$current->configuration();
        if($c!==$this->policy->configuration()||$current->release()!==$this->policy->release()
            ||!self::httpAdmitted($c,$_SERVER,PHP_SAPI,$c['official_release']['sha256']))throw new RuntimeException('BASIC_NATIVE_SERVER_ADMISSION_REQUIRED');
        $path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);$prefix='/api/index.php/';
        if(!is_string($path)||!str_starts_with($path,$prefix)||!BasicRegistrationProductionPolicy::identityRouteAllowed($_SERVER['REQUEST_METHOD']??'',substr($path,strlen($prefix))))throw new RuntimeException('BASIC_CLOSED_IDENTITY_ROUTE_REQUIRED');
        foreach(['OROCONNECT_MODULE01A_PROFILE','OROCONNECT_STAGING_PROFILE','OROCONNECT_LINUX_ACCEPTANCE_PROFILE']as $flag)if(getenv($flag))throw new RuntimeException('BASIC_NATIVE_SERVER_ADMISSION_REQUIRED');
        if(!is_string($c['review_key']??null)||preg_match('/^[a-f0-9]{64}$/D',$c['review_key'])!==1)throw new RuntimeException('BASIC_PRIVATE_OPERATION_KEY_REQUIRED');
        foreach(['scratch','dispatch-quota']as $leaf){
            $path=$c['private_root'].DIRECTORY_SEPARATOR.$leaf;$real=realpath($path);
            if($real===false||!is_dir($path)||is_link($path)||$real!==$path||!is_readable($path)||!is_writable($path)||(PHP_OS_FAMILY!=='Windows'&&(fileperms($path)&0022)!==0))throw new RuntimeException('BASIC_PRIVATE_RUNTIME_STORAGE_REQUIRED');
        }
        if(!function_exists('oroconnect_uploads_root')||!self::storageBound($c,oroconnect_uploads_root()))throw new RuntimeException('BASIC_ACTIVE_STORAGE_BINDING_REQUIRED');
        $this->cipher();
        // Evidence reads use the external recovery checkpoint too. Refuse the
        // capability preflight before admitting capture if that checkpoint is
        // missing, expired or rolled back, rather than failing after upload.
        self::assertRecoveryReady($c);
        $binary=$c['tesseract_binary']??null;$pin=$c['tesseract_binary_sha256']??null;
        if(!is_string($binary)||!is_file($binary)||is_link($binary)||realpath($binary)!==$binary||!is_string($pin)||preg_match('/^[a-f0-9]{64}$/D',$pin)!==1||!hash_equals($pin,hash_file('sha256',$binary)))throw new RuntimeException('BASIC_NATIVE_TESSERACT_BINDING_REQUIRED');
        RegistrationSmtpTransport::validate($c['smtp']??[]);$smtp=$c['smtp'];
        if($smtp['host']!=='smtp.gmail.com'||$smtp['port']!==587||$smtp['encryption']!=='starttls'||!is_string($smtp['password_sha256']??null)||preg_match('/^[a-f0-9]{64}$/D',$smtp['password_sha256'])!==1)throw new RuntimeException('BASIC_APPROVED_GMAIL_BINDING_REQUIRED');
        $secret=RegistrationRuntimeConfiguration::privateBytes($smtp['password_file'],4096);
        if($secret===''||!hash_equals($smtp['password_sha256'],hash('sha256',$secret)))throw new RuntimeException('BASIC_PRIVATE_SMTP_PIN_CHANGED');unset($secret);
        $this->quota();
        // A new basic runtime may not rely on a manifest covering only inspectors.
        $manifest=RegistrationRuntimeConfiguration::privateBytes($c['source_manifest']['path'],1048576);
        $sourceRoot=dirname(__DIR__,2);
        foreach(['backend/services/BasicRegistrationProductionRuntime.php','backend/services/BasicRegistrationMailQuota.php',
            'backend/config/UnifiedDevelopment.php','backend/config/CoreReleasePolicy.php','backend/config/RegistrationHttpAdmission.php',
            'backend/services/kyc/RegistrationReleaseAdmission.php','backend/unified-router.php','backend/helpers/security.php',
            'backend/integration/Authorization.php','backend/integration/router.php','backend/services/RegistrationIntakeEvidenceService.php',
            'backend/services/RegistrationIntakeAdminQueue.php','backend/services/BasicRegistrationManualReview.php','backend/helpers/paths.php',
            ...($this->hybrid()?['backend/services/HybridRegistrationAutoApproval.php','backend/services/ResidentMatchingService.php','backend/services/RegistrationIntakeSubmissionService.php']:[])]as $relative){
            $line=hash_file('sha256',$sourceRoot.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$relative)).'  '.$relative;
            if(!in_array($line,explode("\n",rtrim($manifest,"\n")),true))throw new RuntimeException('BASIC_RUNTIME_SOURCE_NOT_PINNED');}
    }
    public static function assertRecoveryReady(array $configuration):void
    {
        require_once __DIR__.'/RegistrationRecoveryRuntime.php';
        RegistrationRecoveryRuntime::journal($configuration)->snapshot();
    }
    /** Preserve the existing protected upload tree across registration activation.
     * Scratch/quota state belongs to private_root;existing attachments/evidence
     * remain under the exact separately pinned uploads_root used by core services.
     */
    public static function storageBound(array $c,string $active):bool
    {
        $p=$c['uploads_root']??null;
        if(!is_string($p)||$p===''||is_link($p)||!is_dir($p))return false;
        $real=realpath($p);
        return $real!==false&&$real===$p&&$active===$real&&is_readable($p)&&is_writable($p)
            &&(PHP_OS_FAMILY==='Windows'||(fileperms($p)&0022)===0);
    }
    private function cipher():IdentityEvidenceCipher
    {
        $c=$this->policy->configuration();$pin=$c['identity_key_sha256']??null;
        if(!is_string($c['identity_key_file']??null)||!is_string($pin)||preg_match('/^[a-f0-9]{64}$/D',$pin)!==1)throw new RuntimeException('BASIC_PRIVATE_IDENTITY_KEY_BINDING_REQUIRED');
        $key=RegistrationRuntimeConfiguration::privateBytes($c['identity_key_file'],32);
        if(strlen($key)!==32||!hash_equals($pin,hash('sha256',$key)))throw new RuntimeException('BASIC_PRIVATE_IDENTITY_KEY_CHANGED');
        return new IdentityEvidenceCipher($key,$c['identity_key_id']??'');
    }
    private function quota():BasicRegistrationMailQuota
    {
        $c=$this->policy->configuration();$a=$this->policy->artifacts();
        if(!is_array($a['basic']['otp_delivery_limits']??null))throw new RuntimeException('BASIC_APPROVED_EMAIL_LIMITS_REQUIRED');
        return new BasicRegistrationMailQuota($c['private_root'].DIRECTORY_SEPARATOR.'dispatch-quota'.DIRECTORY_SEPARATOR.'basic-registration-mail-quota.json',$c['official_release']['sha256'],$a['basic']['otp_delivery_limits']);
    }
    public function assertBoundary(PDO $db):void
    {
        $this->assertCurrent();if($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql')throw new RuntimeException('BASIC_NATIVE_DATABASE_REQUIRED');
        require_once __DIR__.'/../config/UnifiedDevelopment.php';UnifiedDevelopment::verifyDatabase($db,$this->policy->configuration());
    }
    public function capabilities():BasicRegistrationCapabilities{$this->assertCurrent();return $this->policy->capabilities();}
    private function hybrid():bool
    {
        $a=$this->policy->artifacts();
        return BasicRegistrationProductionPolicy::hybridRequested($this->policy->configuration(),$this->policy->release())&&isset($a['automatic_approval']);
    }
    /** Hybrid mode only; manual review remains the fallback for every refusal. */
    public function automaticApprovalEnabled(PDO $db):bool
    {
        $this->assertBoundary($db);
        if(!$this->hybrid()||!$this->basicManualReviewEnabled($db))return false;
        require_once __DIR__.'/HybridRegistrationAutoApproval.php';
        try{HybridRegistrationAutoApproval::validateArtifact($this->policy->artifacts()['automatic_approval'],time());}catch(RuntimeException){return false;}
        return true;
    }
    public function evaluateAutomaticApproval(PDO $db,array $match,array $details,array $evidence):array
    {
        if(!$this->automaticApprovalEnabled($db))return ['eligible'=>false,'reasons'=>['automatic_approval_disabled']];
        return HybridRegistrationAutoApproval::evaluate($db,$this->policy->artifacts()['automatic_approval'],$match,$details,$evidence);
    }
    public function basicManualReviewEnabled(PDO $db):bool{$this->assertBoundary($db);return $this->capabilities()->enabled('registration')&&$this->capabilities()->enabled('manual_review');}
    public function notices():array{return array_intersect_key($this->policy->artifacts()['notices']['purposes'],array_flip(['upload_ocr','registration_submission']));}
    public function parser():RegistrationApprovedDocumentParser{return new RegistrationApprovedDocumentParser($this->policy->artifacts()['profiles']['variants']);}
    public function imageQualityPolicy(string $profile):array{return DocumentImageQuality::validatePolicy($this->policy->artifacts()['profiles']['variants'][$profile]['image_quality']??[],true);}
    public function codec():RegistrationIntakePersistenceData
    {
        return self::codecForArtifacts($this->policy->artifacts());
    }
    /** Shared data codec; this constructor confers no processing authority. */
    public static function codecForArtifacts(array $a):RegistrationIntakePersistenceData
    {
        $n=$a['notices']['purposes'];$profiles=[];foreach($a['profiles']['variants']as $id=>$p)$profiles[$id]=['id_type'=>$p['id_type'],'sides'=>$p['sides']];
        return new RegistrationIntakePersistenceData(['field_version'=>'registration-fields-r2','profile_version'=>$a['profiles']['version'],'parser_version'=>RegistrationApprovedDocumentParser::VERSION,
            'upload_notice'=>['version'=>$n['upload_ocr']['version'],'sha256'=>$n['upload_ocr']['sha256']],'submission_notice'=>['version'=>$n['registration_submission']['version'],'sha256'=>$n['registration_submission']['sha256']],'profiles'=>$profiles]);
    }
    public function operationKey():string{return $this->policy->configuration()['review_key'];}
    public function rateKey():string{return 'basic:'.hash_hmac('sha256',(string)($_SERVER['REMOTE_ADDR']??''),$this->operationKey());}
    public function scratchDirectory():string{return $this->policy->configuration()['private_root'].DIRECTORY_SEPARATOR.'scratch';}
    public function authorizeContent(string $hash):void{$this->assertCurrent();if(preg_match('/^[a-f0-9]{64}$/D',$hash)!==1)throw new RegistrationIntakePersistenceException('INTAKE_CONTENT_INVALID',422);}
    public function preserveSyntheticText(string $operationId,string $evidenceHash,#[SensitiveParameter]string $text):void{$this->authorizeContent($evidenceHash);/* No raw OCR text archive for genuine identity evidence. */}
    public function authorize(PDO $db,array $scope,array $case,array $revision,string $operation):void
    {
        $this->assertBoundary($db);if($operation==='submitted_replay')return;
        if(!in_array($operation,['upload','read','ocr','review','submit_prepare'],true))throw new RegistrationIntakePersistenceException('INTAKE_OPERATION_FORBIDDEN',403);
        $this->codec()->profile($revision['profile_id'],$revision['id_type']);
        if($operation!=='upload')DocumentImageQualityAttestation::assertRevision($db,(int)$revision['id'],$this->imageQualityPolicy($revision['profile_id']));
        $receipt=json_decode($revision['upload_consent_json'],true,16,JSON_THROW_ON_ERROR);$notice=$this->notices()['upload_ocr'];
        if(($receipt['purpose']??null)!=='upload_ocr'||($receipt['notice_version']??null)!==$notice['version']||($receipt['notice_sha256']??null)!==$notice['sha256']||($receipt['affirmative_action']??null)!==true||($receipt['revision']??null)!==(int)$revision['revision']||($receipt['recorded_at']??null)!==str_replace(' ','T',$revision['created_at']).'Z')throw new RegistrationIntakePersistenceException('INTAKE_SERVER_CONSENT_REQUIRED',403);
    }
    public function deliverSyntheticOtp(#[SensitiveParameter]string $email,#[SensitiveParameter]string $code):bool
    {return false; /* A two-argument call has no durable challenge identity. */}
    public function deliverForRequest(PDO $db,string $requestId,#[SensitiveParameter]string $email,#[SensitiveParameter]string $code):bool
    {
        try{
            // Existing OTP issuer inserts the locked challenge immediately before
            // invoking this callback in the SAME connection/transaction.
            $challenge=$db->lastInsertId();$this->assertBoundary($db);RegistrationIntakePersistenceData::hex($requestId,32);
            if(!$db->inTransaction()||preg_match('/^[1-9][0-9]{0,19}$/D',$challenge)!==1||!filter_var($email,FILTER_VALIDATE_EMAIL)||str_ends_with(strtolower($email),'@fixture.invalid')||preg_match('/^[0-9]{6}$/D',$code)!==1)return false;
            $q=$db->prepare('SELECT email,verified_at,consumed_at,(expires_at>NOW()) fresh FROM registration_email_otps WHERE id=? FOR UPDATE');$q->execute([$challenge]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if(!$row||$row['email']!==$email||$row['verified_at']!==null||$row['consumed_at']!==null||(int)$row['fresh']!==1)return false;
            $delivery=hash_hmac('sha256','basic-otp-challenge:'.$requestId.':'.$challenge,$this->operationKey());$recipient=hash_hmac('sha256','basic-otp-recipient:'.strtolower($email),$this->operationKey());$quota=$this->quota();
            return (new RegistrationSmtpTransport($this->policy->configuration()['smtp'],function()use($quota,$delivery,$recipient):void{$this->assertCurrent();$quota->reserve($delivery,$recipient);}))->deliver($email,$code);
        }catch(Throwable){return false;}
    }
    public function authorizeReviewer(PDO $db,int $actor):void
    {
        $this->assertBoundary($db);$this->capabilities()->assertReviewer($actor);$q=$db->prepare('SELECT role,verification_status FROM users WHERE id=?');$q->execute([$actor]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if(!$row||$row['role']!=='admin'||$row['verification_status']!=='verified')throw new RegistrationIntakePersistenceException('BASIC_REVIEW_FORBIDDEN',403);
    }
    public function verifyEvidence(PDO $db,array $intake,array $revision):void
    {
        $this->authorize($db,['user_id'=>(int)$intake['user_id']],$intake,$revision,'read');$profile=$this->codec()->profile($revision['profile_id'],$revision['id_type']);
        $receipt=json_decode($revision['submission_consent_json'],true,16,JSON_THROW_ON_ERROR);$notice=$this->notices()['registration_submission'];
        if(($receipt['purpose']??null)!=='registration_submission'||($receipt['affirmative_action']??null)!==true||($receipt['revision']??null)!==(int)$intake['current_revision']||($receipt['notice_sha256']??null)!==$notice['sha256']||($receipt['notice_version']??null)!==$notice['version'])throw new RegistrationIntakePersistenceException('BASIC_SUBMISSION_CONSENT_REQUIRED');
        $q=$db->prepare('SELECT * FROM registration_intake_evidence WHERE revision_id=? ORDER BY side FOR UPDATE');$q->execute([$revision['id']]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);$sides=array_column($rows,'side');$required=$profile['sides'];sort($sides);sort($required);
        if($sides!==$required)throw new RegistrationIntakePersistenceException('BASIC_EVIDENCE_INCOMPLETE');
        $set=$summary=[];$cipher=$this->cipher();
        foreach($rows as $e){
            if($e['retention_state']!=='retained'||$e['processed_at']===null||$e['recognized_type']!==$revision['id_type']||$e['parser_version']!==$revision['parser_version'])throw new RegistrationIntakePersistenceException('BASIC_EVIDENCE_NOT_CURRENT');
            IdentityUploadService::verifiedEvidence($e,['intake_id'=>$intake['public_id'],'revision'=>(int)$intake['current_revision'],'side'=>$e['side']],$cipher);
            $set[]=[$e['public_id'],$e['side'],bin2hex($e['content_sha256'])];$summary[]=['evidence_id'=>$e['public_id'],'side'=>$e['side'],'extraction_id'=>$e['extraction_id'],'fields'=>json_decode($e['observed_fields_json'],true,16,JSON_THROW_ON_ERROR),'issues'=>json_decode($e['issues_json'],true,16,JSON_THROW_ON_ERROR)];
        }
        if(!hash_equals(bin2hex($revision['evidence_set_sha256']),hash('sha256',RegistrationIntakePersistenceData::json($set)))||!hash_equals(bin2hex($revision['extraction_result_sha256']),hash('sha256',RegistrationIntakePersistenceData::json($summary))))throw new RegistrationIntakePersistenceException('BASIC_EVIDENCE_SNAPSHOT_CHANGED');
    }
    public function service(PDO $db):BasicRegistrationManualReview{$this->assertBoundary($db);return new BasicRegistrationManualReview($db,$this->codec(),$this);}
    /** Decrypt only a current sealed submission,after assigned-reviewer checks,
     * complete evidence verification and a strict audit in the same transaction. */
    public function evidence(PDO $db,int $actor,string $id,string $evidence):array
    {
        RegistrationIntakePersistenceData::hex($id,32);RegistrationIntakePersistenceData::hex($evidence,32);$this->authorizeReviewer($db,$actor);
        return (new RegistrationIntakeRepository($db,$this->codec()))->transaction(function()use($db,$actor,$id,$evidence):array{
            $this->authorizeReviewer($db,$actor);$q=$db->prepare('SELECT role,verification_status FROM users WHERE id=? FOR UPDATE');$q->execute([$actor]);$admin=$q->fetch(PDO::FETCH_ASSOC);
            if(!$admin||$admin['role']!=='admin'||$admin['verification_status']!=='verified')throw new RegistrationIntakePersistenceException('BASIC_REVIEW_FORBIDDEN',403);
            $q=$db->prepare('SELECT * FROM registration_intakes WHERE public_id=? AND user_id IS NOT NULL FOR UPDATE');$q->execute([$id]);$intake=$q->fetch(PDO::FETCH_ASSOC);
            if(!$intake||(int)$intake['user_id']===$actor)throw new RegistrationIntakePersistenceException('INTAKE_NOT_FOUND',404);
            $q=$db->prepare('SELECT * FROM registration_intake_revisions WHERE intake_id=? AND revision=? AND sealed_at IS NOT NULL');$q->execute([$intake['id'],$intake['current_revision']]);$revision=$q->fetch(PDO::FETCH_ASSOC);
            if(!$revision)throw new RegistrationIntakePersistenceException('BASIC_REVIEW_SEALED_SNAPSHOT_REQUIRED',409);$this->verifyEvidence($db,$intake,$revision);
            $q=$db->prepare('SELECT * FROM registration_intake_evidence WHERE revision_id=? AND public_id=?');$q->execute([$revision['id'],$evidence]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new RegistrationIntakePersistenceException('INTAKE_NOT_FOUND',404);
            $bytes=IdentityUploadService::verifiedEvidence($row,['intake_id'=>$id,'revision'=>(int)$intake['current_revision'],'side'=>$row['side']],$this->cipher());
            VerificationService::auditLogStrict($db,'basic_registration_evidence_viewed',$actor,(int)$intake['user_id'],['intake_id'=>$id,'revision'=>(int)$intake['current_revision'],'side'=>$row['side']]);
            return ['bytes'=>$bytes,'mime'=>$row['mime']];
        });
    }
    public function policyView():array
    {
        $profiles=[];foreach($this->policy->artifacts()['profiles']['variants']as $id=>$p)$profiles[]=['id_type'=>$p['id_type'],'profile_id'=>$id,'required_sides'=>$p['sides']];
        return ['schema_version'=>'registration-intake.v1','synthetic_only'=>false,'notices'=>$this->notices(),'parser_version'=>RegistrationApprovedDocumentParser::VERSION,'profiles'=>$profiles,
            'blocked_profiles'=>array_values(array_diff(['national_id','postal_id','drivers_license'],array_column($profiles,'id_type'))),'automatic_activation'=>$this->hybrid(),
            'biometric_verification'=>false,'manual_review_fallback'=>true];
    }
}
