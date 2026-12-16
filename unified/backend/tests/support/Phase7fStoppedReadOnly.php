<?php
declare(strict_types=1);
// One stopped-run observation only. No transaction, mutation, HTTP or cleanup mode.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
ini_set('display_errors', '0');
set_error_handler(static function (): never { throw new RuntimeException('Read-only observation refused'); });
$stage = 'arguments';
try {
    if (count($argv) !== 1) throw new RuntimeException('Arguments refused');
    require_once __DIR__.'/FunctionalDatabase.php';
    require_once __DIR__.'/FixtureDatabaseState.php';
    require_once __DIR__.'/Phase7dRecoveryPlan.php';
    require_once __DIR__.'/../../synthetic/apache/Phase7fPlan.php';
    $run = '14ff245b3a483d1ff73b8e38f5ba76d4';
    $base = 'C:/xampp/apache/oroconnect-local-approval';
    $root = $base.'/phase7f-'.$run;
    $stage = 'receipts';
    $journal = Phase7dRecoveryPlan::readEvidenceFile($root.'/journal.jsonl');
    if (hash('sha256', $journal) !== 'cb43c9ae09ba7fcad64ffda8e1c90a196474974b14f8a5503e10c4274b965f0f'
        || Phase7dRecoveryPlan::readEvidenceFile($base.'/phase7d-active.lock') !== $run) throw new RuntimeException('Receipt mismatch');
    $entries = array_map(static fn($line) => json_decode($line, true, 512, JSON_THROW_ON_ERROR), explode("\n", rtrim($journal, "\n")));
    $s = $entries[array_key_last($entries)];
    if ($s['run'] !== $run || $s['pending'] !== 'a_register' || $s['context']['seeds'] !== ['a'=>1564]
        || $s['context']['challenges'] !== ['a'=>705] || $s['context']['users'] !== []) throw new RuntimeException('Unexpected stage');
    $stage = 'identity';
    $pdo = oc05FunctionalDatabase(); FixtureDatabaseState::identity($pdo);
    $stage = 'metadata_phase7c';
    $metadata = (static function(): array {
        $phase7dCleanupMetadataOnly=true; $argv=[__DIR__.'/Phase7dPreflight.php']; ob_start();
        try { require __DIR__.'/Phase7dPreflight.php'; $out=ob_get_contents(); } finally { ob_end_clean(); }
        $r=json_decode($out,true,512,JSON_THROW_ON_ERROR);
        if (($r['preflight']??'')!=='PASS') throw new RuntimeException('Metadata refused');
        return $r;
    })();
    $stage = 'rows';
    $rows = FixtureDatabaseState::read($pdo); $hashes = FixtureDatabaseState::hashes($rows);
    $originalDifferences = []; $added = []; $transitionChanges = [];
    foreach ($s['baseline'] as $table=>$items) {
        foreach ($items as $id=>$hash) if (($hashes[$table][$id]??null) !== $hash) $originalDifferences[$table][]=$id;
        $new = array_diff_key($rows[$table], $items);
        if ($new !== []) $added[$table] = array_map(static fn($r)=>Phase7dPlan::rowHash($r), $new);
        foreach ($s['last'][$table] as $id=>$hash) if (($hashes[$table][$id]??null) !== $hash) $transitionChanges[$table][]=$id;
    }
    $restore = ['registration_email_otps'=>[705=>['consumed_at'=>null]], 'residents'=>[1564=>['user_id'=>null]]];
    try { Phase7dPlan::assertTransition($s['last'], $rows, $restore, true); $transition='PASS'; } catch (Throwable $e) { $transition='FAIL'; }
    // A diagnostic hypothesis from the sole added row, never a success receipt or deletion authority.
    $users = array_keys($added['users']??[]); $hypothesis = $s['context']; $hypothesis['pending']=false;
    $inventory = ['base'=>'NOT_RUN','strict_f'=>'NOT_RUN'];
    if (count($users) === 1) {
        $hypothesis['users']=['a'=>$users[0]];
        foreach ($added['rate_limit_events']??[] as $id=>$hash) $hypothesis['rate_receipts'][$id]=$hash;
        try { Phase7dPlan::inventory($s['baseline'],$rows,$hypothesis,['a']); $inventory['base']='PASS'; } catch(Throwable $e) { $inventory['base']='FAIL'; }
        try { Phase7fPlan::inventory($s['baseline'],$rows,$hypothesis); $inventory['strict_f']='PASS'; } catch(Throwable $e) { $inventory['strict_f']='FAIL'; }
    }
    $stage='files'; $uploads=oroconnect_func_load_config()['upload_root']; $files=Phase7dPlan::fileMap($uploads);
    $fileMissing=array_diff_key($s['files'],$files); $fileChanged=[];
    foreach ($s['files'] as $key=>$hash) if (isset($files[$key]) && $files[$key] !== $hash) $fileChanged[]=$key;
    $images=[];
    foreach ($rows['face_verification_logs'] as $id=>$row) if (in_array((int)$row['user_id'],$users,true)) {
        foreach (['selfie_path','government_id_path'] as $field) {
            $ref=$row[$field]; $path=Phase7dPlan::imagePath($uploads,$ref,'413153cee2353d555e753382b2c7387313ac7d8b2e20c343f82b94b66a4dc88d');
            $images[]=['reference'=>$ref,'bytes'=>filesize($path),'sha256'=>hash_file('sha256',$path)];
        }
    }
    $userSummary=[]; foreach ($users as $id) $userSummary[]=['id'=>$id,'role'=>$rows['users'][$id]['role'],'account_status'=>$rows['users'][$id]['verification_status'],'candidate_link_matches'=>(int)$rows['residents'][1564]['user_id']===$id];
    $events=[]; foreach ($added['verification_timelines']??[] as $id=>$hash) $events[$id]=$rows['verification_timelines'][$id]['event_type'];
    $titles=[]; foreach ($added['user_notifications']??[] as $id=>$hash) $titles[$id]=$rows['user_notifications'][$id]['title'];
    $auditSummary=[]; foreach ($added['admin_action_audit_logs']??[] as $id=>$hash) { $a=$rows['admin_action_audit_logs'][$id]; $auditSummary[]=['id'=>$id,'action'=>$a['action_type'],'actor'=>$a['actor_user_id'],'target'=>$a['target_user_id']]; }
    $stage='stable_receipt'; if (Phase7dRecoveryPlan::readEvidenceFile($root.'/journal.jsonl')!==$journal) throw new RuntimeException('Receipt changed');
    echo json_encode(['observation'=>'PASS','queries'=>'SELECT_only','run'=>$run,'pending'=>'a_register','cleanup_authorized_by_observer'=>false,
        'original_rows_unchanged'=>$originalDifferences===[],'original_row_differences'=>$originalDifferences,'added_row_hashes'=>$added,
        'transition_changed_ids'=>$transitionChanges,'registration_transition'=>$transition,'diagnostic_inventory_hypothesis'=>$inventory,
        'observed_accounts'=>$userSummary,'resident_identity'=>$rows['residents'][1564]['verification_status'],
        'otp_verified'=>$rows['registration_email_otps'][705]['verified_at']!==null,'otp_consumed'=>$rows['registration_email_otps'][705]['consumed_at']!==null,
        'timeline_types'=>$events,'notification_titles'=>$titles,'decision_audits'=>$auditSummary,
        'original_file_count'=>count($s['files']),'original_file_missing'=>count($fileMissing),'original_file_changed'=>count($fileChanged),'additional_file_count'=>count(array_diff_key($files,$s['files'])),
        'generated_images'=>$images,'before_row_manifest_sha256'=>hash('sha256',json_encode($s['baseline'],JSON_THROW_ON_ERROR)),
        'current_row_manifest_sha256'=>hash('sha256',json_encode($hashes,JSON_THROW_ON_ERROR)),
        'original_upload_manifest_sha256'=>hash('sha256',json_encode($s['files'],JSON_THROW_ON_ERROR)),
        'current_upload_manifest_sha256'=>hash('sha256',json_encode($files,JSON_THROW_ON_ERROR)),
        'journal_sha256'=>hash('sha256',$journal),'lease_retained'=>true,
        'phase7c_revoked_cleaned_and_unchanged'=>$metadata['phase7c_revoked_cleaned_and_unchanged'],
        'protected_write_grants'=>$metadata['dedicated_account_protected_write_grants'],
        'active_transactions'=>$metadata['active_transactions'],'other_busy_connections'=>$metadata['other_busy_connections'],
        'natural_registration_slots'=>$metadata['natural_registration_slots'],
        'failure_evidence_sha256'=>hash('sha256',Phase7dRecoveryPlan::readEvidenceFile($root.'/http-failure.json')),
        'table_counts'=>array_map('count',$rows)],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
} catch (Throwable $e) { echo json_encode(['observation'=>'BLOCKED','stage'=>$stage,'code'=>'STOPPED_F_READ_ONLY_REFUSED']),PHP_EOL; exit(1); }
