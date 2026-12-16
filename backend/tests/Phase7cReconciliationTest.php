<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403);exit; }
require_once __DIR__.'/support/Phase7cReconciliation.php';
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);++$checks;};
$deny=static function(callable $call,string $label)use($check):void{try{$call();}catch(RuntimeException $e){$check(true,$label);return;}$check(false,$label);};
$check(PDO::getAvailableDrivers()===[],'driver-free');
$row=['id'=>6434,'scope'=>'registration_email','subject_key'=>'synthetic@example.invalid','created_at'=>'2026-10-20 16:00:00'];
$hash=Phase7cReconciliation::rowHash($row);
$check(Phase7cReconciliation::rateAllowed($row,[6434=>$hash]),'exact anchored rate event');
foreach(['scope'=>'other','subject_key'=>'another@example.invalid','created_at'=>'2026-10-20 17:00:00','id'=>9999] as $key=>$value){$bad=$row;$bad[$key]=$value;$check(!Phase7cReconciliation::rateAllowed($bad,[6434=>$hash]),'changed rate field');}
$check(!Phase7cReconciliation::rateAllowed($row,[]),'missing rate anchor');
foreach([true,6434.0,'6434junk',null,-1] as $id){$bad=$row;$bad['id']=$id;$check(!Phase7cReconciliation::rateAllowed($bad,[6434=>$hash]),'invalid event identifier');}
Phase7cReconciliation::assertOwnedAbsent([]);$check(true,'receipt-owned fixtures absent');
foreach(range(1515,1521) as $id)$deny(fn()=>Phase7cReconciliation::assertOwnedAbsent(['residents'=>[$id=>[]]]),'remaining exact resident receipt');
$deny(fn()=>Phase7cReconciliation::assertOwnedAbsent(['users'=>[4628=>[]]]),'remaining seed owner receipt');
$deny(fn()=>Phase7cReconciliation::assertOwnedAbsent(['registration_email_otps'=>[696=>[]]]),'remaining challenge receipt');
$tables=['users'=>[1=>hash('sha256','user')],'residents'=>[],'registration_email_otps'=>[],'rate_limit_events'=>[6434=>$hash]];
Phase7cReconciliation::assertTableHashes($tables,$tables);$check(true,'exact reconciled row state');
foreach(['modified','missing','added','schema','owned'] as $mode){$bad=$tables;if($mode==='modified')$bad['rate_limit_events'][6434]=str_repeat('0',64);if($mode==='missing')unset($bad['rate_limit_events'][6434]);if($mode==='added')$bad['rate_limit_events'][9999]=$hash;if($mode==='schema')$bad['unknown']=[];if($mode==='owned')$bad['users'][4628]=$hash;$deny(fn()=>Phase7cReconciliation::assertTableHashes($tables,$bad),$mode.' row refused');}
$files=['image'=>'image bytes','web'=>'old web\n'."new web\n",'api'=>"old api\nnew api\n",'session'=>'csrf_token|s:64:"'.str_repeat('a',64).'";'];
$base=['image'=>hash('sha256',$files['image']),'web'=>hash('sha256','old web\n'),'api'=>hash('sha256',"old api\n")];
$rules=[];foreach(['web','api'] as $key){$prefix=$key==='web'?'old web\n':"old api\n";$rules[$key]=['before'=>hash('sha256',$prefix),'prefix_size'=>strlen($prefix),'after'=>hash('sha256',$files[$key]),'size'=>strlen($files[$key])];}
$addition=['key'=>'session','hash'=>hash('sha256',$files['session']),'size'=>83];
$map=static fn(array $items):array=>array_map(static fn(string $v):string=>hash('sha256',$v),$items);
$verify=static function(array $data)use($base,$rules,$addition,$map):void{Phase7cReconciliation::assertFileDelta($base,$map($data),$rules,$addition,static fn(string $key)=>$data[$key]??false);};
$verify($files);$check(true,'exact recorded file delta');
foreach(['missing','image','unexpected','prefix','append','session','absent_session'] as $mode){$bad=$files;if($mode==='missing')unset($bad['image']);if($mode==='image')$bad['image']='changed';if($mode==='unexpected')$bad['unknown']='new';if($mode==='prefix')$bad['api']="wrong api\nnew api\n";if($mode==='append')$bad['api'].='unapproved';if($mode==='session')$bad['session'].='user_id|i:1;';if($mode==='absent_session')unset($bad['session']);$deny(fn()=>$verify($bad),$mode.' file refused');}
$badRules=$rules;$badRules['web']['prefix_size']=1;
$deny(fn()=>Phase7cReconciliation::assertFileDelta($base,$map($files),$badRules,$addition,fn($k)=>$files[$k]),'forged prefix size');
$badRules=$rules;$badRules['web']['before']=str_repeat('0',64);
$deny(fn()=>Phase7cReconciliation::assertFileDelta($base,$map($files),$badRules,$addition,fn($k)=>$files[$k]),'mismatched baseline rule');
$badRules=$rules;$altered=$files;$altered['api']="BAD api\nnew api\n";$badRules['api']['after']=hash('sha256',$altered['api']);$badRules['api']['size']=strlen($altered['api']);
$deny(fn()=>Phase7cReconciliation::assertFileDelta($base,$map($altered),$badRules,$addition,fn($k)=>$altered[$k]),'forged full hash cannot authorize changed original prefix');
$deny(fn()=>Phase7cReconciliation::assertFileDelta($base,$map($files),$rules,$addition,fn($k)=>$k==='image'?$files[$k]:'changed during read'),'changed file during validation');
$badAddition=$addition;$badAddition['size']=82;
$deny(fn()=>Phase7cReconciliation::assertFileDelta($base,$map($files),$rules,$badAddition,fn($k)=>$files[$k]),'forged session size');
$withAuthority=$files;$withAuthority['session']='user_id|i:1;';$badAddition=$addition;$badAddition['size']=strlen($withAuthority['session']);$badAddition['hash']=hash('sha256',$withAuthority['session']);
$deny(fn()=>Phase7cReconciliation::assertFileDelta($base,$map($withAuthority),$rules,$badAddition,fn($k)=>$withAuthority[$k]),'authority session refused even with matching hash');
$check(!Phase7cReconciliation::knownAnchor(str_repeat('0',64)),'unknown caller digest not trusted');
$deny(fn()=>Phase7cReconciliation::decodeAnchor('{}','regression'),'forged receipt');
$deny(fn()=>Phase7cReconciliation::decodeAnchor('{}','caller-supplied'),'unknown anchor');
echo "$checks database-free reconciliation checks passed.\n";
