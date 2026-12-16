<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationKycAssessment.php';
require_once __DIR__.'/RegistrationKycPdoStore.php';

/** Compose with the EXISTING authenticated PHP session principal, never JSON owner
 * or role fields. Explicit server policy and B2 derivative resolvers; deny defaults.
 * No HTTP route, authentication replacement, private-path disclosure or user writes.
 */
final class RegistrationKycPdoBoundary implements RegistrationKycGenuineDevelopmentBoundary,RegistrationKycReviewBoundary
{
    public function __construct(private readonly PDO $db,private readonly RegistrationKycDatabaseBoundary $scope,
        private readonly int $principalId,private readonly array $configuration=[],
        private readonly ?Closure $portraitResolver=null,private readonly ?Closure $captureResolver=null){}
    public function assertSyntheticDevelopment():void
    {
        $this->scope->verify($this->db);
        if(($this->configuration['mode']??null)!=='synthetic'||($this->configuration['synthetic_authorized']??null)!==true)
            throw new RegistrationKycException('KYC_REAL_DATA_DISABLED',503);
    }
    public function assertGenuineDevelopmentAuthorized():void
    {
        $this->scope->verify($this->db);
        if(($this->configuration['mode']??null)!=='genuine-development'||($this->configuration['genuine_data_and_charges_authorized']??null)!==true
            ||!is_string($this->configuration['authorization_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$this->configuration['authorization_sha256']))
            throw new RegistrationKycException('KYC_GENUINE_DEVELOPMENT_NOT_AUTHORIZED',503);
    }
    public function ownedPendingIntake(int $userId,string $intakeId):array
    {
        $this->scope->verify($this->db);RegistrationIntakePersistenceData::hex($intakeId,32);
        if($userId<1||$userId!==$this->principalId)throw new RegistrationKycException('KYC_INTAKE_NOT_FOUND',404);
        return $this->fetchPending($userId,$intakeId);
    }
    public function reviewPendingIntake(int $ownerId,string $intakeId):array
    {
        $this->requireReviewer($this->principalId);RegistrationIntakePersistenceData::hex($intakeId,32);
        return $this->fetchPending($ownerId,$intakeId);
    }
    private function fetchPending(int $userId,string $intakeId):array
    {
        $q=$this->db->prepare("SELECT i.public_id,i.user_id,i.current_revision,i.workflow_state,u.verification_status,r.id_type,r.profile_id,e.side,e.public_id AS evidence_id,LOWER(HEX(e.content_sha256)) AS evidence_sha256 FROM registration_intakes i JOIN users u ON u.id=i.user_id JOIN registration_intake_revisions r ON r.intake_id=i.id AND r.revision=i.current_revision JOIN registration_intake_evidence e ON e.revision_id=r.id WHERE i.public_id=? AND i.user_id=? AND i.owner_session_hash IS NULL AND e.retention_state='retained'");
        $q->execute([$intakeId,$userId]);$all=$q->fetchAll(PDO::FETCH_ASSOC);$rows=[];
        foreach($all as $r){$p=$this->configuration['approved_profiles'][$r['id_type'].':'.$r['profile_id']]??[];
            $side=($this->configuration['mode']??null)==='synthetic'?'front':($p['side']??null);if($r['side']===$side)$rows[]=$r;}
        if(count($rows)!==1)throw new RegistrationKycException('KYC_INTAKE_NOT_FOUND',404);$r=$rows[0];
        return ['intake_id'=>$r['public_id'],'user_id'=>(int)$r['user_id'],'revision'=>(int)$r['current_revision'],
            'id_type'=>$r['id_type'],'profile_id'=>$r['profile_id'],'id_evidence_id'=>$r['evidence_id'],
            'id_evidence_sha256'=>$r['evidence_sha256'],'registration_status'=>$r['verification_status'],
            'workflow_state'=>$r['workflow_state'],'synthetic_only'=>($this->configuration['mode']??null)==='synthetic'];
    }
    public function notice(string $purpose):array
    {
        if(!in_array($purpose,RegistrationKycService::PURPOSES,true))throw new RegistrationKycException('KYC_NOTICE_UNAVAILABLE',503);
        $n=$this->configuration['notices'][$purpose]??null;
        if(!is_array($n)||!is_string($n['version']??null)||!is_string($n['sha256']??null))throw new RegistrationKycException('KYC_NOTICE_UNAVAILABLE',503);
        return $n;
    }
    public function now():int{return time();}
    public function ownedPortrait(int $userId,array $context):array
    {
        $this->authorizeProviderProcessing($userId,$context);
        if($this->portraitResolver===null)throw new RegistrationKycException('KYC_PORTRAIT_DISABLED',503);
        return ($this->portraitResolver)($userId,$context);
    }
    public function authorizeProviderProcessing(int $userId,array $context):void
    {
        if($userId!==$this->principalId)throw new RegistrationKycException('KYC_INTAKE_NOT_FOUND',404);
        if(($this->configuration['mode']??null)==='synthetic')$this->assertSyntheticDevelopment();else $this->assertGenuineDevelopmentAuthorized();
        if(($this->configuration['provider_processing_authorized']??null)!==true)throw new RegistrationKycException('KYC_PROVIDER_CONSENT_REQUIRED',403);
        if($this->ownedPendingIntake($userId,$context['intake_id'])!==$context)throw new RegistrationKycException('KYC_STALE_INTAKE');
    }
    public function genuineProfileApproved(string $type,string $profile):bool
    {
        $approved=$this->configuration['approved_profiles'][$type.':'.$profile]??null;
        return in_array($type,['national_id','postal_id','drivers_license'],true)&&is_array($approved)
            &&($approved['layout_approved']??null)===true&&is_string($approved['validation_sha256']??null)
            &&preg_match('/^[a-f0-9]{64}$/D',$approved['validation_sha256'])===1;
    }
    public function ownedCapture(int $userId,string $attemptId,string $evidenceId):array
    {
        $this->assertSyntheticDevelopment();
        if($userId!==$this->principalId||$this->captureResolver===null)throw new RegistrationKycException('KYC_CAPTURE_OWNERSHIP',404);
        return ($this->captureResolver)($userId,$attemptId,$evidenceId);
    }
    public function requireReviewer(int $reviewerId):void
    {
        $this->scope->verify($this->db);
        $q=$this->db->prepare('SELECT role,verification_status FROM users WHERE id=?');$q->execute([$this->principalId]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if($reviewerId!==$this->principalId||!$row||$row['role']!=='admin'||$row['verification_status']!=='verified'||($this->configuration['manual_review_authorized']??null)!==true)
            throw new RegistrationKycException('KYC_REVIEW_FORBIDDEN',403);
    }
}
