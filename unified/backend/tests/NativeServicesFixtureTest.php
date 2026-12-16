<?php
declare(strict_types=1);
/** Execute the actual native services fixture against SQLite memory.
 * Only metadata admission and explicit MySQL migration dialect are adapted.
 * This is not native MariaDB/HTTP acceptance and uses no private credentials. */
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==['sqlite'])exit(2);
require_once __DIR__.'/../migrations/UnifiedDocumentSchema.php';
require_once __DIR__.'/../migrations/UnifiedServicePolicySchema.php';
final class NativeServicesMemoryPdo extends PDO {
    public array $dialects=[];
    public string $lastKind='NONE';
    public function __construct(private bool $legacyProjection=false){parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        foreach([UnifiedDocumentSchema::class,UnifiedServicePolicySchema::class]as $class){
            foreach($class::statements('mysql')as $i=>$sql)$this->dialects[$sql]=$class::statements('sqlite')[$i];
        }
    }
    public function exec(string $statement):int|false{$this->lastKind='EXEC';return parent::exec($this->dialects[$statement]??$statement);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        if(str_contains($query,'information_schema.TABLES'))$query='SELECT 0';
        $this->lastKind='QUERY';return parent::query($query,$fetchMode,...$args);
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $financeRequest=array_filter(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,4),static fn(array $f):bool=>($f['class']??null)===DocumentFinanceService::class&&($f['function']??null)==='request');
        if($this->legacyProjection&&$financeRequest!==[]&&$query==='SELECT * FROM document_requests WHERE id=?')$query='SELECT id,user_id,resident_id,document_type,status FROM document_requests WHERE id=?';
        $this->lastKind='PREPARE';return parent::prepare($query,$options);
    }
}
final class Module01AProfile {
    public static function verify(PDO $db):void{if($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='sqlite')throw new RuntimeException('MEMORY_ONLY');}
}
$baseline=($argv[1]??'')==='--baseline-projection';
if(count($argv)>2||(count($argv)===2&&!$baseline))exit(2);
$db=new NativeServicesMemoryPdo($baseline);
// Base-schema columns/defaults only; native constraints were tested separately.
$schema=file_get_contents(__DIR__.'/../schema.sql');
preg_match_all('/CREATE TABLE IF NOT EXISTS `(\w+)` \(([\s\S]*?)\) ENGINE=InnoDB[^;]*;/',$schema,$matches,PREG_SET_ORDER);
foreach($matches as $match){
    $columns=[];$auto=false;
    $body=preg_replace('/enum\([^)]*\)/is','TEXT',$match[2]);
    foreach(explode("\n",$body)as $line){
        $line=trim($line," \t\r,");
        if(preg_match('/^UNIQUE KEY `[^`]+` (\([^;]+\))$/',$line,$unique)){$columns[]='UNIQUE '.$unique[1];continue;}
        if(!str_starts_with($line,'`'))continue;
        $line=preg_replace('/enum\([^)]*\)/i','TEXT',$line);
        $line=preg_replace('/\b(?:unsigned|AUTO_INCREMENT)\b/i','',$line);
        $line=preg_replace('/\b(?:int|bigint|tinyint|smallint|mediumint)(?:\(\d+\))?/i','INTEGER',$line);
        $line=preg_replace('/\bCHARACTER SET \w+|\bCOLLATE \w+|\bON UPDATE current_timestamp(?:\(\))?/i','',$line);
        $line=str_ireplace('current_timestamp()','CURRENT_TIMESTAMP',$line);
        if(preg_match('/^`id` INTEGER\b/',$line)){$line='`id` INTEGER PRIMARY KEY AUTOINCREMENT';$auto=true;}
        $columns[]=$line;
    }
    if(!$auto&&preg_match('/PRIMARY KEY \(([^)]+)\)/',$match[2],$pk))$columns[]='PRIMARY KEY ('.$pk[1].')';
    $db->exec('CREATE TABLE `'.$match[1].'` ('.implode(',',$columns).')');
}
$db->exec("INSERT INTO users(id,name,email,password,role,verification_status,phone_number) VALUES(1,'FICTIONAL Resident','resident@fixture.invalid','NOT_A_HASH','resident','verified','09000000000'),(2,'FICTIONAL Admin','admin@fixture.invalid','NOT_A_HASH','admin','verified','09000000000'),(3,'FICTIONAL Pending','pending@fixture.invalid','NOT_A_HASH','resident','pending','09000000000')");
$db->exec('CREATE TABLE registration_intakes(id INTEGER PRIMARY KEY,user_id INTEGER,workflow_state TEXT,created_at TEXT)');
$temp=realpath(sys_get_temp_dir());$root=$temp.DIRECTORY_SEPARATOR.'oroconnect-unified-services-fixture-'.bin2hex(random_bytes(8));
if(!mkdir($root,0700)||!mkdir($root.DIRECTORY_SEPARATOR.'data',0700))throw new RuntimeException('EXCLUSIVE_FIXTURE_REQUIRED');
$configFile=$root.DIRECTORY_SEPARATOR.'configuration.json';
$c=['environment'=>'isolated-development','production_enabled'=>false,'provider_dispatch_enabled'=>false,'mail_transport'=>'fake',
    'db_host'=>'127.0.0.1','db_port'=>33965,'db_name'=>'oroconnect_defense2_unified_'.str_repeat('a',16),'db_user'=>'oc_unified_'.str_repeat('b',8),
    'db_password'=>'FICTIONAL_NOT_A_REAL_CREDENTIAL','private_root'=>$root,'private_datadir'=>$root.DIRECTORY_SEPARATOR.'data','review_key'=>str_repeat('c',64)];
