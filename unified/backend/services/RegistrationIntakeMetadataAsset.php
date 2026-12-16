<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationRetention.php';
require_once __DIR__.'/kyc/RegistrationKycEvidenceEnvelope.php';

/** Policy-authorized minimization of NEW intake review/OCR data and encrypted
 * KYC assessment metadata. IDs, digests, consents, immutable activation receipts,
 * existing account/resident data and legacy snapshots/audits remain unchanged.
 * Provider copies/backups and their independent schedules are NOT erased here.
 */
final class RegistrationIntakeMetadataAsset implements RegistrationRetentionAsset
{
    private readonly RegistrationIntakeRepository $repo;
    public function __construct(private readonly PDO $db,RegistrationIntakePersistenceData $codec,
        private readonly ?RegistrationKycEvidenceEnvelope $envelope,private readonly int $actor)
    {$this->repo=new RegistrationIntakeRepository($db,$codec);}
    private function q(string $sql,array $a=[]):PDOStatement{$q=$this->db->prepare($sql);$q->execute($a);return $q;}
    public function inspect(array $e):array
    {
        if(!$this->db->inTransaction())throw new RuntimeException('RETENTION_TRANSACTION_REQUIRED');
        $r=$this->q('SELECT * FROM registration_intake_revisions WHERE id=? FOR UPDATE',[$e['revision_id']])->fetch(PDO::FETCH_ASSOC);
        if(!$r||(int)$r['intake_id']!==(int)$e['intake_id'])throw new RuntimeException('RETENTION_METADATA_OWNERSHIP');
        return ['revision_id'=>(int)$r['id'],'intake_id'=>(int)$r['intake_id'],'revision'=>(int)$r['revision'],
            'intake_public'=>$e['intake_public'],'privacy_nonce'=>bin2hex(random_bytes(16)),
            'original_review_sha256'=>hash('sha256',RegistrationIntakePersistenceData::json([$r['submitted_details_json'],$r['extraction_summary_json'],$r['corrections_json']]))];
    }
    public function erase(array $r):void
    {
        $this->repo->transaction(function()use($r):void{
            if($this->absent($r))return;
            $v=$this->q('SELECT * FROM registration_intake_revisions WHERE id=? AND intake_id=? AND revision=? FOR UPDATE',[$r['revision_id'],$r['intake_id'],$r['revision']])->fetch(PDO::FETCH_ASSOC);
            if(!$v||!hash_equals($r['original_review_sha256'],hash('sha256',RegistrationIntakePersistenceData::json([$v['submitted_details_json'],$v['extraction_summary_json'],$v['corrections_json']]))))throw new RuntimeException('RETENTION_METADATA_CHANGED');
            $attempts=$this->q('SELECT * FROM registration_kyc_attempts WHERE intake_id=? AND revision=? FOR UPDATE',[$r['intake_id'],$r['revision']])->fetchAll(PDO::FETCH_ASSOC);
            if($attempts!==[]&&$this->envelope===null)throw new RuntimeException('RETENTION_ENHANCED_METADATA_REQUIRES_SEPARATE_AUTHORITY');
            $marker=['retained'=>false,'privacy_nonce'=>$r['privacy_nonce'],'original_review_sha256'=>$r['original_review_sha256']];$json=RegistrationIntakePersistenceData::json($marker);
            $this->q('UPDATE registration_intake_revisions SET submitted_details_json=?,extraction_summary_json=?,corrections_json=? WHERE id=?',[$json,$json,$json,$r['revision_id']]);
            $rows=$this->q("SELECT id,response_schema_json FROM registration_intake_operations WHERE intake_id=? AND revision=? AND action='review' FOR UPDATE",[$r['intake_id'],$r['revision']])->fetchAll(PDO::FETCH_ASSOC);
            foreach($rows as $o){$t=RegistrationIntakePersistenceData::json(['retained'=>false,'privacy_nonce'=>$r['privacy_nonce'],'original_response_sha256'=>hash('sha256',$o['response_schema_json'])]);$this->q('UPDATE registration_intake_operations SET response_schema_json=? WHERE id=?',[$t,$o['id']]);}
            $this->q("UPDATE registration_intake_evidence SET observed_fields_json=IF(processed_at IS NULL,NULL,?),issues_json=IF(processed_at IS NULL,NULL,?) WHERE revision_id=?",[$json,'[]',$r['revision_id']]);
            foreach($attempts as $a){
                $binding=['user_id'=>(int)$a['user_id'],'intake_id'=>$r['intake_public'],'revision'=>(int)$a['revision'],'attempt_id'=>$a['attempt_id'],'evidence_id'=>$a['evidence_id'],'purpose'=>'provider_assessment'];
                $body=json_decode($this->envelope->open($a['payload_envelope'],$binding),true,32,JSON_THROW_ON_ERROR);
                if(count($body['events'])>=128)throw new RuntimeException('RETENTION_AUDIT_CAPACITY_REVIEW_REQUIRED');
                $event=['type'=>'private_metadata_erased_under_policy','actor_id'=>$this->actor,'recorded_at'=>time()];
                $body['events'][]=$event;
                $body['assessment']=null;$body['capture']=null;$body['nonce_sha256']=null;$body['state']='expired';$body['version']++;
                $this->q("UPDATE registration_kyc_attempts SET state='expired',version=?,payload_envelope=? WHERE attempt_id=? AND version=?",[$body['version'],$this->envelope->seal(RegistrationIntakePersistenceData::json($body),$binding),$a['attempt_id'],$a['version']]);
                $seq=(int)$this->q('SELECT COALESCE(MAX(sequence_number),0)+1 FROM registration_kyc_audit WHERE attempt_id=?',[$a['attempt_id']])->fetchColumn();
                if($seq!==count($body['events']))throw new RuntimeException('RETENTION_AUDIT_RECONCILIATION_REQUIRED');
                $this->q("INSERT INTO registration_kyc_audit(attempt_id,sequence_number,event_code,actor_id,recorded_at) VALUES(?,?,'private_metadata_erased_under_policy',?,?)",[$a['attempt_id'],$seq,$this->actor,$event['recorded_at']]);
            }
        });
    }
    public function absent(array $r):bool
    {
        $body=$this->q('SELECT submitted_details_json FROM registration_intake_revisions WHERE id=? AND intake_id=? AND revision=?',[$r['revision_id'],$r['intake_id'],$r['revision']])->fetchColumn();
        if(!is_string($body))return false;$v=json_decode($body,true,8,JSON_THROW_ON_ERROR);
        return ($v['retained']??null)===false&&($v['privacy_nonce']??null)===$r['privacy_nonce']&&($v['original_review_sha256']??null)===$r['original_review_sha256'];
    }
}
