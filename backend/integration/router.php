<?php
declare(strict_types=1);
require_once __DIR__.'/Profile.php';
// No static fallback: an unknown profile/host cannot execute legacy PHP files.
try{Module01AProfile::root();}catch(Throwable){http_response_code(503);echo '{"success":false,"message":"Integration disabled.","data":{"code":"INTEGRATION_DISABLED"}}';exit;}
require_once __DIR__.'/Authorization.php';
require_once __DIR__.'/../services/RegistrationIntakeSubmissionService.php';
require_once __DIR__.'/../services/RegistrationIntakeAdminQueue.php';
require_once __DIR__.'/../services/RegistrationIntakeOcr.php';
require_once __DIR__.'/../helpers/csrf.php';
require_once __DIR__.'/../helpers/admin.php';
require_once __DIR__.'/../controllers/AuthController.php';
require_once __DIR__.'/../controllers/RegistrationStatusController.php';
final class IntegrationAuthController extends AuthController
{protected static function deliverAdminOtp(string $to,#[SensitiveParameter] string $code):bool{return Module01AProfile::deliver($to,$code);}}
function integrationBody(string $op):stdClass{
 $length=$_SERVER['CONTENT_LENGTH']??'0';if(!ctype_digit($length)||(int)$length>131072)throw new RegistrationIntakePersistenceException('REQUEST_TOO_LARGE',413);
 $s=file_get_contents('php://input',false,null,0,131073);$r=RegistrationIntakeJson::decode($s,$op,$_SERVER['CONTENT_TYPE']??'');
 if(!$r['valid'])jsonResponse(false,'Review the request fields.',['code'=>$r['code'],'errors'=>$r['errors']],$r['http_status']);return $r['data'];
}
function integrationScope():array{
 oroconnect_session_start();
 if(isset($_SESSION['registration_status_user_id'])){
  $uid=$_SESSION['registration_status_user_id'];if(!is_int($uid)||!CredentialVersion::current(getDatabase(),$uid,$_SESSION['auth_version']??null)||time()-(int)($_SESSION['registration_status_issued_at']??0)>=1800)throw new RegistrationIntakePersistenceException('INTAKE_SESSION_EXPIRED',401);
  return ['user_id'=>$uid];
 }
 if(!isset($_SESSION['module01a_owner']))$_SESSION['module01a_owner']=bin2hex(random_bytes(32));
 return ['session_hash'=>hash('sha256',$_SESSION['module01a_owner'])];
}
function integrationCurrent(RegistrationIntakeReviewService $review):array{
 $current=$_SESSION['module01a_current']??null;if(!is_array($current))throw new RegistrationIntakePersistenceException('INTAKE_REQUIRED',409);
 $view=$review->view(integrationScope(),$current['id'],$current['revision']);return [$current,$view];
}
oroconnect_security_headers();
if(isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN']!==Module01AProfile::ORIGIN){http_response_code(403);exit;}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);$method=$_SERVER['REQUEST_METHOD']??'GET';
if($method==='GET' && $path==='/demo'){header('Content-Type: text/html; charset=utf-8');readfile(__DIR__.'/demo.html');exit;}
if($method==='GET' && $path==='/demo.js'){header('Content-Type: application/javascript');readfile(__DIR__.'/demo.js');exit;}
if(!str_starts_with($path,'/api/index.php/')){http_response_code(404);exit;}
$route=substr($path,strlen('/api/index.php/'));
try{
 oroconnect_session_start();
 if($method==='GET' && $route==='csrf-token')jsonResponse(true,'Security token.',['csrf_token'=>oroconnect_csrf_token()]);
 if(in_array($method,['POST','PUT','PATCH','DELETE'],true))oroconnect_csrf_require();
 $db=getDatabase();$gate=new Module01AAuthorization();$codec=$gate->codec();$repo=new RegistrationIntakeRepository($db,$codec);$review=new RegistrationIntakeReviewService($db,$codec,$gate);$submit=new RegistrationIntakeSubmissionService($db,$codec,$gate);
 if($method==='GET' && $route==='register/intake-policy'){
  jsonResponse(true,'Synthetic policy only.',['schema_version'=>'registration-intake.v1','synthetic_only'=>true,'notices'=>$gate->notices(),
   'profiles'=>[['id_type'=>'national_id','profile_id'=>'synthetic-national-front','required_sides'=>['front']],['id_type'=>'drivers_license','profile_id'=>'synthetic-driver-front','required_sides'=>['front']]],'blocked_profiles'=>['postal_id'],'automatic_activation'=>false]);
 }
 if($method==='GET' && $route==='register/intake/synthetic-fixture'){
  if(array_keys($_GET)!==['kind'] || !in_array($_GET['kind'],['national','driver'],true))throw new RegistrationIntakePersistenceException('INTAKE_FIXTURE_INVALID',422);
  header('Content-Type: image/png');header('Content-Disposition: inline; filename="synthetic-not-an-id.png"');readfile(Module01AProfile::root().'/fixtures/'.$_GET['kind'].'.png');exit;
 }
 if($method==='POST' && $route==='register/intake'){
  $r=integrationBody('intake');$v=RegistrationIntakeFieldPolicy::validate($r,'intake');if(!$v['valid'])throw new RegistrationIntakeReviewValidationException($v['errors']);
  if($r->id_type==='postal_id')throw new RegistrationIntakePersistenceException('INTAKE_PROFILE_NOT_READY',503);
  $n=$gate->notices()['upload_ocr'];if($r->upload_consent->notice_version!==$n['version'] || $r->upload_consent->notice_sha256!==$n['sha256'])throw new RegistrationIntakePersistenceException('INTAKE_SERVER_CONSENT_REQUIRED',403);
  $scope=integrationScope();if(!isset($scope['session_hash']))throw new RegistrationIntakePersistenceException('INTAKE_NEW_GUEST_REQUIRED',409);
  $value=$repo->transaction(fn()=>$repo->createDraft($scope['session_hash'],$r));$_SESSION['module01a_current']=['id'=>$value['intake_id'],'revision'=>$value['revision']];jsonResponse(true,'Draft created.',$value,201);
 }
 if($method==='POST' && $route==='register/intake/evidence')jsonResponse(true,'Synthetic evidence stored.',(new RegistrationIntakeEvidenceService($db,$codec,$gate))->upload(integrationScope(),$_POST,$_FILES,$_SERVER),201);
 if($method==='POST' && $route==='register/intake/extract'){
  $r=integrationBody('ocr');$scope=integrationScope();session_write_close();
  $value=(new RegistrationIntakeOcr($db,$codec,$gate,new RegistrationIntakeTesseractEngine('C:/Program Files/Tesseract-OCR/tesseract.exe')))->extract($scope,$r);
  jsonResponse(true,'OCR requires resident review.',['ocr'=>$value,'autofill'=>RegistrationIntakeAutofill::prepare($value)]);
 }
 if($method==='GET' && $route==='register/intake/review'){
  if(array_keys($_GET)!==['intake_id'])throw new RegistrationIntakePersistenceException('INTAKE_QUERY_INVALID',422);
  jsonResponse(true,'Owned review.',$review->view(integrationScope(),$_GET['intake_id'],1));
 }
 if($method==='POST' && $route==='register/intake/review'){
  $r=integrationBody('review');$value=$review->save(integrationScope(),$r);$prepared=$submit->prepare(integrationScope(),$r->intake_id,$r->revision);jsonResponse(true,'Confirmed review, not submission.',$value+$prepared);
 }
 if($method==='POST' && in_array($route,['register/email-otp/request','register/email-otp/verify'],true)){
  $r=integrationBody(str_ends_with($route,'request')?'otp_request':'otp_verify');[$current,$view]=integrationCurrent($review);
  if(!is_string($r->email??null) || ($view['reviewed_details']['email']??null)!==RegistrationEmailOtpService::normalizeEmail($r->email))throw new RegistrationIntakePersistenceException('INTAKE_OTP_DESTINATION_MISMATCH',422);
  $binding=property_exists($r,'registration_challenge_id')?['registration_challenge_id'=>$r->registration_challenge_id,'registration_attempt_id'=>$r->registration_attempt_id??null]:[];
  if(str_ends_with($route,'request'))$v=$submit->requestOtp(integrationScope(),$current['id'],$current['revision'],bin2hex(random_bytes(16)),$binding);
  else{if(!is_string($r->otp??null))throw new RegistrationIntakePersistenceException('INTAKE_OTP_INVALID',422);$v=$submit->verifyOtp(integrationScope(),$current['id'],$current['revision'],bin2hex(random_bytes(16)),$binding,$r->otp);}
  jsonResponse($v['ok'],$v['ok']?'Verification step recorded.':($v['error']??'Verification unavailable.'),$v,$v['ok']?200:($v['status']??503));
 }
 if($method==='POST' && $route==='register/intake/submit'){
  $r=integrationBody('submit');$value=$submit->submit(integrationScope(),json_encode($r,JSON_THROW_ON_ERROR));
  // Revoke anonymous state after definitive commit; never grant a full session.
  unset($_SESSION['module01a_owner'],$_SESSION['module01a_current']);jsonResponse(true,'Pending registration recorded. Sign in to view status.',$value,201);
 }
 if($method==='POST' && $route==='login'){integrationBody('login');IntegrationAuthController::login();}
 if($method==='POST' && $route==='admin/auth/verify-otp'){integrationBody('admin_otp');IntegrationAuthController::verifyAdminOtp();}
 if($method==='POST' && $route==='logout'){IntegrationAuthController::logout();}
 if($method==='GET' && $route==='me')IntegrationAuthController::me();
 if($method==='GET' && $route==='registration/status')RegistrationStatusController::status();
 if($method==='GET' && $route==='admin/registration-intake/queue')jsonResponse(true,'Pending queue.',(new RegistrationIntakeAdminQueue($db,$codec,$gate))->list());
 if($method==='GET' && in_array($route,['admin/registration-intake/detail','admin/registration-intake/preview'],true)){
  if(array_keys($_GET)!==['intake_id'])throw new RegistrationIntakePersistenceException('INTAKE_QUERY_INVALID',422);$v=(new RegistrationIntakeAdminQueue($db,$codec,$gate))->detail($_GET['intake_id']);
  if(str_ends_with($route,'preview')){header('Content-Type: text/html; charset=utf-8');echo RegistrationIntakeAdminQueue::preview($v);exit;}jsonResponse(true,'Pending detail.',$v);
 }
 if($method==='POST' && in_array($route,['face/review/approve','face/review/reject','face/review/begin','face/review/resolve-registration','admin/auto-approval/reinstate','face/verify'],true)){
  $admin=str_starts_with($route,'face/review/') || str_starts_with($route,'admin/');if($admin)oroconnect_require_admin();else oroconnect_require_session_user_id();
  $r=integrationBody('legacy_mutation');$id=str_starts_with($route,'face/review/')?($r->verification_id??null):($r->user_id??null);
  if(!is_int($id)||$id<1)throw new RegistrationIntakePersistenceException('INTAKE_LEGACY_ID_INVALID',422);
  $q=$db->prepare(str_starts_with($route,'face/review/')?'SELECT id FROM registration_intakes WHERE verification_log_id=?':'SELECT id FROM registration_intakes WHERE user_id=?');$q->execute([$id]);
  if($q->fetchColumn()!==false)throw new RegistrationIntakePersistenceException('INTAKE_LEGACY_MUTATION_BLOCKED',403);
  if($route==='face/review/begin'){require_once __DIR__.'/../controllers/VerificationReviewController.php';VerificationReviewController::begin();}
  // No provider-enabled legacy mutation is exposed by this synthetic dispatcher.
  throw new RegistrationIntakePersistenceException('INTEGRATION_LEGACY_MUTATION_UNAVAILABLE',403);
 }
 if($method==='POST' && $route==='register')throw new RegistrationIntakePersistenceException('INTAKE_PROTOCOL_REQUIRED',422);
 throw new RegistrationIntakePersistenceException('INTEGRATION_ROUTE_NOT_FOUND',404);
}catch(RegistrationIntakeReviewValidationException $e){jsonResponse(false,'Review the request fields.',['code'=>'VALIDATION_FAILED','errors'=>$e->errors],422);}
catch(InvalidArgumentException){jsonResponse(false,'Review the request metadata.',['code'=>'INTAKE_METADATA_INVALID'],422);}
catch(RegistrationIntakePersistenceException $e){jsonResponse(false,'Registration operation was not accepted.',['code'=>$e->reason],$e->httpStatus);}
catch(Throwable){jsonResponse(false,'Synthetic integration unavailable.',['code'=>'INTEGRATION_UNAVAILABLE'],503);}
