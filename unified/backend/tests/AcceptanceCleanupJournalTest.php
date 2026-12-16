<?php
declare(strict_types=1);
// P1-04D PREPARED, NOT EXECUTED. Only memory frames; no fixture files/rows.
require_once __DIR__.'/support/AcceptanceSafetyModels.php';
$context=acceptanceModelJournalContext(); $hash=acceptanceModelHash();
$identity=['table'=>'password_reset_otps','id'=>'00000000000000000000000000000001'];
$owned=static function() use ($context,$identity,$hash): array {
    $store=new AcceptanceModelJournalStore(); $journal=new AcceptanceCleanupJournal($context,$store);
    $journal->intent('row','row',$identity,$hash); $journal->observed('row','owned',$hash,$hash);
    return [$journal,$store];
};
$unavailable=new AcceptanceCleanupJournal($context);
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$unavailable->intent('row','row',$identity,$hash)),'default store refuses before any real I/O');
[$journal,$store]=$owned(); $foreign=$identity; $foreign['id']=str_repeat('1',32);
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$journal->cleanupIntent('row',$foreign,$hash,$hash)),'foreign string identity cannot be deleted');
[$journal,$store]=$owned();
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$journal->cleanupIntent('unowned',$identity,$hash,$hash)),'unowned resource refused');
[$journal,$store]=$owned();
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$journal->cleanupIntent('row',$identity,acceptanceModelHash('changed'),$hash)),'changed fingerprint refuses cleanup');
[$journal,$store]=$owned();
$journal->cleanupIntent('row',$identity,$hash,$hash);
$recovered=AcceptanceCleanupJournal::recover($context,$store);
acceptanceModelCheck($recovered->checkpoint()['uncertain'] && acceptanceModelRefuses(static fn()=>$recovered->cleanupComplete('row',$hash)),'interrupted deletion cannot be resumed or guessed absent');
[$journal,$store]=$owned(); $journal->cleanupIntent('row',$identity,$hash,$hash); $journal->cleanupComplete('row',$hash);
$journal->assertComplete(); AcceptanceCleanupJournal::recover($context,$store)->assertComplete();
$store->frames=array_slice($store->frames,0,-1);
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>AcceptanceCleanupJournal::recover($context,$store)),'protected anchor detects missing tail');
[$journal,$store]=$owned(); $store->frames[0]['event']['identity']['id']=str_repeat('2',32);
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>AcceptanceCleanupJournal::recover($context,$store)),'changed frame fails hash chain');
[$journal,$store]=$owned(); $foreignContext=$context; $foreignContext['run_id']=acceptanceModelHash('foreign-run');
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>AcceptanceCleanupJournal::recover($foreignContext,$store)),'foreign recovery context refused');
[$journal,$store]=$owned(); $foreignSource=$context; $foreignSource['source_revision']=acceptanceModelHash('foreign-source');
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>AcceptanceCleanupJournal::recover($foreignSource,$store)),'recovery cannot move to a different source revision');
foreach (['before','lost_ack','nondurable'] as $fault) {
    $store=new AcceptanceModelJournalStore(); $store->fault=$fault; $journal=new AcceptanceCleanupJournal($context,$store);
    acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$journal->intent('row','row',$identity,$hash)),'append fault blocks effects: '.$fault);
    $before=count($store->frames);
    acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$journal->intent('again','row',$identity,$hash)) && count($store->frames)===$before,'uncertain writer does not retry');
}
[$journal,$store]=$owned();
$journal->intent('transaction','transaction',['connection_reference'=>acceptanceModelHash('connection')],$hash);
$journal->observed('transaction','active',$hash,$hash);
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$journal->cleanupIntent('row',$identity,$hash,$hash)),'active transaction blocks cleanup');
[$journal,$store]=$owned();
$journal->intent('child','child',['participant'=>'first','process_reference'=>$hash,'command_sha256'=>$hash,'target_sha256'=>$context['target_sha256']],$hash);
$journal->observed('child','uncertain',$hash,$hash);
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$journal->cleanupIntent('row',$identity,$hash,$hash)),'unknown child blocks cleanup');
$store=new AcceptanceModelJournalStore(); $journal=new AcceptanceCleanupJournal($context,$store);
$file=['root_reference'=>$hash,'relative_path'=>'uploads/Fixture.png'];
$journal->intent('file','file',$file,$hash); $file['relative_path']='uploads/fixture.png';
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$journal->intent('directory','directory',$file,$hash)),'Windows cross-kind path alias refused');
echo "Acceptance journal ownership/recovery model checks passed.\n";
