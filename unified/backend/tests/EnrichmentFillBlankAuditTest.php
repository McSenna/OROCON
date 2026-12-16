<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || extension_loaded('pdo_mysql') || PDO::getAvailableDrivers()!==[]) exit(78);
require_once __DIR__.'/support/EnrichmentMemoryDatabase.php';
require_once __DIR__.'/../services/ResidentEnrichmentService.php';
require_once __DIR__.'/../services/RegistrationAutoApprovalPolicy.php';
$checks=0;
$check=static function(bool $ok,string $label) use (&$checks):void { if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks; };
$context=['user_id'=>101,'verification_log_id'=>303,'admin_id'=>404,'approval_method'=>'manual','mode'=>'propose'];
$fixture=static function(?string $address=null): EnrichmentMemoryDatabase {
    $db=new EnrichmentMemoryDatabase();$db->resident['verification_status']='verified';
    $db->log['verification_status']='manually_approved';$db->resident['address']=$address;return $db;
};
foreach ([null,'','   '] as $blank) {
    $db=$fixture($blank);$before=$db->resident;
    ResidentEnrichmentService::enrichFromSnapshot($db,202,['address'=>'Synthetic proposal'],$context);
    $check($db->resident===$before && $db->history[1]['status']==='pending','blank proposal does not apply itself');
    $decision=ResidentEnrichmentService::decideProposal($db,404,1,true,'Synthetic administrator review');
    $check($decision['outcome']==='applied' && $db->resident['address']==='Synthetic proposal' && $db->history[1]['applied']===1,'review applies only a blank field');
}
$db=$fixture('Synthetic official value');
ResidentEnrichmentService::enrichFromSnapshot($db,202,['address'=>'Synthetic conflicting value'],$context);
$check($db->history[1]['status']==='conflict','nonblank mismatch is a conflict');
$before=$db->resident;$history=$db->history;
try {ResidentEnrichmentService::decideProposal($db,404,1,true,'Synthetic administrator review');$check(false,'conflict overwrite refused');}
catch(RuntimeException $e){$check(str_contains($e->getMessage(),'blank'),'conflict cannot overwrite a nonblank value even with admin review');}
$check($db->resident===$before && $db->history===$history,'refused application preserves official value and proposal');
$decision=ResidentEnrichmentService::decideProposal($db,404,1,false,'Synthetic rejection');
$check($decision['outcome']==='rejected' && $db->resident===$before && $db->history[1]['status']==='rejected','conflict rejection remains audited without changing data');
$db=$fixture();ResidentEnrichmentService::enrichFromSnapshot($db,202,['address'=>'Synthetic proposal'],$context);
$db->resident['address']='Synthetic later official change';
$decision=ResidentEnrichmentService::decideProposal($db,404,1,true,'Synthetic stale review');
$check($decision['outcome']==='stale' && $db->history[1]['status']==='superseded' && $db->resident['address']==='Synthetic later official change','stale data is superseded and never overwritten');
$db=$fixture();$before=$db->resident;
ResidentEnrichmentService::enrichFromSnapshot($db,202,['first_name'=>'Altered','last_name'=>'Altered','purok'=>'Altered','user_id'=>999,'verification_status'=>'verified','face_image'=>'Altered'],$context);
$check($db->resident===$before && $db->history===[],'identity Purok ownership and assurance fields cannot be proposed');
foreach (['suspended','pending'] as $status) {
    $db=$fixture();$db->user['verification_status']=$status;$before=$db->resident;
    try {ResidentEnrichmentService::enrichFromSnapshot($db,202,['address'=>'Synthetic proposal'],$context);$check(false,'ineligible account refused');}
    catch(RuntimeException $e){$check($db->resident===$before && $db->history===[],'ineligible account cannot enrich');}
}
putenv('OROCONNECT_ENV=production');
$check(RegistrationAutoApprovalPolicy::isEnabled()===false,'production automatic approval remains disabled without a database access');
echo json_encode(['passed'=>$checks,'failed'=>0,'database'=>'existing inert EnrichmentMemoryDatabase','production_automatic_approval_enabled'=>false],JSON_PRETTY_PRINT)."\n";
