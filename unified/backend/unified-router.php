<?php
declare(strict_types=1);
require_once __DIR__.'/config/UnifiedDevelopment.php';
try { UnifiedDevelopment::admitHttp(); }
catch(Throwable) {http_response_code(503);header('Content-Type: application/json');echo '{"success":false,"message":"Unified development is not admitted."}';exit;}
if(!defined('OROCONNECT_UNIFIED_ROUTER_ACTIVE'))define('OROCONNECT_UNIFIED_ROUTER_ACTIVE',true);
require_once __DIR__.'/helpers/unified_cors.php';
$cors=oroconnect_unified_cors_decision($_SERVER,oroconnect_security_config());
foreach($cors['headers']as $name=>$value)header($name.': '.$value);
if($cors['status']!==200){http_response_code($cors['status']);exit;}
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
$prefix='/api/index.php/';
$route=is_string($path)&&str_starts_with($path,$prefix)?substr($path,strlen($prefix)):null;
if($route===null){http_response_code(404);exit;}
$core=CoreReleasePolicy::active(UnifiedDevelopment::configuration());
$basic=BasicRegistrationProductionPolicy::active(UnifiedDevelopment::configuration());
if($basic&&CoreReleasePolicy::blocked($route)&&!BasicRegistrationProductionPolicy::identityRouteAllowed($_SERVER['REQUEST_METHOD']??'GET',$route)){
    http_response_code(503);header('Content-Type: application/json');header('Cache-Control: no-store');
    echo '{"success":false,"message":"This identity operation is not authorized by the basic manual-review policy.","data":{"code":"BASIC_IDENTITY_ROUTE_DISABLED"}}';exit;
}
if($core&&CoreReleasePolicy::blocked($route)){
    http_response_code(503);header('Content-Type: application/json');header('Cache-Control: no-store');
    echo json_encode(['success'=>false,'message'=>'Identity verification is unavailable pending institutional approval.',
        'data'=>['code'=>'KYC_POLICY_APPROVAL_REQUIRED']]);exit;
}
if($core&&$route==='release/capabilities'&&($_SERVER['REQUEST_METHOD']??'')==='GET'){
    header('Content-Type: application/json');header('Cache-Control: no-store');
    echo json_encode(['success'=>true,'message'=>'Release capabilities.','data'=>CoreReleasePolicy::capabilities()]);exit;
}
// Reuse A1–E dispatcher and its strict intake/OTP/legacy activation fences.
if(!$core&&(!$basic||BasicRegistrationProductionPolicy::identityRouteAllowed($_SERVER['REQUEST_METHOD']??'GET',$route))&&(str_starts_with($route,'register/') || str_starts_with($route,'admin/registration-intake/')
    || in_array($route,['face/review/approve','face/review/reject','face/review/begin','face/review/resolve-registration','admin/auto-approval/reinstate','face/verify'],true)
    || in_array($route,['register','login','admin/auth/verify-otp','admin/auth/resend-otp','logout','me','registration/status','registration/approval-outcome','csrf-token'],true))) {
    require __DIR__.'/integration/router.php';exit;
}
// Real biometric factory is still default denied. No synthetic/provider fallback.
if(str_starts_with($route,'registration/kyc/')) {
    require_once __DIR__.'/helpers/session.php';require_once __DIR__.'/helpers/csrf.php';
    require_once __DIR__.'/config/UnifiedKycComposition.php';
    oroconnect_session_start();$kycPath=substr($route,strlen('registration/kyc/'));
    if($kycPath==='csrf-token'&&($_SERVER['REQUEST_METHOD']??'GET')==='GET')jsonResponse(true,'Security token.',['csrf_token'=>oroconnect_csrf_token()]);
    try {
        $dispatcher=UnifiedKycComposition::dispatcher();
        $body=file_get_contents('php://input',false,null,0,131073);
        $response=$dispatcher->handle($_SERVER['REQUEST_METHOD']??'GET',$kycPath,$body===false?'':$body,
            $_SERVER['CONTENT_TYPE']??'',$_SERVER,$_SESSION,oroconnect_security_config(),$_POST,$_FILES);
    }catch(Throwable){http_response_code(503);header('Content-Type: application/json');
        echo '{"success":false,"message":"Trusted KYC composition is not admitted.","data":{"code":"KYC_HTTP_DISABLED"}}';exit;}
    jsonResponse($response['body']['success'],$response['body']['message'],$response['body']['data'],$response['status']);
}
$_SERVER['SCRIPT_NAME']='/api/index.php';$_SERVER['PATH_INFO']='/'.$route;
require __DIR__.'/index.php';
