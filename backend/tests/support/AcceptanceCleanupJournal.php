<?php
declare(strict_types=1);
require_once __DIR__.'/AcceptanceFixtureReceipt.php';

interface AcceptanceJournalStore
{
    /** Exclusive compare-and-append; flush/fsync + protected tail anchor BEFORE ack. */
    public function append(array $frame,int $expectedSequence,string $expectedHead): array;
    /** Authenticated complete frames and independently protected latest tail anchor. */
    public function read(string $contextSha256): array;
}

final class UnavailableAcceptanceJournalStore implements AcceptanceJournalStore
{
    public function append(array $frame,int $expectedSequence,string $expectedHead): array
    { throw new RuntimeException('Protected durable journal store unavailable.'); }
    public function read(string $contextSha256): array
    { throw new RuntimeException('Protected recovery anchor unavailable.'); }
}

/** Journal protocol only. No native files, SQL, deletion or process operations. */
final class AcceptanceCleanupJournal
{
    private int $sequence=0;
    private string $head;
    private bool $uncertain=false;
    private array $resources=[];
    private AcceptanceJournalStore $store;

    public function __construct(private readonly array $context,?AcceptanceJournalStore $store=null)
    {
        $base=['run_id','approval_sha256','target_sha256','fixture_manifest_sha256'];
        $keys=array_merge($base,['envelope_sha256','source_revision']);
        if (!self::exact($context,$keys) || !AcceptanceExecutionGate::hashValue($context['envelope_sha256'])
            || !AcceptanceExecutionGate::hashValue($context['source_revision'])) throw new RuntimeException('Journal authority/source binding missing.');
        AcceptanceFixtureReceipt::create(array_intersect_key($context,array_flip($base)),[],[]);
        if (!in_array($context['target_sha256'],[
            AcceptanceExecutionGate::digest(AcceptanceExecutionGate::target('legacy-functional-v1')),
            AcceptanceExecutionGate::digest(AcceptanceExecutionGate::target('staging-http-v1')),
        ],true)) throw new RuntimeException('Journal target refused.');
        $this->store=$store??new UnavailableAcceptanceJournalStore();
        $this->head=str_repeat('0',64);
    }

    private function refuse(): never
    {
        $this->uncertain=true;
        throw new RuntimeException('Journal outcome uncertain; retain evidence and reconcile independently.');
    }

    private static function exact(array $value,array $keys): bool
    { return array_diff($keys,array_keys($value))===[] && array_diff(array_keys($value),$keys)===[]; }

    private function identity(string $kind,array $identity): void
    {
        $keys=match ($kind) {
            'row'=>['table','id'], 'file','directory'=>['root_reference','relative_path'],
            'child'=>['participant','process_reference','command_sha256','target_sha256'],
            'lock'=>['connection_reference','name'], 'transaction'=>['connection_reference'],
            'operation'=>['operation_reference','source_sha256'], default=>[],
        };
        if ($keys===[] || !self::exact($identity,$keys)) $this->refuse();
        foreach ($identity as $key=>$value) {
            if (!is_string($value) || $value==='') $this->refuse();
            if (str_ends_with($key,'reference') || str_ends_with($key,'sha256')) {
                if (!AcceptanceExecutionGate::hashValue($value)) $this->refuse();
                if ($key==='target_sha256' && $value!==$this->context['target_sha256']) $this->refuse();
            } elseif ($key==='id') { FixtureDatabaseState::rowKey($value); }
            elseif ($key==='table') { if (preg_match('/\A[A-Za-z0-9_]+\z/D',$value)!==1) $this->refuse(); }
            elseif ($key==='relative_path') {
                if (preg_match('#\A(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*\z#D',$value)!==1) $this->refuse();
            } elseif (preg_match('/\A[A-Za-z0-9_:-]{1,128}\z/D',$value)!==1) $this->refuse();
        }
    }

    private function quiescent(): void
    {
        foreach ($this->resources as $resource) {
            if (in_array($resource['state'],['intent','running','waiting','held','active','cleanup_pending','uncertain'],true)) $this->refuse();
        }
    }

