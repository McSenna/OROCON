<?php
declare(strict_types=1);
// P1-04D PREPARED, NOT EXECUTED. No processes, PDO connections or real concurrency.
require_once __DIR__.'/support/AcceptanceSafetyModels.php';
$now=2000000000;
$make=static function(string $fault='') use (&$now): array {
    $context=acceptanceModelJournalContext();
    $binding=['run_id'=>$context['run_id'],'round'=>acceptanceModelHash('round'),'target_sha256'=>$context['target_sha256'],
        'approval_sha256'=>$context['approval_sha256'],'envelope_sha256'=>$context['envelope_sha256'],'source_revision'=>$context['source_revision'],
        'lock_reference'=>acceptanceModelHash('shared-lock'),'expires_at'=>$now+120,'participants'=>[]];
    foreach (['first','second'] as $participant) $binding['participants'][$participant]=[
        'connection_reference'=>acceptanceModelHash('connection-'.$participant),'process_reference'=>acceptanceModelHash('process-'.$participant),
        'command_sha256'=>acceptanceModelHash('command-'.$participant)];
    $store=new AcceptanceModelJournalStore(); $journal=new AcceptanceCleanupJournal($context,$store);
    $channel=new AcceptanceModelConcurrency($binding); $channel->fault=$fault;
    $clock=static function() use (&$now): int { return $now; };
    return [new AcceptanceConcurrencyCoordinator($binding,$now+30,$journal,$channel,$channel,$clock),$journal,$store,$channel,$binding,$clock];
};
[$coordinator,$journal,$store]=$make();
$coordinator->prepare(); $coordinator->awaitReady(); $coordinator->release(); $coordinator->drain(); $coordinator->assertQuiescent();
$journal->assertComplete(); AcceptanceCleanupJournal::recover(acceptanceModelJournalContext(),$store)->assertComplete();
foreach (['stale','duplicate','timeout','unwitnessed'] as $fault) {
    [$coordinator,$journal]=$make($fault); $coordinator->prepare();
    acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$coordinator->awaitReady()),'ready/hold refusal: '.$fault);
    acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$coordinator->release()),'failed barrier cannot release');
    acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$journal->assertComplete()),'pending children/locks retained');
}
[$coordinator,$journal]=$make('unknown'); $coordinator->prepare(); $coordinator->awaitReady(); $coordinator->release();
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$coordinator->drain()),'unknown terminal outcome refused');
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$coordinator->assertQuiescent()),'unknown child cannot authorize cleanup');
[$coordinator]=$make(); $coordinator->prepare(); $now+=30;
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$coordinator->awaitReady()),'deadline expires without sleeping');
[$coordinator,$journal,$store,$channel,$binding,$clock]=$make();
$binding['participants']['second']['connection_reference']=$binding['participants']['first']['connection_reference'];
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>new AcceptanceConcurrencyCoordinator($binding,$now+30,$journal,$channel,$channel,$clock)),'same connection cannot compete with itself');
[$coordinator,$journal,$store,$channel,$binding,$clock]=$make();
$blocked=new AcceptanceConcurrencyCoordinator($binding,$now+30,$journal,null,null,$clock);
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$blocked->prepare()),'missing native channel remains unavailable');
[$coordinator,$journal,$store,$channel]=$make(); $coordinator->prepare(); $coordinator->awaitReady(); $store->fault='lost_ack';
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$coordinator->release()) && $channel->releases===0,'release is not sent without durable intent acknowledgment');
[$unused,$journal,$store,$channel,$binding]=$make(); $clockFailed=false;
$faultClock=static function() use (&$clockFailed,&$now): int {
    if ($clockFailed) throw new RuntimeException('Model clock unavailable.');
    return $now;
};
$coordinator=new AcceptanceConcurrencyCoordinator($binding,$now+30,$journal,$channel,$channel,$faultClock);
$clockFailed=true;
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$coordinator->prepare()),'clock unavailability refuses coordination');
$clockFailed=false;
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$coordinator->prepare()),'clock uncertainty cannot silently recover');
echo "Acceptance deterministic coordination model checks passed.\n";
