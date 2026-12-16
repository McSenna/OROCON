<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(1);
require_once __DIR__.'/../synthetic/apache/Phase7gPlan.php';
$n=0;$ok=static function(bool $v)use(&$n):void{if(!$v)throw new RuntimeException('G preflight policy assertion');++$n;};
$deny=static function(callable $f):bool{try{$f();return false;}catch(RuntimeException $e){return true;}};
Phase7gPlan::assertIdentity(['db'=>'oroconnect_func_test','port'=>3307,'datadir'=>'C:\\Users\\USER\\Documents\\oroconnect_recovery_isolated_3307\\data\\','isolation'=>'REPEATABLE-READ']);$ok(true);
foreach([['db'=>'oroconnect_db','port'=>3307,'datadir'=>'C:\\Users\\USER\\Documents\\oroconnect_recovery_isolated_3307\\data\\','isolation'=>'REPEATABLE-READ'],
    ['db'=>'oroconnect_func_test','port'=>3306,'datadir'=>'C:\\Users\\USER\\Documents\\oroconnect_recovery_isolated_3307\\data\\','isolation'=>'REPEATABLE-READ'],
    ['db'=>'oroconnect_func_test','port'=>3307,'datadir'=>'C:\\other\\','isolation'=>'REPEATABLE-READ'],
    ['db'=>'oroconnect_func_test','port'=>3307,'datadir'=>'C:\\Users\\USER\\Documents\\oroconnect_recovery_isolated_3307\\data\\','isolation'=>'READ-COMMITTED']] as $identity)$ok($deny(fn()=>Phase7gPlan::assertIdentity($identity)));
Phase7gPlan::assertPreflightState(Phase7gPlan::BEFORE,Phase7gPlan::FILES,376,[],2);$ok(true);
$post=['verification'=>'PASS','queries'=>'SELECT_only','run'=>'14ff245b3a483d1ff73b8e38f5ba76d4','phase'=>'--after-archive',
    'after_row_manifest_sha256'=>Phase7gPlan::BEFORE,'all_original_file_hashes_unchanged'=>true,'original_file_count'=>376,'lease_archived'=>true];
Phase7gPlan::assertArchivedObserver($post);$ok(true);
foreach(['verification'=>'BLOCKED','queries'=>'UPDATE','run'=>'other','phase'=>'--after-cleanup','after_row_manifest_sha256'=>Phase7gPlan::STOPPED,
    'all_original_file_hashes_unchanged'=>false,'original_file_count'=>375,'lease_archived'=>false] as $field=>$wrong){
    $bad=$post;$bad[$field]=$wrong;$ok($deny(fn()=>Phase7gPlan::assertArchivedObserver($bad)));
}
foreach([
    [Phase7gPlan::BEFORE.'x',Phase7gPlan::FILES,376,[],2],
    [Phase7gPlan::BEFORE,Phase7gPlan::FILES.'x',376,[],2],
    [Phase7gPlan::BEFORE,Phase7gPlan::FILES,375,[],2],
    [Phase7gPlan::BEFORE,Phase7gPlan::FILES,376,['phase7d-active.lock'],2],
    [Phase7gPlan::BEFORE,Phase7gPlan::FILES,376,[],1],
] as [$rows,$files,$count,$leases,$slots])$ok($deny(fn()=>Phase7gPlan::assertPreflightState($rows,$files,$count,$leases,$slots)));
echo "$n database-free G preflight policy checks passed.\n";
