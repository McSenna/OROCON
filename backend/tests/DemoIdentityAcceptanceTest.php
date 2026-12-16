<?php
declare(strict_types=1);
// Complete dependency tree: three declaration-only production services and the
// test-only SQLite adapter. No env, bootstrap, filesystem DB, network or providers.
require_once __DIR__.'/../services/DemoIdentityService.php';
require_once __DIR__.'/../services/DemoIdentityReadService.php';
require_once __DIR__.'/../services/ResidentMatchingService.php';
require_once __DIR__.'/../services/VerificationService.php';
require_once __DIR__.'/support/DemoIdentitySqliteLab.php';
$checks=0;
function check(bool $ok,string $message):void{global $checks;$checks++;if(!$ok)throw new RuntimeException('FAIL: '.$message);}
function refuses(callable $f,string $message):void{try{$f();}catch(Throwable){check(true,$message);return;}check(false,$message);}
$batch=str_repeat('a',32);$anchor='2026-11-22';$p=DemoIdentityFixture::plan($batch,$anchor);
check(count($p['identities'])===357,'357 generated identities');
check(array_count_values(array_column($p['identities'],'id_type'))===array_fill_keys(DemoIdentityFixture::ID_TYPES,119),'119 each ID label');
check($p===DemoIdentityFixture::plan($batch,$anchor),'deterministic fixtures');
foreach($p['identities'] as $r){
    check(strlen($r['demo_resident_id'])===50&&strlen($r['demo_account_id'])===49,'string identifiers');
    check(str_starts_with($r['display_name'],'DEMO SYNTHETIC RESIDENT '),'unmistakable fake label');
    check(count($r['events'])===4&&count($r['operations'])===2,'attributable events/operations');
    $a=json_decode($r['operations'][1]['details_json'],true,32,JSON_THROW_ON_ERROR);
    check($a['reserves_capacity']===false&&$a['official_id']===null,'no real booking reservation');
}
refuses(fn()=>DemoIdentityFixture::plan('bad',$anchor),'batch validation');
refuses(fn()=>DemoIdentityFixture::plan($batch,'2026-02-30'),'invalid date');
$db=new DemoIdentitySqliteLab();$before=$db->snapshot();
$target=DemoIdentityService::target($db);$guard=static function(PDO $x)use($db,$target):void{if($x!==$db||DemoIdentityService::target($x)!==$target)throw new RuntimeException('Unapproved lab target');};
$apply=function($b=null,$f=null,$t=null,$actor=1)use($db,$batch,$anchor,$target,$guard){$b??=$batch;return DemoIdentityService::apply($db,$actor,$b,$anchor,$f??DemoIdentityFixture::plan($b,$anchor)['fixture_sha256'],$t??$target,$guard);};
refuses(fn()=>$apply($batch,str_repeat('0',64)),'fixture digest mismatch');
refuses(fn()=>$apply($batch,null,str_repeat('0',64)),'target mismatch');
refuses(fn()=>$apply($batch,null,null,2),'resident cannot provision');
refuses(fn()=>$apply($batch,null,null,999),'unknown actor');
$db->busy=true;refuses(fn()=>$apply(),'busy advisory lock refusal (inert adapter)');$db->busy=false;
$db->externalReference=true;refuses(fn()=>$apply(),'external dependency refusal');$db->externalReference=false;
$db->trigger=true;refuses(fn()=>$apply(),'trigger review refusal');$db->trigger=false;
$db->constraintsDisabled=true;refuses(fn()=>$apply(),'disabled database constraints refused');$db->constraintsDisabled=false;
$db->failAudit=true;refuses(fn()=>$apply(),'audit failure rollback');$db->failAudit=false;
check((int)$db->db->query('SELECT COUNT(*) FROM demo_identity_batches')->fetchColumn()===0,'all failed inserts rolled back');
$db->failCommit=true;refuses(fn()=>$apply(),'commit failure rollback');$db->failCommit=false;
check((int)$db->db->query('SELECT COUNT(*) FROM demo_identity_accounts')->fetchColumn()===0,'commit failure leaves no accounts');
$r=$apply();check($r['counts']===$p['counts']&&!$r['replayed'],'actual SQL provision counts');
check($db->snapshot()===$before,'1993 residents/17 users/16 real links byte-for-byte unchanged');
check($apply()['replayed'],'idempotent same batch');
check((int)$db->db->query('SELECT COUNT(*) FROM admin_action_audit_logs')->fetchColumn()===1,'one real administrator batch audit');
check((int)$db->db->query('SELECT COUNT(*) FROM demo_identity_events')->fetchColumn()===1428,'1428 separate simulated events');
check((int)$db->db->query("SELECT COUNT(*) FROM demo_identity_operations WHERE kind='document'")->fetchColumn()===357,'357 separate documents');
check((int)$db->db->query("SELECT COUNT(*) FROM demo_identity_operations WHERE kind='appointment'")->fetchColumn()===357,'357 separate appointments');
refuses(fn()=>$db->db->exec('UPDATE demo_identity_accounts SET login_enabled=1'),'CHECK prevents enabling login');
refuses(fn()=>$db->db->exec('INSERT INTO demo_identity_accounts SELECT * FROM demo_identity_accounts LIMIT 1'),'duplicate IDs rejected');
refuses(fn()=>$db->db->exec("UPDATE demo_identity_accounts SET demo_resident_id='unowned'"),'missing identity FK rejected');
refuses(fn()=>$db->db->exec("UPDATE demo_identity_accounts SET id_type='passport'"),'unsupported ID metadata rejected');
$view=DemoIdentityReadService::read($db,[]);
check($view['total']===357&&count($view['items'])===25&&$view['pages']===15,'real paginated read SQL');
check($view['items'][0]['demo_account_id']===$p['identities'][0]['demo_account_id'],'preserves string IDs');
check(!isset($view['items'][0]['email'])&&!isset($view['items'][0]['password']),'no auth or personal data projection');
foreach(['documents'=>357,'appointments'=>357,'activity'=>1428] as $v=>$n){$out=DemoIdentityReadService::read($db,['view'=>$v]);check($out['total']===$n&&$out['items'][0]['simulation_only']===true,'view '.$v);}
check(DemoIdentityReadService::read($db,['q'=>'001'])['total']===1,'search');
check(DemoIdentityReadService::read($db,['q'=>'%'])['total']===0,'literal wildcard escaping');
check(DemoIdentityReadService::read($db,['q'=>"' OR 1=1 --"])['total']===0,'injection remains search data');
check(DemoIdentityReadService::read($db,['page'=>999])['items']===[],'out-of-range page empty');
foreach([['view'=>'DROP'],['page'=>0],['batch'=>[]],['q'=>[]],['q'=>"\xff"],['batch'=>str_repeat('f',32)]] as $bad)refuses(fn()=>DemoIdentityReadService::read($db,$bad),'invalid query refusal');
// Exercise unchanged registration classifier against actual operational SQL.
$input=['first_name'=>'FAKE LAB 100','middle_name'=>'','last_name'=>'SYNTHETIC','suffix'=>''];
check(ResidentMatchingService::classify($db,$input)['classification']===ResidentMatchingService::POSSIBLE_MATCH,'normal registration can still claim an unlinked operational resident');
check(ResidentMatchingService::classify($db,['first_name'=>$p['identities'][0]['display_name'],'last_name'=>'SYNTHETIC'])['classification']===ResidentMatchingService::NO_MATCH,'DEMO identity never becomes a masterlist candidate');
// Actual unchanged link helper, in a rolled-back synthetic registration phase.
$db->db->exec('DROP TRIGGER guard_users_INSERT');$db->db->exec('DROP TRIGGER guard_residents_UPDATE');
$db->beginTransaction();$db->db->exec("INSERT INTO users VALUES(18,'resident','verified')");
VerificationService::linkMasterlistResident($db,18,100);
check((int)$db->db->query('SELECT user_id FROM residents WHERE id=100')->fetchColumn()===18,'normal linking helper still succeeds after all DEMO associations exist');
refuses(fn()=>VerificationService::linkMasterlistResident($db,18,101),'real account cannot claim another resident');
refuses(fn()=>VerificationService::linkMasterlistResident($db,17,100),'real ownership cannot be overwritten');
$db->rollBack();
check($db->snapshot()===$before,'normal linking test rolled back');
foreach(['users'=>'INSERT','residents'=>'UPDATE'] as $t=>$verb)$db->db->exec("CREATE TRIGGER guard_{$t}_$verb BEFORE $verb ON $t BEGIN SELECT RAISE(ABORT,'operational writes forbidden'); END");
// Tamper refusal and rollback atomicity.
$id=$p['identities'][0]['demo_resident_id'];$s=$db->db->prepare('UPDATE demo_identity_residents SET display_name=? WHERE demo_resident_id=?');$s->execute(['CHANGED',$id]);
refuses(fn()=>DemoIdentityService::rollback($db,1,$batch,$guard),'changed row prevents cleanup');
check((int)$db->db->query('SELECT COUNT(*) FROM demo_identity_accounts')->fetchColumn()===357,'uncertain cleanup deletes nothing');
$s->execute([$p['identities'][0]['display_name'],$id]);
$db->failAudit=true;refuses(fn()=>DemoIdentityService::rollback($db,1,$batch,$guard),'rollback audit failure restores rows');$db->failAudit=false;
check(DemoIdentityService::verify($db,$batch)['counts']['accounts']===357,'rollback transaction restored all rows');
$other=str_repeat('b',32);$apply($other);
refuses(fn()=>$db->db->exec("UPDATE demo_identity_events SET operation_id=(SELECT operation_id FROM demo_identity_operations WHERE batch_id='".$other."' LIMIT 1) WHERE batch_id='".$batch."'"),'cross-batch event references rejected by FK');
DemoIdentityService::rollback($db,1,$batch,$guard);
check(DemoIdentityService::verify($db,$other)['counts']['accounts']===357,'other batch preserved by cleanup');
check($db->snapshot()===$before,'operational baseline preserved after apply/replay/failure/rollback');
check(DemoIdentityReadService::read($db,['batch'=>$batch])['total']===0,'retired batch empty');
refuses(fn()=>$apply(),'retired batch cannot be reprovisioned');
refuses(fn()=>DemoIdentityService::rollback($db,1,$batch,$guard),'duplicate rollback refused');
DemoIdentityService::rollback($db,1,$other,$guard);
check((int)$db->db->query('SELECT COUNT(*) FROM demo_identity_accounts')->fetchColumn()===0,'batch-scoped cleanup complete');
$unknown=str_repeat('c',32);$db->commitThenFail=true;
refuses(fn()=>$apply($unknown),'unknown commit outcome reports refusal');$db->commitThenFail=false;
check(DemoIdentityService::verify($db,$unknown)['counts']['accounts']===357,'unknown outcome reconciles exact same batch');
check($apply($unknown)['replayed'],'replay after lost acknowledgment creates no duplicates');
DemoIdentityService::rollback($db,1,$unknown,$guard);
check($db->snapshot()===$before,'lost commit acknowledgment preserved operational rows');
echo json_encode(['status'=>'PASS','checks'=>$checks,'engine'=>'SQLite :memory: data SQL; inert MariaDB metadata/advisory-lock adapters','native_mariadb_acceptance'=>false,'operational_rows_preserved'=>['residents'=>1993,'users'=>17,'real_links'=>16],'fixture_sha256'=>$p['fixture_sha256']],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
