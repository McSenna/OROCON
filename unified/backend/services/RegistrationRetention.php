<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeRepository.php';
require_once __DIR__.'/IdentityUploadService.php';
require_once __DIR__.'/RegistrationRecoveryJournal.php';

/** All retention decisions are server policy. No guessed period or implied
 * approval. External/provider/backup erasure requires its own trusted adapter.
 */
interface RegistrationRetentionAsset
{
    public function inspect(array $ownedEvidence):array;
    public function erase(array $reservation):void;
    public function absent(array $reservation):bool;
}
final class RegistrationPrivateEvidenceAsset implements RegistrationRetentionAsset
{
    public function __construct(private readonly IdentityEvidenceCipher $cipher){}
    private function path(string $reference):string
    {
        if(!preg_match('~^uploads/id_verify/([a-f0-9]{64}\.(?:jpg|png))$~D',$reference,$m))throw new RuntimeException('RETENTION_REFERENCE_INVALID');
        $root=realpath(oroconnect_uploads_root());if(!$root||is_link(oroconnect_uploads_root()))throw new RuntimeException('RETENTION_PRIVATE_ROOT_REQUIRED');
        $dir=realpath($root.DIRECTORY_SEPARATOR.'id_verify');if(!$dir||$dir!==$root.DIRECTORY_SEPARATOR.'id_verify'||is_link($dir))throw new RuntimeException('RETENTION_DIRECTORY_CHANGED');
        return $dir.DIRECTORY_SEPARATOR.$m[1];
    }
    public function inspect(array $e):array
    {
        IdentityUploadService::verifiedEvidence($e,['intake_id'=>$e['intake_public'],'revision'=>(int)$e['revision'],'side'=>$e['side']],$this->cipher);
        $path=$this->path($e['storage_reference']);if(is_link($path)||realpath($path)!==$path)throw new RuntimeException('RETENTION_CUSTODY_CHANGED');
        return ['reference'=>$e['storage_reference'],'ciphertext_sha256'=>hash_file('sha256',$path),'bytes'=>filesize($path)];
    }
    public function absent(array $r):bool{$p=$this->path($r['reference']);return !file_exists($p)&&!is_link($p);}
    public function erase(array $r):void
    {
        $p=$this->path($r['reference']);if($this->absent($r))return;
        if(is_link($p)||realpath($p)!==$p||!is_file($p)||filesize($p)!==$r['bytes']||!hash_equals($r['ciphertext_sha256'],hash_file('sha256',$p)))throw new RuntimeException('RETENTION_CUSTODY_CHANGED');
        if(!unlink($p)||!$this->absent($r))throw new RuntimeException('RETENTION_ERASURE_UNCERTAIN');
    }
}
final class RegistrationRetention
{
    private readonly RegistrationIntakeRepository $repo;
    public function __construct(private readonly PDO $db,RegistrationIntakePersistenceData $codec,
        private readonly Closure $boundary,private readonly Closure $authorize,private readonly array $policy,
        private readonly RegistrationRetentionAsset $asset,private readonly Closure $clock,private readonly string $category='source_images',private readonly ?RegistrationRecoveryJournal $journal=null,
        private readonly ?Closure $approvedEvent=null,private readonly bool $manualPhoto=false)
    {$this->repo=new RegistrationIntakeRepository($db,$codec);}
    public static function due(array $policy,string $category,int $event,int $now):bool
    {
        $p=$policy['categories'][$category]??null;
        if(($policy['execution_authorized']??null)!==true||!is_string($policy['version']??null)||!preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$policy['version'])
            ||!is_array($p)||!is_int($p['duration_seconds']??null)||$p['duration_seconds']<1||$event<1||$now<$event)
            throw new RuntimeException('RETENTION_APPROVED_SCHEDULE_REQUIRED');
        return $now-$event >= $p['duration_seconds'];
    }
    private function q(string $sql,array $a=[]):PDOStatement{$q=$this->db->prepare($sql);$q->execute($a);return $q;}
    private function owned(string $id,string $evidence):array
    {
        RegistrationIntakePersistenceData::hex($id,32);RegistrationIntakePersistenceData::hex($evidence,32);
        $i=$this->q('SELECT * FROM registration_intakes WHERE public_id=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);
        $table=$this->manualPhoto?'registration_intake_manual_photos':'registration_intake_evidence';
        $e=$i?$this->q('SELECT e.*,r.revision,r.created_at AS revision_created,r.draft_expires_at,r.submitted_at,i.public_id AS intake_public FROM '.$table.' e JOIN registration_intake_revisions r ON r.id=e.revision_id JOIN registration_intakes i ON i.id=r.intake_id WHERE r.intake_id=? AND e.public_id=? FOR UPDATE',[$i['id'],$evidence])->fetch(PDO::FETCH_ASSOC):false;
        if($e&&$this->manualPhoto){require_once __DIR__.'/RegistrationManualPhoto.php';$binding=RegistrationManualPhoto::binding($id,(int)$e['revision']);$e['intake_public']=$binding['intake_id'];$e['side']='front';$e['processed_at']=null;}
        if(!$i||!$e)throw new RuntimeException('RETENTION_EVIDENCE_NOT_FOUND');$e['user_id']=$i['user_id'];$e['intake_id']=$i['id'];return [$i,$e];
    }
    private function events(int $case,string $evidence):array
    {
        $all=$this->q("SELECT action,response_schema_json FROM registration_intake_operations WHERE intake_id=? AND action IN ('retention_hold','retention_release','retention_reserved','retention_deleted','consent_withdrawn') ORDER BY id",[$case])->fetchAll(PDO::FETCH_ASSOC);$out=[];
        foreach($all as $r){$b=json_decode($r['response_schema_json'],true,16,JSON_THROW_ON_ERROR);if(($b['evidence_id']??null)===$evidence)$out[]=['action'=>$r['action'],'body'=>$b];}return $out;
    }
    private function held(array $events):bool
    {
        $holds=[];foreach($events as $e){$b=$e['body'];if($e['action']==='retention_hold')$holds[$b['hold_id']]=true;if($e['action']==='retention_release')unset($holds[$b['hold_id']]);}return $holds!==[];
    }
    private function record(array $i,array $e,string $action,string $request,array $body):void
    {
        RegistrationIntakePersistenceData::hex($request,32);$body=['evidence_id'=>$e['public_id'],'category'=>$this->category,'policy_version'=>$this->policy['version']]+$body;
        $json=RegistrationIntakePersistenceData::json($body);
        $old=$this->q('SELECT payload_hash FROM registration_intake_operations WHERE intake_id=? AND action=? AND request_key_hash=UNHEX(?)',[$i['id'],$action,hash('sha256',$request)])->fetchColumn();
        if($old!==false){if(!hash_equals(bin2hex($old),hash('sha256',$json)))throw new RuntimeException('RETENTION_IDEMPOTENCY_CONFLICT');return;}
        $this->q("INSERT INTO registration_intake_operations(intake_id,revision,action,request_key_hash,payload_hash,status,started_at,completed_at,result_code,response_schema_json) VALUES(?,?,?,UNHEX(?),UNHEX(?),'succeeded',UTC_TIMESTAMP(6),UTC_TIMESTAMP(6),?,?)",[$i['id'],$e['revision'],$action,hash('sha256',$request),hash('sha256',$json),$action,$json]);
    }
    public function control(int $actor,string $id,string $evidence,string $request,string $action,?string $hold=null):array
    {
        ($this->boundary)($this->db);($this->authorize)($actor,$action,$this->policy);
        if(!in_array($action,['retention_hold','retention_release','consent_withdrawn'],true))throw new RuntimeException('RETENTION_CONTROL_INVALID');
        RegistrationIntakePersistenceData::hex($request,32);if($action==='retention_release')RegistrationIntakePersistenceData::hex($hold,32);
        $result=$this->repo->transaction(function()use($actor,$id,$evidence,$request,$action,$hold):array{
            [$i,$e]=$this->owned($id,$evidence);$events=$this->events((int)$i['id'],$evidence);
            if($action==='retention_release'&&!array_filter($events,fn($v)=>$v['action']==='retention_hold'&&$v['body']['hold_id']===$hold))throw new RuntimeException('RETENTION_HOLD_NOT_FOUND');
            if(array_filter($events,fn($v)=>$v['action']==='retention_deleted'&&($v['body']['category']??null)===$this->category))throw new RuntimeException('RETENTION_ALREADY_DELETED');
            if($action==='retention_hold')$this->journal?->append('hold',$request,$evidence,RegistrationRecoveryJournal::binding($e),$request);
            $body=['actor_id'=>$actor,'hold_id'=>$hold??$request];$this->record($i,$e,$action,$request,$body);
            if($action==='consent_withdrawn'&&(int)$i['current_revision']===(int)$e['revision'])
                $this->q("UPDATE registration_intakes SET workflow_state=IF(user_id IS NULL,'expired','admin_review'),updated_at=UTC_TIMESTAMP(6) WHERE id=?",[$i['id']]);
            return ['action'=>$action,'recorded'=>true,'evidence_deleted'=>false,'recovery_binding'=>RegistrationRecoveryJournal::binding($e)];
        });
        // Release is recorded externally only AFTER confirmed DB commit. A crash
        // before this point conservatively keeps the external preservation hold.
        if($action==='retention_release')$this->journal?->append('release',$request,$evidence,$result['recovery_binding'],$hold);
        unset($result['recovery_binding']);return $result;
    }
    public function execute(int $actor,string $id,string $evidence,string $request):array
    {
        ($this->boundary)($this->db);($this->authorize)($actor,'erase',$this->policy);RegistrationIntakePersistenceData::hex($request,32);
        self::due($this->policy,$this->category,1,1); // Validate approval even for reconciliation/replay.
        return RegistrationTransaction::guard($this->db,function()use($actor,$id,$evidence,$request):array{
            $reservation=$this->repo->transaction(function()use($actor,$id,$evidence,$request):array{
                [$i,$e]=$this->owned($id,$evidence);$events=$this->events((int)$i['id'],$evidence);
                if($this->held($events))throw new RuntimeException('RETENTION_PRESERVATION_HOLD');
                if((int)$this->q("SELECT COUNT(*) FROM registration_kyc_deletions WHERE evidence_id=? AND state='held'",[$evidence])->fetchColumn()>0)throw new RuntimeException('RETENTION_PRESERVATION_HOLD');
                foreach($events as $event)if($event['action']==='retention_deleted'&&($event['body']['category']??null)===$this->category)return ['complete'=>true,'intake'=>$i,'evidence'=>$e];
                foreach($events as $event)if($event['action']==='retention_reserved'&&($event['body']['category']??null)===$this->category){
                    if($event['body']['request_id']!==$request||($event['body']['policy_version']??null)!==$this->policy['version'])throw new RuntimeException('RETENTION_EXISTING_RESERVATION_RECONCILE');
                    return ['intake'=>$i,'evidence'=>$e,'asset'=>$event['body']['asset']];
                }
                $rule=$this->policy['categories'][$this->category]??[];$trigger=$rule['trigger']??null;
                $event=match($trigger){'created'=>$e['revision_created'],'submitted'=>$e['submitted_at'],'processed'=>$e['processed_at'],default=>$this->approvedEvent?($this->approvedEvent)($this->db,$trigger,$e):null};
                if(!is_string($event)||!self::due($this->policy,$this->category,(new DateTimeImmutable($event,new DateTimeZone('UTC')))->getTimestamp(),($this->clock)()))throw new RuntimeException('RETENTION_NOT_DUE');
                $verified=$i['user_id']!==null&&$this->q('SELECT verification_status FROM users WHERE id=?',[$i['user_id']])->fetchColumn()==='verified';
                if(!$verified&&(int)$e['revision']===(int)$i['current_revision']&&in_array($i['workflow_state'],['draft','needs_input','awaiting_biometrics','admin_review','correction_requested'],true)){
                    if(($this->policy['expire_active_cases']??null)!==true)throw new RuntimeException('RETENTION_ACTIVE_VERIFICATION');
                    if((int)$this->q("SELECT COUNT(*) FROM registration_intake_operations WHERE intake_id=? AND revision=? AND status IN ('reserved','running','uncertain')",[$i['id'],$e['revision']])->fetchColumn()>0)throw new RuntimeException('RETENTION_INFLIGHT_RECONCILIATION_REQUIRED');
                    $this->q("UPDATE registration_intakes SET workflow_state=IF(user_id IS NULL,'expired','admin_review'),updated_at=UTC_TIMESTAMP(6) WHERE id=?",[$i['id']]);
                    $this->record($i,$e,'consent_withdrawn',$request,['actor_id'=>$actor,'reason'=>'approved_retention_expiration']);
                }
                $table=$this->manualPhoto?'registration_intake_manual_photos':'registration_intake_evidence';
                if((int)$this->q('SELECT COUNT(*) FROM '.$table.' WHERE storage_reference=?',[$e['storage_reference']])->fetchColumn()!==1)throw new RuntimeException('RETENTION_SHARED_REFERENCE');
                if($this->manualPhoto&&(int)$this->q('SELECT COUNT(*) FROM registration_intake_evidence WHERE storage_reference=?',[$e['storage_reference']])->fetchColumn()!==0)throw new RuntimeException('RETENTION_SHARED_REFERENCE');
                $asset=$this->asset->inspect($e);$this->record($i,$e,'retention_reserved',$request,['request_id'=>$request,'actor_id'=>$actor,'asset'=>$asset]);
                return ['intake'=>$i,'evidence'=>$e,'asset'=>$asset];
            });
            if(isset($reservation['complete']))return ['state'=>'deleted','replayed'=>true,'backup_provider_erasure'=>'NOT_ASSERTED'];
            // No SQL transaction across file IO, but the SAME connection mutex is
            // retained: a concurrent hold/approval cannot pass between these stages.
            $this->asset->erase($reservation['asset']);if(!$this->asset->absent($reservation['asset']))throw new RuntimeException('RETENTION_ERASURE_UNCERTAIN');
            return $this->repo->transaction(function()use($reservation,$request):array{
                $i=$reservation['intake'];$e=$reservation['evidence'];
                if($this->held($this->events((int)$i['id'],$e['public_id'])))throw new RuntimeException('RETENTION_HOLD_CHANGED');
                $body=['asset_absence_verified'=>true,'backup_provider_erasure'=>'NOT_ASSERTED'];
                if($this->category==='source_images'||$this->manualPhoto)$body['source_file_absent']=true;
                $this->record($i,$e,'retention_deleted',$request,$body);
                if($this->category==='source_images')$this->q("UPDATE registration_intake_evidence SET retention_state='purged',purged_at=UTC_TIMESTAMP(6) WHERE id=? AND retention_state<>'purged'",[$e['id']]);
                if($this->manualPhoto)$this->q("UPDATE registration_intake_manual_photos SET retention_state='purged' WHERE id=? AND retention_state='retained'",[$e['id']]);
                return ['state'=>'deleted','category'=>$this->category,'asset_absence_verified'=>true,'metadata_tombstone'=>$this->category==='source_images'||$this->manualPhoto,'backup_provider_erasure'=>'NOT_ASSERTED'];
            });
        });
    }
}
