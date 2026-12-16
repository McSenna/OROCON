<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(2);
require_once __DIR__.'/../services/RegistrationRetentionWorker.php';
$checks=0;
$check=function(bool $v)use(&$checks):void{$checks++;if(!$v)throw new RuntimeException('FICTIONAL_PLAN_ASSERTION');};
$deny=function(callable $f)use($check):void{try{$f();}catch(Throwable){$check(true);return;}$check(false);};
$now=time();$c=['environment'=>'genuine-development','production_enabled'=>false,'retention_operator_user_id'=>1,
    'staff_capabilities'=>['1'=>['registration.retention.erase','registration.retention.retention_hold','registration.retention.retention_release','registration.retention.consent_withdrawn']]];
$a=['trial'=>['reviewer_user_ids'=>[1]],'retention'=>['version'=>'FICTIONAL-POLICY-NOT-APPROVED','execution_authorized'=>true,
    'expires_at'=>$now+60,'categories'=>['source_images'=>['trigger'=>'created','duration_seconds'=>1],
        'review_metadata'=>['trigger'=>'submitted','duration_seconds'=>2]]]]; // NOT retention recommendations.
foreach(['erase','retention_hold','retention_release','consent_withdrawn']as $action)foreach(['source_images','review_metadata']as $category){
    $v=RegistrationRetentionWorker::plan($c,$a,$category,$action,$now);
    $check($v['actor_id']===1&&$v['category']===$category&&$v['action']===$action&&$v['provider_backup_erasure']==='PROVIDER_AND_OTHER_BACKUPS_NOT_ASSERTED');
    $check($v['engine_category']===($category==='review_metadata'?'intake_metadata':$category));
}
foreach([['environment'=>'official-release'],['production_enabled'=>true],['retention_operator_user_id'=>2],['staff_capabilities'=>[]],['_official_release'=>[]]]as $change)
    $deny(fn()=>RegistrationRetentionWorker::plan(array_replace($c,$change),$a,'source_images','erase',$now));
foreach([['execution_authorized'=>false],['expires_at'=>$now],['categories'=>[]],['version'=>'bad version']]as $change){
    $b=$a;$b['retention']=array_replace($a['retention'],$change);$deny(fn()=>RegistrationRetentionWorker::plan($c,$b,'source_images','erase',$now));
}
$b=$a;$b['trial']['reviewer_user_ids']=[];$deny(fn()=>RegistrationRetentionWorker::plan($c,$b,'source_images','erase',$now));
$b=$a;$b['retention']['categories']['source_images']['trigger']='invented';$deny(fn()=>RegistrationRetentionWorker::plan($c,$b,'source_images','erase',$now));
$deny(fn()=>RegistrationRetentionWorker::plan($c,$a,'backup','erase',$now));
$deny(fn()=>RegistrationRetentionWorker::plan($c,$a,'source_images','activate',$now));
$asset=new class implements RegistrationRetentionAsset{
    public array $calls=[];
    public function inspect(array $e):array{$this->calls[]='inspect';return ['fictional'=>true];}
    public function erase(array $r):void{$this->calls[]='erase';}
    public function absent(array $r):bool{$this->calls[]='absent';return true;}
};
$allowed=true;$admit=static function()use(&$allowed):void{if(!$allowed)throw new RuntimeException('REVOKED');};
$guard=new RegistrationRetentionGuardedAsset($asset,$admit);
$check($guard->inspect([])===['fictional'=>true]);$guard->erase([]);$check($guard->absent([]));
$check($asset->calls===['inspect','erase','absent']);$allowed=false;
$deny(fn()=>$guard->inspect([]));$deny(fn()=>$guard->erase([]));$deny(fn()=>$guard->absent([]));
$check($asset->calls===['inspect','erase','absent']);
echo json_encode(['status'=>'PASS','checks'=>$checks,'scope'=>'pure plan admission only; worker DB/filesystem execution NOT TESTED',
    'database_connections'=>0,'files_erased'=>0,'provider_calls'=>0]),PHP_EOL;
