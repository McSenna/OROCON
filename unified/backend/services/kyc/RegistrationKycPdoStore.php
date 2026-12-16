<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationKycService.php';
require_once __DIR__.'/RegistrationKycEvidenceEnvelope.php';
require_once __DIR__.'/../RegistrationTransaction.php';

/** Caller-supplied trusted DB boundary; no DSN/default credentials in this class.
 * Must verify database name, datadir, endpoint and synthetic/authorized scope on
 * EVERY transaction. Current only implementation is an isolated test boundary. */
interface RegistrationKycDatabaseBoundary { public function verify(PDO $db):void; }

/** Durable implementation of the existing store, not a new intake workflow.
 * Prepared SQL, locked intake, CAS, authenticated encrypted metadata and append-only
 * audit. No raw images, OTP, account UPDATE, provider calls or deletion of files. */
final class RegistrationKycPdoStore implements RegistrationKycStore
{
    private bool $active=false;
    public function __construct(private readonly PDO $db,private readonly RegistrationKycEvidenceEnvelope $codec,
        private readonly RegistrationKycDatabaseBoundary $scope)
    {
        if($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$db->getAttribute(PDO::ATTR_EMULATE_PREPARES))throw new RegistrationKycException('KYC_DB_CONFIGURATION',503);
        $scope->verify($db);
    }
    public function transaction(callable $work):mixed
    {return RegistrationTransaction::guard($this->db,fn()=>$this->transactionBody($work));}
    private function transactionBody(callable $work):mixed
    {
        $this->scope->verify($this->db);
        if($this->active||$this->db->inTransaction())throw new RegistrationKycException('KYC_TRANSACTION_NESTED',503);
        if(!$this->db->beginTransaction())throw new RegistrationKycException('KYC_STORAGE_UNCONFIRMED',503);$this->active=true;
        try{$result=$work();}
        catch(Throwable $e){try{if(!$this->db->rollBack())throw new RuntimeException();}
            catch(Throwable){RegistrationTransaction::uncertain($this->db);throw new RegistrationKycException('KYC_STORAGE_UNCONFIRMED',503);}throw $e;}
        finally{$this->active=false;}
        try{if(!$this->db->commit())throw new RuntimeException();}
        catch(Throwable){RegistrationTransaction::uncertain($this->db);throw new RegistrationKycException('KYC_STORAGE_UNCONFIRMED',503);}
        return $result;
    }
    private function locked():void{if(!$this->active||!$this->db->inTransaction())throw new RegistrationKycException('KYC_TRANSACTION_REQUIRED',503);}
    private function query(string $sql,array $args=[]):PDOStatement{$q=$this->db->prepare($sql);$q->execute($args);return $q;}
    public function findForIntake(string $id):?array
    {
        $this->locked();RegistrationIntakePersistenceData::hex($id,32);
        // Lock the existing parent even when no attempt exists (no gap-race begin).
        $case=$this->query('SELECT id FROM registration_intakes WHERE public_id=? FOR UPDATE',[$id])->fetchColumn();
        if($case===false)return null;
        $row=$this->query('SELECT a.*,i.public_id AS intake_public FROM registration_kyc_attempts a JOIN registration_intakes i ON i.id=a.intake_id WHERE a.intake_id=? AND a.revision=i.current_revision FOR UPDATE',[$case])->fetch(PDO::FETCH_ASSOC);
        return $row===false?null:$this->decode($row);
    }
    public function find(string $id):?array
    {
        $this->locked();RegistrationIntakePersistenceData::hex($id,32);
        $row=$this->query('SELECT a.*,i.public_id AS intake_public FROM registration_kyc_attempts a JOIN registration_intakes i ON i.id=a.intake_id WHERE a.attempt_id=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);
        return $row===false?null:$this->decode($row);
    }
    public function insert(array $attempt):void
    {
        $this->locked();$this->validate($attempt);
        $c=$attempt['context'];
        $parent=$this->query("SELECT i.id FROM registration_intakes i JOIN users u ON u.id=i.user_id JOIN registration_intake_revisions r ON r.intake_id=i.id AND r.revision=i.current_revision JOIN registration_intake_evidence e ON e.revision_id=r.id WHERE i.public_id=? AND i.user_id=? AND i.current_revision=? AND i.workflow_state='awaiting_biometrics' AND u.verification_status='pending' AND e.public_id=? AND HEX(e.content_sha256)=UPPER(?) AND e.retention_state='retained' FOR UPDATE",[$c['intake_id'],$attempt['user_id'],$c['revision'],$c['id_evidence_id'],$c['id_evidence_sha256']])->fetchColumn();
        if($parent===false)throw new RegistrationKycException('KYC_STALE_INTAKE');
        $payload=$this->encode($attempt);
        try{$this->query('INSERT INTO registration_kyc_attempts(attempt_id,intake_id,user_id,revision,evidence_id,version,state,expires_at,provider_session_id,payload_envelope) VALUES(?,?,?,?,?,?,?,?,?,?)',
            [$attempt['attempt_id'],$parent,$attempt['user_id'],$c['revision'],$c['id_evidence_id'],$attempt['version'],$attempt['state'],$attempt['expires_at'],$attempt['provider_session_id']??null,$payload]);}
        catch(PDOException){throw new RegistrationKycException('KYC_ATTEMPT_ALREADY_EXISTS');}
        $this->audit($attempt,0);
    }
    public function replace(array $attempt,int $expectedVersion):void
    {
        $this->locked();$this->validate($attempt);$before=$this->find($attempt['attempt_id']);
        if($before===null||$before['version']!==$expectedVersion||$attempt['version']!==$expectedVersion+1
            ||$before['user_id']!==$attempt['user_id']||$before['context']!==$attempt['context']
            ||$before['created_at']!==$attempt['created_at']||$before['expires_at']!==$attempt['expires_at']
            ||$before['consents']!==$attempt['consents']||$before['steps']!==$attempt['steps']
            ||array_slice($attempt['events'],0,count($before['events']))!==$before['events']
            ||count($attempt['events'])!==count($before['events'])+1
            ||isset($before['provider_session_id'])&&($attempt['provider_session_id']??null)!==$before['provider_session_id'])
            throw new RegistrationKycException('KYC_STALE_ATTEMPT');
        $allowed=['capture_pending'=>['provider_creating','manual_review_required','cancelled','expired'],
            'provider_creating'=>['provider_capture_pending','manual_review_required'],
            'provider_capture_pending'=>['provider_processing','manual_review_required','cancelled','expired'],
            'provider_processing'=>['manual_review_required','assessment_complete'],
            'manual_review_required'=>['manual_review_pending'],'manual_review_pending'=>[],'cancelled'=>[],'expired'=>[],'assessment_complete'=>[]];
        $credentialReservation=$before['state']==='provider_capture_pending'&&$attempt['state']==='provider_capture_pending'
            &&end($attempt['events'])['type']==='native_credentials_issuance_reserved'
            &&count(array_filter($before['events'],fn($event)=>$event['type']==='native_credentials_issuance_reserved'))===0;
        if(!$credentialReservation&&!in_array($attempt['state'],$allowed[$before['state']]??[],true))throw new RegistrationKycException('KYC_TRANSITION_INVALID');
        $q=$this->query('UPDATE registration_kyc_attempts SET version=?,state=?,provider_session_id=?,payload_envelope=? WHERE attempt_id=? AND version=?',
            [$attempt['version'],$attempt['state'],$attempt['provider_session_id']??null,$this->encode($attempt),$attempt['attempt_id'],$expectedVersion]);
        if($q->rowCount()!==1)throw new RegistrationKycException('KYC_STALE_ATTEMPT');$this->audit($attempt,count($before['events']));
    }
    private function audit(array $a,int $offset):void
    {foreach(array_slice($a['events'],$offset) as $i=>$e)$this->query('INSERT INTO registration_kyc_audit(attempt_id,sequence_number,event_code,actor_id,recorded_at) VALUES(?,?,?,?,?)',[$a['attempt_id'],$offset+$i+1,$e['type'],$e['actor_id'],$e['recorded_at']]);}
    private function encode(array $a):string
    { $json=json_encode($a,JSON_THROW_ON_ERROR);if(strlen($json)>60000)throw new RegistrationKycException('KYC_METADATA_BOUND');return $this->codec->seal($json,$this->binding($a)); }
    private function binding(array $a):array
    {return ['user_id'=>$a['user_id'],'intake_id'=>$a['context']['intake_id'],'revision'=>$a['context']['revision'],
        'attempt_id'=>$a['attempt_id'],'evidence_id'=>$a['context']['id_evidence_id'],'purpose'=>'provider_assessment'];}
    private function decode(array $r):array
    {
        $b=['user_id'=>(int)$r['user_id'],'context'=>['intake_id'=>$r['intake_public'],'revision'=>(int)$r['revision'],'id_evidence_id'=>$r['evidence_id']],'attempt_id'=>$r['attempt_id']];
        $a=json_decode($this->codec->open($r['payload_envelope'],$this->binding($b)),true,32,JSON_THROW_ON_ERROR);$this->validate($a);
        if($a['version']!==(int)$r['version']||$a['state']!==$r['state']||$a['expires_at']!==(int)$r['expires_at']
            ||($a['provider_session_id']??null)!==$r['provider_session_id'])throw new RegistrationKycException('KYC_STORAGE_UNCONFIRMED',503);
        return $a;
    }
    private function validate(array $a):void
    {
        RegistrationIntakePersistenceData::keys($a,['attempt_id','user_id','context','version','state','created_at','expires_at','nonce_sha256','request_hashes','steps','consents','capture','events','review','provider_session_id','assessment','manual_reason']);
        RegistrationIntakePersistenceData::hex($a['attempt_id']??null,32);
        $c=$a['context']??[];RegistrationIntakePersistenceData::keys($c,['intake_id','user_id','revision','id_type','profile_id','id_evidence_id','id_evidence_sha256','registration_status','workflow_state','synthetic_only']);
        RegistrationIntakePersistenceData::hex($c['intake_id']??null,32);RegistrationIntakePersistenceData::hex($c['id_evidence_id']??null,32);RegistrationIntakePersistenceData::hex($c['id_evidence_sha256']??null,64);
        if(!is_int($a['user_id']??null)||$a['user_id']<1||($c['user_id']??null)!==$a['user_id']||!is_int($c['revision']??null)||$c['revision']<1
            ||!is_int($a['version']??null)||$a['version']<1||!is_int($a['created_at']??null)||!is_int($a['expires_at']??null)||$a['created_at']<1||$a['expires_at']<=$a['created_at']
            ||!is_array($a['events']??null)||!array_is_list($a['events'])||count($a['events'])<1||count($a['events'])>128)
            throw new RegistrationKycException('KYC_METADATA_INVALID');
        foreach($a['events'] as $e){RegistrationIntakePersistenceData::keys($e,['type','actor_id','recorded_at']);
            if(!is_string($e['type']??null)||!preg_match('/^[a-z][a-z0-9_]{0,79}$/D',$e['type'])||!is_int($e['actor_id']??null)||$e['actor_id']<1||!is_int($e['recorded_at']??null)||$e['recorded_at']<1)
                throw new RegistrationKycException('KYC_AUDIT_INVALID');}
    }
}
