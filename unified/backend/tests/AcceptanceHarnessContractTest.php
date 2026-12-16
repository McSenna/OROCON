<?php
declare(strict_types=1);

// PREPARED ONLY in P1-04B. No database, application bootstrap or subprocess.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__.'/support/AcceptanceExecutionGate.php';
require_once __DIR__.'/support/FixtureDatabaseState.php';
require_once __DIR__.'/support/AcceptanceFixtureReceipt.php';
require_once __DIR__.'/support/AcceptanceBarrier.php';
require_once __DIR__.'/../staging/StagingBootstrap.php'; // Class definitions only; never boot().

$checks=0;
$check=static function(bool $ok,string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
};
$refuses=static function(callable $work): bool {
    try { $work(); return false; } catch (RuntimeException|InvalidArgumentException $e) { return true; }
};
$now=2000000000;
$hash=str_repeat('a',64);
$approval=[
    'version'=>1,'execution_authorized'=>true,'approval_reference'=>'synthetic-contract-only',
    'run_id'=>str_repeat('b',64),'lane'=>'legacy-functional-v1',
    'target'=>AcceptanceExecutionGate::target('legacy-functional-v1'),
    'not_before'=>$now-1,'expires_at'=>$now+60,'schema_sha256'=>$hash,'fixture_manifest_sha256'=>$hash,
    'capabilities'=>['database','cgi'],'tests'=>['DocumentWorkflowAtomicityTest.php'=>$hash],
];
$check(AcceptanceExecutionGate::validate($approval,$now)===$approval,'explicit bounded legacy descriptor accepted as data only');
$check($refuses(static fn()=>AcceptanceExecutionGate::requireLegacy('database')),'no installed execution approval by default');
foreach (['3306','3317','9999'] as $port) {
    $bad=$approval; $bad['target']['port']=$port;
    $check($refuses(static fn()=>AcceptanceExecutionGate::validate($bad,$now)),'legacy target cannot be redirected');
}
foreach (['execution_authorized'=>false,'expires_at'=>$now,'not_before'=>$now+1,'schema_sha256'=>''] as $key=>$value) {
    $bad=$approval; $bad[$key]=$value;
    $check($refuses(static fn()=>AcceptanceExecutionGate::validate($bad,$now)),'invalid approval field refused: '.$key);
}
$staging=$approval; $staging['lane']='staging-http-v1'; $staging['target']=AcceptanceExecutionGate::target($staging['lane']);
$staging['capabilities']=['http'];
$check(AcceptanceExecutionGate::validate($staging,$now)===$staging,'staging lane describes Apache HTTP only');
$check($staging['target']['host']===StagingBootstrap::HOST && $staging['target']['port']===StagingBootstrap::PORT
    && $staging['target']['database']===StagingBootstrap::DATABASE && $staging['target']['datadir']===StagingBootstrap::DATA_DIR
    && $staging['target']['origin']===StagingBootstrap::API_ORIGIN && $staging['target']['runtime_sapi']==='apache2handler',
    'acceptance descriptor stays aligned with unchanged staging identity');
$staging['capabilities']=['cgi'];
$check($refuses(static fn()=>AcceptanceExecutionGate::validate($staging,$now)),'staging CGI capability refused');
$proofs=array_fill_keys(AcceptanceExecutionGate::proofNames(),$hash);
$evidence=['run_id'=>$approval['run_id'],'approval_sha256'=>AcceptanceExecutionGate::digest($approval),
    'verified_at'=>$now,'expires_at'=>$approval['expires_at'],'proofs'=>$proofs];
