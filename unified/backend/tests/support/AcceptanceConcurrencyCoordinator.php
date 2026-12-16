<?php
declare(strict_types=1);
require_once __DIR__.'/AcceptanceBarrier.php';
require_once __DIR__.'/AcceptanceCleanupJournal.php';

interface AcceptanceConcurrencyChannel
{
    /** Hold already planned agents; never implicitly launch an unjournaled child. */
    public function hold(array $binding,int $deadline): array;
    public function receive(int $deadline): array;
    public function release(array $binding,int $deadline): array;
    /** Bounded drain of every enrolled child; unknown exits/commits are failures. */
    public function drain(array $binding,int $deadline): array;
}

interface AcceptanceContentionWitness
{
    /** Authenticate actual connection/lock-wait or terminal/release evidence, not a started-process flag. */
    public function verify(array $message,array $binding,int $deadline): bool;
}

final class UnavailableAcceptanceConcurrency implements AcceptanceConcurrencyChannel,AcceptanceContentionWitness
{
    public function hold(array $binding,int $deadline): array { throw new RuntimeException('Authenticated hold channel unavailable.'); }
    public function receive(int $deadline): array { throw new RuntimeException('Verified contention channel unavailable.'); }
    public function release(array $binding,int $deadline): array { throw new RuntimeException('Authenticated release channel unavailable.'); }
    public function drain(array $binding,int $deadline): array { throw new RuntimeException('Bounded child-drain transport unavailable.'); }
    public function verify(array $message,array $binding,int $deadline): bool { throw new RuntimeException('Independent contention witness unavailable.'); }
}

/** Protocol adapter only. Contains no PDO, process launch, sleep, HTTP or file I/O. */
final class AcceptanceConcurrencyCoordinator
{
    private AcceptanceBarrier $barrier;
    private AcceptanceConcurrencyChannel $channel;
    private AcceptanceContentionWitness $witness;
    private Closure $clock;
    private int $lastTime;
    private bool $prepared=false,$ready=false,$released=false,$drained=false,$uncertain=false;
    private array $roles=[];

    public function __construct(private readonly array $binding,private readonly int $deadline,
        private readonly AcceptanceCleanupJournal $journal,?AcceptanceConcurrencyChannel $channel=null,
        ?AcceptanceContentionWitness $witness=null,?callable $clock=null)
    {
        $keys=['run_id','round','target_sha256','approval_sha256','envelope_sha256','source_revision','lock_reference','expires_at','participants'];
        if (array_diff($keys,array_keys($binding))!==[] || array_diff(array_keys($binding),$keys)!==[]
            || !is_int($binding['expires_at']) || $deadline>$binding['expires_at'] || !is_array($binding['participants'])
            || count($binding['participants'])<2 || count($binding['participants'])>16) throw new RuntimeException('Concurrency binding refused.');
        foreach (['run_id','round','target_sha256','approval_sha256','envelope_sha256','source_revision','lock_reference'] as $key) if (!AcceptanceExecutionGate::hashValue($binding[$key])) throw new RuntimeException('Concurrency identity missing.');
        if (!in_array($binding['target_sha256'],[
            AcceptanceExecutionGate::digest(AcceptanceExecutionGate::target('legacy-functional-v1')),
            AcceptanceExecutionGate::digest(AcceptanceExecutionGate::target('staging-http-v1')),
        ],true)) throw new RuntimeException('Concurrency target refused.');
        $context=$journal->checkpoint()['context'];
        foreach (['run_id','target_sha256','approval_sha256','envelope_sha256','source_revision'] as $key) {
            if ($context[$key]!==$binding[$key]) throw new RuntimeException('Foreign concurrency journal.');
        }
        $seen=[];
        foreach ($binding['participants'] as $participant=>$plan) {
            if (!is_string($participant) || !is_array($plan) || array_diff(array_keys($plan),['connection_reference','process_reference','command_sha256'])!==[]
                || array_diff(['connection_reference','process_reference','command_sha256'],array_keys($plan))!==[]) throw new RuntimeException('Participant plan refused.');
            foreach ($plan as $value) if (!AcceptanceExecutionGate::hashValue($value)) throw new RuntimeException('Participant binding missing.');
            if (isset($seen[$plan['connection_reference']])) throw new RuntimeException('Competing connections must be independent.');
            $seen[$plan['connection_reference']]=true;
        }
        $this->clock=$clock===null?(static fn(): int=>time()):Closure::fromCallable($clock);
        $now=($this->clock)(); if (!is_int($now)) throw new RuntimeException('Concurrency clock unavailable.');
        $this->lastTime=$now;
        $this->barrier=new AcceptanceBarrier($binding['run_id'],$binding['round'],array_keys($binding['participants']),$deadline,$now);
        $this->channel=$channel??new UnavailableAcceptanceConcurrency();
        $this->witness=$witness??new UnavailableAcceptanceConcurrency();
    }

    private function fail(): never
    { $this->uncertain=true; throw new RuntimeException('Concurrency outcome uncertain; retain children, locks and journal.'); }

    private function now(): int
    {
        try { $now=($this->clock)(); } catch (Throwable) { $this->fail(); }
        if ($this->uncertain || !is_int($now) || $now<$this->lastTime || $now>=$this->deadline) $this->fail();
        $this->lastTime=$now; return $now;
    }