    private function apply(array $event): void
    {
        $id=$event['resource']??null; $op=$event['op']??null;
        if (!is_string($id) || preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/D',$id)!==1) $this->refuse();
        if ($op==='intent') {
            if (!self::exact($event,['op','resource','kind','identity','fingerprint']) || isset($this->resources[$id])
                || !is_string($event['kind']) || !is_array($event['identity']) || !AcceptanceExecutionGate::hashValue($event['fingerprint'])) $this->refuse();
            $this->identity($event['kind'],$event['identity']);
            $identityHash=AcceptanceExecutionGate::digest($event['identity']);
            foreach ($this->resources as $other) {
                if (($other['kind']===$event['kind'] && AcceptanceExecutionGate::digest($other['identity'])===$identityHash)
                    || (in_array($event['kind'],['file','directory'],true) && in_array($other['kind'],['file','directory'],true)
                        && strtolower($other['identity']['relative_path'])===strtolower($event['identity']['relative_path'])
                        && $other['identity']['root_reference']===$event['identity']['root_reference'])) $this->refuse();
            }
            $this->resources[$id]=['kind'=>$event['kind'],'identity'=>$event['identity'],'fingerprint'=>$event['fingerprint'],'state'=>'intent'];
            return;
        }
        if (!isset($this->resources[$id]) || !AcceptanceExecutionGate::hashValue($event['proof']??null)) $this->refuse();
        $resource=$this->resources[$id];
        if ($op==='observe') {
            if (!self::exact($event,['op','resource','outcome','fingerprint','proof']) || $event['fingerprint']!==$resource['fingerprint']) $this->refuse();
            $next=$event['outcome'];
            if ($next==='uncertain') { $this->resources[$id]['state']='uncertain'; $this->uncertain=true; return; }
            $allowed=match ($resource['kind']) {
                'row','file','directory'=>['intent'=>['owned','absent']],
                'child'=>['intent'=>['running','drained'],'running'=>['drained']],
                'lock'=>['intent'=>['waiting','held','released'],'waiting'=>['held','released'],'held'=>['released']],
                'transaction'=>['intent'=>['active','committed','rolled_back'],'active'=>['committed','rolled_back']],
                'operation'=>['intent'=>['committed','rolled_back']],
            };
            if (!is_string($next) || !in_array($next,$allowed[$resource['state']]??[],true)) $this->refuse();
            $this->resources[$id]['state']=$next; return;
        }
        if ($op==='cleanup_intent') {
            if (!self::exact($event,['op','resource','identity','fingerprint','proof'])
                || !in_array($resource['kind'],['row','file','directory'],true) || $resource['state']!=='owned'
                || !is_array($event['identity']) || AcceptanceExecutionGate::digest($event['identity'])!==AcceptanceExecutionGate::digest($resource['identity'])
                || $event['fingerprint']!==$resource['fingerprint']) $this->refuse();
            $this->quiescent(); $this->resources[$id]['state']='cleanup_pending'; return;
        }
        if ($op==='cleanup_complete' && self::exact($event,['op','resource','proof']) && $resource['state']==='cleanup_pending') {
            $this->resources[$id]['state']='absent'; return;
        }
        $this->refuse();
    }

    private function record(array $event): void
    {
        if ($this->uncertain) $this->refuse();
        try {
            $next=clone $this; $next->apply($event); // No local effect before durable ack.
            $frame=['version'=>1,'context_sha256'=>AcceptanceExecutionGate::digest($this->context),
                'sequence'=>$this->sequence+1,'previous_sha256'=>$this->head,'event'=>$event];
            $frame['sha256']=AcceptanceExecutionGate::digest($frame);
            $ack=$this->store->append($frame,$this->sequence,$this->head);
            if (($ack['durable']??null)!==true || ($ack['exclusive']??null)!==true
                || ($ack['context_sha256']??null)!==$frame['context_sha256'] || ($ack['sequence']??null)!==$frame['sequence']
                || ($ack['head_sha256']??null)!==$frame['sha256']) $this->refuse();
            $this->resources=$next->resources; $this->uncertain=$next->uncertain;
            $this->sequence=$frame['sequence']; $this->head=$frame['sha256'];
        } catch (Throwable) { $this->refuse(); }
    }

    public function intent(string $resource,string $kind,array $identity,string $fingerprint): void
    { $this->record(['op'=>'intent','resource'=>$resource,'kind'=>$kind,'identity'=>$identity,'fingerprint'=>$fingerprint]); }

    public function observed(string $resource,string $outcome,string $fingerprint,string $proof): void
    { $this->record(['op'=>'observe','resource'=>$resource,'outcome'=>$outcome,'fingerprint'=>$fingerprint,'proof'=>$proof]); }

    public function cleanupIntent(string $resource,array $identity,string $fingerprint,string $ownershipProof): void
    { $this->record(['op'=>'cleanup_intent','resource'=>$resource,'identity'=>$identity,'fingerprint'=>$fingerprint,'proof'=>$ownershipProof]); }

    public function cleanupComplete(string $resource,string $absenceProof): void
    { $this->record(['op'=>'cleanup_complete','resource'=>$resource,'proof'=>$absenceProof]); }

    public function checkpoint(): array
    { return ['context'=>$this->context,'sequence'=>$this->sequence,'head_sha256'=>$this->head,'uncertain'=>$this->uncertain]; }

    public function assertComplete(): void
    {
        if ($this->uncertain) $this->refuse();
        foreach ($this->resources as $resource) if (!in_array($resource['state'],['absent','drained','released','committed','rolled_back'],true)) $this->refuse();
    }

    /** Never automatically resume a recovered unfinished operation or deletion. */
    public static function recover(array $context,AcceptanceJournalStore $store): self
    {
        $journal=new self($context,$store);
        try {
            $snapshot=$store->read(AcceptanceExecutionGate::digest($context));
            if (!is_array($snapshot['frames']??null) || !array_is_list($snapshot['frames']) || !is_array($snapshot['anchor']??null)
                || !AcceptanceExecutionGate::hashValue($snapshot['anchor_proof']??null)) $journal->refuse();
            foreach ($snapshot['frames'] as $frame) {
                if ($journal->uncertain || !is_array($frame) || !self::exact($frame,['version','context_sha256','sequence','previous_sha256','event','sha256'])) $journal->refuse();
                $unsigned=$frame; unset($unsigned['sha256']);
                if ($frame['version']!==1 || $frame['context_sha256']!==AcceptanceExecutionGate::digest($context)
                    || $frame['sequence']!==$journal->sequence+1 || $frame['previous_sha256']!==$journal->head
                    || $frame['sha256']!==AcceptanceExecutionGate::digest($unsigned) || !is_array($frame['event'])) $journal->refuse();
                $journal->apply($frame['event']); $journal->sequence=$frame['sequence']; $journal->head=$frame['sha256'];
            }
            if (($snapshot['anchor']['context_sha256']??null)!==AcceptanceExecutionGate::digest($context)
                || ($snapshot['anchor']['sequence']??null)!==$journal->sequence
                || ($snapshot['anchor']['head_sha256']??null)!==$journal->head) $journal->refuse();
            foreach ($journal->resources as $resource) if (!in_array($resource['state'],['absent','drained','released','committed','rolled_back'],true)) $journal->uncertain=true;
            return $journal;
        } catch (Throwable) { $journal->refuse(); }
    }
}
