<?php
declare(strict_types=1);
require_once __DIR__ . '/ResidentMatchingService.php';
require_once __DIR__ . '/VerificationService.php';

final class EnrichmentEligibilityException extends RuntimeException {}

/** Creation-state binding kept in existing immutable governance audit records. */
final class EnrichmentProposalContext
{
    public static function requireTransaction(PDO $pdo): void
    {
        if (!$pdo->inTransaction()) { throw new LogicException('Enrichment requires an active transaction.'); }
    }

    public static function authorizeAdministrator(PDO $pdo, int $adminId): void
    {
        self::requireTransaction($pdo);
        $s=$pdo->prepare('SELECT role,verification_status FROM users WHERE id=:id FOR UPDATE');
        $s->execute(['id'=>$adminId]); $actor=$s->fetch(PDO::FETCH_ASSOC);
        if (!$actor || $actor['role']!=='admin' || $actor['verification_status']==='suspended') {
            throw new EnrichmentEligibilityException('Active administrator authorization is required.');
        }
    }

    /**
     * Default is independent identity assurance, including when applying a
     * saved proposal. Only the server's automatic/propose creation operation
     * may use the name-only registration context; it grants no apply authority.
     * All paths lock and bind the same live account, link, log and revisions.
     */
    public static function fingerprint(PDO $pdo, int $userId, int $residentId, int $logId, array $creationContext = []): string
    {
        self::requireTransaction($pdo);
        $automaticProposal = $creationContext !== [];
        if ($automaticProposal && (($creationContext['approval_method'] ?? null) !== 'automatic'
            || ($creationContext['mode'] ?? null) !== 'propose'
            || ($creationContext['admin_id'] ?? null) !== null
            || ($creationContext['user_id'] ?? null) !== $userId
            || ($creationContext['verification_log_id'] ?? null) !== $logId)) {
            throw new EnrichmentEligibilityException('Invalid automatic registration proposal context.');
        }
        $s=$pdo->prepare('SELECT id,name,email,phone_number,role,verification_status,verification_updated_at,verification_notes,updated_at FROM users WHERE id=:id FOR UPDATE');
        $s->execute(['id'=>$userId]); $user=$s->fetch(PDO::FETCH_ASSOC);
        if (!$user || $user['role']!=='resident' || $user['verification_status']!=='verified') {
            throw new EnrichmentEligibilityException(($user['verification_status']??'')==='suspended'
                ? 'A suspended account cannot enrich official records.'
                : 'The claimant must be an eligible verified resident account.');
        }
        $s=$pdo->prepare('SELECT * FROM residents WHERE id=:id FOR UPDATE');
        $s->execute(['id'=>$residentId]); $resident=$s->fetch(PDO::FETCH_ASSOC);
        if (!$resident || (int)($resident['user_id']??0)!==$userId) {
            throw new EnrichmentEligibilityException('The resident is no longer linked to this account.');
        }
        $residentStatuses = $automaticProposal ? ['pending','verified'] : ['verified'];
        if (!ResidentMatchingService::isEligibleOfficialRecord($resident)
            || !in_array($resident['verification_status'] ?? null,$residentStatuses,true)) {
            throw new EnrichmentEligibilityException('The linked official resident is no longer eligible.');
        }
        $s=$pdo->prepare('SELECT id,user_id,verification_status,matched_resident_id,masterlist_match_status,reviewed_at,reviewed_by FROM face_verification_logs WHERE id=:id FOR UPDATE');
        $s->execute(['id'=>$logId]); $log=$s->fetch(PDO::FETCH_ASSOC);
        if (!$log || (int)($log['user_id']??0)!==$userId || (int)($log['matched_resident_id']??0)!==$residentId
            || !in_array($log['verification_status'], $automaticProposal ? ['auto_approved'] : ['verified','manually_approved'], true)) {
            throw new EnrichmentEligibilityException('The verification record no longer authorizes this claimant and link.');
        }
        if ($automaticProposal && (($log['masterlist_match_status'] ?? null) !== ResidentMatchingService::POSSIBLE_MATCH
            || !array_key_exists('reviewed_by',$log) || $log['reviewed_by'] !== null)) {
            throw new EnrichmentEligibilityException('Name-only proposals require an automatic registration masterlist approval.');
        }
        $s=$pdo->prepare('SELECT id FROM face_verification_logs WHERE user_id=:id ORDER BY id DESC LIMIT 1 FOR UPDATE');
        $s->execute(['id'=>$userId]);
        if ((int)$s->fetchColumn()!==$logId) { throw new EnrichmentEligibilityException('A newer verification record supersedes this proposal.'); }
        // Monotonic audit/history revisions detect governed changes even when
        // status or field values were subsequently restored in the same second.
        $s=$pdo->prepare("SELECT COALESCE(MAX(v.id),0) FROM verification_review_logs v JOIN face_verification_logs f ON f.id=v.verification_log_id WHERE f.user_id=:id AND v.action NOT LIKE 'enrichment_%'");
        $s->execute(['id'=>$userId]); $reviewRevision=$s->fetchColumn();
        $s=$pdo->prepare('SELECT COUNT(*) AS n,COALESCE(MAX(id),0) AS last_id FROM resident_field_history WHERE resident_id=:id AND applied=1');
        $s->execute(['id'=>$residentId]); $fieldRevision=$s->fetch(PDO::FETCH_ASSOC);
        return self::hash(['user'=>$user,'resident'=>$resident,'log'=>$log,'review_revision'=>$reviewRevision,'field_revision'=>$fieldRevision]);
    }

