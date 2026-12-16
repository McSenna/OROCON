<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalCgiClient.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';
require_once __DIR__ . '/../services/IdentityUploadService.php';
$pdo=oc05FunctionalDatabase(); $config=oroconnect_func_load_config(); $root=realpath($config['upload_root']);
$client=new FunctionalCgiClient(); $users=[]; $owned=[]; $children=[]; $checks=0;
$check=static function(bool $ok,string $label) use (&$checks): void { if (!$ok) { throw new RuntimeException('Identity assertion failed: ' . $label); } $checks++; };
$image=imagecreatetruecolor(2,2); imagefill($image,0,0,imagecolorallocate($image,12,83,49));
ob_start(); imagepng($image); $png=ob_get_clean(); ob_start(); imagejpeg($image); $jpg=ob_get_clean(); ob_start(); imagewebp($image); $webp=ob_get_clean(); imagedestroy($image);
$file=static fn(string $field='selfie',string $bytes='',string $name='synthetic.png',string $mime='image/png'): array=>['field'=>$field,'name'=>$name,'type'=>$mime,'bytes'=>$bytes];
$make=static function(string $role='resident') use ($pdo,$client,&$users): array { $id=oc06User($pdo,$role); $users[]=$id; return [$id,$client->session(['user_id'=>$id,'role'=>$role])]; };
$call=static function(string $route,array $files,string $sid,string $mode='capture',array $payload=[]) use ($client): array {
    return $client->finish($client->open($route,'POST',$payload,$sid,$files,false,null,[],$mode));
};
$files=static function() use ($root): array { $all=[]; foreach (['face_verify','id_verify','ids','profile_photos'] as $dir) { foreach (glob($root . '/' . $dir . '/*')?:[] as $p) { if (is_file($p) && !str_starts_with(basename($p),'.')) { $all[]=realpath($p); } } } sort($all); return $all; };
$initial=$files();
$remember=static function() use ($pdo,&$users,&$owned): void {
    // Discover ownership only through this test's synthetic users, never by
    // assuming every file appearing since a directory snapshot belongs to us.
    foreach ($users as $user) {
        $q=$pdo->prepare('SELECT selfie_path,government_id_path FROM face_verification_logs WHERE user_id=?'); $q->execute([$user]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            foreach (['selfie_path'=>'face_verify','government_id_path'=>'id_verify'] as $field=>$bucket) {
                $image=IdentityUploadService::resolve((string)($row[$field]??''),$bucket); if ($image!==null) { $owned[$image['path']]=true; }
            }
        }
        $q=$pdo->prepare('SELECT profile_photo FROM users WHERE id=?'); $q->execute([$user]);
        $image=IdentityUploadService::resolve((string)$q->fetchColumn(),'profile_photos'); if ($image!==null) { $owned[$image['path']]=true; }
        $q=$pdo->prepare('SELECT image_path FROM ocr_logs WHERE user_id=?'); $q->execute([$user]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $ref) { $image=IdentityUploadService::resolve((string)$ref,'ids'); if ($image!==null) { $owned[$image['path']]=true; } }
    }
};
$clear=static function() use ($client): void { $p=$client->sessionDir . '/identity_fault.txt'; if (is_file($p)) { unlink($p); } };
$fault=static fn(): bool=>is_file($client->sessionDir . '/identity_fault.txt');
try {
    // Every cleanup target below is created by this test or a guarded child in
    // this test's exclusive execution. No production root/image is inspected.
    [$admin,$adminSid]=$make('admin'); [$other,$otherSid]=$make();
    foreach (['insert','update','resident','timeline','commit','false_commit'] as $mode) {
        [$user,$sid]=$make(); $before=$files(); $clear();
        $r=$call('face/verify',[$file('selfie',$png)],$sid,$mode); $remember();
        $check($r['status']===503 && !$r['json']['success'] && ($r['json']['data']['verification_status']??'')==='failed' && $fault(),'actual API rejects failed persistence ' . $mode);
        $q=$pdo->prepare('SELECT COUNT(*) FROM face_verification_logs WHERE user_id=?'); $q->execute([$user]);
        $t=$pdo->prepare('SELECT COUNT(*) FROM verification_timelines WHERE user_id=?'); $t->execute([$user]);
        $u=$pdo->prepare('SELECT verification_status FROM users WHERE id=?'); $u->execute([$user]);
        $check((int)$q->fetchColumn()===0 && (int)$t->fetchColumn()===0 && $u->fetchColumn()==='verified' && $files()===$before,'database/file rollback complete ' . $mode);
    }
    [$user,$sid]=$make(); $before=$files(); $clear(); $r=$call('face/verify',[$file('selfie',$png)],$sid,'storage');
    $check($r['status']===503 && !$r['json']['success'] && $fault() && $files()===$before,'storage failure creates no pending success/file');

    [$user,$sid]=$make(); $r=$call('face/verify',[$file('selfie',$png)],$sid); $remember();
    $log=(int)($r['json']['data']['verification_log_id']??0);
    $check($r['status']===200 && $r['json']['success'] && $log>0 && $r['json']['data']['face_detected']===false && $r['json']['data']['match_confidence']===0,'successful API returns a persisted manual-review row without biometric claims');
    $q=$pdo->prepare('SELECT selfie_path,verification_status FROM face_verification_logs WHERE id=?'); $q->execute([$log]); $row=$q->fetch(PDO::FETCH_ASSOC);
    $resolved=IdentityUploadService::resolve($row['selfie_path'],'face_verify'); $digest=hash_file('sha256',$resolved['path']);
    $check($row['verification_status']==='pending' && file_get_contents($resolved['path'])===$png && dirname(dirname($resolved['path']))===$root,'actual stored content/quality and test-root isolation');
    $r=$client->call('face/selfie/' . $log,'GET',[],$adminSid);
    $check($r['status']===200 && $r['body']===$png && str_contains($r['headers'],'nosniff'),'authorized administrator retrieval preserved');
    $check($client->call('face/selfie/' . $log)['status']===401 && $client->call('face/selfie/' . $log,'GET',[],$otherSid)['status']===403,'unauthorized selfie access denied');
    $government=IdentityUploadService::store(['bytes'=>$png,'extension'=>'png'],'id_verify');
    $pdo->prepare('UPDATE face_verification_logs SET government_id_path=? WHERE id=?')->execute([$government->reference,$log]); $remember(); $government->retain();
    $r=$client->call('face/id-image/' . $log,'GET',[],$adminSid);
    $check($r['status']===200 && $r['body']===$png,'authorized government-ID retrieval preserved');
    $check($client->call('face/id-image/' . $log)['status']===401 && $client->call('face/id-image/' . $log,'GET',[],$otherSid)['status']===403,'government ID remains administrator-only');
    $context=stream_context_create(['http'=>['ignore_errors'=>true,'follow_location'=>0,'timeout'=>10]]);
    $direct=@file_get_contents('http://localhost/oroconnect/backend/uploads_func_test/id_verify/' . basename($government->reference),false,$context);
    $check($direct!==false && str_contains($http_response_header[0]??'','403') && $direct!==$png,'Apache denies direct synthetic evidence access');
    $sid=$client->session(['user_id'=>$user,'role'=>'resident']);
    // Existing active submission is checked before image changes; even if live
    // session eligibility rejects the pending user earlier, no duplicate is made.
    $r=$call('face/verify',[$file('selfie',$png)],$sid);
    $check(!$r['json']['success'] && hash_file('sha256',$resolved['path'])===$digest,'duplicate request preserves existing evidence');

    [$user,$sid]=$make(); $clear(); $r=$call('face/verify',[$file('selfie',$png)],$sid,'commit_lost'); $remember();
    $q=$pdo->prepare('SELECT selfie_path FROM face_verification_logs WHERE user_id=?'); $q->execute([$user]); $ref=$q->fetchColumn();
    $check($r['status']===503 && !$r['json']['success'] && $fault() && is_string($ref) && IdentityUploadService::resolve($ref,'face_verify')!==null,'lost commit acknowledgement fails response while preserving possibly committed evidence');

    $bomb=substr_replace($png,pack('NN',100000,100000),16,8); $bomb=substr_replace($bomb,pack('N',crc32(substr($bomb,12,17))),29,4);
    foreach ([[$png,'valid.png','image/png',true],[$jpg,'valid.jpg','image/jpeg',true],
        ['', 'empty.png','image/png',false],['not an image','fake.png','image/png',false],
        [substr($png,0,-8),'truncated.png','image/png',false],[$bomb,'bomb.png','image/png',false],
        [$png . str_repeat('x',4000001),'large.png','image/png',false],['<?php echo 1; ?>','fake.png','image/png',false],
        [$png,'wrong.jpg','image/jpeg',false],[$webp,'wrong.webp','image/webp',false]] as [$bytes,$name,$mime,$valid]) {
        [$user,$sid]=$make(); $before=$files(); $r=$call('face/verify',[$file('selfie',$bytes,$name,$mime)],$sid); $remember();
        $check(($r['json']['success']??false)===$valid && ($valid || $files()===$before),'actual image validation ' . $name);
        $check(!str_contains(json_encode($r['json']),$root),'API never returns private root ' . $name);
    }
    foreach (['../outside.png','uploads/../config/mail.php','uploads/face_verify_suffix/a.png','uploads/face_verify/../id_verify/a.png','C:/private.png'] as $ref) {
        $check(IdentityUploadService::resolve($ref,'face_verify')===null,'path traversal and sibling prefix rejected');
    }
    foreach (['jpg'=>$jpg,'png'=>$png,'webp'=>$webp] as $ext=>$bytes) {
        [$user,$sid]=$make(); $before=$files();
        $r=$call('profile/photo',[$file('photo',$bytes,'avatar.' . $ext,'image/' . ($ext==='jpg'?'jpeg':$ext))],$sid); $remember();
        $ref=$r['json']['data']['profile_photo']??''; $image=IdentityUploadService::resolve($ref,'profile_photos');
        $check($r['status']===200 && $r['json']['success'] && $image!==null && file_get_contents($image['path'])===$bytes,'profile format/quality compatibility ' . $ext);
        $r=$client->call('profile/photo','GET',[],$sid); $check($r['status']===200 && $r['body']===$bytes,'profile authorized retrieval ' . $ext);
        $saved=$image['path']; $r=$call('profile/photo',[$file('photo',$png)],$sid); $remember();
        $check($r['json']['success'] && is_file($saved),'profile replacement preserves historical file ' . $ext);
        $r=$client->call('profile/photo/remove','POST',[],$sid);
        $check($r['json']['success'] && $r['json']['data']['profile_photo']===null && is_file($saved),'explicit profile remove clears reference without deleting historical file ' . $ext);
    }
    foreach (['profile_update','commit','false_commit','commit_lost'] as $mode) {
        [$user,$sid]=$make(); $before=$files(); $clear(); $r=$call('profile/photo',[$file('photo',$png)],$sid,$mode); $remember();
        $q=$pdo->prepare('SELECT profile_photo FROM users WHERE id=?'); $q->execute([$user]); $photo=$q->fetchColumn();
        $check(!$r['json']['success'] && $fault() && ($mode==='commit_lost'?IdentityUploadService::resolve((string)$photo,'profile_photos')!==null:($photo===null && $files()===$before)),'profile fault cleanup/unknown commit ' . $mode);
    }
    [$user,$sid]=$make(); $before=$files();
    foreach ([['selfie','government_id'],['government_id','selfie']] as [$first,$second]) {
        $r=$call('face/verify',[$file($first,$png),$file($second,$jpg,'synthetic.jpg','image/jpeg')],$sid,'registration',['id_type'=>'national_id']);
        $check($r['json']['success'] && $files()===$before,'registration ID/selfie compatible with caller rollback');
    }
    foreach (['id_storage','registration_insert','registration_timeline'] as $mode) {
        $clear(); $r=$call('face/verify',[$file('selfie',$png),$file('government_id',$png)],$sid,$mode,['id_type'=>'national_id']);
        $check(!$r['json']['success'] && $fault() && $files()===$before,'registration partial failure rolls back before owned cleanup ' . $mode);
        $q=$pdo->prepare('SELECT COUNT(*) FROM face_verification_logs WHERE user_id=?'); $q->execute([$user]);
        $check((int)$q->fetchColumn()===0,'registration partial history rolled back ' . $mode);
    }
    $one=IdentityUploadService::store(['bytes'=>$png,'extension'=>'png'],'face_verify'); $two=IdentityUploadService::store(['bytes'=>$png,'extension'=>'png'],'face_verify'); $remember();
    $check($one->reference!==$two->reference && preg_match('#/[a-f0-9]{64}\.png\z#',$one->reference)===1,'exclusive collision-resistant server names');
    $oneImage=IdentityUploadService::resolve($one->reference,'face_verify'); $two->discard();
    $check(file_get_contents($oneImage['path'])===$png,'owned discard leaves unrelated image intact'); $one->discard();
    [$user,$sid]=$make(); $before=$files();
    $r=$call('ocr/register-extract-id',[$file('image',$png)],'','ocr',['id_type'=>'national_id']);
    $check($r['json']['success'] && $files()===$before,'guest registration ID extraction uses validated temporary image and owned cleanup');
    $r=$call('ocr/register-extract-id',[$file('image',$png)],'','ocr_failure',['id_type'=>'national_id']);
    $check(!$r['json']['success'] && $files()===$before,'OCR processing failure cleans only its new temporary image');
    $r=$call('ocr/extract-id',[$file('image',$png)],$sid,'ocr',['id_type'=>'national_id']); $remember();
    $q=$pdo->prepare('SELECT image_path FROM ocr_logs WHERE user_id=? ORDER BY id DESC LIMIT 1'); $q->execute([$user]); $ref=$q->fetchColumn();
    $check($r['json']['success'] && is_string($ref) && IdentityUploadService::resolve($ref,'ids')!==null,'authenticated ID extraction preserves protected evidence reference');
    // Two independent sessions/processes pass the same initial state. Holding
    // the user row supplies an actual database barrier, not a source assertion.
    [$user,$sid]=$make(); $sid2=$client->session(['user_id'=>$user,'role'=>'resident']);
    $pdo->beginTransaction(); $pdo->query('SELECT id FROM users WHERE id=' . $user . ' FOR UPDATE');
    foreach ([$sid,$sid2] as $session) { $children[]=$client->open('face/verify','POST',[],$session,[$file('selfie',$png)],false,null,[],'capture'); }
    usleep(300000); $pdo->commit(); $out=[]; foreach ($children as $child) { $out[]=$client->finish($child); } $children=[]; $remember();
    $success=count(array_filter($out,static fn($r)=>$r['json']['success']===true));
    $q=$pdo->prepare("SELECT COUNT(*) FROM face_verification_logs WHERE user_id=? AND verification_status='pending'"); $q->execute([$user]);
    $check($success===1 && (int)$q->fetchColumn()===1,'concurrent submissions create exactly one pending record');
    echo "$checks identity multipart/storage/concurrency checks passed.\n";
} finally {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    foreach ($children as $child) { $client->finish($child); } $remember();
    foreach ($users as $user) {
        foreach (['verification_timelines','verification_review_logs','face_verification_logs'] as $table) {
            if ($table==='verification_review_logs') { $pdo->prepare('DELETE r FROM verification_review_logs r INNER JOIN face_verification_logs f ON f.id=r.verification_log_id WHERE f.user_id=?')->execute([$user]); }
            else { $pdo->prepare('DELETE FROM ' . $table . ' WHERE user_id=?')->execute([$user]); }
        }
        $pdo->prepare("DELETE FROM rate_limit_events WHERE scope='face_verify' AND subject_key=?")->execute(['user:' . $user]);
        $pdo->prepare('DELETE FROM ocr_logs WHERE user_id=?')->execute([$user]);
        $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$user]);
    }
    foreach (array_keys($owned) as $path) {
        if (str_starts_with($path,$root . DIRECTORY_SEPARATOR) && is_file($path) && !is_link($path)) { unlink($path); }
    }
    $probe=$client->sessionDir . '/identity_fault.txt'; if (is_file($probe)) { unlink($probe); } $client->cleanup();
}
