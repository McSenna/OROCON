<?php
declare(strict_types=1);
// P1-04D PREPARED, NOT EXECUTED. Transport below returns arrays, never PDO/SQL.
require_once __DIR__.'/support/AcceptanceSafetyModels.php';
$context=acceptanceModelContext(); $hash=acceptanceModelHash();
$descriptor=['version'=>1,'lane'=>'legacy-functional-v1','run_id'=>$context['run_id'],'approval_sha256'=>$context['approval_sha256'],
    'target_sha256'=>$context['target_sha256'],'observer_user'=>'oroconnect_func_observer',
    'observer_account'=>'oroconnect_func_observer@localhost','observer_authorization_sha256'=>acceptanceModelHash('separate-observer-approval')];
$receipt=AcceptanceFixtureReceipt::create($context,['users'=>[['id'=>123,'name'=>'Synthetic']]],[]);
final class AcceptanceObservationModel implements AcceptanceObservationTransport
{
    public string $fault='';
    public function __construct(private readonly array $descriptor) {}
    public function observe(array $request): array
    {
        if ($this->fault==='unavailable') throw new RuntimeException('Model observation unavailable.');
        $target=AcceptanceExecutionGate::target($this->descriptor['lane']);
        $identity=['host'=>$target['host'],'port'=>$target['port'],'database'=>$target['database'],'datadir'=>$target['datadir'],
            'account'=>$this->descriptor['observer_account'],'in_transaction'=>false,'session_read_only'=>true,'fresh_snapshot'=>true,
            'connection_reference'=>acceptanceModelHash('independent-observer'),
            'grants'=>['schema'=>$target['database'],'privileges'=>['SELECT'],'global'=>[],'other_schemas'=>[]]];
        $reply=['request_sha256'=>AcceptanceExecutionGate::digest($request),'run_id'=>$request['run_id'],'sequence'=>$request['sequence'],
            'baseline_sha256'=>$request['baseline_sha256'],'journal_head'=>$request['journal_head'],'identity'=>$identity,'receipt'=>$request['receipt'],
            'observation'=>['run_id'=>$request['run_id'],'receipt_sha256'=>AcceptanceExecutionGate::digest($request['receipt']),
                'proofs'=>array_fill_keys(['backlinks','baseline','files','children_quiesced'],acceptanceModelHash('observation'))]];
        if ($this->fault==='writer') $reply['identity']['connection_reference']=$request['writer_connections'][0];
        if ($this->fault==='permissions') $reply['identity']['grants']['privileges'][]='UPDATE';
        if ($this->fault==='transaction') $reply['identity']['in_transaction']=true;
        if ($this->fault==='target') $reply['identity']['port']='9999';
        if ($this->fault==='stale') $reply['request_sha256']=acceptanceModelHash('old-request');
        if ($this->fault==='changed') $reply['receipt']['rows']['users'][123]['sha256']=acceptanceModelHash('changed');
        return $reply;
    }
}
$writers=[acceptanceModelHash('writer')];
$observer=new AcceptanceIndependentObserver($descriptor);
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$observer->inspect($receipt,$hash,$hash,$writers)),'default observer has no connector or fallback');
$transport=new AcceptanceObservationModel($descriptor); $observer=new AcceptanceIndependentObserver($descriptor,$transport);
acceptanceModelCheck($observer->inspect($receipt,$hash,$hash,$writers)['receipt']===$receipt,'independent model receipt matches');
foreach (['writer','permissions','transaction','target','stale','changed','unavailable'] as $fault) {
    $transport=new AcceptanceObservationModel($descriptor); $transport->fault=$fault;
    $observer=new AcceptanceIndependentObserver($descriptor,$transport);
    acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$observer->inspect($receipt,$hash,$hash,$writers)),'observer fault refused: '.$fault);
    $transport->fault='';
    acceptanceModelCheck(acceptanceModelRefuses(static fn()=>$observer->inspect($receipt,$hash,$hash,$writers)),'uncertainty cannot silently recover');
}
$bad=$descriptor; $bad['observer_user']='oroconnect_func';
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>new AcceptanceIndependentObserver($bad)),'application account cannot act as observer');
$bad=$descriptor; $bad['dsn']='ordinary-application';
acceptanceModelCheck(acceptanceModelRefuses(static fn()=>new AcceptanceIndependentObserver($bad)),'observer accepts no inherited DSN/config fields');
echo "Acceptance independent observer model checks passed.\n";
