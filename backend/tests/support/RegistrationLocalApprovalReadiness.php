<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
ini_set('display_errors','0');
set_error_handler(static function():never{throw new RuntimeException('Readiness operation unavailable');});
try{
    if(!in_array($argv[1]??'',['','--local-profile'],true))throw new RuntimeException('Unsupported mode');
    require_once __DIR__.'/FunctionalDatabase.php';
    require_once __DIR__.'/../../services/RegistrationAutoApprovalPolicy.php';
    $ordinary=RegistrationAutoApprovalConfiguration::status();
    $pdo=oc05FunctionalDatabase();
    $identity=$pdo->query('SELECT DATABASE() AS database_name,@@port AS port,@@datadir AS data_directory')->fetch(PDO::FETCH_ASSOC);
    $ordinaryPolicy=RegistrationAutoApprovalPolicy::isEnabled($pdo);
    // Existing SELECT-only administrative metadata path. Never used by HTTP
    // policy evaluation, and never connects to a protected schema or other port.
    $metadata=new PDO('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',
        getenv('OROCONNECT_SNAPSHOT_DB_USER')?:'root',(string)(getenv('OROCONNECT_SNAPSHOT_DB_PASS')?:''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $actual=$metadata->query('SELECT DATABASE() AS database_name,@@port AS port,@@datadir AS data_directory')->fetch(PDO::FETCH_ASSOC);
    if($actual['database_name']!=='oroconnect_func_test'||(int)$actual['port']!==3307
        ||strtolower(str_replace('\\','/',$actual['data_directory']))!=='c:/users/user/documents/oroconnect_recovery_isolated_3307/data/')throw new RuntimeException('Metadata identity refused');
    $account=explode('@',(string)$metadata->query('SELECT CURRENT_USER()')->fetchColumn(),2);
    if(count($account)!==2)throw new RuntimeException('Metadata visibility unknown');
    $grantee="'".$account[0]."'@'".$account[1]."'";
    $q=$metadata->prepare('SELECT PRIVILEGE_TYPE FROM information_schema.USER_PRIVILEGES WHERE GRANTEE=:grantee');$q->execute(['grantee'=>$grantee]);
    if(array_diff(['SELECT','PROCESS','TRIGGER'],$q->fetchAll(PDO::FETCH_COLUMN))!==[])throw new RuntimeException('Metadata visibility refused');
    $unsafe=(int)$metadata->query("SELECT (SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema=DATABASE()) + (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' AND (engine IS NULL OR engine<>'InnoDB')) + (SELECT COUNT(*) FROM information_schema.key_column_usage WHERE (table_schema=DATABASE() AND referenced_table_schema IS NOT NULL AND referenced_table_schema<>DATABASE()) OR (referenced_table_schema=DATABASE() AND table_schema<>DATABASE()))")->fetchColumn();
    if($unsafe!==0)throw new RuntimeException('Global isolation metadata refused');
    $isolation=$pdo->query('SELECT @@session.tx_isolation')->fetchColumn();
    if(!in_array($isolation,['REPEATABLE-READ','SERIALIZABLE'],true))throw new RuntimeException('Transaction isolation refused');
    if(($argv[1]??'')==='--local-profile'){
        // This CLI process only. Does not edit Apache, runtime files or providers.
        putenv('OROCONNECT_ENV=development');putenv('OROCONNECT_REGISTRATION_AUTO_APPROVAL=local');
    }
    $status=RegistrationAutoApprovalConfiguration::status($pdo,['REMOTE_ADDR'=>'127.0.0.1']);
    echo json_encode(['check'=>'SELECT_only','identity'=>$identity,'ordinary_cli_configuration'=>$ordinary,'ordinary_effective_policy_enabled'=>$ordinaryPolicy,
        'checked_profile'=>$status,'policy_enabled'=>RegistrationAutoApprovalPolicy::isEnabled($pdo),
        'global_metadata_visibility'=>'verified','unsafe_schema_objects'=>$unsafe,'transaction_isolation'=>$isolation,
        'apache_configuration_applied'=>false,'normal_http_request_sent'=>false,
        'apache_inert_transport_verified'=>false,'ready_for_http_mutations'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),PHP_EOL;
    if(($argv[1]??'')==='--local-profile'&&!$status['enabled'])exit(2);
}catch(Throwable $e){echo '{"verification":"BLOCKED","code":"LOCAL_APPROVAL_READINESS_FAILED"}',PHP_EOL;exit(1);}
