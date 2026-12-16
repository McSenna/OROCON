<?php
declare(strict_types=1);
require_once __DIR__.'/../Authorization.php';
require_once __DIR__.'/../../services/RegistrationIntakeSubmissionService.php';
$root=Module01AProfile::root();$_SERVER['DOCUMENT_ROOT']=$root.'/http';
if(($argv[1]??'')==='prepare'){
 $v=json_decode(file_get_contents($root.'/race-request.json'),true,16,JSON_THROW_ON_ERROR);
 if(!preg_match('/^[a-zA-Z0-9,-]{16,128}$/D',$v['session']))exit(2);
 ini_set('session.save_path',$root.'/sessions');session_name('oroconnect_module01a_integration');session_id($v['session']);session_start();
 $secret=$_SESSION['module01a_owner']??null;if(!is_string($secret)||!preg_match('/^[a-f0-9]{64}$/D',$secret))exit(2);session_write_close();
 $f=fopen($root.'/race-work.json','xb');fwrite($f,json_encode(['scope'=>['session_hash'=>hash('sha256',$secret)],'request'=>$v['request']],JSON_THROW_ON_ERROR));fclose($f);echo 'PRIVATE_RACE_INPUT_PREPARED';exit;
}
$v=json_decode(file_get_contents($root.'/race-work.json'),true,16,JSON_THROW_ON_ERROR);$g=new Module01AAuthorization();
try{$r=(new RegistrationIntakeSubmissionService(Module01AProfile::db(),$g->codec(),$g))->submit($v['scope'],json_encode($v['request'],JSON_THROW_ON_ERROR));echo $r['submission_recorded']?'SUBMITTED':'UNEXPECTED';}
catch(RegistrationIntakePersistenceException $e){echo 'DENIED:'.$e->reason;}