$handle=fopen($configFile,'xb');fwrite($handle,json_encode($c,JSON_THROW_ON_ERROR));fclose($handle);
$prior=getenv('OROCONNECT_UNIFIED_CONFIG');putenv('OROCONNECT_UNIFIED_CONFIG='.$configFile);
define('OROCONNECT_UNIFIED_ACTIVE',true);$mode='services';$result=[];$exit=1;
try{
    ob_start();require __DIR__.'/../../tools/unified-services-native.php';$output=ob_get_clean();
    if($baseline)throw new RuntimeException('EXPECTED_PROJECTION_DEFECT_NOT_REPRODUCED');
    $services=json_decode($output,true,32,JSON_THROW_ON_ERROR);$focused=0;
    $assert=static function(bool $ok)use(&$focused):void{if(!$ok)throw new RuntimeException('FOCUSED_CONTEXT_ASSERTION_FAILED');$focused++;};
    $deny=static function(Closure $work,int $status)use($assert):void{
        try{$work();}catch(DocumentWorkflowException $e){$assert($e->httpStatus===$status);return;}throw new RuntimeException('CONTEXT_DENIAL_MISSING');
    };
    $created=$create('Barangay Certification','focused-context-request-001');$request=(int)$created['request']['id'];
    DocumentWorkflowService::updateStatus($db,$admin,$request,'ready_for_pickup','approved','FICTIONAL TEST');
    $deny(fn()=>$finance->recordPhysicalPayment($admin,$request,12500,true,'focused-cash-attempt-001'),409);
    $pickup($request,'focused-pickup-proof-001');
    $deny(fn()=>$finance->recordPhysicalPayment($resident,$request,12500,true,'focused-cash-attempt-002'),403);
    $deny(fn()=>$finance->recordPhysicalPayment($admin,$request,12500,false,'focused-cash-attempt-003'),422);
    $deny(fn()=>$finance->recordPhysicalPayment($admin,$request,12501,true,'focused-cash-attempt-004'),409);
    $original=$db->query('SELECT purpose FROM document_requests WHERE id='.$request)->fetchColumn();
    $db->beginTransaction();
    try{
        $db->prepare('UPDATE document_requests SET purpose=? WHERE id=?')->execute(['FICTIONAL CHANGED CONTEXT',$request]);
        $deny(fn()=>$finance->recordPhysicalPayment($admin,$request,12500,true,'focused-cash-attempt-005'),409);
        $assert($db->inTransaction());
        $assert((int)$db->query('SELECT COUNT(*) FROM document_receipts WHERE request_id='.$request)->fetchColumn()===0);
        $assert((int)$db->query("SELECT COUNT(*) FROM document_finance_audit WHERE request_id=$request AND event_type='physical_cash_received'")->fetchColumn()===0);
    }finally{if($db->inTransaction())$db->rollBack();}
    $assert($db->query('SELECT purpose FROM document_requests WHERE id='.$request)->fetchColumn()===$original);
    $receipt=$finance->recordPhysicalPayment($admin,$request,12500,true,'focused-confirmed-cash-001');
    $assert($finance->recordPhysicalPayment($admin,$request,12500,true,'focused-confirmed-cash-001')['id']===$receipt['id']);
    $assert((int)$db->query('SELECT COUNT(*) FROM document_receipts WHERE request_id='.$request)->fetchColumn()===1);
    $summary=$finance->summary($resident,$request);$assert(!array_key_exists('purpose',$summary)&&!array_key_exists('admin_notes',$summary));
    $assert($summary['total_amount_due_centavos']===12500&&$summary['payment_method']==='Pay upon pickup');
    $assert($receipt['amount_centavos']===12500);
    $result=['status'=>'PASS','services'=>$services,'focused_context_checks'=>$focused,'database'=>'sqlite::memory:','native_acceptance'=>'NOT_TESTED'];$exit=0;
}catch(Throwable $e){
    if(ob_get_level())ob_end_clean();
    $relative=str_replace('\\','/',$e->getFile());$prefix=str_replace('\\','/',dirname(__DIR__,2)).'/';
    $file=str_starts_with($relative,$prefix)?substr($relative,strlen($prefix)):'OUTSIDE_REVIEWED_SOURCE';
    $result=['status'=>'LOCAL_FIXTURE_FAILED','error_class'=>get_class($e),'source_file'=>$file,'source_line'=>$e->getLine(),
        'http_status'=>$e instanceof DocumentWorkflowException?$e->httpStatus:null,'message_sha256'=>hash('sha256',$e->getMessage()),
        'completed_service_checks'=>$checks??[],'trace'=>array_map(static fn(array $v):array=>['file'=>basename($v['file']??''),'line'=>$v['line']??null,'function'=>$v['function']??null],$e->getTrace()),'database'=>'sqlite::memory:','native_acceptance'=>'NOT_TESTED'];
    if($baseline&&$e instanceof DocumentWorkflowException&&$e->httpStatus===409
        &&hash('sha256',$e->getMessage())==='f62537247414c99f0845b08d03f999ae08fc1605c37f8849910ef06ec3ff4693'
        &&count($checks??[])===6){$result['status']='EXPECTED_BASELINE_PROJECTION_DEFECT_REPRODUCED';$exit=0;}
}finally{
    putenv($prior===false?'OROCONNECT_UNIFIED_CONFIG':'OROCONNECT_UNIFIED_CONFIG='.$prior);
    // Only this exclusive fictional configuration and its two empty directories.
    if(realpath(dirname($root))!==$temp||!str_starts_with(basename($root),'oroconnect-unified-services-fixture-')||is_link($root))throw new RuntimeException('FIXTURE_CLEANUP_BOUNDARY_STOP');
    unlink($configFile);rmdir($root.DIRECTORY_SEPARATOR.'data');rmdir($root);
}
echo json_encode($result+['production_connections'=>0,'provider_network_calls'=>0,'fixture_removed'=>!file_exists($root)],JSON_THROW_ON_ERROR),PHP_EOL;
exit($exit);
