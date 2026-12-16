<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../../services/kyc/RegistrationKycService.php';

/** Synthetic metadata-only adapters. NEVER production consent, media or auth. */
final class KycSyntheticBoundary implements RegistrationKycBoundary
{
    public bool $allow=true;
    public int $time=1796000000;
    public array $context;
    public array $captureOverrides=[];
    public array $noticeOverrides=[];
    public function __construct()
    {
        $this->context=['intake_id'=>str_repeat('a',32),'user_id'=>4,'revision'=>1,'id_type'=>'national_id',
            'profile_id'=>'synthetic-national-front','id_evidence_id'=>str_repeat('b',32),
            'id_evidence_sha256'=>hash('sha256','FICTIONAL ID PLACEHOLDER, NO FACE'),
            'registration_status'=>'pending','workflow_state'=>'awaiting_biometrics','synthetic_only'=>true];
    }
    public function assertSyntheticDevelopment():void
    {if(!$this->allow)throw new RegistrationKycException('KYC_REAL_DATA_DISABLED',503);}
    public function ownedPendingIntake(int $userId,string $intakeId):array
    {
        if($userId!==$this->context['user_id']||$intakeId!==$this->context['intake_id'])throw new RegistrationKycException('KYC_INTAKE_NOT_FOUND',404);
        return $this->context;
    }
    public function notice(string $purpose):array
    {return $this->noticeOverrides[$purpose]??['version'=>'synthetic-'.$purpose.'-v1','sha256'=>hash('sha256','SYNTHETIC TEST ONLY, NOT LEGAL NOTICE:'.$purpose)];}
    public function now():int{return $this->time;}
    public function ownedCapture(int $userId,string $attemptId,string $evidenceId):array
    {
        if($evidenceId!==str_repeat('c',32))throw new RegistrationKycException('KYC_CAPTURE_OWNERSHIP',404);
        return array_replace(['evidence_id'=>$evidenceId,'attempt_id'=>$attemptId,'user_id'=>$userId,
            'sha256'=>hash('sha256','SYNTHETIC NON-BIOMETRIC CAPTURE PLACEHOLDER'),
            'mime'=>'image/png','byte_count'=>68,'synthetic_only'=>true],$this->captureOverrides);
    }
    public function requireReviewer(int $reviewerId):void
    {if($reviewerId!==2)throw new RegistrationKycException('KYC_REVIEW_FORBIDDEN',403);}
}

final class KycMemoryStore implements RegistrationKycStore
{
    public array $rows=[];
    public string $fault='';
    private bool $active=false;
    public function transaction(callable $work):mixed
    {
        if($this->active)throw new LogicException('NESTED_TEST_TRANSACTION');
        $before=$this->rows;$this->active=true;
        try{$value=$work();if($this->fault==='commit')throw new RuntimeException('SYNTHETIC COMMIT FAULT');return $value;}
        catch(Throwable $e){$this->rows=$before;throw $e;}
        finally{$this->active=false;}
    }
    private function locked():void{if(!$this->active)throw new LogicException('TEST_TRANSACTION_REQUIRED');}
    public function findForIntake(string $id):?array
    {$this->locked();foreach($this->rows as $row)if($row['context']['intake_id']===$id)return $row;return null;}
    public function find(string $id):?array{$this->locked();return $this->rows[$id]??null;}
    public function insert(array $row):void
    {
        $this->locked();if($this->findForIntake($row['context']['intake_id'])!==null)throw new RegistrationKycException('KYC_ATTEMPT_ALREADY_EXISTS');
        $this->rows[$row['attempt_id']]=$row;
        if($this->fault==='insert')throw new RuntimeException('SYNTHETIC INSERT FAULT');
    }
    public function replace(array $row,int $version):void
    {
        $this->locked();
        if($this->fault==='cas'||($this->rows[$row['attempt_id']]['version']??null)!==$version)throw new RegistrationKycException('KYC_STALE_ATTEMPT');
        $this->rows[$row['attempt_id']]=$row;
        if($this->fault==='audit')throw new RuntimeException('SYNTHETIC AUDIT FAULT');
    }
}
