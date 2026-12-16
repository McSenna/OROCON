<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(1);
$n=0;$ok=static function(bool $v)use(&$n):void{if(!$v)throw new RuntimeException('Phase7D policy assertion');++$n;};
$deny=static function(callable $f):bool{try{$f();return false;}catch(RuntimeException $e){return true;}};
$file=__DIR__.'/../synthetic/apache/Phase7dPlan.php';$ok(is_file($file));require_once $file;
$p=Phase7dPlan::scenarios(str_repeat('a',32));$ok(array_keys($p)===['a','b']);
$ok($p['a']['names']===$p['a']['candidate']);$ok(levenshtein($p['b']['names']['last_name'],$p['b']['candidate']['last_name'])===1);
$ok($deny(fn()=>Phase7dPlan::scenarios('../invalid')));
foreach(range(0,6) as $used){$ok(Phase7dPlan::budgetAllows($used,true));$ok(Phase7dPlan::budgetAllows($used+4,false));}
$ok(!Phase7dPlan::budgetAllows(7,true));$ok(!Phase7dPlan::budgetAllows(-1,true));
$initial=['registration_email_otps'=>[10=>['id'=>10,'verified_at'=>null,'otp_hash'=>'original']]];$verified=$initial;$verified['registration_email_otps'][10]['verified_at']='verified';
Phase7dPlan::assertTransition(Phase7dPlan::hashes($initial),$verified,['registration_email_otps'=>[10=>['verified_at'=>null]]],false);$ok(true);
$ok($deny(fn()=>Phase7dPlan::assertTransition(Phase7dPlan::hashes($initial),$verified,[],false)));
$altered=$verified;$altered['registration_email_otps'][10]['otp_hash']='changed';$ok($deny(fn()=>Phase7dPlan::assertTransition(Phase7dPlan::hashes($initial),$altered,['registration_email_otps'=>[10=>['verified_at'=>null]]],false)));
$added=$initial;$added['registration_email_otps'][11]=['id'=>11];$ok($deny(fn()=>Phase7dPlan::assertTransition(Phase7dPlan::hashes($initial),$added,[],false)));
$ok(Phase7dPlan::requestAllowed('GET','me',[], $p));
$ok(!Phase7dPlan::requestAllowed('GET','documents/my-requests',[],$p,[4669]));
$ok(Phase7dPlan::requestAllowed('GET','documents/my-requests/4669',[],$p,[4669]));
$ok(!Phase7dPlan::requestAllowed('GET','documents/my-requests/4670',[],$p,[4669]));
$ok(!Phase7dPlan::requestAllowed('GET','documents/my-requests/04669',[],$p,[4669]));
$ok(!Phase7dPlan::requestAllowed('GET','documents/my-requests/4669',[],$p));
$ok(!Phase7dPlan::requestAllowed('POST','admin/approve',[], $p));
$ok(!Phase7dPlan::requestAllowed('POST','login',['email'=>'unknown@example.invalid','password'=>'synthetic'],$p));
$ok(Phase7dPlan::requestAllowed('POST','login',['email'=>$p['a']['email'],'password'=>'synthetic'],$p));
$base=array_fill_keys(Phase7dPlan::TABLES,[]);$rows=$base;
$ctx=['plan'=>$p,'seeds'=>[],'seed_hashes'=>[],'users'=>[],'challenges'=>[],'pending'=>false,'uncertain'=>false];
foreach(['a'=>101,'b'=>102] as $s=>$id){$r=['id'=>$id,'user_id'=>null,'record_source'=>'admin_entry','masterlist_status'=>'active','verification_status'=>'pending']+$p[$s]['candidate'];$rows['residents'][$id]=$r;$ctx['seeds'][$s]=$id;$ctx['seed_hashes'][$s]=Phase7dPlan::rowHash($r);}
$receipt=Phase7dPlan::inventory(Phase7dPlan::hashes($base),$rows,$ctx);$ok($receipt['owned']['residents']===[101,102]);
$changed=$rows;$changed['residents'][101]['verification_status']='verified';$ok($deny(fn()=>Phase7dPlan::inventory(Phase7dPlan::hashes($base),$changed,$ctx)));
$changed=$rows;$changed['users'][999]=['id'=>999];$ok($deny(fn()=>Phase7dPlan::inventory(Phase7dPlan::hashes($base),$changed,$ctx)));
$bad=$ctx;$bad['pending']=true;$ok($deny(fn()=>Phase7dPlan::inventory(Phase7dPlan::hashes($base),$rows,$bad)));
$bad=$ctx;$bad['uncertain']=true;$ok($deny(fn()=>Phase7dPlan::inventory(Phase7dPlan::hashes($base),$rows,$bad)));
$existing=$base;$existing['admin_action_audit_logs'][77]=['id'=>77,'action_type'=>'unrelated'];$withExisting=$rows;$withExisting['admin_action_audit_logs'][77]=$existing['admin_action_audit_logs'][77];
$inv=Phase7dPlan::inventory(Phase7dPlan::hashes($existing),$withExisting,$ctx);$ok(($inv['owned']['admin_action_audit_logs']??[])===[]);
$withExisting['admin_action_audit_logs'][77]['action_type']='altered';$ok($deny(fn()=>Phase7dPlan::inventory(Phase7dPlan::hashes($existing),$withExisting,$ctx)));
// Fully committed A/B graph, with only explicit response-bound identities.
foreach(['a'=>201,'b'=>202] as $s=>$uid){
    $ctx['users'][$s]=$uid;$ctx['challenges'][$s]=401+($s==='b'?1:0);
    $rows['users'][$uid]=['id'=>$uid,'email'=>$p[$s]['email'],'role'=>'resident','verification_status'=>$s==='a'?'verified':'pending'];
    $rid=$s==='a'?101:103;if($s==='a')$rows['residents'][101]['user_id']=$uid;
    else $rows['residents'][103]=['id'=>103,'user_id'=>$uid,'record_source'=>'online_registration','verification_status'=>'pending']+$p[$s]['names'];
    $lid=$uid+100;$rows['face_verification_logs'][$lid]=['id'=>$lid,'user_id'=>$uid,'verification_status'=>$s==='a'?'auto_approved':'pending','reviewed_by'=>null,'matched_resident_id'=>$s==='a'?101:null];
    $rows['registration_submissions'][$lid]=['id'=>$lid,'user_id'=>$uid,'verification_log_id'=>$lid,'email'=>$p[$s]['email']];
    $rows['admin_action_audit_logs'][$uid]=['id'=>$uid,'actor_user_id'=>$uid,'target_user_id'=>$uid,'action_type'=>$s==='a'?'resident_masterlist_auto_approved':'resident_registration_manual_review_required','metadata_json'=>json_encode(['identity_assurance'=>'name_match_only','decision'=>$s==='a'?'approved':'pending_manual_review','method'=>$s==='a'?'automatic_four_field_masterlist':'manual_administrator_review'])];
    $rows['verification_timelines'][$uid]=['id'=>$uid,'user_id'=>$uid,'verification_log_id'=>$lid,'event_type'=>'verification_submitted'];
    $rows['registration_email_otps'][$ctx['challenges'][$s]]=['id'=>$ctx['challenges'][$s],'email'=>$p[$s]['email'],'verified_at'=>'synthetic','consumed_at'=>'synthetic','attempts'=>0];
}
$rows['verification_timelines'][999]=['id'=>999,'user_id'=>201,'verification_log_id'=>301,'event_type'=>'masterlist_auto_approved'];
$rows['verification_review_logs'][999]=['id'=>999,'verification_log_id'=>301,'admin_id'=>null,'action'=>'auto_approved','previous_status'=>'pending','new_status'=>'auto_approved'];
$inv=Phase7dPlan::inventory(Phase7dPlan::hashes($base),$rows,$ctx);$ok(count($inv['owned']['users'])===2&&count($inv['owned']['residents'])===3);
foreach([
    ['admin_action_audit_logs',201,'actor_user_id',999],['admin_action_audit_logs',201,'action_type','unknown'],
    ['face_verification_logs',301,'reviewed_by',999],['residents',101,'verification_status','verified'],
    ['registration_submissions',301,'email','another@example.invalid'],['registration_email_otps',401,'email','another@example.invalid'],
] as [$t,$id,$col,$value]){$bad=$rows;$bad[$t][$id][$col]=$value;$ok($deny(fn()=>Phase7dPlan::inventory(Phase7dPlan::hashes($base),$bad,$ctx)));}
$bad=$ctx;unset($bad['users']['a']);$ok($deny(fn()=>Phase7dPlan::inventory(Phase7dPlan::hashes($base),$rows,$bad)));
$bad=$rows;unset($bad['admin_action_audit_logs'][201]);$ok($deny(fn()=>Phase7dPlan::inventory(Phase7dPlan::hashes($base),$bad,$ctx)));
$rows['rate_limit_events'][501]=['id'=>501,'scope'=>'registration_submit','subject_key'=>'ip:'.hash('sha256','127.0.0.1'),'created_at'=>'synthetic'];
$rows['notification_logs'][502]=['id'=>502,'user_id'=>null,'recipient'=>$p['a']['email'],'type'=>'email','template_type'=>'registration_email_otp','retry_of_id'=>null,'retry_count'=>0];
$ctx['rate_receipts']=[501=>Phase7dPlan::rowHash($rows['rate_limit_events'][501])];$ctx['delivery_receipts']=[502=>Phase7dPlan::rowHash($rows['notification_logs'][502])];
$inv=Phase7dPlan::inventory(Phase7dPlan::hashes($base),$rows,$ctx);$ok(count($inv['retained']['rate_limit_events'])===1&&count($inv['retained']['notification_logs'])===1);
$bad=$rows;$bad['rate_limit_events'][501]['scope']='unrelated';$ok($deny(fn()=>Phase7dPlan::inventory(Phase7dPlan::hashes($base),$bad,$ctx)));
$bad=$rows;$bad['notification_logs'][502]['recipient']='unrelated@example.invalid';$ok($deny(fn()=>Phase7dPlan::inventory(Phase7dPlan::hashes($base),$bad,$ctx)));
echo "$n database-free Phase7D policy checks passed.\n";
