<?php
declare(strict_types=1);
require_once __DIR__.'/ApprovalPolicy.php';
require_once __DIR__.'/RegistrationKycPdoStore.php';
require_once __DIR__.'/../IdentityUploadService.php';
require_once __DIR__.'/../ResidentNotificationService.php';

/** Implemented by trusted worker composition, never a client DTO. Must verify
 * live DB identity every transaction. Synthetic implementations MUST attest the
 * disposable datadir, loopback endpoint, fictional-account and fixture digests.
 * Genuine implementations MUST verify approved policy artifacts, current notices,
 * document authenticity, eligibility and fraud status from server-owned sources. */
interface IntakeAutomaticApprovalAuthority extends RegistrationKycDatabaseBoundary
{
    public function facts(PDO $db,array $intake,array $attempt):array;
    public function now():int;
}
/** Additional synthetic scope, independently verified on EVERY approval tx. */
interface IntakeSyntheticDatabaseAuthority extends IntakeAutomaticApprovalAuthority
{ public function verifySyntheticDatabase(PDO $db):void; }

/** No public route. Existing intake submission/OTP and KYC stores are reused.
 * Atomic account/resident transition + immutable A2 operation. No new tables,
 * schema/status enum changes, credential edits or biometric claims
 * for synthetic accounts. Only an admitted server worker invokes reconcile(). */
