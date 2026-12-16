<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(1);
$n=0;$ok=static function(bool $v)use(&$n):void{if(!$v)throw new RuntimeException('Recovery policy assertion');++$n;};
$deny=static function(callable $f):bool{try{$f();return false;}catch(RuntimeException $e){return true;}};
$file=__DIR__.'/support/Phase7dRecoveryPlan.php';$ok(is_file($file));require_once $file;
$plan=Phase7dPlan::scenarios(Phase7dRecoveryPlan::RUN);$base=array_fill_keys(Phase7dPlan::TABLES,[]);
$base['admin_action_audit_logs'][7]=['id'=>7,'action_type'=>'unrelated_original'];$rows=$base;
$ctx=['plan'=>$plan,'seeds'=>['a'=>1559,'b'=>1560],'seed_hashes'=>[],'users'=>['a'=>4669],'challenges'=>['a'=>702],'pending'=>true,'uncertain'=>false,'rate_receipts'=>[],'delivery_receipts'=>[]];
foreach(['a'=>1559,'b'=>1560] as $s=>$id){$r=['id'=>$id,'user_id'=>null,'record_source'=>'admin_entry','masterlist_status'=>'active','verification_status'=>'pending']+$plan[$s]['candidate'];$ctx['seed_hashes'][$s]=Phase7dPlan::rowHash($r);$rows['residents'][$id]=$r;}
$rows['residents'][1559]['user_id']=4669;
$rows['users'][4669]=['id'=>4669,'email'=>$plan['a']['email'],'role'=>'resident','verification_status'=>'verified'];
$rows['registration_email_otps'][702]=['id'=>702,'email'=>$plan['a']['email'],'attempts'=>0,'verified_at'=>'synthetic','consumed_at'=>'synthetic'];
$rows['face_verification_logs'][1704]=['id'=>1704,'user_id'=>4669,'verification_status'=>'auto_approved','reviewed_by'=>null,'matched_resident_id'=>1559];
$rows['registration_submissions'][287]=['id'=>287,'user_id'=>4669,'verification_log_id'=>1704,'email'=>$plan['a']['email']];
$rows['admin_action_audit_logs'][2246]=['id'=>2246,'actor_user_id'=>4669,'target_user_id'=>4669,'action_type'=>'resident_masterlist_auto_approved','metadata_json'=>json_encode(['identity_assurance'=>'name_match_only','decision'=>'approved','method'=>'automatic_four_field_masterlist'])];
$rows['verification_timelines'][1471]=['id'=>1471,'user_id'=>4669,'verification_log_id'=>1704,'event_type'=>'verification_submitted'];
$rows['verification_timelines'][1472]=['id'=>1472,'user_id'=>4669,'verification_log_id'=>1704,'event_type'=>'masterlist_auto_approved'];
$rows['verification_review_logs'][1561]=['id'=>1561,'verification_log_id'=>1704,'admin_id'=>null,'action'=>'auto_approved','previous_status'=>'pending','new_status'=>'auto_approved'];
foreach([639=>'Registration approved',640=>'Identity verification approved'] as $id=>$title)$rows['user_notifications'][$id]=['id'=>$id,'user_id'=>4669,'title'=>$title];
foreach([1580=>['email','welcome_email'],1581=>['sms','sms_registration'],1582=>['email','verification_approved'],1583=>['sms','verification_approved']] as $id=>[$type,$template])$rows['notification_logs'][$id]=['id'=>$id,'user_id'=>4669,'type'=>$type,'template_type'=>$template,'recipient'=>$type==='email'?$plan['a']['email']:'09000000000','retry_of_id'=>null,'retry_count'=>0];
$r=['id'=>1579,'user_id'=>null,'type'=>'email','template_type'=>'registration_email_otp','recipient'=>$plan['a']['email'],'retry_of_id'=>null,'retry_count'=>0];$rows['notification_logs'][1579]=$r;$ctx['delivery_receipts'][1579]=Phase7dPlan::rowHash($r);
foreach([6463,6464,6465,6466] as $i=>$id){$r=['id'=>$id,'scope'=>$i%2?'registration_email':'registration_submit','subject_key'=>$i%2?$plan['a']['email']:'ip:'.hash('sha256','127.0.0.1'),'created_at'=>'model'];$rows['rate_limit_events'][$id]=$r;$ctx['rate_receipts'][$id]=Phase7dPlan::rowHash($r);}
$last=['run'=>Phase7dRecoveryPlan::RUN,'stage'=>'http_started','pending'=>'a_denials','context'=>$ctx,'baseline'=>Phase7dPlan::hashes($base),'last'=>Phase7dPlan::hashes($rows),'files'=>[],'images'=>[]];
foreach(range(1,376) as $i)$last['files'][hash('sha256','path'.$i)]=hash('sha256','original'.$i);ksort($last['files']);
foreach(['selfie_path'=>'face_verify','government_id_path'=>'id_verify'] as $field=>$folder){$ref='uploads/'.$folder.'/'.hash('sha256',$field).'.png';$last['images'][$ref]=['key'=>hash('sha256',$ref),'hash'=>hash('sha256','generated')];$rows['face_verification_logs'][1704][$field]=$ref;}
$last['last']=Phase7dPlan::hashes($rows);$previous=$last;$previous['stage']='http_confirmed';$previous['pending']='';$previous['context']['pending']=false;
$e=['last'=>$last,'previous'=>$previous];$recovery=Phase7dRecoveryPlan::assess($e,$rows);
$ok(count($recovery['deletes'])===16);$ok($recovery['owned']['users']===[4669]);
$ok(array_keys($recovery['retained']['rate_limit_events'])===[6463,6464,6465,6466]);$ok(array_keys($recovery['retained']['notification_logs'])===[1579]);
$ok(isset($recovery['expected_after']['admin_action_audit_logs'][7])&&!isset($recovery['expected_after']['users'][4669]));
$ok($e['last']['pending']==='a_denials'&&$e['last']['context']['pending']===true); // Original receipt never rewritten.
foreach([['users',4669,'role','admin'],['admin_action_audit_logs',2246,'actor_user_id',99],['residents',1559,'verification_status','verified'],['notification_logs',1579,'recipient','unrelated@example.invalid'],['rate_limit_events',6463,'created_at','changed']] as [$t,$id,$col,$v]){$bad=$rows;$bad[$t][$id][$col]=$v;$ok($deny(fn()=>Phase7dRecoveryPlan::assess($e,$bad)));}
$bad=$rows;unset($bad['registration_email_otps'][702]);$ok($deny(fn()=>Phase7dRecoveryPlan::assess($e,$bad)));
$bad=$rows;$bad['user_notifications'][9999]=['id'=>9999,'user_id'=>4669];$ok($deny(fn()=>Phase7dRecoveryPlan::assess($e,$bad)));
$bad=$rows;$bad['admin_action_audit_logs'][7]['action_type']='modified';$ok($deny(fn()=>Phase7dRecoveryPlan::assess($e,$bad)));
$bad=$e;$bad['last']['pending']='b_register';$ok($deny(fn()=>Phase7dRecoveryPlan::assess($bad,$rows)));
$bad=$e;$bad['last']['context']['uncertain']=true;$ok($deny(fn()=>Phase7dRecoveryPlan::assess($bad,$rows)));
$bad=$e;$bad['previous']['last']['users'][4669]='forged';$ok($deny(fn()=>Phase7dRecoveryPlan::assess($bad,$rows)));
$bad=$rows;$bad['admin_action_audit_logs'][7]['target_user_id']=4669;
$ok($deny(fn()=>Phase7dRecoveryPlan::assertSemanticReferences($bad,$recovery['owned'])));
$ok($deny(fn()=>Phase7dRecoveryPlan::decodePinned('{}','{}')));
Phase7dRecoveryPlan::assertReferences([['table'=>'residents','id'=>1559]],$recovery['owned']);$ok(true);
$ok($deny(fn()=>Phase7dRecoveryPlan::assertReferences([['table'=>'unknown_table','id'=>1]],$recovery['owned'])));
$ok($deny(fn()=>Phase7dRecoveryPlan::assertReferences([['table'=>'residents','id'=>1]],$recovery['owned'])));
$files=$last['files'];foreach($last['images'] as $image)$files[$image['key']]=$image['hash'];ksort($files);
Phase7dRecoveryPlan::assertFileMap($last,$files);$ok(true);
$bad=$files;unset($bad[array_key_first($last['files'])]);$ok($deny(fn()=>Phase7dRecoveryPlan::assertFileMap($last,$bad)));
$bad=$files;$bad[array_key_first($last['files'])]='changed';$ok($deny(fn()=>Phase7dRecoveryPlan::assertFileMap($last,$bad)));
$bad=$files;$bad['unexpected']='extra';$ok($deny(fn()=>Phase7dRecoveryPlan::assertFileMap($last,$bad)));
$bad=$files;$bad[array_values($last['images'])[0]['key']]='changed';$ok($deny(fn()=>Phase7dRecoveryPlan::assertFileMap($last,$bad)));
final class RecoverySelectStatement extends PDOStatement {
    private array $rows=[];
    public function __construct(private RecoverySelectPdo $db,private string $sql){}
    public function execute(?array $params=null):bool{
        if(str_contains($this->sql,'information_schema.key_column_usage'))$this->rows=($params[0]??null)==='users'?[['TABLE_NAME'=>'residents','COLUMN_NAME'=>'user_id','REFERENCED_COLUMN_NAME'=>$this->db->badColumn?'uuid':'id']]:[];
        elseif(str_starts_with($this->sql,'SELECT id FROM `residents`'))$this->rows=[['id'=>$this->db->unknownChild?999:1559]];
        else throw new RuntimeException('Non-reviewed model statement');return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $mode===PDO::FETCH_COLUMN?array_column($this->rows,'id'):$this->rows;}
}
final class RecoverySelectPdo extends PDO {
    public array $sql=[];public bool $unknownChild=false,$badColumn=false;
    public function __construct(){}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{if(!str_starts_with($sql,'SELECT '))throw new RuntimeException('Read-only model');$this->sql[]=$sql;return new RecoverySelectStatement($this,$sql);}
}
$db=new RecoverySelectPdo();$refs=Phase7dRecoveryPlan::readBacklinks($db,$recovery['owned']);$ok($refs['unknown_references']===0&&$refs['owned_references_checked']===1);
$ok(!str_contains(implode(' ',$db->sql),'FOR UPDATE'));
$db=new RecoverySelectPdo();$db->unknownChild=true;$ok($deny(fn()=>Phase7dRecoveryPlan::readBacklinks($db,$recovery['owned'])));
$db=new RecoverySelectPdo();$db->badColumn=true;$ok($deny(fn()=>Phase7dRecoveryPlan::readBacklinks($db,$recovery['owned'])));
$pipes=[];$child=proc_open([PHP_BINARY,'-n',__DIR__.'/support/Phase7dRecoveryReadOnly.php','--apply'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
if(!is_resource($child))throw new RuntimeException('Preview boundary child unavailable');fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($child);
$refusal=json_decode($stdout,true);$ok($exit===1&&$stderr===''&&$refusal['stage']==='arguments'&&$refusal['cleanup_performed']===false);
if(($argv[1]??'')==='--private-evidence'){
    $root='C:/xampp/apache/oroconnect-local-approval/phase7d-'.Phase7dRecoveryPlan::RUN;
    $journal=Phase7dRecoveryPlan::readEvidenceFile($root.'/journal.jsonl');$failure=Phase7dRecoveryPlan::readEvidenceFile($root.'/http-failure.json');
    $loaded=Phase7dRecoveryPlan::decodePinned($journal,$failure);$ok($loaded['last']['run']===Phase7dRecoveryPlan::RUN);
    $ok($deny(fn()=>Phase7dRecoveryPlan::decodePinned($journal."\n",$failure)));
    $ok($deny(fn()=>Phase7dRecoveryPlan::decodePinned($journal,$failure.' ')));
}
echo "$n database-free Phase7D recovery checks passed.\n";
