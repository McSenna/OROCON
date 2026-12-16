<?php
declare(strict_types=1);
// Inert PDO subclasses: never construct a connection. Run once normally and once
// with disable_functions=ctype_digit to reproduce the missing-function path.
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])throw new RuntimeException('No drivers required.');
require_once __DIR__.'/../../tools/synthetic-demo/native-r3-1/module-check.php';
require_once __DIR__.'/../../tools/synthetic-demo/native-r3-1/failure-report.php';
require_once __DIR__.'/../services/DemoIdentityService.php';
final class DemoDependencyStatement extends PDOStatement
{
    public function __construct(){}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed
    {return ['db'=>'oro_demo_r3_acceptance_20261122','host'=>'srv2145834','server_id'=>1,'port'=>3306];}
}
final class DemoDependencyPDO extends PDO
{
    public function __construct(){}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false
    {
        if($query!=='SELECT DATABASE() AS db,@@hostname AS host,@@server_id AS server_id,@@port AS port')throw new LogicException('Unexpected SQL.');
        return new DemoDependencyStatement();
    }
}
$n=0;$check=static function(bool $ok,string $label)use(&$n):void{$n++;if(!$ok)throw new RuntimeException($label);};
DemoNativeDiagnostics::stage('test_target');
$failed=null;try{$target=DemoIdentityService::target(new DemoDependencyPDO());}catch(Throwable $e){$failed=$e;}
if(function_exists('ctype_digit')){
    $check($failed===null&&strlen($target)===64,'target succeeds when dependency exists');
}else{
    $check($failed instanceof Error,'missing Ctype raises PHP Error before provisioning');
    $check(str_contains($failed->getMessage(),'ctype_digit'),'missing function is Ctype');
    $legacy=preg_match('/\A(?:SCOPE|SETUP|TEST|RESTORE|BACKUP|CLEANUP|EXPLICIT)_[A-Z_]+\z/D',$failed->getMessage())?$failed->getMessage():'NATIVE_STEP_REFUSED';
    $check($legacy==='NATIVE_STEP_REFUSED','frozen catch masks missing dependency');
    $safe=DemoNativeDiagnostics::report($failed);
    $check($safe['stage']==='test_target'&&$safe['failure_kind']==='php_error','new report retains safe category and stage');
}
$d=['sapi'=>'cli','os'=>'Linux','version_id'=>80300,'mysqlnd'=>true,'pdo'=>true,'pdo_mysql'=>true,'posix'=>true,'ctype'=>true,'ctype_digit'=>true,'drivers'=>['mysql'],'ini_loaded'=>false,'ini_scanned'=>false,'prepend_empty'=>true,'append_empty'=>true,'url_fopen_disabled'=>true];
$check(demoNativeModulesValid($d),'complete descriptor');
$d['ctype_digit']=false;$check(!demoNativeModulesValid($d),'extension alone cannot satisfy missing function');
$safe=DemoNativeDiagnostics::report(new RuntimeException('TEST_ASSERTION:native_busy_deadline'));
$check($safe['code']==='TEST_ASSERTION_REFUSED'&&$safe['check']==='native_busy_deadline','assertion identity preserved');
$safe=DemoNativeDiagnostics::report(new RuntimeException('TEST_ASSERTION:actor_refused_-1'));
$check($safe['check']==='actor_refused_-1','negative actor label');
foreach(['SELECT secret FROM private_table','TEST_ASSERTION:personal@example.invalid',str_repeat('x',200)] as $secret){
    $safe=DemoNativeDiagnostics::report(new RuntimeException($secret));
    $check(!str_contains(json_encode($safe),$secret)&&!isset($safe['check']),'arbitrary exception content withheld');
}
$e=new PDOException('SELECT password SECRET',23000);$e->errorInfo=['23000',1452,'private SQL and arguments'];
$safe=DemoNativeDiagnostics::report($e);
$check($safe['sqlstate']==='23000'&&$safe['driver_code']===1452,'only bounded PDO error identifiers');
$check(!str_contains(json_encode($safe),'SECRET')&&!str_contains(json_encode($safe),'private'),'PDO message and context withheld');
$e->errorInfo=['23000','private text','secret'];$safe=DemoNativeDiagnostics::report($e);
$check(!isset($safe['driver_code']),'nonnumeric driver context refused');
$safe=DemoNativeDiagnostics::report(new RuntimeException('TEST_REPLAY_REFUSED'));
$check($safe['code']==='TEST_REPLAY_REFUSED','replay refusal preserved');
$bad=false;try{DemoNativeDiagnostics::stage('untrusted');}catch(LogicException){$bad=true;}$check($bad,'unknown stage refused');
echo json_encode(['status'=>'PASS','checks'=>$n,'ctype_digit_available'=>function_exists('ctype_digit'),
    'database_drivers'=>PDO::getAvailableDrivers(),'connection_opened'=>false,'native_acceptance'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