final class IntakeAutomaticApproval
{
    /** Lost-response reconciliation AFTER fresh normal login. Read-only single
     * snapshot, scoped by server principal; never reactivates or replays a write.
     */
    public static function freshLoginOutcome(PDO $db,RegistrationKycDatabaseBoundary $scope,int $user):array
    {
        $scope->verify($db);if($user<1)throw new RegistrationKycException('APPROVAL_OWNER_REQUIRED',403);
        $q=$db->prepare("SELECT u.verification_status,u.auth_version,i.public_id,o.response_schema_json FROM users u LEFT JOIN registration_intakes i ON i.user_id=u.id LEFT JOIN registration_intake_operations o ON o.intake_id=i.id AND o.revision=i.current_revision AND o.action='auto_approve' AND o.status='succeeded' WHERE u.id=? AND u.role='resident' LIMIT 2");$q->execute([$user]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1||$rows[0]['verification_status']!=='verified')throw new RegistrationKycException('APPROVAL_FRESH_VERIFIED_LOGIN_REQUIRED',403);
        $r=$rows[0];$receipt=$r['response_schema_json']===null?null:json_decode($r['response_schema_json'],true,16,JSON_THROW_ON_ERROR);
        if($receipt!==null&&(($receipt['intake_id']??null)!==$r['public_id']||($receipt['registration_status']??null)!=='verified'
            ||($receipt['automatic_activation']??null)!==true||!in_array($receipt['mode']??null,['genuine','synthetic'],true)))throw new RegistrationKycException('APPROVAL_RECONCILIATION_REQUIRED',503);
        return ['registration_status'=>'verified','automatic_activation'=>$receipt!==null,
            'mode'=>$receipt['mode']??null,'genuine_identity_verified'=>$receipt!==null&&$receipt['mode']==='genuine'&&($receipt['genuine_identity_verified']??null)===true,
            'approval_receipt_sha256'=>$receipt===null?null:hash('sha256',RegistrationIntakePersistenceData::json($receipt)),
            'auth_version'=>(int)$r['auth_version'],'fresh_login_observed'=>true];
    }
    public function __construct(private readonly PDO $db,private readonly RegistrationKycStore $store,
        private readonly IntakeAutomaticApprovalAuthority $authority,
        private readonly IntakeAutomaticApprovalPolicy $policy=new IntakeAutomaticApprovalPolicy(),
        private readonly ?IdentityEvidenceCipher $cipher=null){}
    private function query(string $sql,array $args=[]):PDOStatement
    {$q=$this->db->prepare($sql);$q->execute($args);return $q;}
    /** Read-only recovery after an uncertain completion. Never assesses, activates
     * or replays a write. Current account status wins over any retained receipt. */
    public function outcome(int $userId,string $intakeId,string $attemptId):array
    {
        RegistrationIntakePersistenceData::hex($intakeId,32);RegistrationIntakePersistenceData::hex($attemptId,32);
        try{$this->authority->verify($this->db);
        return $this->store->transaction(function()use($userId,$intakeId,$attemptId):array{
            $this->authority->verify($this->db);
            $i=$this->query('SELECT * FROM registration_intakes WHERE public_id=? FOR UPDATE',[$intakeId])->fetch(PDO::FETCH_ASSOC);
            if(!$i||$userId<1||(int)$i['user_id']!==$userId)throw new RegistrationKycException('APPROVAL_INTAKE_NOT_FOUND',404);
            $a=$this->store->findForIntake($intakeId);
            if(!$a||$a['attempt_id']!==$attemptId)throw new RegistrationKycException('APPROVAL_CONTEXT_CHANGED');
            $u=$this->query('SELECT verification_status FROM users WHERE id=? FOR UPDATE',[$userId])->fetchColumn();
            $q=$this->query("SELECT response_schema_json FROM registration_intake_operations WHERE intake_id=? AND action='auto_approve' AND request_key_hash=UNHEX(?) FOR UPDATE",[$i['id'],hash('sha256','automatic-approval.v1:'.$attemptId)]);
            $body=$q->fetchColumn();$receipt=$body===false?null:json_decode($body,true,16,JSON_THROW_ON_ERROR);
            return ['registration_status'=>$u,'approval_receipt_present'=>$receipt!==null,
                'automatic_activation'=>$u==='verified'&&$receipt!==null,'mode'=>$receipt['mode']??null,
                'genuine_identity_verified'=>$u==='verified'&&($receipt['genuine_identity_verified']??false)===true];
        });}catch(RegistrationKycException $e){throw $e;}
        catch(Throwable){throw new RegistrationKycException('APPROVAL_STORAGE_UNCONFIRMED',503);}
    }
    public function reconcile(int $userId,string $intakeId,string $attemptId):array
    {
        if($userId<1)throw new RegistrationKycException('APPROVAL_OWNER_REQUIRED',403);
        RegistrationIntakePersistenceData::hex($intakeId,32);RegistrationIntakePersistenceData::hex($attemptId,32);
        try{
            $this->authority->verify($this->db);
            return $this->store->transaction(function()use($userId,$intakeId,$attemptId):array{
                $this->authority->verify($this->db);
                if($this->policy->mode()==='synthetic')$this->syntheticDatabase();
                $i=$this->query('SELECT * FROM registration_intakes WHERE public_id=? FOR UPDATE',[$intakeId])->fetch(PDO::FETCH_ASSOC);
                if(!$i||(int)$i['user_id']!==$userId)throw new RegistrationKycException('APPROVAL_INTAKE_NOT_FOUND',404);
                $a=$this->store->findForIntake($intakeId);
                if(!$a||$a['attempt_id']!==$attemptId||$a['user_id']!==$userId||$a['context']['revision']!==(int)$i['current_revision'])throw new RegistrationKycException('APPROVAL_CONTEXT_CHANGED');
                $u=$this->query('SELECT role,verification_status,auth_version FROM users WHERE id=? FOR UPDATE',[$userId])->fetch(PDO::FETCH_ASSOC);
                $key=hash('sha256','automatic-approval.v1:'.$attemptId);
                $old=$this->query("SELECT response_schema_json FROM registration_intake_operations WHERE intake_id=? AND action='auto_approve' AND request_key_hash=UNHEX(?) FOR UPDATE",[$i['id'],$key])->fetchColumn();
                if($old!==false){
                    $r=json_decode($old,true,16,JSON_THROW_ON_ERROR);
                    if($u['verification_status']!=='verified'||$u['role']!=='resident'||$r['attempt_id']!==$attemptId||$r['mode']!==$this->policy->mode())throw new RegistrationKycException('APPROVAL_RECONCILIATION_REQUIRED');
                    return $r+['replayed'=>true]; // Never reactivates suspended/rejected accounts.
                }
                if($u['role']!=='resident'||$u['verification_status']!=='pending'||$i['owner_session_hash']!==null
                    ||$i['workflow_state']!=='awaiting_biometrics')throw new RegistrationKycException('APPROVAL_PENDING_REQUIRED');
                $local=$this->localFacts($i,$a,$userId);
                // Local storage checks cannot be overridden by the trusted external policy resolver.
                $facts=array_merge($this->authority->facts($this->db,$i,$a),$local,
                    ['attempt_id'=>$attemptId,'context'=>$a['context']]);
                $decision=$this->policy->evaluate($facts,$a,$this->authority->now());
                if(!$decision['eligible'])return ['registration_status'=>'pending','automatic_activation'=>false,
                    'mode'=>$decision['mode'],'reasons'=>$decision['reasons']];
                $resident=$this->query('SELECT id,verification_status FROM residents WHERE user_id=? FOR UPDATE',[$userId])->fetchAll(PDO::FETCH_ASSOC);
                $linkedExisting=false;
                if($resident===[]&&$decision['mode']==='genuine'&&($facts['duplicate_account_clear']??null)===true&&is_int($facts['resident_link_id']??null)){
                    $target=$this->query('SELECT id,user_id,verification_status FROM residents WHERE id=? FOR UPDATE',[$facts['resident_link_id']])->fetch(PDO::FETCH_ASSOC);
                    if(!$target||$target['user_id']!==null||!in_array($target['verification_status'],['pending','verified'],true))throw new RegistrationKycException('APPROVAL_RESIDENT_LINK_UNCERTAIN');
                    $q=$this->query('UPDATE residents SET user_id=? WHERE id=? AND user_id IS NULL',[$userId,$target['id']]);if($q->rowCount()!==1)throw new RegistrationKycException('APPROVAL_RESIDENT_LINK_UNCERTAIN');
                    $resident=[['id'=>$target['id'],'verification_status'=>$target['verification_status']]];$linkedExisting=true;
                }
                if(count($resident)!==1||(!in_array($resident[0]['verification_status'],['pending','verified'],true))
                    ||($resident[0]['verification_status']==='verified'&&!$linkedExisting))throw new RegistrationKycException('APPROVAL_RESIDENT_LINK_UNCERTAIN');
                if(is_int($facts['resident_link_id']??null)&&(int)$resident[0]['id']!==$facts['resident_link_id'])throw new RegistrationKycException('APPROVAL_RESIDENT_LINK_UNCERTAIN');
                $log=$this->query('SELECT verification_status,user_id FROM face_verification_logs WHERE id=? FOR UPDATE',[$i['verification_log_id']])->fetch(PDO::FETCH_ASSOC);
                if(!$log||(int)$log['user_id']!==$userId||$log['verification_status']!=='pending')throw new RegistrationKycException('APPROVAL_LOG_CHANGED');
                // Recheck time AFTER potentially waiting for all final row locks.
                if(!$this->policy->evaluate($facts,$a,$this->authority->now())['eligible'])throw new RegistrationKycException('APPROVAL_EVIDENCE_EXPIRED');
                if((int)$i['current_revision']>1){
                    $body=$this->query('SELECT submitted_details_json FROM registration_intake_revisions WHERE intake_id=? AND revision=?',[$i['id'],$i['current_revision']])->fetchColumn();
                    $d=json_decode($body,true,16,JSON_THROW_ON_ERROR);$keys=['first_name','middle_name','last_name','suffix','birthdate','place_of_birth','gender','house_no','address','purok'];
                    // Only after ALL genuine/synthetic policy checks, in this SAME
                    // activation transaction. Preserve IDs and original snapshots.
                    if(!$linkedExisting)$this->query('UPDATE residents SET '.implode(',',array_map(fn($k)=>$k.'=?',$keys)).' WHERE id=? AND user_id=? AND verification_status=\'pending\'',
                        [...array_map(fn($k)=>$d[$k]??null,$keys),$resident[0]['id'],$userId]);
                    $name=implode(' ',array_filter(array_map(fn($k)=>$d[$k]??null,['first_name','middle_name','last_name','suffix']),fn($v)=>$v!==null&&$v!==''));
                    $this->query('UPDATE users SET name=? WHERE id=? AND verification_status=\'pending\'',[$name,$userId]);
                }
                if($decision['mode']==='genuine'){
                    $q=$this->query("UPDATE face_verification_logs SET verification_status='verified',liveness_passed=1,face_detected=1,match_confidence=?,reviewed_at=UTC_TIMESTAMP(),verification_notes='Server-owned calibrated KYC automatic approval' WHERE id=? AND user_id=? AND verification_status='pending'",[(int)floor($a['assessment']['face_similarity']),$i['verification_log_id'],$userId]);
                    if($q->rowCount()!==1)throw new RegistrationKycException('APPROVAL_LOG_CHANGED');
                } // Synthetic scores never enter genuine verification log columns.
                $q=$this->query("UPDATE users SET verification_status='verified',auth_version=auth_version+1,verification_updated_at=UTC_TIMESTAMP() WHERE id=? AND role='resident' AND verification_status='pending'",[$userId]);
                if($q->rowCount()!==1)throw new RegistrationKycException('APPROVAL_ACCOUNT_CHANGED');
                if($resident[0]['verification_status']==='pending'){
                    $q=$this->query("UPDATE residents SET verification_status='verified' WHERE id=? AND user_id=? AND verification_status='pending'",[$resident[0]['id'],$userId]);
                    if($q->rowCount()!==1)throw new RegistrationKycException('APPROVAL_RESIDENT_CHANGED');
                }
                $result=['schema_version'=>'registration-automatic-approval.v1','intake_id'=>$intakeId,
                    'attempt_id'=>$attemptId,'revision'=>(int)$i['current_revision'],'mode'=>$decision['mode'],
                    'registration_status'=>'verified','automatic_activation'=>true,
                    'genuine_identity_verified'=>$decision['mode']==='genuine','requires_fresh_login'=>true,
                    'policy_version'=>$facts['policy_version'],'eligibility_version'=>$facts['eligibility_version'],
                    'calibration_sha256'=>$facts['calibration_sha256'],'eligibility_sha256'=>$facts['eligibility_sha256'],
                    'approved_at'=>$this->authority->now()];
                if($decision['mode']==='genuine')$result+=array_intersect_key($facts,array_flip(['authority_receipt_sha256','request_sha256','authority_verified_at','authority_expires_at']));
                $fingerprint=hash('sha256',RegistrationIntakePersistenceData::json([$a,$facts]));
                $this->query("INSERT INTO registration_intake_operations(intake_id,revision,action,request_key_hash,payload_hash,status,started_at,completed_at,result_code,response_schema_json) VALUES(?,?,'auto_approve',UNHEX(?),UNHEX(?),'succeeded',UTC_TIMESTAMP(6),UTC_TIMESTAMP(6),?,?)",
                    [$i['id'],$i['current_revision'],$key,$fingerprint,$decision['mode']==='synthetic'?'fictional_test_account_approved':'genuine_kyc_account_approved',RegistrationIntakePersistenceData::json($result)]);
                ResidentNotificationService::queueRegistration($this->db,$intakeId,(int)$i['current_revision'],'automatically_approved');
                return $result+['replayed'=>false];
            });
        }catch(RegistrationKycException $e){throw $e;}
        catch(Throwable){throw new RegistrationKycException('APPROVAL_STORAGE_UNCONFIRMED',503);}
    }
    private function syntheticDatabase():void
    {
        if($this->authority instanceof IntakeSyntheticDatabaseAuthority){$this->authority->verifySyntheticDatabase($this->db);return;}
        // A test flag or mocked provider is insufficient. Fixed disposable namespace
        // and private datadir, never the original XAMPP/production database.
        $r=$this->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS dir,@@bind_address AS address,@@event_scheduler AS scheduler,CURRENT_USER() AS account')->fetch(PDO::FETCH_ASSOC);
        $base=strtolower(str_replace('\\','/',realpath(__DIR__.'/../.test-infrastructure')?:'UNAVAILABLE')).'/';
        $dir=strtolower(str_replace('\\','/',$r['dir']));
        if($r['db']!=='oroconnect_approval_synthetic_test'||(int)$r['port']!==33962||$r['address']!=='127.0.0.1'
            ||$r['account']!=='oro_approval_test@127.0.0.1'||$r['scheduler']!=='OFF'
            ||!str_starts_with($dir,$base)||!preg_match('~/approval-[a-f0-9]{16}/data/$~D',$dir))throw new RegistrationKycException('APPROVAL_DISPOSABLE_DATABASE_REQUIRED',503);
    }
    private function localFacts(array $i,array $a,int $user):array
    {
        $r=$this->query('SELECT * FROM registration_intake_revisions WHERE intake_id=? AND revision=? FOR UPDATE',[$i['id'],$i['current_revision']])->fetch(PDO::FETCH_ASSOC);
        $sub=$this->query("SELECT * FROM registration_intake_operations WHERE intake_id=? AND revision=? AND action='submit' AND status='succeeded' FOR UPDATE",[$i['id'],$i['current_revision']])->fetchAll(PDO::FETCH_ASSOC);
        if(!$r||$r['sealed_at']===null||$r['submitted_at']===null||count($sub)!==1)throw new RegistrationKycException('APPROVAL_SUBMISSION_REQUIRED');
        $q=$this->query('SELECT COUNT(*) FROM registration_submissions WHERE user_id=? AND verification_log_id=?',[$user,$i['verification_log_id']]);
        if((int)$q->fetchColumn()!==1)throw new RegistrationKycException('APPROVAL_SNAPSHOT_REQUIRED');
        $details=json_decode($r['submitted_details_json'],false,16,JSON_THROW_ON_ERROR);
        $valid=RegistrationIntakeFieldPolicy::validateDetails($details,null,$r['id_type'])['valid'];
        $otp=$this->query("SELECT response_schema_json FROM registration_intake_operations WHERE intake_id=? AND revision=? AND action='otp_verify' AND status='succeeded' FOR UPDATE",[$i['id'],$i['current_revision']])->fetchAll(PDO::FETCH_COLUMN);
        $otpValid=false;
        foreach($otp as $body){$o=json_decode($body,true,16,JSON_THROW_ON_ERROR);
            if(($o['verified']??null)!==true||!ctype_digit((string)($o['challenge_id']??'')))continue;
            $p=$this->query('SELECT email,verified_at,consumed_at FROM registration_email_otps WHERE id=? FOR UPDATE',[$o['challenge_id']])->fetch(PDO::FETCH_ASSOC);
            $otpValid=$otpValid||($p&&$p['email']===$details->email&&$p['verified_at']!==null&&$p['consumed_at']!==null);
        }
        $evidence=$this->query('SELECT * FROM registration_intake_evidence WHERE revision_id=? ORDER BY side FOR UPDATE',[$r['id']])->fetchAll(PDO::FETCH_ASSOC);
        $set=[];$summary=[];$bound=false;$intact=count($evidence)>0;
        foreach($evidence as $e){
            $readable=false;
            try{IdentityUploadService::verifiedEvidence($e,['intake_id'=>$i['public_id'],'revision'=>(int)$i['current_revision'],'side'=>$e['side']],$this->cipher);$readable=true;}
            catch(Throwable){/* Fail closed; no private paths or contents logged. */}
            $intact=$intact&&$e['retention_state']==='retained'&&$e['processed_at']!==null&&$readable;
            $bound=$bound||($e['public_id']===$a['context']['id_evidence_id']&&bin2hex($e['content_sha256'])===$a['context']['id_evidence_sha256']);
            $set[]=[$e['public_id'],$e['side'],bin2hex($e['content_sha256'])];
            $summary[]=['evidence_id'=>$e['public_id'],'side'=>$e['side'],'extraction_id'=>$e['extraction_id'],
                'fields'=>json_decode($e['observed_fields_json'],true,16,JSON_THROW_ON_ERROR),'issues'=>json_decode($e['issues_json'],true,16,JSON_THROW_ON_ERROR)];
        }
        $intact=$intact&&hash_equals(bin2hex($r['evidence_set_sha256']),hash('sha256',RegistrationIntakePersistenceData::json($set)))
            &&hash_equals(bin2hex($r['extraction_result_sha256']),hash('sha256',RegistrationIntakePersistenceData::json($summary)));
        return ['registration_fields_valid'=>$valid,'resident_review_confirmed'=>$r['information_confirmed_at']!==null,
            'otp_verified'=>$otpValid,'evidence_integrity_valid'=>$intact,'ownership_valid'=>$bound
                &&$a['context']['intake_id']===$i['public_id']&&$a['context']['user_id']===$user
                &&$a['context']['profile_id']===$r['profile_id']&&$a['context']['id_type']===$r['id_type']];
    }
}

/** Server completion hook: the worker assessment is followed immediately by the
 * guarded approval decision. HTTP clients cannot submit scores/eligibility flags.
 * Default policy is OFF. A failed decision leaves the existing pending/manual state. */
final class IntakeAutomaticAssessment
{
    public function __construct(private readonly RegistrationKycAssessment $assessment,
        private readonly IntakeAutomaticApproval $approval){}
    public function complete(int $owner,string $intake,string $attempt):array
    {
        $assessment=$this->assessment->assess($owner,$attempt);
        return ['assessment'=>$assessment,'approval'=>$this->approval->reconcile($owner,$intake,$attempt)];
    }
}
