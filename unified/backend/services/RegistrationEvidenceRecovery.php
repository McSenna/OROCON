<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationRecoveryJournal.php';
require_once __DIR__.'/IdentityEvidenceCipher.php';
/** One evidence object per explicitly authorized operation; exclusive encrypted
 * files/manifests and external journal. Not a general SQL restore or public API.
 */
final class RegistrationEvidenceRecovery
{
    public function __construct(private readonly string $source,private readonly string $backup,private readonly string $manifestKey,
        private readonly RegistrationRecoveryJournal $journal,private readonly IdentityEvidenceCipher $cipher,
        private readonly Closure $authorize,private readonly Closure $catalog,private readonly Closure $audit,private readonly string $retentionPolicySha256){}
    private function owned(string $intake,string $id,string $action):array
    {
        ($this->authorize)($action);$e=($this->catalog)($intake,$id);
        if(!is_array($e)||($e['intake_public']??null)!==$intake||($e['public_id']??null)!==$id
            ||!preg_match('/^[a-f0-9]{32}$/D',$intake)||!preg_match('/^[a-f0-9]{32}$/D',$id)
            ||!preg_match('~^uploads/id_verify/[a-f0-9]{64}\.(?:jpg|png)$~D',$e['storage_reference']??'')
            ||!in_array($e['retention_state']??null,['retained','held','purged'],true))throw new RuntimeException('RECOVERY_OWNERSHIP_REQUIRED');
        TrustedFactEnvelope::directory($this->source);TrustedFactEnvelope::directory($this->backup);
        if($this->source===$this->backup||strlen($this->manifestKey)!==32||!preg_match('/^[a-f0-9]{64}$/D',$this->retentionPolicySha256))throw new RuntimeException('RECOVERY_STORAGE_INVALID');
        return $e;
    }
    private static function op(string $op):void{if(!preg_match('/^[a-f0-9]{32}$/D',$op))throw new RuntimeException('RECOVERY_OPERATION_REQUIRED');}
    private function unused(string $op):void
    {foreach($this->journal->snapshot()['events']as $event)if($event['operation_id']===$op)throw new RuntimeException('RECOVERY_OPERATION_ALREADY_USED_RECONCILE');}
    private function path(array $e):string{return $this->source.DIRECTORY_SEPARATOR.basename($e['storage_reference']);}
    private static function put(string $p,string $body):void
    {
        $f=@fopen($p,'xb');if(!$f)throw new RuntimeException('RECOVERY_EXCLUSIVE_DESTINATION_REQUIRED');
        try{if(PHP_OS_FAMILY!=='Windows'&&!chmod($p,0600))throw new RuntimeException('RECOVERY_PRIVATE_FILE_REQUIRED');
            $off=0;while($off<strlen($body)){$n=fwrite($f,substr($body,$off,65536));if(!$n)throw new RuntimeException('RECOVERY_COPY_UNCERTAIN');$off+=$n;}
            if(!fflush($f)||(function_exists('fsync')&&!fsync($f)))throw new RuntimeException('RECOVERY_COPY_UNCERTAIN');
        }finally{fclose($f);}
    }
    private function validate(string $raw,array $e):void
    {
        $plain=$this->cipher->open($raw,$e['storage_reference'],['intake_id'=>$e['intake_public'],'revision'=>(int)$e['revision'],'side'=>$e['side']]);
        if(!hash_equals(bin2hex($e['content_sha256']),hash('sha256',$plain))||strlen($plain)!==(int)$e['byte_count']
            ||(new finfo(FILEINFO_MIME_TYPE))->buffer($plain)!==$e['mime'])throw new RuntimeException('RECOVERY_EVIDENCE_INTEGRITY');
    }
    private function allowed(array $e,string $binding,bool $restoring=false):void
    {
        $d=RegistrationRecoveryJournal::disposition($this->journal->snapshot(),$e['public_id'],$binding);
        if($d['deleted']||($e['retention_state']??null)==='purged')throw new RuntimeException('RECOVERY_DELETED_EVIDENCE_DENIED');
        if(($e['retention_due']??null)!==false)throw new RuntimeException('RECOVERY_CURRENT_RETENTION_EVALUATION_REQUIRED');
        // Preservation holds never authorize deletion; restoration under a hold
        // requires separate policy review, rather than an implicit exception.
        if($d['held']||($e['retention_state']??null)==='held')throw new RuntimeException('RECOVERY_PRESERVATION_HOLD');
        if($d['inflight']!==[])throw new RuntimeException('RECOVERY_INTERRUPTED_RECONCILIATION_REQUIRED');
    }
    public function backup(string $op,string $intake,string $id):array
    {
        self::op($op);$this->unused($op);$e=$this->owned($intake,$id,'backup');$binding=RegistrationRecoveryJournal::binding($e);$this->allowed($e,$binding);
        $body=RegistrationRuntimeConfiguration::privateBytes($this->path($e),5340000);$this->validate($body,$e);
        $hash=hash('sha256',$body);$object=hash('sha256',$op.$binding).'.enc';
        $checkpoint=$this->journal->append('backup_intent',$op,$id,$binding,null,$hash);
        self::put($this->backup.DIRECTORY_SEPARATOR.$object,$body);
        $fresh=$this->owned($intake,$id,'backup');if(RegistrationRecoveryJournal::binding($fresh)!==$binding||($fresh['retention_due']??null)!==false)throw new RuntimeException('RECOVERY_CONTEXT_CHANGED');
        $m=['contract'=>'registration-evidence-backup.v1','backup_id'=>$op,'evidence_id'=>$id,'binding_sha256'=>$binding,
            'object'=>$object,'ciphertext_sha256'=>$hash,'bytes'=>strlen($body),'retention_state'=>$e['retention_state'],
            'purge_after'=>$e['purge_after']??null,'retention_policy_sha256'=>$this->retentionPolicySha256,'journal_checkpoint'=>$checkpoint,'created_at'=>time()];
        $payload=TrustedFactEnvelope::json($m);
        TrustedFactEnvelope::exclusiveRequest($this->backup.DIRECTORY_SEPARATOR.$op.'.manifest.json',['payload'=>$payload,'hmac_sha256'=>hash_hmac('sha256',$payload,$this->manifestKey)]);
        $head=$this->journal->append('backed_up',$op,$id,$binding,null,$hash);($this->audit)($e,'evidence_backup',$op,['binding_sha256'=>$binding,'object_sha256'=>$hash,'journal'=>$head]);
        return ['status'=>'BACKUP_VERIFIED','backup_id'=>$op,'evidence_id'=>$id,'journal'=>$head];
    }
    private function manifest(string $backup,array $e,string $binding):array
    {
        self::op($backup);$v=TrustedFactEnvelope::object(RegistrationRuntimeConfiguration::privateBytes($this->backup.DIRECTORY_SEPARATOR.$backup.'.manifest.json',8192));
        if(array_keys($v)!==['payload','hmac_sha256']||!is_string($v['payload'])||!is_string($v['hmac_sha256'])||!hash_equals(hash_hmac('sha256',$v['payload'],$this->manifestKey),$v['hmac_sha256']))throw new RuntimeException('RECOVERY_MANIFEST_INTEGRITY');
        $m=TrustedFactEnvelope::object($v['payload']);
        if(array_keys($m)!==['contract','backup_id','evidence_id','binding_sha256','object','ciphertext_sha256','bytes','retention_state','purge_after','retention_policy_sha256','journal_checkpoint','created_at']
            ||$m['contract']!=='registration-evidence-backup.v1'||$m['backup_id']!==$backup||$m['evidence_id']!==$e['public_id']||$m['binding_sha256']!==$binding
            ||$m['object']!==hash('sha256',$backup.$binding).'.enc'||!is_int($m['bytes'])||$m['bytes']<1||$m['bytes']>5340000
            ||$m['retention_policy_sha256']!==$this->retentionPolicySha256||!is_array($m['journal_checkpoint'])
            ||!is_string($m['ciphertext_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$m['ciphertext_sha256']))throw new RuntimeException('RECOVERY_MANIFEST_OWNERSHIP');
        return $m;
    }
    public function restore(string $op,string $backup,string $intake,string $id):array
    {
        self::op($op);$this->unused($op);$e=$this->owned($intake,$id,'restore');$binding=RegistrationRecoveryJournal::binding($e);
        try{$this->allowed($e,$binding,true);}catch(Throwable $error){
            if($error->getMessage()!=='RECOVERY_INTERRUPTED_RECONCILIATION_REQUIRED')$this->journal->append('restore_denied',$op,$id,$binding);
            throw $error;
        }
        $m=$this->manifest($backup,$e,$binding);$raw=RegistrationRuntimeConfiguration::privateBytes($this->backup.DIRECTORY_SEPARATOR.$m['object'],5340000);
        if(strlen($raw)!==$m['bytes']||!hash_equals($m['ciphertext_sha256'],hash('sha256',$raw)))throw new RuntimeException('RECOVERY_BACKUP_CHANGED');$this->validate($raw,$e);
        $this->journal->append('restore_intent',$op,$id,$binding,null,$m['ciphertext_sha256']);
        // Recheck current catalog and journal immediately before copying; no
        // old DB retention flag overrides the external tombstone/hold state.
        $current=$this->owned($intake,$id,'restore');if(RegistrationRecoveryJournal::binding($current)!==$binding)throw new RuntimeException('RECOVERY_OWNERSHIP_CHANGED');
        $d=RegistrationRecoveryJournal::disposition($this->journal->snapshot(),$id,$binding);if($d['deleted']||$d['held'])throw new RuntimeException('RECOVERY_STATE_CHANGED');
        $target=$this->path($e);
        if(file_exists($target)||is_link($target)){
            $existing=RegistrationRuntimeConfiguration::privateBytes($target,5340000);if(!hash_equals($m['ciphertext_sha256'],hash('sha256',$existing)))throw new RuntimeException('RECOVERY_DESTINATION_CONFLICT');
        }else self::put($target,$raw);
        $check=RegistrationRuntimeConfiguration::privateBytes($target,5340000);$this->validate($check,$e);
        $fresh=$this->owned($intake,$id,'restore');if(RegistrationRecoveryJournal::binding($fresh)!==$binding||($fresh['retention_due']??null)!==false)throw new RuntimeException('RECOVERY_CONTEXT_CHANGED');
        $head=$this->journal->append('restored',$op,$id,$binding,null,hash('sha256',$check));
        ($this->audit)($e,'evidence_restore',$op,['binding_sha256'=>$binding,'object_sha256'=>hash('sha256',$check),'journal'=>$head]);
        return ['status'=>'RESTORED_VERIFIED','evidence_id'=>$id,'journal'=>$head];
    }
    public function reconcile(string $op,string $backup,string $intake,string $id):array
    {
        self::op($op);$e=$this->owned($intake,$id,'reconcile');$binding=RegistrationRecoveryJournal::binding($e);$s=$this->journal->snapshot();
        $d=RegistrationRecoveryJournal::disposition($s,$id,$binding);$m=$this->manifest($backup,$e,$binding);
        if($d['deleted']||$d['held']||($e['retention_due']??null)!==false)throw new RuntimeException('RECOVERY_PRESERVE_DELETION_OR_HOLD');
        if(!isset($d['inflight'][$op])){
            // File + signed completion can survive an uncertain/missing DB audit.
            // Append a NEW reconciliation action; never reconstruct or rewrite
            // the original DB receipt or credit the old action to a new actor.
            $done=$this->journal->receipt('restored',$op,$id,$binding);
            if($done===null)throw new RuntimeException('RECOVERY_NO_OWNED_INTERRUPTED_OPERATION');
            $raw=RegistrationRuntimeConfiguration::privateBytes($this->path($e),5340000);$hash=hash('sha256',$raw);$this->validate($raw,$e);
            if($hash!==$m['ciphertext_sha256']||$hash!==$done['event']['object_sha256'])throw new RuntimeException('RECOVERY_COMPLETED_OBJECT_CHANGED');
            ($this->authorize)('reconcile');
            ($this->audit)($e,'evidence_reconcile',$op,['binding_sha256'=>$binding,'object_sha256'=>$hash,'original_actor_id'=>$done['event']['actor_id'],
                'completed_journal'=>$done['journal'],'reconciliation'=>'completed_copy_and_journal_verified_no_receipt_rewrite']);
            return ['status'=>'COMPLETED_JOURNAL_AUDIT_RECONCILED','original_records_rewritten'=>false];
        }
        $path=$this->path($e);
        if(!file_exists($path)&&!is_link($path)){
            $this->journal->append('partial_quarantined',$op,$id,$binding);
            ($this->audit)($e,'evidence_reconcile',$op,['binding_sha256'=>$binding,'no_file'=>true]);
            return ['status'=>'INTENT_ONLY_CLOSED_NO_FILE','new_operation_required'=>true];
        }
        $raw=RegistrationRuntimeConfiguration::privateBytes($path,5340000);$hash=hash('sha256',$raw);
        if(hash_equals($m['ciphertext_sha256'],$hash)){
            $this->validate($raw,$e);$head=$this->journal->append('restored',$op,$id,$binding,null,$hash);
            ($this->audit)($e,'evidence_restore',$op,['binding_sha256'=>$binding,'object_sha256'=>$hash,'journal'=>$head]);return ['status'=>'INTERRUPTED_COMPLETE_COPY_VERIFIED'];
        }
        // Preserve partial bytes exclusively BEFORE removing only this owned,
        // generation-checked destination; old journal and manifest remain intact.
        self::put($this->backup.DIRECTORY_SEPARATOR.$op.'.partial.enc',$raw);
        ($this->authorize)('reconcile');$again=RegistrationRuntimeConfiguration::privateBytes($path,5340000);
        if(!hash_equals($hash,hash('sha256',$again))||!unlink($path))throw new RuntimeException('RECOVERY_PARTIAL_QUARANTINE_UNCERTAIN');
        $head=$this->journal->append('partial_quarantined',$op,$id,$binding,null,$hash);
        ($this->audit)($e,'evidence_reconcile',$op,['binding_sha256'=>$binding,'partial_sha256'=>$hash,'journal'=>$head]);
        return ['status'=>'OWNED_PARTIAL_QUARANTINED','new_operation_required'=>true];
    }
}
