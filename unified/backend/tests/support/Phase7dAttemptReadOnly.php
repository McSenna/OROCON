<?php
declare(strict_types=1);
// Observation only: never dispatch HTTP, start sessions, grant, seed or delete.
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
ini_set('display_errors','0');set_error_handler(static function():never{throw new RuntimeException('Observation unavailable');});
$stage='receipt';
try{
    require_once __DIR__.'/FunctionalDatabase.php';
    require_once __DIR__.'/FixtureDatabaseState.php';
    require_once __DIR__.'/../../synthetic/apache/Phase7dPlan.php';
    $run='1d63c78fd2e1716d06c3974959157168';$base='C:/xampp/apache/oroconnect-local-approval';$root=$base.'/phase7d-'.$run;
    if(file_get_contents($base.'/phase7d-active.lock')!==$run)throw new RuntimeException('Lease mismatch');
    $journal=$root.'/journal.jsonl';$journalHash=hash_file('sha256',$journal);
    if($journalHash!=='849f6fbc318d285aa735289eb4a1e14c6a8fc0a92210308a41e6b851e9afc037')throw new RuntimeException('Journal changed');
    $lines=file($journal,FILE_IGNORE_NEW_LINES);$receipt=json_decode(end($lines),true,512,JSON_THROW_ON_ERROR);$ctx=$receipt['context'];
    if($receipt['run']!==$run||$receipt['stage']!=='http_started'||$receipt['pending']!=='a_denials'
        ||$ctx['seeds']!==['a'=>1559,'b'=>1560]||$ctx['users']!==['a'=>4669]||$ctx['challenges']!==['a'=>702])throw new RuntimeException('Unexpected receipt');
    $stage='identity';$pdo=oc05FunctionalDatabase();FixtureDatabaseState::identity($pdo);
    $stage='rows';$rows=FixtureDatabaseState::read($pdo);$hashes=FixtureDatabaseState::hashes($rows);$original=$receipt['baseline'];
    if(array_keys($original)!==array_keys($hashes))throw new RuntimeException('Table drift');
    foreach($original as $table=>$items)foreach($items as $id=>$hash)if(($hashes[$table][$id]??null)!==$hash)throw new RuntimeException('Original row changed');
    if($hashes!==$receipt['last'])throw new RuntimeException('Unreceipted row drift');
    $added=[];$details=[];
    foreach($hashes as $table=>$items){$extra=array_diff_key($items,$original[$table]);if($extra)$added[$table]=array_keys($extra);}
    foreach(['rate_receipts'=>'rate_limit_events','delivery_receipts'=>'notification_logs'] as $kind=>$table){foreach($ctx[$kind] as $id=>$hash){if(($hashes[$table][$id]??null)!==$hash)throw new RuntimeException('History receipt changed');$details[$table][$id]=$hash;}}
    $u=$rows['users'][4669];$a=$rows['residents'][1559];$b=$rows['residents'][1560];$c=$rows['registration_email_otps'][702];
    if($u['verification_status']!=='verified'||(int)$a['user_id']!==4669||$a['verification_status']!=='pending'||$a['record_source']!=='admin_entry'||$b['user_id']!==null||$c['verified_at']===null||$c['consumed_at']===null)throw new RuntimeException('Outcome mismatch');
    $audit=array_values(array_filter($rows['admin_action_audit_logs'],static fn($r)=>(int)($r['target_user_id']??0)===4669));
    if(count($audit)!==1||(int)$audit[0]['actor_user_id']!==4669||$audit[0]['action_type']!=='resident_masterlist_auto_approved')throw new RuntimeException('Decision mismatch');
    $stage='uploads';$files=Phase7dPlan::fileMap(oroconnect_func_load_config()['upload_root']);$baseFiles=$receipt['files'];
    foreach($baseFiles as $key=>$hash)if(($files[$key]??null)!==$hash)throw new RuntimeException('Original file changed');
    $expected=$baseFiles;foreach($receipt['images'] as $image){if(isset($expected[$image['key']]))throw new RuntimeException('Image adoption');$expected[$image['key']]=$image['hash'];}ksort($expected);
    if($files!==$expected||count($receipt['images'])!==2)throw new RuntimeException('Unreceipted upload drift');
    $stage='phase7c';$pointer=dirname(__DIR__,2).'/uploads_func_test/phase6b-current.json';$pointerHash=hash_file('sha256',$pointer);
    if($pointerHash!=='40c0bf12b7f1bb62398bdf9048b20f511365a7a69213f16fa3e5bcbd1a1ac1f0')throw new RuntimeException('Phase7C pointer changed');
    $p=json_decode(file_get_contents($pointer),true,512,JSON_THROW_ON_ERROR);
    if(hash_file('sha256',$p['runtime_path'].'/phase7c-http-evidence.json')!=='2d8f7a17f48ff74ef7cd4b286a90ba318d86c11728e3bfaed4476867ff121664')throw new RuntimeException('Phase7C evidence changed');
    $stage='private_artifacts';$failure=$root.'/http-failure.json';$f=json_decode(file_get_contents($failure),true,512,JSON_THROW_ON_ERROR);
    if($f['complete']!==false)throw new RuntimeException('Unexpected completion');
    echo json_encode(['observation'=>'PASS','queries'=>'SELECT_only','run'=>$run,'database'=>'127.0.0.1:3307/oroconnect_func_test',
        'all_original_rows_unchanged'=>true,'current_rows_equal_last_confirmed_receipt'=>true,'original_files_unchanged'=>count($baseFiles),'owned_images_present'=>count($receipt['images']),
        'before_table_counts'=>array_map('count',$original),'after_table_counts'=>array_map('count',$hashes),'added_exact_ids'=>$added,'retained_history_row_hashes'=>$details,
        'account'=>['id'=>4669,'status'=>$u['verification_status']],'candidate_a'=>['id'=>1559,'user_id'=>(int)$a['user_id'],'identity_status'=>$a['verification_status']],
        'candidate_b'=>['id'=>1560,'user_id'=>null,'identity_status'=>$b['verification_status']],'challenge'=>['id'=>702,'verified'=>true,'consumed'=>true],
        'automatic_decision'=>['id'=>(int)$audit[0]['id'],'actor'=>4669,'target'=>4669,'count'=>1],
        'baseline_row_manifest_sha256'=>hash('sha256',json_encode($original,JSON_THROW_ON_ERROR)),'current_row_manifest_sha256'=>hash('sha256',json_encode($hashes,JSON_THROW_ON_ERROR)),
        'baseline_upload_manifest_sha256'=>hash('sha256',json_encode($baseFiles,JSON_THROW_ON_ERROR)),'current_upload_manifest_sha256'=>hash('sha256',json_encode($files,JSON_THROW_ON_ERROR)),
        'phase7c_pointer_sha256'=>$pointerHash,'journal_sha256'=>$journalHash,'failure_http_metadata_sha256'=>hash_file('sha256',$failure),
        'cleanup_executed'=>false,'pending_operation'=>$receipt['pending'],'lease_retained'=>true],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){$safe=['observation'=>'BLOCKED','stage'=>$stage,'code'=>'READ_ONLY_PRESERVATION_REFUSED'];if($e instanceof PDOException){$safe['sqlstate']=preg_match('/^[A-Z0-9]{5}$/D',(string)$e->getCode())?$e->getCode():'UNKNOWN';$safe['vendor_code']=(int)($e->errorInfo[1]??0);}echo json_encode($safe),PHP_EOL;exit(1);}
