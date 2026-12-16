<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(1);
require_once __DIR__.'/../synthetic/apache/Phase7eFinalBaseline.php';
$n=0;$ok=static function(bool $v)use(&$n):void{if(!$v)throw new RuntimeException('Final baseline assertion');++$n;};
$deny=static function(array $v):bool{try{Phase7eFinalBaseline::assertRecovery($v);return false;}catch(RuntimeException $e){return true;}};
$r=['verification'=>'PASS','queries'=>'SELECT_only','database'=>'127.0.0.1:3307/oroconnect_func_test',
    'owned_two_rows_absent'=>true,'all_original_rows_unchanged'=>true,'exact_retained_history_preserved'=>true,
    'original_file_count'=>376,'all_original_file_hashes_unchanged'=>true,'lease_archived_verified'=>true,'active_lease_absent'=>true,
    'row_manifest_sha256'=>'d5411caddaff3fb6ca94d3b479195fc1e5e535bb0328214dbd1ff58a8afbbbb0',
    'upload_manifest_sha256'=>'61299216d14f68d077ad4710c574d5461e416eadf421841ff1d85ae129c36d27',
    'recovery_receipt_sha256'=>'c701860ca30128dfff4f99d969a0e4005edd5712601e77f665899b5a5c8e77c7',
    'recovery_result_sha256'=>'387d1ceb90bd129a684f18c17e86602719fab3bf1770383ca929b060ed6f2497'];
Phase7eFinalBaseline::assertRecovery($r);$ok(true);
foreach(['verification','queries','database','row_manifest_sha256','upload_manifest_sha256','recovery_receipt_sha256','recovery_result_sha256'] as $key){$v=$r;$v[$key]='forged';$ok($deny($v));$v=$r;unset($v[$key]);$ok($deny($v));}
foreach(['owned_two_rows_absent','all_original_rows_unchanged','exact_retained_history_preserved','all_original_file_hashes_unchanged','lease_archived_verified','active_lease_absent'] as $key){$v=$r;$v[$key]=false;$ok($deny($v));$v[$key]='true';$ok($deny($v));}
foreach([375,377,'376',null] as $count){$v=$r;$v['original_file_count']=$count;$ok($deny($v));}
$v=$r;$v['row_manifest_sha256']='baa154249ad2233b03f24e93dd5a77cea72929da8fcabd5b6c0ff3d94a4a2beb';$ok($deny($v));
echo "$n database-free final recovered-baseline checks passed.\n";
