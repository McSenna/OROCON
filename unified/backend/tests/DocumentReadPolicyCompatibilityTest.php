<?php
declare(strict_types=1);
// Fictional in-memory SQLite only. No server, real accounts, records or policy approval.
if(PHP_SAPI!=='cli'||extension_loaded('pdo_mysql'))throw new RuntimeException('ISOLATED_SQLITE_ONLY_REQUIRED');
require_once __DIR__.'/../services/DocumentQueueService.php';
require_once __DIR__.'/../services/DocumentFinanceService.php';
require_once __DIR__.'/DocumentServicePolicyFixture.php';
$checks=0;
function verify(bool $value,string $code):void{global $checks;if(!$value)throw new RuntimeException($code);$checks++;}
$missing=DocumentQueueService::policyForRead([]);
verify($missing===null,'missing_policy_is_not_invented');
verify(DocumentQueueService::policyState($missing,'Barangay Certification')===['document_actions_available'=>false,'document_policy_configured'=>false,'automatic_approval_required'=>false],'missing_policy_preserves_read_but_denies_actions');
$fixture=DocumentServicePolicyFixture::configuration();
$policy=DocumentQueueService::policyForRead(['environment'=>'isolated-development','document_service_policy'=>$fixture]);
verify($policy instanceof DocumentServicePolicy,'admitted_fictional_policy_preserved');
verify(DocumentQueueService::policyState($policy,'Barangay Certification')['document_actions_available']===true,'configured_policy_metadata_preserved');
verify(DocumentQueueService::policyState($policy,'Historical unknown type')['document_actions_available']===false,'unknown_historical_type_not_granted');
$fixture['expires_at']=time()-1;
verify(DocumentQueueService::policyForRead(['environment'=>'isolated-development','document_service_policy'=>$fixture])===null,'expired_policy_cannot_grant_actions');
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,verification_status TEXT)');
$db->exec("INSERT INTO users VALUES(1,'admin','unverified'),(2,'admin','verified'),(3,'resident','verified'),(4,'admin','suspended'),(5,'admin','pending')");
$authority=new class implements DocumentFinanceAuthority{
    public function permits(int $id,string $capability):bool{return true;}
    public function policy(string $ref,string $capability):bool{return true;}
    public function payment(string $ref):?array{return null;}
};
$service=new DocumentFinanceService($db,$authority);
foreach([1,3,4,5,999]as $actor)verify($service->canConfigureFee($actor)===false,'noneligible_capability_returns_false_'.$actor);
verify($service->canConfigureFee(2)===true,'verified_granted_admin_capability_retained');
try{$service->configureFee(1,'Barangay Certification',0,'NOT-INSTITUTIONAL-APPROVAL','fictional-op-00000001');throw new RuntimeException('unverified_mutation_admitted');}
catch(DocumentWorkflowException $e){verify($e->httpStatus===403,'unverified_fee_write_still_forbidden');}
verify($db->query('SELECT verification_status FROM users WHERE id=1')->fetchColumn()==='unverified','existing_account_status_never_rewritten');
verify(!$db->inTransaction(),'failed_mutation_transaction_closed');
echo json_encode(['status'=>'DOCUMENT_READ_COMPATIBILITY_PASS','checks'=>$checks,'real_database_connections'=>0,'production_changed'=>false]).PHP_EOL;
