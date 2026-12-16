<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(1);
require_once __DIR__.'/support/Phase7fCompletion.php';
$n=0;$ok=static function(bool $v)use(&$n):void{if(!$v)throw new RuntimeException('Completion observer assertion');++$n;};
$deny=static function(callable $f):bool{try{$f();return false;}catch(RuntimeException $e){return true;}};
$base=array_fill_keys(Phase7dPlan::TABLES,[]);ksort($base);$base['users'][1]=hash('sha256','original');
$files=[hash('sha256','original-image')=>hash('sha256','original-bytes')];
$ctx=['plan'=>Phase7fPlan::scenarios(str_repeat('e',32)),'seeds'=>['a'=>101],'users'=>['a'=>201],'challenges'=>['a'=>301],
 'pending'=>false,'uncertain'=>false,'rate_receipts'=>[],'delivery_receipts'=>[]];
for($i=0;$i<4;$i++)$ctx['rate_receipts'][500+$i]=hash('sha256','rate'.$i);
$ctx['delivery_receipts'][600]=hash('sha256','otp-audit');
$current=$base;$current['rate_limit_events']=$ctx['rate_receipts'];$current['notification_logs']=$ctx['delivery_receipts'];
$before=$current;$owned=['residents'=>[101],'users'=>[201],'registration_email_otps'=>[301],'face_verification_logs'=>[401],
 'registration_submissions'=>[402],'admin_action_audit_logs'=>[403],'verification_review_logs'=>[408],'verification_timelines'=>[404,409],'user_notifications'=>[405,410],'notification_logs'=>[406,407,411,412]];
foreach($owned as $t=>$ids)foreach($ids as $id)$before[$t][$id]=hash('sha256',$t.$id);
foreach($before as &$v)ksort($v,SORT_NUMERIC);unset($v);
$s=['stage'=>'cleanup_complete','run'=>str_repeat('e',32),'pending'=>'','context'=>$ctx,'baseline'=>$base,'files'=>$files,'last'=>$before,'images'=>[]];
foreach(['face_verify','id_verify'] as $kind)$s['images']['uploads/'.$kind.'/'.str_repeat($kind==='face_verify'?'a':'a',64).'.png']=['key'=>hash('sha256',$kind),'hash'=>'413153cee2353d555e753382b2c7387313ac7d8b2e20c343f82b94b66a4dc88d'];
$r=Phase7fCompletion::assess($s,$current,$files);$ok($r['deleted_row_count']===15);$ok($r['retained_rate_events']===4&&$r['retained_inert_audits']===1);$ok($r['owned_rows']['users']===[201]);
$v=$current;$v['users'][201]=hash('sha256','remaining');$ok($deny(fn()=>Phase7fCompletion::assess($s,$v,$files)));
$v=$current;$v['users'][1]=hash('sha256','changed-original');$ok($deny(fn()=>Phase7fCompletion::assess($s,$v,$files)));
$v=$current;unset($v['rate_limit_events'][500]);$ok($deny(fn()=>Phase7fCompletion::assess($s,$v,$files)));
$v=$current;$v['rate_limit_events'][500]=hash('sha256','changed-history');$ok($deny(fn()=>Phase7fCompletion::assess($s,$v,$files)));
$v=$current;$v['notification_logs'][999]=hash('sha256','unknown');$ok($deny(fn()=>Phase7fCompletion::assess($s,$v,$files)));
foreach(['pending','uncertain'] as $key){$v=$s;$v['context'][$key]=true;$ok($deny(fn()=>Phase7fCompletion::assess($v,$current,$files)));}
$v=$s;$v['stage']='cleanup_commit_attempted';$ok($deny(fn()=>Phase7fCompletion::assess($v,$current,$files)));
$v=$s;$v['pending']='b_logout';$ok($deny(fn()=>Phase7fCompletion::assess($v,$current,$files)));
$v=$s;unset($v['last']['residents'][101]);$ok($deny(fn()=>Phase7fCompletion::assess($v,$current,$files)));
$v=$s;$v['last']['users'][202]=hash('sha256','extra');$ok($deny(fn()=>Phase7fCompletion::assess($v,$current,$files)));
$v=$s;$v['context']['users']['a']=202;$ok($deny(fn()=>Phase7fCompletion::assess($v,$current,$files)));
$v=$s;$v['images']=[];$ok($deny(fn()=>Phase7fCompletion::assess($v,$current,$files)));
$v=$files;$v[hash('sha256','new-image')]=hash('sha256','x');$ok($deny(fn()=>Phase7fCompletion::assess($s,$current,$v)));
$ok($deny(fn()=>Phase7fCompletion::assess($s,$current,[])));
$v=$files;$v[array_key_first($v)]=hash('sha256','altered');$ok($deny(fn()=>Phase7fCompletion::assess($s,$current,$v)));
echo "$n database-free independent completion checks passed.\n";
