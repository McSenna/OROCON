<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[])exit(2);
require_once __DIR__.'/RegistrationIntakeA2Fixture.php';
require_once __DIR__.'/RegistrationInertMutex.php';
$checks=0;$failed=0;
$check=static function(bool $ok,string $label)use(&$checks,&$failed):void{++$checks;if(!$ok){++$failed;echo 'FAIL '.$label."\n";}};
$deny=static function(callable $f)use($check):void{try{$f();$check(false,'reject untrusted metadata');}catch(InvalidArgumentException $e){$check($e->getMessage()==='INTAKE_METADATA_INVALID','safe metadata error');}};
$codec=RegistrationIntakeA2Fixture::codec();$eid=str_repeat('a',32);$value=RegistrationIntakeA2Fixture::extraction($eid);
$check($codec->extraction($value,$eid,'front','national_id')===$value,'typed OCR provenance only, no OCR process');
foreach(['confidence','verification_status','biometric_status','liveness_passed','raw_text','password'] as $key){$bad=$value;$bad[$key]='secret-not-returned';$deny(fn()=>$codec->extraction($bad,$eid,'front','national_id'));}
foreach(['outcome'=>'verified','recognized_type'=>'postal_id','processing_ms'=>25001,'completeness_label'=>'99%'] as $key=>$invalid){$bad=$value;$bad[$key]=$invalid;$deny(fn()=>$codec->extraction($bad,$eid,'front','national_id'));}
foreach(['value'=>null,'quality'=>'verified'] as $key=>$invalid){$bad=$value;$bad['fields']['first_name'][$key]=$invalid;$deny(fn()=>$codec->extraction($bad,$eid,'front','national_id'));}
foreach(['111122223333','OOOO222233334444'] as $number){$bad=$value;$bad['fields']['id_number']=['value'=>$number,'quality'=>'observed','source'=>['evidence_id'=>$eid,'side'=>'front','label'=>'PCN','line'=>2]];$deny(fn()=>$codec->extraction($bad,$eid,'front','national_id'));}
foreach(['evidence_id'=>str_repeat('b',32),'side'=>'back','line'=>-1] as $key=>$invalid){$bad=$value;$bad['fields']['first_name']['source'][$key]=$invalid;$deny(fn()=>$codec->extraction($bad,$eid,'front','national_id'));}
foreach(['credentials'=>'forged','value'=>'extra'] as $key=>$v){$bad=$value;$bad['fields']['first_name']['source'][$key]=$v;$deny(fn()=>$codec->extraction($bad,$eid,'front','national_id'));}
foreach(['byte_count'=>4000001,'mime'=>'application/php','storage_reference'=>'/etc/passwd','declared_capture_source'=>'verified_live','side'=>'selfie'] as $key=>$invalid){$bad=RegistrationIntakeA2Fixture::evidence();$bad[$key]=$invalid;$deny(fn()=>RegistrationIntakePersistenceData::evidence($bad));}
$bad=RegistrationIntakeA2Fixture::notice();$bad->recorded_at='2099-01-01';$deny(fn()=>$codec->checkNotice($bad,'upload_ocr'));
$receipt=json_decode($codec->receipt('upload_ocr',2,'2026-11-29 01:02:03.123456'),true,16,JSON_THROW_ON_ERROR);
$check($receipt['revision']===2 && $receipt['recorded_at']==='2026-11-29T01:02:03.123456Z','deterministic explicit server-clock receipt');
$deny(fn()=>RegistrationIntakePersistenceData::json(['oversize'=>str_repeat('x',60001)]));

// Commit acknowledgement loss is not a confirmed rollback or retry permission.
final class A2AckPdo extends PDO {
    use RegistrationInertMutex;
    public bool $active=false;public bool $rollbackBroken=false;public bool $commitCalled=false;
    public function __construct(){}
    public function getAttribute(int $attribute):mixed{return match($attribute){PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,default=>null};}
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool{$this->active=true;return true;}
    public function commit():bool{$this->active=false;$this->commitCalled=true;throw new PDOException('Private diagnostic not to expose');}
    public function rollBack():bool{if($this->rollbackBroken)throw new PDOException('Private rollback diagnostic');$this->active=false;return true;}
}
$db=new A2AckPdo();$repo=new RegistrationIntakeRepository($db,$codec);
try{$repo->transaction(fn()=>1);$check(false,'uncertain commit refused');}catch(RegistrationIntakePersistenceException $e){$check($e->reason==='RECONCILIATION_REQUIRED' && $e->httpStatus===503 && $db->commitCalled && !$db->active,'lost commit acknowledgement fails closed without secret or retry');}
$db=new A2AckPdo();$db->rollbackBroken=true;$repo=new RegistrationIntakeRepository($db,$codec);
try{$repo->transaction(static function(){throw new RuntimeException('synthetic');});$check(false,'uncertain rollback refused');}catch(RegistrationIntakePersistenceException $e){$check($e->reason==='RECONCILIATION_REQUIRED' && !$db->commitCalled,'failed rollback requires reconciliation');}
echo "$checks A2 database-free metadata/acknowledgement checks; $failed failures.\n";exit($failed?1:0);
