<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403);exit; }
require_once __DIR__.'/../services/ResidentCreateService.php';
require_once __DIR__.'/support/ResidentCreateMemoryPdo.php';
$checks=0;
$check=static function(bool $ok,string $label) use(&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    $checks++;echo 'PASS: '.$label.PHP_EOL;
};
$valid=['first_name'=>'Synthetic','middle_name'=>'','last_name'=>'Create','suffix'=>'',
    'address'=>'Synthetic address','purok'=>'Synthetic zone','birthdate'=>'2000-01-02'];
$error=static function(array $payload,string $field) use($check): void {
    [, $errors]=ResidentCreateService::validate($payload);
    $check(isset($errors[$field]),'invalid '.$field.' produces a field error');
};
$failure=static function(callable $fn,int $status,string $label) use($check): void {
    try { $fn(); } catch (ResidentCreateException $e) { $check($e->getCode()===$status,$label);return; }
    throw new RuntimeException('FAIL: expected refusal for '.$label);
};
$check(PDO::getAvailableDrivers()===[],'suite has no PDO database driver');
[$values,$errors]=ResidentCreateService::validate($valid);
$check($errors===[] && $values['middle_name']===null && $values['masterlist_status']==='active','valid creation preserves blank middle name and defaults active');
foreach (['first_name','last_name','address','purok'] as $f) { $p=$valid;unset($p[$f]);$error($p,$f); }
foreach (['first_name'=>true,'middle_name'=>42,'last_name'=>[],'suffix'=>false,'purok'=>12,'address'=>['bad'],
    'weight'=>'invalid','height'=>false,'masterlist_status'=>null,'allow_duplicate'=>'false','duplicate_reason'=>['bad']] as $f=>$v) $error(array_replace($valid,[$f=>$v]),$f);
foreach (['first_name'=>101,'middle_name'=>101,'last_name'=>101,'suffix'=>21,'purok'=>101,'address'=>2001,'weight_unit'=>11] as $f=>$length)
    $error(array_replace($valid,[$f=>str_repeat('X',$length)]),$f);
foreach (['-1','10000','1e999',INF,NAN] as $v) $error(array_replace($valid,['weight'=>$v]),'weight');
foreach (['2000-02-30','9999-12-31',false] as $v) $error(array_replace($valid,['birthdate'=>$v]),'birthdate');
foreach (['unknown',[],false] as $v) $error(array_replace($valid,['masterlist_status'=>$v]),'masterlist_status');
foreach (['id','user_id','admin_id','record_source','verification_status','auth_version'] as $f) $error($valid+[$f=>7],$f);
$error(array_replace($valid,['first_name'=>"bad\x00name"]),'first_name');
$error(array_replace($valid,['purok'=>"\xff"]),'purok');
foreach (['first_name','last_name','address','purok'] as $f) $error(array_replace($valid,[$f=>"\u{00a0}\u{2003}"]),$f);
foreach (['first_name','occupation','address'] as $f) $error(array_replace($valid,[$f=>"\x00Synthetic\x00"]),$f);
$error($valid+['allow_duplicate'=>true],'duplicate_reason');
$error($valid+['allow_duplicate'=>true,'duplicate_reason'=>'free text containing private details'],'duplicate_reason');
[$values,$errors]=ResidentCreateService::validate($valid+['weight'=>'9999.99']);
$check($errors===[] && $values['weight']===9999.99,'existing numeric upper boundary remains accepted');
$check(ResidentCreateService::fourNames($valid)===ResidentCreateService::fourNames(array_replace($valid,['middle_name'=>null,'suffix'=>null])),
    'only null and empty optional names share the registration identity');
foreach (['first_name'=>' SYNTHETIC ','middle_name'=>' '] as $field=>$value) {
    $check(ResidentCreateService::fourNames($valid)===ResidentCreateService::fourNames(array_replace($valid,[$field=>$value])),
        $field.' uses the same comparison identity across formatting variants');
}
$check(ResidentCreateService::fourNames($valid)!==ResidentCreateService::fourNames(array_replace($valid,['suffix'=>'None'])),
    'literal None never means an absent suffix');
