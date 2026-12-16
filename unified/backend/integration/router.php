<?php
declare(strict_types=1);
require_once __DIR__.'/Profile.php';
// No static fallback: an unknown profile/host cannot execute legacy PHP files.
try{Module01AProfile::root();}catch(Throwable){http_response_code(503);echo '{"success":false,"message":"Integration disabled.","data":{"code":"INTEGRATION_DISABLED"}}';exit;}
require_once __DIR__.'/Authorization.php';
require_once __DIR__.'/../services/RegistrationIntakeSubmissionService.php';
require_once __DIR__.'/../services/RegistrationIntakeAdminQueue.php';
require_once __DIR__.'/../services/RegistrationIntakeOcr.php';
require_once __DIR__.'/../services/RegistrationIntakeCorrections.php';
require_once __DIR__.'/../helpers/csrf.php';
require_once __DIR__.'/../helpers/admin.php';
require_once __DIR__.'/../controllers/AuthController.php';
require_once __DIR__.'/../controllers/RegistrationStatusController.php';
final class IntegrationAuthController extends AuthController
{
 protected static function deliverAdminOtp(string $to,#[SensitiveParameter] string $code):bool
 {
  // The admitted official basic scope uses the existing protected Gmail mail
  // transport. The local profile's fixture-only inbox must never intercept a
  // production administrator challenge. Parent mail admission still applies;
  // a failed send does not fall back to captured OTP or bypass administrator 2FA.
  if(BasicRegistrationProductionPolicy::active(Module01AProfile::config()))return parent::deliverAdminOtp($to,$code);
  return Module01AProfile::deliver($to,$code);
 }
}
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
$originConfig=Module01AProfile::config();
// Reuse the already admitted local host/origin composition. A separate fixed
// loopback list denied the explicit synthetic LAN transport at this inner gate.
$security=oroconnect_security_config();$allowedOrigins=array_merge([$security['api_origin']],$security['cors_origins']);
if($originConfig['environment']!=='isolated-development'&&!BasicRegistrationProductionPolicy::active($originConfig))$allowedOrigins=[RegistrationRuntimeConfiguration::load($originConfig)['trial']['api_origin']];
if(isset($_SERVER['HTTP_ORIGIN']) && !in_array($_SERVER['HTTP_ORIGIN'],$allowedOrigins,true)){http_response_code(403);exit;}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);$method=$_SERVER['REQUEST_METHOD']??'GET';
if($method==='GET' && $path==='/demo'){header('Content-Type: text/html; charset=utf-8');readfile(__DIR__.'/demo.html');exit;}
if($method==='GET' && $path==='/demo.js'){header('Content-Type: application/javascript');readfile(__DIR__.'/demo.js');exit;}
if(!str_starts_with($path,'/api/index.php/')){http_response_code(404);exit;}
$route=substr($path,strlen('/api/index.php/'));
try{
 oroconnect_session_start();
 if($method==='GET' && $route==='csrf-token')jsonResponse(true,'Security token.',['csrf_token'=>oroconnect_csrf_token()]);
 if($method==='GET'&&$route==='register/basic-capabilities'){
  if($_GET!==[])throw new RegistrationIntakePersistenceException('INTAKE_QUERY_INVALID',422);
  $basic=Module01AAuthorization::basicRuntime();$basic->assertBoundary(getDatabase());
  $view=$basic->capabilities()->publicView();
  require_once __DIR__.'/../services/RegistrationManualPhotoPolicy.php';
  if(RegistrationManualPhotoPolicy::current()!==null){$view['selfie_required']=true;$view['manual_photo_only']=true;$view['minimum_registration_client']=17;}
  header('Cache-Control: no-store, private');jsonResponse(true,'Basic registration capabilities.',$view);
 }
 if(in_array($method,['POST','PUT','PATCH','DELETE'],true))oroconnect_csrf_require();
 $db=getDatabase();
 // Normal fresh login/status does not require the retired intake trial grant.
 if($method==='POST' && $route==='login'){integrationBody('login');IntegrationAuthController::login();}
 if($method==='POST' && $route==='admin/auth/verify-otp'){integrationBody('admin_otp');IntegrationAuthController::verifyAdminOtp();}
 if($method==='POST' && $route==='admin/auth/resend-otp')IntegrationAuthController::resendAdminOtp();
 if($method==='POST' && $route==='logout'){IntegrationAuthController::logout();}
 if($method==='GET' && $route==='me')IntegrationAuthController::me();
 if($method==='GET' && $route==='registration/status')RegistrationStatusController::status();
 if(in_array($route,['admin/registration-intake/basic-capabilities','admin/registration-intake/basic-context','admin/registration-intake/basic-evidence','admin/registration-intake/basic-manual-photo','admin/registration-intake/basic-decision'],true)){
  $actor=oroconnect_require_admin();
  $basic=Module01AAuthorization::basicRuntime();$basic->authorizeReviewer($db,(int)$actor['id']);
  if($method==='GET'&&$route==='admin/registration-intake/basic-capabilities'){
   if($_GET!==[])throw new RegistrationIntakePersistenceException('INTAKE_QUERY_INVALID',422);
   jsonResponse(true,'Basic manual-review capabilities.',$basic->capabilities()->publicView());
  }
  if($method==='POST'&&$route==='admin/registration-intake/basic-decision'){
   $r=integrationBody('basic_manual_review');$decision=$basic->service($db)->decide((int)$actor['id'],(array)$r);
   require_once __DIR__.'/../services/CommittedServiceSmsDispatch.php';
   CommittedServiceSmsDispatch::registration($db,(int)$actor['id'],$decision);
   jsonResponse(true,'Manual registration decision recorded.',$decision);
  }
  if($method==='GET'&&$route==='admin/registration-intake/basic-context'){
   if(array_keys($_GET)!==['intake_id']||!is_string($_GET['intake_id']))throw new RegistrationIntakePersistenceException('INTAKE_QUERY_INVALID',422);
   jsonResponse(true,'Assigned manual review.',$basic->service($db)->context((int)$actor['id'],$_GET['intake_id']));
  }
  if($method==='GET'&&$route==='admin/registration-intake/basic-evidence'){
   $keys=array_keys($_GET);sort($keys);if($keys!==['evidence_id','intake_id']||!is_string($_GET['intake_id'])||!is_string($_GET['evidence_id']))throw new RegistrationIntakePersistenceException('INTAKE_QUERY_INVALID',422);
   $image=$basic->evidence($db,(int)$actor['id'],$_GET['intake_id'],$_GET['evidence_id']);
   header('Content-Type: '.$image['mime']);header('Cache-Control: no-store, private');header('Content-Disposition: inline');header('X-Content-Type-Options: nosniff');echo $image['bytes'];exit;
  }
  if($method==='GET'&&$route==='admin/registration-intake/basic-manual-photo'){
   $keys=array_keys($_GET);sort($keys);if($keys!==['intake_id','photo_id']||!is_string($_GET['intake_id'])||!is_string($_GET['photo_id']))throw new RegistrationIntakePersistenceException('INTAKE_QUERY_INVALID',422);
   RegistrationIntakePersistenceData::hex($_GET['photo_id'],32);
   $context=$basic->service($db)->context((int)$actor['id'],$_GET['intake_id']);
   if(($context['manual_photo']['photo_id']??null)!==$_GET['photo_id'])throw new RegistrationIntakePersistenceException('INTAKE_NOT_FOUND',404);
   $q=$db->prepare('SELECT p.*,r.revision FROM registration_intake_manual_photos p JOIN registration_intake_revisions r ON r.id=p.revision_id JOIN registration_intakes i ON i.id=r.intake_id WHERE i.public_id=? AND r.revision=i.current_revision AND p.public_id=?');$q->execute([$_GET['intake_id'],$_GET['photo_id']]);$photo=$q->fetch(PDO::FETCH_ASSOC);
   if(!$photo)throw new RegistrationIntakePersistenceException('INTAKE_NOT_FOUND',404);
   $bytes=RegistrationManualPhoto::bytes($photo,$_GET['intake_id'],(int)$photo['revision']);
   VerificationService::auditLogStrict($db,'registration_manual_photo_viewed',(int)$actor['id'],null,['intake_id'=>$_GET['intake_id'],'photo_id'=>$_GET['photo_id']]);
   header('Content-Type: '.$photo['mime']);header('Cache-Control: no-store, private');header('Content-Disposition: inline');header('X-Content-Type-Options: nosniff');echo $bytes;exit;
  }
  jsonResponse(false,'Method not allowed.',[],405);
 }
 if($method==='GET'&&$route==='registration/approval-outcome'){
  if($_GET!==[])throw new RegistrationIntakePersistenceException('INTAKE_QUERY_INVALID',422);
  $user=oroconnect_current_user();if(!$user||$user['role']!=='resident'||$user['verification_status']!=='verified')throw new RegistrationIntakePersistenceException('INTAKE_FRESH_RESIDENT_LOGIN_REQUIRED',403);
  require_once __DIR__.'/../services/kyc/RegistrationGenuineRuntime.php';
  $outcome=IntakeAutomaticApproval::freshLoginOutcome($db,new UnifiedRegistrationDatabaseBoundary(Module01AProfile::config()),(int)$user['id']);
  if(!CredentialVersion::current($db,(int)$user['id'],$outcome['auth_version']))throw new RegistrationIntakePersistenceException('INTAKE_SESSION_EXPIRED',401);
  unset($outcome['auth_version']);jsonResponse(true,'Committed approval status.',$outcome);
 }
 $gate=Module01AAuthorization::forRuntime();$codec=$gate->codec();$cipher=UnifiedDevelopment::identityCipher();$repo=new RegistrationIntakeRepository($db,$codec);$review=new RegistrationIntakeReviewService($db,$codec,$gate,$cipher);$submit=new RegistrationIntakeSubmissionService($db,$codec,$gate,$cipher);
 $corrections=new RegistrationIntakeCorrections($db,$codec,$gate,static function(int $actor)use($db):void{
  $c=Module01AProfile::config();
  if(BasicRegistrationProductionPolicy::active($c)){Module01AAuthorization::basicRuntime()->authorizeReviewer($db,$actor);return;}
  $ids=$c['environment']==='isolated-development'?($c['synthetic_reviewer_ids']??[]):RegistrationRuntimeConfiguration::load($c)['trial']['reviewer_user_ids'];
  if(!in_array($actor,$ids,true))throw new RegistrationIntakePersistenceException('INTAKE_REVIEWER_NOT_ASSIGNED',403);
 });
 if($method==='POST'&&$route==='admin/registration-intake/correction'){
  $actor=oroconnect_require_admin();$r=integrationBody('correction_request');
  if(!is_int($r->revision??null)||!is_array($r->fields??null)||!is_array($r->sides??null))throw new InvalidArgumentException();
  jsonResponse(true,'Scoped corrections requested; account remains pending.',$corrections->request($actor['id'],$r->intake_id,$r->revision,$r->request_id,$r->fields,$r->sides,$r->instruction));
 }
 if($method==='POST'&&$route==='register/intake/correction-begin'){
  $s=integrationScope();if(!isset($s['user_id']))throw new RegistrationIntakePersistenceException('INTAKE_AUTHENTICATED_OWNER_REQUIRED',403);
  $r=integrationBody('correction_begin');if(!is_int($r->revision??null))throw new InvalidArgumentException();
  $v=$corrections->begin($s['user_id'],$r->intake_id,$r->revision,$r->request_id,$r->upload_consent);
  $_SESSION['module01a_current']=['id'=>$v['intake_id'],'revision'=>$v['revision']];jsonResponse(true,'Same-account correction draft.',$v);
 }
 if($method==='POST'&&$route==='register/intake/retake'){
  $r=integrationBody('correction_begin');if(!is_int($r->revision??null))throw new InvalidArgumentException();
  $v=$corrections->retake(integrationScope(),$r->intake_id,$r->revision,$r->request_id,$r->upload_consent);
  $_SESSION['module01a_current']=['id'=>$v['intake_id'],'revision'=>$v['revision']];jsonResponse(true,'Fresh retake revision; old evidence preserved.',$v);
 }
 if($method==='POST'&&$route==='register/intake/resubmit'){
  $r=integrationBody('resubmit_verified');$v=$submit->resubmit(integrationScope(),json_encode($r,JSON_THROW_ON_ERROR));
  unset($_SESSION['module01a_current']);jsonResponse(true,'Same account remains pending; fresh verification required.',$v);
 }
 if(in_array($route,['admin/registration-intake/kyc-detail','admin/registration-intake/kyc-review'],true)){
  $actor=oroconnect_require_admin();$c=Module01AProfile::config();
  $synthetic=$c['environment']==='isolated-development';
  if($synthetic){
   require_once __DIR__.'/../services/kyc/RegistrationSyntheticRuntime.php';
   $service=RegistrationSyntheticRuntime::admin($db,$c,$actor['id']);
  }else{
   if($c['environment']!=='genuine-development')throw new RegistrationIntakePersistenceException('INTAKE_GENUINE_REVIEW_DISABLED',503);
   require_once __DIR__.'/../services/kyc/RegistrationGenuineRuntime.php';
   $service=RegistrationGenuineRuntime::admin($db,$c,RegistrationRuntimeConfiguration::load($c),$actor['id']);
  }
  if($method==='GET'&&$route==='admin/registration-intake/kyc-detail'){
   if(array_keys($_GET)!==['intake_id'])throw new RegistrationIntakePersistenceException('INTAKE_QUERY_INVALID',422);
   jsonResponse(true,'Scoped KYC review.',$service->detail($_GET['intake_id'])+['synthetic_only'=>$synthetic]);
  }
  if($method==='POST'&&$route==='admin/registration-intake/kyc-review'){
   $request=integrationBody('kyc_manual_review');jsonResponse(true,'Manual fallback recorded; no identity approval.',$service->record(get_object_vars($request)));
  }
  throw new RegistrationIntakePersistenceException('INTAKE_ROUTE_NOT_FOUND',404);
 }
 if($method==='GET' && $route==='register/intake-policy'){
  $owned=null;$s=integrationScope();if(isset($s['user_id'])){
   $q=$db->prepare('SELECT public_id FROM registration_intakes WHERE user_id=?');$q->execute([$s['user_id']]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);
   if(count($ids)!==1)throw new RegistrationIntakePersistenceException('INTAKE_OWNED_CASE_UNCERTAIN',409);$owned=$corrections->resume($s['user_id'],$ids[0]);
  }else{
   $q=$db->prepare("SELECT public_id FROM registration_intakes WHERE owner_session_hash=UNHEX(?) AND user_id IS NULL AND workflow_state IN ('draft','needs_input') AND initial_draft_expires_at>UTC_TIMESTAMP(6)");$q->execute([$s['session_hash']]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);
   if(count($ids)>1)throw new RegistrationIntakePersistenceException('INTAKE_OWNED_CASE_UNCERTAIN',409);if(count($ids)===1)$owned=$corrections->resumeScope($s,$ids[0]);
  }
  if($gate instanceof RegistrationGenuineIntakeAuthorization||$gate instanceof BasicRegistrationProductionRuntime)jsonResponse(true,'Approved registration policy.',$gate->policyView()+['owned_case'=>$owned]);
  if(($originConfig['localhost_demo']??null)===true)jsonResponse(true,'Local demonstration policy.',['schema_version'=>'registration-intake.v1','synthetic_only'=>true,'notices'=>$gate->notices(),
   'profiles'=>[['id_type'=>'national_id','profile_id'=>'synthetic-national-front','required_sides'=>['front']],['id_type'=>'drivers_license','profile_id'=>'synthetic-driver-front','required_sides'=>['front']],['id_type'=>'postal_id','profile_id'=>'synthetic-postal-provisional','required_sides'=>['front']]],'blocked_profiles'=>[],'owned_case'=>$owned,'automatic_activation'=>true,'otp_delivery'=>'private-local-inbox']);
  jsonResponse(true,'Synthetic policy only.',['schema_version'=>'registration-intake.v1','synthetic_only'=>true,'notices'=>$gate->notices(),
   'profiles'=>[['id_type'=>'national_id','profile_id'=>'synthetic-national-front','required_sides'=>['front']],['id_type'=>'drivers_license','profile_id'=>'synthetic-driver-front','required_sides'=>['front']]],'blocked_profiles'=>['postal_id'],'owned_case'=>$owned,'automatic_activation'=>false]);
 }
 if($method==='GET'&&$route==='register/manual-photo-policy'){
  if($_GET!==[])throw new RegistrationIntakePersistenceException('INTAKE_QUERY_INVALID',422);
  require_once __DIR__.'/../services/RegistrationManualPhotoPolicy.php';
  jsonResponse(true,'Manual photograph policy.',['manual_photo'=>RegistrationManualPhotoPolicy::publicView(RegistrationManualPhotoPolicy::current()),'automated_processing'=>false]);
 }
 if($method==='GET' && $route==='register/intake/synthetic-fixture'){
  if($gate instanceof RegistrationGenuineIntakeAuthorization||$gate instanceof BasicRegistrationProductionRuntime)throw new RegistrationIntakePersistenceException('INTAKE_SYNTHETIC_ROUTE_DISABLED',403);
  if(array_keys($_GET)!==['kind'] || !in_array($_GET['kind'],($originConfig['localhost_demo']??null)===true?['national','driver','postal']:['national','driver'],true))throw new RegistrationIntakePersistenceException('INTAKE_FIXTURE_INVALID',422);
  header('Content-Type: image/png');header('Content-Disposition: inline; filename="synthetic-not-an-id.png"');readfile(Module01AProfile::root().'/fixtures/'.$_GET['kind'].'.png');exit;
 }
 if($method==='POST' && $route==='register/intake'){
  $r=integrationBody('intake');$v=RegistrationIntakeFieldPolicy::validate($r,'intake');if(!$v['valid'])throw new RegistrationIntakeReviewValidationException($v['errors']);
  if($r->id_type==='postal_id'&&($originConfig['localhost_demo']??null)!==true&&!($gate instanceof RegistrationGenuineIntakeAuthorization||$gate instanceof BasicRegistrationProductionRuntime))throw new RegistrationIntakePersistenceException('INTAKE_PROFILE_NOT_READY',503);
  $n=$gate->notices()['upload_ocr'];if($r->upload_consent->notice_version!==$n['version'] || $r->upload_consent->notice_sha256!==$n['sha256'])throw new RegistrationIntakePersistenceException('INTAKE_SERVER_CONSENT_REQUIRED',403);
  $scope=integrationScope();if(!isset($scope['session_hash']))throw new RegistrationIntakePersistenceException('INTAKE_NEW_GUEST_REQUIRED',409);
  $value=$repo->transaction(fn()=>$repo->createDraft($scope['session_hash'],$r));$_SESSION['module01a_current']=['id'=>$value['intake_id'],'revision'=>$value['revision']];jsonResponse(true,'Draft created.',$value,201);
 }
 if($method==='POST' && $route==='register/intake/evidence')jsonResponse(true,'Registration evidence stored.',(new RegistrationIntakeEvidenceService($db,$codec,$gate,UnifiedDevelopment::identityCipher()))->upload(integrationScope(),$_POST,$_FILES,$_SERVER),201);
 if($method==='POST'&&$route==='register/intake/manual-photo'){
  require_once __DIR__.'/../services/RegistrationManualPhoto.php';
  jsonResponse(true,'Photograph stored for manual staff review.',(new RegistrationManualPhoto($db,$codec,$gate,$cipher))->upload(integrationScope(),$_POST,$_FILES,$_SERVER),201);
 }
 if($method==='POST' && $route==='register/intake/extract'){
  $r=integrationBody('ocr');$scope=integrationScope();session_write_close();
  $value=(new RegistrationIntakeOcr($db,$codec,$gate,new RegistrationIntakeTesseractEngine(Module01AProfile::config()['tesseract_binary']??'C:/Program Files/Tesseract-OCR/tesseract.exe'),UnifiedDevelopment::identityCipher(),($gate instanceof RegistrationGenuineIntakeAuthorization||$gate instanceof BasicRegistrationProductionRuntime)?$gate->parser():null))->extract($scope,$r);
  jsonResponse(true,'OCR requires resident review.',['ocr'=>$value,'autofill'=>RegistrationIntakeAutofill::prepare($value)]);
 }
 if($method==='GET' && $route==='register/intake/review'){
  if(array_keys($_GET)!==['intake_id'])throw new RegistrationIntakePersistenceException('INTAKE_QUERY_INVALID',422);
  $scope=integrationScope();$revision=$repo->transaction(fn()=>(int)$repo->owned($scope,$_GET['intake_id'])['current_revision']);
  $_SESSION['module01a_current']=['id'=>$_GET['intake_id'],'revision'=>$revision];
  jsonResponse(true,'Owned review.',$review->view($scope,$_GET['intake_id'],$revision));
 }
 if($method==='POST' && $route==='register/intake/review'){
  $r=integrationBody('review');$value=$review->save(integrationScope(),$r);$prepared=$submit->prepare(integrationScope(),$r->intake_id,$r->revision);jsonResponse(true,'Confirmed review, not submission.',$value+$prepared);
 }
 if($method==='POST' && in_array($route,['register/email-otp/request','register/email-otp/verify'],true)){
  $r=integrationBody(str_ends_with($route,'request')?'otp_request':'otp_verify');[$current,$view]=integrationCurrent($review);
  // Step 2: the proof binds to this owned draft and the submitted email (no prior review).
  if(!is_string($r->email??null))throw new RegistrationIntakePersistenceException('INTAKE_OTP_DESTINATION_INVALID',422);
  $email=RegistrationEmailOtpService::normalizeEmail($r->email);
  $binding=property_exists($r,'registration_challenge_id')?['registration_challenge_id'=>$r->registration_challenge_id,'registration_attempt_id'=>$r->registration_attempt_id??null]:[];
  if(str_ends_with($route,'request'))$v=$submit->requestOtp(integrationScope(),$current['id'],$current['revision'],bin2hex(random_bytes(16)),$binding,$email);
  else{if(!is_string($r->otp??null))throw new RegistrationIntakePersistenceException('INTAKE_OTP_INVALID',422);$v=$submit->verifyOtp(integrationScope(),$current['id'],$current['revision'],bin2hex(random_bytes(16)),$binding,$r->otp,$email);}
  jsonResponse($v['ok'],$v['ok']?'Verification step recorded.':($v['error']??'Verification unavailable.'),$v,$v['ok']?200:($v['status']??503));
 }
 if($method==='POST' && $route==='register/intake/submit'){
  $r=integrationBody('submit');$value=$submit->submit(integrationScope(),json_encode($r,JSON_THROW_ON_ERROR));
  // Revoke anonymous state after definitive commit; never grant a full session.
  unset($_SESSION['module01a_owner'],$_SESSION['module01a_current']);jsonResponse(true,'Pending registration recorded. Sign in to view status.',$value,201);
 }
 if($method==='POST'&&$route==='register/intake/cancel'){
  $r=integrationBody('intake_cancel');if(!is_int($r->revision??null)||$r->revision<1||!is_string($r->intake_id??null)||!is_string($r->request_id??null))throw new RegistrationIntakePersistenceException('INTAKE_REQUEST_INVALID',422);
  $value=$submit->cancelDraft(integrationScope(),$r->intake_id,$r->revision,$r->request_id);
  unset($_SESSION['module01a_owner'],$_SESSION['module01a_current']);jsonResponse(true,'Draft retired; evidence preserved.',$value);
 }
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
catch(RegistrationKycException $e){jsonResponse(false,'Registration verification was not accepted.',['code'=>$e->reason],$e->httpStatus);}
catch(Throwable $e){
 // Local diagnostics disclose a fixed code location, never requests, evidence,
 // exception messages (which can contain SQL values), credentials or OTPs.
 error_log(json_encode(['event'=>'LOCAL_INTEGRATION_UNAVAILABLE','class'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine()]));
 jsonResponse(false,'Registration operation unavailable.',['code'=>'INTEGRATION_UNAVAILABLE'],503);
}
