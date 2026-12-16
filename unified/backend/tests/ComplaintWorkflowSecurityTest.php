<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalCgiClient.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';
$pdo=oc05FunctionalDatabase(); $client=new FunctionalCgiClient(); $user=oc06User($pdo); $users=[$user]; $cookie=$client->session(['user_id'=>$user]); $ownedFiles=[]; $checks=0;
$check=static function(bool $ok,string $label) use(&$checks): void { if (!$ok) throw new RuntimeException('FAIL: ' . $label); ++$checks; echo 'PASS: ' . $label . PHP_EOL; };
$root=realpath(oroconnect_func_load_config()['upload_root']);
$image=imagecreatetruecolor(3,3); ob_start(); imagepng($image); $png=ob_get_clean(); ob_start(); imagejpeg($image); $jpg=ob_get_clean(); imagedestroy($image);
$base=['user_id'=>$user,'category'=>'Noise','complaint_text'=>'OC08 synthetic review','request_key'=>'oc08-' . bin2hex(random_bytes(16))];
try {
    $r=$client->call('complaint/create','POST',$base,$cookie);
    $row=$r['json']['data']['complaint']??[]; $id=(int)($row['id']??0);
    $check($r['status']===200 && $row['image']===null && strlen($row['revision'])===64,'eligible resident creates complaint without evidence and receives revision');
    $base['request_key']='oc08-' . bin2hex(random_bytes(16));
    $file=['name'=>'camera.jpg','type'=>'image/jpeg','bytes'=>$jpg];
    $r=$client->multipart('complaint/create',$base,[$file],$cookie); $photo=$r['json']['data']['complaint']??[]; $photoId=(int)($photo['id']??0);
    $check($r['status']===200 && $photoId>0 && $photo['image']==='complaint/image/' . $photoId,'JPEG camera multipart creates protected evidence reference');
    $raw=$pdo->query('SELECT image FROM complaints WHERE id=' . $photoId)->fetchColumn();
    $check(preg_match('#^complaint_evidence/[a-f0-9]{64}\.jpg$#D',$raw)===1 && is_file($root . '/' . $raw),'server uses random 256-bit storage name inside isolated upload root');
    $loaded=$client->call('complaint/image/' . $photoId,'GET',[],$cookie);
    $check($loaded['status']===200 && str_contains($loaded['headers'],'image/jpeg') && str_contains($loaded['headers'],'no-store') && str_contains($loaded['headers'],'nosniff') && str_starts_with($loaded['body'],"\xff\xd8"),'owner retrieves normalized JPEG with private non-sniffable response');
    $repeat=$client->multipart('complaint/create',$base,[$file],$cookie);
    $check($repeat['status']===200 && (int)$repeat['json']['data']['complaint']['id']===$photoId && $repeat['json']['data']['replayed'],'identical upload retry returns original complaint without another file');
    $check($client->multipart('complaint/create',array_replace($base,['complaint_text'=>'Different']),[$file],$cookie)['status']===409,'same retry identifier cannot describe another complaint');
    $count=count(glob($root . '/complaint_evidence/*')?:[]);
    foreach ([
        ['name'=>'bad.jpg','type'=>'image/jpeg','bytes'=>'<?php echo 1; ?>'],
        ['name'=>'bad.png','type'=>'image/png','bytes'=>'<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>'],
        ['name'=>'spoof.jpg','type'=>'image/jpeg','bytes'=>$png],
        ['name'=>'bad.php','type'=>'image/jpeg','bytes'=>$jpg],
        ['name'=>'bad.php.jpg','type'=>'image/jpeg','bytes'=>$jpg],
        ['name'=>'empty.jpg','type'=>'image/jpeg','bytes'=>''],
        ['name'=>'truncated.jpg','type'=>'image/jpeg','bytes'=>substr($jpg,0,-4)],
        ['name'=>'truncated.png','type'=>'image/png','bytes'=>substr($png,0,-8)],
        ['name'=>'bad.png','type'=>'image/png','bytes'=>substr_replace($png,'broken',45,6)],
        ['name'=>'..%2fattack.jpg','type'=>'image/jpeg','bytes'=>$jpg],
        ['name'=>'../../escape.jpg','type'=>'image/jpeg','bytes'=>$jpg],
    ] as $invalid) $check($client->multipart('complaint/create',array_replace($base,['request_key'=>'oc08-' . bin2hex(random_bytes(16))]),[$invalid],$cookie)['status']===422,'unsupported, spoofed, executable, empty, truncated or unsafe upload rejected');
    $large=['name'=>'large.jpg','type'=>'image/jpeg','bytes'=>str_repeat('x',5242881)];
    $check($client->multipart('complaint/create',$base,[$large],$cookie)['status']===413,'actual oversized upload rejected');
    $check(count(glob($root . '/complaint_evidence/*')?:[])===$count,'invalid uploads leave no stored file');
    $other=oc06User($pdo); $admin=oc06User($pdo,'admin'); $users[]=$other; $users[]=$admin; $otherCookie=$client->session(['user_id'=>$other]); $adminCookie=$client->session(['user_id'=>$admin]);
    $check($client->call('complaint/image/' . $photoId)['status']===401,'anonymous evidence retrieval denied');
    $check($client->call('complaint/image/' . $photoId,'GET',[],$otherCookie)['status']===403,'cross-account evidence retrieval denied');
    $check($client->call('complaint/image/' . $photoId,'GET',[],$adminCookie)['status']===200,'administrator can retrieve authorized evidence');
    $check($client->call('complaint/user/' . $user,'GET',[],$otherCookie)['status']===403,'resident cannot list another account complaints');
    $check($client->call('complaints','GET',[],$cookie)['status']===403,'administrator complaint queue rejects resident');
    $check($client->call('complaint/create','POST',array_replace($base,['user_id'=>$other]),$cookie)['status']===403,'forged complaint ownership rejected');
    $check($client->call('complaint/create','POST',array_replace($base,['category'=>'Unsupported']),$cookie)['status']===422,'unsupported complaint category rejected');
    $check($client->call('complaint/create','POST',array_replace($base,['complaint_text'=>[]]),$cookie)['status']===422,'malformed complaint text rejected');
    foreach (['pending','unverified','rejected','suspended'] as $status) { $blocked=oc06User($pdo,'resident',$status); $users[]=$blocked;
        $check(in_array($client->call('complaint/create','POST',array_replace($base,['user_id'=>$blocked]),$client->session(['user_id'=>$blocked]))['status'],[401,403],true),$status . ' resident cannot submit'); }
    $update=['id'=>$id,'status'=>'in_progress','expected_revision'=>$row['revision']];
    $check($client->call('complaint/update-status','POST',$update,$cookie)['status']===403,'resident cannot mutate administrator status');
    $changed=$client->call('complaint/update-status','POST',$update,$adminCookie);
    $check($changed['status']===200 && $changed['json']['data']['complaint']['status']==='in_progress','valid existing status transition succeeds');
    $check($client->call('complaint/respond','POST',['id'=>$id,'response'=>'Stale synthetic reply','expected_revision'=>$row['revision']],$adminCookie)['status']===409,'stale response cannot overwrite a newer complaint state');
    $latest=$changed['json']['data']['complaint'];
    $answered=$client->call('complaint/respond','POST',['id'=>$id,'response'=>'Synthetic staff reply','expected_revision'=>$latest['revision']],$adminCookie);
    $check($answered['status']===200 && $answered['json']['data']['complaint']['response']==='Synthetic staff reply','administrator saves response with current revision');
    $check($client->call('complaint/update-status','POST',['id'=>$id,'status'=>'rejected','expected_revision'=>$answered['json']['data']['complaint']['revision']],$adminCookie)['status']===422,'invalid status transition rejected');
    $check($client->call('complaint/update-status','POST',['id'=>$id,'status'=>'resolved'],$adminCookie)['status']===422,'mutation without reviewed revision rejected');
    $listing=$client->call('complaint/user/' . $user,'GET',[],$cookie);
    $match=array_values(array_filter($listing['json']['data']['complaints']??[],static fn($r)=>(int)$r['id']===$id));
    $check(count($match)===1 && $match[0]['response']==='Synthetic staff reply' && $match[0]['status']==='in_progress','resident tracking sees current persisted response and status');
    $photos=array_values(array_filter($listing['json']['data']['complaints']??[],static fn($r)=>(int)$r['id']===$photoId));
    $check(count($photos)===1 && $photos[0]['image']==='complaint/image/' . $photoId && strlen($photos[0]['revision'])===64,'owner list returns protected evidence capability and reviewed revision without storage paths');
    $adminRows=$client->call('complaints','GET',[],$adminCookie)['json']['data']['complaints']??[];
    $check(count(array_filter($adminRows,static fn($r)=>(int)$r['id']===$photoId && $r['image']==='complaint/image/' . $photoId && isset($r['revision'])))===1,'administrator list uses protected references and revisioned snapshots');
    $storedPhoto=hash_file('sha256',$root . '/' . $raw);
    $names=[];
    for ($i=0;$i<4;$i++) {
        $copy=$client->multipart('complaint/create',array_replace($base,['request_key'=>'oc08-' . bin2hex(random_bytes(16))]),[['name'=>'same-original.png','type'=>'image/png','bytes'=>$png]],$cookie);
        $check($copy['status']===200,'supported PNG gallery multipart succeeds');
        $copyId=(int)$copy['json']['data']['complaint']['id']; $names[]=$pdo->query('SELECT image FROM complaints WHERE id=' . $copyId)->fetchColumn();
    }
    $check(count(array_unique($names))===4 && hash_file('sha256',$root . '/' . $raw)===$storedPhoto,'same-second repeated filenames remain unique and cannot overwrite earlier evidence');
    $legacyName='oc08_legacy_' . bin2hex(random_bytes(16)) . '.jpg'; $legacyPath=$root . '/' . $legacyName;
    $handle=fopen($legacyPath,'x+b'); if (!$handle) throw new RuntimeException('Synthetic legacy fixture creation failed.'); fwrite($handle,$jpg); fclose($handle); $ownedFiles[]=$legacyPath;
    $legacyRef='uploads/' . $legacyName;
    $pdo->prepare("INSERT INTO complaints(user_id,category,complaint_text,image,status) VALUES (:user,'Noise','OC08 Historical synthetic',:image,'pending')")->execute(['user'=>$user,'image'=>$legacyRef]); $legacyId=(int)$pdo->lastInsertId();
    $beforeLegacy=hash_file('sha256',$legacyPath);
    $check($client->call('complaint/image/' . $legacyId,'GET',[],$cookie)['status']===200 && hash_file('sha256',$legacyPath)===$beforeLegacy,'historical top-level upload path remains readable without rename or content change');
    $check($pdo->query('SELECT image FROM complaints WHERE id=' . $legacyId)->fetchColumn()===$legacyRef,'historical database evidence reference is preserved');
    foreach (['uploads/../config/database.php','uploads_suffix/pretend.jpg','complaint_evidence/../../config/database.php'] as $badReference) {
        $pdo->prepare('UPDATE complaints SET image=:image WHERE id=:id')->execute(['image'=>$badReference,'id'=>$legacyId]);
        $check($client->call('complaint/image/' . $legacyId,'GET',[],$cookie)['status']===404,'malicious stored reference cannot escape its permitted evidence directory');
    }
    $pdo->prepare('UPDATE complaints SET image=:image WHERE id=:id')->execute(['image'=>$legacyRef,'id'=>$legacyId]);
    $check($client->call('complaint/image/' . $photoId . '?path=../../config/database.php','GET',[],$cookie)['body']===$loaded['body'],'client-selected path is ignored; retrieval uses only the complaint database reference');
    $admin2=oc06User($pdo,'admin'); $users[]=$admin2; $adminCookie2=$client->session(['user_id'=>$admin2]);
    $fresh=$answered['json']['data']['complaint'];
    $first=$client->open('complaint/respond','POST',['id'=>$id,'response'=>'Concurrent reply A','expected_revision'=>$fresh['revision']],$adminCookie);
    $second=$client->open('complaint/respond','POST',['id'=>$id,'response'=>'Concurrent reply B','expected_revision'=>$fresh['revision']],$adminCookie2);
    $one=$client->finish($first); $two=$client->finish($second); $codes=[$one['status'],$two['status']]; sort($codes);
    $check($codes===[200,409],'independent concurrent administrator replies produce one commit and one stale conflict');
    $winner=($one['status']===200?$one:$two)['json']['data']['complaint'];
    $counts=static fn()=>[(int)$pdo->query('SELECT COUNT(*) FROM user_notifications WHERE user_id=' . $user)->fetchColumn(),(int)$pdo->query('SELECT COUNT(*) FROM notification_logs WHERE user_id=' . $user)->fetchColumn(),(int)$pdo->query('SELECT COUNT(*) FROM admin_action_audit_logs WHERE target_user_id=' . $user)->fetchColumn()];
    $beforeRetry=$counts();
    $same=$client->call('complaint/respond','POST',['id'=>$id,'response'=>$winner['response'],'expected_revision'=>$fresh['revision']],$adminCookie);
    $check($same['status']===200 && $same['json']['data']['replayed'] && $counts()===$beforeRetry,'idempotent response retry preserves history and avoids duplicate notifications');
    $resolved=$client->call('complaint/update-status','POST',['id'=>$id,'status'=>'resolved','expected_revision'=>$winner['revision']],$adminCookie);
    $check($resolved['status']===200 && $resolved['json']['data']['complaint']['status']==='resolved','in-progress complaint can reach resolved under the existing policy');
    $terminal=$client->call('complaint/respond','POST',['id'=>$id,'response'=>'Terminal follow-up remains allowed','expected_revision'=>$resolved['json']['data']['complaint']['revision']],$adminCookie);
    $check($terminal['status']===200,'responses remain editable on terminal complaints under the existing policy');
} finally {
    foreach ($users as $user) {
        $q=$pdo->prepare('SELECT image FROM complaints WHERE user_id=:id'); $q->execute(['id'=>$user]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $ref) if (is_string($ref) && preg_match('#^complaint_evidence/[a-f0-9]{64}\.(jpg|png)$#D',$ref)) { $path=$root . '/' . $ref; if (is_file($path)) unlink($path); }
        $pdo->prepare('DELETE FROM complaints WHERE user_id=:user')->execute(['user'=>$user]);
        foreach (['notification_logs','user_notifications'] as $table) $pdo->prepare('DELETE FROM ' . $table . ' WHERE user_id=:user')->execute(['user'=>$user]);
        $pdo->prepare('DELETE FROM admin_action_audit_logs WHERE actor_user_id=:user OR target_user_id=:target')->execute(['user'=>$user,'target'=>$user]);
        $pdo->prepare('DELETE FROM users WHERE id=:user')->execute(['user'=>$user]);
    }
    foreach ($ownedFiles as $path) if (is_file($path)) unlink($path);
    $client->cleanup();
}
echo "$checks complaint security checks passed.\n";
