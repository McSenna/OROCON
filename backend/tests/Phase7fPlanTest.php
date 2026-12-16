<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(1);
require_once __DIR__.'/../synthetic/apache/Phase7fPlan.php';
$n=0;$ok=static function(bool $v)use(&$n):void{if(!$v)throw new RuntimeException('F policy assertion');++$n;};
$deny=static function(callable $f):bool{try{$f();return false;}catch(RuntimeException $e){return true;}};
$run=str_repeat('f',32);$p=Phase7fPlan::scenarios($run);$ok(array_keys($p)===['a']);$ok($p['a']['names']===$p['a']['candidate']);
$ok($deny(fn()=>Phase7fPlan::scenarios('../escape')));
$columns=['address'=>['DATA_TYPE'=>'text','CHARACTER_MAXIMUM_LENGTH'=>65535],'house_no'=>['DATA_TYPE'=>'varchar','CHARACTER_MAXIMUM_LENGTH'=>50],'birthdate'=>['DATA_TYPE'=>'date','CHARACTER_MAXIMUM_LENGTH'=>null]];
Phase7fPlan::assertSentinelColumns($columns);$ok(true);
foreach([['address','DATA_TYPE','int'],['address','CHARACTER_MAXIMUM_LENGTH',10],['house_no','DATA_TYPE','int'],['house_no','CHARACTER_MAXIMUM_LENGTH',20],['birthdate','DATA_TYPE','varchar']] as [$field,$key,$value]){$bad=$columns;$bad[$field][$key]=$value;$ok($deny(fn()=>Phase7fPlan::assertSentinelColumns($bad)));}
$bad=$columns;unset($bad['address']);$ok($deny(fn()=>Phase7fPlan::assertSentinelColumns($bad)));
$base=array_fill_keys(Phase7dPlan::TABLES,[]);$base['admin_action_audit_logs'][77]=['id'=>77,'action_type'=>'original'];$rows=$base;
$seed=['id'=>101,'user_id'=>null,'contact_number'=>'09000000000','record_source'=>'admin_entry','masterlist_status'=>'active','verification_status'=>'pending']+$p['a']['candidate']+Phase7fPlan::sentinels($run);
$rows['residents'][101]=$seed;$ctx=['plan'=>$p,'seeds'=>['a'=>101],'seed_hashes'=>['a'=>Phase7dPlan::rowHash($seed)],'users'=>[],'challenges'=>[],
 'pending'=>false,'uncertain'=>false,'rate_receipts'=>[],'delivery_receipts'=>[]];$base=Phase7dPlan::hashes($base);
$inv=Phase7fPlan::inventory($base,$rows,$ctx);$ok($inv['owned']['residents']===[101]);
$ctx['users']=['a'=>201];$ctx['challenges']=['a'=>401];$rows['residents'][101]['user_id']=201;
$rows['users'][201]=['id'=>201,'email'=>$p['a']['email'],'role'=>'resident','verification_status'=>'verified'];
$rows['registration_email_otps'][401]=['id'=>401,'email'=>$p['a']['email'],'verified_at'=>'model','consumed_at'=>'model','attempts'=>0];
$rows['face_verification_logs'][301]=['id'=>301,'user_id'=>201,'verification_status'=>'auto_approved','matched_resident_id'=>101,'reviewed_by'=>null];
$rows['registration_submissions'][302]=['id'=>302,'user_id'=>201,'verification_log_id'=>301,'email'=>$p['a']['email']];
$rows['admin_action_audit_logs'][303]=['id'=>303,'actor_user_id'=>201,'target_user_id'=>201,'action_type'=>'resident_masterlist_auto_approved',
 'metadata_json'=>json_encode(['identity_assurance'=>'name_match_only','decision'=>'approved','method'=>'automatic_four_field_masterlist'])];
$rows['verification_review_logs'][304]=['id'=>304,'verification_log_id'=>301,'admin_id'=>null,'action'=>'auto_approved','previous_status'=>'pending','new_status'=>'auto_approved'];
foreach([305=>'verification_submitted',306=>'masterlist_auto_approved'] as $id=>$event)$rows['verification_timelines'][$id]=['id'=>$id,'user_id'=>201,'verification_log_id'=>301,'event_type'=>$event];
// AuthController's approved branch invokes VerificationService first; pending
// registration's submitted notice must not be accepted as approval evidence.
foreach([307=>'Identity verification approved',308=>'Registration approved'] as $id=>$title)$rows['user_notifications'][$id]=['id'=>$id,'user_id'=>201,'title'=>$title];
foreach([309=>['email','welcome_email',$p['a']['email']],310=>['sms','sms_registration','09000000000'],311=>['email','verification_approved',$p['a']['email']],312=>['sms','verification_approved','09000000000']] as $id=>[$type,$template,$to])
 $rows['notification_logs'][$id]=['id'=>$id,'user_id'=>201,'type'=>$type,'template_type'=>$template,'recipient'=>$to,'retry_of_id'=>null,'retry_count'=>0];
$inv=Phase7fPlan::inventory($base,$rows,$ctx);$ok(array_sum(array_map('count',$inv['owned']))===15);
$bad=$rows;$bad['user_notifications'][307]['title']='Registration submitted';$ok($deny(fn()=>Phase7fPlan::inventory($base,$bad,$ctx)));
foreach([['users',201,'verification_status','pending'],['residents',101,'verification_status','verified'],['residents',101,'user_id',999],
 ['admin_action_audit_logs',303,'actor_user_id',999],['admin_action_audit_logs',303,'action_type','resident_registration_manual_review_required'],
 ['verification_review_logs',304,'admin_id',999],['verification_timelines',306,'event_type','foreign'],['user_notifications',308,'title','foreign']] as [$t,$id,$key,$value]){
 $bad=$rows;$bad[$t][$id][$key]=$value;$ok($deny(fn()=>Phase7fPlan::inventory($base,$bad,$ctx)));}
$bad=$rows;$bad['appointments'][1]=['id'=>1,'user_id'=>201];$ok($deny(fn()=>Phase7fPlan::inventory($base,$bad,$ctx)));
$bad=$rows;$bad['resident_field_history'][1]=['id'=>1,'resident_id'=>101];$ok($deny(fn()=>Phase7fPlan::inventory($base,$bad,$ctx)));
$bad=$ctx;$bad['plan']['b']=$p['a'];$ok($deny(fn()=>Phase7fPlan::inventory($base,$rows,$bad)));
foreach(['pending','uncertain'] as $k){$bad=$ctx;$bad[$k]=true;$ok($deny(fn()=>Phase7fPlan::inventory($base,$rows,$bad)));}
$bad=$rows;$bad['admin_action_audit_logs'][77]['action_type']='changed';$ok($deny(fn()=>Phase7fPlan::inventory($base,$bad,$ctx)));
echo "$n database-free F inventory checks passed.\n";
