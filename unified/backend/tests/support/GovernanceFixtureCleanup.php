<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/FixtureDatabaseState.php';
require_once __DIR__.'/../../synthetic/browser/RegistrationCleanupGuard.php';

/** Exact receipts for these two committed-fixture governance regressions only. */
final class GovernanceFixtureCleanup
{
    private const ORDER=['verification_review_logs','resident_field_history','verification_timelines','registration_submissions',
        'user_notifications','notification_logs','face_verification_logs','admin_action_audit_logs','residents','users'];
    private array $baseline,$current,$roots=[],$owned=[];
    private bool $pending=false,$uncertain=false,$complete=false;
    private string $journalHash;
    public function __construct(private PDO $pdo,private string $journal) {
        FixtureDatabaseState::identity($pdo);
        if ($pdo->inTransaction() || file_exists($journal) || is_link($journal)) FixtureDatabaseState::refuse();
        $guard=FixtureRollbackGuard::begin($pdo);
        $this->baseline=$this->current=$guard->before();$guard->finish();
        $h=fopen($journal,'x+b');if (!$h) FixtureDatabaseState::refuse();fclose($h);
        $this->journalHash=hash('sha256','');$this->persist('created');
    }
    public function setup(callable $create): mixed {
        if ($this->roots!==[] || $this->pending || $this->uncertain || $this->complete) FixtureDatabaseState::refuse();
        $guard=FixtureRollbackGuard::begin($this->pdo);$commitAttempted=false;
        try {
            FixtureDatabaseState::same($this->baseline,$guard->before());
            $result=$create();$roots=$result['ownership']??$result;
            foreach (['users','admins','residents','logs'] as $key) {
                if (!isset($roots[$key]) || !is_array($roots[$key]) || count(array_unique($roots[$key]))!==count($roots[$key])) FixtureDatabaseState::refuse();
                foreach ($roots[$key] as $id) if (!is_int($id) || $id<1) FixtureDatabaseState::refuse();
            }
            if (array_diff($roots['admins'],$roots['users'])!==[] || $roots['users']===[]) FixtureDatabaseState::refuse();
            $this->roots=$roots;
            $rows=FixtureDatabaseState::read($this->pdo,true);
            $this->validateSetup($rows);
            $this->current=$rows;$this->owned=$this->extraIds($rows);$this->persist('setup_receipt_before_commit');
            Phase7bCleanupGuard::assertBacklinks($this->pdo,$this->owned);
            $guard->assertOriginal();$commitAttempted=true;
            if (!$this->pdo->commit() || $this->pdo->inTransaction()) FixtureDatabaseState::refuse();
            FixtureDatabaseState::same($rows,FixtureDatabaseState::read($this->pdo));
            $this->persist('setup_committed');return $result;
        } catch (Throwable $e) {
            if ($commitAttempted) { $this->uncertain=true;$this->persist('setup_commit_uncertain'); }
            else {
                $guard->finish();$this->roots=[];$this->owned=[];$this->current=$this->baseline;$this->persist('setup_rolled_back');
            }
            throw new RuntimeException('Governance fixture setup failed; private receipt retained.');
        }
    }
    private function extraIds(array $rows): array {
        $out=[];foreach ($rows as $t=>$items) $out[$t]=array_map('intval',array_keys(array_diff_key($items,$this->baseline[$t]??[])));
        return $out;
    }
    private function originalsUnchanged(array $rows): void {
        if (array_keys($rows)!==array_keys($this->baseline)) FixtureDatabaseState::refuse();
        foreach ($this->baseline as $t=>$items) foreach ($items as $id=>$row)
            if (!isset($rows[$t][$id]) || $rows[$t][$id]!==$row) FixtureDatabaseState::refuse();
    }
    private function validateSetup(array $rows): void {
        $this->originalsUnchanged($rows);$extra=$this->extraIds($rows);
        foreach (['users'=>'users','residents'=>'residents','face_verification_logs'=>'logs'] as $t=>$k) {
            $actual=$extra[$t]??[];$expected=$this->roots[$k];sort($actual);sort($expected);
            if ($actual!==$expected) FixtureDatabaseState::refuse();
        }
        foreach ($rows as $t=>$items) foreach ($extra[$t] as $id) {
            $r=$items[$id];$ok=match($t) {
                'users'=>in_array($r['role']??'', ['resident','admin'],true)
                    && (in_array($id,$this->roots['admins'],true) === (($r['role']??'')==='admin'))
                    && preg_match('/^[a-z0-9-]+@example\.invalid$/D',(string)($r['email']??''))===1,
                'residents'=>($r['record_source']??'')==='admin_entry' && (($r['user_id']??null)===null || $this->residentUser((int)$r['user_id'])),
                'face_verification_logs'=>$this->residentUser((int)($r['user_id']??0))
                    && (($r['matched_resident_id']??null)===null || in_array((int)$r['matched_resident_id'],$this->roots['residents'],true)),
                'registration_submissions'=>$this->bound($r,$rows),
                'resident_field_history'=>$this->bound($r,$rows) && ($r['source']??'')==='registration_snapshot'
                    && ($r['approval_method']??'')==='manual' && in_array((int)($r['admin_id']??0),$this->roots['admins'],true)
                    && in_array((int)($r['resident_id']??0),$this->roots['residents'],true)
                    && (int)($rows['face_verification_logs'][(int)$r['verification_log_id']]['matched_resident_id']??0)===(int)$r['resident_id'],
                'verification_review_logs'=>$this->contextRow($r,$rows),
                default=>false,
            };
            if (!$ok) FixtureDatabaseState::refuse();
        }
    }
    private function residentUser(int $id): bool {
        return in_array($id,$this->roots['users'],true) && !in_array($id,$this->roots['admins'],true);
    }
    private function bound(array $r,array $rows): bool {
        $u=(int)($r['user_id']??0);$l=(int)($r['verification_log_id']??0);
        return $this->residentUser($u) && in_array($l,$this->roots['logs'],true)
            && (int)($rows['face_verification_logs'][$l]['user_id']??0)===$u;
    }
    private function contextRow(array $r,array $rows): bool {
        $b=json_decode((string)($r['notes']??''),true);$h=(int)($b['history_id']??0);
        return ($r['action']??'')==='enrichment_context' && in_array((int)($r['admin_id']??0),$this->roots['admins'],true)
            && ($b['version']??null)===1 && isset($rows['resident_field_history'][$h])
            && !isset($this->baseline['resident_field_history'][$h])
            && (int)$rows['resident_field_history'][$h]['verification_log_id']===(int)$r['verification_log_id']
            && preg_match('/^[a-f0-9]{64}$/D',(string)($b['state_hash']??''))===1
            && preg_match('/^[a-f0-9]{64}$/D',(string)($b['proposal_hash']??''))===1;
    }
    /** Call before dispatch; failure/unknown child outcome leaves this pending and prohibits cleanup. */
    public function startOperation(): void {
        if ($this->pending || $this->uncertain || $this->complete || $this->roots===[]) FixtureDatabaseState::refuse();
        FixtureDatabaseState::same($this->current,FixtureDatabaseState::read($this->pdo));
        $this->pending=true;$this->persist('operation_started');
    }
    public function unchanged(array $responses): void {
        if (!$this->pending || $responses===[]) FixtureDatabaseState::refuse();
        foreach ($responses as $r) if (!in_array($r['status']??0,[401,403,409],true) || ($r['json']['success']??null)!==false) FixtureDatabaseState::refuse();
        FixtureDatabaseState::same($this->current,FixtureDatabaseState::read($this->pdo));
        $this->pending=false;$this->persist('operation_denied_without_changes');
    }
    /** Receipt is allowed only for a confirmed success, exact source, actor and operation. */
    public function approved(string $kind,array $response,array $fixture,int $actor): void {
        if (!$this->pending || !in_array($kind,['enrichment','review'],true) || ($response['status']??0)!==200
            || ($response['json']['success']??null)!==true || !in_array($actor,$this->roots['admins'],true)) FixtureDatabaseState::refuse();
        $u=(int)$fixture['user'];$rid=(int)$fixture['resident'];$log=(int)$fixture['log'];
        if (!$this->residentUser($u) || !in_array($rid,$this->roots['residents'],true) || !in_array($log,$this->roots['logs'],true)
            || (int)($this->current['face_verification_logs'][$log]['user_id']??0)!==$u
            || (int)($this->current['face_verification_logs'][$log]['matched_resident_id']??0)!==$rid) FixtureDatabaseState::refuse();
        $data=$response['json']['data']??[];
        if ($kind==='review' && ((int)($data['verification_id']??0)!==$log || ($data['verification_status']??'')!=='manually_approved')) FixtureDatabaseState::refuse();
        if ($kind==='enrichment' && (($data['outcome']??'')!=='applied' || (int)($data['resident_id']??0)!==$rid || ($data['field_name']??'')!=='address')) FixtureDatabaseState::refuse();
        $guard=FixtureRollbackGuard::begin($this->pdo);
        try {
            $rows=$guard->before();$this->originalsUnchanged($rows);
            $actions=[];$reviews=[];$events=[];$notices=[];
            foreach ($rows as $t=>$items) {
                foreach ($this->current[$t] as $id=>$old) {
                    $r=$items[$id]??null;if ($r===$old) continue;
                    if ($r===null) FixtureDatabaseState::refuse();
                    $allowed=match($t) {
                        'users'=>$kind==='review' && (int)$id===$u?['verification_status','verification_updated_at','verification_notes','updated_at']:[],
                        'residents'=>(int)$id===$rid?($kind==='review'?['user_id','verification_status','address','contact_number','updated_at']:['address','updated_at']):[],
                        'face_verification_logs'=>$kind==='review' && (int)$id===$log?['verification_status','review_notes','reviewed_by','reviewed_at','approval_turnaround_minutes','failure_reason']:[],
                        'resident_field_history'=>$kind==='enrichment' && (int)$id===(int)($fixture['history']??0)?['status','applied','decided_by','decided_at','decision_reason']:[],
                        default=>[],
                    };
                    foreach (array_unique(array_merge(array_keys($old),array_keys($r))) as $c)
                        if (($old[$c]??null)!==($r[$c]??null) && !in_array($c,$allowed,true)) FixtureDatabaseState::refuse();
                }
                foreach (array_diff_key($items,$this->current[$t]) as $r) {
                    $ok=false;
                    if ($t==='admin_action_audit_logs') {
                        $m=json_decode((string)($r['metadata_json']??''),true);$a=$r['action_type']??'';
                        $ok=(int)($r['actor_user_id']??0)===$actor && (int)($r['target_user_id']??0)===$u
                            && in_array($a,$kind==='enrichment'?['resident_enrichment_applied']:['verification_review_approved','resident_masterlist_linked'],true)
                            && (int)($m[$kind==='enrichment'?'verification_log_id':'verification_id']??0)===$log
                            && ($a==='verification_review_approved' || (int)($m['resident_id']??0)===$rid)
                            && ($kind!=='enrichment' || ($m['field_name']??'')==='address');
                        $actions[]=$a;
                    } elseif ($t==='verification_review_logs') {
                        $a=$r['action']??'';$ok=(int)($r['verification_log_id']??0)===$log && (int)($r['admin_id']??0)===$actor
                            && in_array($a,$kind==='enrichment'?['enrichment_approved']:['approved','resident_masterlist_linked'],true);
                        $reviews[]=$a;
                    } elseif ($t==='verification_timelines') {
                        $a=$r['event_type']??'';$ok=(int)($r['verification_log_id']??0)===$log && (int)($r['user_id']??0)===$u
                            && in_array($a,$kind==='enrichment'?['enrichment_applied']:['verification_approved','resident_masterlist_linked'],true);
                        $events[]=$a;
                    } elseif ($kind==='review' && $t==='resident_field_history') {
                        $ok=$this->bound($r,$rows) && (int)$r['user_id']===$u && (int)$r['verification_log_id']===$log
                            && (int)$r['resident_id']===$rid && (int)($r['admin_id']??0)===$actor
                            && ($r['source']??'')==='registration_snapshot' && ($r['approval_method']??'')==='manual'
                            && ($r['status']??'')==='applied' && (int)($r['applied']??0)===1
                            && in_array($r['field_name']??'',['address','contact_number'],true);
                        $notices[]='field:'.($r['field_name']??'');
                    } elseif ($kind==='review' && $t==='user_notifications') {
                        $ok=(int)($r['user_id']??0)===$u && ($r['title']??'')==='Identity verification approved';$notices[]='notice';
                    } elseif ($kind==='review' && $t==='notification_logs') {
                        $type=$r['type']??'';$recipient=$r['recipient']??'';
                        $ok=(int)($r['user_id']??0)===$u && ($r['template_type']??'')==='verification_approved'
                            && ($r['retry_of_id']??null)===null && (int)($r['retry_count']??-1)===0
                            && (($type==='email' && $recipient===$rows['users'][$u]['email'])
                                || ($type==='sms' && in_array($recipient,['09000000000','+639000000000','639000000000'],true)));
                        $notices[]='delivery:'.$type;
                    }
                    if (!$ok) FixtureDatabaseState::refuse();
                }
            }
            $expected=$kind==='enrichment'?['resident_enrichment_applied']:['resident_masterlist_linked','verification_review_approved'];
            sort($actions);sort($expected);if ($actions!==$expected) FixtureDatabaseState::refuse();
            $expected=$kind==='enrichment'?['enrichment_approved']:['approved','resident_masterlist_linked'];sort($reviews);sort($expected);
            if ($reviews!==$expected) FixtureDatabaseState::refuse();
            $expected=$kind==='enrichment'?['enrichment_applied']:['resident_masterlist_linked','verification_approved'];sort($events);sort($expected);
            if ($events!==$expected || count($notices)!==count(array_unique($notices))) FixtureDatabaseState::refuse();
            if ($kind==='enrichment') {
                $h=$rows['resident_field_history'][(int)($fixture['history']??0)]??[];
                if (($h['status']??'')!=='applied' || (int)($h['applied']??0)!==1 || (int)($h['decided_by']??0)!==$actor
                    || ($h['field_name']??'')!=='address' || ($rows['residents'][$rid]['address']??null)!==($h['proposed_value']??null)) FixtureDatabaseState::refuse();
            } elseif (($rows['users'][$u]['verification_status']??'')!=='verified'
                || ($rows['residents'][$rid]['verification_status']??'')!=='verified' || (int)($rows['residents'][$rid]['user_id']??0)!==$u
                || ($rows['face_verification_logs'][$log]['verification_status']??'')!=='manually_approved'
                || (int)($rows['face_verification_logs'][$log]['reviewed_by']??0)!==$actor) FixtureDatabaseState::refuse();
            Phase7bCleanupGuard::assertBacklinks($this->pdo,$this->extraIds($rows));
            $guard->finish();$this->current=$rows;$this->owned=$this->extraIds($rows);$this->pending=false;$this->persist('operation_receipted');
        } catch (Throwable $e) {
            // Never adopt a partial/unknown outcome. Keep the prior receipt and pending state.
            try { $guard->finish(); } catch (Throwable $ignored) {}
            $this->uncertain=true;$this->persist('operation_receipt_refused');FixtureDatabaseState::refuse();
        }
    }
    public function cleanup(): void {
        if ($this->pending || $this->uncertain || $this->pdo->inTransaction()) FixtureDatabaseState::refuse();
        $this->verifyJournal();FixtureDatabaseState::identity($this->pdo);
        if ($this->complete || $this->roots===[]) {
            FixtureDatabaseState::same($this->baseline,FixtureDatabaseState::read($this->pdo));$this->complete=true;$this->persist('cleanup_complete');return;
        }
        $guard=FixtureRollbackGuard::begin($this->pdo);$commitAttempted=false;
        try {
            FixtureDatabaseState::same($this->current,$guard->before());
            Phase7bCleanupGuard::assertBacklinks($this->pdo,$this->owned);
            $this->persist('cleanup_validated');
            foreach (self::ORDER as $t) foreach ($this->owned[$t]??[] as $id) {
                $s=$this->pdo->prepare('DELETE FROM `'.$t.'` WHERE id=:id');
                if (!$s || !$s->execute(['id'=>$id]) || $s->rowCount()!==1) FixtureDatabaseState::refuse();
            }
            FixtureDatabaseState::same($this->baseline,FixtureDatabaseState::read($this->pdo,true));
            $guard->assertOriginal();$commitAttempted=true;
            if (!$this->pdo->commit() || $this->pdo->inTransaction()) FixtureDatabaseState::refuse();
            FixtureDatabaseState::same($this->baseline,FixtureDatabaseState::read($this->pdo));
            $this->complete=true;$this->persist('cleanup_complete');
        } catch (Throwable $e) {
            $this->uncertain=true;
            if (!$commitAttempted) { try { $guard->finish(); } catch (Throwable $ignored) {} }
            $this->persist('cleanup_refused');FixtureDatabaseState::refuse();
        }
    }
    public function removeCompletedJournal(): void {
        $this->verifyJournal();if (!$this->complete || !unlink($this->journal)) FixtureDatabaseState::refuse();
    }
    public function failedAssertion(): void { $this->persist('test_failed'); } // no raw exception/arguments
    private function verifyJournal(): void {
        if (is_link($this->journal) || !is_file($this->journal) || !hash_equals($this->journalHash,(string)hash_file('sha256',$this->journal))) FixtureDatabaseState::refuse();
    }
    private function persist(string $stage): void {
        $this->verifyJournal();$h=fopen($this->journal,'r+b');if (!$h) FixtureDatabaseState::refuse();
        try {
            if (!flock($h,LOCK_EX)) FixtureDatabaseState::refuse();$old=stream_get_contents($h);
            if ($old===false || !hash_equals($this->journalHash,hash('sha256',$old))) FixtureDatabaseState::refuse();
            $bytes=json_encode(['stage'=>$stage,'owned_ids'=>$this->owned,'roots'=>$this->roots,
                'row_hashes'=>FixtureDatabaseState::hashes($this->current),'pending'=>$this->pending,'uncertain'=>$this->uncertain],JSON_THROW_ON_ERROR)."\n";
            if (fseek($h,0,SEEK_END)!==0 || fwrite($h,$bytes)!==strlen($bytes) || !fflush($h)) FixtureDatabaseState::refuse();
            $this->journalHash=hash('sha256',$old.$bytes);
        } finally { fclose($h); }
    }
}
