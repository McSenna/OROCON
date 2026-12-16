<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[])exit(2);
require_once __DIR__.'/RegistrationIntakeB2Fixture.php';
require_once __DIR__.'/RegistrationInertMutex.php';

/** No driver/no SQL/no connection. Reaches public service guards, not private reflection. */
final class B2BoundaryPDO extends PDO
{
    use RegistrationInertMutex;
    public int $begins=0;
    public function __construct() {}
    public function getAttribute(int $attribute): mixed
    { return match($attribute){PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_PERSISTENT=>false,default=>throw new LogicException('UNEXPECTED_ATTRIBUTE')}; }
    public function inTransaction():bool { return false; }
    public function beginTransaction():bool { $this->begins++;return false; }
}
final class B2BoundaryGate implements RegistrationIntakeEvidenceAuthorization
{
    public function assertBoundary(PDO $db):void { if(PDO::getAvailableDrivers()!==[])throw new RuntimeException('NO_NATIVE_DRIVERS_REQUIRED'); }
    public function authorize(PDO $db,array $scope,array $case,array $revision,string $operation):void { throw new LogicException('NO_SQL_EXPECTED'); }
    public function authorizeContent(string $sha256):void { throw new LogicException('NO_CONTENT_EXPECTED'); }
}
$db=new B2BoundaryPDO();$codec=RegistrationIntakeB2Fixture::codec();$repo=new RegistrationIntakeRepository($db,$codec);
$service=new RegistrationIntakeEvidenceService($db,$codec);
$checks=0;$failed=[];
$check=function(bool $ok,string $label)use(&$checks,&$failed):void{$checks++;if(!$ok)$failed[]=$label;};
$reject=function(callable $fn,string $code,int $status,string $label)use($check):void {
    try{$fn();$check(false,$label);}catch(RegistrationIntakePersistenceException $e){$check($e->reason===$code && $e->httpStatus===$status,$label);$check($e->getMessage()===$code,'safe fixed code '.$label);}catch(Throwable){$check(false,$label);}
};
$reject(fn()=>$service->upload([],[],[],[]),'INTAKE_EVIDENCE_DISABLED',503,'default deny upload before SQL');
$reject(fn()=>$service->read([],str_repeat('a',32),1,str_repeat('b',32)),'INTAKE_EVIDENCE_DISABLED',503,'default deny read before SQL');
$check($db->begins===0,'disabled integration never starts a transaction');

