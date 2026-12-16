<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || extension_loaded('pdo_mysql')) exit(1);
$helper=__DIR__.'/support/RegistrationFixtureCleanup.php';
if (!is_file($helper)) { fwrite(STDERR,"FAIL: receipt-bound registration cleanup helper is missing.\n"); exit(1); }
require_once $helper;
$checks=0;
$check=static function(bool $ok,string $label) use(&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks; echo 'PASS: '.$label.PHP_EOL;
};
$refuses=static function(callable $f): bool { try { $f(); } catch (RuntimeException $e) { return true; } return false; };
$email='cleanup-fixture@example.invalid';
$rows=[
    'users'=>[['id'=>11,'email'=>$email,'role'=>'resident','verification_status'=>'pending']],
    'residents'=>[['id'=>21,'user_id'=>11,'record_source'=>'online_registration','verification_status'=>'pending']],
    'face_verification_logs'=>[['id'=>31,'user_id'=>11,'verification_status'=>'pending','reviewed_by'=>null,'matched_resident_id'=>null,'selfie_path'=>'uploads/face_verify/synthetic.png','government_id_path'=>'uploads/id_verify/synthetic.png']],
    'registration_submissions'=>[['id'=>41,'user_id'=>11,'verification_log_id'=>31,'email'=>$email]],
    'verification_timelines'=>[['id'=>51,'user_id'=>11,'verification_log_id'=>31,'event_type'=>'verification_submitted']],
    'resident_field_history'=>[], 'verification_review_logs'=>[], 'notification_logs'=>[], 'user_notifications'=>[],
    'admin_action_audit_logs'=>[['id'=>61,'actor_user_id'=>11,'target_user_id'=>11,'action_type'=>'resident_registration_manual_review_required',
        'metadata_json'=>json_encode(['decision'=>'pending_manual_review','method'=>'manual_administrator_review','identity_assurance'=>'name_match_only'])]],
];
$receipt=RegistrationFixtureCleanup::receipt($email,11,$rows);
$plan=RegistrationFixtureCleanup::plan($email,$receipt,$rows);
$check($plan['users']===[11] && $plan['admin_action_audit_logs']===[61], 'confirmed registration records exact user and audit IDs');
$check($receipt['audits']===[61] && !str_contains(json_encode($receipt),$email), 'persisted receipt stores identifiers and hashes without email or credentials');
$check(!in_array(99,$plan['admin_action_audit_logs'],true), 'unrelated audit ID is never added to deletion plan');
$check($refuses(static fn()=>RegistrationFixtureCleanup::plan($email,null,$rows)), 'missing successful registration receipt rejects cleanup');
foreach ([
    'foreign actor'=>static function(&$r) { $r['admin_action_audit_logs'][0]['actor_user_id']=99; },
    'foreign target'=>static function(&$r) { $r['admin_action_audit_logs'][0]['target_user_id']=99; },
    'unknown action'=>static function(&$r) { $r['admin_action_audit_logs'][0]['action_type']='resident_updated'; },
    'changed audit'=>static function(&$r) { $r['admin_action_audit_logs'][0]['metadata_json']='{}'; },
    'extra audit'=>static function(&$r) { $r['admin_action_audit_logs'][]=['id'=>99,'actor_user_id'=>11,'target_user_id'=>11,'action_type'=>'unknown']; },
    'missing audit'=>static function(&$r) { $r['admin_action_audit_logs']=[]; },
    'changed user'=>static function(&$r) { $r['users'][0]['email']='other@example.invalid'; },
    'official resident'=>static function(&$r) { $r['residents'][0]['record_source']='admin_entry'; },
    'unexpected review'=>static function(&$r) { $r['verification_review_logs'][]=['id'=>71]; },
    'unexpected enrichment'=>static function(&$r) { $r['resident_field_history'][]=['id'=>81]; },
    'missing snapshot'=>static function(&$r) { $r['registration_submissions']=[]; },
    'unexpected notification'=>static function(&$r) { $r['user_notifications'][]=['id'=>91,'user_id'=>11,'title'=>'Unknown']; },
] as $label=>$alter) {
    $changed=$rows; $alter($changed);
    $check($refuses(static fn()=>RegistrationFixtureCleanup::plan($email,$receipt,$changed)), $label.' refuses all cleanup');
}
$check($refuses(static fn()=>RegistrationFixtureCleanup::receipt($email,99,$rows)), 'foreign successful-response user cannot acquire a receipt');
$missingTimeline=$rows; $missingTimeline['verification_timelines']=[];
$check($refuses(static fn()=>RegistrationFixtureCleanup::receipt($email,11,$missingTimeline)), 'initial receipt requires the mandatory submitted timeline');
$wrongTimeline=$rows; $wrongTimeline['verification_timelines'][0]['event_type']='masterlist_auto_approved';
$check($refuses(static fn()=>RegistrationFixtureCleanup::receipt($email,11,$wrongTimeline)), 'pending registration cannot adopt an automatic-approval timeline');
$check($refuses(static fn()=>RegistrationFixtureCleanup::plan($email,$receipt,[])), 'missing records are not mistaken for a completed cleanup');
$check(RegistrationFixtureCleanup::partial([],[],[])===[], 'failed registration with no account can clean only confirmed challenges');
$check($refuses(static fn()=>RegistrationFixtureCleanup::partial($rows['users'],[],[])), 'committed account without response receipt is preserved for review');
$check(RegistrationFixtureCleanup::partial([],['7'=>hash('sha256',$email)],[['id'=>7,'email'=>$email]])===[7], 'partway failure retains exact challenge ownership');
$check($refuses(static fn()=>RegistrationFixtureCleanup::partial([],[],[['id'=>7,'email'=>$email]])), 'missing challenge receipt rejects cleanup');
$check($refuses(static fn()=>RegistrationFixtureCleanup::partial([],['7'=>hash('sha256',$email)],[['id'=>8,'email'=>$email]])), 'substituted challenge is refused');
$check(RegistrationFixtureCleanup::completedPlan(true,[],[])===[], 'duplicate confirmed cleanup is an explicit no-op');
$check($refuses(static fn()=>RegistrationFixtureCleanup::completedPlan(true,$rows,[])), 'rows reappearing after cleanup are never deleted');
$check($refuses(static fn()=>RegistrationFixtureCleanup::completedPlan(false,[],[])), 'unconfirmed cleanup cannot claim idempotent completion');
$check(RegistrationFixtureCleanup::referencesOwned([['table'=>'document_requests','id'=>5]],$plan)===false, 'unexpected dependent record blocks cascading cleanup');
$check(RegistrationFixtureCleanup::referencesOwned([['table'=>'admin_action_audit_logs','id'=>61]],$plan), 'known audit dependent is recognized by exact ID');
$check(RegistrationFixtureCleanup::requiredIpBudget()===10, 'fixed-loopback regression reserves its actual ten-request natural budget');
echo "$checks database-free registration cleanup checks passed.\n";
