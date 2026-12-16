<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationSandbox.php';
require_once __DIR__.'/RegistrationCleanupGuard.php';

/** Dormant CLI writers. Never loaded as an application route. */
final class Phase7bFixtures
{
    public static function seed(Phase7bSandbox $sandbox): void
    {
        if (PHP_SAPI!=='cli' || !$sandbox->granted() || $sandbox->read('phase7b-fixtures.json')!==null) throw new RuntimeException('Fresh, separately authorized run required.');
        $lock=$sandbox->lock(true);
        try {
            if (!$sandbox->granted()) throw new RuntimeException('Grant expired.');
            $pdo=$sandbox->assertIdentity();
            require_once dirname(__DIR__,2).'/tests/support/FunctionalDatabase.php';
            oc05FunctionalDatabase(); // InnoDB, no triggers or cross-database foreign keys.
            require_once dirname(__DIR__,2).'/services/ResidentMatchingService.php';
            $plan=$sandbox->plan();
            $linkedEmail='p7b-'.$sandbox->run().'-owner@example.invalid';
            foreach (array_merge(array_column($plan,'email'),[$linkedEmail]) as $email) {
                foreach (['users','registration_email_otps'] as $table) {
                    $q=$pdo->prepare('SELECT COUNT(*) FROM '.$table.' WHERE email=:email');$q->execute(['email'=>$email]);
                    if ((int)$q->fetchColumn()!==0) throw new RuntimeException('Never adopt existing account/challenge rows.');
                }
            }
            foreach ($plan as $item) {
                if (ResidentMatchingService::classify($pdo,$item['candidate'])['candidate_count']!==0) throw new RuntimeException('Existing matching names; new run required.');
            }
            $manifest=['run_id'=>$sandbox->run(),'state'=>'preparing','residents'=>[],'linked_email'=>$linkedEmail,'linked_user_id'=>null];
            $sandbox->write('phase7b-fixtures.json',$manifest); // Durable intent before any INSERT.
            $images=$sandbox->root().'/images';
            if (file_exists($images)) throw new RuntimeException('Unknown image directory.');
            if (!mkdir($images,0700) || file_put_contents($images.'/.htaccess',"Require all denied\n")===false) throw new RuntimeException('Private images unavailable.');
            $pdo->beginTransaction();
            try {
                $q=$pdo->prepare("INSERT INTO users(name,email,password,role,phone_number,verification_status) VALUES(:name,:email,:password,'resident','09000000000','verified')");
                $q->execute(['name'=>'Synthetic PhaseSeven Existing Owner','email'=>$linkedEmail,'password'=>password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT)]);
                $manifest['linked_user_id']=(int)$pdo->lastInsertId();
                // Keep optional synthetic contact data consistent with the fixed console
                // payload. This avoids unrelated enrichment proposals in this narrow demo;
                // contact data remains excluded from all four-field name matching.
                $q=$pdo->prepare("INSERT INTO residents(first_name,middle_name,last_name,suffix,user_id,contact_number,record_source,masterlist_status,verification_status) VALUES(:first_name,:middle_name,:last_name,:suffix,:user_id,'09000000000','admin_entry','active','pending')");
                foreach (['a','b','c','c','d','e','f1'] as $scenario) {
                    $q->execute($plan[$scenario]['candidate']+['user_id'=>$scenario==='d'?$manifest['linked_user_id']:null]);
                    $manifest['residents'][]=['id'=>(int)$pdo->lastInsertId(),'scenario'=>$scenario];
                }
                $sandbox->write('phase7b-fixtures.json',$manifest); // IDs remain available if commit acknowledgement is lost.
                if (!$pdo->commit()) throw new RuntimeException('Fixture commit unconfirmed.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e; // Never retry uncertain creation or infer ownership by a wildcard.
            }
            $flag=$sandbox->root().'/phase7b-auto-approval.flag';
            $handle=fopen($flag,'x+b');
            $flagContent='run-scoped synthetic only';
            if (!$handle || fwrite($handle,$flagContent)!==strlen($flagContent) || !fflush($handle)) throw new RuntimeException('Flag persistence failed.');
            fclose($handle);
            $manifest['state']='ready';$sandbox->write('phase7b-fixtures.json',$manifest);
        } finally { flock($lock,LOCK_UN);fclose($lock); }
    }

