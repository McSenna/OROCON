<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(78);
// Private keys, passwords and captured codes: owner-only files on POSIX (Windows uses the launcher's ACL).
if(PHP_OS_FAMILY!=='Windows')umask(0077);
foreach(['pdo_mysql','gd','intl','curl','mbstring','fileinfo']as $extension)if(!extension_loaded($extension))throw new RuntimeException('Run with -c tools/localhost-demo/php.ini (Windows) or php.linux.ini; missing extension: '.$extension);
$base=dirname(__DIR__,2);$root=require __DIR__.'/local-root.php';
foreach(['','inbox','private-images','scratch','raw','fixtures','sessions','pdf-scratch','pdfs']as $dir){$p=$root.($dir===''?'':'/'.$dir);if(!is_dir($p)&&!mkdir($p,0700,true))throw new RuntimeException('Private directory unavailable.');}
$path=$root.'/configuration.json';
if(is_file($path)){$c=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);$accounts=json_decode(file_get_contents($root.'/accounts.json'),true,16,JSON_THROW_ON_ERROR);$admin=$accounts['admin']['id'];goto finalize;}
$db=new PDO('mysql:host=127.0.0.1;port=3306;dbname=oroconnect_local_demo;charset=utf8mb4','root',getenv('OROCONNECT_LOCAL_ROOT_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
if((int)$db->query('SELECT @@port')->fetchColumn()!==3306||$db->query('SELECT DATABASE()')->fetchColumn()!=='oroconnect_local_demo')throw new RuntimeException('Wrong local database.');
// This initializer is for the imported empty demo schema. Never reset data.
foreach(['users','residents','document_requests','complaints','appointments']as $t)if((int)$db->query('SELECT COUNT(*) FROM '.$t)->fetchColumn()!==0)throw new RuntimeException('Nonempty demo: review records before initializing. No records changed.');
$password=bin2hex(random_bytes(24));
$db->exec("CREATE USER IF NOT EXISTS 'oc_local_demo'@'127.0.0.1' IDENTIFIED BY ".$db->quote($password));
$db->exec("ALTER USER 'oc_local_demo'@'127.0.0.1' IDENTIFIED BY ".$db->quote($password));
$db->exec("GRANT SELECT,INSERT,UPDATE,DELETE ON oroconnect_local_demo.* TO 'oc_local_demo'@'127.0.0.1'");
$accounts=[];$db->beginTransaction();
foreach(['admin','finance','cashier','resident','other_resident']as $role){$pass=bin2hex(random_bytes(16));$email=$role.'@fixture.invalid';$q=$db->prepare("INSERT INTO users(name,email,password,phone_number,role,verification_status) VALUES(?,?,?,'09000000000',?,'verified')");$q->execute(['FICTIONAL LOCAL '.strtoupper($role),$email,password_hash($pass,PASSWORD_DEFAULT),in_array($role,['resident','other_resident'])?'resident':'admin']);$accounts[$role]=['email'=>$email,'password'=>$pass,'id'=>(int)$db->lastInsertId()];}
foreach(['resident','other_resident']as $i=>$role){$db->prepare("INSERT INTO residents(user_id,first_name,last_name,birthdate,house_no,address,purok,contact_number,masterlist_status,verification_status,record_source,resident_code) VALUES(?,?,?,'1990-01-23','TEST-1','SYNTHETIC STREET','TEST PUROK','09000000000','active','verified','admin_entry',?)")->execute([$accounts[$role]['id'],'FICTIONAL',strtoupper($role),'LOCAL-DEMO-'.$role]);}
// Unlinked fictional Masterlist identity for real OCR/OTP/matching tests.
$db->exec("INSERT INTO residents(first_name,last_name,birthdate,house_no,address,purok,masterlist_status,verification_status,record_source,resident_code) VALUES('ANA','SAMPLE','1990-01-23','TEST-2','SYNTHETIC STREET','TEST PUROK','active','verified','admin_entry','LOCAL-DEMO-OCR')");
foreach(['Barangay Business Clearance','Barangay Certification','Certificate of Indigency']as $type){$q=$db->prepare('SELECT id FROM document_types WHERE name=?');$q->execute([$type]);if(!$q->fetchColumn())$db->prepare('INSERT INTO document_types(name,is_active) VALUES(?,1)')->execute([$type]);}
$db->exec("INSERT INTO barangay_officials(full_name,position,is_active,appointment_eligible) VALUES('FICTIONAL LOCAL STAFF','DEMONSTRATION OFFICE',1,1)");
$db->exec("INSERT INTO announcements(title,message,is_active) VALUES('LOCAL DEMONSTRATION','Fictional records and demonstration fees only.',1)");
$db->commit();
$admin=$accounts['admin']['id'];$finance=$accounts['finance']['id'];$cashier=$accounts['cashier']['id'];$expiry=time()+30*86400;
require_once $base.'/backend/tests/DocumentServicePolicyFixture.php';
require_once $base.'/backend/services/BasicRegistrationCapabilities.php';
$c=['localhost_demo'=>true,'environment'=>'isolated-development','production_enabled'=>false,'provider_dispatch_enabled'=>false,'mail_transport'=>'fake','db_host'=>'127.0.0.1','db_port'=>3306,'db_name'=>'oroconnect_local_demo','db_user'=>'oc_local_demo','db_password'=>$password,'private_root'=>realpath($root),'private_datadir'=>realpath($db->query('SELECT @@datadir')->fetchColumn()),'review_key'=>bin2hex(random_bytes(32)),'identity_key_file'=>$root.'/identity.key','identity_key_id'=>'local-demo-v1','synthetic_reviewer_ids'=>[$admin],
 'basic_registration'=>['schema'=>'oroconnect.basic-registration.v1','mode'=>'ocr-assisted-manual','synthetic_only'=>true,'approved'=>true,'version'=>'LOCAL-DEMO-v1','approval_reference'=>'LOCAL-DEMONSTRATION-ONLY','approval_sha256'=>hash('sha256','LOCAL-DEMONSTRATION-ONLY'),'expires_at'=>$expiry,'reviewer_ids'=>[$admin],'accepted_id_types'=>['national_id','postal_id','drivers_license'],'capabilities'=>array_replace(array_fill_keys(BasicRegistrationCapabilities::KEYS,true),['enhanced_facial_comparison'=>false])],
 'staff_capabilities'=>[$admin=>['fees.configure','documents.eligibility','requester.verify','cashier.collect','receipts.issue','receipts.reconcile','documents.review','documents.print','documents.correct_snapshot'],$finance=>['fees.configure'],$cashier=>['cashier.collect','receipts.issue','requester.verify']],
 'approved_service_policies'=>['fees.configure'=>['LOCAL-DEMO-FEES'],'requester.verify'=>['LOCAL-DEMO-FEES'],'cashier.collect'=>['LOCAL-DEMO-CASH-PICKUP']],
 'document_cashier'=>['contract'=>'document-physical-cashier.v1','approved'=>true,'synthetic_only'=>true,'approval_reference'=>'LOCAL-DEMO-CASH-PICKUP','approval_sha256'=>hash('sha256','LOCAL-DEMO-CASH-PICKUP'),'expires_at'=>$expiry],
 'document_service_policy'=>DocumentServicePolicyFixture::configuration(),
 'local_hybrid_policy'=>['schema'=>'oroconnect.hybrid-registration-auto-approval.v1','approved'=>true,'synthetic_only'=>true,'version'=>'LOCAL-DEMO-v1','approved_by'=>'LOCAL DEMONSTRATION','approval_reference'=>'LOCAL-DEMO-NO-INSTITUTIONAL-CLAIM','policy_sha256'=>hash('sha256','LOCAL-DEMO-STRICT-MATCH'),'expires_at'=>$expiry,'name_matching'=>'strict-normalized-four-field','fuzzy_matching'=>false,'required_corroboration'=>['birthdate','address'],'require_verified_email'=>true,'allowed_email_domains'=>['fixture.invalid','gmail.com'],'accepted_id_types'=>['national_id','postal_id','drivers_license'],'duplicate_checks'=>['email','masterlist_link','pending_claim'],'corrected_identity_fields'=>'manual-review','biometric_verification'=>false,'liveness_detection'=>false]];
$c['document_service_policy']['expires_at']=$expiry;
foreach($c['document_service_policy']['services']as &$service){$service['required_resident_fields']=['first_name','last_name','birthdate','house_no','purok'];$service['supporting_requirements']=[['id'=>'fictional_original','label'=>'Demonstration only: present the fictional test identification at pickup']];}unset($service);
file_put_contents($c['identity_key_file'],random_bytes(32));file_put_contents($path,json_encode($c,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
file_put_contents($root.'/accounts.json',json_encode($accounts,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));
$text="OROCONNECT LOCAL DEMO - FICTIONAL ACCOUNTS\r\n";foreach($accounts as $role=>$account)$text.="\r\n$role\r\nEmail: {$account['email']}\r\nPassword: {$account['password']}\r\n";file_put_contents($root.'/LOCAL-ACCOUNTS.PRIVATE.txt',$text);
finalize:
require_once $base.'/backend/services/DocumentServicePolicy.php';
file_put_contents($root.'/private-images/.htaccess',"Require all denied\n");
if(!isset($c['document_pdf_review'])){
 $ddl=new PDO('mysql:host=127.0.0.1;port=3306;dbname=oroconnect_local_demo;charset=utf8mb4','root',getenv('OROCONNECT_LOCAL_ROOT_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 require_once $base.'/backend/migrations/DocumentPdfSchema.php';
 $present=(int)$ddl->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('document_pdf_artifacts','document_pdf_heads','document_pdf_events')")->fetchColumn();
 if($present===0)foreach(DocumentPdfSchema::statements('mysql')as $sql)$ddl->exec($sql);elseif($present!==3)throw new RuntimeException('Partial PDF migration requires review.');
 $templates=[];foreach(DocumentServicePolicy::TEMPLATES as $type=>$template){$hash=hash_file('sha256',$base.'/backend/templates/'.$template);$c['document_service_policy']['services'][$type]['template_sha256']=$hash;$templates[$type]=['sha256'=>$hash,'paper'=>'A4','calendar_year'=>(int)date('Y'),'content_approval_reference'=>'LOCAL-DEMO-NOT-INSTITUTIONAL','static_control_number_semantics'=>'approved-form-code'];}
 $c['document_pdf_review']=['contract'=>'document-pdf-review.v1','approved'=>true,'synthetic_only'=>true,'expires_at'=>time()+30*86400,'approval_reference'=>'LOCAL-DEMO-NOT-FOR-ISSUANCE','approval_sha256'=>hash('sha256','LOCAL-DEMO-NOT-FOR-ISSUANCE'),'generation_actor_id'=>$admin,'templates'=>$templates];
 file_put_contents($path,json_encode($c,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
}
// Only these marked, generated test cards may enter synthetic OCR. No genuine
// government identity records or issuer approvals are fabricated.
$manifest=[];
$font=null;foreach(['C:/Windows/Fonts/arial.ttf','/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf','/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf','/System/Library/Fonts/Supplemental/Arial.ttf']as $candidate)if(is_file($candidate)){$font=$candidate;break;}
if($font===null)throw new RuntimeException('No TrueType font found for the synthetic test cards.');
foreach(['national'=>['NATIONAL ID','PCN: 1234-5678-9012-3456'],'driver'=>["DRIVER'S LICENSE",'License Number: A01-23-456789'],'postal'=>['POSTAL ID','PRN: TEST-12345678']]as $kind=>[$heading,$number]){$image=imagecreatetruecolor(1500,900);imagefill($image,0,0,imagecolorallocate($image,255,255,255));$ink=imagecolorallocate($image,0,0,0);$lines=['TEST DATA - NOT AN ID','SYNTHETIC '.$heading.' - NOT AN ID','First Name: ANA','Last Name: SAMPLE','Date of Birth: 1990-01-23',$number,'Address: SYNTHETIC STREET'];foreach($lines as $i=>$line)imagettftext($image,26,0,40,70+$i*95,$ink,$font,$line);imagepng($image,$root.'/fixtures/'.$kind.'.png');imagedestroy($image);$manifest[$kind]=['sha256'=>hash_file('sha256',$root.'/fixtures/'.$kind.'.png')];}
file_put_contents($root.'/fixtures/manifest.json',json_encode($manifest,JSON_THROW_ON_ERROR));
putenv('OROCONNECT_UNIFIED_CONFIG='.$path);putenv('OROCONNECT_UNIFIED_CONFIG_SHA256='.hash_file('sha256',$path));define('OROCONNECT_UNIFIED_ACTIVE',true);
require_once $base.'/backend/config/UnifiedDevelopment.php';require_once $base.'/backend/services/UnifiedServerAuthority.php';
$app=UnifiedDevelopment::database();$fees=new DocumentFinanceService($app,UnifiedServerAuthority::fromConfiguration($c));
if(!isset($accounts['print_resident'])){
 $pass=bin2hex(random_bytes(16));$app->prepare("INSERT INTO users(name,email,password,phone_number,role,verification_status) VALUES('FICTIONAL PRINT RESIDENT','print_resident@fixture.invalid',?,'09000000000','resident','verified')")->execute([password_hash($pass,PASSWORD_DEFAULT)]);$uid=(int)$app->lastInsertId();
 $app->prepare("INSERT INTO residents(user_id,first_name,last_name,birthdate,house_no,address,purok,masterlist_status,verification_status,record_source,resident_code) VALUES(?,'ANA','TEST','1990-01-23','1','SYNTHETIC STREET','1','active','verified','admin_entry','LOCAL-DEMO-PRINT')")->execute([$uid]);
 $accounts['print_resident']=['email'=>'print_resident@fixture.invalid','password'=>$pass,'id'=>$uid];file_put_contents($root.'/accounts.json',json_encode($accounts,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));
 file_put_contents($root.'/LOCAL-ACCOUNTS.PRIVATE.txt',"\r\nprint_resident\r\nEmail: print_resident@fixture.invalid\r\nPassword: $pass\r\n",FILE_APPEND);
}
// Explicitly marked seed identities, including a verified accountless walk-in.
foreach([['LOCAL-DEMO-WALKIN','WALKIN','LOCAL SAMPLE'],['LOCAL-DEMO-MANUAL','ANA','UNLISTED']]as [$code,$first,$last]){
 $q=$app->prepare('SELECT id FROM residents WHERE resident_code=?');$q->execute([$code]);
 if(!$q->fetchColumn())$app->prepare("INSERT INTO residents(first_name,last_name,birthdate,house_no,address,purok,masterlist_status,verification_status,record_source,resident_code) VALUES(?,?,'1990-01-23','TEST-2','SYNTHETIC STREET','TEST PUROK','active','verified','admin_entry',?)")->execute([$first,$last,$code]);
}
foreach(['Barangay Business Clearance'=>15000,'Barangay Certification'=>7000,'Certificate of Indigency'=>0]as $type=>$amount)if($fees->fee($type)===null)$fees->configureFee($admin,$type,$amount,'LOCAL-DEMO-FEES','local-demo-fee-'.hash('sha256',$type));
echo json_encode(['status'=>'LOCAL_DEMO_READY','schema'=>'oroconnect_local_demo','db_port'=>3306,'accounts'=>count($accounts),'private_accounts'=>$root.'/LOCAL-ACCOUNTS.PRIVATE.txt','production_connections'=>0]),PHP_EOL;