    private function resource(string $prefix,string $participant): string
    { return $prefix.'_'.substr($this->binding['round'],0,16).'_'.$participant; }

    private function acknowledgment(array $ack): void
    {
        $this->now();
        if (($ack['binding_sha256']??null)!==AcceptanceExecutionGate::digest($this->binding)
            || ($ack['deadline']??null)!==$this->deadline || ($ack['acknowledged']??null)!==true
            || !AcceptanceExecutionGate::hashValue($ack['proof']??null)) $this->fail();
    }

    private function message(array $message,string $event,int $sequence): string
    {
        $this->now(); $participant=$message['participant']??null;
        if (!is_string($participant) || !isset($this->binding['participants'][$participant])) $this->fail();
        $plan=$this->binding['participants'][$participant];
        foreach (['run_id','round','target_sha256','lock_reference'] as $key) if (($message[$key]??null)!==$this->binding[$key]) $this->fail();
        foreach (['connection_reference','process_reference'] as $key) if (($message[$key]??null)!==$plan[$key]) $this->fail();
        if (($message['binding_sha256']??null)!==AcceptanceExecutionGate::digest($this->binding)
            || ($message['event']??null)!==$event || ($message['sequence']??null)!==$sequence
            || ($message['deadline']??null)!==$this->deadline || !in_array($message['role']??null,['holder','waiter'],true)
            || !AcceptanceExecutionGate::hashValue($message['proof']??null)
            || $this->witness->verify($message,$this->binding,$this->deadline)!==true) $this->fail();
        $this->now(); return $participant;
    }

    public function prepare(): void
    {
        try {
            $this->now(); if ($this->prepared) $this->fail();
            foreach ($this->binding['participants'] as $participant=>$plan) {
                $this->journal->intent($this->resource('child',$participant),'child',[
                    'participant'=>$participant,'process_reference'=>$plan['process_reference'],
                    'command_sha256'=>$plan['command_sha256'],'target_sha256'=>$this->binding['target_sha256']],$plan['command_sha256']);
                $this->journal->intent($this->resource('lock',$participant),'lock',[
                    'connection_reference'=>$plan['connection_reference'],'name'=>'acceptance:'.$this->binding['lock_reference']],$this->binding['lock_reference']);
            }
            $this->acknowledgment($this->channel->hold($this->binding,$this->deadline));
            $this->prepared=true;
        } catch (Throwable) { $this->fail(); }
    }

    public function awaitReady(): void
    {
        try {
            $this->now(); if (!$this->prepared || $this->ready) $this->fail();
            for ($i=0;$i<count($this->binding['participants']);++$i) {
                $message=$this->channel->receive($this->deadline); $participant=$this->message($message,'held_ready',1);
                if (isset($this->roles[$participant])) $this->fail();
                $this->roles[$participant]=$message['role']; $plan=$this->binding['participants'][$participant];
                $this->journal->observed($this->resource('child',$participant),'running',$plan['command_sha256'],$message['proof']);
                $this->journal->observed($this->resource('lock',$participant),$message['role']==='holder'?'held':'waiting',$this->binding['lock_reference'],$message['proof']);
                $this->barrier->ready($this->binding['run_id'],$this->binding['round'],$participant,$message['proof'],$this->now());
            }
            if (count(array_filter($this->roles,static fn(string $role): bool=>$role==='holder'))!==1
                || !in_array('waiter',$this->roles,true)) $this->fail();
            $this->ready=true;
        } catch (Throwable) { $this->fail(); }
    }

    public function release(): void
    {
        try {
            if (!$this->ready || $this->released) $this->fail();
            $this->barrier->release($this->now()); $hash=AcceptanceExecutionGate::digest($this->binding);
            $resource='release_'.substr($this->binding['round'],0,48);
            $this->journal->intent($resource,'operation',['operation_reference'=>$this->binding['round'],'source_sha256'=>$hash],$hash);
            $ack=$this->channel->release($this->binding,$this->deadline); $this->acknowledgment($ack);
            $this->journal->observed($resource,'committed',$hash,$ack['proof']); $this->released=true;
        } catch (Throwable) { $this->fail(); }
    }

    public function drain(): void
    {
        try {
            $this->now(); if (!$this->released || $this->drained) $this->fail();
            $messages=$this->channel->drain($this->binding,$this->deadline); $seen=[];
            if (!array_is_list($messages) || count($messages)!==count($this->binding['participants'])) $this->fail();
            foreach ($messages as $message) {
                if (!is_array($message)) $this->fail();
                $participant=$this->message($message,'drained',2);
                if (isset($seen[$participant]) || $message['role']!==$this->roles[$participant] || ($message['exit_code']??null)!==0
                    || ($message['outcome']??null)!=='completed' || ($message['locks_released']??null)!==true) $this->fail();
                $seen[$participant]=true; $plan=$this->binding['participants'][$participant];
                $this->journal->observed($this->resource('lock',$participant),'released',$this->binding['lock_reference'],$message['proof']);
                $this->journal->observed($this->resource('child',$participant),'drained',$plan['command_sha256'],$message['proof']);
                $this->barrier->complete($participant,'completed',$this->now());
            }
            $this->barrier->assertComplete($this->now()); $this->drained=true;
        } catch (Throwable) { $this->fail(); }
    }

    public function assertQuiescent(): void
    { $this->now(); if (!$this->drained) $this->fail(); }
}
