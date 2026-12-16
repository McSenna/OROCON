<?php
declare(strict_types=1);

// Inert: includes only the pure supplied-array validator; the database entry
// point is read as source and is never included. No process environment reads.
if (PHP_SAPI !== 'cli' || !class_exists(PDO::class) || PDO::getAvailableDrivers() !== []) {
    fwrite(STDERR, "Run with CLI PHP -n and no PDO drivers.\n");
    exit(2);
}
$checks=0; $failed=0;
$check=static function(bool $ok,string $label) use (&$checks,&$failed): void {
    ++$checks; if (!$ok) { ++$failed; echo 'FAIL: '.$label.PHP_EOL; }
};
$path=__DIR__.'/../config/ProductionDatabaseConfig.php';
$check(is_file($path),'pure production validator exists');
$source=file_get_contents(__DIR__.'/../config/database.php');
$stage=strpos($source,'return StagingPdoProvider::getDatabase();');
$production=strpos($source,'ProductionDatabaseConfig::resolve(');
$legacy=strpos($source,'static $pdo = null;');
$check($stage!==false && $production!==false && $legacy!==false && $stage<$production && $production<$legacy,'production validation follows staging and precedes legacy cache');
$check(str_contains($source,'static $productionPdo = null;') && str_contains($source,'static $productionTarget = null;'),'production owns a separate cache and validated target');
$check(str_contains($source,'Database recovery mode: OROCONNECT_TEST_DB_PORT is not set; refusing fallback to port 3306.'),'legacy recovery refusal remains');
$expectedStaging=<<<'STAGING'
    $stagingProfile = getenv('OROCONNECT_STAGING_PROFILE');
    if (($stagingProfile !== false && $stagingProfile !== '') || defined('OROCONNECT_STAGING_ACTIVE')) {
        if ($stagingProfile !== 'staging-v1'
            || !defined('OROCONNECT_STAGING_ACTIVE')
            || OROCONNECT_STAGING_ACTIVE !== true
        ) {
            throw new PDOException('Staging database connection unavailable.');
        }
        require_once __DIR__ . '/../staging/StagingPdoProvider.php';
        return StagingPdoProvider::getDatabase();
    }
STAGING;
$check(str_contains(str_replace("\r\n","\n",$source),$expectedStaging),'exact staging selection and refusal block preserved');
if (is_file($path)) {
    require_once $path;
    $valid=['OROCONNECT_ENV'=>'production','OROCONNECT_DB_HOST'=>'127.0.0.1','OROCONNECT_DB_PORT'=>'3306','OROCONNECT_DB_NAME'=>'oc_release','OROCONNECT_DB_USER'=>'oc_release_app','OROCONNECT_DB_PASSWORD'=>'B0unded-Only-Case!74'];
    $denied=static function(array $input,array $constants=[]) use ($check): void {
        try { ProductionDatabaseConfig::resolve($input,$constants); $check(false,'invalid configuration refuses'); }
        catch (RuntimeException $e) { $check($e->getMessage()==='Production database configuration unavailable.','refusal reveals no supplied values'); }
    };
    $result=ProductionDatabaseConfig::resolve($valid);
    $check($result===['dsn'=>'mysql:host=127.0.0.1;port=3306;dbname=oc_release;charset=utf8mb4','username'=>$valid['OROCONNECT_DB_USER'],'password'=>$valid['OROCONNECT_DB_PASSWORD']],'explicit dedicated loopback contract is preserved');
    $prod=$valid; $prod['OROCONNECT_ENV']='prod';
    $check(ProductionDatabaseConfig::resolve($prod)===$result,'prod selects the same contract');
    $ipv6=$valid; $ipv6['OROCONNECT_DB_HOST']='::1'; $ipv6['OROCONNECT_DB_PORT']='3318';
    $check(str_contains(ProductionDatabaseConfig::resolve($ipv6)['dsn'],'host=::1;port=3318;'),'explicit IPv6 loopback and custom port supported');
    foreach ([[],['OROCONNECT_ENV'=>'development'],['OROCONNECT_ENV'=>'testing'],['OROCONNECT_ENV'=>'staging']] as $inactive) { $check(ProductionDatabaseConfig::resolve($inactive)===null,'nonproduction does not select the new contract'); }
    foreach (array_keys($valid) as $key) {
        if ($key==='OROCONNECT_ENV') { continue; }
        $missing=$valid; unset($missing[$key]); $denied($missing);
        foreach ([false,null,[],0,'',"x\nvalue","x\0value"] as $invalid) { $bad=$valid; $bad[$key]=$invalid; $denied($bad); }
    }
    foreach (['localhost','127.0.0.2','0.0.0.0','db.example.invalid','127.0.0.1;dbname=other',' 127.0.0.1'] as $host) { $bad=$valid; $bad['OROCONNECT_DB_HOST']=$host; $denied($bad); }
    foreach (['0','65536','03306','+3306','3306;unix_socket=/tmp/socket','3306.0',' 3306'] as $port) { $bad=$valid; $bad['OROCONNECT_DB_PORT']=$port; $denied($bad); }
    foreach (['OROCONNECT_DB_NAME','OROCONNECT_DB_USER'] as $key) {
        foreach (['root','oroconnect_db','oroconnect_e2e_test','oroconnect_acceptance_local','oc_test_app','oc_staging','your_database','REPLACE_ME','example','oc-release','oc;other','oc name',' leading'] as $identifier) { $bad=$valid; $bad[$key]=$identifier; $denied($bad); }
    }
    foreach (['password','changeme','CHANGE_ME','replace_me','your_password','<password>','${DB_PASSWORD}','   '] as $password) { $bad=$valid; $bad['OROCONNECT_DB_PASSWORD']=$password; $denied($bad); }
    foreach (ProductionDatabaseConfig::CONFLICT_ENV_KEYS as $flag) {
        foreach (['1','0','false',null,[],0,true] as $value) { $bad=$valid; $bad[$flag]=$value; $denied($bad); }
        $blank=$valid; $blank[$flag]=false; $check(ProductionDatabaseConfig::resolve($blank)===$result,'absent inherited flag stays absent');
    }
    foreach (ProductionDatabaseConfig::CONFLICT_CONSTANTS as $constant) { foreach ([true,false] as $state) { $denied($valid,[$constant=>$state]); } }
    $pure=file_get_contents($path);
    foreach (['getenv(', 'new PDO', 'require ', 'require_once ', 'shell_exec(', 'proc_open(', 'file_get_contents('] as $forbidden) { $check(!str_contains($pure,$forbidden),'validator has no ambient I/O boundary'); }
}
echo "Production database configuration: $checks checks, $failed failed.\n";
exit($failed===0?0:1);