$root=__DIR__.'/../../.codex-tmp/module01a-b2-20261129-r1/boundary-'.bin2hex(random_bytes(8));
if(!mkdir($root,0700))throw new RuntimeException('BOUNDARY_FIXTURE_REQUIRED');
mkdir($root.'/http',0700);mkdir($root.'/images',0700);
$previous=getenv('OROCONNECT_TEST_UPLOAD_ROOT');$previousEnv=getenv('OROCONNECT_ENV');$previousDocument=$_SERVER['DOCUMENT_ROOT']??null;
putenv('OROCONNECT_ENV=b2-synthetic-test');putenv('OROCONNECT_TEST_UPLOAD_ROOT='.realpath($root.'/images'));$_SERVER['DOCUMENT_ROOT']=realpath($root.'/http');
$service=new RegistrationIntakeEvidenceService($db,$codec,new B2BoundaryGate());
$good=['intake_id'=>str_repeat('a',32),'request_id'=>str_repeat('b',32),'revision'=>'1','side'=>'front','capture_source'=>'camera'];
$files=['image'=>['name'=>'synthetic.png','tmp_name'=>'not-an-upload','error'=>0,'size'=>1,'type'=>'image/png']];
$server=['CONTENT_LENGTH'=>'1000'];
try {
    foreach(['intake_id','request_id','revision','side','capture_source'] as $field) {
        foreach([null,false,true,[],(object)[],1,1.5] as $bad) {
            $input=array_replace($good,[$field=>$bad]);
            $reject(fn()=>$service->upload([],$input,$files,$server),'INTAKE_UPLOAD_FIELDS_INVALID',422,'typed '.$field.' '.get_debug_type($bad));
        }
    }
    foreach(['owner_id','user_id','verification_status','approved','consent','ocr_confidence','storage_reference','evidence_id','id_type','selfie_image','image_quality','quality_score','quality_calibrated'] as $key) {
        $input=$good+[$key=>'SENSITIVE-SYNTHETIC-NOT-LOGGED'];
        $reject(fn()=>$service->upload([],$input,$files,$server),'INTAKE_UPLOAD_FIELDS_INVALID',422,'closed fields '.$key);
    }
    foreach(['','0','01','11','1.0','1e0','-1',' 1','1 ','999999999999999999999'] as $bad) {
        $input=array_replace($good,['revision'=>$bad]);
        $reject(fn()=>$service->upload([],$input,$files,$server),'INTAKE_UPLOAD_FIELDS_INVALID',422,'bounded revision token');
    }
    foreach([null,0,[],false,'','-1','0','1e5','10000000000'] as $bad) {
        $reject(fn()=>$service->upload([],$good,$files,['CONTENT_LENGTH'=>$bad]),'INTAKE_UPLOAD_LENGTH_REQUIRED',400,'length strict type/token');
    }
    $reject(fn()=>$service->upload([],$good,$files,['CONTENT_LENGTH'=>'8388609']),'INTAKE_UPLOAD_TOO_LARGE',413,'request upper bound');
    foreach([[],['wrong'=>$files['image']],['image'=>false],['image'=>$files['image'],'extra'=>$files['image']]] as $bad) {
        $reject(fn()=>$service->upload([],$good,$bad,$server),'INTAKE_IMAGE_REQUIRED',422,'one image only');
    }
    foreach(['error'=>'0','size'=>'1','type'=>null,'unexpected'=>'ignored?'] as $key=>$bad) {
        $input=['image'=>array_replace($files['image'],[$key=>$bad])];
        $reject(fn()=>$service->upload([],$good,$input,$server),'INTAKE_IMAGE_INVALID',422,'typed file envelope '.$key);
    }
    $check($db->begins===0,'all invalid input rejected before transaction');
    $reject(fn()=>$service->upload([],array_replace($good,['capture_source'=>'unverified']),$files,$server),'INTAKE_UPLOAD_FIELDS_INVALID',422,'only server may normalize absent capture source');
    foreach(['1','10'] as $revision)foreach(['camera','gallery'] as $source) {
        $input=array_replace($good,['revision'=>$revision,'capture_source'=>$source]);
        $reject(fn()=>$service->upload([],$input,$files,$server),'INTAKE_TRANSACTION_UNAVAILABLE',503,'valid DTO reaches transaction gate only');
    }
    $input=$good;unset($input['capture_source']);
    $reject(fn()=>$service->upload([],$input,$files,$server),'INTAKE_TRANSACTION_UNAVAILABLE',503,'absent source is unverified');
    $check($db->begins===5,'only five valid shapes reached inert transaction gate');
    putenv('OROCONNECT_TEST_UPLOAD_ROOT='.realpath(__DIR__.'/../uploads'));
    $reject(fn()=>$service->upload([],$good,$files,$server),'INTAKE_PRIVATE_STORAGE_REQUIRED',503,'legacy web-root storage fallback denied');
} finally {
    putenv($previous===false?'OROCONNECT_TEST_UPLOAD_ROOT':'OROCONNECT_TEST_UPLOAD_ROOT='.$previous);
    putenv($previousEnv===false?'OROCONNECT_ENV':'OROCONNECT_ENV='.$previousEnv);
    if($previousDocument===null)unset($_SERVER['DOCUMENT_ROOT']);else $_SERVER['DOCUMENT_ROOT']=$previousDocument;
    // Exact three operation-owned empty directories only; no recursive cleanup.
    rmdir($root.'/http');rmdir($root.'/images');rmdir($root);
}
echo json_encode(['suite'=>'B2 public boundary database-free','checks'=>$checks,'failures'=>$failed,'connections'=>0],JSON_THROW_ON_ERROR).PHP_EOL;
exit($failed===[]?0:1);
