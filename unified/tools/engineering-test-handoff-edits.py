from pathlib import Path
r=Path(__file__).resolve().parents[1]
def edit(path,old,new):
 p=r/path;s=p.read_text(encoding='utf-8');assert old in s,(path,old[:80]);p.write_text(s.replace(old,new),encoding='utf-8',newline='\n')
edit('mobile/tests/formsPhase4.test.cjs','const documents = [', "const documentPolicy = { policy: { configured: true, version: 'FICTIONAL', sha256: 'a'.repeat(64), supporting_requirements: [] }, fee: { id: 'f'.repeat(32), amount_centavos: 12500 } };\nconst documents = [")
for p in ['mobile/tests/formsPhase4.test.cjs','mobile/tests/documentNavigation.test.cjs']:
 if p.endswith('documentNavigation.test.cjs'):
  edit(p,'async function setup(', "const documentPolicy = { policy: { configured: true, version: 'FICTIONAL', sha256: 'a'.repeat(64), supporting_requirements: [] }, fee: { id: 'f'.repeat(32), amount_centavos: 12500 } };\nasync function setup(")
 for id in [1,2]:edit(p,'{ id: '+str(id)+", name: 'Barangay",'{ ...documentPolicy, id: '+str(id)+", name: 'Barangay")
edit('tools/unified-services-native.php', "foreach(UnifiedDocumentSchema::statements('mysql')as $sql)$db->exec($sql);", """foreach(UnifiedDocumentSchema::statements('mysql')as $sql)$db->exec($sql);
require_once __DIR__.'/../backend/migrations/UnifiedServicePolicySchema.php';
require_once __DIR__.'/../backend/tests/DocumentServicePolicyFixture.php';
foreach(UnifiedServicePolicySchema::statements('mysql')as $sql)$db->exec($sql);""")
old="$finance=new DocumentFinanceService($db,UnifiedServerAuthority::fromConfiguration(['environment'=>'isolated-development',\n    'document_ledger'=>$policy,'staff_capabilities'=>[$admin=>['fees.configure','requester.verify','receipts.issue','receipts.reconcile']],\n    'approved_service_policies'=>['fees.configure'=>['SYNTHETIC-POLICY'],'requester.verify'=>['SYNTHETIC-POLICY']]]));"
new="""$c['document_ledger']=$policy;$c['document_service_policy']=DocumentServicePolicyFixture::configuration();
$c['staff_capabilities']=[$admin=>['fees.configure','requester.verify','receipts.issue','receipts.reconcile','documents.print']];
$c['approved_service_policies']=['fees.configure'=>['SYNTHETIC-POLICY'],'requester.verify'=>['SYNTHETIC-POLICY']];
// This is future disposable-lab configuration only, never a deployment plan.
$configFile=getenv('OROCONNECT_UNIFIED_CONFIG');
if(realpath($configFile)!==realpath($root.DIRECTORY_SEPARATOR.'configuration.json'))throw new RuntimeException('NATIVE_CONFIG_BINDING_REQUIRED');
$h=fopen($configFile,'r+b');if(!$h)throw new RuntimeException('NATIVE_CONFIG_UNAVAILABLE');
try{if(!flock($h,LOCK_EX))throw new RuntimeException('NATIVE_CONFIG_BUSY');$raw=json_encode($c,JSON_THROW_ON_ERROR);if(fwrite($h,$raw)!==strlen($raw)||!ftruncate($h,strlen($raw))||!fflush($h))throw new RuntimeException('NATIVE_CONFIG_WRITE_UNCERTAIN');}finally{fclose($h);}
if(!defined('OROCONNECT_UNIFIED_ACTIVE'))define('OROCONNECT_UNIFIED_ACTIVE',true);
$finance=new DocumentFinanceService($db,UnifiedServerAuthority::fromConfiguration($c));
$compliance=DocumentComplianceService::forRuntime($db);$policyPin=$compliance->policy->sha256;
$review=function(int $id,string $stage,string $operation)use($compliance,$admin):void{$compliance->recordRequester($admin,$id,
    ['stage'=>$stage,'attendee_type'=>'resident','proof_codes'=>['fictional_original_seen'],'requirements'=>['fictional_original'=>'seen'],
     'expected_check_id'=>null,'outcome'=>'verified','reason_code'=>'owner_matched','policy_ref'=>'SYNTHETIC-POLICY','operation_id'=>$operation]);};"""
edit('tools/unified-services-native.php',old,new)
edit('tools/unified-services-native.php',"$fee['id']);", "$fee['id'],$policyPin);")
edit('tools/unified-services-native.php',"$finance->recordRequester($admin,$id,'verified','owner_matched','SYNTHETIC-POLICY','native-check-'.str_repeat((string)$i,20));", "$review($id,'processing','native-check-'.str_repeat((string)$i,20));")
edit('tools/unified-services-native.php',"    DocumentWorkflowService::updateStatus($db,$admin,$id,'released','ready_for_pickup','FICTIONAL TEST');", "    try{DocumentWorkflowService::updateStatus($db,$admin,$id,'released','ready_for_pickup','FICTIONAL TEST');throw new RuntimeException('NATIVE_PICKUP_CHECK_BYPASSED');}catch(DocumentWorkflowException $e){$check($e->httpStatus===409,'native pickup needs separate current attendee proof '.$i);}\n    $review($id,'pickup','native-pickup-'.str_repeat((string)$i,20));\n    DocumentWorkflowService::updateStatus($db,$admin,$id,'released','ready_for_pickup','FICTIONAL TEST');")
edit('tools/unified-services-native.php',"$finance->recordRequester($admin,$id,'verified','owner_matched','SYNTHETIC-POLICY',$op.'-review');", "$review($id,'processing',$op.'-review');")
print('SYNTHETIC_TEST_CONTRACT_AND_DEFERRED_HANDOFF_UPDATED_NOT_EXECUTED')
