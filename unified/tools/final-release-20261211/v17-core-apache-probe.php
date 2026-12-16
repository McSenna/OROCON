<?php
declare(strict_types=1);
// Temporary loopback-only component check; never part of the application payload.
header('Content-Type: application/json');header('Cache-Control: no-store, private');
$token=getenv('OROCONNECT_CLOSED_TOKEN');
if(PHP_SAPI!=='apache2handler'||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'
 ||($_SERVER['HTTP_HOST']??'')!=='127.0.0.1:33941'||($_SERVER['REQUEST_URI']??'')!=='/probe.php'
 ||($_SERVER['REQUEST_METHOD']??'')!=='POST'||isset($_SERVER['HTTP_ORIGIN'])
 ||!is_string($token)||strlen($token)!==64||!hash_equals($token,$_SERVER['HTTP_X_OROCONNECT_PROBE']??'')){
 http_response_code(404);echo '{"status":"CLOSED_NOT_ADMITTED"}';exit;
}
$checks=[];$phase='BOOTSTRAP';
function v17check(bool $v,string $name):void{global $checks;if(!$v)throw new RuntimeException('CORE_COMPONENT_ASSERTION_FAILED');$checks[]=$name;}
try{
 $backend='/opt/oroconnect-official-release-20261211-v17-r1/backend';
 preg_match('/^Uid:\s+(\d+)/m',(string)file_get_contents('/proc/self/status'),$uid);
 v17check(isset($uid[1])&&(int)$uid[1]===33,'actual_apache_process_uid33');
 require $backend.'/vendor/autoload.php';require $backend.'/config/UnifiedDevelopment.php';
 $phase='PRIVATE_CORE_CONFIGURATION';$c=UnifiedDevelopment::configuration();
 v17check(CoreReleasePolicy::active($c)&&!BasicRegistrationProductionPolicy::active($c),'existing_core_configuration_loads_under_actual_apache');
 foreach(CoreReleasePolicy::DISABLED as $key)v17check(($c[$key]??null)===false,'preserved_'.$key);
 v17check(CoreReleasePolicy::blocked('register/intake')&&CoreReleasePolicy::blocked('register/intake/manual-photo'),'public_identity_admission_remains_restricted');
 $phase='CORE_DEPENDENCIES';
 foreach(['pdo_mysql','openssl','fileinfo','gd','mbstring']as $name)v17check(extension_loaded($name),'native_'.$name);
 foreach(['PHPMailer\\PHPMailer\\PHPMailer','setasign\\Fpdi\\Tcpdf\\Fpdi','TCPDF']as $name)
  v17check(class_exists($name),'packaged_core_dependency_'.$name);
 $phase='FICTIONAL_MULTIPART';
 v17check(array_keys($_FILES)===['image']&&($_FILES['image']['error']??null)===UPLOAD_ERR_OK
  &&is_uploaded_file($_FILES['image']['tmp_name']),'actual_apache_uploaded_file');
 $bytes=file_get_contents($_FILES['image']['tmp_name']);
 v17check(is_string($bytes)&&strlen($bytes)<=100000
  &&hash_equals((string)getenv('OROCONNECT_CLOSED_FIXTURE_SHA256'),hash('sha256',$bytes)),'only_exact_fictional_fixture_processed');
 v17check((new finfo(FILEINFO_MIME_TYPE))->buffer($bytes)==='image/png','native_uploaded_file_mime');
 $im=imagecreatefromstring($bytes);v17check($im!==false&&imagesx($im)===1300&&imagesy($im)===480,'native_gd_fictional_image_decode');
 imagedestroy($im);unset($bytes,$im);
 $phase='READ_ONLY_CORE_PDO';$db=UnifiedDevelopment::database();
 $db->exec('SET TRANSACTION READ ONLY');$db->beginTransaction();
 $q=$db->query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('users','residents','appointments','complaints','document_requests')");
 $tables=$q->fetchAll(PDO::FETCH_KEY_PAIR);$db->rollBack();
 v17check(count($tables)===5&&count(array_filter($tables,fn($v)=>strcasecmp((string)$v,'InnoDB')===0))===5,'existing_five_core_tables_present_innodb');
 $phase='ADMIN_ENTRY';$index='/opt/oroconnect-official-release-20261211-v17-r1/public/index.html';
 v17check(is_readable($index)&&hash_equals((string)getenv('OROCONNECT_CLOSED_ADMIN_SHA256'),hash_file('sha256',$index)),'exact_official_admin_entry_readable_by_apache');
 unset($c,$tables);
 echo json_encode(['status'=>'V17_NATIVE_CLOSED_APACHE_COMPONENTS_PASS','scope'=>'core-services-registration-and-sms-postponed',
  'checks'=>$checks,'checks_passed'=>count($checks),'php_sapi'=>PHP_SAPI,'php_version'=>PHP_VERSION,
  'apache_process_uid'=>(int)$uid[1],'database_connections'=>1,'database_writes'=>0,
  'resident_or_transaction_rows_read'=>0,'public_registration_enabled'=>false,
  'registration_components_executed'=>false,'ocr_executed'=>false,'production_identity_key_read'=>false,
  'genuine_emails_sent'=>0,'sms_sent'=>0,'authenticated_workflows_tested'=>false,
  'native_android_tested'=>false,'production_release_switched'=>false,'production_changed'=>false]);
}catch(Throwable $e){
 if(isset($db)&&$db->inTransaction())$db->rollBack();http_response_code(500);
 echo json_encode(['status'=>'V17_NATIVE_CLOSED_APACHE_STOP_PRESERVE','phase'=>$phase,'checks_passed'=>count($checks),
  'safe_code'=>preg_match('/^[A-Z0-9_]{1,120}$/D',$e->getMessage())?$e->getMessage():'NATIVE_CORE_COMPONENT_FAILURE',
  'error_class'=>get_class($e),'sqlstate'=>$e instanceof PDOException?(string)$e->getCode():null,
  'driver_error'=>$e instanceof PDOException&&is_int($e->errorInfo[1]??null)?$e->errorInfo[1]:null,
  'production_changed'=>false,'credentials_printed'=>false]);
}