AcceptanceExecutionGate::validateEvidence($approval,$evidence,$now);
$check(true,'synthetic evidence structure binds exact approval and run');
unset($evidence['proofs']['delivery_egress']);
$check($refuses(static fn()=>AcceptanceExecutionGate::validateEvidence($approval,$evidence,$now)),'missing delivery isolation evidence refused');
$check(FixtureDatabaseState::rowKey('123')==='123','existing numeric fixture indexes preserved');
$challenge='00000000000000000000000000000001';
$check(FixtureDatabaseState::rowKey($challenge)==='string:'.$challenge,'leading-zero challenge key preserved');
$check(FixtureDatabaseState::rowKey(str_repeat('1',32))==='string:'.str_repeat('1',32),'all-digit string challenge not coerced');
$check(FixtureDatabaseState::rowKey(str_repeat('A',32))!==FixtureDatabaseState::rowKey(str_repeat('a',32)),'string key case preserved');
$check($refuses(static fn()=>FixtureDatabaseState::rowKey('../unsafe')),'unknown fixture key shape refused');
final class AcceptanceSnapshotStatement extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array
    {
        return $mode===PDO::FETCH_COLUMN?array_map(static fn(array $row)=>array_values($row)[0],$this->rows):$this->rows;
    }
}
final class AcceptanceSnapshotPdo extends PDO
{
    public function __construct(public array $tables) {} // Never calls a PDO driver.
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (str_contains($query,'information_schema.tables')) {
            return new AcceptanceSnapshotStatement(array_map(static fn(string $table)=>['table_name'=>$table],array_keys($this->tables)));
        }
        foreach ($this->tables as $table=>$rows) if ($query==='SELECT * FROM `'.$table.'` ORDER BY id') return new AcceptanceSnapshotStatement($rows);
        throw new RuntimeException('Unexpected snapshot model query.');
    }
}
$snapshotDb=new AcceptanceSnapshotPdo(['users'=>[['id'=>123,'name'=>'Synthetic']],
    'password_reset_otps'=>[['id'=>$challenge,'consumed_at'=>null],['id'=>str_repeat('1',32),'consumed_at'=>null]]]);
$snapshot=FixtureDatabaseState::read($snapshotDb);
$check(count($snapshot['password_reset_otps'])===2 && isset($snapshot['password_reset_otps']['string:'.$challenge]),
    'whole-database snapshots retain distinct string challenge keys');
FixtureDatabaseState::same($snapshot,FixtureDatabaseState::read($snapshotDb));
$snapshotDb->tables['password_reset_otps'][0]['consumed_at']='synthetic-change';
$check($refuses(static fn()=>FixtureDatabaseState::same($snapshot,FixtureDatabaseState::read($snapshotDb))),
    'whole-database comparison detects changed string-keyed rows');

$context=['run_id'=>$approval['run_id'],'approval_sha256'=>AcceptanceExecutionGate::digest($approval),
    'target_sha256'=>AcceptanceExecutionGate::digest($approval['target']),'fixture_manifest_sha256'=>$hash];
$rows=['password_reset_otps'=>[['id'=>$challenge,'consumed_at'=>null]],'users'=>[['id'=>123,'name'=>'Synthetic']]];
$receipt=AcceptanceFixtureReceipt::create($context,$rows,[]);
$observed=AcceptanceFixtureReceipt::create($context,$rows,[]);
$observation=['run_id'=>$context['run_id'],'receipt_sha256'=>AcceptanceExecutionGate::digest($receipt),
    'proofs'=>array_fill_keys(['backlinks','baseline','files','children_quiesced'],$hash)];
AcceptanceFixtureReceipt::verify($receipt,$context,$observed,$observation);
$check(true,'exact observer model verifies the receipt without deleting anything');
$rows['users'][0]['name']='Changed';
$changed=AcceptanceFixtureReceipt::create($context,$rows,[]);
$check($refuses(static fn()=>AcceptanceFixtureReceipt::verify($receipt,$context,$changed,$observation)),'changed owned row refuses cleanup');
$uncertain=AcceptanceFixtureReceipt::uncertain($receipt);
$check($refuses(static fn()=>AcceptanceFixtureReceipt::verify($uncertain,$context,$observed,$observation)),'uncertain receipt never authorizes cleanup');
$duplicate=['users'=>[['id'=>123],['id'=>123]]];
$check($refuses(static fn()=>AcceptanceFixtureReceipt::create($context,$duplicate,[])),'duplicate owned key refused');
$check($refuses(static fn()=>AcceptanceFixtureReceipt::create($context,[],['uploads/Fixture.png'=>$hash,'uploads/fixture.png'=>$hash])),
    'Windows case aliases cannot claim the same file twice');
$wrongContext=$context; $wrongContext['run_id']=str_repeat('e',64);
$check($refuses(static fn()=>AcceptanceFixtureReceipt::verify($receipt,$wrongContext,$observed,$observation)),'receipt cannot move to a different run');
$missingProof=$observation; unset($missingProof['proofs']['children_quiesced']);
$check($refuses(static fn()=>AcceptanceFixtureReceipt::verify($receipt,$context,$observed,$missingProof)),'unfinished child evidence blocks cleanup');
$malformed=$receipt; $malformed['rows']['users'][123]['id']='124';
$check($refuses(static fn()=>AcceptanceFixtureReceipt::verify($malformed,$context,$malformed,$observation)),'receipt key and row identifier must agree');

