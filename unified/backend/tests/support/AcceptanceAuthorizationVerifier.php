<?php
declare(strict_types=1);
require_once __DIR__.'/AcceptanceExecutionGate.php';

/** Implement only outside test/application write authority after separate review. */
interface AcceptanceAuthorityBoundary
{
    /** Authenticate the ENTIRE envelope and atomically burn its run/digest once. */
    public function authenticateAndConsume(array $envelope,string $digest,int $now): array;
}

interface AcceptanceRuntimeWitness
{
    /** Independently authenticated current identity, complete source and isolation evidence. */
    public function inspect(array $envelope,int $now): array;
}

final class UnavailableAcceptanceAuthority implements AcceptanceAuthorityBoundary
{
    public function authenticateAndConsume(array $envelope,string $digest,int $now): array
    { throw new RuntimeException('Trusted authority and durable replay ledger unavailable.'); }
}

final class UnavailableAcceptanceRuntime implements AcceptanceRuntimeWitness
{
    public function inspect(array $envelope,int $now): array
    { throw new RuntimeException('Independent runtime identity evidence unavailable.'); }
}

/** Assesses existing external statements. Never generates or installs authorization. */
final class AcceptanceAuthorizationVerifier
{
    private AcceptanceAuthorityBoundary $authority;
    private AcceptanceRuntimeWitness $runtime;

    /** Minimum control-plane anchors; the authority must review the FULL dependency closure. */
    public static function requiredSources(): array
    {
        return ['backend/tests/support/AcceptanceExecutionGate.php','backend/tests/support/AcceptanceFixtureReceipt.php',
            'backend/tests/support/AcceptanceBarrier.php','backend/tests/support/AcceptanceAuthorizationVerifier.php',
            'backend/tests/support/AcceptanceCleanupJournal.php','backend/tests/support/AcceptanceIndependentObserver.php',
            'backend/tests/support/AcceptanceConcurrencyCoordinator.php','backend/tests/support/FunctionalDatabase.php',
            'backend/tests/support/FunctionalCgiClient.php','backend/tests/support/FixtureDatabaseState.php',
            'backend/tests/support/WorkflowFixtureSet.php','backend/staging/StagingBootstrap.php',
            'backend/staging/StagingPdoProvider.php','backend/config/database.php','backend/helpers/func_test_guard.php'];
    }

    public function __construct(?AcceptanceAuthorityBoundary $authority=null,?AcceptanceRuntimeWitness $runtime=null)
    {
        $this->authority=$authority??new UnavailableAcceptanceAuthority();
        $this->runtime=$runtime??new UnavailableAcceptanceRuntime();
    }

    public function assess(array $envelope,int $now): array
    {
        $keys=['authority_reference','statement','approval','source_manifest','source_revision','observer_sha256'];
        if (array_diff($keys,array_keys($envelope))!==[] || array_diff(array_keys($envelope),$keys)!==[]
            || !is_string($envelope['authority_reference']) || preg_match('/\A[A-Za-z0-9_.:-]{3,160}\z/D',$envelope['authority_reference'])!==1
            || !is_string($envelope['statement']) || $envelope['statement']==='' || strlen($envelope['statement'])>16384
            || !is_array($envelope['approval']) || !is_array($envelope['source_manifest'])
            || !AcceptanceExecutionGate::hashValue($envelope['source_revision'])
            || !AcceptanceExecutionGate::hashValue($envelope['observer_sha256'])) throw new RuntimeException('External authorization envelope refused.');
        $approval=AcceptanceExecutionGate::validate($envelope['approval'],$now);
        AcceptanceExecutionGate::assertSourceIntegrity($envelope['source_manifest'],$envelope['source_manifest'],$envelope['source_revision']);
        if (array_diff(self::requiredSources(),array_keys($envelope['source_manifest']))!==[]) throw new RuntimeException('Safety source manifest incomplete.');
        foreach ($approval['tests'] as $file=>$hash) {
            if (($envelope['source_manifest']['backend/tests/'.$file]??null)!==$hash) throw new RuntimeException('Test source not bound to full manifest.');
        }
        $digest=AcceptanceExecutionGate::digest($envelope);
        // A thrown/lost acknowledgment is never retried here. External consumption
        // must be atomic and durable across processes, restarts and failed assessment.
        $authority=$this->authority->authenticateAndConsume($envelope,$digest,$now);
        if (($authority['envelope_sha256']??null)!==$digest || ($authority['run_id']??null)!==$approval['run_id']
            || ($authority['authority_reference']??null)!==$envelope['authority_reference']
            || ($authority['consumed_once']??null)!==true || ($authority['expires_at']??null)!==$approval['expires_at']) {
            throw new RuntimeException('Authority, scope or replay acknowledgment refused.');
        }
        $runtime=$this->runtime->inspect($envelope,$now);
        if (!is_array($runtime['target']??null) || AcceptanceExecutionGate::digest($runtime['target'])!==AcceptanceExecutionGate::digest($approval['target'])
            || !is_array($runtime['source_manifest']??null) || !is_array($runtime['evidence']??null)
            || ($runtime['observer_sha256']??null)!==$envelope['observer_sha256']) throw new RuntimeException('Observed runtime identity refused.');
        AcceptanceExecutionGate::assertSourceIntegrity($envelope['source_manifest'],$runtime['source_manifest'],$envelope['source_revision']);
        AcceptanceExecutionGate::validateEvidence($approval,$runtime['evidence'],$now);
        return ['assessment'=>'validated_data_only','run_id'=>$approval['run_id'],'envelope_sha256'=>$digest,
            'approval_sha256'=>AcceptanceExecutionGate::digest($approval),'source_revision'=>$envelope['source_revision'],
            'observer_sha256'=>$envelope['observer_sha256'],'evidence'=>$runtime['evidence']];
    }
}
