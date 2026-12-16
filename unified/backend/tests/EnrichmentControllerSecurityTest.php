<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalCgiClient.php';
require_once __DIR__ . '/../services/ResidentEnrichmentService.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';
require_once __DIR__ . '/support/GovernanceFixtureCleanup.php';
$pdo=oc05FunctionalDatabase(); $client=new FunctionalCgiClient('127.0.0.1'); $children=[]; $checks=0;
$cleanup=new GovernanceFixtureCleanup($pdo,$client->sessionDir.'/governance-cleanup.jsonl');
$testFailure=null;
$check=static function(bool $ok,string $label) use (&$checks): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    $checks++; echo 'PASS: ' . $label . PHP_EOL;
};
try {
    $setup=$cleanup->setup(static function() use($pdo): array {
        $admin=oc06User($pdo,'admin');$otherAdmin=oc06User($pdo,'admin');$f=oc06Proposal($pdo,$admin);
        return ['ownership'=>['users'=>[$admin,$otherAdmin,$f['user']],'admins'=>[$admin,$otherAdmin],
            'residents'=>[$f['resident']],'logs'=>[$f['log']]],'admin'=>$admin,'other_admin'=>$otherAdmin,'fixture'=>$f];
    });
    $admin=$setup['admin'];$otherAdmin=$setup['other_admin'];$f=$setup['fixture'];
    $adminCookie=$client->session(['user_id'=>$admin,'last_activity'=>time()]);
    $otherCookie=$client->session(['user_id'=>$otherAdmin,'last_activity'=>time()]);
    $residentCookie=$client->session(['user_id'=>$f['user']]);
    $payload=['history_id'=>$f['history'],'reason'=>'Synthetic security review'];
    $cleanup->startOperation();$response=$client->call('admin/enrichment/approve','POST',$payload);
    $check($response['status']===401,'anonymous enrichment approval denied');$cleanup->unchanged([$response]);
    $cleanup->startOperation();$response=$client->call('admin/enrichment/approve','POST',$payload,$residentCookie);
    $check($response['status']===403,'resident cannot approve enrichment');$cleanup->unchanged([$response]);
    $cleanup->startOperation();$response=$client->call('admin/enrichment/reject','POST',$payload,$residentCookie);
    $check($response['status']===403,'resident cannot resolve another governance proposal');$cleanup->unchanged([$response]);
    $cleanup->startOperation();
    $children[]=['request'=>$client->open('admin/enrichment/approve','POST',$payload,$adminCookie),'actor'=>$admin];
    $children[]=['request'=>$client->open('admin/enrichment/approve','POST',$payload,$otherCookie),'actor'=>$otherAdmin];
    $statuses=[];$success=null;$winner=0;
    while ($children) {
        $child=array_shift($children);$response=$client->finish($child['request']);$statuses[]=$response['status'];
        if ($response['status']===200) { $success=$response;$winner=$child['actor']; }
        elseif ($response['status']!==409 || ($response['json']['success']??null)!==false) FixtureDatabaseState::refuse();
    }
    sort($statuses);
    $check($statuses===[200,409],'two administrators concurrently approve exactly once');
    $cleanup->approved('enrichment',$success??[],$f,$winner);
    $check((int)$pdo->query("SELECT COUNT(*) FROM admin_action_audit_logs WHERE target_user_id={$f['user']} AND action_type='resident_enrichment_applied'")->fetchColumn()===1,'concurrent approval records exactly one governance decision');
    $row=$pdo->query('SELECT proposed_value,applied,status,source,previous_value FROM resident_field_history WHERE id=' . $f['history'])->fetch(PDO::FETCH_ASSOC);
    $check($row['status']==='applied' && (int)$row['applied']===1 && $row['source']==='registration_snapshot' && $row['previous_value']===null,'concurrency preserves field provenance and original conflict value');
} catch (Throwable $e) {
    $testFailure=$e;$cleanup->failedAssertion();throw $e;
} finally {
    $drainFailed=false;
    foreach ($children as $child) { try { $client->finish($child['request']); } catch (Throwable $e) { $drainFailed=true; } }
    try {
        if ($drainFailed) FixtureDatabaseState::refuse();
        $cleanup->cleanup();if ($testFailure===null) $cleanup->removeCompletedJournal();
    } finally {
        try { $client->cleanup(); } catch (Throwable $e) { if ($testFailure===null) throw $e; }
    }
}
echo "$checks enrichment controller checks passed.\n";
