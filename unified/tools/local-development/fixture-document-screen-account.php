<?php
declare(strict_types=1);
// Fresh automation identity inside the already isolated fictional database.
// Personal test accounts,existing requests and duplicate guards stay untouched.
if(PHP_SAPI!=='cli')exit(2);
$v14=$argv===[$argv[0],'--v14-readiness-r5'];if(count($argv)>1&&!$v14)throw new RuntimeException('KNOWN_FIXTURE_RUN_REQUIRED');
require_once __DIR__.'/../../backend/integration/Profile.php';
$c=Module01AProfile::config();$root=realpath($c['private_root']);
if($c['environment']!=='isolated-development'||$c['production_enabled']!==false||$c['provider_dispatch_enabled']!==false||$c['mail_transport']!=='fake'
 ||$c['db_host']!=='127.0.0.1'||$c['db_port']!==33975||!preg_match('/^oroconnect_defense2_unified_[a-f0-9]+$/D',$c['db_name'])
 ||!str_contains(str_replace('\\','/',$root),'/oroconnect-unified-local-'))throw new RuntimeException('ISOLATED_FICTIONAL_CONTEXT_REQUIRED');
$out=$root.($v14?'/DOCUMENT-V14-SCREEN-ACCOUNT.PRIVATE.json':'/DOCUMENT-SCREEN-ACCOUNT.PRIVATE.json');if(file_exists($out))throw new RuntimeException('PRESERVE_AUTOMATION_FIXTURE');
$db=Module01AProfile::db();if((int)$db->query("SELECT COUNT(*) FROM users WHERE email NOT LIKE '%@fixture.invalid'")->fetchColumn()!==0)throw new RuntimeException('FICTIONAL_DATABASE_ONLY_REQUIRED');
$accounts=json_decode(file_get_contents($root.'/accounts.json'),true,16,JSON_THROW_ON_ERROR);$personal=$accounts['resident']['id'];
$q=$db->prepare("SELECT COUNT(*) FROM document_requests WHERE user_id=? AND document_type='Barangay Certification' AND created_at>=?");
$q->execute([$personal,gmdate('Y-m-d H:i:s',time()-86400)]);$recent=(int)$q->fetchColumn()>0;
$email='document-screen-'.bin2hex(random_bytes(8)).'@fixture.invalid';$password=bin2hex(random_bytes(24));
$db->beginTransaction();
try{
 $q=$db->prepare("INSERT INTO users(name,email,password,phone_number,role,verification_status) VALUES('FICTIONAL DOCUMENT SCREEN AUTOMATION',?,?,'09000000000','resident','verified')");
 $q->execute([$email,password_hash($password,PASSWORD_BCRYPT,['cost'=>12])]);$id=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO residents(user_id,first_name,last_name,masterlist_status,verification_status,record_source) VALUES(?,'FICTIONAL AUTOMATION','LOCAL RESIDENT','active','verified','synthetic_test')")->execute([$id]);
 if(file_put_contents($out,json_encode(['id'=>$id,'email'=>$email,'password'=>$password,'fictional_only'=>true,'synthetic_verified_transaction_fixture_not_kyc_acceptance'=>true],JSON_THROW_ON_ERROR),LOCK_EX)===false)throw new RuntimeException('PRIVATE_FIXTURE_WRITE_FAILED');
 $db->commit();
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw new RuntimeException('FICTIONAL_FIXTURE_CREATION_STOP');}
echo json_encode(['status'=>'FRESH_LOCAL_DOCUMENT_SCREEN_AUTOMATION_FIXTURE_CREATED','fictional_database_only'=>true,'existing_personal_account_unchanged'=>true,'personal_certification_within_24h'=>$recent,'duplicate_guard_preserved'=>true,'real_kyc_or_institutional_approval_claimed'=>false,'production_changed'=>false]),PHP_EOL;
