<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==['mysql'])exit(2);
require_once __DIR__.'/../../services/scheduled/ScheduledEmailQueue.php';
$mode=$argv[1]??'';$root=$argv[2]??'';
if(!in_array($mode,['setup','worker1','worker2','verify','shutdown'],true)||!preg_match('~/\.build-private/scheduled-email-native-20261209-r[1234]$~D',str_replace('\\','/',$root)))exit(2);
$cfg=json_decode(file_get_contents($root.'/fixture-connection.json'),true,8,JSON_THROW_ON_ERROR);
if(($cfg['port']??null)!==13317||($cfg['database']??null)!=='oc_scheduled_local_20261209_r1')exit(2);
$db=new PDO('mysql:host=127.0.0.1;port=13317;charset=utf8mb4','root',$cfg['password'],[
 PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
$native=$db->query('SELECT @@port AS port,@@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
$normalize=static fn($v)=>strtolower(rtrim(str_replace('\\','/',$v),'/'));
if((int)$native['port']!==13317||$normalize($native['datadir'])!==$normalize($root.'/data'))throw new RuntimeException('ISOLATED_NATIVE_DATABASE_IDENTITY_REQUIRED');
if($mode==='shutdown'){$db->exec('SHUTDOWN');echo '{"status":"OWNED_FIXTURE_SHUTDOWN_REQUESTED"}',PHP_EOL;exit;}
if($mode==='setup')$db->exec('CREATE DATABASE oc_scheduled_local_20261209_r1 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$db->exec('USE oc_scheduled_local_20261209_r1');$db->exec('SET SESSION innodb_lock_wait_timeout=5');
final class NativeQueueFixtureAuthorization implements ScheduledEmailAuthorization
{
 public function requireOriginator(PDO $db,int $actor):void{$this->requireAdministrator($db,$actor);}
 public function __construct(private string $datadir,public bool $creation=false){}
 public function requireAdministrator(PDO $db,int $actor):void{$this->requireWorker($db);$q=$db->prepare("SELECT COUNT(*) FROM users WHERE id=? AND role='admin' AND verification_status='verified'");$q->execute([$actor]);if($actor!==1||(int)$q->fetchColumn()!==1)throw new RuntimeException('FICTIONAL_ADMIN_REQUIRED');}
 public function requireWorker(PDO $db):void{$v=$db->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);if($v['db']!=='oc_scheduled_local_20261209_r1'||(int)$v['port']!==13317||strtolower(rtrim(str_replace('\\','/',$v['datadir']),'/'))!==strtolower(rtrim(str_replace('\\','/',$this->datadir),'/')))throw new RuntimeException('LOCAL_FIXTURE_ONLY');}
 public function now():DateTimeImmutable{return new DateTimeImmutable($this->creation?'2026-12-09T00:00:00Z':'2026-12-09T02:00:00Z');}
}
$auth=new NativeQueueFixtureAuthorization($root.'/data',$mode==='setup');
if($mode==='setup'){
 foreach([
 "CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,role VARCHAR(20),verification_status VARCHAR(20)) ENGINE=InnoDB",
 "INSERT INTO users VALUES(1,'admin','verified')",
 "CREATE TABLE scheduled_notifications(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED,type ENUM('email','sms') NOT NULL,recipient VARCHAR(255) NOT NULL,payload_json JSON NOT NULL,template_type VARCHAR(100),scheduled_for DATETIME NOT NULL,status ENUM('pending','sent','failed','cancelled') NOT NULL DEFAULT 'pending',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB",
 "CREATE TABLE admin_action_audit_logs(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,action_type VARCHAR(120),actor_user_id INT,target_user_id INT,metadata_json JSON,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB",
 file_get_contents(__DIR__.'/../../migrations/20261209_scheduled_email_dispatches.REVIEW.sql')
 ]as $sql)$db->exec($sql);
 $queue=new ScheduledEmailQueue($db,$auth);$created=$queue->create(1,['type'=>'email','recipient'=>'fictional@example.invalid','subject'=>'SYNTHETIC','message'=>'SYNTHETIC native queue fixture','scheduled_for'=>'2026-12-09T09:00'],str_repeat('a',64));
 if($created['id']!==1)throw new RuntimeException('EXPECTED_FIXTURE_REFERENCE');
 echo json_encode(['status'=>'FICTIONAL_NATIVE_FIXTURE_READY','actual_review_ddl_applied_to_fixture_only'=>true,
 'local_server_version'=>(string)$db->query('SELECT VERSION()')->fetchColumn(),'production_connections'=>0]),PHP_EOL;exit;
}
if($mode==='verify'){
 $source=$db->query('SELECT status FROM scheduled_notifications WHERE id=1')->fetchColumn();
 $claim=$db->query('SELECT state FROM scheduled_email_dispatches WHERE schedule_id=1')->fetchColumn();
 $audits=(int)$db->query('SELECT COUNT(*) FROM admin_action_audit_logs')->fetchColumn();
 $count=(int)$db->query('SELECT COUNT(*) FROM scheduled_notifications')->fetchColumn();
 $events=is_file($root.'/inert-handoffs.txt')?file($root.'/inert-handoffs.txt',FILE_IGNORE_NEW_LINES):[];
 $cancelRace=($cfg['cancel_race']??false)===true;
 $accepted=$source==='sent'&&$claim==='accepted'&&$audits===3&&count($events)===1;
 $cancelled=$source==='cancelled'&&$claim==='cancelled'&&$audits===2&&count($events)===0;
 if($count!==1||!($accepted||($cancelRace&&$cancelled)))throw new RuntimeException('NATIVE_CONCURRENT_CLAIM_ACCEPTANCE_FAILED');
 echo json_encode(['status'=>'PASS','scenario'=>$cancelRace?'CANCELLATION_VS_DISPATCH':'TWO_DISPATCHERS',
 'native_concurrent_workers'=>2,'inert_transport_handoffs'=>count($events),'source_rows'=>1,
 'atomic_audit_rows'=>$audits,'claim_state'=>$claim,'delivery_confirmed'=>false,'real_smtp_calls'=>0,'production_connections'=>0]),PHP_EOL;exit;
}
file_put_contents($root.'/'.$mode.'.ready','SYNTHETIC',LOCK_EX);
$began=microtime(true);while(!is_file($root.'/release-workers')){if(microtime(true)-$began>10)throw new RuntimeException('FIXTURE_BARRIER_TIMEOUT');usleep(10000);}
$transport=new class($root)implements ScheduledEmailTransport{
 public function __construct(private string $root){}
 public function send(string $recipient,string $subject,string $html):string{file_put_contents($this->root.'/inert-handoffs.txt',"INERT\n",FILE_APPEND|LOCK_EX);usleep(1000000);return 'accepted';}
};
$queue=new ScheduledEmailQueue($db,$auth);
if($mode==='worker2'&&($cfg['cancel_race']??false)===true){
 try{$result=$queue->cancel(1,1);}
 catch(ScheduledEmailQueueException $e){
  if($e->getMessage()!=='A reserved or completed handoff cannot be cancelled or retried.')throw $e;
  $state=$queue->states(1)[0]['dispatch_state']??null;
  if(!in_array($state,['dispatching','accepted'],true))throw new RuntimeException('CANCEL_RACE_STATE_UNCONFIRMED');
  $result=['cancellation_refused_after_reservation'=>true];
 }
}else{$result=$queue->dispatch(1,$transport);}
echo json_encode(['status'=>'WORKER_COMPLETED','result'=>$result]),PHP_EOL;
