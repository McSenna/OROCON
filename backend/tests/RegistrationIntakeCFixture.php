<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeCScope.php';
require_once __DIR__.'/RegistrationIntakeA2Fixture.php';
require_once __DIR__.'/../services/RegistrationIntakeOcr.php';
require_once __DIR__.'/../services/RegistrationIntakeAutofill.php';
final class CSyntheticGate implements RegistrationIntakeOcrAuthorization
{
    public bool $ocrAllowed=true;
    public function assertBoundary(PDO $db):void
    {
        RegistrationIntakeCScope::verify($db);
        if(getenv('OROCONNECT_ENV')!=='c-synthetic-test' || realpath(oroconnect_uploads_root())!==RegistrationIntakeCScope::root().DIRECTORY_SEPARATOR.'private-images')throw new RegistrationIntakePersistenceException('INTAKE_OCR_DISABLED',503);
    }
    public function authorize(PDO $db,array $scope,array $case,array $revision,string $operation):void
    {
        $grants=json_decode(file_get_contents(RegistrationIntakeCScope::root().'/grants.json'),true,16,JSON_THROW_ON_ERROR);
        $receipt=json_decode($revision['upload_consent_json'],true,16,JSON_THROW_ON_ERROR);
        if(!in_array($operation,['upload','read','ocr'],true) || ($operation==='ocr' && !$this->ocrAllowed)
            || !in_array($case['public_id'],$grants['cases'],true) || ($receipt['purpose']??'')!=='upload_ocr'
            || ($receipt['notice_version']??'')!=='synthetic-upload-not-approved' || ($receipt['notice_sha256']??'')!==str_repeat('a',64)
            || ($receipt['affirmative_action']??false)!==true || ($receipt['revision']??0)!==(int)$revision['revision']
            || ($receipt['recorded_at']??'')!==str_replace(' ','T',$revision['created_at']).'Z' || ($receipt['origin']??'')!=='android_intake_v1')
            throw new RegistrationIntakePersistenceException('INTAKE_SERVER_CONSENT_REQUIRED',403);
    }
    public function authorizeContent(string $hash):void
    {
        $g=json_decode(file_get_contents(RegistrationIntakeCScope::root().'/grants.json'),true,16,JSON_THROW_ON_ERROR);
        if(!in_array($hash,$g['synthetic_hashes'],true))throw new RegistrationIntakePersistenceException('INTAKE_SYNTHETIC_ONLY',403);
    }
    public function scratchDirectory():string{return RegistrationIntakeCScope::root().DIRECTORY_SEPARATOR.'scratch';}
    public function preserveSyntheticText(string $operation,string $hash,string $text):void
    {
        $this->authorizeContent($hash);
        if(preg_match('/^[1-9][0-9]*$/D',$operation)!==1)throw new RuntimeException('C_ARCHIVE_REFUSED');
        $f=fopen(RegistrationIntakeCScope::root().'/raw/operation-'.$operation.'.json','x+b');
        if(!$f)throw new RuntimeException('C_ARCHIVE_REFUSED');
        try{ $bytes=json_encode(['evidence_sha256'=>$hash,'engine_stdout'=>$text,'synthetic_only'=>true],JSON_THROW_ON_ERROR);if(fwrite($f,$bytes)!==strlen($bytes) || !fflush($f))throw new RuntimeException('C_ARCHIVE_FAILED'); }finally{fclose($f);}
    }
}
final class CFixture
{
    public static function codec():RegistrationIntakePersistenceData
    {return new RegistrationIntakePersistenceData(['field_version'=>'synthetic-field-v1','profile_version'=>'synthetic-profile-v1','parser_version'=>RegistrationIntakeOcrParser::VERSION,
        'upload_notice'=>['version'=>'synthetic-upload-not-approved','sha256'=>str_repeat('a',64)],'submission_notice'=>['version'=>'synthetic-submit-not-approved','sha256'=>str_repeat('b',64)],
        'profiles'=>['synthetic-national-front'=>['id_type'=>'national_id','sides'=>['front']],'synthetic-driver-front'=>['id_type'=>'drivers_license','sides'=>['front']],
            'synthetic-postal-provisional'=>['id_type'=>'postal_id','sides'=>['front']]]]);}
    public static function scope(int $owner):array
    {if($owner<1 || $owner>24)throw new RuntimeException('C_FIXTURE_OWNER_REQUIRED');return ['session_hash'=>hash('sha256','C-SYNTHETIC-'.$owner)];}
}
final class CUncertainPDO extends PDO
{
    private int $commits=0;
    public function commit():bool{$ok=parent::commit();return ++$this->commits===3?false:$ok;}
}
/** Faults are confined to this private loopback fixture, not runtime feature flags. */
final class CCheckingEngine implements RegistrationIntakeOcrEngine
{
    public function __construct(private PDO $db,private CSyntheticGate $gate,private array $scope,private stdClass $request,private string $mode){}
    public function extract(string $image,float $deadline):string
    {
        if($this->db->inTransaction())throw new RuntimeException('C_LOCK_HELD');
        $other=RegistrationIntakeCScope::connect();$other->exec('SET SESSION innodb_lock_wait_timeout=1');
        $repo=new RegistrationIntakeRepository($other,CFixture::codec());
        $repo->transaction(fn()=>$repo->owned($this->scope,$this->request->intake_id)); // Actual second-connection lock acquisition.
        $observed=['locks_released'=>true,'mode'=>$this->mode,'real_engine'=>!in_array($this->mode,['timeout','engine-error'],true)];
        file_put_contents(RegistrationIntakeCScope::root().'/engine-observations.jsonl',json_encode($observed)."\n",FILE_APPEND);
        if($this->mode==='timeout')throw new OCRRuntimeException('timeout');
        if($this->mode==='engine-error')throw new OCRRuntimeException('process_failed');
        if($this->mode==='busy') {
            $different=clone $this->request;$different->request_id=bin2hex(random_bytes(16));
            try{(new RegistrationIntakeOcr($other,CFixture::codec(),$this->gate,$this))->extract($this->scope,$different);throw new RuntimeException('C_BUSY_ACCEPTED');}
            catch(RegistrationIntakePersistenceException $e){if($e->reason!=='INTAKE_OPERATION_NOT_RETRYABLE')throw $e;}
        }
        if($this->mode==='revoke')$this->gate->ocrAllowed=false;
        if($this->mode==='stale')$repo->transaction(fn()=>$repo->appendRevision($this->scope,$this->request->intake_id,1,'synthetic-national-front','national_id',RegistrationIntakeA2Fixture::notice()));
        if($this->mode==='expire')$other->exec("UPDATE registration_intake_operations SET lease_expires_at=UTC_TIMESTAMP(6)-INTERVAL 1 SECOND WHERE status='running' AND action='ocr'");
        if($this->mode==='tamper') {
            $q=$other->prepare('SELECT storage_reference FROM registration_intake_evidence WHERE public_id=?');$q->execute([$this->request->evidence_id]);
            $r=IdentityUploadService::resolve($q->fetchColumn(),'id_verify');file_put_contents($r['path'],file_get_contents(RegistrationIntakeCScope::root().'/fixtures/driver.png'));
        }
        return (new RegistrationIntakeTesseractEngine('C:/Program Files/Tesseract-OCR/tesseract.exe'))->extract($image,$deadline);
    }
}
