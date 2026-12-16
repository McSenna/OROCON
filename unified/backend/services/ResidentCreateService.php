<?php
declare(strict_types=1);
require_once __DIR__.'/ResidentUpdateService.php';
require_once __DIR__.'/ResidentMatchingService.php';
require_once __DIR__.'/RegistrationMasterlistLock.php';

final class ResidentCreateException extends RuntimeException
{
    public function __construct(string $message,int $status,public readonly array $data=[]) { parent::__construct($message,$status); }
}

/** Administrative INSERT only. No account creation, merge, notification or schema change. */
final class ResidentCreateService
{
    public const DUPLICATE_REASONS=['different_person_same_name','distinct_resident_records_reviewed'];
    private const NAME_LIMITS=['first_name'=>100,'middle_name'=>100,'last_name'=>100,'suffix'=>20,'purok'=>100];
    private const REQUIRED=['first_name','last_name','address','purok'];
    private const LOCK_WAIT=5;

    public static function validate(array $payload): array {
        $fields=array_merge(array_keys(ResidentUpdateService::EDITABLE),array_keys(self::NAME_LIMITS),['masterlist_status']);
        $errors=[];$values=array_fill_keys($fields,null);
        foreach ($payload as $field=>$_) if (!in_array($field,array_merge($fields,['allow_duplicate','duplicate_reason']),true))
            $errors[$field]='This field cannot be supplied when adding a resident.';
        foreach ($payload as $field=>$raw) if ($field!=='weight' && in_array($field,$fields,true) && is_string($raw)
            && preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$raw)) $errors[$field]='Control characters are not allowed.';
        $profile=array_intersect_key($payload,ResidentUpdateService::EDITABLE);
        if ($profile!==[]) {
            [$validated,$profileErrors]=ResidentUpdateService::validate($profile);
            // Creation must also reject visually blank required text after Unicode whitespace normalization.
            foreach ($validated as &$value) if (is_string($value)) $value=trim($value)===''?null:trim($value);
            unset($value);$values=array_replace($values,$validated);$errors+=$profileErrors;
        }
        foreach (self::NAME_LIMITS as $field=>$max) {
            $raw=$payload[$field]??null;
            if ($raw===null || $raw==='') continue; // optional blanks are deliberate; required blanks fail below
            if (!is_string($raw) || preg_match('//u',$raw)!==1) { $errors[$field]='Enter a valid text value.';continue; }
            $text=trim(preg_replace('/\s+/u',' ',trim($raw)));
            if (preg_match_all('/./us',$text)>$max || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$text)) {
                $errors[$field]='Enter a valid value of at most '.$max.' characters.';continue;
            }
            $values[$field]=$text===''?null:$text;
        }
        foreach (self::REQUIRED as $field) if (!isset($errors[$field]) && ($values[$field]??null)===null) $errors[$field]='This field is required when adding a resident.';
        $status=$payload['masterlist_status']??'active';
        if (array_key_exists('masterlist_status',$payload)) $status=$payload['masterlist_status'];
        if (!is_string($status) || !in_array($status,ResidentUpdateService::STATUSES,true)) $errors['masterlist_status']='Choose an allowed masterlist status.';
        else $values['masterlist_status']=$status;
        $override=$payload['allow_duplicate']??false;
        if (array_key_exists('allow_duplicate',$payload) && !is_bool($payload['allow_duplicate'])) $errors['allow_duplicate']='Explicit duplicate confirmation must be true or false.';
        $reason=$payload['duplicate_reason']??null;
        if ($reason!==null && (!is_string($reason) || !in_array($reason,self::DUPLICATE_REASONS,true))) $errors['duplicate_reason']='Choose an allowed namesake explanation.';
        if ($override===true && !in_array($reason,self::DUPLICATE_REASONS,true)) $errors['duplicate_reason']='Choose why this is a separate resident before continuing.';
        return [$values,$errors];
    }
    /** Exact four-name mutex identity shared with registration. */
    public static function fourNames(array $row): array {
        return RegistrationMasterlistLock::fourNames($row);
    }
    public static function matchingLockName(string $database,array $row): string {
        return RegistrationMasterlistLock::nameLock($database,$row);
    }
    private static function query(PDO $pdo,string $sql,array $params=[]): PDOStatement {
        $s=$pdo->prepare($sql);
        if (!$s || !$s->execute($params)) throw new RuntimeException('Resident persistence acknowledgement unavailable.');return $s;
    }
    private static function unavailable(bool $uncertain=false): ResidentCreateException {
        return new ResidentCreateException($uncertain?'Save could not be confirmed. Refresh the resident list before trying again.':'Could not add the resident safely. Please refresh and try again.',503,
            $uncertain?['code'=>'RESIDENT_CREATE_UNCONFIRMED','review_required'=>true]:[]);
    }
    public static function create(PDO $pdo,int $actorId,array $payload,mixed $provedVersion=null): array {
        [$values,$errors]=self::validate($payload);
        if ($errors!==[]) throw new ResidentCreateException('Please correct the highlighted fields.',422,['errors'=>$errors]);
        if ($actorId<1) throw new ResidentCreateException('Administrator access required.',403);
        if ($pdo->inTransaction()) throw self::unavailable(); // own the whole commit and serialization lifetime
        $locked=false;$committing=false;$committed=false;$result=null;$failure=null;$name='';
        try {
            $database=$pdo->query('SELECT DATABASE()')->fetchColumn();
            if (!is_string($database) || $database==='') throw self::unavailable();
            $engines=$pdo->query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('users','residents','admin_action_audit_logs')")->fetchAll(PDO::FETCH_ASSOC);
            $seen=[];foreach ($engines as $r) { if ($r['ENGINE']!=='InnoDB') throw self::unavailable();$seen[]=$r['TABLE_NAME']; }
            sort($seen);if ($seen!==['admin_action_audit_logs','residents','users']) throw self::unavailable();
            $name=self::matchingLockName($database,$values);
            $lock=self::query($pdo,'SELECT GET_LOCK(:name,:wait)',['name'=>$name,'wait'=>self::LOCK_WAIT]);
            if ((string)$lock->fetchColumn()!=='1') throw new ResidentCreateException('Another resident creation is in progress. Please refresh before trying again.',503);
            $locked=true;
            if (!$pdo->beginTransaction()) throw self::unavailable();
            $versioned=CredentialVersion::available($pdo);
            $actor=self::query($pdo,'SELECT role,verification_status'.($versioned?',auth_version':'').' FROM users WHERE id=:id FOR UPDATE',['id'=>$actorId])->fetch(PDO::FETCH_ASSOC);
            if (!$actor || $actor['role']!=='admin' || $actor['verification_status']==='suspended'
                || ($versioned && !CredentialVersion::equal($provedVersion,$actor['auth_version']??null))) throw new ResidentCreateException('Administrator access required.',403);
            // Current locking read after the mutex: never a stale pre-lock duplicate snapshot.
            $candidates=self::query($pdo,'SELECT id,first_name,middle_name,last_name,suffix,birthdate,purok,masterlist_status FROM residents WHERE first_name IS NOT NULL AND last_name IS NOT NULL ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);
            $duplicates=[];
            foreach ($candidates as $r) if (ResidentMatchingService::sameComparisonIdentity($values,$r)) $duplicates[]=$r;
            $override=($payload['allow_duplicate']??false)===true;
            if ($duplicates!==[] && !$override) {
                $candidate=$duplicates[0];$candidate['name']=implode(' ',array_filter([$candidate['first_name'],$candidate['middle_name'],$candidate['last_name'],$candidate['suffix']],static fn($v)=>$v!==null && trim((string)$v)!==''));
                throw new ResidentCreateException('An identical four-field name already exists. Review the record before adding a namesake.',409,
                    ['duplicate_warning'=>true,'candidate'=>array_intersect_key($candidate,array_flip(['id','name','birthdate','purok','masterlist_status'])),'candidate_count'=>count($duplicates)]);
            }
            $fields=array_keys($values);
            $insert=self::query($pdo,'INSERT INTO residents ('.implode(', ',$fields).", record_source, verification_status, user_id) VALUES (:".implode(', :',$fields).", 'admin_entry', 'pending', NULL)",$values);
            if ($insert->rowCount()!==1 || !preg_match('/^[1-9][0-9]*$/D',(string)$pdo->lastInsertId())) throw self::unavailable();
            $id=(int)$pdo->lastInsertId();
            $metadata=['resident_id'=>$id,'record_source'=>'admin_entry','duplicate_overridden'=>$duplicates!==[] && $override,
                'duplicate_reason'=>$duplicates!==[]?$payload['duplicate_reason']:null,'duplicate_candidate_ids'=>array_map(static fn($r)=>(int)$r['id'],$duplicates)];
            $audit=self::query($pdo,"INSERT INTO admin_action_audit_logs (action_type,actor_user_id,target_user_id,metadata_json,created_at) VALUES ('resident_created',:actor,NULL,:metadata,CURRENT_TIMESTAMP)",
                ['actor'=>$actorId,'metadata'=>json_encode($metadata,JSON_THROW_ON_ERROR)]);
            if ($audit->rowCount()!==1) throw self::unavailable();
            $result=self::query($pdo,'SELECT * FROM residents WHERE id=:id',['id'=>$id])->fetch(PDO::FETCH_ASSOC);
            if (!$result || $result['record_source']!=='admin_entry' || $result['verification_status']!=='pending' || $result['user_id']!==null) throw self::unavailable();
            $committing=true;
            if (!$pdo->commit() || $pdo->inTransaction()) throw self::unavailable(true);
            $committed=true;
        } catch (Throwable $e) {
            $uncertain=$committing;
            try { if ($pdo->inTransaction() && (!$pdo->rollBack() || $pdo->inTransaction())) $uncertain=true; }
            catch (Throwable $ignored) { $uncertain=true; }
            $failure=$uncertain?self::unavailable(true):($e instanceof ResidentCreateException?$e:self::unavailable());
        } finally {
            if ($locked && !$pdo->inTransaction()) {
                try { if ((string)self::query($pdo,'SELECT RELEASE_LOCK(:name)',['name'=>$name])->fetchColumn()!=='1') $failure=self::unavailable($committed || $committing); }
                catch (Throwable $ignored) { $failure=self::unavailable($committed || $committing); }
            }
            // If rollback is uncertain, retain connection-scoped exclusion until connection teardown.
        }
        if ($failure) throw $failure;
        return $result;
    }
}
