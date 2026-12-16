<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeSubmissionAuthorization.php';
require_once __DIR__.'/RegistrationIntakeRepository.php';
require_once __DIR__.'/VerificationService.php';
require_once __DIR__.'/RegistrationIntakeEmailVerification.php';

/** Non-decision E review model/escaped preview with access audit, not a route/approval handler. */
class RegistrationIntakeAdminQueue
{
    private readonly RegistrationIntakeRepository $repo;
    public function __construct(private readonly PDO $db,private readonly RegistrationIntakePersistenceData $codec,
        private readonly ?RegistrationIntakeSubmissionAuthorization $authorization=null)
    {$this->repo=new RegistrationIntakeRepository($db,$codec);}
    /** Production integration MUST retain the existing authenticated-session guard. */
    protected function authenticatedAdmin():array
    {require_once __DIR__.'/../helpers/admin.php';return oroconnect_require_admin();}
    private function boundary():int
    {
        if($this->authorization===null)throw new RegistrationIntakePersistenceException('INTAKE_ADMIN_QUEUE_DISABLED',503);
        $this->authorization->assertBoundary($this->db);$actor=$this->authenticatedAdmin();
        if(!is_int($actor['id']??null) || ($actor['role']??null)!=='admin')throw new RegistrationIntakePersistenceException('INTAKE_ADMIN_REQUIRED',403);
        if($this->authorization instanceof BasicRegistrationReviewAuthority)$this->authorization->authorizeReviewer($this->db,$actor['id']);
        return $actor['id'];
    }
    public function list(int $limit=50):array
    {
        $actor=$this->boundary();if($limit<1 || $limit>50)throw new InvalidArgumentException('INTAKE_QUEUE_LIMIT');
        return $this->repo->transaction(function()use($actor,$limit):array{
            $this->lockActor($actor);
            $q=$this->db->prepare("SELECT i.public_id AS intake_id,i.current_revision AS revision,i.workflow_state,u.verification_status AS registration_status,r.submitted_at,
                    COALESCE((SELECT l.verification_status FROM face_verification_logs l WHERE l.user_id=u.id ORDER BY l.id DESC LIMIT 1),'pending') AS approval_method
                    FROM registration_intakes i JOIN users u ON u.id=i.user_id JOIN registration_intake_revisions r ON r.intake_id=i.id AND r.revision=i.current_revision
                    WHERE u.role='resident' AND u.verification_status IN ('pending','verified','rejected')
                      AND i.workflow_state IN ('awaiting_biometrics','admin_review','auto_approved','rejected')
                      AND r.sealed_at IS NOT NULL
                    ORDER BY i.id DESC LIMIT ?");$q->bindValue(1,$limit,PDO::PARAM_INT);$q->execute();return $q->fetchAll(PDO::FETCH_ASSOC);
        });
    }
    public function detail(string $id):array
    {
        $actor=$this->boundary();RegistrationIntakePersistenceData::hex($id,32);
        return $this->repo->transaction(function()use($actor,$id):array{
            $this->lockActor($actor);$q=$this->db->prepare('SELECT * FROM registration_intakes WHERE public_id=? AND user_id IS NOT NULL FOR UPDATE');$q->execute([$id]);$case=$q->fetch(PDO::FETCH_ASSOC);
            if(!$case)throw new RegistrationIntakePersistenceException('INTAKE_NOT_FOUND',404);
            $q=$this->db->prepare('SELECT verification_status FROM users WHERE id=? FOR UPDATE');$q->execute([$case['user_id']]);$status=$q->fetchColumn();
            $q=$this->db->prepare('SELECT revision,submitted_details_json,extraction_summary_json,corrections_json,upload_consent_json,submission_consent_json,submitted_at FROM registration_intake_revisions WHERE intake_id=? AND sealed_at IS NOT NULL ORDER BY revision');$q->execute([$case['id']]);$revisions=[];
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
                $revisions[]=['revision'=>(int)$row['revision'],'details'=>json_decode($row['submitted_details_json'],true,16,JSON_THROW_ON_ERROR),'observations'=>json_decode($row['extraction_summary_json'],true,16,JSON_THROW_ON_ERROR),'corrections'=>json_decode($row['corrections_json'],true,16,JSON_THROW_ON_ERROR),'upload_consent'=>json_decode($row['upload_consent_json'],true,16,JSON_THROW_ON_ERROR),'submission_consent'=>json_decode($row['submission_consent_json'],true,16,JSON_THROW_ON_ERROR),'submitted_at'=>$row['submitted_at']];
            }
            $emailVerified=null;
            foreach($revisions as $revision)if($revision['revision']===(int)$case['current_revision']){
                $emailVerified=RegistrationIntakeEmailVerification::forRevision($this->db,(int)$case['id'],(int)$case['current_revision'],$revision['details']['email']??null);
                break;
            }
            VerificationService::auditLogStrict($this->db,'registration_intake_review_viewed',$actor,(int)$case['user_id'],['intake_id'=>$id,'revision'=>(int)$case['current_revision']]);
            $manual=$this->authorization instanceof RegistrationIntakeManualMode&&$this->authorization->basicManualReviewEnabled($this->db);
            return ['intake_id'=>$id,'revision'=>(int)$case['current_revision'],'registration_status'=>$status,'email_verified'=>$emailVerified,'workflow_state'=>$case['workflow_state'],'biometric_status'=>$manual?'not_required':'pending','eligibility_status'=>'not_evaluated','automatic_activation'=>false,'approval_available'=>false,'revisions'=>$revisions];
        });
    }
    private function lockActor(int $actor):void
    {$q=$this->db->prepare('SELECT role,verification_status FROM users WHERE id=? FOR UPDATE');$q->execute([$actor]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r || $r['role']!=='admin' || $r['verification_status']!=='verified')throw new RegistrationIntakePersistenceException('INTAKE_ADMIN_REQUIRED',403);}
    /** Safe isolated preview only. No images, file paths, raw OCR or executable HTML. */
    public static function preview(#[SensitiveParameter] array $detail):string
    {
        $escape=fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<h1>Pending registration review</h1><p>'.(($detail['biometric_status']??null)==='not_required'
            ?'Identity and residency are pending authorized manual review. Use the assigned staff decision workflow.'
            :'Biometric and eligibility verification pending. Approval unavailable.').'</p>';
        foreach($detail['revisions'] as $r){$html.='<h2>Revision '.$escape($r['revision']).'</h2><dl>';foreach($r['details'] as $k=>$v)$html.='<dt>'.$escape($k).'</dt><dd>'.$escape($v??'').'</dd>';$html.='</dl><pre>'.$escape(json_encode(['observations'=>$r['observations'],'corrections'=>$r['corrections']],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)).'</pre>';}
        return $html;
    }
}
