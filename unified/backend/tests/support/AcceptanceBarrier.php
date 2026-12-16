<?php
declare(strict_types=1);
require_once __DIR__.'/AcceptanceExecutionGate.php';

/** Pure protocol. A future reviewed transport must verify readiness at contention. */
final class AcceptanceBarrier
{
    private array $ready=[],$outcomes=[];
    private bool $released=false,$uncertain=false;
    private int $lastTime;

    public function __construct(private readonly string $runId,private readonly string $round,
        private readonly array $participants,private readonly int $deadline,int $now)
    {
        if (!AcceptanceExecutionGate::hashValue($runId) || !AcceptanceExecutionGate::hashValue($round)
            || !array_is_list($participants) || $participants===[] || count($participants)>16
            || $deadline<=$now || $deadline-$now>300) throw new RuntimeException('Barrier contract refused.');
        $seen=[];
        foreach ($participants as $participant) {
            if (!is_string($participant) || preg_match('/\A[a-z][a-z0-9_-]{0,31}\z/D',$participant)!==1 || isset($seen[$participant])) {
                throw new RuntimeException('Barrier participant refused.');
            }
            $seen[$participant]=true;
        }
        $this->lastTime=$now;
    }

    private function refuse(): never
    {
        $this->uncertain=true;
        throw new RuntimeException('Barrier outcome uncertain; retain evidence and stop.');
    }

    private function tick(int $now): void
    {
        if ($this->uncertain || $now<$this->lastTime || $now>=$this->deadline) $this->refuse();
        $this->lastTime=$now;
    }

    public function ready(string $runId,string $round,string $participant,string $verifiedProof,int $now): void
    {
        $this->tick($now);
        if ($runId!==$this->runId || $round!==$this->round || $this->released
            || !in_array($participant,$this->participants,true) || isset($this->ready[$participant])
            || !AcceptanceExecutionGate::hashValue($verifiedProof)) $this->refuse();
        $this->ready[$participant]=$verifiedProof;
    }

    public function release(int $now): array
    {
        $this->tick($now);
        if ($this->released || count($this->ready)!==count($this->participants)) $this->refuse();
        $this->released=true;
        return ['run_id'=>$this->runId,'round'=>$this->round,'ready'=>$this->ready];
    }

    public function complete(string $participant,string $outcome,int $now): void
    {
        $this->tick($now);
        if (!$this->released || !in_array($participant,$this->participants,true) || isset($this->outcomes[$participant])
            || $outcome!=='completed') $this->refuse();
        $this->outcomes[$participant]=$outcome;
    }

    public function assertComplete(int $now): void
    {
        $this->tick($now);
        if (!$this->released || count($this->outcomes)!==count($this->participants)) $this->refuse();
    }
}
