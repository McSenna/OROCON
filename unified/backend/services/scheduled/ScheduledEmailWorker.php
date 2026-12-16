<?php
declare(strict_types=1);
require_once __DIR__.'/ScheduledEmailQueue.php';

/** One bounded pass, not a CLI entry point, timer, runtime grant or retry loop. */
final class ScheduledEmailWorker
{
    private Closure $monotonic;
    public function __construct(private ScheduledEmailQueue $queue,private ScheduledEmailTransport $transport,?Closure $monotonic=null)
    {
        $this->monotonic=$monotonic??static fn():float=>hrtime(true)/1e9;
    }
    /** Deadline is checked between handoffs; a future native unit must cap the whole process. */
    public function run(int $limit=5,float $seconds=30): array
    {
        if ($limit<1 || $limit>20 || !is_finite($seconds) || $seconds<=0 || $seconds>120) throw new InvalidArgumentException('Invalid worker bounds.');
        $began=($this->monotonic)();
        if (!is_finite($began)) throw new RuntimeException('Monotonic clock unavailable.');
        // Admission errors propagate before work; never infer an empty successful queue.
        $ids=$this->queue->due($limit);
        $report=['selected'=>count($ids),'attempted'=>0,'processed'=>0,'provider_calls'=>0,
            'outcomes'=>[],'stop_reason'=>null,'automatic_retry'=>false,'delivery_confirmed'=>false];
        foreach ($ids as $id) {
            $now=($this->monotonic)();
            if (!is_finite($now) || $now<$began || $now-$began>=$seconds) {
                $report['stop_reason']='BETWEEN_HANDOFF_DEADLINE';break;
            }
            ++$report['attempted'];
            try { $result=$this->queue->dispatch($id,$this->transport); }
            catch (Throwable) {
                // Completion can fail after SMTP; zero would falsely imply no send.
                $report['provider_calls_before_unconfirmed']=$report['provider_calls'];
                $report['provider_calls']=null;
                $report['stop_reason']='QUEUE_OPERATION_UNCONFIRMED';break;
            }
            ++$report['processed'];
            $report['provider_calls']+=(int)$result['provider_called'];
            $state=$result['dispatch_state'];
            $report['outcomes'][$state]=($report['outcomes'][$state]??0)+1;
        }
        return $report;
    }
}
