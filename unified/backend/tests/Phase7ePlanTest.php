<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(1);
$n=0;$ok=static function(bool $v)use(&$n):void{if(!$v)throw new RuntimeException('Phase7E policy assertion');++$n;};
$deny=static function(callable $f):bool{try{$f();return false;}catch(RuntimeException $e){return true;}};
$file=__DIR__.'/../synthetic/apache/Phase7ePlan.php';$ok(is_file($file));require_once $file;
$p=Phase7ePlan::scenarios(str_repeat('e',32));$ok(array_keys($p)===['b']);
$ok(levenshtein($p['b']['candidate']['last_name'],$p['b']['names']['last_name'])===1);
foreach(['first_name','middle_name','suffix'] as $key)$ok($p['b']['candidate'][$key]===$p['b']['names'][$key]);
$ok($deny(fn()=>Phase7ePlan::scenarios('../invalid')));
$base=array_fill_keys(Phase7dPlan::TABLES,[]);$base['admin_action_audit_logs'][77]=['id'=>77,'action_type'=>'unrelated'];$rows=$base;
$seed=['id'=>101,'user_id'=>null,'record_source'=>'admin_entry','masterlist_status'=>'active','verification_status'=>'pending']+$p['b']['candidate'];
$rows['residents'][101]=$seed;
$ctx=['plan'=>$p,'seeds'=>['b'=>101],'seed_hashes'=>['b'=>Phase7dPlan::rowHash($seed)],'users'=>[],'challenges'=>[],
 'pending'=>false,'uncertain'=>false,'rate_receipts'=>[],'delivery_receipts'=>[]];
$hashes=Phase7dPlan::hashes($base);$inv=Phase7ePlan::inventory($hashes,$rows,$ctx);$ok($inv['owned']['residents']===[101]);
$bad=$ctx;$bad['seeds']['a']=102;$ok($deny(fn()=>Phase7ePlan::inventory($hashes,$rows,$bad)));
$ctx['users']=['b'=>201];$ctx['challenges']=['b'=>401];
$rows['users'][201]=['id'=>201,'email'=>$p['b']['email'],'role'=>'resident','verification_status'=>'pending'];
$rows['residents'][102]=['id'=>102,'user_id'=>201,'record_source'=>'online_registration','verification_status'=>'pending']+$p['b']['names'];
$rows['face_verification_logs'][301]=['id'=>301,'user_id'=>201,'verification_status'=>'pending','matched_resident_id'=>null,'reviewed_by'=>null];
$rows['registration_submissions'][302]=['id'=>302,'user_id'=>201,'verification_log_id'=>301,'email'=>$p['b']['email']];
$rows['admin_action_audit_logs'][303]=['id'=>303,'actor_user_id'=>201,'target_user_id'=>201,'action_type'=>'resident_registration_manual_review_required',
 'metadata_json'=>json_encode(['identity_assurance'=>'name_match_only','decision'=>'pending_manual_review','method'=>'manual_administrator_review'])];
$rows['verification_timelines'][304]=['id'=>304,'user_id'=>201,'verification_log_id'=>301,'event_type'=>'verification_submitted'];
$rows['user_notifications'][305]=['id'=>305,'user_id'=>201,'title'=>'Registration submitted'];
foreach([306=>['email','welcome_email',$p['b']['email']],307=>['sms','sms_registration','09000000000']] as $id=>[$type,$template,$to])
 $rows['notification_logs'][$id]=['id'=>$id,'user_id'=>201,'type'=>$type,'template_type'=>$template,'recipient'=>$to,'retry_of_id'=>null,'retry_count'=>0];
$rows['registration_email_otps'][401]=['id'=>401,'email'=>$p['b']['email'],'verified_at'=>'model','consumed_at'=>'model','attempts'=>0];
$inv=Phase7ePlan::inventory($hashes,$rows,$ctx);$ok(array_sum(array_map('count',$inv['owned']))===11);$ok(!isset($inv['owned']['verification_review_logs']));
foreach([
 ['users',201,'verification_status','verified'],['residents',101,'user_id',201],['residents',102,'record_source','existing_system'],
 ['face_verification_logs',301,'matched_resident_id',101],['admin_action_audit_logs',303,'actor_user_id',999],
 ['admin_action_audit_logs',303,'action_type','resident_masterlist_auto_approved'],['verification_timelines',304,'event_type','masterlist_auto_approved'],
 ['user_notifications',305,'title','Registration approved'],['admin_action_audit_logs',77,'action_type','changed']
] as [$t,$id,$col,$v]){$bad=$rows;$bad[$t][$id][$col]=$v;$ok($deny(fn()=>Phase7ePlan::inventory($hashes,$bad,$ctx)));}
$bad=$rows;unset($bad['admin_action_audit_logs'][303]);$ok($deny(fn()=>Phase7ePlan::inventory($hashes,$bad,$ctx)));
$bad=$rows;$bad['unknown_table'][1]=['id'=>1];$ok($deny(fn()=>Phase7ePlan::inventory($hashes,$bad,$ctx)));
foreach(['pending','uncertain'] as $key){$bad=$ctx;$bad[$key]=true;$ok($deny(fn()=>Phase7ePlan::inventory($hashes,$rows,$bad)));}
for($i=0;$i<4;$i++){$id=500+$i;$r=['id'=>$id,'scope'=>$i%2?'registration_email':'registration_submit','subject_key'=>$i%2?$p['b']['email']:'ip:'.hash('sha256','127.0.0.1'),'created_at'=>'model'];$rows['rate_limit_events'][$id]=$r;$ctx['rate_receipts'][$id]=Phase7dPlan::rowHash($r);}
$rows['notification_logs'][504]=['id'=>504,'user_id'=>null,'recipient'=>$p['b']['email'],'type'=>'email','template_type'=>'registration_email_otp','retry_of_id'=>null,'retry_count'=>0];$ctx['delivery_receipts'][504]=Phase7dPlan::rowHash($rows['notification_logs'][504]);
$inv=Phase7ePlan::inventory($hashes,$rows,$ctx);$ok(count($inv['retained']['rate_limit_events'])===4&&count($inv['retained']['notification_logs'])===1);
$bad=$rows;$bad['rate_limit_events'][500]['subject_key']='foreign';$ok($deny(fn()=>Phase7ePlan::inventory($hashes,$bad,$ctx)));
$bad=$ctx;unset($bad['rate_receipts'][500]);$ok($deny(fn()=>Phase7ePlan::inventory($hashes,$rows,$bad)));
$bad=$rows;$bad['notification_logs'][504]['recipient']='unrelated@example.invalid';$ok($deny(fn()=>Phase7ePlan::inventory($hashes,$bad,$ctx)));
$badBase=$base;$badBase['rate_limit_events'][99]=['id'=>99,'scope'=>'auth_login','subject_key'=>$p['b']['email'],'created_at'=>'model'];
$bad=$rows;$bad['rate_limit_events'][99]=$badBase['rate_limit_events'][99];
$ok($deny(fn()=>Phase7ePlan::inventory(Phase7dPlan::hashes($badBase),$bad,$ctx)));
echo "$n database-free Phase7E policy checks passed.\n";
