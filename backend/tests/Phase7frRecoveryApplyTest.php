<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(1);
require_once __DIR__.'/support/Phase7frRecoveryApply.php';
// Existing native-constructor-free PDO model; its own tests stay driver-free.
ob_start();try{require __DIR__.'/Phase7dRecoveryApplyTest.php';}finally{ob_end_clean();}
$frChecks=0;$check=static function(bool $b)use(&$frChecks){if(!$b)throw new RuntimeException('F recovery apply assertion');++$frChecks;};
$refuses=static function(callable $f):bool{try{$f();return false;}catch(RuntimeException $e){return true;}};
$model=array_fill_keys(Phase7dPlan::TABLES,[]);
foreach(Phase7frRecoveryPlan::OWNED as $t=>$ids)foreach($ids as $id)$model[$t][$id]=['id'=>$id,'model_owned'=>true];
$model['admin_action_audit_logs'][7]=['id'=>7,'action_type'=>'original'];ksort($model['admin_action_audit_logs']);
foreach([6475,6476,6477,6478] as $id)$model['rate_limit_events'][$id]=['id'=>$id,'model_retained'=>true];
$model['notification_logs'][1588]=['id'=>1588,'model_retained'=>true];ksort($model['notification_logs']);ksort($model);
$after=$model;foreach(Phase7frRecoveryPlan::OWNED as $t=>$ids)foreach($ids as $id)unset($after[$t][$id]);
$assess=static function(array $rows)use($model,$after):array{
 if(FixtureDatabaseState::hashes($rows)!==FixtureDatabaseState::hashes($model))FixtureDatabaseState::refuse();
 $deletes=[];foreach(Phase7dPlan::DELETE_ORDER as $t)foreach(Phase7frRecoveryPlan::OWNED[$t]??[] as $id)$deletes[]=['table'=>$t,'id'=>$id,'expected_affected_rows'=>1];
 return ['owned'=>Phase7frRecoveryPlan::OWNED,'deletes'=>$deletes,'expected_after_row_manifest_sha256'=>Phase7dRecoveryApply::digest(FixtureDatabaseState::hashes($after))];
};
$events=[];$record=static function($stage,$facts=[])use(&$events){$events[]=$stage;};$verify=static function($rows,$plan){};
$db=new ApplyPdo($model);$r=Phase7frRecoveryApply::transaction($db,$assess,$verify,$record);
$check($db->deletes===15&&$db->commits===1&&$db->rollbacks===0&&$r['database_cleanup_verified']);$check($db->rows===$after);
$check($db->deleted===[['verification_review_logs',1562],['verification_timelines',1474],['verification_timelines',1475],['registration_submissions',289],['user_notifications',642],['user_notifications',643],['notification_logs',1589],['notification_logs',1590],['notification_logs',1591],['notification_logs',1592],['admin_action_audit_logs',2248],['face_verification_logs',1706],['residents',1564],['users',4671],['registration_email_otps',705]]);
$check(isset($db->rows['admin_action_audit_logs'][7],$db->rows['notification_logs'][1588])&&count($db->rows['rate_limit_events'])===4);
$count=$db->deletes;$check($refuses(fn()=>Phase7frRecoveryApply::transaction($db,$assess,$verify,$record))&&$db->deletes===$count);
foreach(['wrongIdentity','unknownBacklink','zeroAffected','failDelete','commitFalse','commitThrows','rollbackFalse','postCommitDrift'] as $fault){
 $db=new ApplyPdo($model);$db->$fault=$fault==='failDelete'?2:true;if($fault==='rollbackFalse')$db->failDelete=2;$events=[];
 $check($refuses(fn()=>Phase7frRecoveryApply::transaction($db,$assess,$verify,$record)));
 if(in_array($fault,['commitFalse','commitThrows','postCommitDrift'],true))$check($db->rollbacks===0&&in_array('database_outcome_uncertain',$events,true));
 elseif($fault==='rollbackFalse')$check(in_array('rollback_uncertain',$events,true));
 else $check($db->rows===$model);
}
foreach(['before_delete','commit_attempted'] as $failure){$db=new ApplyPdo($model);$check($refuses(fn()=>Phase7frRecoveryApply::transaction($db,$assess,$verify,static function($stage)use($failure){if($stage===$failure)throw new RuntimeException('Receipt refusal');}))&&$db->rows===$model&&$db->commits===0);}
$db=new ApplyPdo($model);$check($refuses(fn()=>Phase7frRecoveryApply::transaction($db,$assess,static function(){throw new RuntimeException('Ownership/file refusal');},$record))&&$db->deletes===0);
$db=new ApplyPdo($model);$bad=static function($rows)use($assess){$p=$assess($rows);$p['deletes'][0]['id']=999;return $p;};$check($refuses(fn()=>Phase7frRecoveryApply::transaction($db,$bad,$verify,$record))&&$db->deletes===0);
$tmp=sys_get_temp_dir().'/phase7fr_apply_'.bin2hex(random_bytes(8));mkdir($tmp,0700);mkdir($tmp.'/run');$lease=null;
try{
 $source=$tmp.'/phase7d-active.lock';$dest=$tmp.'/run/phase7d-active.lock.completed';file_put_contents($source,Phase7frRecoveryPlan::RUN);
 $lease=fopen($source,'rb');flock($lease,LOCK_EX|LOCK_NB);$verifyLease=static function()use(&$lease){rewind($lease);if(stream_get_contents($lease)!==Phase7frRecoveryPlan::RUN)FixtureDatabaseState::refuse();};
 $hash=Phase7frRecoveryApply::archiveLease($source,$dest,$lease,$verifyLease);$check(!file_exists($source)&&$lease===null&&file_get_contents($dest)===Phase7frRecoveryPlan::RUN&&$hash==='1c3534a92bcdb638a102469f20f3ac9653125ca2995d9446b69f054f571aeb28');
 file_put_contents($source,Phase7frRecoveryPlan::RUN);$lease=fopen($source,'rb');flock($lease,LOCK_EX|LOCK_NB);$check($refuses(fn()=>Phase7frRecoveryApply::archiveLease($source,$dest,$lease,$verifyLease))&&is_file($source));
 fclose($lease);$lease=null;unlink($dest);file_put_contents($source,'foreign');$lease=fopen($source,'rb');flock($lease,LOCK_EX|LOCK_NB);$check($refuses(fn()=>Phase7frRecoveryApply::archiveLease($source,$dest,$lease,$verifyLease))&&!file_exists($dest));
}finally{if(is_resource($lease))fclose($lease);foreach([$tmp.'/phase7d-active.lock',$tmp.'/run/phase7d-active.lock.completed'] as $p)if(is_file($p))unlink($p);rmdir($tmp.'/run');rmdir($tmp);}
echo "$frChecks database-free F recovery executor checks passed.\n";
