<?php
declare(strict_types=1);
try{
    if(PHP_SAPI!=='cli'||getenv('OROCONNECT_REGISTRY_IMPORT_APPROVED')!=='1'||count($argv)!==3||$argv[1]!=='--execute-reviewed-development-import'
        ||!preg_match('/^[a-f0-9]{32}$/D',$argv[2]))throw new RuntimeException();
    require_once __DIR__.'/../backend/config/UnifiedDevelopment.php';require_once __DIR__.'/../backend/services/kyc/RegistrationRegistryImport.php';
    $c=UnifiedDevelopment::configuration();$a=RegistrationRuntimeConfiguration::inspect($c);$p=$c['registration_registry_import']??[];$actor=$c['retention_operator_user_id']??0;
    if(($c['environment']??null)!=='genuine-development'||isset($c['_official_release'])||($p['execution_authorized']??null)!==true
        ||!in_array($actor,$a['trial']['reviewer_user_ids'],true)||!in_array('registration.registry.import',$c['staff_capabilities'][(string)$actor]??[],true))throw new RuntimeException();
    // Existing DB isolation and live verified operator role checked before import.
    define('OROCONNECT_UNIFIED_ACTIVE',true);$db=UnifiedDevelopment::database();$q=$db->prepare("SELECT id FROM users WHERE id=? AND role='admin' AND verification_status='verified'");$q->execute([$actor]);if((int)$q->fetchColumn()!==$actor)throw new RuntimeException();
    echo json_encode(RegistrationRegistryImport::import($a['sources']['local_registry']??[],$p['incoming_file']??'',
        $p['target_directory']??'',$p['receipt_key_file']??'',$actor,$argv[2],false),JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable){fwrite(STDERR,"REGISTRY_IMPORT_STOP_PRESERVE_STATE_NO_RETRY\n");exit(1);}
