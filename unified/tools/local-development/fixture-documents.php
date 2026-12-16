<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../../backend/integration/Profile.php';
require_once __DIR__.'/../../backend/tests/DocumentServicePolicyFixture.php';
require_once __DIR__.'/../../backend/services/UnifiedServerAuthority.php';
$c=Module01AProfile::config();$root=realpath($c['private_root']);
if($c['environment']!=='isolated-development'||$c['production_enabled']!==false||$c['provider_dispatch_enabled']!==false||$c['mail_transport']!=='fake'
 ||!str_contains(str_replace('\\','/',$root),'/oroconnect-unified-local-')||isset($c['document_service_policy']))throw new RuntimeException('FRESH_LOCAL_FICTIONAL_POLICY_CONTEXT_REQUIRED');
$db=Module01AProfile::db();
if((int)$db->query("SELECT COUNT(*) FROM users WHERE email NOT LIKE '%@fixture.invalid'")->fetchColumn()!==0
 ||(int)$db->query('SELECT COUNT(*) FROM document_requests')->fetchColumn()!==0)throw new RuntimeException('LOCAL_FICTIONAL_POLICY_EMPTY_REQUESTS_REQUIRED');
$accounts=json_decode(file_get_contents($root.'/accounts.json'),true,16,JSON_THROW_ON_ERROR);$admin=$accounts['admin']['id'];
$backup=$root.'/BEFORE-FICTIONAL-DOCUMENT-POLICY.json';if(file_exists($backup))throw new RuntimeException('PRESERVE_POLICY_ATTEMPT');
file_put_contents($backup,json_encode($c,JSON_THROW_ON_ERROR));
$c['document_service_policy']=DocumentServicePolicyFixture::configuration();$c['document_service_policy']['expires_at']=time()+12*3600;
foreach($c['document_service_policy']['services']as &$s){
 $s['automatic_approval_enabled']=true;$s['processing_required']=false;
 $s['automatic_rules']=['version'=>'stored-facts.v1','conditions'=>[
  ['field'=>'resident.verification_status','operator'=>'equals','value'=>'verified'],['field'=>'resident.masterlist_status','operator'=>'equals','value'=>'active']],
  'supporting_checks'=>['fictional_original'=>['field'=>'resident.last_name','operator'=>'equals','value'=>'LOCAL RESIDENT']]];
}unset($s);
$c['staff_capabilities']=[$admin=>['fees.configure','documents.eligibility','requester.verify']];
$c['approved_service_policies']=['fees.configure'=>['SYNTHETIC-POLICY'],'requester.verify'=>['SYNTHETIC-POLICY']];
file_put_contents($root.'/configuration.json',json_encode($c,JSON_THROW_ON_ERROR));
$finance=new DocumentFinanceService($db,UnifiedServerAuthority::fromConfiguration($c));
foreach(array_keys(DocumentRequestCatalog::services())as $i=>$type)$finance->configureFee($admin,$type,0,'SYNTHETIC-POLICY','local-fictional-fee-'.str_repeat((string)$i,20));
echo json_encode(['status'=>'FICTIONAL_DOCUMENT_TEST_POLICY_CONFIGURED_LOCAL_ONLY','synthetic_only'=>true,'official_fees_or_approvals_created'=>false,'production_changed'=>false,'real_payments_recorded'=>0,'document_issuance_or_generation_verified'=>false]),PHP_EOL;
