<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationKycPdoStore.php';

interface RegistrationKycDeletionAuthorization
{
    /** Actual staff authorization, approved policy version, no legal hold, and
     * OWNED KYC derivative only. Never original ID/intake evidence by implication. */
    public function authorize(int $actorId,string $attemptId,string $evidenceId,string $policyVersion):void;
    /** Resolve owned private derivative and check its digest; no client file path. */
    public function eraseOwnedDerivative(string $attemptId,string $evidenceId):void;
    public function derivativeAbsent(string $attemptId,string $evidenceId):bool;
    public function now():int;
}

/** Consent withdrawal/deletion request worker; default DENY. No policy durations,
 * automatic retention sweep or filesystem implementation is invented here.
 * Reserve-before-delete and no automatic retry after uncertain external effects.
 */
final class RegistrationKycDeletion
{
    public function __construct(private readonly PDO $db,private readonly RegistrationKycDatabaseBoundary $scope,
        private readonly ?RegistrationKycDeletionAuthorization $authorization=null){}
    private function ready():void{
        if($this->authorization===null)throw new RegistrationKycException('KYC_DELETION_DISABLED',503);
        $this->scope->verify($this->db);if($this->db->inTransaction())throw new RegistrationKycException('KYC_TRANSACTION_NESTED',503);
    }
    public function request(int $actorId,string $attemptId,string $evidenceId,string $policyVersion):string
    {return RegistrationTransaction::guard($this->db,fn()=>$this->requestBody($actorId,$attemptId,$evidenceId,$policyVersion));}
    private function requestBody(int $actorId,string $attemptId,string $evidenceId,string $policyVersion):string
    {
        $this->ready();RegistrationIntakePersistenceData::hex($attemptId,32);RegistrationIntakePersistenceData::hex($evidenceId,32);
        RegistrationIntakePersistenceData::text($policyVersion,64);
        $this->authorization->authorize($actorId,$attemptId,$evidenceId,$policyVersion);
        $id=bin2hex(random_bytes(16));$this->db->beginTransaction();
        try{
            $q=$this->db->prepare('INSERT INTO registration_kyc_deletions(request_id,attempt_id,evidence_id,actor_id,policy_version,reason_code,state,requested_at) VALUES(?,?,?,?,?,?,?,?)');
            $q->execute([$id,$attemptId,$evidenceId,$actorId,$policyVersion,'authorized_derivative_deletion','requested',$this->authorization->now()]);
        }catch(Throwable){$this->db->rollBack();throw new RegistrationKycException('KYC_DELETION_REQUEST_CONFLICT');}
        try{if(!$this->db->commit())throw new RuntimeException();}catch(Throwable){throw new RegistrationKycException('KYC_DELETION_OUTCOME_UNCERTAIN',503);}return $id;
    }
    public function execute(int $actorId,string $requestId):array
    {return RegistrationTransaction::guard($this->db,fn()=>$this->executeBody($actorId,$requestId));}
    private function executeBody(int $actorId,string $requestId):array
    {
        $this->ready();RegistrationIntakePersistenceData::hex($requestId,32);$this->db->beginTransaction();
        try{
            $q=$this->db->prepare('SELECT * FROM registration_kyc_deletions WHERE request_id=? FOR UPDATE');$q->execute([$requestId]);$r=$q->fetch(PDO::FETCH_ASSOC);
            if(!$r||$r['state']!=='requested'||(int)$r['actor_id']!==$actorId)throw new RegistrationKycException('KYC_DELETION_ALREADY_RESERVED');
            $this->authorization->authorize($actorId,$r['attempt_id'],$r['evidence_id'],$r['policy_version']);
            $q=$this->db->prepare("UPDATE registration_kyc_deletions SET state='deleting' WHERE request_id=? AND state='requested'");$q->execute([$requestId]);
            if($q->rowCount()!==1)throw new RegistrationKycException('KYC_DELETION_ALREADY_RESERVED');
        }catch(Throwable $e){$this->db->rollBack();throw $e;}
        try{if(!$this->db->commit())throw new RuntimeException();}catch(Throwable){throw new RegistrationKycException('KYC_DELETION_OUTCOME_UNCERTAIN',503);}
        try{
            $this->authorization->eraseOwnedDerivative($r['attempt_id'],$r['evidence_id']);
            if(!$this->authorization->derivativeAbsent($r['attempt_id'],$r['evidence_id']))throw new RuntimeException();
            $q=$this->db->prepare("UPDATE registration_kyc_deletions SET state='deleted',completed_at=? WHERE request_id=? AND state='deleting'");
            $q->execute([$this->authorization->now(),$requestId]);if($q->rowCount()!==1)throw new RuntimeException();
            return ['request_id'=>$requestId,'state'=>'deleted','original_intake_evidence_changed'=>false];
        }catch(Throwable){
            try{$q=$this->db->prepare("UPDATE registration_kyc_deletions SET state='uncertain',completed_at=NULL WHERE request_id=? AND state='deleting'");$q->execute([$requestId]);}catch(Throwable){}
            throw new RegistrationKycException('KYC_DELETION_OUTCOME_UNCERTAIN',503);
        }
    }
}
