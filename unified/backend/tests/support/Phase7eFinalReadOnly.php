<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
ini_set('display_errors','0');set_error_handler(static function():never{throw new RuntimeException('Observer refused');});$stage='arguments';
try{
    if(count($argv)!==2||!preg_match('/^[a-f0-9]{32}$/D',$argv[1]))throw new RuntimeException('Run required');
    require_once __DIR__.'/Phase7eCompletion.php';require_once __DIR__.'/FunctionalDatabase.php';
    $run=$argv[1];$base='C:/xampp/apache/oroconnect-local-approval';$root=$base.'/phase7e-'.$run;
    $stage='identity_rows_files';$pdo=oc05FunctionalDatabase();$r=Phase7eCompletion::verify($pdo,$root,$run,oroconnect_func_load_config()['upload_root']);
    $stage='http_receipt';$bytes=Phase7dRecoveryPlan::readEvidenceFile($root.'/http-evidence.json');$http=json_decode($bytes,true,512,JSON_THROW_ON_ERROR);
    if(($http['complete']??null)!==true||count($http['events'])!==20||($http['cleanup']['independent_preservation']??null)!==$r)Phase7dPlan::refuse();
    $expected=[['csrf-token','GET',200],['register/email-otp/request','POST',200],['csrf-token','GET',200],['register/email-otp/verify','POST',200],
        ['csrf-token','GET',200],['register','POST',200],['csrf-token','GET',200],['login','POST',403],['me','GET',401],['registration/status','GET',200],
        ['logout','POST',403],['registration/status','GET',200],['logout','POST',403],['registration/status','GET',200],
        ['documents/my-requests/'.$r['owned_rows']['users'][0],'GET',401],['admin/auto-approvals','GET',null],
        ['csrf-token','GET',200],['logout','POST',200],['registration/status','GET',401],['me','GET',401]];
    foreach($expected as $i=>[$route,$method,$code]){$e=$http['events'][$i];if($e['route']!==$route||$e['method']!==$method||($code!==null?$e['status']!==$code:!in_array($e['status'],[401,403],true)))Phase7dPlan::refuse();}
    if($http['events'][5]['account_status']!=='pending'||$http['events'][7]['status_only']!==true)Phase7dPlan::refuse();
    $stage='lease';foreach(['phase7d-active.lock','phase7e-active.lock'] as $name)if(file_exists($base.'/'.$name)||is_link($base.'/'.$name))Phase7dPlan::refuse();
    if(Phase7dRecoveryPlan::readEvidenceFile($root.'/phase7d-active.lock.completed')!==$run)Phase7dPlan::refuse();
    $r['events']=$http['events'];$r['http_evidence_sha256']=hash('sha256',$bytes);$r['lease_archived_verified']=true;$r['active_lease_absent']=true;$r['lease_archive_sha256']=hash('sha256',$run);
    echo json_encode($r,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){echo json_encode(['verification'=>'BLOCKED','stage'=>$stage,'code'=>'FINAL_OBSERVER_REFUSED']),PHP_EOL;exit(1);}
