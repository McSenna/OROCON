<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(2);
require_once __DIR__.'/../integration/Profile.php';
require_once __DIR__.'/../integration/Authorization.php';
require_once __DIR__.'/../services/kyc/RegistrationSyntheticRuntime.php';

// Actual composition/codec/filesystem; only PDO SELECT results are doubled.
// No PDO constructor, native driver, SQL execution, provider call or real ID.
final class NativeContextStatement extends PDOStatement {
    private array $rows;
    public function __construct(private readonly array $fixture){$this->rows=$fixture;}
    public function execute(?array $params=null):bool{$this->rows=$this->fixture;return true;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return array_shift($this->rows)??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetchColumn(int $column=0):mixed{$r=array_shift($this->rows);return $r===null?false:array_values($r)[$column];}
}
final class NativeContextPdo extends PDO {
    public int $selects=0;
    public string $fault='';
    public function __construct(private readonly array $configuration,private readonly array $evidence,private readonly string $intake){}
    public function getAttribute(int $attribute):mixed{return match($attribute){PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,default=>throw new LogicException('UNEXPECTED_ATTRIBUTE')};}
    public function query(string $sql,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        $this->selects++;
        if(str_starts_with($sql,'SELECT DATABASE()')){
            $c=$this->configuration;
            return new NativeContextStatement([['db'=>$c['db_name'],'port'=>$this->fault==='main'?3306:$c['db_port'],'datadir'=>$c['private_datadir'],'account'=>$c['db_user'].'@127.0.0.1','fk'=>1,'ck'=>1,'mode'=>'STRICT_ALL_TABLES']]);
        }
        if(str_starts_with($sql,'SELECT COUNT(*) FROM users WHERE'))return new NativeContextStatement([[$this->fault==='real_account'?1:0]]);
        throw new LogicException('UNEXPECTED_QUERY');
    }
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        $this->selects++;
        if(str_starts_with($sql,'SELECT i.public_id,u.email,e.*'))return new NativeContextStatement([$this->evidence+['email'=>'context-fixture@fixture.invalid']]);
        if($sql==='SELECT public_id,current_revision FROM registration_intakes WHERE user_id=?')return new NativeContextStatement([['public_id'=>$this->intake,'current_revision'=>1]]);
        throw new LogicException('UNEXPECTED_PREPARE');
    }
}
$checks=0;$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException('CONTEXT_TEST_FAILED: '.$label);$checks++;};
$deny=static function(callable $work,string $label)use($check):void{try{$work();}catch(Throwable){$check(true,$label);return;}$check(false,$label);};
$names=['OROCONNECT_UNIFIED_CONFIG','OROCONNECT_TEST_UPLOAD_ROOT','OROCONNECT_LINUX_ACCEPTANCE_PROFILE','OROCONNECT_ENV'];$previous=[];foreach($names as $n){$previous[$n]=getenv($n);putenv($n);}
$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-unified-context-'.bin2hex(random_bytes(8));
if(!mkdir($root,0700))throw new RuntimeException('EXCLUSIVE_FIXTURE_REQUIRED');
$created=[];$make=static function(string $path,string $body)use(&$created):void{
    $f=fopen($path,'xb');if(!$f)throw new RuntimeException('EXCLUSIVE_FIXTURE_REQUIRED');$created[]=$path;
    try{if(fwrite($f,$body)!==strlen($body)||!fflush($f))throw new RuntimeException('FIXTURE_WRITE_FAILED');}finally{fclose($f);}
};
$directories=[];
try {
    foreach(['data','fixtures','private-images','private-images/id_verify']as $part){$p=$root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$part);if(!mkdir($p,0700))throw new RuntimeException('FIXTURE_DIRECTORY_FAILED');$directories[]=$p;}
    $image=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aRZsAAAAASUVORK5CYII=',true);
    $intake=str_repeat('1',32);$evidenceId=str_repeat('2',32);$reference='uploads/id_verify/'.bin2hex(random_bytes(32)).'.png';
    $binding=['intake_id'=>$intake,'revision'=>1,'side'=>'front'];$key=random_bytes(32);$cipher=new IdentityEvidenceCipher($key,'fictional-native-key');
    $marker=$root.'/private-images/.htaccess';$make($marker,"Require all denied\nOptions -Indexes -ExecCGI\n");
    $imagePath=$root.'/private-images/id_verify/'.basename($reference);$make($imagePath,$cipher->seal($image,$reference,$binding));
    $manifest=json_encode(['national'=>['sha256'=>hash('sha256',$image)]],JSON_THROW_ON_ERROR);$make($root.'/fixtures/manifest.json',$manifest);
    $make($root.'/identity.key',$key);$make($root.'/metadata.key',random_bytes(32));
    $c=['environment'=>'isolated-development','production_enabled'=>false,'provider_dispatch_enabled'=>false,'mail_transport'=>'fake',
        'db_host'=>'127.0.0.1','db_port'=>33965,'db_name'=>'oroconnect_defense2_unified_'.str_repeat('a',16),'db_user'=>'oc_unified_'.str_repeat('a',8),
        'db_password'=>str_repeat('SYNTHETIC',4),'private_root'=>$root,'private_datadir'=>$root.'/data','review_key'=>str_repeat('b',64),
        'identity_key_file'=>$root.'/identity.key','identity_key_id'=>'fictional-native-key','kyc_metadata_key_file'=>$root.'/metadata.key','kyc_metadata_key_id'=>'fictional-metadata-key',
        'synthetic_approval'=>['enabled'=>true,'fixture_manifest_sha256'=>hash('sha256',$manifest)]];
    $make($root.'/configuration.json',json_encode($c,JSON_THROW_ON_ERROR));putenv('OROCONNECT_UNIFIED_CONFIG='.$root.'/configuration.json');putenv('OROCONNECT_ENV=testing');
    $e=['public_id'=>$evidenceId,'storage_reference'=>$reference,'content_sha256'=>hash('sha256',$image,true),'mime'=>'image/png','byte_count'=>strlen($image),'retention_state'=>'retained'];
    $db=new NativeContextPdo($c,$e,$intake);Module01AProfile::verify($db);
    $check(!defined('OROCONNECT_UNIFIED_ACTIVE'),'CLI does not inherit HTTP process constant');
    $expected=realpath($root.'/private-images');$check(oroconnect_uploads_root()!==$expected,'pre-fix resolver selects wrong root');
    $dispatcher=RegistrationSyntheticRuntime::dispatcher($db,$c);$factory=(new ReflectionProperty($dispatcher,'factory'))->getValue($dispatcher);
    $before=null;try{$factory(4);}catch(Throwable $problem){$before=$problem;}
    $check($before instanceof Throwable,'actual old factory fails before attempt creation');
    $check(!$before instanceof RegistrationKycException&&!$before instanceof RegistrationIntakePersistenceException,'old error maps to NATIVE_OPERATION_UNCONFIRMED');
    $check($before instanceof IdentityUploadException||$before instanceof RuntimeException,'failure is private evidence resolution');
    $beforeClass=get_class($before);
    if(($argv[1]??'')==='--diagnose-baseline'){
        // Temporary, test-process-only comparison; does not patch any application.
        define('OROCONNECT_UNIFIED_ACTIVE',true);
    }else{
        $source=file_get_contents(__DIR__.'/../../tools/registration-native.php');
        $start=strpos($source,'    // Native private-storage context: after DB and fictional-account admission.');
        $end=strpos($source,'    // End native private-storage context.');
        $check($start!==false&&$end!==false&&$end>$start,'reviewed bootstrap present in real CLI');
        $check(strpos($source,'$db=Module01AProfile::db()')<$start&&strpos($source,'NATIVE_FICTIONAL_ACCOUNTS_REQUIRED')<$start,'context follows live DB and fictional-account admission');
        $check($end<strpos($source,"if(\$mode==='counts')")&&$end<strpos($source,'$dispatcher=RegistrationSyntheticRuntime::dispatcher'),'context covers all later evidence operations');
        eval(substr($source,$start,$end-$start)); // Actual closed harness block.
    }
    $check(OROCONNECT_UNIFIED_ACTIVE===true,'existing unified context admitted');
    $check(oroconnect_uploads_root()===$expected,'same private root as HTTP upload');
    $parts=$factory(4);
    $check($parts['synthetic_only']===true,'actual synthetic factory now constructs');
    $check($parts['service'] instanceof RegistrationKycService&&$parts['assessment'] instanceof ApprovalAssessmentAdapter,'existing KYC components retained');
    $check(IdentityUploadService::verifiedEvidence($e,$binding,$cipher)===$image,'real encrypted evidence decrypts with original binding');
    foreach(['intake_id'=>str_repeat('9',32),'revision'=>2,'side'=>'back']as $k=>$v){$wrong=$binding;$wrong[$k]=$v;$deny(fn()=>IdentityUploadService::verifiedEvidence($e,$wrong,$cipher),'wrong evidence binding rejected');}
    $deny(fn()=>IdentityUploadService::verifiedEvidence($e,$binding,null),'unified encryption required');
    $bad=$e;$bad['content_sha256']=str_repeat("\0",32);$deny(fn()=>IdentityUploadService::verifiedEvidence($bad,$binding,$cipher),'plaintext digest mismatch rejected');
    $bad=$e;$bad['storage_reference']='uploads/id_verify/../../outside.png';$deny(fn()=>IdentityUploadService::verifiedEvidence($bad,$binding,$cipher),'traversal rejected');
    putenv('OROCONNECT_TEST_UPLOAD_ROOT=SHOULD_NOT_BE_USED');$check(oroconnect_uploads_root()===$expected,'legacy override cannot replace unified private root');putenv('OROCONNECT_TEST_UPLOAD_ROOT');
    $db->fault='main';$deny(fn()=>Module01AProfile::verify($db),'main port identity rejected');$db->fault='';
    $db->fault='real_account';$deny(fn()=>$factory(4),'nonfictional account composition rejected');$db->fault='';
    foreach(RegistrationKycService::PURPOSES as $p)$check(isset($parts['notices'][$p]),'separate KYC consent purpose retained');
    echo json_encode(['status'=>'PASS','checks'=>$checks,'pre_fix_error_class'=>$beforeClass,'old_factory_failure_reproduced'=>true,'corrected_factory_constructed'=>true,'real_encrypted_private_read'=>true,'native_database_connections'=>0,'provider_calls'=>0,'account_activation'=>false],JSON_THROW_ON_ERROR).PHP_EOL;
}finally{
    foreach(array_reverse($created)as $p)if(is_file($p)&&!is_link($p))unlink($p);
    foreach(array_reverse($directories)as $p)rmdir($p);rmdir($root);
    foreach($previous as $n=>$v)putenv($v===false?$n:$n.'='.$v);
}
