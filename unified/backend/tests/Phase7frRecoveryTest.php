<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(1);
require_once __DIR__.'/support/Phase7frRecoveryPlan.php';
require_once __DIR__.'/support/Phase7dRecoveryPlan.php';
$n=0;$ok=static function(bool $b)use(&$n){if(!$b)throw new RuntimeException('Recovery policy test failed');++$n;};
$deny=static function(callable $f):bool{try{$f();return false;}catch(RuntimeException $e){return true;}};
$root='C:/xampp/apache/oroconnect-local-approval/phase7f-14ff245b3a483d1ff73b8e38f5ba76d4';
$journal=Phase7dRecoveryPlan::readEvidenceFile($root.'/journal.jsonl');
$failure=Phase7dRecoveryPlan::readEvidenceFile($root.'/http-failure.json');
$lease=Phase7dRecoveryPlan::readEvidenceFile(dirname($root).'/phase7d-active.lock');
$s=Phase7frRecoveryPlan::decode($journal,$failure,$lease);$ok($s['pending']==='a_register'&&$s['context']['users']===[]);
foreach([[$journal.' ',$failure,$lease],[$journal,$failure.' ',$lease],[$journal,$failure,str_repeat('0',32)],[$journal,$failure,$lease."\n"]] as $args)$ok($deny(fn()=>Phase7frRecoveryPlan::decode(...$args)));
// Literal row hashes independently recorded in the stopped-run report, not
// derived by the policy being tested. No account/OTP/session values are read.
$extra=[
 'admin_action_audit_logs'=>[2248=>'21d8aa7ccf7f22d2322c655167609a952aa418f323989d4cfbd467510b5d437a'],
 'face_verification_logs'=>[1706=>'1b64f38a4df987ab871f4b74bd502a904a5c9ffc829a1bcfe30110ea5ddafd6d'],
 'notification_logs'=>[1588=>'b3a062bc317dcf05da07cb4b31e3c43376454f94eb4cc47e2566455008db89b6',1589=>'d086a82730d0d66c6382e7fecb4cd98c54c7ce863b2d4032828970d8bb7ae1aa',1590=>'d15d8875c0a10fa89ddfb6b974d899f86003a58ff7ce184d5433540cedaf3141',1591=>'ddad0324cf4d482c16f5594115c60e643ce32538f4c3d60c8eae78e906363046',1592=>'87b02fdc6a8873d9185429997c97295598b3cb421c14f9c22b620decae242cf0'],
 'rate_limit_events'=>[6475=>'3941a0ff36f24a056616b710a43777ab7a3cfd871b80881260de13454691dc17',6476=>'f394ebc310337ec16297d617496d1f693937cf31ff2153f7accc1c63c4386ca1',6477=>'e6839e29b0a9ac1e39e2a10cf17d8fb1dfbc6019604bb73188cba1ced7c9a49e',6478=>'534795aefc931dd1fa7e4b226a13af1796aa22f951d0b2dbf9d54c39df7e326d'],
 'registration_email_otps'=>[705=>'d5dbe2b5f1e86f49ece624409cf1c086fcce886aa860bf1d65c0a4804121d84e'],
 'registration_submissions'=>[289=>'8be2850eec2008cd6eb9e722e967908d10e6d3589a7955e35bc3b6af23b0eb0d'],
 'residents'=>[1564=>'16ddeac3ba6509f7dbec4d1fa1fb3d18bddaf2747688f929f37f39895e30048a'],
 'user_notifications'=>[642=>'05e2cc1b17f06bdcfe25da103d561473e5129a0bece13df94c9163f23772cf61',643=>'d2fb4fc42fe0c2d30db2327f006e60d57f7277c5f8768595ceff43cc5125441f'],
 'users'=>[4671=>'1eb2750932d3d38454824fbf29c46f91e7e0df7603c3140f2f94f8362105e530'],
 'verification_review_logs'=>[1562=>'c1626b60b2c3710e070517d39ce911d8c8c294ede561c792cb47d5d9d86ad5d2'],
 'verification_timelines'=>[1474=>'4ad9a76107f73230ba79092fa5d057b26b295bcb9b85c767359a1cccb1337db8',1475=>'e3a5397d66d0dc1b5606704523bd311218210fc98a4acc2ba57c99ae1c3503c6']];
