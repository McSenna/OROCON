<?php
declare(strict_types=1);
// No drivers, bootstrap, services, SQL execution, filesystem writes or processes.
// Exercise the actual extracted restore function with explicitly inert transports.
namespace GateCRestoreColumnRegression;
use RuntimeException;
use Throwable;
if (PHP_SAPI !== 'cli' || \PDO::getAvailableDrivers() !== []) throw new RuntimeException('NO_DRIVER_TEST_ONLY');
$base=__DIR__.'/../../release-candidates/';
$old=file_get_contents($base.'oroconnect-gatec-final-20261122-r2/tools/synthetic-demo/native-r3-1/rehearsal.php');
$new=file_get_contents($base.'oroconnect-gatec-final-20261122-r3/tools/synthetic-demo/native-r3-1/rehearsal.php');
function loadRestore(string $source,string $name):void {
    $start=strpos($source,'function demoNativeRestore():array');$end=strpos($source,'function demoNativeCleanup():array');
    if ($start===false || $end===false || $end<=$start) throw new RuntimeException('TEST_SOURCE_BOUNDARY');
    $body=substr($source,$start,$end-$start);
    // Load this function declaration only, with inert classes/functions below.
    eval('namespace '.__NAMESPACE__.'; use \\RuntimeException; use \\Throwable; '.str_replace('function demoNativeRestore()', 'function '.$name.'()', $body));
}
final class Transport {
    public bool $active=false;
    public array $pending=[];
    public int $commits=0;
    public int $rollbacks=0;
    public function __construct(public string $kind) {}
    public function exec(string $sql):void {
        if ($this->kind==='root' && preg_match('/\AUSE `oro_demo_r3_(acceptance|restore)_20261122`\z/D',$sql)) return;
        if ($this->kind==='from' && $sql==='SET TRANSACTION ISOLATION LEVEL REPEATABLE READ') return;
        if ($this->kind==='from' && $sql==='START TRANSACTION READ ONLY') {$this->active=true;return;}
        throw new RuntimeException('TEST_UNEXPECTED_SQL');
    }
    public function beginTransaction():void {$this->active=true;}
    public function inTransaction():bool {return $this->active;}
    public function rollBack():void {$this->active=false;$this->pending=[];$this->rollbacks++;}
    public function commit():void {DemoNativeScope::$restored=$this->pending;$this->pending=[];$this->active=false;$this->commits++;}
}
final class DemoNativeScope {
    public const HOME='/INERT_NO_FILES';
    public const LAB='oro_demo_r3_acceptance_20261122', RESTORE='oro_demo_r3_restore_20261122';
    public const USERS=['writer','observer','restorer'],BATCH='11111111111111111111111111111111';
    public const TABLES=['users','residents','admin_action_audit_logs','document_requests','appointments','demo_identity_batches','demo_identity_residents','demo_identity_accounts','demo_identity_operations','demo_identity_events'];
    public static array $fixture=[], $restored=[], $receipts=[], $connections=[];
    public static bool $injectFailure=false;
    public static function reset():void {
        self::$fixture=array_fill_keys(self::TABLES,[]); self::$restored=self::$fixture;
        self::$fixture['users']=[['id'=>'1','role'=>'admin']];
        self::$fixture['residents']=[['id'=>'1','user_id'=>null]];
        self::$fixture['demo_identity_batches']=[['batch_id'=>self::BATCH,'fixture_sha256'=>str_repeat('a',64),'target_sha256'=>str_repeat('b',64)]];
        self::$fixture['demo_identity_residents']=[['demo_resident_id'=>'SYNTHETIC_ONLY_001','ordinal'=>'1']];
        self::$receipts=['tested.json'=>['status'=>'PASS','rows_sha256'=>self::hash(self::$fixture),'schema_sha256'=>self::hash(['fixture'=>'schema'])]];
        self::$connections=[];self::$injectFailure=false;
    }
    public static function hash(mixed $v):string {return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR));}
    public static function root():Transport {return self::$connections['root']=new Transport('root');}
    public static function connect(string $db,string $user):Transport {
        if ($db===self::LAB&&$user===self::USERS[1]) $kind='from';
        elseif ($db===self::RESTORE&&$user===self::USERS[2]) $kind='to';
        elseif ($db===self::RESTORE&&$user===self::USERS[1]) $kind='watch';
        else throw new RuntimeException('TEST_TARGET_REFUSED');
        return self::$connections[$kind]=new Transport($kind);
    }
    public static function schema(Transport $p):array {return ['fixture'=>'schema'];}
    public static function privileges(Transport $p):void {}
    public static function rows(Transport $p):array {return $p->kind==='watch'?self::$restored:self::$fixture;}
    public static function read(string $name):array {return self::$receipts[$name];}
    public static function save(string $name,array $receipt):void {if(isset(self::$receipts[$name]))throw new RuntimeException('TEST_OVERWRITE');self::$receipts[$name]=$receipt;}
    public static function execute(Transport $to,string $sql,array $values):void {
        if (!$to->active||$to->kind!=='to') throw new RuntimeException('TEST_TRANSACTION_REQUIRED');
        if (!preg_match('/\AINSERT INTO `([a-z_]+)` \(`([a-z0-9_`,]+)`\) VALUES\(([?,]+)\)\z/D',$sql,$m))throw new RuntimeException('TEST_INSERT_SHAPE');
        $columns=explode('`,`',$m[2]);if(count($columns)!==count($values)||!in_array($m[1],self::TABLES,true))throw new RuntimeException('TEST_COLUMN_ORDER');
        if(self::$injectFailure&&$m[1]==='demo_identity_batches')throw new RuntimeException('INJECTED_INSERT_FAILURE');
        if($to->pending===[])$to->pending=array_fill_keys(self::TABLES,[]);
        $to->pending[$m[1]][]=array_combine($columns,$values);
    }
}
final class DemoIdentityService { public static function verify(Transport $p,string $batch):never {throw new RuntimeException('INERT_OLD_TARGET_REFUSED');} }
// Intercept only these function-local filesystem probes; no actual receipt path is accessed.
function file_exists(string $p):bool {return isset(DemoNativeScope::$receipts[basename($p)]);}
function hash_file(string $algorithm,string $p):string {if($algorithm!=='sha256'||basename($p)!=='backup.json')throw new RuntimeException('TEST_HASH_SCOPE');return DemoNativeScope::hash(DemoNativeScope::$receipts['backup.json']);}
$checks=0;
function check(bool $ok,string $label):void {global $checks;$checks++;if(!$ok)throw new RuntimeException($label);}
loadRestore($old,'oldRestore');loadRestore($new,'fixedRestore');
DemoNativeScope::reset();$failure=null;
try {oldRestore();}catch(RuntimeException $e){$failure=$e->getMessage();}
check($failure==='RESTORE_COLUMN','frozen r2 reproduces exact refusal with its own digit-bearing columns');
check(DemoNativeScope::$connections['to']->rollbacks===1&&DemoNativeScope::$connections['to']->commits===0,'old failure rolls back preceding inserts');
check(DemoNativeScope::$restored===array_fill_keys(DemoNativeScope::TABLES,[]),'no simulated rows committed after old refusal');
check(isset(DemoNativeScope::$receipts['restore-started.json'],DemoNativeScope::$receipts['backup.json'])&&!isset(DemoNativeScope::$receipts['restored.json']),'old failure phase evidence retained');
DemoNativeScope::reset();$r=fixedRestore();
check($r['status']==='PASS'&&$r['production_backup_verified']===false,'corrected full restore function completes inert model only');
check(DemoNativeScope::$connections['to']->commits===1,'single restore transaction commits');
check(DemoNativeScope::$restored===DemoNativeScope::$fixture,'all values and column order preserved including digit identifiers and null');
check(isset(DemoNativeScope::$receipts['restored.json']),'success receipt produced in memory');
$replay=null;try {fixedRestore();}catch(RuntimeException $e){$replay=$e->getMessage();}
check($replay==='RESTORE_REPLAY_REFUSED','replay guard retained');
DemoNativeScope::reset();DemoNativeScope::$injectFailure=true;$failure=null;
try {fixedRestore();}catch(RuntimeException $e){$failure=$e->getMessage();}
check($failure==='INJECTED_INSERT_FAILURE'&&DemoNativeScope::$connections['to']->rollbacks===1,'insert failure still rolls back');
check(!isset(DemoNativeScope::$receipts['restored.json']),'failed transaction has no success receipt');
foreach(['`bad`','x,y','x) VALUES (1)--','1first','with space','UPPER','x;DROP','x.y',"x\n",''] as $invalid){
    DemoNativeScope::reset();DemoNativeScope::$fixture['demo_identity_batches']=[[$invalid=>'PRIVATE_SYNTHETIC_SENTINEL']];
    DemoNativeScope::$receipts['tested.json']['rows_sha256']=DemoNativeScope::hash(DemoNativeScope::$fixture);
    $failure=null;try {fixedRestore();}catch(RuntimeException $e){$failure=$e->getMessage();}
    check($failure==='RESTORE_COLUMN'&&DemoNativeScope::$connections['to']->rollbacks===1,'unsafe identifier refused before row insert');
}
echo json_encode(['status'=>'PASS','checks'=>$checks,'real_database_drivers'=>\PDO::getAvailableDrivers(),'database_connections'=>false,'native_entry_point_executed'=>false,'model_only'=>true],JSON_THROW_ON_ERROR),PHP_EOL;
