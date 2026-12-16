<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalCgiClient.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';
require_once __DIR__ . '/../services/ResidentMatchingService.php';
require_once __DIR__ . '/../services/RegistrationSubmissionService.php';

// Cross-workflow gap: existing suites test these boundaries with independent
// fixtures. This journey starts at an explicitly seeded pending submission,
// then uses password/OTP and real controller requests. It is not a UI test or
// a substitute for the separate multipart-registration/email-OTP suites.
$pdo=oc05FunctionalDatabase(); $client=new FunctionalCgiClient();
$users=[]; $residents=[]; $announcement=0; $checks=0;
$tag='P6A' . bin2hex(random_bytes(8)); $password=bin2hex(random_bytes(24));
$check=static function(bool $ok,string $label) use(&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks; echo 'PASS: ' . $label . PHP_EOL;
};
$credentials=static function(int $id) use($pdo,$password): array {
    $pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$id]);
    return ['email'=>$pdo->query('SELECT email FROM users WHERE id=' . $id)->fetchColumn(),'password'=>$password];
};
$pick=static fn(array $rows,int $id): array=>array_values(array_filter($rows,static fn($row)=>(int)$row['id']===$id));
try {
    $admin=oc06User($pdo,'admin'); $users[]=$admin; $adminCredentials=$credentials($admin);
    $resident=oc06User($pdo,'resident','pending'); $users[]=$resident; $residentCredentials=$credentials($resident);
    $other=oc06User($pdo); $users[]=$other;
    $names=['first_name'=>$tag,'middle_name'=>'Synthetic','last_name'=>'Acceptance','suffix'=>'Jr.'];
    $insert=$pdo->prepare("INSERT INTO residents(first_name,middle_name,last_name,suffix,purok,record_source,masterlist_status,verification_status) VALUES (?,?,?, ?,?,'admin_entry','active','pending')");
    $insert->execute([$tag,'Synthetic','Acceptance','Jr.','Purok 98']); $official=(int)$pdo->lastInsertId(); $residents[]=$official;
    $check(ResidentMatchingService::classify($pdo,$names)['classification']==='possible_match','database exact four-field match identifies synthetic candidate');
    $check(ResidentMatchingService::classify($pdo,array_replace($names,['first_name'=>$tag . 'x']))['classification']==='no_match','one-character difference cannot claim identity');
    $check(ResidentMatchingService::classify($pdo,array_replace($names,['middle_name'=>'']))['classification']==='no_match','missing middle name is not a wildcard');
    $check(ResidentMatchingService::classify($pdo,array_replace($names,['suffix'=>'']))['classification']==='no_match','blank suffix does not match actual suffix');
    $check(ResidentMatchingService::classify($pdo,array_replace($names,['purok'=>'Purok 1','barangay'=>'Different']))['classification']==='possible_match','Purok and Barangay do not alter matching');
    $insert->execute([$tag,'Synthetic','Acceptance','Jr.','Purok 99']); $duplicate=(int)$pdo->lastInsertId(); $residents[]=$duplicate;
    $check(ResidentMatchingService::classify($pdo,$names)['classification']==='ambiguous_match','identical names across Puroks remain ambiguous');
    $pdo->prepare('DELETE FROM residents WHERE id=?')->execute([$duplicate]);
    $pdo->prepare("INSERT INTO face_verification_logs(user_id,verification_status,masterlist_match_status,matched_resident_id) VALUES (?,'pending','possible_match',?)")->execute([$resident,$official]);
    $log=(int)$pdo->lastInsertId();
    RegistrationSubmissionService::create($pdo,$resident,$log,array_merge($names,[
        'submitted_name'=>$tag . ' Synthetic Acceptance Jr.','email'=>$residentCredentials['email'],
        'phone_number'=>'09000000000','address'=>'Synthetic acceptance address']));
    $pending=$client->call('login','POST',$residentCredentials);
    $statusSession=$pending['session'];
    $check($pending['status']===403 && ($pending['json']['data']['status_only']??false),'pending credentials establish only status capability');
    $check($client->call('registration/status','GET',[],$statusSession)['json']['data']['registration_status']==='pending','pending submission is tracked with restricted capability');
    $check($client->call('me','GET',[],$statusSession)['status']===401,'pending capability cannot restore resident authority');
    $check(in_array($client->call('document/create','POST',['user_id'=>$resident],$statusSession)['status'],[401,403],true),'pending applicant cannot request a document');

    $step=$client->adminOtp('login',$adminCredentials);
    $check($step['status']===200 && ($step['json']['data']['pending_2fa']??false),'administrator password establishes pending second factor');
    $check($client->call('admin/announcements','GET',[],$step['session'])['status']===401,'pending administrator cannot read protected announcements');
    $capture=$client->sessionDir . '/admin_otp_capture.json';
    $code=json_decode((string)file_get_contents($capture),true,512,JSON_THROW_ON_ERROR)['code']; unlink($capture);
    $authenticated=$client->call('admin/auth/verify-otp','POST',['otp'=>$code],$step['session']); unset($code);
    $adminSession=$authenticated['session'];
    $check($authenticated['status']===200 && $client->call('me','GET',[],$adminSession)['status']===200,'consumed second factor establishes administrator authority');
    $approved=$client->call('face/review/approve','POST',['verification_id'=>$log,'review_notes'=>'Synthetic integration review'],$adminSession);
    $check($approved['status']===200,'administrator approves pending submission through real review controller');
    $row=$pdo->query('SELECT user_id,address,verification_status FROM residents WHERE id=' . $official)->fetch(PDO::FETCH_ASSOC);
    $check((int)$row['user_id']===$resident && $row['verification_status']==='verified' && $row['address']==='Synthetic acceptance address','link and snapshot enrichment persist together');
    $check($client->call('registration/status','GET',[],$statusSession)['json']['data']['registration_status']==='verified'
        && $client->call('me','GET',[],$statusSession)['status']===401,'approval updates status without upgrading old restricted capability');
    $login=$client->call('login','POST',$residentCredentials); $session=$login['session'];
    $me=$client->call('me','GET',[],$session); $caps=$me['json']['data']['user']['service_capabilities']??[];
    $check($login['status']===200 && $me['status']===200 && ($caps['document_requests']??false) && ($caps['appointments']??false) && ($caps['complaints']??false),'fresh approved login obtains actual full service capabilities');

    $created=$client->call('document/create','POST',['user_id'=>$resident,'document_type'=>'Barangay Clearance','purpose'=>$tag,'request_key'=>$tag . '-document'],$session);
    $request=(int)($created['json']['data']['request']['id']??0);
    $check($created['status']===200 && $request>0,'approved login creates document through capability gate');
    $check($client->call('admin/documents/' . $request . '/update-status','POST',['status'=>'in_progress','expected_status'=>'pending'],$adminSession)['status']===200,'authenticated administrator processes created document');
    $tracked=$client->call('documents/my-requests/' . $resident,'GET',[],$session);
    $check(($pick($tracked['json']['data']['requests']??[],$request)[0]['status']??null)==='in_progress','same resident session tracks committed document progress');
    $queue=$client->call('admin/documents/queue?status=all&q=' . $tag,'GET',[],$adminSession);
    $check(($queue['json']['data']['pagination']['total']??0)===1 && ($queue['json']['data']['counts']['in_progress']??0)===1,'search-scoped All count agrees with integrated request');
    $date=new DateTimeImmutable('2089-02-01',new DateTimeZone('Asia/Manila'));
    do { $date=$date->modify('+1 day'); $day=$date->format('Y-m-d');
        $q=$pdo->prepare('SELECT (SELECT COUNT(*) FROM appointments WHERE appointment_date=?)+(SELECT COUNT(*) FROM appointment_settings WHERE date=?)+(SELECT COUNT(*) FROM appointment_announcements WHERE date=?)'); $q->execute([$day,$day,$day]);
    } while ((int)$date->format('N')===7 || (int)$q->fetchColumn()>0);
    $booked=$client->call('appointment/create','POST',['user_id'=>$resident,'date'=>$day,'reason'=>$tag,'request_key'=>$tag . '-appointment'],$session);
    $appointment=(int)($booked['json']['data']['appointment']['id']??0);
    $check($booked['status']===200 && $appointment>0,'approved login books appointment through same authority');
    $check($client->call('appointment/update-status','POST',['id'=>$appointment,'status'=>'approved','expected_status'=>'pending'],$adminSession)['status']===200,'administrator approves integrated booking');
    $tracked=$client->call('appointment/user/' . $resident,'GET',[],$session);
    $check(($pick($tracked['json']['data']['appointments']??[],$appointment)[0]['status']??null)==='approved','resident tracks approved appointment');
    $complaint=$client->call('complaint/create','POST',['user_id'=>$resident,'category'=>'Noise','complaint_text'=>$tag,'request_key'=>$tag . '-complaint'],$session);
    $complaintRow=$complaint['json']['data']['complaint']??[]; $complaintId=(int)($complaintRow['id']??0);
    $check($complaint['status']===200 && $complaintId>0,'same approved session creates complaint without evidence');
    $reply=$client->call('complaint/respond','POST',['id'=>$complaintId,'response'=>'Synthetic acceptance response','expected_revision'=>$complaintRow['revision']],$adminSession);
    $check($reply['status']===200,'administrator responds using reviewed complaint revision');
    $tracked=$client->call('complaint/user/' . $resident,'GET',[],$session);
    $check(($pick($tracked['json']['data']['complaints']??[],$complaintId)[0]['response']??null)==='Synthetic acceptance response','same resident sees committed administrator response');
    $otherSession=$client->session(['user_id'=>$other]);
    $check($client->call('document/user/' . $resident,'GET',[],$otherSession)['status']===403
        && $client->call('appointment/user/' . $resident,'GET',[],$otherSession)['status']===403
        && $client->call('complaint/user/' . $resident,'GET',[],$otherSession)['status']===403,'integrated records remain inaccessible to another resident');

    $notice=$client->call('admin/announcement/create','POST',['title'=>$tag,'message'=>'Synthetic acceptance message'],$adminSession);
    $announcement=(int)($notice['json']['data']['id']??0);
    $check($notice['status']===200 && $announcement>0 && (int)$pdo->query('SELECT is_active FROM announcements WHERE id=' . $announcement)->fetchColumn()===1,'administrator announcement persists active');
    $public=$client->call('announcements');
    $check(count($pick($public['json']['data']['announcements']??[],$announcement))===1,'new announcement is visible through resident public endpoint');
    $check($client->call('admin/announcement/update','POST',['id'=>$announcement,'title'=>$tag,'message'=>'Edited synthetic acceptance message'],$adminSession)['status']===200
        && $pdo->query('SELECT message FROM announcements WHERE id=' . $announcement)->fetchColumn()==='Edited synthetic acceptance message','announcement edit persists actual content');
    $check($client->call('admin/announcement/status','POST',['id'=>$announcement,'is_active'=>false],$session)['status']===403,'resident cannot deactivate administrator announcement');
    $deactivated=$client->call('admin/announcement/status','POST',['id'=>$announcement,'is_active'=>false],$adminSession);
    $check($deactivated['status']===200 && (int)$pdo->query('SELECT is_active FROM announcements WHERE id=' . $announcement)->fetchColumn()===0
        && $pick($client->call('announcements')['json']['data']['announcements']??[],$announcement)===[],'deactivation persists and removes public visibility');
    $check($client->call('logout','POST',[],$session)['status']===200 && $client->call('me','GET',[],$session)['status']===401,'resident logout denies previously authenticated session');
    $check($client->call('logout','POST',[],$adminSession)['status']===200 && $client->call('admin/announcements','GET',[],$adminSession)['status']===401,'administrator logout denies final OTP-authenticated session');
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($announcement>0) $pdo->prepare('DELETE FROM announcements WHERE id=?')->execute([$announcement]);
    foreach ($users as $id) {
        foreach (['document_requests','appointments','complaints','user_notifications','notification_logs','verification_timelines','registration_submissions','face_verification_logs','admin_login_otps'] as $table)
            $pdo->prepare('DELETE FROM ' . $table . ' WHERE user_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM admin_action_audit_logs WHERE actor_user_id=? OR target_user_id=?')->execute([$id,$id]);
        $pdo->prepare('DELETE FROM rate_limit_events WHERE subject_key=?')->execute([(string)$id]);
    }
    foreach ($residents as $id) $pdo->prepare('DELETE FROM residents WHERE id=?')->execute([$id]);
    foreach ($users as $id) {
        $email=$pdo->query('SELECT email FROM users WHERE id=' . $id)->fetchColumn();
        $pdo->prepare("DELETE FROM rate_limit_events WHERE scope='auth_login' AND subject_key=?")->execute([$email]);
        $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
    }
    $capture=$client->sessionDir . '/admin_otp_capture.json'; if (is_file($capture)) unlink($capture);
    $client->cleanup();
}
echo "$checks integrated acceptance checks passed.\n";
