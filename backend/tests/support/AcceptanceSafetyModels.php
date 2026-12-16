<?php
declare(strict_types=1);
// Inert regression models only. Never a trusted runner, signer, store or observer.
require_once __DIR__.'/AcceptanceAuthorizationVerifier.php';
require_once __DIR__.'/AcceptanceCleanupJournal.php';
require_once __DIR__.'/AcceptanceIndependentObserver.php';
require_once __DIR__.'/AcceptanceConcurrencyCoordinator.php';
if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) throw new RuntimeException('Driver-free CLI model environment required.');

function acceptanceModelHash(string $value='model'): string { return hash('sha256',$value); }
function acceptanceModelContext(): array
{
    return ['run_id'=>acceptanceModelHash('run'),'approval_sha256'=>acceptanceModelHash('approval'),
        'target_sha256'=>AcceptanceExecutionGate::digest(AcceptanceExecutionGate::target('legacy-functional-v1')),
        'fixture_manifest_sha256'=>acceptanceModelHash('fixtures')];
}
function acceptanceModelCheck(bool $ok,string $label): void
{ if (!$ok) throw new RuntimeException('FAIL: '.$label); }
function acceptanceModelRefuses(callable $work): bool
{ try { $work(); return false; } catch (RuntimeException $e) { return true; } }
function acceptanceModelJournalContext(): array
{ return acceptanceModelContext()+['envelope_sha256'=>acceptanceModelHash('external-envelope'),'source_revision'=>acceptanceModelHash('full-source')]; }

final class AcceptanceModelJournalStore implements AcceptanceJournalStore
{
    public array $frames=[];
    public string $fault='';
    private array $anchor=[];
    public function append(array $frame,int $expectedSequence,string $expectedHead): array
    {
        $tail=$this->frames===[]?str_repeat('0',64):$this->frames[array_key_last($this->frames)]['sha256'];
        if (count($this->frames)!==$expectedSequence || $tail!==$expectedHead || $this->fault==='before') throw new RuntimeException('Model compare/append refused.');
        $this->frames[]=$frame;
        $this->anchor=['context_sha256'=>$frame['context_sha256'],'sequence'=>$frame['sequence'],'head_sha256'=>$frame['sha256']];
        if ($this->fault==='lost_ack') throw new RuntimeException('Model append acknowledgment lost.');
        return $this->anchor+['durable'=>$this->fault!=='nondurable','exclusive'=>true];
    }
    public function read(string $contextSha256): array
    {
        if ($this->fault==='unavailable') throw new RuntimeException('Model observer unavailable.');
        return ['frames'=>$this->frames,'anchor'=>$this->anchor,'anchor_proof'=>acceptanceModelHash('anchor')];
    }
}

final class AcceptanceModelAuthority implements AcceptanceAuthorityBoundary
{
    private array $seen=[];
    public function __construct(private readonly string $expectedDigest) {}
    public function authenticateAndConsume(array $envelope,string $digest,int $now): array
    {
        $run=$envelope['approval']['run_id'];
        if ($digest!==$this->expectedDigest || isset($this->seen[$run])) throw new RuntimeException('Model authority/replay refusal.');
        $this->seen[$run]=true;
        return ['envelope_sha256'=>$digest,'run_id'=>$run,'authority_reference'=>$envelope['authority_reference'],
            'consumed_once'=>true,'expires_at'=>$envelope['approval']['expires_at']];
    }
}

final class AcceptanceModelRuntime implements AcceptanceRuntimeWitness
{
    public string $fault='';
    public function inspect(array $envelope,int $now): array
    {
        if ($this->fault==='unavailable') throw new RuntimeException('Model runtime unavailable.');
        $approval=$envelope['approval'];
        $result=['target'=>$approval['target'],'source_manifest'=>$envelope['source_manifest'],'observer_sha256'=>$envelope['observer_sha256'],
            'evidence'=>['run_id'=>$approval['run_id'],'approval_sha256'=>AcceptanceExecutionGate::digest($approval),
                'verified_at'=>$now,'expires_at'=>$approval['expires_at'],
                'proofs'=>array_fill_keys(AcceptanceExecutionGate::proofNames(),acceptanceModelHash('proof'))]];
        if ($this->fault==='target') $result['target']['port']='9999';
        if ($this->fault==='source') $result['source_manifest']['backend/tests/AcceptanceHarnessContractTest.php']=acceptanceModelHash('changed');
        if ($this->fault==='evidence') unset($result['evidence']['proofs']['database_identity']);
        if ($this->fault==='evidence_run') $result['evidence']['run_id']=acceptanceModelHash('foreign-run');
        if ($this->fault==='scope') $result['observer_sha256']=acceptanceModelHash('foreign');
        return $result;
    }
}

