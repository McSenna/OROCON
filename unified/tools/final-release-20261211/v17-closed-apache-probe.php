<?php
declare(strict_types=1);
// Private one-shot SAPI probe. Never included in the official runtime payload.
header('Content-Type: application/json');header('Cache-Control: no-store, private');
$token=getenv('OROCONNECT_CLOSED_TOKEN');
if(PHP_SAPI!=='apache2handler'||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'
 ||($_SERVER['HTTP_HOST']??'')!=='127.0.0.1:33941'||($_SERVER['REQUEST_URI']??'')!=='/probe.php'
 ||($_SERVER['REQUEST_METHOD']??'')!=='POST'||isset($_SERVER['HTTP_ORIGIN'])
 ||!is_string($token)||strlen($token)!==64||!hash_equals($token,$_SERVER['HTTP_X_OROCONNECT_PROBE']??'')){
 http_response_code(404);echo '{"status":"CLOSED_NOT_ADMITTED"}';exit;
}
$checks=[];$phase='BOOTSTRAP';
function v17check(bool $v,string $name):void{global $checks;if(!$v)throw new RuntimeException('CLOSED_ASSERTION_FAILED');$checks[]=$name;}
try{
 $backend='/opt/oroconnect-official-release-20261211-v17-r1/backend';
 preg_match('/^Uid:\s+(\d+)/m',(string)file_get_contents('/proc/self/status'),$uid);
 v17check(isset($uid[1])&&(int)$uid[1]===33,'actual_apache_process_uid33');
 require $backend.'/vendor/autoload.php';require $backend.'/config/UnifiedDevelopment.php';
 require $backend.'/services/RegistrationManualPhoto.php';
 $phase='PRIVATE_CONFIGURATION';$c=UnifiedDevelopment::configuration();
 v17check(CoreReleasePolicy::active($c)&&!BasicRegistrationProductionPolicy::active($c),'existing_core_configuration_loads_under_actual_apache');
 foreach(CoreReleasePolicy::DISABLED as $key)v17check(($c[$key]??null)===false,'preserved_'.$key);
 v17check(CoreReleasePolicy::blocked('register/intake')&&CoreReleasePolicy::blocked('register/intake/manual-photo'),'public_identity_admission_remains_restricted');
 $phase='EXTENSIONS';foreach(['pdo_mysql','openssl','fileinfo','gd','mbstring']as $name)v17check(extension_loaded($name),'native_'.$name);
 $phase='MULTIPART';v17check(array_keys($_FILES)===['image']&&is_uploaded_file($_FILES['image']['tmp_name']),'actual_apache_uploaded_file');
 $image=IdentityUploadService::inspect($_FILES['image'],4000000,false);
 v17check(is_string(getenv('OROCONNECT_CLOSED_FIXTURE_SHA256'))&&hash_equals(getenv('OROCONNECT_CLOSED_FIXTURE_SHA256'),$image['hash']),'only_exact_fictional_fixture_processed');
 $phase='EPHEMERAL_CRYPTO';$key=random_bytes(32);$cipher=new IdentityEvidenceCipher($key,'fictional-native-sapi');
 $id=str_repeat('a',32);$ref='uploads/id_verify/'.str_repeat('b',64).'.png';$binding=RegistrationManualPhoto::binding($id,1);
 $sealed=$cipher->seal($image['bytes'],$ref,$binding);
 v17check($sealed!==$image['bytes']&&hash_equals($image['bytes'],$cipher->open($sealed,$ref,$binding)),'native_ordinary_photo_crypto_roundtrip_with_ephemeral_fixture_key');
 $denied=false;try{$cipher->open($sealed,$ref,['intake_id'=>$id,'revision'=>1,'side'=>'front']);}catch(Throwable){$denied=true;}
 v17check($denied,'id_and_ordinary_photo_encryption_domains_separated');
 $phase='READ_ONLY_PDO';$db=UnifiedDevelopment::database();$db->exec('SET TRANSACTION READ ONLY');$db->beginTransaction();
 $q=$db->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registration_intake_revisions' AND COLUMN_NAME='id'");
 $type=strtolower((string)$q->fetchColumn());v17check(in_array($type,['bigint unsigned','bigint(20) unsigned'],true),'native_apache_pdo_parent_schema_compatible');
 $q=$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registration_intake_manual_photos'");$photoTable=(int)$q->fetchColumn();
 v17check(in_array($photoTable,[0,1],true),'bounded_registration_photo_migration_state');$db->rollBack();
 $phase='NATIVE_TESSERACT';$tess='/usr/bin/tesseract';
 v17check(hash_equals(getenv('OROCONNECT_CLOSED_TESSERACT_SHA256'),hash_file('sha256',$tess)),'exact_installed_tesseract');
 $p=proc_open([$tess,$_FILES['image']['tmp_name'],'stdout','--psm','6'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
 if(!is_resource($p))throw new RuntimeException('CLOSED_TESSERACT_PROCESS_REQUIRED');fclose($pipes[0]);
 $text=stream_get_contents($pipes[1],65536);$err=stream_get_contents($pipes[2],65536);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($p);
 v17check($exit===0&&str_contains(strtoupper($text),'ANA')&&str_contains(strtoupper($text),'FICTIONAL'),'genuine_tesseract_under_apache_on_fictional_text');
 $phase='ADMIN_ASSETS';$index='/opt/oroconnect-official-release-20261211-v17-r1/public/index.html';
 v17check(is_readable($index)&&hash_equals(getenv('OROCONNECT_CLOSED_ADMIN_SHA256'),hash_file('sha256',$index)),'exact_official_admin_entry_readable_by_apache');
 unset($key,$cipher,$sealed,$image,$text,$err,$c);
 echo json_encode(['status'=>'V17_NATIVE_CLOSED_APACHE_COMPONENTS_PASS','checks'=>$checks,'checks_passed'=>count($checks),
  'php_sapi'=>PHP_SAPI,'php_version'=>PHP_VERSION,'apache_process_uid'=>(int)$uid[1],
  'production_configuration_changed'=>false,'public_registration_enabled'=>false,'registration_photo_migration_applied'=>$photoTable===1,
  'database_connections'=>1,'database_writes'=>0,'resident_or_transaction_rows_read'=>0,'real_identity_images_processed'=>0,
  'production_identity_key_read'=>false,'genuine_emails_sent'=>0,'sms_sent'=>0,
  'full_registration_http_tested'=>false,'native_android_tested'=>false,'production_release_switched'=>false]);
}catch(Throwable $e){
 if(isset($db)&&$db->inTransaction())$db->rollBack();http_response_code(500);
 echo json_encode(['status'=>'V17_NATIVE_CLOSED_APACHE_STOP_PRESERVE','phase'=>$phase,'checks_passed'=>count($checks),
  'safe_code'=>preg_match('/^[A-Z0-9_]{1,120}$/D',$e->getMessage())?$e->getMessage():'NATIVE_COMPONENT_FAILURE',
  'error_class'=>get_class($e),'sqlstate'=>$e instanceof PDOException?(string)$e->getCode():null,
  'driver_error'=>$e instanceof PDOException&&is_int($e->errorInfo[1]??null)?$e->errorInfo[1]:null,
  'production_changed'=>false,'credentials_printed'=>false]);
}
