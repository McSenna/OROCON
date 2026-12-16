<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
ini_set('display_errors','0');set_error_handler(static function():never{throw new RuntimeException('Observer refused');});$stage='arguments';
try{
    if(count($argv)!==2||!preg_match('/^[a-f0-9]{32}$/D',$argv[1]))throw new RuntimeException('Run required');
    require_once __DIR__.'/Phase7fCompletion.php';require_once __DIR__.'/FunctionalDatabase.php';
    $profile=$phase7FinalProfile??'phase7f';Phase7fCompletion::baselineForProfile($profile);
    $run=$argv[1];$base='C:/xampp/apache/oroconnect-local-approval';$root=$base.'/'.$profile.'-'.$run;
    $stage='identity_rows_files';$pdo=oc05FunctionalDatabase();$r=Phase7fCompletion::verify($pdo,$root,$run,oroconnect_func_load_config()['upload_root'],$profile);
    $stage='http_receipt';$bytes=Phase7dRecoveryPlan::readEvidenceFile($root.'/http-evidence.json');$http=json_decode($bytes,true,512,JSON_THROW_ON_ERROR);
    if(($http['complete']??null)!==true||count($http['events'])!==28||($http['cleanup']['independent_preservation']??null)!==$r)Phase7dPlan::refuse();
    $uid=$r['owned_rows']['users'][0];
    $expected=[['csrf-token','GET',200],['register/email-otp/request','POST',200],['csrf-token','GET',200],['register/email-otp/verify','POST',200],
        ['csrf-token','GET',200],['register','POST',200],['csrf-token','GET',200],['register/email-otp/verify','POST',422],
        ['csrf-token','GET',200],['login','POST',200],['me','GET',200],['resident/profile/'.$uid,'GET',200],
        ['logout','POST',403],['me','GET',200],['logout','POST',403],['me','GET',200],['csrf-token','GET',200],['documents/request','POST',403],
        ['csrf-token','GET',200],['appointment/create','POST',403],['documents/my-requests/'.$uid,'GET',200],['complaint/user/'.$uid,'GET',200],
        ['documents/my-requests/'.$uid,'GET',401],['admin/auto-approvals','GET',403],['csrf-token','GET',200],['logout','POST',200],['me','GET',401],['me','GET',401]];
    foreach($expected as $i=>[$route,$method,$code]){$e=$http['events'][$i];if($e['route']!==$route||$e['method']!==$method||$e['status']!==$code)Phase7dPlan::refuse();}
    if($http['events'][5]['account_status']!=='verified'||$http['events'][9]['status_only']!==false)Phase7dPlan::refuse();
    $stage='lease';foreach(['phase7d-active.lock','phase7e-active.lock','phase7f-active.lock','phase7g-active.lock'] as $name)if(file_exists($base.'/'.$name)||is_link($base.'/'.$name))Phase7dPlan::refuse();
    if(Phase7dRecoveryPlan::readEvidenceFile($root.'/phase7d-active.lock.completed')!==$run)Phase7dPlan::refuse();
    $r['events']=$http['events'];$r['http_evidence_sha256']=hash('sha256',$bytes);$r['lease_archived_verified']=true;$r['active_lease_absent']=true;$r['lease_archive_sha256']=hash('sha256',$run);
    echo json_encode($r,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){echo json_encode(['verification'=>'BLOCKED','stage'=>$stage,'code'=>'FINAL_F_OBSERVER_REFUSED']),PHP_EOL;exit(1);}
