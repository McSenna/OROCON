<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalCgiClient.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';
require_once __DIR__ . '/support/WorkflowFixtureSet.php';
$pdo=oc05FunctionalDatabase(); $client=new FunctionalCgiClient(); $users=[]; $requests=[]; $residents=[]; $types=[]; $checks=0;
$fixtures=new WorkflowFixtureSet($pdo); $testCompleted=false; $testFailure=null;
$check=static function(bool $ok,string $label) use (&$checks): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    $checks++; echo 'PASS: ' . $label . PHP_EOL;
};
$tag='OC11-' . bin2hex(random_bytes(8));
try {
    $fixtures->documentTypes();
    $admin=oc06User($pdo,'admin'); $users[]=$admin;
    $owner=oc06User($pdo); $users[]=$owner;
    $cookie=$client->session(['user_id'=>$admin,'last_activity'=>time()]);
    $statuses=['pending','approved','rejected','in_progress','ready_for_pickup','released'];
    foreach ($statuses as $status) {
        $s=$pdo->prepare('INSERT INTO document_requests(user_id,request_source,created_by,document_type,purpose,status) VALUES (:user,:source,:actor,:type,:purpose,:status)');
        $s->execute(['user'=>$owner,'source'=>'online','actor'=>$owner,'type'=>'Barangay Certification','purpose'=>$tag,'status'=>$status]);
        $requests[]=(int)$pdo->lastInsertId();
    }
    $response=$client->call('admin/documents/queue?status=all&q=' . $tag,'GET',[],$cookie);
    $check($response['status']===200 && count($response['json']['data']['requests']??[])===6,'All filter returns every supported document status');
    $empty=$client->call('admin/documents/queue?status=&q=' . $tag,'GET',[],$cookie);
    $check(count($empty['json']['data']['requests']??[])===6,'explicit empty filter is compatible with All');
    foreach ($statuses as $status) {
        $r=$client->call('admin/documents/queue?status=' . $status . '&q=' . $tag,'GET',[],$cookie);
        $check(count($r['json']['data']['requests']??[])===1 && $r['json']['data']['requests'][0]['status']===$status,'canonical filter returns only ' . $status);
    }
    $r=$client->call('admin/documents/queue?status=all&q=' . $tag . '&page=2&per_page=2','GET',[],$cookie);
    $check(count($r['json']['data']['requests'])===2 && $r['json']['data']['pagination']['total']===6 && $r['json']['data']['pagination']['total_pages']===3,'pagination and counts include all filtered requests');
    $check($r['json']['data']['counts']['all']===6 && $r['json']['data']['counts']['pending']===1,'tab counts use the full search-scoped dataset');
    $clamped=$client->call('admin/documents/queue?status=all&q=' . $tag . '&page=99&per_page=2','GET',[],$cookie);
    $check($clamped['json']['data']['pagination']['page']===3 && count($clamped['json']['data']['requests'])===2,'out-of-range pages report the actual last page instead of hiding results');
    $paged=[];
    for ($page=1;$page<=3;$page++) {
        $part=$client->call('admin/documents/queue?status=all&q=' . $tag . '&page=' . $page . '&per_page=2','GET',[],$cookie);
        foreach ($part['json']['data']['requests'] as $row) { $paged[]=(int)$row['id']; }
    }
    $check(count(array_unique($paged))===6 && !array_diff($requests,$paged),'stable pages do not omit or repeat matching requests');
    $default=$client->call('admin/documents/queue?q=' . $tag,'GET',[],$cookie);
    $check(count($default['json']['data']['requests'])===2,'omitted filter retains the existing pending and in-progress queue');
    $literal=$client->call('admin/documents/queue?status=all&q=' . rawurlencode($tag . '%'),'GET',[],$cookie);
    $check($literal['json']['data']['pagination']['total']===0,'search wildcard characters are treated literally');
    $check($client->call('admin/documents/queue?status=completed','GET',[],$cookie)['status']===422,'unsupported filter is explicitly rejected');
    $check($client->call('admin/documents/queue?status=all&page=0','GET',[],$cookie)['status']===422,'invalid pagination is rejected');
    $check($client->call('admin/documents/queue?status=all')['status']===401,'administrator queue requires authentication');
    $other=oc06User($pdo); $users[]=$other; $residentCookie=$client->session(['user_id'=>$other]);
    $check($client->call('admin/documents/queue?status=all','GET',[],$residentCookie)['status']===403,'resident cannot access administrator queue');
    $create=['user_id'=>$other,'document_type'=>'Barangay Certification','purpose_code'=>'other','custom_purpose'=>$tag . ' valid','request_key'=>$tag . '-create-key',
        'status'=>'released','resident_id'=>PHP_INT_MAX,'created_by'=>$admin,'request_source'=>'walk_in'];
    $made=$client->call('document/create','POST',$create,$residentCookie);
    $check($made['status']===200 && ($made['json']['data']['request']['status']??'')==='pending','eligible resident creates pending request with server-owned privileges');
    $madeId=(int)$made['json']['data']['request']['id']; $requests[]=$madeId;
    $stored=$pdo->query('SELECT resident_id,created_by,request_source FROM document_requests WHERE id=' . $madeId)->fetch(PDO::FETCH_ASSOC);
    $check($stored['resident_id']===null && (int)$stored['created_by']===$other && $stored['request_source']==='online','forged resident/source/creator fields cannot change ownership');
    $replayed=$client->call('document/create','POST',$create,$residentCookie);
    $check($replayed['status']===200 && (int)($replayed['json']['data']['request']['id']??0)===$madeId && ($replayed['json']['data']['replayed']??false),'network retry returns original request without duplicate');
    $check($client->call('document/create','POST',array_replace($create,['custom_purpose'=>'Changed payload']),$residentCookie)['status']===409,'same retry key cannot identify another payload');
    $dupe=$create; unset($dupe['request_key']);
    $check($client->call('document/create','POST',$dupe,$residentCookie)['status']===409,'legacy duplicate rule remains enforced');
    $check($client->call('document/create','POST',array_replace($create,['user_id'=>$owner]),$residentCookie)['status']===403,'forged user ownership rejected');
    $check($client->call('document/user/' . $owner,'GET',[],$residentCookie)['status']===403,'resident A cannot list resident B requests');
    $check($client->call('document/create','POST',array_replace($create,['document_type'=>'INVALID OC11 TYPE']),$residentCookie)['status']===422,'invalid document type rejected');
    $check($client->call('document/create','POST',array_replace($create,['purpose_code'=>null]),$residentCookie)['status']===422,'missing purpose selection rejected');
    $check($client->call('document/create','POST',array_replace($create,['custom_purpose'=>'']),$residentCookie)['status']===422,'missing custom purpose rejected');
    $check($client->call('document/create','POST',array_replace($create,['custom_purpose'=>['invalid']]),$residentCookie)['status']===422,'malformed custom purpose rejected');
    $check($client->call('document/create','POST',$create)['status']===401,'anonymous resident submission denied');
    foreach (['pending','rejected','suspended','unverified'] as $standing) {
        $blocked=oc06User($pdo,'resident',$standing); $users[]=$blocked;
        $c=$client->session(['user_id'=>$blocked]);
        $check(in_array($client->call('document/create','POST',array_replace($create,['user_id'=>$blocked]),$c)['status'],[401,403],true),$standing . ' resident cannot submit');
    }
    $update=['status'=>'in_progress','expected_status'=>'pending','admin_notes'=>'Synthetic processing'];
    $check($client->call('admin/documents/' . $madeId . '/update-status','POST',$update,$cookie)['status']===200,'administrator can apply existing valid transition');
    $check($client->call('admin/documents/' . $madeId . '/reject','POST',['expected_status'=>'pending'],$cookie)['status']===409,'stale administrator transition fails even if graph otherwise permits it');
    $check($client->call('admin/documents/' . $madeId . '/update-status','POST',['status'=>'released','expected_status'=>'in_progress'],$cookie)['status']===422,'invalid lifecycle jump rejected');
    $check($client->call('admin/documents/' . $madeId . '/update-status','POST',['status'=>'approved'],$cookie)['status']===422,'status update requires the reviewed prior state');
    $check($client->call('admin/documents/' . $madeId . '/approve','POST',['expected_status'=>'in_progress'],$residentCookie)['status']===403,'resident cannot mutate administrator status');
    $check($client->call('document/create','POST',array_replace($create,['user_id'=>$admin]),$cookie)['status']===403,'administrator cannot use the resident submission endpoint');
    $nameOnly=oc06User($pdo); $users[]=$nameOnly;
    $pdo->prepare("INSERT INTO face_verification_logs(user_id,verification_status) VALUES (:id,'auto_approved')")->execute(['id'=>$nameOnly]);
    $check($client->call('document/create','POST',array_replace($create,['user_id'=>$nameOnly]),$client->session(['user_id'=>$nameOnly]))['status']===403,'name-only assurance cannot submit a document');
    foreach (['approved','ready_for_pickup','released'] as $next) {
        $prior=$pdo->query('SELECT status FROM document_requests WHERE id=' . $madeId)->fetchColumn();
        $changed=$client->call('admin/documents/' . $madeId . '/update-status','POST',['status'=>$next,'expected_status'=>$prior],$cookie);
        $check($changed['status']===200 && $changed['json']['data']['status']===$next,'valid lifecycle reaches ' . $next);
        $own=$client->call('documents/my-requests/' . $other,'GET',[],$residentCookie);
        $check(($own['json']['data']['requests'][0]['status']??null)===$next,'resident tracking sees committed ' . $next);
    }
    $snapshot=static function() use($pdo,$other,$madeId): array {
        return [$pdo->query('SELECT COUNT(*) FROM document_request_status_log WHERE document_request_id=' . $madeId)->fetchColumn(),
            $pdo->query('SELECT COUNT(*) FROM user_notifications WHERE user_id=' . $other)->fetchColumn(),
            $pdo->query('SELECT COUNT(*) FROM notification_logs WHERE user_id=' . $other)->fetchColumn(),
            $pdo->query('SELECT COUNT(*) FROM admin_action_audit_logs WHERE target_user_id=' . $other)->fetchColumn()];
    };
    $before=$snapshot();
    $replayed=$client->call('document/create','POST',$create,$residentCookie);
    $again=$client->call('admin/documents/' . $madeId . '/update-status','POST',['status'=>'released','expected_status'=>'ready_for_pickup','admin_notes'=>'Must not overwrite'],$cookie);
    $check(($replayed['json']['data']['request']['status']??null)==='released' && ($again['json']['data']['replayed']??false),'creation retry after completion and status retry return current persisted result');
    $check($snapshot()===$before && (int)$before[0]===5 && (int)$before[1]===5,'retries create no duplicate history, audit, inbox, email or SMS attempts');
    $check($client->call('admin/documents/' . $madeId . '/reject','POST',['expected_status'=>'released'],$cookie)['status']===422,'terminal released request cannot be rejected');
    $pdo->prepare('INSERT INTO document_types(name,is_active) VALUES (:name,0)')->execute(['name'=>$tag . ' inactive']); $types[]=(int)$pdo->lastInsertId();
    $listed=$client->call('documents/types','GET',[],$residentCookie);
    $inactiveType=end($types);
    $check(!in_array($inactiveType,array_map('intval',array_column($listed['json']['data']['document_types'],'id')),true),'document selection lists active types only');
    $check($client->call('document/create','POST',array_replace($create,['document_type_id'=>$inactiveType]),$residentCookie)['status']===422,'inactive document type rejected');
    $check($client->call('document/create','POST',array_replace($create,['document_type'=>'Barangay Business Clearance']),$residentCookie)['status']===422,'missing business clearance fields rejected');
    $check($client->call('document/create','POST',array_replace($create,['document_type'=>'Barangay Business Clearance','business_name'=>['invalid']]),$residentCookie)['status']===422,'malformed business fields rejected');
    $business=array_replace($create,['document_type'=>'Barangay Business Clearance','purpose_code'=>'new_business_registration','custom_purpose'=>null,'request_key'=>$tag . '-business-key','application_type'=>'new',
        'business_name'=>'OC11 Synthetic','business_location'=>'Synthetic location','owner_manager'=>'Synthetic owner','postal_address'=>'Synthetic address']);
    $madeBusiness=$client->call('documents/request','POST',$business,$residentCookie);
    $check($madeBusiness['status']===200,'resident creates business clearance through the compatible request route');
    $businessId=(int)$madeBusiness['json']['data']['request']['id']; $requests[]=$businessId;
    $check((int)$pdo->query('SELECT COUNT(*) FROM business_clearance_details WHERE document_request_id=' . $businessId)->fetchColumn()===1,'business request and required details persist together');
    $indigency=$client->call('document/create','POST',array_replace($create,['document_type'=>'Certificate of Indigency',
        'purpose_code'=>'medical_assistance','custom_purpose'=>null,'request_key'=>$tag.'-indigency-key']),$residentCookie);
    $check($indigency['status']===200 && ($indigency['json']['data']['request']['purpose']??null)==='Medical Assistance',
        'third canonical service accepts its current purpose code');
    $requests[]=(int)$indigency['json']['data']['request']['id'];
    $check($client->call('admin/documents/' . $businessId . '/approve','POST',['expected_status'=>'pending','admin_notes'=>['invalid']],$cookie)['status']===422,'malformed administrator notes rejected without mutation');
    $pdo->prepare("INSERT INTO residents(first_name,last_name,record_source,masterlist_status,verification_status) VALUES ('OC11','Synthetic','admin_entry','active','verified')")->execute();
    $walkResident=(int)$pdo->lastInsertId(); $residents[]=$walkResident;
    $walk=['resident_id'=>$walkResident,'document_type'=>'Barangay Certification','purpose_code'=>'other','custom_purpose'=>$tag . ' walk in','request_key'=>$tag . '-walk-key'];
    $created=$client->call('admin/document-request/create','POST',$walk,$cookie); $requests[]=(int)($created['json']['data']['request']['id']??0);
    $check($created['status']===200 && $created['json']['data']['request']['request_source']==='walk_in' && $created['json']['data']['request']['user_id']===null,'administrator can create a walk-in for an active unlinked resident');
    $repeat=$client->call('admin/document-request/create','POST',$walk,$cookie);
    $check(($repeat['json']['data']['replayed']??false),'walk-in network retry creates no duplicate');
    $pdo->prepare("INSERT INTO residents(user_id,first_name,last_name,record_source,masterlist_status,verification_status) VALUES (:user,'OC11','Linked synthetic','admin_entry','active','verified')")->execute(['user'=>$owner]);
    $linkedResident=(int)$pdo->lastInsertId(); $residents[]=$linkedResident;
    $linked=$client->call('admin/document-request/create','POST',array_replace($walk,['resident_id'=>$linkedResident,'request_key'=>$tag . '-linked-walk-key','user_id'=>$other]),$cookie);
    $linkedId=(int)($linked['json']['data']['request']['id']??0); $requests[]=$linkedId;
    $check($linked['status']===200 && (int)$linked['json']['data']['request']['user_id']===$owner,'walk-in linked ownership is resolved server-side despite forged user');
    $ownerList=$client->call('document/user/' . $owner,'GET',[],$client->session(['user_id'=>$owner]));
    $check(in_array($linkedId,array_map('intval',array_column($ownerList['json']['data']['requests'],'id')),true),'linked resident sees administrator-created walk-in request');
    $pdo->exec("UPDATE residents SET masterlist_status='inactive' WHERE id=$walkResident");
    $check($client->call('admin/document-request/create','POST',array_replace($walk,['request_key'=>$tag . '-inactive-key']),$cookie)['status']===422,'inactive resident cannot receive a new walk-in request');
    $concurrent=oc06User($pdo); $users[]=$concurrent;
    $payload=['user_id'=>$concurrent,'document_type'=>'Barangay Certification','purpose_code'=>'other','custom_purpose'=>$tag . ' simultaneous','request_key'=>$tag . '-simultaneous-key'];
    $pdo->beginTransaction(); $pdo->query('SELECT id FROM users WHERE id=' . $concurrent . ' FOR UPDATE')->fetchColumn();
    $first=$client->open('document/create','POST',$payload,$client->session(['user_id'=>$concurrent]));
    $second=$client->open('document/create','POST',$payload,$client->session(['user_id'=>$concurrent]));
    usleep(200000); if (!$pdo->commit() || $pdo->inTransaction()) throw new RuntimeException('Document race barrier commit unconfirmed.');
    $one=$client->finish($first); $two=$client->finish($second);
    $check($one['status']===200 && $two['status']===200 && $one['json']['data']['request']['id']===$two['json']['data']['request']['id'],'independent simultaneous resident sessions share one retry result');
    $check((int)$pdo->query('SELECT COUNT(*) FROM document_requests WHERE user_id=' . $concurrent)->fetchColumn()===1
        && (int)$pdo->query('SELECT COUNT(*) FROM user_notifications WHERE user_id=' . $concurrent)->fetchColumn()===1,'concurrent creation persists one request and one notification');
    $admin2=oc06User($pdo,'admin'); $users[]=$admin2;
    $raceId=$requests[0];
    $pdo->beginTransaction(); $pdo->query('SELECT id FROM document_requests WHERE id=' . $raceId . ' FOR UPDATE')->fetchColumn();
    $first=$client->open('admin/documents/' . $raceId . '/approve','POST',['expected_status'=>'pending'],$cookie);
    $second=$client->open('admin/documents/' . $raceId . '/reject','POST',['expected_status'=>'pending'],$client->session(['user_id'=>$admin2]));
    usleep(200000); if (!$pdo->commit() || $pdo->inTransaction()) throw new RuntimeException('Document race barrier commit unconfirmed.');
    $one=$client->finish($first); $two=$client->finish($second); $codes=[$one['status'],$two['status']]; sort($codes);
    $check($codes===[200,409],'concurrent administrators produce one decision and one stale conflict');
    $check((int)$pdo->query('SELECT COUNT(*) FROM document_request_status_log WHERE document_request_id=' . $raceId)->fetchColumn()===1,'concurrent administrator loser cannot duplicate status history');
    $legacyUser=oc06User($pdo); $users[]=$legacyUser;
    $legacyPayload=['user_id'=>$legacyUser,'document_type'=>'Barangay Certification','purpose_code'=>'other','custom_purpose'=>$tag . ' no key'];
    $pdo->beginTransaction(); $pdo->query('SELECT id FROM users WHERE id=' . $legacyUser . ' FOR UPDATE')->fetchColumn();
    $first=$client->open('document/create','POST',$legacyPayload,$client->session(['user_id'=>$legacyUser]));
    $second=$client->open('document/create','POST',$legacyPayload,$client->session(['user_id'=>$legacyUser]));
    usleep(200000); if (!$pdo->commit() || $pdo->inTransaction()) throw new RuntimeException('Document race barrier commit unconfirmed.');
    $one=$client->finish($first); $two=$client->finish($second); $codes=[$one['status'],$two['status']]; sort($codes);
    $check($codes===[200,409] && (int)$pdo->query('SELECT COUNT(*) FROM document_requests WHERE user_id=' . $legacyUser)->fetchColumn()===1,
        'simultaneous legacy submissions without keys obey the existing duplicate rule');
    $testCompleted=true;
} catch (Throwable $e) {
    $testFailure=$e; throw $e;
} finally {
    if (!$testCompleted) throw new RuntimeException('Document test incomplete; retain fixtures and reconcile using the private run receipt.',0,$testFailure);
    AcceptanceExecutionGate::requireLegacy('database');
    $client->assertQuiescent();
    if ($pdo->inTransaction() && !$pdo->rollBack()) throw new RuntimeException('Document rollback unconfirmed; retain fixtures.');
    foreach ($requests as $id) { $pdo->prepare('DELETE FROM document_requests WHERE id=:id')->execute(['id'=>$id]); }
    foreach ($residents as $id) { $pdo->prepare('DELETE FROM document_requests WHERE resident_id=:id')->execute(['id'=>$id]); $pdo->prepare('DELETE FROM residents WHERE id=:id')->execute(['id'=>$id]); }
    foreach ($types as $id) { $pdo->prepare('DELETE FROM document_types WHERE id=:id')->execute(['id'=>$id]); }
    foreach ($users as $id) {
        $pdo->prepare('DELETE FROM document_requests WHERE user_id=:id OR created_by=:actor')->execute(['id'=>$id,'actor'=>$id]);
        foreach (['notification_logs','user_notifications'] as $table) { $pdo->prepare('DELETE FROM ' . $table . ' WHERE user_id=:id')->execute(['id'=>$id]); }
        $pdo->prepare('DELETE FROM admin_action_audit_logs WHERE target_user_id=:id OR actor_user_id=:actor')->execute(['id'=>$id,'actor'=>$id]);
        $pdo->prepare('DELETE FROM users WHERE id=:id')->execute(['id'=>$id]);
    }
    $fixtures->cleanup();
    $client->cleanup();
}
echo "$checks document workflow checks passed.\n";
