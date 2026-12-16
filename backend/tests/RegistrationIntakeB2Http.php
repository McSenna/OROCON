<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeB2Fixture.php';

// Router reachable only through the launcher's loopback PHP development server.
// No app bootstrap, credentials, real session or production route is imported.
if (PHP_SAPI!=='cli-server' || ($_SERVER['SERVER_ADDR']??'127.0.0.1')!=='127.0.0.1'
    || ($_SERVER['REMOTE_ADDR']??null)!=='127.0.0.1') { http_response_code(404);exit; }
$c=RegistrationIntakeB2Scope::config();
if (!hash_equals($c['http_token'],$_SERVER['HTTP_X_B2_FIXTURE']??'') || ($_SERVER['REQUEST_URI']??null)!=='/synthetic-evidence') { http_response_code(404);exit; }
header('Content-Type: application/json');
try {
    $mode=$_SERVER['HTTP_X_B2_MODE']??'enabled';
    if (!in_array($mode,['enabled','default','disabled','no-consent','rollback-after-store','ambiguous-commit'],true)) throw new RuntimeException();
    if(in_array($mode,['rollback-after-store','ambiguous-commit'],true)) {
        $db=new RegistrationIntakeB2FaultPDO('mysql:host=127.0.0.1;port='.RegistrationIntakeB2Scope::PORT.';dbname='.RegistrationIntakeB2Scope::DATABASE.';charset=utf8mb4',$c['user'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
        RegistrationIntakeB2Scope::verify($db);$db->fault=$mode;
    } else $db=RegistrationIntakeB2Scope::connect();
    $service=RegistrationIntakeB2Fixture::service($db,in_array($mode,['rollback-after-store','ambiguous-commit'],true)?'enabled':$mode);
    $scope=RegistrationIntakeB2Fixture::scope($_SERVER['HTTP_X_B2_OWNER']??'');
    if (($_SERVER['REQUEST_METHOD']??null)!=='POST') throw new RuntimeException();
    $result=$service->upload($scope,$_POST,$_FILES,$_SERVER);
    echo json_encode(['ok'=>true,'result'=>$result],JSON_THROW_ON_ERROR);
} catch(RegistrationIntakePersistenceException $e) {
    http_response_code($e->httpStatus);echo json_encode(['ok'=>false,'error'=>['code'=>$e->reason]],JSON_THROW_ON_ERROR);
} catch(Throwable) { http_response_code(503);echo '{"ok":false,"error":{"code":"B2_FIXTURE_UNAVAILABLE"}}'; }
