<?php
declare(strict_types=1);
require_once __DIR__.'/KycHttpFixture.php';
require_once __DIR__.'/../../helpers/response.php';
try{
    $c=kycFixtureConfig();if(PHP_SAPI!=='cli-server'||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'||($_SERVER['HTTP_HOST']??'')!=='127.0.0.1:33961'||isset($_SERVER['HTTP_FORWARDED'])||isset($_SERVER['HTTP_X_FORWARDED_FOR']))throw new RuntimeException();
    $prefix='/oroconnect/backend/kyc/';$path=$_SERVER['REQUEST_URI']??'';
    if(!str_starts_with($path,$prefix)||str_contains($path,'?'))throw new RuntimeException();$route=substr($path,strlen($prefix));
    oroconnect_security_headers();oroconnect_session_start();
    if($route==='csrf-token'&&($_SERVER['REQUEST_METHOD']??'')==='GET')jsonResponse(true,'Security token.',['csrf_token'=>oroconnect_csrf_token()]);
    $db=kycFixtureDb($c);$scope=new KycHttpFixtureScope($c);
    $auth=new RegistrationKycAuthentication($db,$scope,static fn()=>oroconnect_session_rotate(),static fn()=>time());
    $http=new RegistrationKycHttp($auth,fn(int $id)=>kycFixtureComposition($db,$c,$id),static fn()=>true);
    $body=file_get_contents('php://input',false,null,0,131073);
    $result=$http->handle($_SERVER['REQUEST_METHOD'],$route,$body,$_SERVER['CONTENT_TYPE']??'',$_SERVER,$_SESSION,oroconnect_security_config());
    session_write_close();http_response_code($result['status']);header('Content-Type: application/json');echo json_encode($result['body'],JSON_THROW_ON_ERROR);
}catch(Throwable $e){error_log(json_encode(['fixture_error_type'=>get_class($e),'fixture_error_line'=>$e->getLine(),'fixture_error_file'=>basename($e->getFile())],JSON_THROW_ON_ERROR));http_response_code(503);header('Content-Type: application/json');echo '{"success":false,"message":"Synthetic test fixture unavailable.","data":{"code":"KYC_FIXTURE_DISABLED"}}';}
