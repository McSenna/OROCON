<?php
declare(strict_types=1);
// Test composition only. No HTTP entry,SMTP transport,production grant or worker activation.
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../../backend/integration/Profile.php';
require_once __DIR__.'/../../backend/services/scheduled/ScheduledEmailQueue.php';
$c=Module01AProfile::config();$root=Module01AProfile::root();$mode=$argv[1]??'';
if(!in_array($mode,['setup','claim1','claim2','race1','race2','verify'],true)
 ||$c['environment']!=='isolated-development'||$c['production_enabled']!==false
 ||$c['provider_dispatch_enabled']!==false||$c['mail_transport']!=='fake'
 ||($c['db_port']??null)!==33975||!preg_match('~/oroconnect-unified-local-[a-f0-9]{16}$~D',str_replace('\\','/',$root)))exit(2);
$dir=$root.'/scheduled-native-r1';if(!is_dir($dir)||is_link($dir))exit(2);
$db=Module01AProfile::db();Module01AProfile::verify($db);
if((int)$db->query("SELECT COUNT(*) FROM users WHERE email NOT LIKE '%@fixture.invalid'")->fetchColumn()!==0)throw new RuntimeException('FICTIONAL_ACCOUNTS_ONLY');
$accounts=json_decode(file_get_contents($root.'/accounts.json'),true,8,JSON_THROW_ON_ERROR);$admin=(int)$accounts['admin']['id'];
final class ExistingLocalQueueAuthorization implements ScheduledEmailAuthorization {
 public function __construct(private int $admin,private bool $creation){}
 public function requireWorker(PDO $db):void{Module01AProfile::verify($db);}
 public function requireAdministrator(PDO $db,int $actor):void{
  $this->requireWorker($db);$s=$db->prepare("SELECT COUNT(*) FROM users WHERE id=? AND role='admin' AND verification_status='verified' AND email='admin@fixture.invalid'");$s->execute([$actor]);
  if($actor!==$this->admin||(int)$s->fetchColumn()!==1)throw new ScheduledEmailOriginatorDenied('LOCAL_FICTIONAL_ADMIN_REQUIRED');
 }
 public function requireOriginator(PDO $db,int $actor):void{$this->requireAdministrator($db,$actor);}
 public function now():DateTimeImmutable{return new DateTimeImmutable($this->creation?'2026-12-09T00:00:00Z':'2026-12-09T02:00:00Z');}
}
$queue=new ScheduledEmailQueue($db,new ExistingLocalQueueAuthorization($admin,$mode==='setup'));
$db->exec('SET SESSION innodb_lock_wait_timeout=5');
if($mode==='setup'){
 if((int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='scheduled_email_dispatches'")->fetchColumn()!==0)throw new RuntimeException('PRESERVE_EXISTING_QUEUE_TABLE');
 $db->exec(file_get_contents(__DIR__.'/../../backend/migrations/20261209_scheduled_email_dispatches.REVIEW.sql'));
 $ids=[];
 foreach(['claim','race']as $scenario){
  $input=['type'=>'email','recipient'=>'fictional@fixture.invalid','subject'=>'FICTIONAL LOCAL QUEUE TEST','message'=>'INERT TRANSPORT ONLY: '.$scenario,'scheduled_for'=>'2026-12-09T09:00'];
  $ids[$scenario]=$queue->create($admin,$input,hash('sha256','existing-local-scheduled-native-r1-'.$scenario))['id'];
 }
 if(file_exists($dir.'/ids.json'))throw new RuntimeException('PRESERVE_QUEUE_ATTEMPT');
 file_put_contents($dir.'/ids.json',json_encode($ids,JSON_THROW_ON_ERROR),LOCK_EX);
 echo json_encode(['status'=>'CURRENT_REVIEW_DDL_IN_FICTIONAL_SCHEMA_ONLY','native_database_version'=>$db->query('SELECT VERSION()')->fetchColumn(),'source_rows_created'=>2,'real_smtp_calls'=>0]),PHP_EOL;exit;
}
$ids=json_decode(file_get_contents($dir.'/ids.json'),true,8,JSON_THROW_ON_ERROR);
if($mode==='verify'){
 $checks=[];
 foreach($ids as $scenario=>$id){
  $s=$db->prepare('SELECT d.state,n.status FROM scheduled_email_dispatches d JOIN scheduled_notifications n ON n.id=d.schedule_id WHERE d.schedule_id=?');$s->execute([$id]);$row=$s->fetch(PDO::FETCH_ASSOC);
  $s=$db->prepare("SELECT COUNT(*) FROM admin_action_audit_logs WHERE action_type='scheduled_email_queue' AND JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.schedule_id'))=?");$s->execute([(string)$id]);$audits=(int)$s->fetchColumn();
  $events=is_file($dir.'/'.$scenario.'-inert.txt')?file($dir.'/'.$scenario.'-inert.txt',FILE_IGNORE_NEW_LINES):[];
  $accepted=$row['state']==='accepted'&&$row['status']==='sent'&&count($events)===1&&$audits===3;
  $cancelled=$row['state']==='cancelled'&&$row['status']==='cancelled'&&count($events)===0&&$audits===2;
  $checks[]=['scenario'=>$scenario==='claim'?'TWO_CURRENT_REVISION_DISPATCHERS':'CANCELLATION_VS_DISPATCH','pass'=>$accepted||($scenario==='race'&&$cancelled),
   'inert_handoffs'=>count($events),'atomic_audit_rows'=>$audits,'claim_state'=>$row['state']];
 }
 echo json_encode(['status'=>array_reduce($checks,fn($ok,$v)=>$ok&&$v['pass'],true)?'PASS':'CONFIRMED_FAILURE','checks'=>$checks,
  'real_smtp_calls'=>0,'delivery_confirmed'=>false,'production_connections'=>0,'production_worker_activated'=>false]),PHP_EOL;exit;
}
$scenario=str_starts_with($mode,'claim')?'claim':'race';
file_put_contents($dir.'/'.$mode.'.ready','FICTIONAL',LOCK_EX);$began=microtime(true);
while(!is_file($dir.'/'.$scenario.'-release')){if(microtime(true)-$began>15)throw new RuntimeException('LOCAL_BARRIER_TIMEOUT');usleep(10000);}
$transport=new class($dir,$scenario)implements ScheduledEmailTransport{
 public function __construct(private string $dir,private string $scenario){}
 public function send(string $recipient,string $subject,string $html):string{
  if($recipient!=='fictional@fixture.invalid')throw new RuntimeException('FICTIONAL_RECIPIENT_ONLY');
  file_put_contents($this->dir.'/'.$this->scenario.'-inert.txt',"INERT\n",FILE_APPEND|LOCK_EX);usleep(250000);return 'accepted';
 }
};
if($mode==='race2'){
 try{$queue->cancel($admin,$ids[$scenario]);}
 catch(ScheduledEmailQueueException $e){
  if($e->getMessage()!=='A reserved or completed handoff cannot be cancelled or retried.')throw $e;
  $states=$queue->states($admin);$state=null;foreach($states as $s)if($s['id']===$ids[$scenario])$state=$s['dispatch_state'];
  if(!in_array($state,['dispatching','accepted'],true))throw new RuntimeException('CANCEL_RACE_UNCONFIRMED');
 }
}else $queue->dispatch($ids[$scenario],$transport);
echo '{"status":"CURRENT_NATIVE_FIXTURE_WORKER_COMPLETED","real_smtp_calls":0}',PHP_EOL;
