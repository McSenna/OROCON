<?php
declare(strict_types=1);
require_once __DIR__.'/../kyc/RegistrationKycPdoStore.php';
require_once __DIR__.'/../../helpers/credential_version.php';

/** Explicit server authority; no default genuine/production implementation.
 * Test authority MUST independently verify disposable fictional database scope.
 * Future real authority requires actual institutional/manual verification policy. */
interface LocalStaffApprovalAuthority extends RegistrationKycDatabaseBoundary
{
    public function assertSyntheticDatabase(PDO $db):void;
    public function authorizeReviewer(PDO $db,int $actor):void;
    public function facts(PDO $db,array $intake,array $attempt):array;
    public function now():int;
}

/** A manual decision over SAME A2/KYC/account tables, NOT the legacy approval path.
 * No schema change/public route. Model scores never confer approval authority. */
final class LocalStaffApproval
{
    public function __construct(private readonly PDO $db,private readonly RegistrationKycStore $store,
        private readonly LocalStaffApprovalAuthority $authority,private readonly array $policy=[]){}
    private function q(string $sql,array $args=[]):PDOStatement
    {
        if($this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql')$sql.=' FOR UPDATE';
        $s=$this->db->prepare($sql);$s->execute($args);return $s;
    }
    private function write(string $sql,array $args=[]):PDOStatement
    {$s=$this->db->prepare($sql);$s->execute($args);return $s;}
    public function decide(int $actor,array $request):array
    {
        $p=$this->policy;
        if(($p['enabled']??null)!==true||($p['synthetic_only']??null)!==true||($p['production_enabled']??null)!==false
            ||!is_int($p['expires_at']??null)||$p['expires_at']<=$this->authority->now()
            ||!is_string($p['version']??null)||!preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$p['version']))throw new RegistrationKycException('LOCAL_STAFF_APPROVAL_DISABLED',503);
        RegistrationIntakePersistenceData::keys($request,['intake_id','attempt_id','request_id','expected_version','decision','reason_code']);
        foreach(['intake_id','attempt_id','request_id']as $k)RegistrationIntakePersistenceData::hex($request[$k]??null,32);
        if(!is_int($request['expected_version']??null)||$request['expected_version']<1||!in_array($request['decision']??null,['approve','reject','keep_pending'],true)
            ||!in_array($request['reason_code']??null,['documents_and_residency_checked','additional_evidence_required','unable_to_assess','identity_mismatch','document_unverifiable','residency_not_confirmed','duplicate_account'],true)
            ||($request['decision']==='approve'&&$request['reason_code']!=='documents_and_residency_checked')
            ||($request['decision']==='reject'&&!in_array($request['reason_code'],['identity_mismatch','document_unverifiable','residency_not_confirmed','duplicate_account'],true)))throw new RegistrationKycException('LOCAL_STAFF_DECISION_INVALID');
        $this->authority->verify($this->db);$this->authority->assertSyntheticDatabase($this->db);
        return $this->store->transaction(function()use($actor,$request,$p):array{
            $this->authority->verify($this->db);$this->authority->assertSyntheticDatabase($this->db);$this->authority->authorizeReviewer($this->db,$actor);
            if(!$this->db->inTransaction())throw new RegistrationKycException('LOCAL_STAFF_TRANSACTION_REQUIRED');
            $staff=$this->q('SELECT role,verification_status FROM users WHERE id=?',[$actor])->fetch(PDO::FETCH_ASSOC);
            if(!$staff||$staff['role']!=='admin'||$staff['verification_status']!=='verified')throw new RegistrationKycException('LOCAL_STAFF_FORBIDDEN',403);
            $i=$this->q('SELECT * FROM registration_intakes WHERE public_id=?',[$request['intake_id']])->fetch(PDO::FETCH_ASSOC);
            if(!$i||(int)$i['user_id']===$actor)throw new RegistrationKycException('LOCAL_STAFF_SELF_OR_MISSING',403);
            $a=$this->store->findForIntake($request['intake_id']);
            if(!$a||$a['attempt_id']!==$request['attempt_id']||$a['user_id']!==(int)$i['user_id']||$a['context']['revision']!==(int)$i['current_revision']||($a['context']['synthetic_only']??null)!==true)throw new RegistrationKycException('LOCAL_STAFF_CONTEXT_CHANGED');
            $key=hash('sha256','local-staff-review.v1:'.$request['attempt_id']);
            $fingerprint=hash('sha256',RegistrationIntakePersistenceData::json([$actor,$request,$p['version']]));
            $old=$this->q("SELECT payload_hash,response_schema_json FROM registration_intake_operations WHERE intake_id=? AND action='staff_review' AND request_key_hash=?",[$i['id'],hex2bin($key)])->fetch(PDO::FETCH_ASSOC);
            $u=$this->q('SELECT role,verification_status,auth_version FROM users WHERE id=?',[$i['user_id']])->fetch(PDO::FETCH_ASSOC);
            if($old){
                if(!hash_equals($old['payload_hash'],hex2bin($fingerprint)))throw new RegistrationKycException('LOCAL_STAFF_REPLAY_CONFLICT');
                $receipt=json_decode($old['response_schema_json'],true,12,JSON_THROW_ON_ERROR);
                if($u['verification_status']!==$receipt['registration_status'])throw new RegistrationKycException('LOCAL_STAFF_RECONCILIATION_REQUIRED');
                return $receipt+['replayed'=>true];
            }
            if(!$u||$u['role']!=='resident'||$u['verification_status']!=='pending'||$i['owner_session_hash']!==null||$i['workflow_state']!=='awaiting_biometrics'
                ||$a['state']!=='manual_review_required'||$a['version']!==$request['expected_version'])throw new RegistrationKycException('LOCAL_STAFF_PENDING_OR_VERSION_REQUIRED');
            $epoch=CredentialVersion::normalize($u['auth_version']??null);
            if($epoch===null||($request['decision']!=='keep_pending'&&$epoch===CredentialVersion::MAX))throw new RegistrationKycException('LOCAL_STAFF_CREDENTIAL_VERSION_REQUIRED');
            $r=$this->q('SELECT * FROM registration_intake_revisions WHERE intake_id=? AND revision=?',[$i['id'],$i['current_revision']])->fetch(PDO::FETCH_ASSOC);
            if(!$r||$r['sealed_at']===null||$r['submitted_at']===null||$r['information_confirmed_at']===null)throw new RegistrationKycException('LOCAL_STAFF_IMMUTABLE_SUBMISSION_REQUIRED');
            $sub=$this->q("SELECT id FROM registration_intake_operations WHERE intake_id=? AND revision=? AND action='submit' AND status='succeeded'",[$i['id'],$i['current_revision']])->fetchAll(PDO::FETCH_COLUMN);
            if(count($sub)!==1)throw new RegistrationKycException('LOCAL_STAFF_IMMUTABLE_SUBMISSION_REQUIRED');
            $facts=$this->authority->facts($this->db,$i,$a);
            $required=['fictional_account','consent_current','evidence_integrity_valid','current_snapshot_matches'];
            if($request['decision']==='approve')$required=array_merge($required,['fields_valid','otp_verified','profile_approved','document_checked','eligibility_checked','duplicate_clear']);
            foreach($required as $k)
                if(($facts[$k]??null)!==true)throw new RegistrationKycException('LOCAL_STAFF_TRUSTED_CHECK_REQUIRED');
            if($this->authority->now()>=$p['expires_at'])throw new RegistrationKycException('LOCAL_STAFF_POLICY_EXPIRED');
            $res=$this->q('SELECT id,verification_status FROM residents WHERE user_id=?',[$i['user_id']])->fetchAll(PDO::FETCH_ASSOC);
            if(count($res)!==1||$res[0]['verification_status']!=='pending')throw new RegistrationKycException('LOCAL_STAFF_RESIDENT_LINK_REQUIRED');
            $approved=$request['decision']==='approve';
            $rejected=$request['decision']==='reject';$status=$approved?'verified':($rejected?'rejected':'pending');
            if($approved||$rejected){
                $s=$this->write("UPDATE users SET verification_status=?,auth_version=auth_version+1 WHERE id=? AND role='resident' AND verification_status='pending' AND auth_version=?",[$status,$i['user_id'],$epoch]);
                if($s->rowCount()!==1)throw new RegistrationKycException('LOCAL_STAFF_ACCOUNT_CHANGED');
                $s=$this->write("UPDATE residents SET verification_status=? WHERE id=? AND user_id=? AND verification_status='pending'",[$status,$res[0]['id'],$i['user_id']]);
                if($s->rowCount()!==1)throw new RegistrationKycException('LOCAL_STAFF_RESIDENT_CHANGED');
            }
            $receipt=['schema'=>'oroconnect.local-staff-decision.v1','intake_id'=>$i['public_id'],'attempt_id'=>$a['attempt_id'],
                'revision'=>(int)$i['current_revision'],'registration_status'=>$status,'approval_mode'=>'local_staff_review',
                'automatic_activation'=>false,'biometric_verified'=>false,'requires_fresh_login'=>$approved||$rejected,'reviewer_id'=>$actor,
                'policy_version'=>$p['version'],'reason_code'=>$request['reason_code'],'reviewed_at'=>$this->authority->now(),'synthetic_only'=>true];
            $v=$a['version'];$a['version']++;$a['state']='manual_review_pending';
            $a['review']=['reviewer_id'=>$actor,'outcome'=>$request['decision'],'reason'=>$request['reason_code'],'recorded_at'=>$receipt['reviewed_at']];
            $a['events'][]=['type'=>$approved?'local_staff_account_approved':($rejected?'local_staff_account_rejected':'local_staff_kept_pending'),'actor_id'=>$actor,'recorded_at'=>$receipt['reviewed_at']];$this->store->replace($a,$v);
            $stamp=gmdate('Y-m-d H:i:s',$receipt['reviewed_at']);
            $this->write("INSERT INTO registration_intake_operations(intake_id,revision,action,request_key_hash,payload_hash,status,started_at,completed_at,result_code,response_schema_json) VALUES(?,?,'staff_review',?,?,'succeeded',?,?,?,?)",
                [$i['id'],$i['current_revision'],hex2bin($key),hex2bin($fingerprint),$stamp,$stamp,$approved?'synthetic_staff_account_approved':($rejected?'synthetic_staff_account_rejected':'staff_kept_pending'),RegistrationIntakePersistenceData::json($receipt)]);
            return $receipt+['replayed'=>false];
        });
    }
}
