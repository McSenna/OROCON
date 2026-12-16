<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==['sqlite'])exit(2);
require_once __DIR__.'/../services/ComplaintWorkflowService.php';
require_once __DIR__.'/../services/ServiceAssistant.php';
require_once __DIR__.'/../services/RegistrationIntakeJson.php';
require_once __DIR__.'/../migrations/ComplaintLifecycleSchema.php';
$checks=0;
function cc(bool $v,string $label):void{global $checks;$checks++;if(!$v)throw new RuntimeException('FAIL: '.$label);}
function fails(callable $work,string $label,?int $code=null):void{try{$work();}catch(Throwable $e){cc($code===null||($e instanceof ComplaintWorkflowException&&$e->httpStatus===$code),$label);return;}cc(false,$label);}
final class ComplaintMemoryPdo extends PDO {
 public string $fault='';
 public function prepare(string $query,array $options=[]):PDOStatement|false{if(($this->fault==='notice'&&str_contains($query,'INSERT INTO user_notifications'))||($this->fault==='audit'&&str_contains($query,'INSERT INTO admin_action_audit_logs')))throw new RuntimeException('SYNTHETIC transaction fault');return parent::prepare($query,$options);}
 public function beginTransaction():bool{if($this->fault==='begin')return false;return parent::beginTransaction();}
 public function commit():bool{if($this->fault==='commit_false')return false;if($this->fault==='commit_lost'){parent::commit();throw new RuntimeException('SYNTHETIC unknown commit');}return parent::commit();}
}
$db=new ComplaintMemoryPdo('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,verification_status TEXT,name TEXT,phone_number TEXT);
CREATE TABLE residents(id INTEGER PRIMARY KEY,user_id INTEGER);
CREATE TABLE complaints(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER REFERENCES users(id),resident_id INTEGER REFERENCES residents(id),request_source TEXT,created_by INTEGER,category TEXT,complaint_text TEXT,image TEXT,status TEXT CHECK(status IN ('received','under_review','in_progress','resolved','closed','pending','rejected')),response TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,updated_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE admin_action_audit_logs(id INTEGER PRIMARY KEY,action_type TEXT,actor_user_id INTEGER,target_user_id INTEGER,metadata_json TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE user_notifications(id INTEGER PRIMARY KEY,user_id INTEGER,title TEXT,message TEXT);
INSERT INTO users VALUES(1,'admin','verified','FICTIONAL STAFF','09000000001'),(2,'resident','verified','FICTIONAL RESIDENT','09000000002'),(3,'resident','verified','FICTIONAL OTHER','09000000003'),(4,'resident','pending','FICTIONAL PENDING','09000000004'),(5,'admin','suspended','FICTIONAL SUSPENDED','09000000005'),(6,'resident','verified','FICTIONAL UNLINKED','09000000006');INSERT INTO residents VALUES(22,2),(33,3);");
foreach(ComplaintLifecycleSchema::statements('sqlite')as $sql)$db->exec($sql);
fails(fn()=>$db->exec(ComplaintLifecycleSchema::statements('sqlite')[0]),'repeat migration refuses duplicate column');
cc(str_contains(ComplaintLifecycleSchema::statements('mysql')[0],"'pending','rejected'")&&!str_contains(ComplaintLifecycleSchema::statements('mysql')[0],'UPDATE'),'native prepared additive migration preserves legacy rows');
fails(fn()=>ComplaintLifecycleSchema::statements('unknown'),'unsupported migration driver');
$input=['category'=>'Noise','subject'=>'FICTIONAL subject','complaint_text'=>'SYNTHETIC confidential complaint','request_key'=>'synthetic-complaint-request-001'];
$count=fn($table)=>(int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
$r=ComplaintWorkflowService::create($db,2,$input,null);$row=$r['complaint'];$id=(int)$row['id'];
cc(!$r['replayed']&&$row['status']==='received','immediate received acknowledgment, not pending approval');
cc((int)$row['user_id']===2&&(int)$row['resident_id']===22,'server-derived linked authenticated resident');
cc($row['reference']==='C-00000001'&&$row['created_at']!==null,'stable unique reference and database timestamp');
cc($row['subject']===$input['subject']&&$row['resolution']===null,'optional subject preserved, no fabricated resolution');
cc($count('complaints')===1&&$count('user_notifications')===1,'one row and atomic in-app notice');
cc(count($row['history'])===1&&$row['history'][0]['status']==='received','actual receipt history included');
cc(!str_contains(json_encode($row),'request_key_hash')&&!str_contains(json_encode($row),'payload_hash'),'private dedupe/audit hashes not returned');
$again=ComplaintWorkflowService::create($db,2,$input,null);cc($again['replayed']&&$count('complaints')===1&&$count('user_notifications')===1,'retry same key returns one record and no duplicate notice');
fails(fn()=>ComplaintWorkflowService::create($db,2,array_replace($input,['subject'=>'DIFFERENT']),null),'same key changed payload',409);
foreach([['user_id'=>3],['status'=>'resolved'],['response'=>'forged'],['resident_id'=>33],['reference'=>'C-forged'],['created_at'=>'fake'],['category'=>'invented'],['complaint_text'=>[]],['complaint_text'=>"\xff"],['subject'=>str_repeat('x',181)],['request_key'=>'short']]as $patch)fails(fn()=>ComplaintWorkflowService::create($db,2,array_replace($input,$patch),null),'untrusted ownership/status/type/bounds input rejected');
$without=$input;unset($without['request_key']);fails(fn()=>ComplaintWorkflowService::create($db,2,$without,null),'request identifier mandatory');
foreach([1,4,5,6,999]as $actor)fails(fn()=>ComplaintWorkflowService::create($db,$actor,$input,null),'only verified linked resident may submit',403);
cc($count('complaints')===1,'rejected attempts do not create records');
$map=['received'=>['under_review','closed'],'under_review'=>['in_progress','closed'],'in_progress'=>['resolved','closed'],'resolved'=>['closed'],'pending'=>['under_review','in_progress','closed'],'closed'=>[],'rejected'=>[]];
foreach(ComplaintWorkflowService::STATUSES as $from)foreach(ComplaintWorkflowService::STATUSES as $to)cc(ComplaintWorkflowService::canTransition($from,$to)===($from===$to||in_array($to,$map[$from],true)),'lifecycle '.$from.' -> '.$to);
cc(!ComplaintWorkflowService::canTransition('invented','invented'),'unknown status is not a self-transition');
$change=fn($current,$status,$extra=[])=>['id'=>$current['id'],'expected_revision'=>$current['revision'],'status'=>$status,'reason'=>'SYNTHETIC documented handling']+$extra;
fails(fn()=>ComplaintWorkflowService::update($db,2,$change($row,'under_review'),false),'resident cannot change own status',403);
fails(fn()=>ComplaintWorkflowService::update($db,5,$change($row,'under_review'),false),'suspended staff denied',403);
fails(fn()=>ComplaintWorkflowService::update($db,1,$change($row,'resolved',['resolution'=>'FICTIONAL']),false),'cannot skip investigation');
fails(fn()=>ComplaintWorkflowService::update($db,1,$change($row,'rejected'),false),'no routine reject action');
$next=ComplaintWorkflowService::update($db,1,$change($row,'under_review'),false)['complaint'];
cc($next['status']==='under_review'&&$next['revision']!==$row['revision'],'staff begin review advances revision');
cc($next['history'][1]['staff_name']==='FICTIONAL STAFF'&&$next['history'][1]['reason']!==null,'staff identity time and reason retained');
fails(fn()=>ComplaintWorkflowService::update($db,1,$change($row,'closed',['closure_reason'=>'spam']),false),'stale staff state rejected',409);
$next=ComplaintWorkflowService::update($db,1,$change($next,'in_progress'),false)['complaint'];
$response=['id'=>$id,'expected_revision'=>$next['revision'],'response'=>'FICTIONAL official response'];
$next=ComplaintWorkflowService::update($db,1,$response,true)['complaint'];
cc($next['response']===$response['response']&&end($next['history'])['event']==='complaint_response_changed','official response/history without resolving');
$n=$count('user_notifications');cc(ComplaintWorkflowService::update($db,1,$response,true)['replayed']&&$count('user_notifications')===$n,'duplicate response does not notify twice');
fails(fn()=>ComplaintWorkflowService::update($db,1,$change($next,'resolved'),false),'resolution details mandatory');
$next=ComplaintWorkflowService::update($db,1,$change($next,'resolved',['resolution'=>'FICTIONAL completed action']),false)['complaint'];
cc($next['status']==='resolved'&&$next['resolution']==='FICTIONAL completed action','real recorded resolution required');
fails(fn()=>ComplaintWorkflowService::update($db,1,$change($next,'resolved',['resolution'=>'silently rewritten']),false),'immutable terminal resolution cannot be silently edited',409);
fails(fn()=>ComplaintWorkflowService::update($db,1,$change($next,'closed',['closure_reason'=>'spam']),false),'resolved closure cannot be relabelled spam');
$next=ComplaintWorkflowService::update($db,1,$change($next,'closed',['closure_reason'=>'resolved']),false)['complaint'];
cc($next['status']==='closed'&&$next['resolution']==='FICTIONAL completed action','closed with preserved resolution');
fails(fn()=>ComplaintWorkflowService::update($db,1,$change($next,'in_progress'),false),'no terminal reopen bypass');
$second=ComplaintWorkflowService::create($db,3,array_replace($input,['request_key'=>'synthetic-second-complaint']),null)['complaint'];
$second=ComplaintWorkflowService::update($db,1,$change($second,'closed',['closure_reason'=>'outside_jurisdiction']),false)['complaint'];
cc($second['resolution']===null&&$second['closure_reason']==='outside_jurisdiction','exceptional closure preserves record and does not fabricate resolution');
cc($second['reference']!==$row['reference'],'unique references across residents');
foreach(['begin','audit','notice','commit_false']as $fault){$before=[$count('complaints'),$count('admin_action_audit_logs'),$count('user_notifications')];$db->fault=$fault;fails(fn()=>ComplaintWorkflowService::create($db,2,array_replace($input,['request_key'=>'synthetic-fault-'.$fault]),null),'fault fails safely: '.$fault);$db->fault='';cc([$count('complaints'),$count('admin_action_audit_logs'),$count('user_notifications')]===$before&&!$db->inTransaction(),'atomic rollback row audit and notice: '.$fault);}
$db->fault='commit_lost';fails(fn()=>ComplaintWorkflowService::create($db,2,array_replace($input,['request_key'=>'synthetic-uncertain-commit']),null),'unknown commit never falsely reports success');$db->fault='';$uncertain=ComplaintWorkflowService::create($db,2,array_replace($input,['request_key'=>'synthetic-uncertain-commit']),null);cc($uncertain['replayed'],'same-key reconciliation finds committed result without duplicate');
$n=$count('user_notifications');$db->fault='notice';fails(fn()=>ComplaintWorkflowService::update($db,1,$change($uncertain['complaint'],'under_review'),false),'update-notification failure rolls back');$db->fault='';$stored=$db->query('SELECT * FROM complaints WHERE id='.(int)$uncertain['complaint']['id'])->fetch(PDO::FETCH_ASSOC);cc($stored['status']==='received'&&$count('user_notifications')===$n,'status remains received when atomic notice fails');
cc(ResidentNotificationService::dispatchComplaint($db,2,$id,null)['status']==='queued_provider_not_authorized'&&SMSService::complaintSender()===null,'default denies SMS without new service');
$sent=[];$sender=function($phone,$message,$owner)use(&$sent){$sent[]=[$phone,$message,$owner];return true;};
fails(fn()=>ResidentNotificationService::dispatchComplaint($db,3,$id,$sender),'cross-resident notice access rejected',403);
cc(ResidentNotificationService::dispatchComplaint($db,2,$id,$sender)['status']==='provider_accepted_delivery_unconfirmed','provider accepted is not delivered');
ResidentNotificationService::dispatchComplaint($db,1,$id,$sender);cc(count($sent)===1,'repeated dispatch cannot resend reserved SMS');
cc(!str_contains($sent[0][1],$input['complaint_text'])&&!str_contains($sent[0][1],$input['category'])&&!str_contains($sent[0][1],'completed action'),'SMS has no confidential complaint detail');
$unknownCalls=0;$badSender=function()use(&$unknownCalls){$unknownCalls++;throw new RuntimeException('SYNTHETIC unknown provider outcome');};
cc(ResidentNotificationService::dispatchComplaint($db,3,(int)$second['id'],$badSender)['status']==='delivery_unknown','unknown delivery preserved');ResidentNotificationService::dispatchComplaint($db,3,(int)$second['id'],$badSender);cc($unknownCalls===1,'no blind resend after uncertain delivery');
foreach(['{"id":1,"id":2}','{"id":1,"status":"resolved","user_id":3}','{"question":"x"}']as $body)cc(!RegistrationIntakeJson::decode($body,'complaint_status')['valid'],'strict mutation shape/duplicates');
cc(!RegistrationIntakeJson::decode('{"category":"Noise","status":"resolved"}','complaint_create')['valid'],'client resolution injection denied before workflow');
$guide=(new ServiceAssistant())->chat('reklamo',fn()=>null);foreach(['automatically received','no routine administrator approval','does not confirm the allegations','not emergency dispatch','official responses']as $part)cc(str_contains($guide['answer'],$part),'actual OroBot complaint guidance');cc(!$guide['provider_used'],'complaint guide does not claim AI');
$controller=file_get_contents(__DIR__.'/../controllers/ComplaintController.php');cc(str_contains($controller,'self::assertSessionOwnsUser($userId)')&&str_contains($controller,'WHERE user_id = :uid'),'resident GET remains server-owned (source guard)');cc(str_contains($controller,"$"."requester['role']!=='admin'")&&str_contains($controller,'Cache-Control: private, no-store'),'evidence private owner/admin source guard');
$im=imagecreatetruecolor(8,8);ob_start();imagepng($im);$png=ob_get_clean();ob_start();imagejpeg($im);$jpg=ob_get_clean();imagedestroy($im);
foreach([[$png,'synthetic.png','image/png'],[$jpg,'synthetic.jpg','image/jpeg']]as [$bytes,$name,$mime]){cc(ComplaintEvidenceService::content($bytes,$name)['mime']===$mime,'actual finfo content MIME');}
foreach([[$png,'../image.png'],[$png,'photo.php.png'],[$png,'C:\\secret.png'],[$png,'photo.jpg'],['<svg/>','photo.svg'],['','photo.png'],[str_repeat('x',5242881),'photo.png'],[$png.'<?php unsafe ?>','photo.png']]as [$bytes,$name])fails(fn()=>ComplaintEvidenceService::content($bytes,$name),'unsafe image name/content/MIME/size rejected');
fails(fn()=>ComplaintEvidenceService::inspect(['error'=>UPLOAD_ERR_PARTIAL,'tmp_name'=>'','name'=>'photo.png','size'=>1]),'incomplete upload not admitted');
fails(fn()=>ComplaintEvidenceService::inspect(['error'=>UPLOAD_ERR_OK,'tmp_name'=>__FILE__,'name'=>'photo.png','size'=>1]),'local file cannot impersonate an HTTP upload');
foreach([[$png,0],[$jpg,0],[substr($png,0,-8),2],[substr($jpg,0,-2),2],['not an image',2]]as [$bytes,$exit]){
 $p=proc_open([PHP_BINARY,'-n','-d','extension_dir='.ini_get('extension_dir'),'-d','extension=gd',__DIR__.'/../services/ComplaintImageDecoder.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);if(!is_resource($p))throw new RuntimeException('Decoder test unavailable');fwrite($pipes[0],$bytes);fclose($pipes[0]);$body=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$actual=proc_close($p);cc($actual===$exit&&($exit!==0||getimagesizefromstring($body)!==false),'actual bounded GD decoder accepts valid/rejects truncated/malformed image');
}
echo json_encode(['status'=>'PASS','checks'=>$checks,'database'=>'sqlite::memory:','complaints'=>$count('complaints'),'notifications'=>$count('user_notifications'),'native_concurrency'=>'NOT TESTED','HTTP'=>'NOT TESTED','provider_calls'=>0,'services_started'=>0]),PHP_EOL;