$check(ResidentCreateService::fourNames($valid+['unused'=>'anything'])!==ResidentCreateService::fourNames(array_replace($valid,['middle_name'=>'X'])),
    'blank middle name is never a wildcard');
// Owner decision 2026-12-16: suffix punctuation/case variants share the duplicate-comparison
// key (possible match for staff review). Automatic approval keeps strictIdentityNames().
$check(ResidentCreateService::fourNames(array_replace($valid,['suffix'=>'Jr.']))===ResidentCreateService::fourNames(array_replace($valid,['suffix'=>'JR'])),
    'suffix punctuation and case variants share the duplicate-comparison key');
$check(ResidentCreateService::fourNames(array_replace($valid,['suffix'=>'Jr.']))!==ResidentCreateService::fourNames(array_replace($valid,['suffix'=>'Sr.'])),
    'different suffixes remain distinct in comparison');
$check(ResidentCreateService::fourNames(array_replace($valid,['first_name'=>'A B','middle_name'=>'']))!==ResidentCreateService::fourNames(array_replace($valid,['first_name'=>'A','middle_name'=>'B'])),
    'four separate fields never collapse into one combined-name comparison');

$db=new ResidentCreateMemoryPdo();$before=$db->store->residents;
$row=ResidentCreateService::create($db,7,$valid,'0');
$audit=$db->store->audits[0];$meta=json_decode($audit['metadata_json'],true);
$check($row['record_source']==='admin_entry' && $row['verification_status']==='pending' && $row['user_id']===null,'creation retains source, pending identity and no account link');
$check(count($db->store->residents)===1978 && array_intersect_key($db->store->residents,$before)===$before,'all 1977 synthetic baseline residents remain unchanged');
$check($audit['actor_user_id']===7 && $audit['target_user_id']===null && $audit['action_type']==='resident_created' && $audit['created_at']!==null
    && $meta['resident_id']===$row['id'] && $meta['record_source']==='admin_entry' && $meta['duplicate_overridden']===false,'creation and mandatory actor/resident/time audit commit together');
$check(!str_contains($audit['metadata_json'],'Synthetic') && !str_contains($audit['metadata_json'],'address'),'audit contains safe IDs and decision codes, no submitted name/address');
$check($db->commits===1 && $db->store->locks===[] && !$db->inTransaction(),'confirmed commit releases serialization lock');
$failure(fn()=>ResidentCreateService::create($db,7,array_replace($valid,['purok'=>'Different zone','birthdate'=>'1999-01-01']),'0'),409,
    'same four names warn regardless of Purok or birthdate');
$failure(fn()=>ResidentCreateService::create($db,7,array_replace($valid,['first_name'=>' SYNTHETIC ','last_name'=>'CREATE']),'0'),409,
    'format-equivalent administrative creation warns instead of duplicating');
$check(count($db->store->residents)===1978 && count($db->store->audits)===1,'duplicate warning writes nothing');
$row2=ResidentCreateService::create($db,7,$valid+['allow_duplicate'=>true,'duplicate_reason'=>'different_person_same_name'],'0');
$meta=json_decode($db->store->audits[1]['metadata_json'],true);
$check($row2['id']!==$row['id'] && $meta['duplicate_overridden']===true && $meta['duplicate_reason']==='different_person_same_name'
    && $meta['duplicate_candidate_ids']===[$row['id']],'explicit legitimate namesake creates a distinct row with recorded reason and candidate ID');
