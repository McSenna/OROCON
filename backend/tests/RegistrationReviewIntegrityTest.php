<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalCgiClient.php';
require_once __DIR__ . '/../services/RegistrationSubmissionService.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';
require_once __DIR__ . '/support/GovernanceFixtureCleanup.php';
$pdo=oc05FunctionalDatabase(); $client=new FunctionalCgiClient('127.0.0.1'); $ids=[]; $residents=[]; $checks=0;
$cleanup=new GovernanceFixtureCleanup($pdo,$client->sessionDir.'/governance-cleanup.jsonl');$logs=[];
$testFailure=null;
$check=static function(bool $ok,string $label) use (&$checks): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    $checks++; echo 'PASS: ' . $label . PHP_EOL;
};
$fixture=static function(string $status) use($pdo,&$ids,&$residents,&$logs): array {
    $user=oc06User($pdo,'resident',$status); $ids[]=$user;
    $pdo->exec("INSERT INTO residents(first_name,last_name,record_source,masterlist_status,verification_status) VALUES ('OC07','Synthetic','admin_entry','active','pending')");
    $resident=(int)$pdo->lastInsertId(); $residents[]=$resident;
    $pdo->prepare("INSERT INTO face_verification_logs(user_id,verification_status,masterlist_match_status,matched_resident_id) VALUES (:user,'pending','possible_match',:resident)")->execute(['user'=>$user,'resident'=>$resident]);
    $log=(int)$pdo->lastInsertId();$logs[]=$log;
    RegistrationSubmissionService::create($pdo,$user,$log,['submitted_name'=>'OC07 Synthetic','first_name'=>'OC07','last_name'=>'Synthetic','email'=>'oc07-review@example.invalid','phone_number'=>'09000000000','address'=>'Synthetic approved address']);
    return ['user'=>$user,'resident'=>$resident,'log'=>$log];
};
try {
    $setup=$cleanup->setup(static function() use($pdo,$fixture,&$ids,&$residents,&$logs): array {
        $admin=oc06User($pdo,'admin');$ids[]=$admin;
        $fixtures=['suspended'=>$fixture('suspended'),'rejected'=>$fixture('rejected'),'superseded'=>$fixture('pending')];
        $pdo->exec("INSERT INTO face_verification_logs(user_id,verification_status) VALUES ({$fixtures['superseded']['user']},'pending')");
        $logs[]=(int)$pdo->lastInsertId();$fixtures['approved']=$fixture('pending');
        return ['ownership'=>['users'=>$ids,'admins'=>[$admin],'residents'=>$residents,'logs'=>$logs],'admin'=>$admin,'fixtures'=>$fixtures];
    });
    $admin=$setup['admin'];$cookie=$client->session(['user_id'=>$admin,'last_activity'=>time()]);
    $f=$setup['fixtures']['suspended'];$cleanup->startOperation();
    $response=$client->call('face/review/approve','POST',['verification_id'=>$f['log'],'review_notes'=>'Synthetic review'],$cookie);
    $check($response['status']===409,'manual approval cannot reinstate a suspended claimant through an old pending log');
    $cleanup->unchanged([$response]);
    $check($pdo->query('SELECT user_id FROM residents WHERE id=' . $f['resident'])->fetchColumn()===null,'suspended claimant approval leaves link unchanged');
    $f=$setup['fixtures']['rejected'];$cleanup->startOperation();
    $response=$client->call('face/review/approve','POST',['verification_id'=>$f['log']],$cookie);
    $check($response['status']===409,'rejected claimant requires an authorized new review process');$cleanup->unchanged([$response]);
    $f=$setup['fixtures']['superseded'];$cleanup->startOperation();
    $response=$client->call('face/review/approve','POST',['verification_id'=>$f['log']],$cookie);
    $check($response['status']===409,'superseded verification cannot approve or claim resident');$cleanup->unchanged([$response]);
    $f=$setup['fixtures']['approved'];$cleanup->startOperation();
    $result=$client->call('face/review/approve','POST',['verification_id'=>$f['log'],'review_notes'=>'Synthetic manual identity review'],$cookie);
    $check($result['status']===200 && ($result['json']['success']??false),'legitimate pending registration still approves through administrator review');
    $cleanup->approved('review',$result,$f,$admin);
    $row=$pdo->query('SELECT user_id,address,verification_status FROM residents WHERE id=' . $f['resident'])->fetch(PDO::FETCH_ASSOC);
    $check((int)$row['user_id']===$f['user'] && $row['address']==='Synthetic approved address' && $row['verification_status']==='verified','manual linking and snapshot enrichment commit together');
} catch (Throwable $e) {
    $testFailure=$e;$cleanup->failedAssertion();throw $e;
} finally {
    try { $cleanup->cleanup();if ($testFailure===null) $cleanup->removeCompletedJournal(); }
    finally { try { $client->cleanup(); } catch (Throwable $e) { if ($testFailure===null) throw $e; } }
}
echo "$checks registration review integrity checks passed.\n";
