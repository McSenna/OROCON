<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || extension_loaded('pdo_mysql')) { exit(1); }
require_once __DIR__.'/support/EnrichmentMemoryDatabase.php';
require_once __DIR__.'/../services/ResidentEnrichmentService.php';
$checks=0;
$check=static function(bool $ok,string $label) use(&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks; echo 'PASS: '.$label.PHP_EOL;
};
$context=['user_id'=>101,'verification_log_id'=>303,'admin_id'=>null,'approval_method'=>'automatic','mode'=>'propose'];
$throws=static function(callable $call): bool {
    try { $call(); } catch (RuntimeException|LogicException $e) { return true; } return false;
};
$db=new EnrichmentMemoryDatabase(); $before=$db->resident;
$result=ResidentEnrichmentService::enrichFromSnapshot($db,202,['address'=>'Synthetic proposal'],$context);
$check($result['proposed']===['address'] && $result['applied']===[], 'pending name-only registration creates a proposal');
$check($db->resident===$before && !in_array('resident',$db->writes,true), 'proposal never writes official resident fields or verification');
$check(count($db->history)===1 && $db->history[1]['applied']===0 && count($db->reviews)===1, 'unapplied history has an immutable context audit');
$again=ResidentEnrichmentService::enrichFromSnapshot($db,202,['address'=>'Synthetic proposal'],$context);
$check(count($db->history)===1 && count($db->reviews)===1, 'repeated proposal creation is idempotent');
$check(!EnrichmentProposalContext::matches($db,$db->history[1]), 'pending name-only proposal cannot authorize application');
$decision=ResidentEnrichmentService::decideProposal($db,404,1,true,'Synthetic review');
$check($decision['outcome']==='stale' && $db->resident===$before, 'administrator cannot finalize a pending identity proposal');
$db=new EnrichmentMemoryDatabase();
$result=ResidentEnrichmentService::enrichFromSnapshot($db,202,['phone_number'=>'09000000000'],$context);
$check($result['applied']===[] && $result['proposed']===[] && $db->history===[], 'matching contact data no longer fails at the unconditional eligibility check');
$db=new EnrichmentMemoryDatabase();
ResidentEnrichmentService::enrichFromSnapshot($db,202,['address'=>'Synthetic proposal'],$context);
$db->resident['verification_status']='verified'; $db->log['verification_status']='manually_approved';
$check(!EnrichmentProposalContext::matches($db,$db->history[1]), 'later identity approval does not silently upgrade an old proposal binding');
foreach ([
    'missing context'=>[],
    'automatic application'=>array_replace($context,['mode'=>'apply']),
    'manual pending application'=>array_replace($context,['approval_method'=>'manual','mode'=>'apply','admin_id'=>404]),
    'unapproved mode'=>array_replace($context,['mode'=>'other']),
    'automatic context with administrator'=>array_replace($context,['admin_id'=>404]),
] as $label=>$invalid) {
    $db=new EnrichmentMemoryDatabase();
    $check($throws(static fn()=>ResidentEnrichmentService::enrichFromSnapshot($db,202,['address'=>'Synthetic'],$invalid)) && $db->writes===[], $label.' is rejected before writes');
}
foreach ([
    'pending account'=>static function($d) { $d->user['verification_status']='pending'; },
    'suspended account'=>static function($d) { $d->user['verification_status']='suspended'; },
    'released link'=>static function($d) { $d->resident['user_id']=null; },
    'inactive source'=>static function($d) { $d->resident['masterlist_status']='inactive'; },
    'online profile'=>static function($d) { $d->resident['record_source']='online_registration'; },
    'rejected resident'=>static function($d) { $d->resident['verification_status']='rejected'; },
    'unapproved log'=>static function($d) { $d->log['verification_status']='pending'; },
    'wrong match context'=>static function($d) { $d->log['masterlist_match_status']='ambiguous_match'; },
    'unrelated log'=>static function($d) { $d->log['user_id']=999; },
    'substituted resident'=>static function($d) { $d->log['matched_resident_id']=999; },
    'administrator-reviewed log'=>static function($d) { $d->log['reviewed_by']=404; },
    'superseding log'=>static function($d) { $d->newestLog=304; },
    'missing transaction'=>static function($d) { $d->transaction=false; },
] as $label=>$alter) {
    $db=new EnrichmentMemoryDatabase(); $alter($db);
    $check($throws(static fn()=>ResidentEnrichmentService::enrichFromSnapshot($db,202,['address'=>'Synthetic'],$context)) && $db->writes===[], $label.' cannot create a name-only proposal');
}
$db=new EnrichmentMemoryDatabase(); $db->resident['verification_status']='verified';
$check($throws(static fn()=>ResidentEnrichmentService::enrichFromSnapshot($db,202,['address'=>'Synthetic'],array_replace($context,['approval_method'=>'manual','mode'=>'apply','admin_id'=>404]))), 'verified masterlist status alone does not upgrade a name-only account');
$db->log['verification_status']='manually_approved'; $db->log['reviewed_by']=404;
$manual=array_replace($context,['approval_method'=>'manual','mode'=>'apply','admin_id'=>404]);
$result=ResidentEnrichmentService::enrichFromSnapshot($db,202,['address'=>'Synthetic full assurance'],$manual);
$check($result['applied']===['address'] && $db->resident['address']==='Synthetic full assurance', 'independently verified manual application retains capability');
$db=new EnrichmentMemoryDatabase(); $db->resident['verification_status']='verified'; $db->log['verification_status']='verified';
$result=ResidentEnrichmentService::enrichFromSnapshot($db,202,['address'=>'Synthetic proposal'],array_replace($manual,['mode'=>'propose']));
$check(EnrichmentProposalContext::matches($db,$db->history[1]), 'full-assurance proposal retains its valid immutable binding');
$original=$db->history[1]; $db->history[1]['proposed_value']='Changed';
$check(!EnrichmentProposalContext::matches($db,$db->history[1]), 'changed proposal content fails immutable binding');
$db->history[1]=$original; $db->resident['contact_number']='Changed';
$check(!EnrichmentProposalContext::matches($db,$original), 'changed official state fails immutable binding');
$db=new EnrichmentMemoryDatabase(); $db->resident['verification_status']='verified'; $db->log['verification_status']='manually_approved';
ResidentEnrichmentService::enrichFromSnapshot($db,202,['address'=>'Synthetic full assurance'],array_replace($manual,['mode'=>'propose']));
$decision=ResidentEnrichmentService::decideProposal($db,404,1,true,'Synthetic independent review');
$check($decision['outcome']==='applied' && $db->resident['address']==='Synthetic full assurance' && $db->history[1]['applied']===1, 'full-assurance saved proposal still applies through the actual decision service');
$db=new EnrichmentMemoryDatabase(); $db->beginTransaction(); $db->failAudit=true; $original=$db->resident;
$failed=$throws(static fn()=>ResidentEnrichmentService::enrichFromSnapshot($db,202,['address'=>'Synthetic'],$context));
$db->rollBack();
$check($failed && $db->resident===$original && $db->history===[] && $db->reviews===[], 'mandatory context audit failure propagates and caller rollback restores model state');
$names=['first_name'=>'Synthetic','middle_name'=>'Only','last_name'=>'Applicant','suffix'=>'III'];
$candidate=$names+['id'=>202,'user_id'=>null,'record_source'=>'admin_entry','masterlist_status'=>'active','purok'=>'Purok 1'];
$check(ResidentMatchingService::classifyCandidates($names+['purok'=>'Purok 99','barangay'=>'Other'],[$candidate])['classification']===ResidentMatchingService::POSSIBLE_MATCH,'matching ignores location and uses the exact four names');
foreach (array_keys($names) as $field) {
    $mismatch=$names; $mismatch[$field].='x';
    $match=ResidentMatchingService::classifyCandidates($mismatch,[$candidate]);
    $expected=in_array($field,['middle_name','suffix'],true)?ResidentMatchingService::CONFLICTING_IDENTITY:ResidentMatchingService::NO_MATCH;
    $check($match['classification']===$expected && $match['strong_candidate_count']===0,$field.' mismatch cannot automatically match and optional-name conflicts require review');
}
$check(ResidentMatchingService::classifyCandidates($names,[$candidate,$candidate])['classification']===ResidentMatchingService::AMBIGUOUS_MATCH,'duplicate exact candidates remain ambiguous');
$candidate['user_id']=999;
$check(ResidentMatchingService::classifyCandidates($names,[$candidate])['classification']===ResidentMatchingService::ALREADY_LINKED,'existing account link remains unavailable to another registration');
echo "$checks database-free enrichment checks passed.\n";
