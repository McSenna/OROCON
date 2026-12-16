<?php
declare(strict_types=1);
require_once __DIR__.'/AutomaticApproval.php';

/** A composition adapter, not a policy implementation or production factory.
 * Resolver runs under the activation transaction. Genuine deployments must
 * supply an independently accepted resolver for authentic ID, calibrated artifact,
 * residency/eligibility/fraud and immutable fixture exclusion. None is enabled here.
 * Notices are current server-owned records/configuration, not client booleans.
 */
final class TrustedIntakeApprovalAuthority implements IntakeAutomaticApprovalAuthority
{
    public function __construct(private readonly RegistrationKycDatabaseBoundary $database,
        private readonly Closure $resolver,private readonly array $currentNotices){}
    public function verify(PDO $db):void{$this->database->verify($db);}
    public function now():int{return time();}
    public function facts(PDO $db,array $intake,array $attempt):array
    {
        $this->verify($db);$facts=($this->resolver)($db,$intake,$attempt);
        if(!is_array($facts))throw new RegistrationKycException('APPROVAL_POLICY_UNAVAILABLE',503);
        $consent=true;
        foreach(RegistrationKycService::PURPOSES as $purpose){
            $r=$attempt['consents'][$purpose]??[];$n=$this->currentNotices[$purpose]??[];
            $consent=$consent&&($r['purpose']??null)===$purpose&&($r['affirmative_action']??null)===true
                &&is_string($n['version']??null)&&is_string($n['sha256']??null)
                &&($r['notice_version']??null)===$n['version']&&($r['notice_sha256']??null)===$n['sha256']
                &&is_int($r['recorded_at']??null)&&$r['recorded_at']>0&&$r['recorded_at']<=$this->now();
        }
        $q=$db->prepare('SELECT upload_consent_json,submission_consent_json,revision FROM registration_intake_revisions WHERE intake_id=? AND revision=? FOR UPDATE');
        $q->execute([$intake['id'],$intake['current_revision']]);$revision=$q->fetch(PDO::FETCH_ASSOC);
        foreach(['upload_ocr'=>'upload_consent_json','registration_submission'=>'submission_consent_json'] as $purpose=>$key){
            $r=json_decode($revision[$key]??'{}',true,16,JSON_THROW_ON_ERROR);$n=$this->currentNotices[$purpose]??[];
            $consent=$consent&&($r['purpose']??null)===$purpose&&($r['affirmative_action']??null)===true
                &&is_string($n['version']??null)&&is_string($n['sha256']??null)
                &&($r['notice_version']??null)===$n['version']&&($r['notice_sha256']??null)===$n['sha256']
                &&($r['revision']??null)===(int)$intake['current_revision']&&is_string($r['recorded_at']??null);
        }
        // Consent cannot be asserted/overridden by the resolver.
        $facts['consent_current']=$consent;
        return $facts;
    }
}
