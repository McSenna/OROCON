<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationEvidenceRecovery.php';
require_once __DIR__.'/RegistrationRetentionWorker.php';
/** Explicit existing development operator composition, no public route/scheduler.
 * Same DB boundary, actor capabilities, ciphertext codec and operation ledger.
 */
final class RegistrationRecoveryRuntime
{
    public static function journal(array $c):RegistrationRecoveryJournal
    {
        $p=$c['registration_recovery']??[];
        if(($p['execution_authorized']??null)!==true||!is_array($p['journal']??null))throw new RuntimeException('RECOVERY_CURRENT_JOURNAL_REQUIRED');
        $norm=static fn($v)=>strtolower(str_replace('\\','/',(string)$v));$directory=$norm($p['journal']['directory']??'');
        foreach([$p['backup_directory']??'', $c['private_datadir']??'']as $excluded){$path=rtrim($norm($excluded),'/');
            if($path!==''&&($directory===$path||str_starts_with($directory,$path.'/')))throw new RuntimeException('RECOVERY_JOURNAL_MUST_SURVIVE_BACKUP_RESTORE');}
        return new RegistrationRecoveryJournal($p['journal'],(int)($c['retention_operator_user_id']??0));
    }
    public static function assertReadable(array $row,array $binding):void
    {
        if(!defined('OROCONNECT_UNIFIED_ACTIVE')||OROCONNECT_UNIFIED_ACTIVE!==true)return;
        $c=UnifiedDevelopment::configuration();if(($c['environment']??null)==='isolated-development')return;
        $row['intake_public']=$binding['intake_id']??null;$row['revision']=$binding['revision']??null;$row['side']=$binding['side']??null;
        $hash=RegistrationRecoveryJournal::binding($row);$d=RegistrationRecoveryJournal::disposition(self::journal($c)->snapshot(),$row['public_id'],$hash);
        if($d['deleted']||$d['inflight']!==[])throw new RuntimeException('RECOVERY_TOMBSTONE_OR_INTERRUPTION_READ_DENIED');
    }
    public static function run(PDO $db,array $c,array $a,string $action,string $op,string $intake,string $evidence,string $backup):array
    {
        if(!in_array($action,['initialize','backup','restore','reconcile'],true)||isset($c['_official_release'])
            ||($c['environment']??null)!=='genuine-development'||($c['production_enabled']??null)!==false
            ||($a['retention']['execution_authorized']??null)!==true||($a['retention']['expires_at']??0)<=time())throw new RuntimeException('RECOVERY_DEVELOPMENT_AUTHORIZATION_REQUIRED');
        $actor=$c['retention_operator_user_id']??0;$journal=self::journal($c);$scope=new UnifiedRegistrationDatabaseBoundary($c);
        $authorize=static function(string $operation)use($db,$c,$a,$actor,$scope):void{
            $scope->verify($db);if(UnifiedDevelopment::configuration()!==$c)throw new RuntimeException('RECOVERY_CONFIGURATION_CHANGED');
            $fresh=RegistrationRuntimeConfiguration::inspect($c);
            if($fresh['pins']['retention']!==$a['pins']['retention']||($fresh['retention']['execution_authorized']??null)!==true
                ||($fresh['retention']['expires_at']??0)<=time()||!in_array($actor,$a['trial']['reviewer_user_ids'],true)
                ||!in_array('registration.recovery.'.$operation,$c['staff_capabilities'][(string)$actor]??[],true))throw new RuntimeException('RECOVERY_OPERATOR_FORBIDDEN');
            $q=$db->prepare("SELECT id FROM users WHERE id=? AND role='admin' AND verification_status='verified'");$q->execute([$actor]);if((int)$q->fetchColumn()!==$actor)throw new RuntimeException('RECOVERY_OPERATOR_FORBIDDEN');
        };
        $authorize($action);
        return RegistrationTransaction::guard($db,function()use($db,$c,$a,$action,$op,$intake,$evidence,$backup,$journal,$authorize){
            if($action==='initialize'){$journal->initialize();return ['status'=>'RECOVERY_JOURNAL_INITIALIZED','checkpoint'=>$journal->snapshot()];}
            $catalog=static function($intake,$id)use($db,$a):array{
                $q=$db->prepare('SELECT e.*,r.revision,r.submitted_at,i.public_id AS intake_public FROM registration_intake_evidence e JOIN registration_intake_revisions r ON r.id=e.revision_id JOIN registration_intakes i ON i.id=r.intake_id WHERE i.public_id=? AND e.public_id=?');$q->execute([$intake,$id]);$e=$q->fetch(PDO::FETCH_ASSOC);
                if(!$e)throw new RuntimeException('RECOVERY_OWNED_EVIDENCE_REQUIRED');
                $trigger=$a['retention']['categories']['source_images']['trigger']??null;
                $event=match($trigger){'created'=>$e['created_at'],'submitted'=>$e['submitted_at'],'processed'=>$e['processed_at'],default=>null};
                if(!is_string($event))throw new RuntimeException('RECOVERY_RETENTION_EVENT_UNRESOLVED');
                $e['retention_due']=RegistrationRetention::due($a['retention'],'source_images',(new DateTimeImmutable($event,new DateTimeZone('UTC')))->getTimestamp(),time());
                if($e['purge_after']!==null&&(new DateTimeImmutable($e['purge_after'],new DateTimeZone('UTC')))->getTimestamp()<=time())$e['retention_due']=true;
                return $e;
            };
            $audit=static function(array $e,string $action,string $op,array $body)use($db,$c):void{
                $b=TrustedFactEnvelope::json(['actor_id'=>$c['retention_operator_user_id'],'evidence_id'=>$e['public_id']]+$body);$key=hash('sha256',$op);$hash=hash('sha256',$b);
                $q=$db->prepare('SELECT payload_hash FROM registration_intake_operations WHERE intake_id=(SELECT intake_id FROM registration_intake_revisions WHERE id=?) AND action=? AND request_key_hash=UNHEX(?)');$q->execute([$e['revision_id'],$action,$key]);$old=$q->fetchColumn();
                if($old!==false){if(!hash_equals(bin2hex($old),$hash))throw new RuntimeException('RECOVERY_AUDIT_CONFLICT');return;}
                $q=$db->prepare("INSERT INTO registration_intake_operations(intake_id,revision,action,request_key_hash,payload_hash,status,started_at,completed_at,result_code,response_schema_json) SELECT intake_id,revision,?,UNHEX(?),UNHEX(?),'succeeded',UTC_TIMESTAMP(6),UTC_TIMESTAMP(6),?,? FROM registration_intake_revisions WHERE id=?");
                $q->execute([$action,$key,$hash,$action,$b,$e['revision_id']]);if($q->rowCount()!==1)throw new RuntimeException('RECOVERY_AUDIT_UNCERTAIN');
            };
            $p=$c['registration_recovery'];$key=RegistrationRuntimeConfiguration::privateBytes($p['manifest_key_file']??'',32);
            $worker=new RegistrationEvidenceRecovery(realpath($c['private_root'].DIRECTORY_SEPARATOR.'private-images'.DIRECTORY_SEPARATOR.'id_verify')?:'',
                $p['backup_directory']??'',$key,$journal,UnifiedDevelopment::identityCipher(),$authorize,$catalog,$audit,$a['pins']['retention']);
            return match($action){'backup'=>$worker->backup($op,$intake,$evidence),'restore'=>$worker->restore($op,$backup,$intake,$evidence),'reconcile'=>$worker->reconcile($op,$backup,$intake,$evidence)};
        });
    }
}

final class RegistrationJournaledRetentionAsset implements RegistrationRetentionAsset
{
    public function __construct(private readonly RegistrationRetentionAsset $asset,private readonly RegistrationRecoveryJournal $journal,private readonly string $op){}
    public function inspect(array $e):array{return $this->asset->inspect($e)+['recovery_evidence_id'=>$e['public_id'],'recovery_binding'=>RegistrationRecoveryJournal::binding($e)];}
    public function erase(array $r):void
    {$this->journal->append('tombstone',$this->op,$r['recovery_evidence_id'],$r['recovery_binding']);$this->asset->erase($r);}
    public function absent(array $r):bool{return $this->asset->absent($r);}
}
