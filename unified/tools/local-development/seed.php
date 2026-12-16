<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../../backend/integration/Profile.php';
$c=Module01AProfile::config();$root=realpath($c['private_root']);
if($c['environment']!=='isolated-development'||$c['provider_dispatch_enabled']!==false||$c['mail_transport']!=='fake'
 ||!str_contains(str_replace('\\','/',$root),'/oroconnect-unified-local-'))throw new RuntimeException('LOCAL_FICTIONAL_CONTEXT_REQUIRED');
require __DIR__.'/../../backend/integration/tests/Setup.php';
require_once __DIR__.'/../../backend/migrations/UnifiedDocumentSchema.php';
require_once __DIR__.'/../../backend/migrations/UnifiedServicePolicySchema.php';
require_once __DIR__.'/../../backend/tests/DocumentServicePolicyFixture.php';
foreach(UnifiedDocumentSchema::statements('mysql')as $sql)$db->exec($sql);
foreach(UnifiedServicePolicySchema::statements('mysql')as $sql)$db->exec($sql);
$accounts=json_decode(file_get_contents($root.'/accounts.json'),true,16,JSON_THROW_ON_ERROR);
$resident=$accounts['resident']['id'];$admin=$accounts['admin']['id'];
$db->prepare("INSERT INTO residents(user_id,first_name,last_name,masterlist_status,verification_status,record_source) VALUES(?,'FICTIONAL','LOCAL RESIDENT','active','verified','synthetic_test')")->execute([$resident]);
foreach(['Barangay Business Clearance','Barangay Certification','Certificate of Indigency']as $name)$db->prepare('INSERT INTO document_types(name,is_active) VALUES(?,1)')->execute([$name]);
$db->exec("INSERT INTO barangay_officials(full_name,position,is_active,appointment_eligible) VALUES('FICTIONAL LOCAL OFFICIAL','TEST OFFICE ONLY',1,1)");
$db->exec("INSERT INTO announcements(title,message,is_active) VALUES('FICTIONAL LOCAL DEVELOPMENT','Isolated development records only. No real resident data or institutional approvals.',1)");
// Policies are intentionally left unconfigured. A future reviewed synthetic
// policy can test automatic processing; this setup invents no official fees.
$c['synthetic_reviewer_ids']=[$admin];
$c['synthetic_approval']=['enabled'=>false];
unset($c['setup_token'],$c['automatic_approval_fixture_setup']);
file_put_contents($root.'/configuration.json',json_encode($c,JSON_THROW_ON_ERROR));
$text="OROCONNECT ISOLATED LOCAL DEVELOPMENT — FICTIONAL ACCOUNTS ONLY\r\n";
foreach($accounts as $role=>$account)$text.="\r\n".strtoupper($role)."\r\nEmail: ".$account['email']."\r\nPassword: ".$account['password']."\r\n";
$text.="\r\nAdmin OTPs are captured privately under inbox; no Gmail is sent.\r\nNever enter production credentials or genuine identity evidence here.\r\n";
file_put_contents($root.'/LOCAL-ACCOUNTS.PRIVATE.txt',$text);
echo json_encode(['status'=>'LOCAL_FICTIONAL_SCHEMA_READY','accounts'=>2,'production_connections'=>0,'real_provider_calls'=>0,'identity_processing_enabled'=>false,'document_policy_configured'=>false]),PHP_EOL;
