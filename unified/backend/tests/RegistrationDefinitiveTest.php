<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(2);
require_once __DIR__.'/../services/RegistrationTransaction.php';
require_once __DIR__.'/../services/RegistrationRetention.php';
require_once __DIR__.'/../services/kyc/RegistrationRuntimeConfiguration.php';
require_once __DIR__.'/../services/kyc/RegistrationAuthorityExchange.php';
$n=0;$check=function(bool $v)use(&$n){$n++;if(!$v)throw new RuntimeException('DEFINITIVE_SYNTHETIC_ASSERTION');};
$deny=function(callable $f)use($check){try{$f();$check(false);}catch(RuntimeException $e){if($e->getMessage()==='DEFINITIVE_SYNTHETIC_ASSERTION')throw $e;$check(true);}};
// Inert PDO transport: tests protocol order, not native MariaDB concurrency.
class RegistrationMutexStatement extends PDOStatement {
    public function __construct(private readonly mixed $value){}public function execute(?array $params=null):bool{return true;}
    public function fetchColumn(int $column=0):mixed{return $this->value;}
}
class RegistrationMutexPDO extends PDO {
    public array $events=[];public bool $tx=false;public bool $busy=false;public bool $persistent=false;
    public function __construct(){}
    public function getAttribute(int $a):mixed{return $a===PDO::ATTR_DRIVER_NAME?'mysql':($a===PDO::ATTR_ERRMODE?PDO::ERRMODE_EXCEPTION:($a===PDO::ATTR_PERSISTENT?$this->persistent:false));}
    public function inTransaction():bool{return $this->tx;}
    public function query(string $sql,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$this->events[]=$sql;return new RegistrationMutexStatement('oroconnect_inert_fixture');}
    public function prepare(string $query,array $options=[]):PDOStatement|false{$this->events[]=$query;return new RegistrationMutexStatement(str_contains($query,'GET_LOCK')&&$this->busy?'0':'1');}
}
$db=new RegistrationMutexPDO();RegistrationTransaction::guard($db,function()use($db,$check){RegistrationTransaction::guard($db,fn()=>$check(true));});
$check(count(array_filter($db->events,fn($s)=>str_contains($s,'GET_LOCK')))==1);
$check(str_contains(end($db->events),'RELEASE_LOCK'));
$db=new RegistrationMutexPDO();$db->busy=true;$deny(fn()=>RegistrationTransaction::guard($db,fn()=>$check(false)));$check(!array_filter($db->events,fn($s)=>str_contains($s,'RELEASE')));
$db=new RegistrationMutexPDO();$db->tx=true;$deny(fn()=>RegistrationTransaction::enter($db));$check($db->events===[]);
$db=new RegistrationMutexPDO();$db->persistent=true;$deny(fn()=>RegistrationTransaction::enter($db));$check($db->events===[]);
$db=new RegistrationMutexPDO();$deny(fn()=>RegistrationTransaction::guard($db,static function(){throw new RuntimeException('FICTIONAL_WORK_FAILURE');}));$check(str_contains(end($db->events),'RELEASE_LOCK'));
$db=new RegistrationMutexPDO();$deny(fn()=>RegistrationTransaction::guard($db,static function()use($db){$db->tx=true;}));$deny(fn()=>RegistrationTransaction::enter($db));
// Explicit test durations only; never approved policy recommendations.
$p=['version'=>'fictional-v1','execution_authorized'=>true,'categories'=>['source_images'=>['duration_seconds'=>60]]];
$check(RegistrationRetention::due($p,'source_images',100,160));$check(!RegistrationRetention::due($p,'source_images',100,159));
$deny(fn()=>RegistrationRetention::due(array_replace($p,['execution_authorized'=>false]),'source_images',100,200));
$deny(fn()=>RegistrationRetention::due($p,'backup',100,200));
$deny(fn()=>RegistrationRetention::due($p,'source_images',200,100));
// Fictitious private layout/artifact authority and release manifest. No process
// dispatch flag, DB, provider, mailbox or actual release approval is supplied.
$tmp=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-unified-policy-test-'.bin2hex(random_bytes(6));mkdir($tmp,0700);mkdir($tmp.'/data',0700);
$files=[];
try{
    $c=['environment'=>'official-release','production_enabled'=>true,'provider_dispatch_enabled'=>true,'mail_transport'=>'smtp',
        'db_host'=>'127.0.0.1','db_port'=>33965,'db_name'=>'oroconnect_fictional_release','db_user'=>'oc_fictional','db_password'=>str_repeat('fictional-',4),
        'private_root'=>realpath($tmp),'private_datadir'=>realpath($tmp.'/data'),'registration_artifacts'=>[]];
    $pins=[];foreach(RegistrationRuntimeConfiguration::ARTIFACTS as $a){$pins[$a]=str_repeat('a',64);$c['registration_artifacts'][$a]=['sha256'=>$pins[$a]];}
    $b=[];foreach(['db_host','db_port','db_name','db_user','private_datadir','private_root']as $key)$b[$key]=$c[$key];
    $gates=['genuine_document_acceptance','genuine_otp_acceptance','genuine_kyc_calibration','genuine_automatic_approval','physical_android_acceptance','native_database_acceptance','security_review','retention_acceptance'];
    $r=['version'=>'fictional-v1','approved_by'=>'FICTIONAL TEST AUTHORITY','approval_reference'=>'NOT A REAL APPROVAL','institution_reference'=>'FICTIONAL','privacy_reference'=>'FICTIONAL',
        'application_id'=>'com.oroconnect.mobile','public_registration_authorized'=>true,'issued_at'=>100,'expires_at'=>200,'accepted'=>array_fill_keys($gates,true),
        'acceptance_sha256'=>str_repeat('b',64),'source_manifest_sha256'=>str_repeat('c',64),'signer_sha256'=>'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b','artifact_sha256'=>$pins,'database_binding_sha256'=>hash('sha256',RegistrationIntakePersistenceData::json($b))];
    RegistrationReleaseAdmission::validate($c,$r,150);$check(true);
    foreach($gates as $gate){$bad=$r;$bad['accepted'][$gate]=false;$deny(fn()=>RegistrationReleaseAdmission::validate($c,$bad,150));}
    $deny(fn()=>RegistrationReleaseAdmission::validate($c,$r,200));
    $deny(fn()=>RegistrationReleaseAdmission::validate(array_replace($c,['db_name'=>'other']),$r,150));
    $deny(fn()=>RegistrationReleaseAdmission::validate(array_replace($c,['production_enabled'=>false]),$r,150));
    $source=['transport'=>'private-inbox-v1','automated_processor_authorized'=>true,'approval_reference'=>'FICTIONAL ONLY','request_ttl_seconds'=>60,'expires_at'=>200,'version'=>'fixture-v1','issuers'=>[]];
    $context=['intake_id'=>str_repeat('a',32),'user_id'=>1,'revision'=>1,'id_type'=>'national_id','profile_id'=>'fixture','id_evidence_id'=>str_repeat('b',32),'id_evidence_sha256'=>str_repeat('c',64)];
    $exchange=new RegistrationAuthorityExchange($tmp,$source,str_repeat('d',64));$request=$exchange->request($context,100);$files[]= $tmp.'/'.$request['request_sha256'].'.request.json';
    $check($request===$exchange->request($context,101));$check(!isset($request['document_authenticity_passed']));
    $deny(fn()=>$exchange->request($context,160));
    $deny(fn()=>(new RegistrationAuthorityExchange($tmp,array_replace($source,['automated_processor_authorized'=>false]),str_repeat('d',64)))->request($context,101));
    $deny(fn()=>$exchange->resolve($context,101)); // No issuer result: never invent success.
    $key=random_bytes(32);$keyFile=$tmp.'/issuer.key';file_put_contents($keyFile,$key);chmod($keyFile,0600);$files[]=$keyFile;
    $source['issuers']['fictional-processor']=['approved'=>true,'verification_key_file'=>$keyFile,'approval_sha256'=>str_repeat('e',64)];
    $exchange=new RegistrationAuthorityExchange($tmp,$source,str_repeat('d',64));
    $payload=$context+['synthetic_only'=>false,'verified_at'=>100,'expires_at'=>150,'eligibility_version'=>'fixture-v1','request_sha256'=>$request['request_sha256'],
        'request_nonce'=>$request['nonce'],'document_authenticity_passed'=>false,'eligibility_policy_passed'=>false,'fraud_review_clear'=>false,'duplicate_account_clear'=>false];
    $payload+=['source_approval_sha256'=>str_repeat('e',64),'policy_sha256'=>str_repeat('d',64)];
    $resultFile=$tmp.'/'.$context['intake_id'].'.json';$files[]=$resultFile;
    $write=function(array $p)use($resultFile,$key):void{$raw=json_encode($p,JSON_THROW_ON_ERROR);file_put_contents($resultFile,json_encode(['issuer'=>'fictional-processor','payload'=>$raw,'hmac_sha256'=>hash_hmac('sha256',$raw,$key)],JSON_THROW_ON_ERROR));chmod($resultFile,0600);};
    $write($payload);$facts=$exchange->resolve($context,101);$check($facts['document_authenticity_passed']===false&&$facts['duplicate_account_clear']===false);
    foreach(['request_nonce'=>str_repeat('0',32),'revision'=>2,'expires_at'=>101,'duplicate_account_clear'=>'true',
        'verified_at'=>99,'source_approval_sha256'=>str_repeat('0',64),'policy_sha256'=>str_repeat('0',64),'approved'=>true]as $field=>$bad){$write(array_replace($payload,[$field=>$bad]));$deny(fn()=>$exchange->resolve($context,101));}
    $write(array_replace($payload,['expires_at'=>161]));$deny(fn()=>$exchange->resolve($context,101)); // Beyond the actual request expiry.
    $write($payload);$envelope=file_get_contents($resultFile);file_put_contents($resultFile,'{"issuer":"wrong",'.substr($envelope,1));$deny(fn()=>$exchange->resolve($context,101));
    $write($payload);file_put_contents($keyFile,random_bytes(32));$deny(fn()=>$exchange->resolve($context,101));
}finally{foreach($files as $f)if(is_file($f))unlink($f);rmdir($tmp.'/data');rmdir($tmp);}
echo json_encode(['status'=>'PASS','checks'=>$n,'database_connections'=>0,'native_mariadb_concurrency'=>'NOT TESTED','provider_calls'=>0,'real_policy_approvals'=>0]),PHP_EOL;
