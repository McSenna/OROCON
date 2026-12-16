<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403);exit; }
require_once __DIR__.'/Phase7cDiagnostic.php';
ini_set('display_errors','0');
set_error_handler(static function(): never { throw new RuntimeException('Verification operation failed.'); });
Phase7cDiagnostic::at('bootstrap');
try {
    require_once __DIR__.'/../../synthetic/browser/Runtime.php';
    require_once __DIR__.'/../../synthetic/browser/RegistrationFixtures.php';
    require_once __DIR__.'/FunctionalDatabase.php';
    require_once __DIR__.'/FixtureDatabaseState.php';
    require_once __DIR__.'/Phase7cReconciliation.php';
    Phase7cDiagnostic::at('runtime_identity');
    $runtime=Phase6bRuntime::load((string)getenv('OROCONNECT_PHASE6B_RUNTIME'));
    Phase7cDiagnostic::at('database_identity');
    $sandbox=new Phase7bSandbox($runtime);$pdo=$sandbox->assertIdentity();oc05FunctionalDatabase();
    $action=$argv[1]??'inspect';
    $path=$sandbox->root().'/phase7c-baseline.json';
    $rows=static function() use($pdo): array {
        $result=[];
        $tables=$pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            if (!preg_match('/^[a-zA-Z0-9_]+$/D',$table)) throw new RuntimeException('Unsafe table.');
            $result[$table]=[];
            foreach ($pdo->query('SELECT * FROM `'.$table.'`')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (!isset($row['id'])) throw new RuntimeException('Unsupported snapshot key.');
                $result[$table][(string)$row['id']]=hash('sha256',serialize($row));
            }
        }
        return $result;
    };
    if ($action==='capture') {
        if (file_exists($path) || $sandbox->granted() || $sandbox->read('phase7b-fixtures.json')!==null) throw new RuntimeException('Fresh capture required.');
        $before=['run_id'=>$sandbox->run(),'tables'=>$rows()];
        $bytes=json_encode($before,JSON_THROW_ON_ERROR);$h=fopen($path,'x+b');
        if (!$h || fwrite($h,$bytes)!==strlen($bytes) || !fflush($h)) throw new RuntimeException('Baseline persistence failed.');
        fclose($h);echo json_encode(['baseline_captured'=>true,'database'=>$runtime->connect(),'counts'=>array_map('count',$before['tables'])]),PHP_EOL;exit;
    }
    Phase7cDiagnostic::at('original_baseline');
    if (!is_file($path) || is_link($path)) throw new RuntimeException('Baseline unavailable.');
    $before=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    if (($before['run_id']??null)!==$sandbox->run()) throw new RuntimeException('Baseline ownership refused.');
    Phase7cDiagnostic::at('original_rows');
    $after=$rows();$extra=[];
    if (array_keys($before['tables'])!==array_keys($after)) throw new RuntimeException('Schema changed.');
    foreach ($before['tables'] as $table=>$items) {
        foreach ($items as $id=>$hash) if (!isset($after[$table][$id]) || !hash_equals($hash,$after[$table][$id])) throw new RuntimeException('Preexisting functional record changed.');
        $extra[$table]=array_keys(array_diff_key($after[$table],$items));
    }
    Phase7cDiagnostic::at('fixture_manifest');
    $manifest=$sandbox->read('phase7b-fixtures.json');
    if ($manifest===null || $manifest['run_id']!==$sandbox->run()) throw new RuntimeException('Fixture journal missing.');
    $reconciliation=null;
    if ($action==='cleaned' && $sandbox->run()===Phase7cReconciliation::RUN) {
        $reconciliation=Phase7cReconciliation::load();
        $reconciliation->assertRows(FixtureDatabaseState::read($pdo));
        $reconciliation->verifyFiles(oroconnect_func_load_config()['upload_root'],$reconciliation->originalFiles());
    }
    if ($action==='seed') {
        $inventory=Phase7bFixtures::inventory($sandbox,$pdo);
        if (!$sandbox->active() || count($inventory['users'])!==1 || count($inventory['residents'])!==7 || count($inventory['files'])!==0) throw new RuntimeException('Seed did not persist atomically.');
        foreach ($extra as $table=>$ids) {
            $expected=match($table) { 'users'=>$inventory['users'],'residents'=>$inventory['residents'],default=>[] };
            sort($ids);sort($expected);if (array_map('intval',$ids)!==$expected) throw new RuntimeException('Unexpected seed rows.');
        }
        echo json_encode(['seed_transaction_confirmed'=>true,'journal_residents'=>7,'journal_existing_owner'=>1,'all_existing_records_unchanged'=>true]),PHP_EOL;exit;
    }
    Phase7cDiagnostic::at('fixture_absence');
    $observations=[];
    foreach (['a','b'] as $scenario) {
        $item=$sandbox->plan()[$scenario];
        $q=$pdo->prepare('SELECT id,role,verification_status FROM users WHERE email=:email');$q->execute(['email'=>$item['email']]);$user=$q->fetch(PDO::FETCH_ASSOC);
        $candidate=array_values(array_filter($manifest['residents'],static fn($r)=>$r['scenario']===$scenario))[0];
        $q=$pdo->prepare('SELECT user_id FROM residents WHERE id=:id');$q->execute(['id'=>$candidate['id']]);$linked=$q->fetch(PDO::FETCH_ASSOC);
        $row=['account_exists'=>$user!==false,'stored_status'=>$user['verification_status']??null,'candidate_exists'=>$linked!==false,'candidate_linked'=>$linked!==false && $linked['user_id']!==null,'masterlist_links'=>0,'online_profile_rows'=>0,'approval_audits'=>0,'pending_audits'=>0];
        $q=$pdo->prepare('SELECT id,verified_at,consumed_at,attempts FROM registration_email_otps WHERE email=:email');$q->execute(['email'=>$item['email']]);$challenges=$q->fetchAll(PDO::FETCH_ASSOC);
        $row['otp_challenges']=count($challenges);$row['otp_verified']=count(array_filter($challenges,static fn($r)=>$r['verified_at']!==null));$row['otp_consumed']=count(array_filter($challenges,static fn($r)=>$r['consumed_at']!==null));
        foreach ($challenges as $challenge) if ((int)$challenge['attempts']!==0) throw new RuntimeException('Unexpected OTP attempts.');
        if ($user) {
            $receipt=$sandbox->receipt($item['email']);if (!$receipt || (int)$receipt['id']!==(int)$user['id']) throw new RuntimeException('Missing account receipt; stop.');
            foreach ($challenges as $challenge) {
                $receiptPath=$sandbox->root().'/challenge-'.$challenge['id'].'.json';
                if (!is_file($receiptPath) || is_link($receiptPath)) throw new RuntimeException('Missing challenge receipt; stop.');
            }
            $q=$pdo->prepare("SELECT SUM(record_source IN ('admin_entry','existing_system')) AS masterlist,SUM(record_source='online_registration') AS online FROM residents WHERE user_id=:id");$q->execute(['id'=>$user['id']]);$links=$q->fetch(PDO::FETCH_ASSOC);
            $row['masterlist_links']=(int)$links['masterlist'];$row['online_profile_rows']=(int)$links['online'];
            $q=$pdo->prepare("SELECT SUM(action_type='resident_masterlist_auto_approved') AS approved,SUM(action_type='resident_registration_manual_review_required') AS pending FROM admin_action_audit_logs WHERE target_user_id=:id");$q->execute(['id'=>$user['id']]);$audit=$q->fetch(PDO::FETCH_ASSOC);
            $row['approval_audits']=(int)$audit['approved'];$row['pending_audits']=(int)$audit['pending'];
            require_once __DIR__.'/../../helpers/service_capabilities.php';$row['capabilities']=oroconnect_service_capabilities($pdo,$user);
        }
        $observations[$scenario]=$row;
    }
    if ($action==='results') {
        $a=$observations['a'];$b=$observations['b'];
        if (!$a['account_exists'] || $a['stored_status']!=='verified' || $a['masterlist_links']!==1 || !$a['candidate_linked'] || $a['approval_audits']!==1 || $a['pending_audits']!==0 || $a['otp_challenges']!==1 || $a['otp_verified']!==1 || $a['otp_consumed']!==1 || $a['capabilities']['identity_assurance']!=='name_only' || $a['capabilities']['document_requests'] || $a['capabilities']['appointments']) throw new RuntimeException('Scenario A SQL outcome failed.');
        if (!$b['account_exists'] || $b['stored_status']!=='pending' || $b['masterlist_links']!==0 || $b['candidate_linked'] || $b['approval_audits']!==0 || $b['pending_audits']!==1 || $b['otp_challenges']!==1 || $b['otp_verified']!==1 || $b['otp_consumed']!==1) throw new RuntimeException('Scenario B SQL outcome failed.');
        echo json_encode(['all_existing_records_unchanged'=>true,'observations'=>$observations],JSON_THROW_ON_ERROR),PHP_EOL;exit;
    }
    if ($action==='cleaned') {
        Phase7cDiagnostic::at('retained_history');
        if ($sandbox->granted() || $sandbox->active() || $manifest['state']!=='cleaned') throw new RuntimeException('Run not locked/cleaned.');
        $retained=[];
        foreach ($extra as $table=>$ids) {
            if ($ids===[]) continue;
            if (!in_array($table,['rate_limit_events','notification_logs'],true)) throw new RuntimeException('Unexpected remaining functional rows.');
            foreach ($ids as $id) {
                $q=$pdo->prepare('SELECT * FROM `'.$table.'` WHERE id=:id');$q->execute(['id'=>$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
                $emails=array_column(array_intersect_key($sandbox->plan(),array_flip(['a','b'])),'email');
                if ($table==='rate_limit_events') {
                    $valid=($row['scope']==='registration_submit' && $row['subject_key']==='ip:'.hash('sha256','127.0.0.1')) || ($row['scope']==='registration_email' && in_array($row['subject_key'],$emails,true));
                } else $valid=$row['user_id']===null && $row['template_type']==='registration_email_otp' && $row['retry_of_id']===null && in_array($row['recipient'],$emails,true);
                if (!$valid && !($table==='rate_limit_events' && $reconciliation!==null && $reconciliation->permitsRate($row))) throw new RuntimeException('Unexpected retained artifact.');
            }
            $retained[$table]=count($ids);
        }
        Phase7cDiagnostic::at('fixture_absence');
        foreach ($observations as $row) if ($row['account_exists'] || $row['candidate_exists'] || $row['otp_challenges']!==0) throw new RuntimeException('Owned fixtures remain.');
        Phase7cDiagnostic::at('owned_inventory');
        if (Phase7bFixtures::inventory($sandbox,$pdo)['files']!==[]) throw new RuntimeException('Owned generated images remain.');
        echo json_encode(['cleanup_verified'=>true,'all_existing_records_unchanged'=>true,'remaining_owned_accounts'=>0,'remaining_owned_candidates'=>0,'remaining_owned_challenges'=>0,'retained_artifacts'=>$retained,'counts'=>array_map('count',$after)],JSON_THROW_ON_ERROR),PHP_EOL;exit;
    }
    throw new RuntimeException('Unknown evidence operation.');
} catch (Throwable $error) { echo json_encode(Phase7cDiagnostic::failure()),PHP_EOL;exit(1); }