$round=str_repeat('c',64);
$barrier=new AcceptanceBarrier($approval['run_id'],$round,['first','second'],$now+10,$now);
$check($refuses(static fn()=>$barrier->release($now)),'release before every readiness proof refused');
$barrier=new AcceptanceBarrier($approval['run_id'],$round,['first','second'],$now+10,$now);
$barrier->ready($approval['run_id'],$round,'first',$hash,$now);
$barrier->ready($approval['run_id'],$round,'second',$hash,$now);
$barrier->release($now+1);
$barrier->complete('first','completed',$now+2); $barrier->complete('second','completed',$now+2);
$barrier->assertComplete($now+2); $check(true,'all verified participants released and completed');
$check($refuses(static fn()=>$barrier->complete('first','completed',$now+3)),'duplicate terminal outcome refused');
$late=new AcceptanceBarrier($approval['run_id'],$round,['first'],$now+1,$now);
$check($refuses(static fn()=>$late->ready($approval['run_id'],$round,'first',$hash,$now+1)),'deadline fails closed');
$stale=new AcceptanceBarrier($approval['run_id'],$round,['first'],$now+10,$now);
$check($refuses(static fn()=>$stale->ready($approval['run_id'],str_repeat('d',64),'first',$hash,$now)),'stale round refused');
$unknown=new AcceptanceBarrier($approval['run_id'],$round,['first'],$now+10,$now);
$unknown->ready($approval['run_id'],$round,'first',$hash,$now); $unknown->release($now);
$check($refuses(static fn()=>$unknown->complete('first','unknown',$now)),'unknown child outcome taints barrier');
$check($refuses(static fn()=>$unknown->assertComplete($now)),'tainted barrier cannot authorize cleanup');
$duplicateReady=new AcceptanceBarrier($approval['run_id'],$round,['first'],$now+10,$now);
$duplicateReady->ready($approval['run_id'],$round,'first',$hash,$now);
$check($refuses(static fn()=>$duplicateReady->ready($approval['run_id'],$round,'first',$hash,$now)),'duplicate readiness taints round');
$foreign=new AcceptanceBarrier($approval['run_id'],$round,['first'],$now+10,$now);
$check($refuses(static fn()=>$foreign->ready($approval['run_id'],$round,'outsider',$hash,$now)),'unknown participant refused');
$clock=new AcceptanceBarrier($approval['run_id'],$round,['first'],$now+10,$now);
$check($refuses(static fn()=>$clock->ready($approval['run_id'],$round,'first',$hash,$now-1)),'backwards clock fails closed');

// Inspect ordering only; never include or launch the legacy connector/CGI client.
$databaseSource=file_get_contents(__DIR__.'/support/FunctionalDatabase.php');
$databaseStart=strpos($databaseSource,'function oc05FunctionalDatabase()');
$databaseGate=strpos($databaseSource,"AcceptanceExecutionGate::requireLegacy('database');",$databaseStart);
$databaseBoot=strpos($databaseSource,'oroconnect_func_boot();',$databaseStart);
$check($databaseGate!==false && $databaseBoot!==false && $databaseGate<$databaseBoot,'approval gate precedes functional configuration/connection');
$check(str_contains($databaseSource,'AcceptanceExecutionGate::assertCachedConnection($statics,$verifiedConnection);'),
    'pure cached-connection guard is used before a query');
$cgiSource=file_get_contents(__DIR__.'/support/FunctionalCgiClient.php');
$openStart=strpos($cgiSource,'public function open(');
$cgiGate=strpos($cgiSource,"AcceptanceExecutionGate::requireLegacy('cgi');",$openStart);
$cgiLaunch=strpos($cgiSource,'proc_open(',$openStart);
$check($cgiGate!==false && $cgiLaunch!==false && $cgiGate<$cgiLaunch,'CGI launch requires explicit approval');
$check(str_contains($cgiSource,'public function assertQuiescent()') && str_contains($cgiSource,'$this->uncertainChildren=true;'),
    'CGI helper retains uncertain child state for cleanup refusal');

echo "$checks acceptance contract checks passed.\n";
