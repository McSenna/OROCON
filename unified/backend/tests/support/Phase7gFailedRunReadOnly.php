<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
ini_set('display_errors', '0');
set_error_handler(static function (): never { throw new RuntimeException('Read-only forensic observation refused.'); });

/** Fixed-run, SELECT-only forensic observer. It has no cleanup or archive path. */
$stage = 'arguments';
try {
    if (count($argv) !== 1) throw new RuntimeException('Arguments refused.');
    require_once __DIR__.'/../../synthetic/apache/Phase7dPlan.php';
    require_once __DIR__.'/../../synthetic/apache/Phase7fPlan.php';
    require_once __DIR__.'/Phase7dRecoveryPlan.php';
    require_once __DIR__.'/FixtureDatabaseState.php';
    require_once __DIR__.'/Phase7dRun.php';
    require_once __DIR__.'/FunctionalDatabase.php';

    $run = '6fc90193e07d2daf532ca7ff61673997';
    $private = 'C:/xampp/apache/oroconnect-local-approval';
    $root = $private.'/phase7g-'.$run;
    $stage = 'private_receipts';
    $journalPath = $root.'/journal.jsonl';
    $failurePath = $root.'/http-failure.json';
    $journal = Phase7dRecoveryPlan::readEvidenceFile($journalPath);
    $failureBytes = Phase7dRecoveryPlan::readEvidenceFile($failurePath);
    if (!hash_equals('7b8b4792cb977a1a3f1f95d8b13c774788e3e9c553a2a8521f7e4b20d3328499', hash('sha256', $journal))
        || !hash_equals('2ac7812bd3012ce9f453797489107d0e653e54827fbd351bfbc9abaa6449e1e5', hash('sha256', $failureBytes))) {
        throw new RuntimeException('Observed run receipts changed.');
    }
    $leasePath = $private.'/phase7d-active.lock';
    $lease = Phase7dRecoveryPlan::readEvidenceFile($leasePath);
    if ($lease !== $run || hash('sha256', $lease) !== '50d76c704a7a459a5c815323a4a3e5189bbf7a74cf1b0357bf115b4244c78ef5') {
        throw new RuntimeException('Run lease mismatch.');
    }
    $entries = array_map(static fn(string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR), explode("\n", rtrim($journal, "\n")));
    if ($entries === []) throw new RuntimeException('Journal empty.');
    foreach ($entries as $entry) if (($entry['run'] ?? null) !== $run) throw new RuntimeException('Journal run mismatch.');
    $last = $entries[array_key_last($entries)];
    $failure = json_decode($failureBytes, true, 512, JSON_THROW_ON_ERROR);
    if (($last['stage'] ?? null) !== 'http_started' || ($last['pending'] ?? null) !== 'a_register'
        || ($last['context']['pending'] ?? null) !== true || ($last['context']['uncertain'] ?? null) !== false
        || ($last['context']['seeds'] ?? null) !== ['a'=>1565] || ($last['context']['challenges'] ?? null) !== ['a'=>706]
        || ($last['context']['users'] ?? null) !== [] || ($failure['complete'] ?? null) !== false
        || count($failure['events'] ?? []) !== 6) throw new RuntimeException('Stopped-run boundary mismatch.');
    $routes = [
        ['csrf-token','GET',200], ['register/email-otp/request','POST',200], ['csrf-token','GET',200],
        ['register/email-otp/verify','POST',200], ['csrf-token','GET',200], ['register','POST',200],
    ];
    $http = [];
    foreach ($routes as $index => [$route,$method,$status]) {
        $event = $failure['events'][$index] ?? null;
        if (!is_array($event) || ($event['route'] ?? null) !== $route || ($event['method'] ?? null) !== $method
            || ($event['status'] ?? null) !== $status || ($event['success'] ?? null) !== true) throw new RuntimeException('HTTP receipt mismatch.');
        $http[] = ['route'=>$route,'method'=>$method,'status'=>$status,'success'=>true,
            'account_status'=>($route === 'register' ? ($event['account_status'] ?? null) : null)];
    }
    if (($http[5]['account_status'] ?? null) !== 'verified') throw new RuntimeException('Registration response state mismatch.');

    $stage = 'database_identity';
    $pdo = oc05FunctionalDatabase();
    FixtureDatabaseState::identity($pdo);
    $stage = 'database_rows';
    $rows = FixtureDatabaseState::read($pdo);
    $hashes = FixtureDatabaseState::hashes($rows);
    $originalDifferences = [];
    $added = [];
    foreach ($last['baseline'] as $table => $items) {
        foreach ($items as $id => $hash) if (($hashes[$table][$id] ?? null) !== $hash) $originalDifferences[$table][] = (int)$id;
        $added[$table] = array_diff_key($rows[$table] ?? [], $items);
    }
    $restore = ['registration_email_otps'=>[706=>['consumed_at'=>null]], 'residents'=>[1565=>['user_id'=>null]]];
    Phase7dPlan::assertTransition($last['last'], $rows, $restore, true);

    $users = array_map('intval', array_keys($added['users'] ?? []));
    sort($users, SORT_NUMERIC);
    $context = $last['context'];
    $context['pending'] = false;
    $context['uncertain'] = false;
    if (count($users) === 1) {
        $context['users'] = ['a'=>$users[0]];
        foreach ($added['rate_limit_events'] ?? [] as $id => $row) $context['rate_receipts'][$id] = Phase7dPlan::rowHash($row);
        $inventory = Phase7fPlan::inventory($last['baseline'], $rows, $context);
        $owned = $inventory['owned'];
        foreach ($owned as &$ids) { sort($ids, SORT_NUMERIC); }
        unset($ids);
        ksort($owned);
        Phase7dRecoveryPlan::assertSemanticReferences($rows, $owned);
        $backlinks = Phase7dRecoveryPlan::readBacklinks($pdo, $owned);
        $ownedRows = [];
        foreach ($owned as $table => $ids) foreach ($ids as $id) $ownedRows[] = ['table'=>$table,'id'=>(int)$id,'row_sha256'=>$hashes[$table][(string)$id]];
        usort($ownedRows, static fn(array $a,array $b): int => [$a['table'],$a['id']] <=> [$b['table'],$b['id']]);
        $retained = [];
        foreach (['rate_limit_events','notification_logs'] as $table) foreach ($inventory['retained'][$table] ?? [] as $id => $hash) {
            $retained[] = ['table'=>$table,'id'=>(int)$id,'row_sha256'=>$hash];
        }
        usort($retained, static fn(array $a,array $b): int => [$a['table'],$a['id']] <=> [$b['table'],$b['id']]);
        $candidate = $rows['residents'][1565] ?? null;
        $account = $rows['users'][(string)$users[0]] ?? null;
        $linked = $candidate && (int)($candidate['user_id'] ?? 0) === $users[0];
        $face = array_values(array_filter($added['face_verification_logs'] ?? [], static fn(array $r): bool => (int)($r['user_id'] ?? 0) === $users[0]));
        if (count($face) !== 1) throw new RuntimeException('Image owner graph mismatch.');
        $uploads = oroconnect_func_load_config()['upload_root'];
        $currentFiles = Phase7dPlan::fileMap($uploads);
        $newFileKeys = array_diff_key($currentFiles, $last['files']);
        $fileChanges = [];
        foreach ($last['files'] as $key => $hash) if (($currentFiles[$key] ?? null) !== $hash) $fileChanges[] = $key;
        $images = [];
        $expectedPng = hash('sha256', Phase7dRun::png());
        foreach (['selfie_path','government_id_path'] as $field) {
            $ref = $face[0][$field] ?? null;
            if (!is_string($ref)) throw new RuntimeException('Image reference missing.');
            $path = Phase7dPlan::imagePath($uploads, $ref, $expectedPng);
            $rootPath = realpath($uploads);
            $key = hash('sha256', substr($path, strlen($rootPath)));
            if (($currentFiles[$key] ?? null) !== $expectedPng) throw new RuntimeException('Image manifest mismatch.');
            $images[] = ['reference'=>$ref,'bytes'=>filesize($path),'sha256'=>hash_file('sha256',$path)];
        }
        echo json_encode([
            'observation'=>'PASS','queries'=>'SELECT_only','run'=>$run,'journal_stage'=>$last['stage'],'pending_step'=>$last['pending'],
            'http_events'=>$http,'original_functional_rows_unchanged'=>$originalDifferences===[],
            'original_row_differences'=>$originalDifferences,'added_row_ids'=>array_map(static fn(array $items): array => array_map('intval',array_keys($items)),$added),
            'registration_account'=>['id'=>$users[0],'role'=>$account['role'],'status'=>$account['verification_status']],
            'candidate'=>['id'=>1565,'linked_to_account'=>$linked,'identity_status'=>$candidate['verification_status'],'record_source'=>$candidate['record_source']],
            'challenge'=>['id'=>706,'verified'=>$rows['registration_email_otps'][706]['verified_at']!==null,'consumed'=>$rows['registration_email_otps'][706]['consumed_at']!==null],
            'owned_rows'=>$ownedRows,'retained_history'=>$retained,'backlinks'=>$backlinks,'generated_images'=>$images,
            'original_file_count'=>count($last['files']),'current_file_count'=>count($currentFiles),'original_file_changed'=>count($fileChanges),
            'new_file_keys'=>array_keys($newFileKeys),'new_file_hashes'=>array_values($newFileKeys),'strict_inventory'=>'PASS',
            'cleanup_authorized'=>false,'cleanup_performed'=>false,'lease_archived'=>false,
        ], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR), PHP_EOL;
    } else {
        $uploads = oroconnect_func_load_config()['upload_root'];
        $currentFiles = Phase7dPlan::fileMap($uploads);
        $newFileKeys = array_diff_key($currentFiles, $last['files']);
        $fileChanges = [];
        foreach ($last['files'] as $key => $hash) if (($currentFiles[$key] ?? null) !== $hash) $fileChanges[] = $key;
        echo json_encode([
            'observation'=>'PARTIAL','queries'=>'SELECT_only','run'=>$run,'journal_stage'=>$last['stage'],'pending_step'=>$last['pending'],
            'http_events'=>$http,'original_functional_rows_unchanged'=>$originalDifferences===[],
            'original_row_differences'=>$originalDifferences,'added_row_ids'=>array_map(static fn(array $items): array => array_map('intval',array_keys($items)),$added),
            'added_user_count'=>count($users),'original_file_count'=>count($last['files']),'current_file_count'=>count($currentFiles),
            'original_file_changed'=>count($fileChanges),'new_file_keys'=>array_keys($newFileKeys),'new_file_hashes'=>array_values($newFileKeys),
            'cleanup_authorized'=>false,'cleanup_performed'=>false,'lease_archived'=>false,
        ], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR), PHP_EOL;
    }
} catch (Throwable $error) {
    echo json_encode(['observation'=>'BLOCKED','stage'=>$stage,'code'=>'PHASE7G_FAILED_RUN_READ_ONLY_REFUSED'], JSON_THROW_ON_ERROR), PHP_EOL;
    exit(1);
}
