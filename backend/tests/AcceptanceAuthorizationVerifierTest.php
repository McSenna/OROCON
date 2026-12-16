<?php
declare(strict_types=1);
// P1-04D PREPARED, NOT EXECUTED. Model statements cannot authorize execution.
require_once __DIR__.'/support/AcceptanceSafetyModels.php';
$now=2000000000; $envelope=acceptanceModelEnvelope($now);
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>(new AcceptanceAuthorizationVerifier())->assess($envelope,$now)),'missing trusted boundary denies');
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>(new AcceptanceAuthorizationVerifier())->assess([],$now)),'missing envelope denied');
$authority=new AcceptanceModelAuthority(AcceptanceExecutionGate::digest($envelope));
$verifier=new AcceptanceAuthorizationVerifier($authority,new AcceptanceModelRuntime());
$assessment=$verifier->assess($envelope,$now);
acceptanceModelCheck($assessment['assessment']==='validated_data_only','assessment is data, never a capability');
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$verifier->assess($envelope,$now)),'consumed model statement cannot replay');
$altered=$envelope; $altered['statement'].=' altered';
$verifier=new AcceptanceAuthorizationVerifier(new AcceptanceModelAuthority(AcceptanceExecutionGate::digest($envelope)),new AcceptanceModelRuntime());
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$verifier->assess($altered,$now)),'altered envelope rejected by pinned model authority');
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$verifier->assess($envelope,$now+60)),'expired scope denied');
foreach (['target','source','evidence','evidence_run','scope','unavailable'] as $fault) {
    $runtime=new AcceptanceModelRuntime(); $runtime->fault=$fault;
    $verifier=new AcceptanceAuthorizationVerifier(new AcceptanceModelAuthority(AcceptanceExecutionGate::digest($envelope)),$runtime);
    acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$verifier->assess($envelope,$now)),'runtime fault denied: '.$fault);
    acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$verifier->assess($envelope,$now)),'failed assessment does not restore replay claim');
}
$source=$envelope['source_manifest']; $changed=$source; $changed['backend/tests/AcceptanceHarnessContractTest.php']=acceptanceModelHash('changed');
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>AcceptanceExecutionGate::assertSourceIntegrity($source,$changed,$envelope['source_revision'])),'actual pure source-mismatch branch denied');
$closure=$source; $closure['backend/controllers/DocumentController.php']=acceptanceModelHash('controller-source');
$closure['backend/composer.lock']=acceptanceModelHash('dependency-lock');
AcceptanceExecutionGate::assertSourceIntegrity($closure,$closure,AcceptanceExecutionGate::digest($closure));
acceptanceModelCheck(true,'manifest can bind application dependencies as well as control-plane anchors');
foreach (['backend/../outside.php','backend/.env','backend/tests/./alias.php','backend/tests//alias.php'] as $path) {
    $bad=$source; $bad[$path]=acceptanceModelHash('invalid-path');
    acceptanceModelCheck(acceptanceModelRefuses(static fn()=>AcceptanceExecutionGate::assertSourceIntegrity($bad,$bad,AcceptanceExecutionGate::digest($bad))),'unsafe source manifest path denied');
}
$alias=$source; $alias['backend/tests/support/acceptanceexecutiongate.php']=$source['backend/tests/support/AcceptanceExecutionGate.php'];
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>AcceptanceExecutionGate::assertSourceIntegrity($alias,$alias,AcceptanceExecutionGate::digest($alias))),'Windows source aliases denied');
$omitted=$envelope; unset($omitted['source_manifest']['backend/tests/support/AcceptanceExecutionGate.php']);
$omitted['source_revision']=AcceptanceExecutionGate::digest($omitted['source_manifest']);
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>(new AcceptanceAuthorizationVerifier())->assess($omitted,$now)),'omitted safety source anchor denied');
$badTarget=$envelope; $badTarget['approval']['target']['port']='9999';
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>(new AcceptanceAuthorizationVerifier())->assess($badTarget,$now)),'incorrect target scope denied before authority');
$badScope=$envelope; $badScope['approval']['capabilities']=['http'];
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>(new AcceptanceAuthorizationVerifier())->assess($badScope,$now)),'incorrect transport scope denied');
final class AcceptanceCachedPdoModel extends PDO
{
    public function __construct() {} // Constructor-free PDO; no DSN or driver.
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false
    { throw new LogicException('Cached connection must never be queried.'); }
}
$known=new AcceptanceCachedPdoModel(); $foreign=new AcceptanceCachedPdoModel();
AcceptanceExecutionGate::assertCachedConnection(['pdo'=>null],null);
AcceptanceExecutionGate::assertCachedConnection(['pdo'=>$known],$known);
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>AcceptanceExecutionGate::assertCachedConnection(['pdo'=>$foreign],$known)),'foreign cached PDO refused without query');
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>AcceptanceExecutionGate::assertCachedConnection([],null)),'unknown singleton layout refused');
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>AcceptanceExecutionGate::requireCapability('legacy-functional-v1','cgi')),'CGI capability denied without installed authority');
$called=false;
$untrusted=static function() use (&$called): array { $called=true; return []; };
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>AcceptanceExecutionGate::install([],$untrusted,$untrusted)) && !$called,'retired callback install refuses before invoking arbitrary code');
echo "Acceptance authorization/source/cache refusal model checks passed.\n";