    public static function record(PDO $pdo, array $historyIds, ?int $adminId, array $creationContext = []): void
    {
        // Called after every field in the creation operation is final, so its
        // own immediate fill-if-blank updates cannot make new proposals stale.
        foreach ($historyIds as $id) {
            $s=$pdo->prepare('SELECT * FROM resident_field_history WHERE id=:id FOR UPDATE');
            $s->execute(['id'=>$id]); $proposal=$s->fetch(PDO::FETCH_ASSOC);
            if (!$proposal || ($creationContext !== [] && ($adminId !== null
                || $proposal['approval_method'] !== 'automatic' || $proposal['source'] !== 'registration_snapshot'
                || (int)$proposal['applied'] !== 0 || !in_array($proposal['status'],['pending','conflict'],true)))) {
                throw new EnrichmentEligibilityException('Invalid registration proposal binding.');
            }
            $state=self::fingerprint($pdo,(int)$proposal['user_id'],(int)$proposal['resident_id'],(int)$proposal['verification_log_id'],$creationContext);
            VerificationService::logReviewAuditStrict($pdo,(int)$proposal['verification_log_id'],$adminId,
                'enrichment_context',null,(string)$proposal['status'],json_encode([
                    'version'=>1,'history_id'=>(int)$id,'state_hash'=>$state,'proposal_hash'=>self::hash($proposal),
                ],JSON_THROW_ON_ERROR));
        }
    }

    public static function matches(PDO $pdo, array $proposal): bool
    {
        $s=$pdo->prepare("SELECT notes FROM verification_review_logs WHERE verification_log_id=:id AND action='enrichment_context' FOR UPDATE");
        $s->execute(['id'=>$proposal['verification_log_id']]); $bindings=[];
        foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $notes) {
            $binding=json_decode((string)$notes,true);
            if (is_array($binding) && ($binding['history_id']??null)===(int)$proposal['id']) { $bindings[]=$binding; }
        }
        if (count($bindings)!==1 || ($bindings[0]['version']??null)!==1
            || !is_string($bindings[0]['state_hash']??null) || !is_string($bindings[0]['proposal_hash']??null)) { return false; }
        // Never reuse creation-only authority for an approval. After independent
        // verification changes live state, the old binding is stale and needs
        // a fresh governed proposal, rather than silently adopting that state.
        try { $current=self::fingerprint($pdo,(int)$proposal['user_id'],(int)$proposal['resident_id'],(int)$proposal['verification_log_id']); }
        catch (EnrichmentEligibilityException $e) { return false; }
        return hash_equals($bindings[0]['state_hash'],$current) && hash_equals($bindings[0]['proposal_hash'],self::hash($proposal));
    }

    private static function hash(array $value): string
    {
        ksort($value);
        foreach ($value as &$item) { $item=is_array($item)?self::hash($item):($item===null?null:(string)$item); }
        unset($item);
        return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));
    }
}
