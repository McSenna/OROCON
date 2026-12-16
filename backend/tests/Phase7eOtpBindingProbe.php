<?php
declare(strict_types=1);
// Diagnostic of the unchanged production wire contract. No driver, connection,
// OTP generation/verification operation or HTTP request is used.
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(1);
require_once __DIR__.'/../services/RegistrationEmailOtpService.php';
$method=new ReflectionMethod(RegistrationEmailOtpService::class,'validBinding');
$binding=['registration_challenge_id'=>'1','registration_attempt_id'=>str_repeat('a',64)];
$valid=$method->invoke(null,$binding)===true;
$wire=json_decode(json_encode($binding,JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR);
$preserved=$method->invoke(null,$wire)===true;
$wire['registration_challenge_id']=(int)$wire['registration_challenge_id'];
$numberRejected=$method->invoke(null,$wire)===false;
if(!$valid||!$preserved||!$numberRejected)exit(1);
echo json_encode(['diagnostic'=>'CONTRACT_FAILURE_REPRODUCED','database_driver'=>false,'checks_passed'=>3,
    'string_binding_accepted'=>true,'preserved_json_string_accepted'=>true,'numeric_json_binding_rejected'=>true,
    'application_fixed'=>false,'scenario_retried'=>false]),PHP_EOL;
