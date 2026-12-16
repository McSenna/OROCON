<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentImageQuality.php';

/** Proof comes from the existing immutable server upload operation, not request
 * fields. Old/unassessed evidence requires a fresh retake; never repair history.
 */
final class DocumentImageQualityAttestation
{
    public static function matches(array $e,array $operation,array $policy):bool
    {
        try{$p=DocumentImageQuality::validatePolicy($policy,true);}catch(Throwable){return false;}
        if(!is_string($e['content_sha256']??null)||!is_string($e['public_id']??null)||!preg_match('/^[a-f0-9]{32}$/D',$e['public_id']))return false;
        $q=$operation['image_quality']??null;$sha=strtolower($e['content_sha256']);
        return is_array($q)&&is_string($e['public_id']??null)&&preg_match('/^[a-f0-9]{64}$/D',$sha)===1
            &&($operation['evidence_id']??null)===$e['public_id']&&($operation['content_sha256']??null)===$sha
            &&($q['content_sha256']??null)===$sha&&($q['detector']??null)===DocumentImageQuality::VERSION
            &&($q['calibrated']??null)===true&&($q['decision']??null)==='measured_checks_pass'&&($q['reasons']??null)===[]
            &&($q['policy_version']??null)===$p['version']&&($q['policy_sha256']??null)===hash('sha256',json_encode($p,JSON_THROW_ON_ERROR));
    }
    public static function assertRevision(PDO $db,int $revision,array $policy):void
    {
        $s=$db->prepare("SELECT public_id,HEX(content_sha256) AS content_sha256 FROM registration_intake_evidence WHERE revision_id=? AND retention_state='retained'");$s->execute([$revision]);$evidence=$s->fetchAll(PDO::FETCH_ASSOC);
        $s=$db->prepare("SELECT o.response_schema_json FROM registration_intake_operations o JOIN registration_intake_revisions r ON r.intake_id=o.intake_id AND r.revision=o.revision WHERE r.id=? AND o.action='upload' AND o.status='succeeded'");$s->execute([$revision]);$bodies=$s->fetchAll(PDO::FETCH_COLUMN);
        $operations=[];foreach($bodies as $body){$v=json_decode($body,true,16,JSON_THROW_ON_ERROR);if(is_array($v))$operations[]=$v;}
        if($evidence===[])throw new RuntimeException('INTAKE_QUALITY_RETAKE_REQUIRED');
        foreach($evidence as $e){$matches=0;foreach($operations as $op)if(self::matches($e,$op,$policy))$matches++;
            if($matches!==1)throw new RuntimeException('INTAKE_QUALITY_RETAKE_REQUIRED');}
    }
}
