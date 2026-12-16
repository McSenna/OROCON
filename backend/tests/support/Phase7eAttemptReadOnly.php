<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
ini_set('display_errors','0');set_error_handler(static function():never{throw new RuntimeException('Read-only observation refused');});
$stage='arguments';
try{
    if(count($argv)!==1)throw new RuntimeException('No apply mode');
    require_once __DIR__.'/Phase7dRecoveryPlan.php';require_once __DIR__.'/FixtureDatabaseState.php';require_once __DIR__.'/FunctionalDatabase.php';
    $run='8497fc6748eab4e40a82f6b2aa69092f';$base='C:/xampp/apache/oroconnect-local-approval';$root=$base.'/phase7e-'.$run;
    $stage='receipts';
    $journal=Phase7dRecoveryPlan::readEvidenceFile($root.'/journal.jsonl');
    $failure=Phase7dRecoveryPlan::readEvidenceFile($root.'/http-failure.json');
    if(hash('sha256',$journal)!=='fab652acdf1bf9c21b910360ba49438c0147e948f0c16f11791bff9d5cd657a0'
        ||hash('sha256',$failure)!=='28cf3d5768af8c9f15343ff87f9a18f1384e0c95b6ffff2e4f059f6b3a566368')throw new RuntimeException('Pinned evidence changed');
    if(Phase7dRecoveryPlan::readEvidenceFile($base.'/phase7d-active.lock')!==$run)throw new RuntimeException('Lease mismatch');
    $lines=explode("\n",rtrim($journal,"\n"));$entries=[];
    foreach($lines as $line){$v=json_decode($line,true,512,JSON_THROW_ON_ERROR);if(($v['run']??null)!==$run)throw new RuntimeException('Run mismatch');$entries[]=$v;}
    $first=$entries[0];$last=$entries[array_key_last($entries)];
    $http=json_decode($failure,true,512,JSON_THROW_ON_ERROR);if(($http['complete']??null)!==false)throw new RuntimeException('Failure receipt mismatch');
    $baseline=$first['baseline'];$baseFiles=$first['files'];
    if(hash('sha256',json_encode($baseline,JSON_THROW_ON_ERROR))!=='baa154249ad2233b03f24e93dd5a77cea72929da8fcabd5b6c0ff3d94a4a2beb'
        ||hash('sha256',json_encode($baseFiles,JSON_THROW_ON_ERROR))!=='61299216d14f68d077ad4710c574d5461e416eadf421841ff1d85ae129c36d27')throw new RuntimeException('Baseline mismatch');
    $stage='identity';$pdo=oc05FunctionalDatabase();FixtureDatabaseState::identity($pdo);
    $stage='original_rows';$rows=FixtureDatabaseState::read($pdo);$current=FixtureDatabaseState::hashes($rows);
    if(array_keys($baseline)!==array_keys($current))throw new RuntimeException('Tables changed');$added=[];
    foreach($baseline as $t=>$items){foreach($items as $id=>$h)if(($current[$t][$id]??null)!==$h)throw new RuntimeException('Original changed');$added[$t]=array_diff_key($current[$t],$items);}
    $stage='known_stopped_state';
    require_once __DIR__.'/../../synthetic/apache/Phase7ePlan.php';
    if($last['pending']!=='b_verify'||$last['context']['pending']!==true||$last['context']['uncertain']!==false||$current!==$last['last']
        ||$last['context']['plan']!==Phase7ePlan::scenarios($run)||count($http['events'])!==4
        ||$http['events'][3]['route']!=='register/email-otp/verify'||$http['events'][3]['status']!==422)throw new RuntimeException('Unknown stopped state');
    // Read-only assessment of a known failed response, not a success receipt or
    // permission to clear the original pending operation. Journal remains unchanged.
    $assessment=$last['context'];$assessment['pending']=false;
    $inv=Phase7ePlan::inventory($baseline,$rows,$assessment);
    Phase7dRecoveryPlan::assertSemanticReferences($rows,$inv['owned']);
    $backlinks=Phase7dRecoveryPlan::readBacklinks($pdo,$inv['owned']);
    $stage='original_files';$files=Phase7dPlan::fileMap(oroconnect_func_load_config()['upload_root']);
    foreach($baseFiles as $key=>$h)if(($files[$key]??null)!==$h)throw new RuntimeException('Original file changed');
    $stage='phase7c';$pointer=dirname(__DIR__,2).'/uploads_func_test/phase6b-current.json';
    if(hash_file('sha256',$pointer)!=='40c0bf12b7f1bb62398bdf9048b20f511365a7a69213f16fa3e5bcbd1a1ac1f0')throw new RuntimeException('Phase7C changed');
    $p=json_decode(file_get_contents($pointer),true,512,JSON_THROW_ON_ERROR);
    if(hash_file('sha256',$p['runtime_path'].'/phase7c-http-evidence.json')!=='2d8f7a17f48ff74ef7cd4b286a90ba318d86c11728e3bfaed4476867ff121664')throw new RuntimeException('Phase7C evidence changed');
    $challenges=[];foreach(array_keys($added['registration_email_otps']) as $id){$r=$rows['registration_email_otps'][$id];$challenges[]=['id'=>(int)$id,'verified'=>$r['verified_at']!==null,'consumed'=>$r['consumed_at']!==null,'attempts'=>(int)$r['attempts']];}
    $events=[];foreach($http['events'] as $e)$events[]=array_intersect_key($e,array_flip(['route','method','status','success','status_only','account_status']));
    $stages=[];foreach($entries as $e)$stages[]=['stage'=>$e['stage'],'pending'=>$e['pending']];
    echo json_encode(['observation'=>'PASS','queries'=>'SELECT_only','run'=>$run,'journal_sha256'=>hash('sha256',$journal),'http_failure_sha256'=>hash('sha256',$failure),
        'journal_entries'=>count($entries),'stages'=>$stages,'pending'=>$last['pending'],'uncertain'=>$last['context']['uncertain'],
        'confirmed_seeds'=>$last['context']['seeds'],'confirmed_users'=>$last['context']['users'],'confirmed_challenges'=>$last['context']['challenges'],
        'all_original_rows_unchanged'=>true,'live_matches_last_confirmed_row_manifest'=>$current===$last['last'],
        'row_manifest_sha256'=>hash('sha256',json_encode($current,JSON_THROW_ON_ERROR)),
        'added_row_ids_and_hashes'=>$added,'challenge_states'=>$challenges,
        'read_only_owned_inventory'=>$inv['owned'],'retained_history'=>$inv['retained'],'backlinks'=>$backlinks,
        'table_counts'=>array_map('count',$rows),
        'original_files_verified'=>count($baseFiles),'added_file_count'=>count(array_diff_key($files,$baseFiles)),
        'upload_manifest_sha256'=>hash('sha256',json_encode($files,JSON_THROW_ON_ERROR)),'events'=>$events,
        'lease_present'=>true,'lease_archived'=>false,'phase7c_unchanged'=>true,'cleanup_performed'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){echo json_encode(['observation'=>'BLOCKED','stage'=>$stage,'code'=>'READ_ONLY_OBSERVATION_REFUSED']),PHP_EOL;exit(1);}
