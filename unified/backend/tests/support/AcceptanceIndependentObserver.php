<?php
declare(strict_types=1);
require_once __DIR__.'/AcceptanceFixtureReceipt.php';

interface AcceptanceObservationTransport
{
    /** Separate authenticated SELECT-only agent; no inherited PDO/config or writer transaction. */
    public function observe(array $request): array;
}

final class UnavailableAcceptanceObserver implements AcceptanceObservationTransport
{
    public function observe(array $request): array
    { throw new RuntimeException('Separately approved read-only observer unavailable.'); }
}

/** Validates independent evidence. It has no connector, credential or SQL interface. */
final class AcceptanceIndependentObserver
{
    private AcceptanceObservationTransport $transport;
    private array $target;
    private int $sequence=0;
    private bool $uncertain=false;

    public function __construct(private readonly array $descriptor,?AcceptanceObservationTransport $transport=null)
    {
        $keys=['version','lane','run_id','approval_sha256','target_sha256','observer_user','observer_account','observer_authorization_sha256'];
        if (array_diff($keys,array_keys($descriptor))!==[] || array_diff(array_keys($descriptor),$keys)!==[]
            || $descriptor['version']!==1 || !is_string($descriptor['lane'])) throw new RuntimeException('Observer scope refused.');
        $this->target=AcceptanceExecutionGate::target($descriptor['lane']);
        foreach (['run_id','approval_sha256','target_sha256','observer_authorization_sha256'] as $key) {
            if (!AcceptanceExecutionGate::hashValue($descriptor[$key])) throw new RuntimeException('Observer approval binding missing.');
        }
        $user=$descriptor['lane']==='legacy-functional-v1'?'oroconnect_func_observer':'oroconnect_acceptance_observer';
        if ($descriptor['observer_user']!==$user || !in_array($descriptor['observer_account'],[$user.'@localhost',$user.'@127.0.0.1'],true)
            || $descriptor['target_sha256']!==AcceptanceExecutionGate::digest($this->target)) throw new RuntimeException('Observer identity refused.');
        $this->transport=$transport??new UnavailableAcceptanceObserver();
    }

    public function inspect(array $receipt,string $baselineSha256,string $journalHead,array $writerConnections): array
    {
        if ($this->uncertain) throw new RuntimeException('Observer outcome uncertain; reconciliation required.');
        try {
            AcceptanceFixtureReceipt::validateReceipt($receipt);
            $context=$receipt['context'];
            if ($context['run_id']!==$this->descriptor['run_id'] || $context['approval_sha256']!==$this->descriptor['approval_sha256']
                || $context['target_sha256']!==$this->descriptor['target_sha256'] || !AcceptanceExecutionGate::hashValue($baselineSha256)
                || !AcceptanceExecutionGate::hashValue($journalHead) || !array_is_list($writerConnections) || $writerConnections===[]) {
                throw new RuntimeException('Observer request binding refused.');
            }
            $seen=[];
            foreach ($writerConnections as $connection) {
                if (!AcceptanceExecutionGate::hashValue($connection) || isset($seen[$connection])) throw new RuntimeException('Writer identity refused.');
                $seen[$connection]=true;
            }
            $request=['version'=>1,'sequence'=>++$this->sequence,'run_id'=>$context['run_id'],
                'observer_sha256'=>AcceptanceExecutionGate::digest($this->descriptor),'receipt'=>$receipt,
                'baseline_sha256'=>$baselineSha256,'journal_head'=>$journalHead,'writer_connections'=>$writerConnections];
            $reply=$this->transport->observe($request);
            $identity=$reply['identity']??null;
            if (($reply['request_sha256']??null)!==AcceptanceExecutionGate::digest($request)
                || ($reply['run_id']??null)!==$context['run_id'] || ($reply['sequence']??null)!==$this->sequence
                || ($reply['baseline_sha256']??null)!==$baselineSha256 || ($reply['journal_head']??null)!==$journalHead
                || !is_array($identity) || ($identity['host']??null)!==$this->target['host']
                || ($identity['port']??null)!==$this->target['port'] || ($identity['database']??null)!==$this->target['database']
                || ($identity['datadir']??null)!==$this->target['datadir'] || ($identity['account']??null)!==$this->descriptor['observer_account']
                || ($identity['in_transaction']??null)!==false || ($identity['session_read_only']??null)!==true
                || ($identity['fresh_snapshot']??null)!==true || !AcceptanceExecutionGate::hashValue($identity['connection_reference']??null)
                || isset($seen[$identity['connection_reference']]) || ($identity['grants']??null)!==[
                    'schema'=>$this->target['database'],'privileges'=>['SELECT'],'global'=>[],'other_schemas'=>[],
                ] || !is_array($reply['receipt']??null) || !is_array($reply['observation']??null)) {
                throw new RuntimeException('Independent persisted observation refused.');
            }
            AcceptanceFixtureReceipt::verify($receipt,$context,$reply['receipt'],$reply['observation']);
            return ['receipt'=>$reply['receipt'],'observation'=>$reply['observation']];
        } catch (Throwable) {
            $this->uncertain=true;
            throw new RuntimeException('Observer unavailable or inconsistent; retain evidence and stop.');
        }
    }
}