$current=$s['baseline'];foreach($extra as $t=>$items){$current[$t]+=$items;ksort($current[$t],SORT_NUMERIC);}ksort($current);
$out=Phase7frRecoveryPlan::assessHashes($s,$current);$ok($out['proposed_deletion_count']===15&&$out['retained_rate_events']===4&&$out['retained_inert_audits']===1);
$ok($out['owned']['users']===[4671]&&$out['owned']['residents']===[1564]);$ok(count($out['deletes'])===15);
foreach(['changed_original','missing_original','extra_row','missing_fixture','changed_fixture','changed_rate','changed_audit','forged_baseline'] as $fault){
 $bad=$current;$receipt=$s;$t=array_key_first($s['baseline']);foreach($s['baseline'] as $tb=>$items)if($items!==[]){$t=$tb;$id=array_key_first($items);break;}
 switch($fault){case 'changed_original':$bad[$t][$id]=str_repeat('0',64);break;case 'missing_original':unset($bad[$t][$id]);break;case 'extra_row':$bad['users'][9999]=str_repeat('0',64);break;
 case 'missing_fixture':unset($bad['users'][4671]);break;case 'changed_fixture':$bad['users'][4671]=str_repeat('0',64);break;case 'changed_rate':$bad['rate_limit_events'][6477]=str_repeat('0',64);break;
 case 'changed_audit':$bad['notification_logs'][1588]=str_repeat('0',64);break;case 'forged_baseline':$receipt['baseline']['users']=[];break;}
 $ok($deny(fn()=>Phase7frRecoveryPlan::assessHashes($receipt,$bad)));
}
$ok($s['context']['users']===[]&&$s['pending']==='a_register');
$after=$s['baseline'];foreach(['rate_limit_events'=>[6475,6476,6477,6478],'notification_logs'=>[1588]] as $t=>$ids){foreach($ids as $id)$after[$t][$id]=$extra[$t][$id];ksort($after[$t],SORT_NUMERIC);}ksort($after);
$result=Phase7frRecoveryPlan::assessAfterHashes($s,$after);$ok($result['all_owned_rows_absent']===true&&$result['retained_rate_events']===4);
$bad=$after;$bad['users'][4671]=$extra['users'][4671];$ok($deny(fn()=>Phase7frRecoveryPlan::assessAfterHashes($s,$bad)));
$bad=$after;unset($bad['notification_logs'][1588]);$ok($deny(fn()=>Phase7frRecoveryPlan::assessAfterHashes($s,$bad)));
$bad=$after;$bad['rate_limit_events'][6475]=str_repeat('0',64);$ok($deny(fn()=>Phase7frRecoveryPlan::assessAfterHashes($s,$bad)));
Phase7dRecoveryPlan::assertSemanticReferences(['user_notifications'=>[642=>['id'=>642,'user_id'=>4671]]],Phase7frRecoveryPlan::OWNED);$ok(true);
$ok($deny(fn()=>Phase7dRecoveryPlan::assertSemanticReferences(['user_notifications'=>[999=>['id'=>999,'user_id'=>4671]]],Phase7frRecoveryPlan::OWNED)));
Phase7dRecoveryPlan::assertReferences([['table'=>'verification_timelines','id'=>1474]],Phase7frRecoveryPlan::OWNED);$ok(true);
$ok($deny(fn()=>Phase7dRecoveryPlan::assertReferences([['table'=>'verification_timelines','id'=>1473]],Phase7frRecoveryPlan::OWNED)));
echo "$n database-free pinned recovery checks passed; no PDO driver, SQL, writes or HTTP.\n";
