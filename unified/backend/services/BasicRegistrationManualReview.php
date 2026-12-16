<?php
declare(strict_types=1);
require_once __DIR__.'/BasicRegistrationCapabilities.php';
require_once __DIR__.'/RegistrationIntakeRepository.php';
require_once __DIR__.'/RegistrationIntakeEmailVerification.php';
require_once __DIR__.'/RegistrationMasterlistLock.php';
require_once __DIR__.'/IdentityUploadService.php';
require_once __DIR__.'/VerificationService.php';

interface BasicRegistrationReviewAuthority
{
    /** Recheck database/private policy binding; never accepts a client flag. */
    public function assertBoundary(PDO $db):void;
    public function capabilities():BasicRegistrationCapabilities;
    public function authorizeReviewer(PDO $db,int $actor):void;
    /** Real retained authenticated encryption/content/consent checks,not a boolean from JSON. */
    public function verifyEvidence(PDO $db,array $intake,array $revision):void;
}

/** Independent manual path. No face provider,score,automatic approval or legacy bypass. */
final class BasicRegistrationManualReview
{
    private readonly RegistrationIntakeRepository $repo;
    public function __construct(private readonly PDO $db,RegistrationIntakePersistenceData $codec,private readonly BasicRegistrationReviewAuthority $authority)
    {$this->repo=new RegistrationIntakeRepository($db,$codec);}
    private function q(string $sql,array $params=[]):PDOStatement{$q=$this->db->prepare($sql);$q->execute($params);return $q;}
    private static function fail(string $code,int $status=409):never{throw new RegistrationIntakePersistenceException($code,$status);}
    /** Assigned-reviewer metadata only. Candidate IDs are never caller supplied. */
    public function context(int $actor,string $id):array
    {
        RegistrationIntakePersistenceData::hex($id,32);$this->boundary($actor);
        return $this->repo->transaction(function()use($actor,$id):array{
            $this->authority->authorizeReviewer($this->db,$actor);
            $admin=$this->q('SELECT role,verification_status FROM users WHERE id=? FOR UPDATE',[$actor])->fetch(PDO::FETCH_ASSOC);
            if(!$admin||$admin['role']!=='admin'||$admin['verification_status']!=='verified')self::fail('BASIC_REVIEW_FORBIDDEN',403);
            $i=$this->q('SELECT i.*,u.verification_status AS account_status FROM registration_intakes i JOIN users u ON u.id=i.user_id WHERE i.public_id=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);
            if(!$i||(int)$i['user_id']===$actor)self::fail('INTAKE_NOT_FOUND',404);
            $r=$this->q('SELECT * FROM registration_intake_revisions WHERE intake_id=? AND revision=? AND sealed_at IS NOT NULL',[$i['id'],$i['current_revision']])->fetch(PDO::FETCH_ASSOC);
            if(!$r)self::fail('BASIC_REVIEW_SEALED_SNAPSHOT_REQUIRED');
            $details=json_decode($r['submitted_details_json'],true,16,JSON_THROW_ON_ERROR);
            $match=ResidentMatchingService::classifyForRegistration($this->db,$details);$candidate=null;
            if($match['classification']===ResidentMatchingService::POSSIBLE_MATCH&&count($match['candidates'])===1){
                $c=$this->q("SELECT id,first_name,middle_name,last_name,suffix,birthdate FROM residents WHERE id=? AND user_id IS NULL AND masterlist_status='active'",[$match['candidates'][0]['id']])->fetch(PDO::FETCH_ASSOC);
                if($c){$c['id']=(int)$c['id'];$candidate=$c;}
            }
            $e=$this->q("SELECT public_id AS evidence_id,side,mime,retention_state FROM registration_intake_evidence WHERE revision_id=? ORDER BY side",[$r['id']])->fetchAll(PDO::FETCH_ASSOC);
            require_once __DIR__.'/RegistrationManualPhoto.php';
            $photo=RegistrationManualPhoto::snapshot($this->db,$r,$id,false);
            $history=$this->q("SELECT revision,result_code,completed_at FROM registration_intake_operations WHERE intake_id=? AND action='basic_manual_review' AND status='succeeded' ORDER BY id",[$i['id']])->fetchAll(PDO::FETCH_ASSOC);
            VerificationService::auditLogStrict($this->db,'basic_registration_review_opened',$actor,(int)$i['user_id'],['intake_id'=>$id,'revision'=>(int)$i['current_revision']]);
            return ['intake_id'=>$id,'revision'=>(int)$i['current_revision'],'registration_status'=>$i['account_status'],
                'manual_review_available'=>$i['account_status']==='pending'&&in_array($i['workflow_state'],['awaiting_biometrics','admin_review'],true),
                'masterlist_classification'=>$match['classification'],'candidate'=>$candidate,'evidence'=>$e,'history'=>$history,
                'automatic_identity_approval'=>false,'facial_comparison_required'=>false,'manual_photo'=>$photo];
        });
    }
    public static function validate(array $r):array
    {
        $keys=['intake_id','revision','request_id','decision','reason','resident_id','identity_document_reviewed','residency_verified','masterlist_match_confirmed'];
        if(array_diff(array_keys($r),array_merge($keys,['manual_photo_reviewed']))!==[]||array_diff($keys,array_keys($r))!==[]
            ||(isset($r['manual_photo_reviewed'])&&!is_bool($r['manual_photo_reviewed'])))self::fail('BASIC_REVIEW_FIELDS_INVALID',422);
        foreach(['intake_id','request_id']as $key)try{RegistrationIntakePersistenceData::hex($r[$key],32);}catch(Throwable){self::fail('BASIC_REVIEW_FIELDS_INVALID',422);}
        if(!is_int($r['revision'])||$r['revision']<1||!in_array($r['decision'],['approve','reject'],true)
            ||!is_string($r['reason'])||preg_match('//u',$r['reason'])!==1||trim($r['reason'])===''||mb_strlen($r['reason'])>1000
            ||!is_bool($r['identity_document_reviewed'])||!is_bool($r['residency_verified'])||!is_bool($r['masterlist_match_confirmed']))self::fail('BASIC_REVIEW_FIELDS_INVALID',422);
        if($r['decision']==='approve'&&(!is_int($r['resident_id'])||$r['resident_id']<1||!$r['identity_document_reviewed']||!$r['residency_verified']||!$r['masterlist_match_confirmed']))self::fail('BASIC_REVIEW_ATTESTATIONS_REQUIRED',422);
        if($r['decision']==='reject'&&$r['resident_id']!==null)self::fail('BASIC_REJECTION_MUST_NOT_LINK_RESIDENT',422);
        $r['reason']=trim($r['reason']);return $r;
    }
    public function decide(int $actor,array $request):array
    {
        $r=self::validate($request);$this->boundary($actor);
        return RegistrationTransaction::guard($this->db,function()use($actor,$r):array{
            $this->boundary($actor);
            // Acquire the existing import/name locks BEFORE any row transaction.
            $row=$this->q('SELECT r.submitted_details_json FROM registration_intakes i JOIN registration_intake_revisions r ON r.intake_id=i.id AND r.revision=i.current_revision WHERE i.public_id=?',[$r['intake_id']])->fetchColumn();
            if(!is_string($row))self::fail('INTAKE_NOT_FOUND',404);
            $details=json_decode($row,true,16,JSON_THROW_ON_ERROR);
            $locks=RegistrationMasterlistLock::acquire($this->db,(string)$this->db->query('SELECT DATABASE()')->fetchColumn(),$details);
            try{return $this->repo->transaction(function()use($actor,$r,$details):array{
                $this->boundary($actor);$this->authority->authorizeReviewer($this->db,$actor);
                $admin=$this->q('SELECT role,verification_status FROM users WHERE id=? FOR UPDATE',[$actor])->fetch(PDO::FETCH_ASSOC);
                if(!$admin||$admin['role']!=='admin'||$admin['verification_status']!=='verified')self::fail('BASIC_REVIEW_FORBIDDEN',403);
                $i=$this->q('SELECT * FROM registration_intakes WHERE public_id=? FOR UPDATE',[$r['intake_id']])->fetch(PDO::FETCH_ASSOC);
                if(!$i||$i['user_id']===null)self::fail('INTAKE_NOT_FOUND',404);
                $owner=(int)$i['user_id'];if($owner===$actor)self::fail('BASIC_SELF_APPROVAL_FORBIDDEN',403);
                $payload=hash('sha256',RegistrationIntakePersistenceData::json([$actor,$r]));
                $old=$this->q("SELECT payload_hash,response_schema_json FROM registration_intake_operations WHERE intake_id=? AND action='basic_manual_review' AND request_key_hash=UNHEX(?) FOR UPDATE",[$i['id'],hash('sha256',$r['request_id'])])->fetch(PDO::FETCH_ASSOC);
                $user=$this->q('SELECT role,verification_status,auth_version,email FROM users WHERE id=? FOR UPDATE',[$owner])->fetch(PDO::FETCH_ASSOC);
                if($old){
                    if(!hash_equals(bin2hex($old['payload_hash']),$payload))self::fail('INTAKE_IDEMPOTENCY_CONFLICT');
                    $result=json_decode($old['response_schema_json'],true,16,JSON_THROW_ON_ERROR);
                    if(!$user||$user['verification_status']!==$result['registration_status']||(int)$i['current_revision']!==$r['revision'])self::fail('BASIC_REVIEW_OUTCOME_CHANGED');
                    return $result+['replayed'=>true];
                }
                if(!$user||$user['role']!=='resident'||$user['verification_status']!=='pending'||(int)$i['current_revision']!==$r['revision']||$i['owner_session_hash']!==null||!in_array($i['workflow_state'],['awaiting_biometrics','admin_review'],true))self::fail('BASIC_REVIEW_PENDING_REVISION_REQUIRED');
                $rev=$this->q('SELECT * FROM registration_intake_revisions WHERE intake_id=? AND revision=? FOR UPDATE',[$i['id'],$r['revision']])->fetch(PDO::FETCH_ASSOC);
                if(!$rev||$rev['sealed_at']===null||$rev['submitted_at']===null||$rev['information_confirmed_at']===null||json_decode($rev['submitted_details_json'],true,16,JSON_THROW_ON_ERROR)!==$details)self::fail('BASIC_REVIEW_SEALED_SNAPSHOT_REQUIRED');
                if(!$this->authority->capabilities()->accepts($rev['id_type']))self::fail('BASIC_REVIEW_PROFILE_NOT_APPROVED',403);
                $log=$this->q('SELECT * FROM face_verification_logs WHERE id=? FOR UPDATE',[$i['verification_log_id']])->fetch(PDO::FETCH_ASSOC);
                $latest=$this->q('SELECT id FROM face_verification_logs WHERE user_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE',[$owner])->fetchColumn();
                if(!$log||(int)$log['user_id']!==$owner||(int)$latest!==(int)$log['id']||!in_array($log['verification_status'],['pending','under_review'],true))self::fail('BASIC_REVIEW_LOG_CHANGED');
                $residentId=null;
                if($r['decision']==='approve'){
                    if(RegistrationIntakeEmailVerification::forRevision($this->db,(int)$i['id'],$r['revision'],$details['email']??null)!==true||$user['email']!==($details['email']??null))self::fail('BASIC_REVIEW_EMAIL_PROOF_REQUIRED');
                    $this->authority->verifyEvidence($this->db,$i,$rev);
                    require_once __DIR__.'/RegistrationManualPhoto.php';
                    $photo=RegistrationManualPhoto::snapshot($this->db,$rev,$r['intake_id']);
                    if($photo!==null&&($r['manual_photo_reviewed']??null)!==true)self::fail('BASIC_MANUAL_PHOTO_REVIEW_REQUIRED',422);
                    $match=ResidentMatchingService::classifyForRegistration($this->db,$details);
                    if($match['classification']!==ResidentMatchingService::POSSIBLE_MATCH||count($match['candidates'])!==1||(int)$match['candidates'][0]['id']!==$r['resident_id'])self::fail('BASIC_REVIEW_MASTERLIST_UNCERTAIN');
                    $linked=$this->q('SELECT * FROM residents WHERE user_id=? FOR UPDATE',[$owner])->fetchAll(PDO::FETCH_ASSOC);
                    $provisional=null;
                    if($linked!==[]){
                        // Unmatched intake creates one pending applicant profile.
                        // It must not make later authorized Masterlist linking
                        // impossible, or be mistaken for a second official link.
                        if(count($linked)!==1||$linked[0]['record_source']!=='online_registration'||$linked[0]['verification_status']!=='pending')self::fail('BASIC_REVIEW_EXISTING_RESIDENT_LINK');
                        $provisional=$linked[0];
                        foreach(['document_requests','appointments','complaints']as $table)
                            if((int)$this->q('SELECT COUNT(*) FROM '.$table.' WHERE resident_id=?',[$provisional['id']])->fetchColumn()!==0)self::fail('BASIC_REVIEW_EXISTING_RESIDENT_LINK');
                    }
                    $target=$this->q('SELECT * FROM residents WHERE id=? FOR UPDATE',[$r['resident_id']])->fetch(PDO::FETCH_ASSOC);
                    if(!$target||$target['user_id']!==null||$target['masterlist_status']!=='active'||!in_array($target['verification_status'],['pending','verified'],true)||!in_array($target['record_source'],ResidentMatchingService::OFFICIAL_RECORD_SOURCES,true)
                        ||(is_string($target['birthdate']??null)&&$target['birthdate']!==''&&$target['birthdate']!==($details['birthdate']??null)))self::fail('BASIC_REVIEW_MASTERLIST_UNCERTAIN');
                    $this->boundary($actor);$this->authority->authorizeReviewer($this->db,$actor);
                    if($provisional!==null){
                        if($this->q("UPDATE residents SET user_id=NULL,masterlist_status='inactive' WHERE id=? AND user_id=? AND record_source='online_registration' AND verification_status='pending'",[$provisional['id'],$owner])->rowCount()!==1)self::fail('BASIC_REVIEW_LINK_CHANGED');
                        VerificationService::auditLogStrict($this->db,'registration_provisional_profile_reconciled',$actor,$owner,['intake_id'=>$r['intake_id'],'retained_provisional_resident_id'=>(int)$provisional['id'],'official_resident_id'=>$r['resident_id']]);
                    }
                    if($this->q("UPDATE residents SET user_id=?,verification_status='verified' WHERE id=? AND user_id IS NULL AND verification_status IN ('pending','verified')",[$owner,$r['resident_id']])->rowCount()!==1)self::fail('BASIC_REVIEW_LINK_CHANGED');
                    // Only account ownership and the reviewed verification state
                    // change;official names/address/source/masterlist stay intact.
                    $residentId=$r['resident_id'];
                }
                $approved=$r['decision']==='approve';$status=$approved?'verified':'rejected';$logStatus=$approved?'manually_approved':'manually_rejected';
                $this->boundary($actor);
                if($this->q('UPDATE users SET verification_status=?,auth_version=auth_version+1,verification_updated_at=UTC_TIMESTAMP() WHERE id=? AND role=\'resident\' AND verification_status=\'pending\'',[$status,$owner])->rowCount()!==1)self::fail('BASIC_REVIEW_ACCOUNT_CHANGED');
                $this->q('UPDATE face_verification_logs SET verification_status=?,reviewed_by=?,reviewed_at=UTC_TIMESTAMP(),review_notes=?,matched_resident_id=? WHERE id=?',[$logStatus,$actor,$r['reason'],$residentId,$log['id']]);
                // No selfie,liveness,face_detected or match_confidence value is fabricated.
                $this->q('UPDATE registration_intakes SET workflow_state=?,updated_at=UTC_TIMESTAMP(6) WHERE id=?',[$approved?'admin_review':'rejected',$i['id']]);
                $result=['schema_version'=>'basic-registration-review.v1','intake_id'=>$r['intake_id'],'revision'=>$r['revision'],'registration_status'=>$status,'workflow_state'=>$approved?'admin_review':'rejected','automatic_activation'=>false,'manual_decision'=>true,'biometric_verification_performed'=>false,'requires_fresh_login'=>true,'policy_version'=>$this->authority->capabilities()->version()];
                $this->q("INSERT INTO registration_intake_operations(intake_id,revision,action,request_key_hash,payload_hash,status,started_at,completed_at,result_code,response_schema_json) VALUES(?,?,'basic_manual_review',UNHEX(?),UNHEX(?),'succeeded',UTC_TIMESTAMP(6),UTC_TIMESTAMP(6),?,?)",[$i['id'],$r['revision'],hash('sha256',$r['request_id']),$payload,$approved?'basic_manually_approved':'basic_manually_rejected',RegistrationIntakePersistenceData::json($result)]);
                VerificationService::logReviewAuditStrict($this->db,(int)$log['id'],$actor,$approved?'basic_registration_approved':'basic_registration_rejected',$log['verification_status'],$logStatus,$r['reason']);
                VerificationService::auditLogStrict($this->db,'basic_registration_manual_decision',$actor,$owner,['intake_id'=>$r['intake_id'],'revision'=>$r['revision'],'decision'=>$r['decision'],'resident_id'=>$residentId,'policy_version'=>$result['policy_version'],'biometric_verification_performed'=>false]);
                $this->q('INSERT INTO user_notifications(user_id,title,message) VALUES(?,?,?)',[$owner,$approved?'Registration approved':'Registration reviewed',$approved?'Authorized staff approved your registration. Sign in again to access permitted resident services.':'Authorized staff rejected your registration. Contact the barangay office through its approved assistance channel.']);
                if($approved){require_once __DIR__.'/ServiceSmsOutbox.php';ServiceSmsOutbox::registrationApproved($this->db,$actor,$r['intake_id'],$r['revision']);}
                return $result+['replayed'=>false];
            });}finally{if(!RegistrationMasterlistLock::release($this->db,$locks))self::fail('RECONCILIATION_REQUIRED',503);}
        });
    }
    private function boundary(int $actor):void
    {
        $this->authority->assertBoundary($this->db);$this->authority->capabilities()->assertCurrent();
        try{$this->authority->capabilities()->assertReviewer($actor);}catch(RuntimeException){self::fail('BASIC_REVIEW_FORBIDDEN',403);}
    }
}