function acceptanceModelEnvelope(int $now): array
{
    $source=array_fill_keys(AcceptanceAuthorizationVerifier::requiredSources(),acceptanceModelHash('reviewed-control-source'));
    $source['backend/tests/AcceptanceHarnessContractTest.php']=acceptanceModelHash('reviewed-source');
    return ['authority_reference'=>'inert-model-authority','statement'=>'INERT TEST DATA; NOT AN EXECUTION APPROVAL',
        'approval'=>['version'=>1,'execution_authorized'=>true,'approval_reference'=>'model-only','run_id'=>acceptanceModelHash('run'),
            'lane'=>'legacy-functional-v1','target'=>AcceptanceExecutionGate::target('legacy-functional-v1'),
            'not_before'=>$now-1,'expires_at'=>$now+60,'schema_sha256'=>acceptanceModelHash('schema'),
            'fixture_manifest_sha256'=>acceptanceModelHash('fixtures'),'capabilities'=>['database','cgi'],
            'tests'=>['AcceptanceHarnessContractTest.php'=>$source['backend/tests/AcceptanceHarnessContractTest.php']]],
        'source_manifest'=>$source,'source_revision'=>AcceptanceExecutionGate::digest($source),'observer_sha256'=>acceptanceModelHash('observer')];
}

final class AcceptanceModelConcurrency implements AcceptanceConcurrencyChannel,AcceptanceContentionWitness
{
    public int $received=0;
    public int $releases=0;
    public string $fault='';
    public function __construct(public readonly array $binding) {}
    private function ack(int $deadline): array
    { return ['binding_sha256'=>AcceptanceExecutionGate::digest($this->binding),'deadline'=>$deadline,'acknowledged'=>true,'proof'=>acceptanceModelHash('contention')]; }
    public function hold(array $binding,int $deadline): array { return $this->ack($deadline); }
    public function release(array $binding,int $deadline): array { ++$this->releases; return $this->ack($deadline); }
    private function message(string $participant,int $index,int $deadline): array
    {
        return ['binding_sha256'=>AcceptanceExecutionGate::digest($this->binding),
            'run_id'=>$this->binding['run_id'],'round'=>$this->binding['round'],'target_sha256'=>$this->binding['target_sha256'],
            'lock_reference'=>$this->binding['lock_reference'],'participant'=>$participant,
            'connection_reference'=>$this->binding['participants'][$participant]['connection_reference'],
            'process_reference'=>$this->binding['participants'][$participant]['process_reference'],
            'role'=>$index===0?'holder':'waiter','proof'=>acceptanceModelHash('contention'),'deadline'=>$deadline];
    }
    public function receive(int $deadline): array
    {
        if ($this->fault==='timeout') throw new RuntimeException('Model timeout.');
        $index=$this->fault==='duplicate'?0:$this->received;
        $participant=array_keys($this->binding['participants'])[$index]; ++$this->received;
        $message=$this->message($participant,$index,$deadline)+['event'=>'held_ready','sequence'=>1];
        if ($this->fault==='stale') $message['round']=acceptanceModelHash('old-round');
        return $message;
    }
    public function drain(array $binding,int $deadline): array
    {
        $messages=[];
        foreach (array_keys($binding['participants']) as $index=>$participant) {
            $messages[]=$this->message($participant,$index,$deadline)+['event'=>'drained','sequence'=>2,
                'exit_code'=>0,'outcome'=>$this->fault==='unknown'?'unknown':'completed','locks_released'=>true];
        }
        return $messages;
    }
    public function verify(array $message,array $binding,int $deadline): bool
    { return $this->fault!=='unwitnessed' && $message['proof']===acceptanceModelHash('contention'); }
}