$check($db->store->residents[$row['id']]===$row,'namesake override never merges or edits the existing resident');
foreach (['audit_throw','audit_false','audit_zero','insert_false','insert_zero','read_failure','commit_before','commit_false','commit_lost','rollback_false','rollback_throw'] as $fault) {
    $db=new ResidentCreateMemoryPdo();$before=$db->store->residents;$db->fault=$fault;
    $failed=false;try { ResidentCreateService::create($db,7,$valid,'0'); } catch (RuntimeException $e) { $failed=true; }
    $check($failed,$fault.' cannot report success');
    if ($fault==='commit_lost') $check(count($db->store->residents)===1978 && count($db->store->audits)===1,'lost acknowledgement retains both committed row and audit without retry');
    else $check($db->store->residents===$before && $db->store->audits===[],$fault.' preserves original records and no committed partial creation');
    if (in_array($fault,['rollback_false','rollback_throw'],true)) $check($db->inTransaction() && $db->store->locks!==[],
        'unconfirmed rollback retains connection-scoped exclusion instead of releasing it early');
}
foreach (['suspended','demoted','missing','stale_version'] as $state) {
    $db=new ResidentCreateMemoryPdo();$before=$db->store->residents;
    $db->beforeActor=static function() use($db,$state): void {
        if ($state==='suspended') $db->store->users[7]['verification_status']='suspended';
        elseif ($state==='demoted') $db->store->users[7]['role']='resident';
        elseif ($state==='missing') unset($db->store->users[7]);
        else $db->store->users[7]['auth_version']='1';
    };
    $failure(fn()=>ResidentCreateService::create($db,7,$valid,'0'),403,$state.' after request gate is denied by locked live authorization');
    $check($db->store->residents===$before && $db->store->audits===[],$state.' creates no resident or audit');
}
$db=new ResidentCreateMemoryPdo();$other=new ResidentCreateMemoryPdo($db->store);$overlapDenied=false;
$db->beforeInsert=static function() use($db,$other,$valid,$failure,&$overlapDenied): void {
    $failure(fn()=>ResidentCreateService::create($other,8,$valid,'0'),503,'overlapping administrator cannot acquire same-name lock');
    $overlapDenied=true;
};
ResidentCreateService::create($db,7,$valid,'0');
$failure(fn()=>ResidentCreateService::create($other,8,$valid,'0'),409,'later contender reads committed winner and requires explicit override');
$check($overlapDenied && count($db->store->audits)===1 && count($db->store->residents)===1978,'controlled concurrent interleaving creates exactly one resident and audit');
$db=new ResidentCreateMemoryPdo();$other=new ResidentCreateMemoryPdo($db->store);
$db->beforeInsert=static function() use($other,$valid,$failure): void {
    $failure(fn()=>ResidentCreateService::create($other,8,array_replace($valid,['middle_name'=>null,'suffix'=>null]),'0'),503,
        'null and empty optional aliases contend on the same database-supported lock');
};
ResidentCreateService::create($db,7,$valid,'0');
$db=new ResidentCreateMemoryPdo();$db->fault='lock_timeout';
$failure(fn()=>ResidentCreateService::create($db,7,$valid,'0'),503,'lock timeout fails closed before BEGIN');
$check($db->begins===0 && $db->store->audits===[],'lock timeout performs no transaction or write');
$db=new ResidentCreateMemoryPdo();$db->fault='begin_false';
$failure(fn()=>ResidentCreateService::create($db,7,$valid,'0'),503,'failed BEGIN is refused');
$check($db->store->locks===[],'failed BEGIN still releases acquired advisory lock');
$db=new ResidentCreateMemoryPdo();$db->tx=true;
$failure(fn()=>ResidentCreateService::create($db,7,$valid,'0'),503,'caller-owned transaction is refused without committing it');
$check($db->commits===0 && $db->rollbacks===0,'caller-owned transaction is never silently resolved');
foreach (['unsafe_engine','missing_table'] as $fault) {
    $db=new ResidentCreateMemoryPdo();$db->fault=$fault;
    $failure(fn()=>ResidentCreateService::create($db,7,$valid,'0'),503,$fault.' cannot weaken atomic creation');
    $check($db->begins===0 && $db->store->audits===[],$fault.' is refused before transaction or mutation');
}
echo "$checks database-free resident creation security checks passed.\n";
