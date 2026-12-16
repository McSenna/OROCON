<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalDatabase.php';
require_once __DIR__ . '/../services/ResidentEnrichmentService.php';
require_once __DIR__ . '/../services/ResidentUpdateService.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';
require_once __DIR__ . '/support/FixtureDatabaseState.php';
class Oc06AuditFailurePdo extends PDO
{
    public bool $failAudit=false;
    public bool $failReviewAudit=false;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if ($this->failAudit && str_contains($query,'INSERT INTO admin_action_audit_logs')) { throw new RuntimeException('Injected governance audit outage.'); }
        if ($this->failReviewAudit && str_contains($query,'INSERT INTO verification_review_logs')) { throw new RuntimeException('Injected review audit outage.'); }
        return parent::prepare($query,$options);
    }
}
oc05FunctionalDatabase(); $config=oroconnect_func_load_config();
$pdo=new Oc06AuditFailurePdo('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',
    $config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$checks=0;
$check=static function(bool $ok,string $label) use (&$checks): void {
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    $checks++; echo 'PASS: ' . $label . PHP_EOL;
};
$rollback=FixtureRollbackGuard::begin($pdo);
try {
    $admin=oc06User($pdo,'admin');
    $f=oc06Proposal($pdo,$admin);
    $result=ResidentEnrichmentService::decideProposal($pdo,$admin,$f['history'],true,'Synthetic review');
    $check($result['outcome']==='applied','eligible active claimant and current link can apply');
    $check($pdo->query('SELECT address FROM residents WHERE id=' . $f['resident'])->fetchColumn()==='Synthetic proposed address','approved proposal updates exactly its official field');
    $check((int)$pdo->query("SELECT COUNT(*) FROM verification_review_logs WHERE verification_log_id={$f['log']} AND action='enrichment_approved'")->fetchColumn()===1,'approval preserves strict review audit');
    $again=false; try { ResidentEnrichmentService::decideProposal($pdo,$admin,$f['history'],true,'Repeat'); } catch (RuntimeException $e) { $again=true; }
    $check($again,'already resolved proposal cannot be approved again');
    $blank=oc06Proposal($pdo,$admin,'');
    $blankResult=ResidentEnrichmentService::decideProposal($pdo,$admin,$blank['history'],true,'Synthetic blank-field review');
    $check($blankResult['outcome']==='applied','unchanged empty-string official field remains eligible for enrichment');
    $scenarios=[
        'suspended claimant'=>static fn($f)=>$pdo->exec("UPDATE users SET verification_status='suspended' WHERE id={$f['user']}"),
        'rejected claimant'=>static fn($f)=>$pdo->exec("UPDATE users SET verification_status='rejected' WHERE id={$f['user']}"),
        'pending claimant'=>static fn($f)=>$pdo->exec("UPDATE users SET verification_status='pending' WHERE id={$f['user']}"),
        'released link'=>static fn($f)=>$pdo->exec("UPDATE residents SET user_id=NULL WHERE id={$f['resident']}"),
        'reassigned link'=>static function($f) use($pdo): void { $other=oc06User($pdo); $pdo->exec("UPDATE residents SET user_id=$other WHERE id={$f['resident']}"); },
        'unrelated resident field changed'=>static fn($f)=>$pdo->exec("UPDATE residents SET occupation='Changed synthetic occupation' WHERE id={$f['resident']}"),
        'inactive official record'=>static fn($f)=>$pdo->exec("UPDATE residents SET masterlist_status='inactive' WHERE id={$f['resident']}"),
        'verification owner changed'=>static function($f) use($pdo): void { $other=oc06User($pdo); $pdo->exec("UPDATE face_verification_logs SET user_id=$other WHERE id={$f['log']}"); },
        'newer verification'=>static fn($f)=>$pdo->exec("INSERT INTO face_verification_logs(user_id,verification_status) VALUES ({$f['user']},'pending')"),
        'proposal contents changed'=>static fn($f)=>$pdo->exec("UPDATE resident_field_history SET proposed_value='Tampered synthetic value' WHERE id={$f['history']}"),
        'legacy proposal missing context'=>static fn($f)=>$pdo->exec("DELETE FROM verification_review_logs WHERE verification_log_id={$f['log']} AND action='enrichment_context'"),
        'resident changed then restored'=>static function($f) use($pdo,$admin): void {
            $row=$pdo->query('SELECT * FROM residents WHERE id=' . $f['resident'])->fetch(PDO::FETCH_ASSOC);
            $changed=ResidentUpdateService::update($pdo,$admin,$f['resident'],['update_token'=>ResidentUpdateService::token($row),'occupation'=>'Temporary synthetic change'],'0');
            ResidentUpdateService::update($pdo,$admin,$f['resident'],['update_token'=>ResidentUpdateService::token($changed),'occupation'=>null],'0');
        },
    ];
    foreach ($scenarios as $label=>$alter) {
        $f=oc06Proposal($pdo,$admin); $alter($f);
        $result=ResidentEnrichmentService::decideProposal($pdo,$admin,$f['history'],true,'Synthetic stale review');
        $check($result['outcome']==='stale' && $pdo->query('SELECT address FROM residents WHERE id=' . $f['resident'])->fetchColumn()===null,$label . ' cannot apply enrichment');
        $check($pdo->query('SELECT status FROM resident_field_history WHERE id=' . $f['history'])->fetchColumn()==='superseded',$label . ' retains superseded provenance');
    }
    // A name-only dispute fixture is distinct from independently reviewed
    // positive application fixtures. Reinstatement cannot upgrade its log.
    $f=oc06Proposal($pdo,$admin,null,true);
    VerificationService::suspendAutoApproved($pdo,$admin,$f['user'],'Synthetic dispute');
    VerificationService::reinstateAutoApproved($pdo,$admin,$f['user'],'Synthetic resolution');
    $result=ResidentEnrichmentService::decideProposal($pdo,$admin,$f['history'],true,'Synthetic stale review');
    $check($result['outcome']==='stale' && $pdo->query('SELECT address FROM residents WHERE id='.$f['resident'])->fetchColumn()===null,'reinstated name-only account cannot apply enrichment');
    $check($pdo->query('SELECT status FROM resident_field_history WHERE id='.$f['history'])->fetchColumn()==='superseded','reinstated name-only account retains superseded provenance');
    $f=oc06Proposal($pdo,$admin); $pdo->exec("UPDATE resident_field_history SET status='superseded' WHERE id={$f['history']}");
    $blocked=false; try { ResidentEnrichmentService::decideProposal($pdo,$admin,$f['history'],true,'Synthetic review'); } catch (RuntimeException $e) { $blocked=true; }
    $check($blocked,'superseded proposal cannot be resolved again');
    $f=oc06Proposal($pdo,$admin);
    foreach ([$f['user'],PHP_INT_MAX] as $actor) {
        $blocked=false; try { ResidentEnrichmentService::decideProposal($pdo,$actor,$f['history'],true,'Unauthorized'); } catch (RuntimeException $e) { $blocked=true; }
        $check($blocked,'service revalidates administrator authorization inside transaction');
    }
    $pdo->exec('SAVEPOINT oc06_audit_failure'); $pdo->failAudit=true; $failed=false;
    try { ResidentEnrichmentService::decideProposal($pdo,$admin,$f['history'],true,'Synthetic audit failure'); } catch (RuntimeException $e) { $failed=true; }
    finally { $pdo->failAudit=false; $pdo->exec('ROLLBACK TO SAVEPOINT oc06_audit_failure'); }
    $check($failed,'governance audit failure aborts approval');
    $check($pdo->query('SELECT address FROM residents WHERE id=' . $f['resident'])->fetchColumn()===null
        && $pdo->query('SELECT status FROM resident_field_history WHERE id=' . $f['history'])->fetchColumn()==='pending','audit failure rollback preserves official value and unresolved proposal');
    $pdo->exec("UPDATE users SET verification_status='rejected' WHERE id={$f['user']}");
    $blocked=false;
    try { ResidentEnrichmentService::enrichFromSnapshot($pdo,$f['resident'],['gender'=>'Synthetic'],[
        'user_id'=>$f['user'],'verification_log_id'=>$f['log'],'admin_id'=>$admin,'approval_method'=>'manual','mode'=>'apply']); }
    catch (RuntimeException $e) { $blocked=true; }
    $check($blocked,'direct snapshot application also refuses ineligible claimant');
    $f=oc06Proposal($pdo,$admin); $blocked=false;
    try { ResidentEnrichmentService::enrichFromSnapshot($pdo,$f['resident'],['gender'=>'Synthetic'],[
        'user_id'=>$f['user'],'verification_log_id'=>$f['log'],'approval_method'=>'automatic','mode'=>'apply']); }
    catch (RuntimeException $e) { $blocked=true; }
    $check($blocked,'automatic enrichment cannot directly apply official fields');
    $f=oc06Proposal($pdo,$admin);
    $pdo->exec("UPDATE residents SET address='Synthetic newer official value' WHERE id={$f['resident']}");
    $pdo->exec('SAVEPOINT oc06_stale_audit'); $pdo->failReviewAudit=true; $failed=false;
    try { ResidentEnrichmentService::decideProposal($pdo,$admin,$f['history'],false,'Synthetic stale rejection'); }
    catch (RuntimeException $e) { $failed=true; }
    finally { $pdo->failReviewAudit=false; $pdo->exec('ROLLBACK TO SAVEPOINT oc06_stale_audit'); }
    $check($failed,'stale resolution also requires strict review audit persistence');
    $check($pdo->query('SELECT status FROM resident_field_history WHERE id=' . $f['history'])->fetchColumn()==='pending','stale review audit failure rolls back resolution');
    ResidentEnrichmentService::decideProposal($pdo,$admin,$f['history'],false,'Synthetic stale rejection');
    $check((int)$pdo->query("SELECT COUNT(*) FROM verification_review_logs WHERE verification_log_id={$f['log']} AND action='enrichment_superseded'")->fetchColumn()===1,'stale rejection retains verification review ledger');
} finally { $rollback->finish(); }
echo "$checks enrichment security checks passed; rollback and fixture absence confirmed.\n";
