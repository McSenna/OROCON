<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalCgiClient.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';
require_once __DIR__ . '/support/WorkflowFixtureSet.php';
$pdo=oc05FunctionalDatabase(); $client=new FunctionalCgiClient(); $users=[]; $dates=[]; $checks=0;
$fixtures=new WorkflowFixtureSet($pdo); $closureLockHeld=false; $lock=null; $testCompleted=false; $testFailure=null;
$check=static function(bool $ok,string $label) use (&$checks): void { if (!$ok) throw new RuntimeException('FAIL: ' . $label); ++$checks; echo 'PASS: ' . $label . PHP_EOL; };
$cursor=new DateTimeImmutable('2081-01-01',new DateTimeZone('Asia/Manila'));
// Allocate empty future fixture dates, never overwrite existing test fixtures.
while ((int)$cursor->format('N')===7 || (int)$pdo->query("SELECT (SELECT COUNT(*) FROM appointment_settings WHERE date='" . $cursor->format('Y-m-d') . "')+(SELECT COUNT(*) FROM appointments WHERE appointment_date='" . $cursor->format('Y-m-d') . "')+(SELECT COUNT(*) FROM appointment_announcements WHERE date='" . $cursor->format('Y-m-d') . "')")->fetchColumn()>0) $cursor=$cursor->modify('+1 day');
$date=$cursor->format('Y-m-d'); $dates[]=$date;
$allocate=static function() use($pdo,&$cursor,&$dates): string {
    do { $cursor=$cursor->modify('+1 day'); $next=$cursor->format('Y-m-d');
        $s=$pdo->prepare('SELECT (SELECT COUNT(*) FROM appointment_settings WHERE date=:settings)+(SELECT COUNT(*) FROM appointments WHERE appointment_date=:appointments)+(SELECT COUNT(*) FROM appointment_announcements WHERE date=:notices)'); $s->execute(['settings'=>$next,'appointments'=>$next,'notices'=>$next]);
    } while ((int)$cursor->format('N')===7 || (int)$s->fetchColumn()>0);
    $dates[]=$next; return $next;
};
try {
    $admin=oc06User($pdo,'admin'); $users[]=$admin; $cookie=$client->session(['user_id'=>$admin]);
    $official=$fixtures->official(); $officialId=(int)$official['id'];
    $read=$client->call('appointment/settings?date=' . $date,'GET',[],$cookie);
    $settings=$read['json']['data']['settings']??[];
    $check(($settings['date']??null)===$date && ($settings['start_working_time']??null)==='08:00:00' && ($settings['end_working_time']??null)==='17:00:00','default weekday hours are date-bound 08:00–17:00');
    $check(is_string($settings['revision']??null) && strlen($settings['revision'])===64,'settings read provides a revision for concurrent-save protection');
    $resident=oc06User($pdo); $users[]=$resident; $own=$client->session(['user_id'=>$resident]);
    $check($client->call('appointment/settings?date=' . $date)['status']===401,'anonymous settings access denied');
    $check($client->call('appointment/settings?date=' . $date,'GET',[],$own)['status']===403,'resident cannot read administrator settings');
    $save=['date'=>$date,'start_working_time'=>'09:00','end_working_time'=>'10:00','expected_revision'=>$settings['revision']];
    $check($client->call('appointment/settings/update','POST',$save,$own)['status']===403,'resident cannot modify administrator settings');
    $made=$client->call('appointment/settings/update','POST',$save,$cookie);
    $check($made['status']===200 && $made['json']['data']['settings']['start_working_time']==='09:00:00','administrator persists exact date-specific hours');
    $check($made['json']['data']['settings']['revision']!==$settings['revision'],'settings save advances the governed revision');
    $check($client->call('appointment/settings/update','POST',$save,$cookie)['status']===409,'stale settings save cannot overwrite the latest date');
    $otherDate=$allocate();
    $check($client->call('appointment/settings/update','POST',array_replace($save,['date'=>$otherDate]),$cookie)['status']===409,'revision from date A cannot authorize a save to date B');
    $check($client->call('appointment/settings/update','POST',['date'=>$otherDate,'start_working_time'=>'09:00','end_working_time'=>'10:00'],$cookie)['status']===422,'settings require the reviewed revision');
    foreach (['24:00','09:99','09:00:30','09:00Z','nonsense',[]] as $badTime) {
        $check($client->call('appointment/settings/update','POST',array_replace($save,['start_working_time'=>$badTime]),$cookie)['status']===422,'malformed or non-minute working time rejected');
    }
    $availability=$client->call('appointment/availability?date=' . $date,'GET',[],$own);
    $check($availability['status']===200 && $availability['json']['data']['available_count']===2 && $availability['json']['data']['slots'][0]['start']==='09:00:00','resident availability uses persisted override and 30-minute boundaries');
    $payload=['user_id'=>$resident,'date'=>$date,'reason'=>'OC09 Synthetic weekday','official_id'=>$officialId,'request_key'=>'oc09-' . bin2hex(random_bytes(16)),
        'resident_id'=>PHP_INT_MAX,'created_by'=>$admin,'request_source'=>'walk_in','status'=>'completed'];
    $booked=$client->call('appointment/create','POST',$payload,$own);
    $row=$booked['json']['data']['appointment']??[];
    $check($booked['status']===200 && $row['appointment_date']===$date && $row['start_time']==='09:00:00' && $row['end_time']==='09:30:00','eligible resident receives first free 30-minute slot');
    $check((int)$row['official_id']===$officialId && $row['official_name_snapshot']===$official['full_name']
        && $row['official_position_snapshot']===$official['position'],'booking snapshots the generated eligible official');
    $check($client->call('appointment/create','POST',array_replace($payload,['official_id'=>null]),$own)['status']===422,'missing official cannot enter booking or replay');
    $id=(int)$row['id'];
    $check($row['status']==='pending' && (int)$row['created_by']===$resident && $row['resident_id']===null && $row['request_source']==='online','booking privilege and ownership fields are server-controlled');
    $replay=$client->call('appointment/create','POST',$payload,$own);
    $check($replay['status']===200 && (int)$replay['json']['data']['appointment']['id']===$id && $replay['json']['data']['replayed'],'booking retry returns the original appointment');
    $check($client->call('appointment/create','POST',array_replace($payload,['reason'=>'Changed']),$own)['status']===409,'retry key cannot identify another booking payload');
    $legacy=$payload; unset($legacy['request_key']);
    $check($client->call('appointment/create','POST',$legacy,$own)['status']===409,'existing 30-second same-reason duplicate rule remains enforced');
    $free=$client->call('appointment/availability?date=' . $date,'GET',[],$own);
    $check($free['json']['data']['available_count']===1 && !$free['json']['data']['slots'][0]['available'],'availability reflects the committed booking');
    $check($client->call('appointment/create','POST',array_replace($payload,['user_id'=>$admin]),$own)['status']===403,'forged booking owner denied');
    $check($client->call('appointment/create','POST',$payload)['status']===401,'anonymous booking denied');
    $check($client->call('appointment/user/' . $admin,'GET',[],$own)['status']===403,'resident cannot list another account appointments');
    $check($client->call('appointments','GET',[],$own)['status']===403,'resident cannot read the administrator appointment queue');
    foreach (['2081-02-30','2081-01-01T09:00:00+08:00','01/01/2081','2081-1-1',[], '0999-01-01'] as $invalid) {
        $check($client->call('appointment/create','POST',array_replace($payload,['date'=>$invalid]),$own)['status']===422,'malformed calendar date rejected');
    }
    $check($client->call('appointment/create','POST',array_replace($payload,['date'=>'2000-01-03','request_key'=>null]),$own)['status']===422,'past date booking rejected');
    $sunday=$cursor; while ((int)$sunday->format('N')!==7) $sunday=$sunday->modify('+1 day');
    $check($client->call('appointment/create','POST',array_replace($payload,['date'=>$sunday->format('Y-m-d')]),$own)['status']===422,'Sunday booking rejected');
    $check($client->call('appointment/create','POST',array_replace($payload,['timezone'=>'UTC']),$own)['status']===422,'unsupported booking timezone rejected');
    $check($client->call('appointment/create','POST',array_replace($payload,['start_time'=>'01:00']),$own)['status']===422,'resident-supplied appointment time rejected by the automatic model');
    $check($client->call('appointment/create','POST',array_replace($payload,['reason'=>['invalid']]),$own)['status']===422,'malformed free-text reason rejected');
    foreach (['pending','unverified','rejected','suspended'] as $standing) {
        $blocked=oc06User($pdo,'resident',$standing); $users[]=$blocked;
        $check(in_array($client->call('appointment/create','POST',array_replace($payload,['user_id'=>$blocked]),$client->session(['user_id'=>$blocked]))['status'],[401,403],true),$standing . ' account cannot book');
    }
    $nameOnly=oc06User($pdo); $users[]=$nameOnly; $pdo->prepare("INSERT INTO face_verification_logs(user_id,verification_status) VALUES (:user,'auto_approved')")->execute(['user'=>$nameOnly]);
    $check($client->call('appointment/create','POST',array_replace($payload,['user_id'=>$nameOnly]),$client->session(['user_id'=>$nameOnly]))['status']===403,'name-only assurance cannot book');
    $check($client->call('appointment/update-status','POST',['id'=>$id,'status'=>'approved','expected_status'=>'pending'],$own)['status']===403,'resident cannot change administrator status');
    $check($client->call('appointment/update-status','POST',['id'=>$id,'status'=>'completed','expected_status'=>'pending'],$cookie)['status']===422,'invalid lifecycle jump rejected');
    $check($client->call('appointment/update-status','POST',['id'=>$id,'status'=>'approved'],$cookie)['status']===422,'administrator status requires reviewed state');
    $check($client->call('appointment/update-status','POST',['id'=>$id,'status'=>'approved','expected_status'=>'pending'],$cookie)['status']===200,'administrator approves pending appointment');
    $check($client->call('appointment/update-status','POST',['id'=>$id,'status'=>'cancelled','expected_status'=>'pending'],$cookie)['status']===409,'stale administrator decision rejected');
    $tracked=$client->call('appointment/user/' . $resident,'GET',[],$own);
    $check($tracked['json']['data']['appointments'][0]['status']==='approved','resident sees committed administrator status');
    $all=$client->call('appointments','GET',[],$cookie);
    $found=array_values(array_filter($all['json']['data']['appointments'],static fn($r)=>(int)$r['id']===$id));
    $check(count($found)===1 && $found[0]['status']==='approved','administrator list agrees with resident tracking');
    $counts=static fn()=>[(int)$pdo->query('SELECT COUNT(*) FROM user_notifications WHERE user_id=' . $resident)->fetchColumn(),(int)$pdo->query('SELECT COUNT(*) FROM notification_logs WHERE user_id=' . $resident)->fetchColumn(),(int)$pdo->query('SELECT COUNT(*) FROM admin_action_audit_logs WHERE target_user_id=' . $resident)->fetchColumn()];
    $before=$counts(); $client->call('appointment/create','POST',$payload,$own); $client->call('appointment/update-status','POST',['id'=>$id,'status'=>'approved','expected_status'=>'pending'],$cookie);
    $check($counts()===$before,'booking/status retries do not duplicate audit, inbox, email or SMS attempts');
    $current=$client->call('appointment/settings?date=' . $date,'GET',[],$cookie)['json']['data']['settings'];
    $check($client->call('appointment/settings/update','POST',array_replace($save,['start_working_time'=>'09:30','expected_revision'=>$current['revision']]),$cookie)['status']===409,'hours cannot silently exclude an existing occupying booking');
    foreach (['info','warning','unavailable'] as $type) {
        $notice=$client->call('appointment/announcement/create','POST',['date'=>$date,'message'=>'OC09 Synthetic ' . $type,'type'=>$type,'request_key'=>'oc09-' . bin2hex(random_bytes(16))],$cookie);
        $check($notice['status']===200 && $notice['json']['data']['existing_bookings']===1,'persisted ' . $type . ' notice retains existing bookings');
    }
    $closed=$client->call('appointment/availability?date=' . $date,'GET',[],$own);
    $check($closed['json']['data']['settings']['is_unavailable'] && $closed['json']['data']['available_count']===0 && count($closed['json']['data']['announcements'])===3,'resident availability reflects persisted closure and notices');
    $check($pdo->query('SELECT status FROM appointments WHERE id=' . $id)->fetchColumn()==='approved','closing date never deletes or cancels its appointment');
    $newUser=oc06User($pdo); $users[]=$newUser; $newCookie=$client->session(['user_id'=>$newUser]);
    $check($client->call('appointment/create','POST',array_replace($payload,['user_id'=>$newUser,'reason'=>'Different reason']),$newCookie)['status']===422,'unavailable preferred date rejects new booking');
    $check($client->call('appointment/settings/update','POST',array_replace($save,['expected_revision'=>$current['revision']]),$cookie)['status']===409,'closure invalidates an earlier settings snapshot');
    $capacityDate=$allocate(); $pdo->prepare('INSERT INTO appointment_settings(date,start_working_time,end_working_time) VALUES (:date,:start,:end)')->execute(['date'=>$capacityDate,'start'=>'09:00:00','end'=>'09:30:00']);
    $u1=oc06User($pdo); $u2=oc06User($pdo); $users[]=$u1; $users[]=$u2;
    $p1=['user_id'=>$u1,'date'=>$capacityDate,'reason'=>'OC09 Capacity one','official_id'=>$officialId]; $p2=['user_id'=>$u2,'date'=>$capacityDate,'reason'=>'OC09 Capacity two','official_id'=>$officialId];
    $first=$client->open('appointment/create','POST',$p1,$client->session(['user_id'=>$u1])); $second=$client->open('appointment/create','POST',$p2,$client->session(['user_id'=>$u2]));
    $one=$client->finish($first); $two=$client->finish($second);
    $check($one['status']===200 && $two['status']===200 && $one['json']['data']['appointment']['appointment_date']!==$two['json']['data']['appointment']['appointment_date'],'last-slot competitors receive distinct dates under existing automatic rollover');
    $check((int)$pdo->query("SELECT COUNT(*) FROM appointments WHERE appointment_date='$capacityDate' AND status IN ('pending','approved','completed')")->fetchColumn()===1,'concurrent bookings never exceed single-slot capacity');
    $conflictDate=$allocate(); $revision=$client->call('appointment/settings?date=' . $conflictDate,'GET',[],$cookie)['json']['data']['settings']['revision'];
    $admin2=oc06User($pdo,'admin'); $users[]=$admin2; $cookie2=$client->session(['user_id'=>$admin2]);
    $first=$client->open('appointment/settings/update','POST',['date'=>$conflictDate,'start_working_time'=>'09:00','end_working_time'=>'11:00','expected_revision'=>$revision],$cookie);
    $second=$client->open('appointment/settings/update','POST',['date'=>$conflictDate,'start_working_time'=>'10:00','end_working_time'=>'12:00','expected_revision'=>$revision],$cookie2);
    $one=$client->finish($first); $two=$client->finish($second); $codes=[$one['status'],$two['status']]; sort($codes);
    $check($codes===[200,409],'simultaneous settings saves have one winner and one revision conflict');
    $defaultSlots=$client->call('appointment/availability?date=' . $otherDate,'GET',[],$newCookie)['json']['data'];
    $check($defaultSlots['available_count']===18 && $defaultSlots['slots'][0]['start']==='08:00:00' && end($defaultSlots['slots'])['end']==='17:00:00','default weekday offers eighteen complete half-hour slots');
    $normal=$client->call('appointment/create','POST',['user_id'=>$newUser,'date'=>$otherDate,'reason'=>'OC09 Default weekday','official_id'=>$officialId],$newCookie);
    $check($normal['status']===200 && $normal['json']['data']['appointment']['start_time']==='08:00:00' && $normal['json']['data']['appointment']['end_time']==='08:30:00','normal default weekday booking begins at 08:00');
    $raceId=(int)$normal['json']['data']['appointment']['id'];
    $first=$client->open('appointment/update-status','POST',['id'=>$raceId,'status'=>'approved','expected_status'=>'pending'],$cookie);
    $second=$client->open('appointment/update-status','POST',['id'=>$raceId,'status'=>'cancelled','expected_status'=>'pending'],$cookie2);
    $one=$client->finish($first); $two=$client->finish($second); $codes=[$one['status'],$two['status']]; sort($codes);
    $check($codes===[200,409],'simultaneous administrator status decisions cannot overwrite each other');
    $state=$pdo->query('SELECT status FROM appointments WHERE id=' . $raceId)->fetchColumn();
    if ($state==='approved') $client->call('appointment/update-status','POST',['id'=>$raceId,'status'=>'cancelled','expected_status'=>'approved'],$cookie);
    $cancelled=$client->call('appointment/availability?date=' . $otherDate,'GET',[],$newCookie)['json']['data'];
    $check($cancelled['available_count']===18 && $cancelled['slots'][0]['available'],'cancellation frees capacity under the existing occupancy rule');
    $retryUser=oc06User($pdo); $users[]=$retryUser;
    $repeatPayload=['user_id'=>$retryUser,'date'=>$otherDate,'reason'=>'OC09 Parallel retry','official_id'=>$officialId,'request_key'=>'oc09-' . bin2hex(random_bytes(16))];
    $first=$client->open('appointment/create','POST',$repeatPayload,$client->session(['user_id'=>$retryUser])); $second=$client->open('appointment/create','POST',$repeatPayload,$client->session(['user_id'=>$retryUser]));
    $one=$client->finish($first); $two=$client->finish($second);
    $check($one['status']===200 && $two['status']===200 && $one['json']['data']['appointment']['id']===$two['json']['data']['appointment']['id'],'simultaneous same-key resident sessions receive one appointment');
    $check((int)$pdo->query('SELECT COUNT(*) FROM appointments WHERE user_id=' . $retryUser)->fetchColumn()===1 && (int)$pdo->query('SELECT COUNT(*) FROM user_notifications WHERE user_id=' . $retryUser)->fetchColumn()===1,'simultaneous retry produces one persisted booking and inbox notification');
    $closureDate=$allocate(); $closureUser=oc06User($pdo); $users[]=$closureUser; $closureCookie=$client->session(['user_id'=>$closureUser]);
    $lock='oc09:' . substr(hash('sha256','oroconnect_func_test'),0,16) . ':' . $closureDate;
    $s=$pdo->prepare('SELECT GET_LOCK(:name,1)'); $s->execute(['name'=>$lock]); if ((int)$s->fetchColumn()!==1) throw new RuntimeException('Could not establish synthetic date barrier.');
    $closureLockHeld=true;
    try {
        $first=$client->open('appointment/create','POST',['user_id'=>$closureUser,'date'=>$closureDate,'reason'=>'OC09 Closure race','official_id'=>$officialId],$closureCookie);
        $second=$client->open('appointment/announcement/create','POST',['date'=>$closureDate,'type'=>'unavailable','message'=>'OC09 Concurrent closure'],$cookie);
        // Legacy contention probe only; not an independently verified ready barrier.
        usleep(200000);
    } finally {
        $s=$pdo->prepare('SELECT RELEASE_LOCK(:name)'); $s->execute(['name'=>$lock]);
        if ((int)$s->fetchColumn()!==1) throw new RuntimeException('Date lock release unconfirmed; retain fixtures.');
        $closureLockHeld=false;
    }
    $one=$client->finish($first); $two=$client->finish($second);
    $check(in_array($one['status'],[200,422],true) && $two['status']===200,'booking and date closure serialize without a partial outcome');
    $count=(int)$pdo->query('SELECT COUNT(*) FROM appointments WHERE user_id=' . $closureUser)->fetchColumn();
    $check($count===($one['status']===200?1:0) && $two['json']['data']['existing_bookings']===$count,'closure reports and retains exactly the appointments committed before it');
    $check($client->call('appointment/availability?date=' . $closureDate,'GET',[],$closureCookie)['json']['data']['available_count']===0,'closed date exposes no remaining slots after a concurrency race');
    $rejectionDate=$allocate(); $rejectionUser=oc06User($pdo); $users[]=$rejectionUser;
    $rejectionCookie=$client->session(['user_id'=>$rejectionUser]);
    $pending=$client->call('appointment/create','POST',['user_id'=>$rejectionUser,'date'=>$rejectionDate,
        'reason'=>'OC09 Rejection fixture','official_id'=>$officialId],$rejectionCookie);
    $check($pending['status']===200,'synthetic rejection fixture books successfully');
    $rejectionId=(int)$pending['json']['data']['appointment']['id'];
    $decision=['id'=>$rejectionId,'status'=>'rejected','expected_status'=>'pending'];
    $check($client->call('appointment/update-status','POST',$decision,$cookie)['status']===422,'administrator rejection requires explicit reason');
    $check($client->call('appointment/update-status','POST',array_replace($decision,['rejection_reason'=>'Synthetic rejection']),$rejectionCookie)['status']===403,'resident cannot reject a booking');
    $rejected=$client->call('appointment/update-status','POST',array_replace($decision,['rejection_reason'=>'  Synthetic rejection  ']),$cookie);
    $check($rejected['status']===200 && ($rejected['json']['data']['rejection_reason']??null)==='Synthetic rejection','administrator rejection persists a trimmed reason');
    $check($client->call('appointment/update-status','POST',['id'=>$rejectionId,'status'=>'approved','expected_status'=>'pending'],$cookie)['status']===409,'stale approval cannot replace rejection');
    $check($client->call('appointment/update-status','POST',['id'=>$rejectionId,'status'=>'approved','expected_status'=>'rejected'],$cookie)['status']===422,'rejection remains terminal');
    $testCompleted=true;
} catch (Throwable $e) {
    $testFailure=$e; throw $e;
} finally {
    if (!$testCompleted) throw new RuntimeException('Appointment test incomplete; retain fixtures and reconcile using the private run receipt.',0,$testFailure);
    AcceptanceExecutionGate::requireLegacy('database');
    if ($closureLockHeld) throw new RuntimeException('Date lock outcome uncertain; retain fixtures.');
    $client->assertQuiescent();
    foreach ($users as $id) {
        foreach (['appointments','notification_logs','user_notifications','face_verification_logs'] as $table) $pdo->prepare('DELETE FROM ' . $table . ' WHERE user_id=:id')->execute(['id'=>$id]);
        $pdo->prepare('DELETE FROM admin_action_audit_logs WHERE actor_user_id=:id OR target_user_id=:target')->execute(['id'=>$id,'target'=>$id]); $pdo->prepare('DELETE FROM users WHERE id=:id')->execute(['id'=>$id]);
    }
    foreach ($dates as $d) { $pdo->prepare('DELETE FROM appointment_settings WHERE date=:date')->execute(['date'=>$d]); $pdo->prepare('DELETE FROM appointment_announcements WHERE date=:date')->execute(['date'=>$d]); }
    $fixtures->cleanup();
    $client->cleanup();
}
echo "$checks appointment workflow checks passed.\n";
