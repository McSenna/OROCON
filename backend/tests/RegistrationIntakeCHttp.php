<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeCFixture.php';
if(PHP_SAPI!=='cli-server' || ($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'){http_response_code(404);exit;}
$config=RegistrationIntakeCScope::config();
if(!hash_equals($config['http_token'],$_SERVER['HTTP_X_C_FIXTURE']??'')){http_response_code(404);exit;}
header('Content-Type: application/json');
try {
    $mode=$_SERVER['HTTP_X_C_MODE']??'normal';
    if(!in_array($mode,['normal','disabled','engine-error','timeout','revoke','stale','tamper','expire','busy','uncertain-commit'],true))throw new RuntimeException();
    $db=RegistrationIntakeCScope::connect($mode==='uncertain-commit'?'CUncertainPDO':PDO::class);
    $gate=new CSyntheticGate();$scope=CFixture::scope((int)($_SERVER['HTTP_X_C_OWNER']??0));
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new RuntimeException();
    if($_SERVER['REQUEST_URI']==='/upload')$result=(new RegistrationIntakeEvidenceService($db,CFixture::codec(),$gate))->upload($scope,$_POST,$_FILES,$_SERVER);
    elseif($_SERVER['REQUEST_URI']==='/ocr') {
        $decoded=RegistrationIntakeJson::decode((string)file_get_contents('php://input',false,null,0,131073),'ocr');
        if(!$decoded['valid'])throw new RegistrationIntakePersistenceException('INTAKE_OCR_REQUEST_INVALID',$decoded['http_status']);
        $r=$decoded['data'];$engine=new CCheckingEngine($db,$gate,$scope,$r,$mode);
        $result=(new RegistrationIntakeOcr($db,CFixture::codec(),$mode==='disabled'?null:$gate,$engine))->extract($scope,$r);
        $result=['ocr'=>$result,'autofill'=>RegistrationIntakeAutofill::prepare($result)];
    }else throw new RuntimeException();
    echo json_encode(['ok'=>true,'result'=>$result],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}catch(RegistrationIntakePersistenceException $e){http_response_code($e->httpStatus);echo json_encode(['ok'=>false,'code'=>$e->reason]);}
catch(Throwable){http_response_code(503);echo '{"ok":false,"code":"C_FIXTURE_UNAVAILABLE"}';}
