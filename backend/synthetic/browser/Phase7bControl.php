<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit; }
try {
    require_once __DIR__.'/Runtime.php';
    require_once __DIR__.'/RegistrationFixtures.php';
    $runtime=Phase6bRuntime::load((string)getenv('OROCONNECT_PHASE6B_RUNTIME'));
    $sandbox=new Phase7bSandbox($runtime);
    $action=$argv[1]??'status';
    if (!in_array($action,['status','observe','authorize','seed','revoke','cleanup-preview','cleanup'],true)) throw new RuntimeException('Unknown operation.');
    if (!in_array($action,['status','observe','cleanup-preview'],true) && ($argv[2]??'')!=='--separate-user-approval-confirmed') throw new RuntimeException('Separate user authorization required.');
    $pdo=$sandbox->assertIdentity();
    if ($action==='observe') {
        $observations=[];
        foreach ($sandbox->plan() as $key=>$item) {
            $q=$pdo->prepare('SELECT id,verification_status FROM users WHERE email=:email');$q->execute(['email'=>$item['email']]);$user=$q->fetch(PDO::FETCH_ASSOC);
            $row=['account_exists'=>$user!==false,'account_status'=>$user['verification_status']??null,'owned_receipt'=>false,'resident_links'=>0,'approval_audits'=>0,'pending_audits'=>0];
            if ($user) {
                $receipt=$sandbox->receipt($item['email']);$row['owned_receipt']=$receipt!==null && (int)$receipt['id']===(int)$user['id'];
                $q=$pdo->prepare('SELECT COUNT(*) FROM residents WHERE user_id=:id');$q->execute(['id'=>$user['id']]);$row['resident_links']=(int)$q->fetchColumn();
                $q=$pdo->prepare("SELECT SUM(action_type='resident_masterlist_auto_approved') AS approved,SUM(action_type='resident_registration_manual_review_required') AS pending FROM admin_action_audit_logs WHERE target_user_id=:id");$q->execute(['id'=>$user['id']]);$audit=$q->fetch(PDO::FETCH_ASSOC);
                $row['approval_audits']=(int)$audit['approved'];$row['pending_audits']=(int)$audit['pending'];
                require_once dirname(__DIR__,2).'/helpers/service_capabilities.php';
                $row['capabilities']=oroconnect_service_capabilities($pdo,$user+['role'=>'resident']);
            }
            $q=$pdo->prepare('SELECT COUNT(*) AS challenges,SUM(verified_at IS NOT NULL) AS verified,SUM(consumed_at IS NOT NULL) AS consumed,SUM(expires_at<=NOW()) AS expired FROM registration_email_otps WHERE email=:email');$q->execute(['email'=>$item['email']]);
            $row['otp_counts']=array_map(static fn($v)=>(int)$v,$q->fetch(PDO::FETCH_ASSOC));$observations[$key]=$row;
        }
        echo json_encode(['read_only_observations'=>$observations,'contains_secrets'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
    } elseif ($action==='authorize') {
        $lock=$sandbox->lock(true);
        try {
            if ($sandbox->read('phase7b-grant.json')!==null || $sandbox->read('phase7b-fixtures.json')!==null) throw new RuntimeException('One grant per fresh run; no renewal.');
            $lifetime=$argv[4]??'1800';
            if (!preg_match('/^[1-9][0-9]{1,3}$/D',$lifetime) || (int)$lifetime<60 || (int)$lifetime>1800) throw new RuntimeException('Invalid bounded grant duration.');
            $now=time();$grant=['run_id'=>$sandbox->run(),'scope'=>'registration-integration','scenarios'=>explode(',',$argv[3]??'a,b'),'issued_at'=>$now,'expires_at'=>$now+(int)$lifetime];
            if (!Phase7bSandbox::grantValid($grant,$sandbox->run(),$now)) throw new RuntimeException('Invalid scenario grant.');
            $sandbox->write('phase7b-grant.json',$grant);
        } finally { flock($lock,LOCK_UN);fclose($lock); }
    } elseif ($action==='seed') Phase7bFixtures::seed($sandbox);
    elseif ($action==='cleanup') Phase7bFixtures::cleanup($sandbox);
    elseif ($action==='revoke') {
        $lock=$sandbox->lock(true);
        try { $sandbox->write('phase7b-grant.json',['run_id'=>$sandbox->run(),'scope'=>'revoked','issued_at'=>time(),'expires_at'=>time()]); }
        finally { flock($lock,LOCK_UN);fclose($lock); }
    } elseif ($action==='cleanup-preview') {
        $lock=$sandbox->lock(true);
        try {
            $pdo->beginTransaction();
            try { $owned=Phase7bFixtures::inventory($sandbox,$pdo);Phase7bFixtures::cleanupEvidence($pdo,$sandbox,$owned); }
            finally { if ($pdo->inTransaction()) $pdo->rollBack(); }
            echo json_encode(['owned_users'=>count($owned['users']),'owned_residents'=>count($owned['residents']),'owned_generated_images'=>count($owned['files']),'deletion_performed'=>false]),PHP_EOL;
        } finally { flock($lock,LOCK_UN);fclose($lock); }
    }
    echo json_encode(['operation'=>$action,'database'=>$runtime->connect(),'run_id'=>$sandbox->run(),'grant_active'=>$sandbox->granted(),'browser_mutations'=>$sandbox->active()?'scoped':'locked','sql_writes_requested'=>in_array($action,['seed','cleanup'],true)],JSON_THROW_ON_ERROR),PHP_EOL;
} catch (Throwable $error) { fwrite(STDERR,"Phase 7B operation refused or incomplete; stop. Raw diagnostics suppressed.\n");exit(1); }
