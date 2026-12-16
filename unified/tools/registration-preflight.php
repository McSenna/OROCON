<?php
declare(strict_types=1);
/** Check-only: no DB connection, mail/provider client, token, resource or service. */
if(PHP_SAPI!=='cli'||count($argv)!==4||$argv[1]!=='--check-only')exit(2);
require_once __DIR__.'/../backend/services/kyc/RegistrationRuntimeConfiguration.php';
require_once __DIR__.'/../backend/services/RegistrationSmtpTransport.php';
try{
    $raw=RegistrationRuntimeConfiguration::privateBytes($argv[2],16384);
    if(!preg_match('/^[a-f0-9]{64}$/D',$argv[3])||!hash_equals($argv[3],hash('sha256',$raw)))throw new RegistrationKycException('KYC_CONFIGURATION_PIN_MISMATCH',503);
    $c=json_decode($raw,true,20,JSON_THROW_ON_ERROR);$a=RegistrationRuntimeConfiguration::inspect($c);
    RegistrationSmtpTransport::validate($c['smtp']??[]);
    foreach(['identity_key_file','kyc_metadata_key_file','trial_grant_key_file']as $field)
        if(strlen(RegistrationRuntimeConfiguration::privateBytes($c[$field]??'',32))!==32)throw new RegistrationKycException('KYC_PRIVATE_KEY_REQUIRED',503);
    foreach(['fileinfo','mbstring','openssl','gd','pdo_mysql']as $extension)
        if(!extension_loaded($extension))throw new RegistrationKycException('KYC_PHP_EXTENSIONS_REQUIRED',503);
    $sdk=class_exists('Aws\\Rekognition\\RekognitionClient')&&class_exists('Aws\\Sts\\StsClient');
    echo json_encode(['status'=>'STATIC_ARTIFACT_CHECK_PASS_NOT_LIVE_ACCEPTANCE','artifact_sha256'=>$a['pins'],
        'aws_region'=>$a['trial']['aws_region'],'profiles'=>array_keys($a['profiles']['variants']),
        'sdk_already_loaded'=>$sdk,'live_database_identity'=>'NOT TESTED','tls_gateway'=>'NOT TESTED',
        'windows_acl_or_unix_process_custody'=>'REQUIRES_DEPLOYMENT_REVIEW','smtp_delivery'=>'NOT TESTED',
        'provider_calls'=>0,'database_connections'=>0,'resources_created'=>false,'dispatch_gate_changed'=>false]),PHP_EOL;
}catch(Throwable $e){echo json_encode(['status'=>'BLOCKED_NO_EXECUTION','code'=>$e instanceof RegistrationKycException?$e->reason:'KYC_CONFIGURATION_UNAVAILABLE',
    'provider_calls'=>0,'database_connections'=>0,'resources_created'=>false]),PHP_EOL;exit(78);}
