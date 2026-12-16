<?php
declare(strict_types=1);
// Temporary loopback test helper only. Never part of the production payload.
header('Cache-Control: no-store, private');header('Content-Type: application/json');
if(PHP_SAPI!=='apache2handler'||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'
 ||($_SERVER['HTTP_HOST']??'')!=='127.0.0.1:33941'||($_SERVER['REQUEST_URI']??'')!=='/probe.php'
 ||($_SERVER['REQUEST_METHOD']??'')!=='POST'||isset($_SERVER['HTTP_ORIGIN'])
 ||!is_string(getenv('OROCONNECT_CLOSED_APACHE_TOKEN'))||strlen(getenv('OROCONNECT_CLOSED_APACHE_TOKEN'))!==64
 ||!hash_equals(getenv('OROCONNECT_CLOSED_APACHE_TOKEN'),$_SERVER['HTTP_X_OROCONNECT_PROBE']??'')){
 http_response_code(404);echo '{"status":"CLOSED_PROBE_NOT_ADMITTED"}';exit;
}
$checks=[];$phase='BOOTSTRAP';
function checked(bool $value,string $name):void{global $checks;if(!$value)throw new RuntimeException('COMPONENT_ASSERTION_FAILED');$checks[]=$name;}
try{
 $backend=getenv('OROCONNECT_CLOSED_BACKEND');
 if(!is_string($backend)||!is_dir($backend))throw new RuntimeException('BACKEND_REQUIRED');
 require $backend.'/config/UnifiedDevelopment.php';
 require $backend.'/services/RegistrationManualPhoto.php';
 $phase='CONFIGURATION';$c=UnifiedDevelopment::configuration();
 checked($c['environment']==='isolated-development'&&$c['db_port']===33975&&$c['production_enabled']===false
  &&$c['provider_dispatch_enabled']===false&&$c['mail_transport']==='fake','existing_fictional_isolation');
 if(($_POST['probe_mode']??null)==='pdo_diagnostic'&&$_FILES===[]){
  $phase='DATABASE_DIAGNOSTIC';$db=UnifiedDevelopment::database();
  echo json_encode(['status'=>'CLOSED_NATIVE_PDO_CONNECTION_PASS','php_sapi'=>PHP_SAPI,'database_connections'=>1,'database_writes'=>0,'production_changed'=>false]);exit;
 }
 $databaseOnly=($_POST['probe_mode']??null)==='database_ocr'&&$_FILES===[];
 if(!$databaseOnly){
 checked(PHP_SAPI==='apache2handler','actual_apache_php_sapi');
 foreach(['pdo_mysql','openssl','fileinfo','gd','mbstring']as $name)checked(extension_loaded($name),'native_extension_'.$name);
 $phase='MULTIPART';checked(array_keys($_FILES)===['photo']&&is_uploaded_file($_FILES['photo']['tmp_name']),'actual_apache_multipart_upload');
 $image=IdentityUploadService::inspect($_FILES['photo'],4000000,false);
 $manifest=json_decode(file_get_contents($c['private_root'].'/fixtures/manifest.json'),true,16,JSON_THROW_ON_ERROR);
 checked(hash_equals($manifest['manual_face_local']['sha256'],$image['hash']),'exact_synthetic_photo_only');
 $phase='CRYPTO';$cipher=UnifiedDevelopment::identityCipher();$binding=RegistrationManualPhoto::binding(str_repeat('a',32),1);
 $reference='uploads/id_verify/'.str_repeat('b',64).'.png';$sealed=$cipher->seal($image['bytes'],$reference,$binding);
 checked($sealed!==$image['bytes']&&hash_equals($image['bytes'],$cipher->open($sealed,$reference,$binding)),'native_aes_gcm_roundtrip');
 $refused=false;try{$cipher->open($sealed,$reference,['intake_id'=>str_repeat('a',32),'revision'=>1,'side'=>'front']);}catch(Throwable){$refused=true;}
 checked($refused,'identity_photo_domain_separation');
 }
 $phase='DATABASE';$db=UnifiedDevelopment::database();$db->exec('SET TRANSACTION READ ONLY');$db->beginTransaction();
 $q=$db->prepare("SELECT DATA_TYPE,COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registration_intake_revisions' AND COLUMN_NAME='id'");$q->execute();$column=$q->fetch(PDO::FETCH_ASSOC);
 checked($column['DATA_TYPE']==='bigint'&&str_contains($column['COLUMN_TYPE'],'unsigned'),'native_schema_parent_bigint_unsigned');
 $q=$db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='registration_intake_manual_photos' AND COLUMN_NAME IN ('revision_id','notice_sha256','content_sha256','storage_reference','retention_state')");
 checked((int)$q->fetchColumn()===5,'native_additive_photo_columns');$db->rollBack();
 $phase='TESSERACT';$tess=getenv('OROCONNECT_CLOSED_TESSERACT');
 checked(is_string($tess)&&is_file($tess)&&hash_equals(getenv('OROCONNECT_CLOSED_TESSERACT_SHA256'),hash_file('sha256',$tess)),'pinned_existing_tesseract');
 $p=proc_open([$tess,$c['private_root'].'/fixtures/national.png','stdout','--psm','6'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
 if(!is_resource($p))throw new RuntimeException('TESSERACT_PROCESS_REQUIRED');fclose($pipes[0]);
 $text=stream_get_contents($pipes[1],1048576);$err=stream_get_contents($pipes[2],65536);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($p);
 checked($code===0&&str_contains($text,'ANA'),'actual_tesseract_under_apache');unset($text,$err,$sealed,$cipher,$image,$c);
 echo json_encode(['status'=>'CLOSED_APACHE_COMPONENTS_PASS','checks'=>$checks,'php_sapi'=>PHP_SAPI,'php_version'=>PHP_VERSION,
  'database_connections'=>1,'database_writes'=>0,'resident_or_transaction_rows_read'=>0,'real_images_processed'=>0,
  'application_http_admission_tested'=>false,'production_ubuntu_tested'=>false,'native_android_tested'=>false,'genuine_emails_sent'=>0,'sms_sent'=>0,'production_changed'=>false]);
}catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();http_response_code(500);echo json_encode(['status'=>'CLOSED_APACHE_COMPONENT_STOP_PRESERVE','phase'=>$phase,'checks_passed'=>count($checks),'error_class'=>get_class($e),'safe_code'=>preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'UNCONFIRMED_NO_EXCEPTION_TEXT_PRINTED','sqlstate'=>$e instanceof PDOException&&preg_match('/^[A-Z0-9]{5}$/D',(string)$e->getCode())?$e->getCode():null,'driver_error'=>$e instanceof PDOException&&is_int($e->errorInfo[1]??null)?$e->errorInfo[1]:null,'source_file'=>basename($e->getFile()),'source_line'=>$e->getLine(),'production_changed'=>false]);}