    /** Read-only ownership inventory; uncertain/unrecorded rows always require review. */
    public static function inventory(Phase7bSandbox $sandbox,PDO $pdo): array
    {
        $m=$sandbox->read('phase7b-fixtures.json');
        if ($m===null) return ['users'=>[],'residents'=>[],'files'=>[],'manifest'=>null];
        if (($m['run_id']??null)!==$sandbox->run() || !in_array($m['state']??'', ['preparing','ready','cleaned'],true)) throw new RuntimeException('Manifest refused.');
        $users=[];$residentIds=[];
        foreach ($sandbox->plan() as $item) {
            $q=$pdo->prepare('SELECT id,name,role FROM users WHERE email=:email');$q->execute(['email'=>$item['email']]);$user=$q->fetch(PDO::FETCH_ASSOC);
            if (!$user) continue;
            $receipt=$sandbox->receipt($item['email']);
            if (!$receipt || ($receipt['run_id']??null)!==$sandbox->run() || (int)$receipt['id']!==(int)$user['id']
                || $user['role']!=='resident' || $user['name']!==implode(' ',$item['names'])) throw new RuntimeException('Unrecorded/changed account; cleanup requires review.');
            $users[]=(int)$user['id'];
        }
        if ($m['linked_user_id']!==null) {
            $q=$pdo->prepare('SELECT email,name,role FROM users WHERE id=:id');$q->execute(['id'=>$m['linked_user_id']]);$owner=$q->fetch(PDO::FETCH_ASSOC);
            if ($owner) {
                if ($owner['email']!==$m['linked_email'] || $owner['name']!=='Synthetic PhaseSeven Existing Owner' || $owner['role']!=='resident') throw new RuntimeException('Owner changed.');
                $users[]=(int)$m['linked_user_id'];
            }
        }
        foreach ($m['residents'] as $owned) {
            $q=$pdo->prepare('SELECT * FROM residents WHERE id=:id');$q->execute(['id'=>$owned['id']]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if (!$row) continue;
            if ($row['record_source']!=='admin_entry') throw new RuntimeException('Unknown resident source.');
            foreach ($sandbox->plan()[$owned['scenario']]['candidate'] as $key=>$value) if ($row[$key]!==$value) throw new RuntimeException('Resident changed.');
            if ($row['user_id']!==null && !in_array((int)$row['user_id'],$users,true)) throw new RuntimeException('Unknown claimant; stop.');
            $residentIds[]=(int)$owned['id'];
        }
        foreach ($users as $id) {
            $q=$pdo->prepare('SELECT id,record_source,first_name,middle_name,last_name,suffix FROM residents WHERE user_id=:id');$q->execute(['id'=>$id]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (in_array((int)$row['id'],$residentIds,true)) continue;
                $q2=$pdo->prepare('SELECT email FROM users WHERE id=:id');$q2->execute(['id'=>$id]);$email=$q2->fetchColumn();
                $expected=null;foreach ($sandbox->plan() as $item) if ($item['email']===$email) $expected=$item['names'];
                if ($expected===null || $row['record_source']!=='online_registration') throw new RuntimeException('Unexpected resident relation.');
                foreach ($expected as $key=>$value) if (($row[$key]??'')!==$value) throw new RuntimeException('Unexpected resident names.');
                $residentIds[]=(int)$row['id'];
            }
        }
        // Only this dedicated run's generated image tree can be inspected or removed.
        $files=[];$imageRoot=$sandbox->root().'/images';
        if (is_link($imageRoot)) throw new RuntimeException('Image root refused.');
        foreach (['face_verify','id_verify'] as $bucket) {
            $dir=$imageRoot.'/'.$bucket;
            if (is_link($dir)) throw new RuntimeException('Image bucket refused.');
            foreach (glob($dir.'/*')?:[] as $path) {
                if (is_link($path) || !is_file($path) || !preg_match('/^[a-f0-9]{64}\.png$/D',basename($path))
                    || !hash_equals(hash('sha256',Phase7bSandbox::syntheticPng()),(string)hash_file('sha256',$path))) throw new RuntimeException('Unknown image; no deletion.');
                $files[]=$path;
            }
        }
        return ['users'=>array_values(array_unique($users)),'residents'=>array_values(array_unique($residentIds)),'files'=>$files,'manifest'=>$m];
    }
    /** Exact evidence IDs only, with strict registration semantics and all FK backlinks. */
    public static function cleanupEvidence(PDO $pdo,Phase7bSandbox $sandbox,array $inventory): array
    {
        if ($inventory['manifest']===null) throw new RuntimeException('No ownership manifest: revocation only.');
        $owned=['users'=>$inventory['users'],'residents'=>$inventory['residents']];
        $context=['users'=>$inventory['users'],'residents'=>$inventory['residents'],'logs'=>[],'emails'=>[]];
        foreach ($inventory['users'] as $id) {
            $q=$pdo->prepare('SELECT email FROM users WHERE id=:id FOR UPDATE');$q->execute(['id'=>$id]);$context['emails'][$id]=$q->fetchColumn();
        }
        foreach ($inventory['residents'] as $id) { $q=$pdo->prepare('SELECT id FROM residents WHERE id=:id FOR UPDATE');$q->execute(['id'=>$id]); }
        foreach (['face_verification_logs','registration_submissions','verification_timelines','resident_field_history','user_notifications','notification_logs'] as $table) {
            $owned[$table]=[];
            foreach ($inventory['users'] as $id) {
                $q=$pdo->prepare('SELECT * FROM '.$table.' WHERE user_id=:id FOR UPDATE');$q->execute(['id'=>$id]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
                $seen=[];
                foreach ($rows as $row) {
                    if (!Phase7bCleanupGuard::rowAllowed($table,$row,$context)) throw new RuntimeException('Unknown registration evidence; cleanup refused.');
                    $kind=match($table) {
                        'face_verification_logs','registration_submissions'=>'single',
                        'verification_timelines'=>$row['event_type'],
                        'resident_field_history'=>$row['field_name'],
                        'user_notifications'=>$row['title'],
                        'notification_logs'=>$row['type'].':'.$row['template_type'],
                    };
                    if (isset($seen[$kind])) throw new RuntimeException('Unexpected duplicate evidence.');
                    $seen[$kind]=true;$owned[$table][]=(int)$row['id'];
                }
            }
            if ($table==='face_verification_logs') $context['logs']=$owned[$table];
        }
        $owned['verification_review_logs']=[];
        foreach ($context['logs'] as $id) {
            $q=$pdo->prepare('SELECT * FROM verification_review_logs WHERE verification_log_id=:id FOR UPDATE');$q->execute(['id'=>$id]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)>1) throw new RuntimeException('Unexpected review history.');
            foreach ($rows as $row) {
                if (!Phase7bCleanupGuard::rowAllowed('verification_review_logs',$row,$context)) throw new RuntimeException('Unknown administrator review.');
                $owned['verification_review_logs'][]=(int)$row['id'];
            }
        }
        $owned['admin_action_audit_logs']=[];
        foreach ($inventory['users'] as $id) {
            $q=$pdo->prepare('SELECT * FROM admin_action_audit_logs WHERE actor_user_id=:actor OR target_user_id=:target FOR UPDATE');$q->execute(['actor'=>$id,'target'=>$id]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)>1) throw new RuntimeException('Unexpected administrator history.');
            foreach ($rows as $row) {
                if (!Phase7bCleanupGuard::rowAllowed('admin_action_audit_logs',$row,$context)) throw new RuntimeException('Unknown administrator action.');
                $owned['admin_action_audit_logs'][]=(int)$row['id'];
            }
        }
        $owned['registration_email_otps']=[];
        foreach ($sandbox->plan() as $item) {
            $q=$pdo->prepare('SELECT id FROM registration_email_otps WHERE email=:email FOR UPDATE');$q->execute(['email'=>$item['email']]);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $id) {
                $path=$sandbox->root().'/challenge-'.$id.'.json';
                if (is_link($path) || !is_file($path)) throw new RuntimeException('Unrecorded challenge; no deletion.');
                $receipt=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
                if (($receipt['run_id']??null)!==$sandbox->run() || ($receipt['email']??null)!==$item['email'] || (string)($receipt['id']??'')!==(string)$id) throw new RuntimeException('Unknown challenge receipt.');
                $owned['registration_email_otps'][]=(int)$id;
            }
        }
        Phase7bCleanupGuard::assertBacklinks($pdo,$owned);
        return $owned;
    }
    public static function cleanup(Phase7bSandbox $sandbox): void
    {
        if (PHP_SAPI!=='cli') throw new RuntimeException('CLI only.');
        $lock=$sandbox->lock(true);
        try {
            // Revoke before cleanup; even a later failure leaves delivery/mutations locked.
            $sandbox->write('phase7b-grant.json',['run_id'=>$sandbox->run(),'scope'=>'revoked','issued_at'=>time(),'expires_at'=>time()]);
            $pdo=$sandbox->assertIdentity();
            require_once dirname(__DIR__,2).'/tests/support/FunctionalDatabase.php';oc05FunctionalDatabase();
            $pdo->beginTransaction();
            try {
                $owned=self::inventory($sandbox,$pdo);
                $rows=self::cleanupEvidence($pdo,$sandbox,$owned); // Missing manifest/unknown children fail before the first DELETE.
                foreach (['verification_review_logs','resident_field_history','verification_timelines','registration_submissions','user_notifications','notification_logs','face_verification_logs','admin_action_audit_logs','residents','users','registration_email_otps'] as $table) {
                    foreach ($rows[$table]??[] as $id) $pdo->prepare('DELETE FROM '.$table.' WHERE id=:id')->execute(['id'=>$id]);
                }
                if (!$pdo->commit()) throw new RuntimeException('Cleanup commit uncertain; stop.');
            } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack();throw $e; }
            foreach ($owned['files'] as $path) if (!unlink($path)) throw new RuntimeException('Owned image cleanup incomplete.');
            if ($owned['manifest']!==null) { $m=$owned['manifest'];$m['state']='cleaned';$sandbox->write('phase7b-fixtures.json',$m); }
            // Keep metadata/private captures, all rate-limit events and unowned OTP delivery audit; no recursive deletion.
        } finally { flock($lock,LOCK_UN);fclose($lock); }
    }
}
