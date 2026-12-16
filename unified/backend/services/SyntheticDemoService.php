<?php
declare(strict_types=1);
require_once __DIR__.'/DemoAccountPolicy.php';
require_once __DIR__.'/DocumentRequestCatalog.php';
require_once __DIR__.'/VerificationService.php';
require_once __DIR__.'/RegistrationNameInput.php';
require_once __DIR__.'/SyntheticDemoProvenance.php';

/** Explicit CLI-only provisioning; API exposes reads only. No mail, files, real bookings or ID evidence. */
final class SyntheticDemoService
{
    public const SIZE = 357;
    private static function sql(PDO $pdo, string $sql, array $args = []): PDOStatement
    {
        $s = $pdo->prepare($sql);
        if (!$s || !$s->execute($args)) throw new RuntimeException('Demo persistence unavailable.');
        return $s;
    }
    private static function admin(PDO $pdo, int $actor): void
    {
        $s = self::sql($pdo, "SELECT id FROM users WHERE id=? AND role='admin' AND verification_status<>'suspended'", [$actor]);
        if (!$s->fetchColumn()) throw new RuntimeException('Authenticated administrator required.');
    }
    private static function schema(PDO $pdo): void
    {
        if ((int)$pdo->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION || (bool)$pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES)) throw new RuntimeException('Native exception-based PDO required.');
        $tables=$pdo->query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()")->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach (['users','residents','admin_action_audit_logs','synthetic_demo_batches','synthetic_demo_accounts','synthetic_demo_operations','synthetic_demo_events'] as $table) {
            if (($tables[$table]??null)!=='InnoDB') throw new RuntimeException('Required transactional schema unavailable.');
        }
        foreach (['residents'=>'user_id','users'=>'email'] as $table=>$column) {
            $indexes=$pdo->query('SHOW INDEX FROM '.$table)->fetchAll(PDO::FETCH_ASSOC);$keys=[];
            foreach ($indexes as $index) if ((int)$index['Non_unique']===0) $keys[$index['Key_name']][]=$index['Column_name'];
            if (!in_array([$column],$keys,true)) throw new RuntimeException('Required unique ownership constraint unavailable.');
        }
        $columns=$pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='synthetic_demo_batches'")->fetchAll(PDO::FETCH_COLUMN);
        foreach (['relationship_mode','provenance_sha256','provenance_target'] as $column) if (!in_array($column,$columns,true)) throw new RuntimeException('Isolated demo migration required.');
    }
    private static function masterlistCount(PDO $pdo): int
    {
        return (int)$pdo->query("SELECT COUNT(*) FROM residents WHERE record_source IN ('admin_entry','existing_system')")->fetchColumn();
    }
    private static function eligible(PDO $pdo, bool $lock, SyntheticDemoProvenance $provenance): array
    {
        $chosen=[];
        foreach (array_chunk($provenance->ids(),357) as $ids) {
        // Exact four-field ambiguity remains ineligible, including already-linked aliases.
        $page=self::sql($pdo, "SELECT r.* FROM residents r WHERE r.user_id IS NULL AND r.id IN (".implode(',',array_fill(0,count($ids),'?')).")
          AND r.record_source IN ('admin_entry','existing_system') AND r.masterlist_status='active'
          AND NOT EXISTS (SELECT 1 FROM synthetic_demo_accounts demo WHERE demo.resident_id=r.id)
          AND r.first_name IS NOT NULL AND TRIM(r.first_name)<>'' AND r.last_name IS NOT NULL AND TRIM(r.last_name)<>''
          AND NOT EXISTS (SELECT 1 FROM residents other WHERE other.id<>r.id
            AND other.record_source IN ('admin_entry','existing_system')
            AND BINARY other.first_name=BINARY r.first_name AND BINARY other.last_name=BINARY r.last_name
            AND BINARY COALESCE(other.middle_name,'')=BINARY COALESCE(r.middle_name,'')
            AND BINARY COALESCE(other.suffix,'')=BINARY COALESCE(r.suffix,''))
          ORDER BY r.id".($lock ? ' FOR UPDATE' : ''),$ids)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($page as $row) {
            $provenance->assertResident($row);
            [, $errors]=RegistrationNameInput::validate($row);
            if ($errors===[]) $chosen[]=$row;
            if (count($chosen)===self::SIZE) return $chosen;
        }
        }
        return $chosen;
    }
    private static function selection(string $batch, array $rows, SyntheticDemoProvenance $provenance): string
    {
        return hash('sha256', json_encode([$batch,$provenance->digest,$provenance->target, array_map(static fn($r) => [(int)$r['id'], DemoAccountPolicy::fingerprint($r)], $rows)], JSON_THROW_ON_ERROR));
    }
    private static function userHash(array $user): string
    {
        ksort($user);
        return hash('sha256', json_encode($user, JSON_THROW_ON_ERROR));
    }
    private static function activityHash(PDO $pdo, string $batch, int $resident): string
    {
        $operations=self::sql($pdo,'SELECT * FROM synthetic_demo_operations WHERE batch_id=? AND resident_id=? ORDER BY id',[$batch,$resident])->fetchAll(PDO::FETCH_ASSOC);
        $events=self::sql($pdo,'SELECT * FROM synthetic_demo_events WHERE batch_id=? AND resident_id=? ORDER BY id',[$batch,$resident])->fetchAll(PDO::FETCH_ASSOC);
        return hash('sha256',json_encode([$operations,$events],JSON_THROW_ON_ERROR));
    }
    public static function preview(PDO $pdo, int $actor, string $batch, ?SyntheticDemoProvenance $provenance=null): array
    {
        if ($provenance===null) throw new RuntimeException('Verified synthetic provenance required.');
        $provenance->assertTarget(SyntheticDemoProvenance::connectionTarget($pdo));
        DemoAccountPolicy::batch($batch); self::schema($pdo); self::admin($pdo, $actor);
        $old = self::sql($pdo, 'SELECT * FROM synthetic_demo_batches WHERE batch_id=?', [$batch])->fetch(PDO::FETCH_ASSOC);
        if ($old) {
            if (($old['relationship_mode']??null)!=='isolated_association' || !hash_equals($old['provenance_sha256']??'',$provenance->digest) || ($old['provenance_target']??null)!==$provenance->target) throw new RuntimeException('Legacy or differently approved batch requires reconciliation.');
            return ['batch_id'=>$batch, 'existing'=>true, 'status'=>$old['status'], 'selection_sha256'=>$old['selection_sha256']];
        }
        $rows = self::eligible($pdo, false,$provenance);
        if (count($rows)!==self::SIZE) throw new RuntimeException('Fewer than 357 eligible unlinked, unambiguous residents. No records changed.');
        return ['batch_id'=>$batch, 'existing'=>false, 'masterlist_count'=>self::masterlistCount($pdo),
            'resident_ids'=>array_map(static fn($r)=>(int)$r['id'], $rows), 'selection_sha256'=>self::selection($batch,$rows,$provenance),
            'relationship_mode'=>'isolated_association','real_links_changed'=>0,'provenance_sha256'=>$provenance->digest,
            'login_enabled'=>false, 'source'=>'synthetic_demo', 'id_types'=>array_fill_keys(DemoAccountPolicy::ID_TYPES,119)];
    }
    private static function transaction(PDO $pdo, callable $work): array
    {
        if ($pdo->inTransaction()) throw new RuntimeException('Demo operation requires its own transaction.');
        $db = $pdo->query('SELECT DATABASE()')->fetchColumn();
        if (!is_string($db) || $db==='') throw new RuntimeException('Database identity unavailable.');
        $key = 'oc_demo_'.substr(hash('sha256',$db),0,48);
        if ((int)self::sql($pdo,'SELECT GET_LOCK(?,5)',[$key])->fetchColumn()!==1) throw new RuntimeException('Another demo operation is active.');
        try {
            if (!$pdo->beginTransaction()) throw new RuntimeException('Demo transaction unavailable.');
            try {
                $result=$work();
                if (!$pdo->commit()) throw new RuntimeException('Commit unconfirmed: independently reconcile this batch before retrying.');
                return $result;
            } catch (Throwable $e) {
                if ($pdo->inTransaction() && !$pdo->rollBack()) throw new RuntimeException('Rollback unconfirmed: preserve batch evidence.',0,$e);
                throw $e;
            }
        } finally {
            if ((int)self::sql($pdo,'SELECT RELEASE_LOCK(?)',[$key])->fetchColumn()!==1) throw new RuntimeException('Demo lock release unconfirmed.');
        }
    }
    /** Target verification is supplied by a reviewed CLI operator, rechecked before commit. */
    public static function apply(PDO $pdo, int $actor, string $batch, string $selection, callable $verifyTarget, ?SyntheticDemoProvenance $provenance=null): array
    {
        if (PHP_SAPI!=='cli') throw new RuntimeException('Demo provisioning is CLI-only.');
        if ($provenance===null) throw new RuntimeException('Verified synthetic provenance required.');
        $provenance->assertTarget(SyntheticDemoProvenance::connectionTarget($pdo));
        DemoAccountPolicy::batch($batch); $verifyTarget($pdo); self::schema($pdo);
        return self::transaction($pdo, static function() use ($pdo,$actor,$batch,$selection,$verifyTarget,$provenance): array {
            self::admin($pdo,$actor);
            $old=self::sql($pdo,'SELECT * FROM synthetic_demo_batches WHERE batch_id=? FOR UPDATE',[$batch])->fetch(PDO::FETCH_ASSOC);
            if ($old) {
                if ($old['status']!=='complete' || ($old['relationship_mode']??null)!=='isolated_association' || !hash_equals($old['provenance_sha256']??'',$provenance->digest) || ($old['provenance_target']??null)!==$provenance->target || !hash_equals($old['selection_sha256'],$selection)) throw new RuntimeException('Batch is retired, legacy or selection/provenance differs.');
                $result=self::verify($pdo,$batch); $verifyTarget($pdo); return $result+['replayed'=>true];
            }
            $rows=self::eligible($pdo,true,$provenance);
            if (count($rows)!==self::SIZE || !hash_equals(self::selection($batch,$rows,$provenance),$selection)) throw new RuntimeException('Selection changed: repeat dry-run and review.');
            $before=self::masterlistCount($pdo);
            self::sql($pdo,"INSERT INTO synthetic_demo_batches(batch_id,status,actor_user_id,masterlist_count,selection_sha256,relationship_mode,provenance_sha256,provenance_target) VALUES(?,'complete',?,?,?,'isolated_association',?,?)",[$batch,$actor,$before,$selection,$provenance->digest,$provenance->target]);
            foreach ($rows as $i=>$row) {
                $rid=(int)$row['id']; $email=DemoAccountPolicy::email($batch,$rid);
                $name=implode(' ',array_filter([$row['first_name'],$row['middle_name'],$row['last_name'],$row['suffix']],static fn($v)=>$v!==null && $v!==''));
                // Deliberately no password hash, ID number, verification proof or shared credential.
                self::sql($pdo,"INSERT INTO users(name,email,phone_number,password,role,verification_status,verification_notes) VALUES(?,?,'',?,'resident','suspended','Synthetic demo; login disabled; no identity/residency proof')",[mb_substr($name,0,120),$email,DemoAccountPolicy::DISABLED_PASSWORD]);
                $uid=(int)$pdo->lastInsertId();
                $user=self::sql($pdo,'SELECT * FROM users WHERE id=?',[$uid])->fetch(PDO::FETCH_ASSOC);
                // Simulation ownership is ONLY in synthetic_demo_accounts. Never reserve residents.user_id.
                self::sql($pdo,'INSERT INTO synthetic_demo_accounts(batch_id,resident_id,user_id,id_type,resident_sha256,user_sha256) VALUES(?,?,?,?,?,?)',[$batch,$rid,$uid,DemoAccountPolicy::ID_TYPES[$i%3],DemoAccountPolicy::fingerprint($row),self::userHash($user)]);
                $document=['document_type'=>'Barangay Certification','purpose_code'=>'proof_of_residency','purpose'=>'Proof of Residency','status'=>'simulation_only'];
                if (!DocumentRequestCatalog::resolvePurpose($document['document_type'],$document['purpose_code'],null)['ok']) throw new RuntimeException('Canonical document contract changed.');
                // Simulation slots are explicitly NOT bookings. They cannot reserve an official/day.
                $day=(new DateTimeImmutable('today',new DateTimeZone('Asia/Manila')))->modify('+'.(2+intdiv($i,16)).' days');
                while ($day->format('N')==='7') $day=$day->modify('+1 day');
                $start=$day->setTime(8,0)->modify('+'.(($i%16)*30).' minutes');
                $appointment=['reason'=>'Synthetic service inquiry','appointment_date'=>$day->format('Y-m-d'),
                    'start_time'=>$start->format('H:i:s'),'end_time'=>$start->modify('+30 minutes')->format('H:i:s'),
                    'duration_minutes'=>30,'timezone'=>'Asia/Manila','official_id'=>null,'assignment'=>'unassigned simulation lane',
                    'status'=>'simulation_only','reserves_capacity'=>false];
                $ops=[];
                foreach (['document'=>$document,'appointment'=>$appointment] as $kind=>$details) {
                    self::sql($pdo,'INSERT INTO synthetic_demo_operations(batch_id,resident_id,kind,details_json) VALUES(?,?,?,?)',[$batch,$rid,$kind,json_encode($details,JSON_THROW_ON_ERROR)]);
                    $ops[$kind]=(int)$pdo->lastInsertId();
                }
                foreach (['registration_simulated'=>null,'masterlist_link_simulated'=>null,'document_request_simulated'=>$ops['document'],'appointment_simulated'=>$ops['appointment']] as $action=>$op) {
                    self::sql($pdo,'INSERT INTO synthetic_demo_events(batch_id,resident_id,action,operation_id) VALUES(?,?,?,?)',[$batch,$rid,$action,$op]);
                }
                self::sql($pdo,'UPDATE synthetic_demo_accounts SET activity_sha256=? WHERE batch_id=? AND resident_id=?',[self::activityHash($pdo,$batch,$rid),$batch,$rid]);
            }
            VerificationService::auditLogStrict($pdo,'synthetic_demo_batch_provisioned',$actor,null,['source'=>'synthetic_demo','actor_type'=>'demo_provisioner','batch_id'=>$batch,'accounts'=>self::SIZE,'no_human_participation_asserted'=>true]);
            if (self::masterlistCount($pdo)!==$before) throw new RuntimeException('Masterlist count changed; refusing commit.');
            $result=self::verify($pdo,$batch); $verifyTarget($pdo); return $result+['replayed'=>false];
        });
    }
    public static function verify(PDO $pdo, string $batch): array
    {
        DemoAccountPolicy::batch($batch);
        $b=self::sql($pdo,"SELECT * FROM synthetic_demo_batches WHERE batch_id=? AND status='complete'",[$batch])->fetch(PDO::FETCH_ASSOC);
        if (!$b) throw new RuntimeException('Complete batch unavailable.');
        if (($b['relationship_mode']??null)!=='isolated_association' || !preg_match('/\A[a-f0-9]{64}\z/D',$b['provenance_sha256']??'') || $b['provenance_target']!==SyntheticDemoProvenance::connectionTarget($pdo)) throw new RuntimeException('Legacy/unbound batch requires independent reconciliation.');
        $rows=self::sql($pdo,'SELECT * FROM synthetic_demo_accounts WHERE batch_id=? ORDER BY resident_id',[$batch])->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==self::SIZE) throw new RuntimeException('Demo membership differs.');
        $types=array_fill_keys(DemoAccountPolicy::ID_TYPES,0);
        foreach ($rows as $a) {
            $r=self::sql($pdo,'SELECT * FROM residents WHERE id=?',[$a['resident_id']])->fetch(PDO::FETCH_ASSOC);
            $u=self::sql($pdo,'SELECT * FROM users WHERE id=?',[$a['user_id']])->fetch(PDO::FETCH_ASSOC);
            if (!$r || !$u || ($r['user_id']!==null && (int)$r['user_id']===(int)$a['user_id']) || !hash_equals($a['resident_sha256'],DemoAccountPolicy::fingerprint($r))
                || !hash_equals($a['user_sha256'],self::userHash($u)) || $u['email']!==DemoAccountPolicy::email($batch,(int)$r['id'])
                || $u['password']!==DemoAccountPolicy::DISABLED_PASSWORD || $u['verification_status']!=='suspended'
                || !is_string($a['activity_sha256']) || !hash_equals($a['activity_sha256'],self::activityHash($pdo,$batch,(int)$r['id']))) throw new RuntimeException('Changed/unowned demo resource; independent reconciliation required.');
            $types[$a['id_type']]++;
        }
        $operations=self::sql($pdo,'SELECT kind,COUNT(*) AS n FROM synthetic_demo_operations WHERE batch_id=? GROUP BY kind',[$batch])->fetchAll(PDO::FETCH_KEY_PAIR);
        $events=self::sql($pdo,'SELECT action,COUNT(*) AS n FROM synthetic_demo_events WHERE batch_id=? GROUP BY action',[$batch])->fetchAll(PDO::FETCH_KEY_PAIR);
        if (array_values($types)!==[119,119,119] || (int)($operations['document']??0)!==357 || (int)($operations['appointment']??0)!==357
            || count($events)!==4 || array_filter($events,static fn($n)=>(int)$n!==357)) throw new RuntimeException('Demo activity is incomplete.');
        return ['batch_id'=>$batch,'source'=>'synthetic_demo','relationship_mode'=>'isolated_association','real_links_changed'=>0,'accounts'=>count($rows),'distinct_resident_links'=>count($rows),'id_types'=>$types,
            'masterlist_count_before'=>(int)$b['masterlist_count'],'masterlist_count_now'=>self::masterlistCount($pdo),'documents'=>(int)$operations['document'],'appointments'=>(int)$operations['appointment'],'events'=>$events,'login_enabled'=>false];
    }
    public static function rollback(PDO $pdo, int $actor, string $batch, callable $verifyTarget): array
    {
        if (PHP_SAPI!=='cli') throw new RuntimeException('Demo cleanup is CLI-only.');
        DemoAccountPolicy::batch($batch); $verifyTarget($pdo); self::schema($pdo);
        return self::transaction($pdo,static function() use($pdo,$actor,$batch,$verifyTarget): array {
            self::admin($pdo,$actor); self::sql($pdo,'SELECT batch_id FROM synthetic_demo_batches WHERE batch_id=? FOR UPDATE',[$batch]);
            self::verify($pdo,$batch);
            $accounts=self::sql($pdo,'SELECT * FROM synthetic_demo_accounts WHERE batch_id=? ORDER BY resident_id FOR UPDATE',[$batch])->fetchAll(PDO::FETCH_ASSOC);
            self::sql($pdo,'SELECT id FROM synthetic_demo_operations WHERE batch_id=? FOR UPDATE',[$batch])->fetchAll();
            self::sql($pdo,'SELECT id FROM synthetic_demo_events WHERE batch_id=? FOR UPDATE',[$batch])->fetchAll();
            // Lock exact owners and reject every external FK reference before any CASCADE can run.
            $refs=$pdo->query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='users' AND REFERENCED_COLUMN_NAME='id'")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($accounts as $a) {
                self::sql($pdo,'SELECT id FROM users WHERE id=? FOR UPDATE',[$a['user_id']]);
                self::sql($pdo,'SELECT id FROM residents WHERE id=? FOR UPDATE',[$a['resident_id']]);
                foreach ($refs as $ref) {
                    $table=$ref['TABLE_NAME'];$column=$ref['COLUMN_NAME'];
                    if ($table==='synthetic_demo_accounts') continue;
                    if (!preg_match('/\A[a-zA-Z0-9_]+\z/D',$table.$column)) throw new RuntimeException('Unreviewed reference identity.');
                    if (self::sql($pdo,"SELECT 1 FROM `$table` WHERE `$column`=? LIMIT 1 FOR UPDATE",[$a['user_id']])->fetchColumn()) throw new RuntimeException('External account references: cleanup refused.');
                }
                if (self::sql($pdo,'SELECT 1 FROM residents WHERE user_id=? LIMIT 1 FOR UPDATE',[$a['user_id']])->fetchColumn()) throw new RuntimeException('Real ownership references a demo user: cleanup refused.');
                if (self::sql($pdo,'SELECT 1 FROM admin_action_audit_logs WHERE actor_user_id=? OR target_user_id=? LIMIT 1',[$a['user_id'],$a['user_id']])->fetchColumn()) throw new RuntimeException('External audit references: cleanup refused.');
            }
            self::verify($pdo,$batch);
            self::sql($pdo,'DELETE FROM synthetic_demo_events WHERE batch_id=?',[$batch]);
            self::sql($pdo,'DELETE FROM synthetic_demo_operations WHERE batch_id=?',[$batch]);
            self::sql($pdo,'DELETE FROM synthetic_demo_accounts WHERE batch_id=?',[$batch]);
            foreach ($accounts as $a) {
                // Never unlink or update a resident, including an account registered after the demo.
                if (self::sql($pdo,'DELETE FROM users WHERE id=? AND email=? AND password=?',[$a['user_id'],DemoAccountPolicy::email($batch,(int)$a['resident_id']),DemoAccountPolicy::DISABLED_PASSWORD])->rowCount()!==1) throw new RuntimeException('Account cleanup unconfirmed.');
            }
            self::sql($pdo,"UPDATE synthetic_demo_batches SET status='rolled_back',rolled_back_at=CURRENT_TIMESTAMP WHERE batch_id=?",[$batch]);
            VerificationService::auditLogStrict($pdo,'synthetic_demo_batch_rolled_back',$actor,null,['source'=>'synthetic_demo','batch_id'=>$batch,'removed_accounts'=>count($accounts),'retained_audit'=>true]);
            $verifyTarget($pdo); return ['batch_id'=>$batch,'status'=>'rolled_back','accounts_removed'=>count($accounts)];
        });
    }
}
