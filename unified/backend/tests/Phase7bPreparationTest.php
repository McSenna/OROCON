<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$implementation = __DIR__ . '/../synthetic/browser/RegistrationSandbox.php';
if (!is_file($implementation)) { fwrite(STDERR, "FAIL: scoped registration sandbox is absent.\n"); exit(1); }
require_once $implementation;
$checks = 0;
$check = static function (bool $value, string $label) use (&$checks): void {
    if (!$value) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$refused = static function (callable $call): bool {
    try { $call(); return false; } catch (RuntimeException $expected) { return true; }
};
$run = bin2hex(random_bytes(16));
$now = 1800000000;
$grant = ['run_id'=>$run,'scope'=>'registration-integration','scenarios'=>['a','b'],'issued_at'=>$now,'expires_at'=>$now+1800];
$plan = Phase7bSandbox::scenarios($run);
$check(count($plan) === 7, 'six scenarios include separate concurrent applicants');
$check($plan['f1']['names'] === $plan['f2']['names'], 'concurrent applicants share exactly one candidate');
$check($plan['a']['names']['suffix'] === 'III', 'suffix is explicit');
$check(levenshtein($plan['b']['names']['last_name'],$plan['b']['candidate']['last_name']) === 1, 'mismatch differs by one character');
$check(Phase7bSandbox::grantValid($grant,$run,$now), 'fresh run grant');
foreach ([null,[],array_replace($grant,['run_id'=>str_repeat('0',32)]),array_replace($grant,['expires_at'=>$now]),array_replace($grant,['issued_at'=>$now+1]),array_replace($grant,['expires_at'=>$now+1801]),array_replace($grant,['scope'=>'all']),array_replace($grant,['expires_at'=>(string)($now+1)]),array_replace($grant,['scenarios'=>[]]),array_replace($grant,['scenarios'=>['a','a']]),array_replace($grant,['scenarios'=>['unknown']])] as $invalid) {
    $check(!Phase7bSandbox::grantValid($invalid,$run,$now), 'invalid, expired or substituted grant refused');
}
$check($refused(static fn()=>Phase7bSandbox::scenarios('../outside')), 'unsafe run identifier');
$p = $plan['a'];
$input = $p['names'] + ['email'=>$p['email'],'phone_number'=>'09000000000','password'=>bin2hex(random_bytes(12)), 'id_type'=>'national_id','ocr_data'=>'{}'];
$check(Phase7bSandbox::requestAllowed('POST','register',$input,$plan), 'exact run registration surface');
$check(Phase7bSandbox::requestAllowed('POST','register/email-otp/request',['email'=>$p['email']],$plan), 'run email issuance');
$check(!Phase7bSandbox::requestAllowed('POST','register/email-otp/request',['email'=>'other@example.invalid'],$plan), 'unknown synthetic recipient');
$check(!Phase7bSandbox::requestAllowed('POST','register',array_replace($input,['role'=>'admin']),$plan), 'role injection');
$check(!Phase7bSandbox::requestAllowed('POST','register',array_replace($input,['last_name'=>'Unknown']),$plan), 'name substitution');
$check(!Phase7bSandbox::requestAllowed('POST','register',array_replace($input,['phone_number'=>'09171234567']),$plan), 'nonfixture phone');
$check(!Phase7bSandbox::requestAllowed('POST','register',array_replace($input,['email'=>[$p['email']]]),$plan), 'array input');
foreach (['PUT','PATCH','DELETE','TRACE'] as $method) $check(!Phase7bSandbox::requestAllowed($method,'register',$input,$plan), 'no general method unlock');
foreach (['admin/resident/update','notifications/retry','face/review/approve','register/','../register','register%2femail-otp/request','__phase7b/unlock'] as $route) $check(!Phase7bSandbox::requestAllowed('POST',$route,$input,$plan), 'no arbitrary route');
foreach (['csrf-token','me','registration/status'] as $route) $check(Phase7bSandbox::requestAllowed('GET',$route,[],$plan), 'necessary read route');
$check(!Phase7bSandbox::requestAllowed('GET','face/queue',[],$plan), 'admin queue is outside scoped surface');
$check(Phase7bSandbox::requestAllowed('POST','logout',[],$plan), 'logout remains existing endpoint');
$check(!Phase7bSandbox::requestAllowed('POST','logout',['user_id'=>1],$plan), 'logout accepts no selected actor');
$check(Phase7bSandbox::syntheticPng() !== '' && getimagesizefromstring(Phase7bSandbox::syntheticPng())[0]===2, 'inert generated upload');
$check(Phase7bSandbox::identityValid(['name'=>'oroconnect_func_test','host'=>'127.0.0.1','port'=>3307,'datadir'=>'C:\\Users\\USER\\Documents\\oroconnect_recovery_isolated_3307\\data\\']), 'exact identity');
foreach (['name'=>'oroconnect_db','host'=>'localhost','port'=>9999,'datadir'=>'C:/other/'] as $key=>$value) {
    $id=['name'=>'oroconnect_func_test','host'=>'127.0.0.1','port'=>3307,'datadir'=>'C:/Users/USER/Documents/oroconnect_recovery_isolated_3307/data/'];
    $id[$key]=$value;
    $check(!Phase7bSandbox::identityValid($id),'wrong SQL identity');
}
$check(!extension_loaded('pdo_mysql'), 'no database driver in preparation test');
require_once __DIR__.'/../synthetic/browser/Runtime.php';
require_once __DIR__.'/../synthetic/browser/RegistrationFixtures.php';
$root=dirname(__DIR__).'/uploads_func_test/phase6b_operator_'.$run;
$completed=false;
if (!mkdir($root,0700)) throw new RuntimeException('Fresh owned test directory failed.');
register_shutdown_function(static function() use (&$completed,$root): void {
    // This test owns this exact fresh directory, never a current-run pointer.
    if (is_dir($root)) {
        foreach (glob($root.'/receipt-*.json')?:[] as $path) unlink($path);
        foreach (glob($root.'/challenge-*.json')?:[] as $path) unlink($path);
        foreach (['runtime.json','phase7b-grant.json','phase7b-fixtures.json','phase7b-auto-approval.flag','phase7b.lock'] as $file) if (is_file($root.'/'.$file)) unlink($root.'/'.$file);
        foreach (['sessions','mailbox'] as $dir) if (is_dir($root.'/'.$dir)) rmdir($root.'/'.$dir);
        rmdir($root);
    }
    if (!$completed) { fwrite(STDERR,"FAIL: preparation checks did not finish.\n");exit(1); }
});
if (!mkdir($root.'/sessions',0700) || !mkdir($root.'/mailbox',0700)) throw new RuntimeException('Owned test directory failed.');
file_put_contents($root.'/runtime.json',json_encode(['run_id'=>$run,'mutations_approved'=>false,'accounts'=>[]],JSON_THROW_ON_ERROR));
$sandbox=new Phase7bSandbox(Phase6bRuntime::load($root));
$check(!$sandbox->active() && !$sandbox->granted(),'no grant defaults locked');
$noDriver=new class extends PDO { public function __construct() {} };
$check($refused(static fn()=>Phase7bFixtures::cleanupEvidence($noDriver,$sandbox,['manifest'=>null])),'missing ownership manifest refuses cleanup before any SQL');
$check($refused(static fn()=>Phase7bFixtures::seed($sandbox)),'seed refuses before any connection without grant');
$realNow=time();
$sandbox->write('phase7b-grant.json',['run_id'=>$run,'scope'=>'registration-integration','scenarios'=>['a','b'],'issued_at'=>$realNow,'expires_at'=>$realNow+1800]);
$check($sandbox->granted() && !$sandbox->active(),'grant alone never enables requests');
$check(array_keys($sandbox->allowedPlan())===['a','b'],'grant exposes only approved scenarios');
$check(!Phase7bSandbox::requestAllowed('POST','register/email-otp/request',['email'=>$plan['c']['email']],$sandbox->allowedPlan()),'unapproved scenario is not authorized by a different scenario grant');
$issued=json_encode(['success'=>true,'data'=>['registration_challenge_id'=>'77','registration_attempt_id'=>bin2hex(random_bytes(32))]],JSON_THROW_ON_ERROR);
$check($sandbox->challengeOutput($issued,$plan['a']['email'])===$issued,'challenge receipt preserves actual endpoint response');
$record=json_decode(file_get_contents($root.'/challenge-77.json'),true,512,JSON_THROW_ON_ERROR);
$check($record===['run_id'=>$run,'email'=>$plan['a']['email'],'id'=>'77'],'challenge ownership stores no attempt secret or code');
$sandbox->write('phase7b-fixtures.json',['run_id'=>$run,'state'=>'preparing']);
$check(!$sandbox->active(),'unfinished fixtures stay locked');
$sandbox->write('phase7b-fixtures.json',['run_id'=>$run,'state'=>'ready','residents'=>array_map(static fn($id)=>['id'=>$id,'scenario'=>'a'],range(1,7))]);
$check(!$sandbox->active(),'no flag stays locked');
file_put_contents($root.'/phase7b-auto-approval.flag','synthetic');
$check($sandbox->active(),'grant, prepared manifest and private flag are all necessary');
$check($refused(static fn()=>$sandbox->configure()),'a missing noncanonical run image root prevents active configuration');
$lock=$sandbox->lock(true);$check($refused(static fn()=>$sandbox->lock(false)),'exclusive cleanup lock refuses overlapping request');flock($lock,LOCK_UN);fclose($lock);
$check($refused(static fn()=>$sandbox->read('../outside.json')),'metadata path traversal');
$check($sandbox->receipt($plan['a']['email'])===null,'unknown account has no receipt');
$result=json_encode(['success'=>true,'data'=>['user'=>['email'=>$plan['a']['email'],'id'=>123]]],JSON_THROW_ON_ERROR);
$check($sandbox->registrationOutput($result,$plan['a']['email'])===$result,'receipt preserves confirmed application response');
$check($sandbox->receipt($plan['a']['email'])['id']===123,'confirmed result has exact owned identity');
$sandbox->registrationOutput('{"success":false}',$plan['b']['email']);
$check($sandbox->receipt($plan['b']['email'])===null,'failure is never adopted as a successful account');
$check($refused(static fn()=>$sandbox->receipt('outside@example.invalid')),'unknown email never discovers existing account');
$sandbox->write('phase7b-grant.json',['run_id'=>$run,'scope'=>'revoked','issued_at'=>$realNow,'expires_at'=>$realNow]);
$check(!$sandbox->active(),'revocation immediately locks prepared run');
require_once __DIR__.'/../services/RegistrationAutoApprovalPolicy.php';
$check(RegistrationAutoApprovalPolicy::AUTOMATIC_APPROVAL_ENABLED===false && !RegistrationAutoApprovalPolicy::isEnabled(),'ordinary automatic approval remains disabled');
$candidate=static fn(array $names,int $id=1,?int $user=null): array=>$names+['id'=>$id,'record_source'=>'admin_entry','masterlist_status'=>'active','user_id'=>$user,'purok'=>'Different location'];
$check(ResidentMatchingService::classifyCandidates($plan['a']['names'],[$candidate($plan['a']['candidate'])])['classification']==='possible_match','A exact candidate');
$check(ResidentMatchingService::classifyCandidates($plan['b']['names'],[$candidate($plan['b']['candidate'])])['classification']==='no_match','B one-character mismatch');
$check(ResidentMatchingService::classifyCandidates($plan['c']['names'],[$candidate($plan['c']['candidate']),$candidate($plan['c']['candidate'],2)])['classification']==='ambiguous_match','C duplicate candidate');
$check(ResidentMatchingService::classifyCandidates($plan['d']['names'],[$candidate($plan['d']['candidate'],1,123)])['classification']==='already_linked','D existing link');
$check(ResidentMatchingService::classifyCandidates($plan['f2']['names'],[$candidate($plan['f1']['candidate'])])['candidate_count']===1,'F one shared candidate');
$completed=true;
echo "$checks database-free Phase 7B preparation checks passed.\n";
