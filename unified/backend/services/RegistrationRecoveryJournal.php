<?php
declare(strict_types=1);
require_once __DIR__.'/TrustedFactEnvelope.php';
require_once __DIR__.'/kyc/RegistrationRuntimeConfiguration.php';
/** Private append-only HMAC journal OUTSIDE the database/backup restore set.
 * Current external checkpoint detects rollback; unavailable/inconsistent journal
 * is a hard stop. No automatic reconstruction, truncation, repair or policy.
 */
final class RegistrationRecoveryJournal
{
    public function __construct(private readonly array $p,private readonly int $actor=0){}
    private function ready():array
    {
        $p=$this->p;
        if(array_keys($p)!==['execution_authorized','dataset_id','directory','key_file','minimum_sequence','checkpoint_sha256','expires_at','approval_reference']
            ||$p['execution_authorized']!==true||!is_string($p['dataset_id'])||!preg_match('/^[a-f0-9]{32}$/D',$p['dataset_id'])
            ||!is_int($p['minimum_sequence'])||$p['minimum_sequence']<0||$p['minimum_sequence']>10000
            ||!is_string($p['checkpoint_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$p['checkpoint_sha256'])
            ||!is_int($p['expires_at'])||$p['expires_at']<=time()||!is_string($p['approval_reference'])||trim($p['approval_reference'])==='')throw new RuntimeException('RECOVERY_APPROVED_JOURNAL_REQUIRED');
        $root=TrustedFactEnvelope::directory($p['directory']);$key=RegistrationRuntimeConfiguration::privateBytes($p['key_file'],32);
        if(strlen($key)!==32)throw new RuntimeException('RECOVERY_KEY_REQUIRED');return [$root,$key];
    }
    public function initialize():void
    {
        [$root]=$this->ready();if($this->p['minimum_sequence']!==0||$this->p['checkpoint_sha256']!==$this->genesis())throw new RuntimeException('RECOVERY_INITIAL_CHECKPOINT_REQUIRED');
        if($this->actor<1)throw new RuntimeException('RECOVERY_OPERATOR_REQUIRED');
        // Exclusive two-file setup; partial initialization stays uncertain.
        TrustedFactEnvelope::exclusiveRequest($root.DIRECTORY_SEPARATOR.'LOCK',[]);
        TrustedFactEnvelope::exclusiveRequest($root.DIRECTORY_SEPARATOR.'HEAD.json',['sequence'=>0,'sha256'=>$this->genesis()]);
    }
    public function genesis():string{return hash('sha256','oroconnect-recovery-v1:'.$this->p['dataset_id']);}
    private function locked(Closure $work):mixed
    {
        [$root,$key]=$this->ready();$p=$root.DIRECTORY_SEPARATOR.'LOCK';
        RegistrationRuntimeConfiguration::privateBytes($p,16);$f=fopen($p,'r+b');if(!$f||!flock($f,LOCK_EX|LOCK_NB))throw new RuntimeException('RECOVERY_JOURNAL_BUSY');
        try{return $work($root,$key);}finally{flock($f,LOCK_UN);fclose($f);}
    }
    private function load(string $root,string $key):array
    {
        $head=TrustedFactEnvelope::object(RegistrationRuntimeConfiguration::privateBytes($root.DIRECTORY_SEPARATOR.'HEAD.json',1024));
        if(array_keys($head)!==['sequence','sha256']||!is_int($head['sequence'])||$head['sequence']<$this->p['minimum_sequence']||$head['sequence']>10000
            ||!is_string($head['sha256']))throw new RuntimeException('RECOVERY_HEAD_INVALID');
        $previous=$this->genesis();$events=[];$minimum=$this->p['minimum_sequence'];
        if($minimum===0&&$this->p['checkpoint_sha256']!==$previous)throw new RuntimeException('RECOVERY_CHECKPOINT_MISMATCH');
        for($i=1;$i<=$head['sequence'];$i++){
            $raw=RegistrationRuntimeConfiguration::privateBytes($root.DIRECTORY_SEPARATOR.sprintf('%06d.json',$i),8192);$v=TrustedFactEnvelope::object($raw);
            $body=$v['payload']??null;
            if(array_keys($v)!==['payload','hmac_sha256']||!is_array($body)||($body['dataset_id']??null)!==$this->p['dataset_id']
                ||($body['sequence']??null)!==$i||($body['previous_sha256']??null)!==$previous
                ||!is_string($v['hmac_sha256'])||!hash_equals(hash_hmac('sha256',TrustedFactEnvelope::json($body),$key),$v['hmac_sha256']))throw new RuntimeException('RECOVERY_CHAIN_INVALID');
            self::event($body['event']??[]);$previous=hash('sha256',$raw);
            if($i===$minimum&&!hash_equals($this->p['checkpoint_sha256'],$previous))throw new RuntimeException('RECOVERY_CHECKPOINT_MISMATCH');
            $events[]=$body['event'];
        }
        if(!hash_equals($head['sha256'],$previous)||file_exists($root.DIRECTORY_SEPARATOR.sprintf('%06d.json',$head['sequence']+1)))throw new RuntimeException('RECOVERY_ORPHAN_OR_ROLLBACK_RECONCILE');
        return ['sequence'=>$head['sequence'],'sha256'=>$previous,'events'=>$events];
    }
    private static function event(array $e):void
    {
        if(array_keys($e)!==['type','actor_id','operation_id','evidence_id','binding_sha256','hold_id','object_sha256','at']
            ||!is_int($e['actor_id'])||$e['actor_id']<1
            ||!in_array($e['type'],['hold','release','tombstone','backup_intent','backed_up','restore_intent','restored','restore_denied','partial_quarantined'],true)
            ||!is_int($e['at'])||$e['at']<1)throw new RuntimeException('RECOVERY_EVENT_INVALID');
        foreach(['operation_id'=>32,'evidence_id'=>32,'binding_sha256'=>64]as $k=>$length)if(!is_string($e[$k])||!preg_match('/^[a-f0-9]{'.$length.'}$/D',$e[$k]))throw new RuntimeException('RECOVERY_EVENT_INVALID');
        foreach(['hold_id'=>32,'object_sha256'=>64]as $k=>$length)if($e[$k]!==null&&(!is_string($e[$k])||!preg_match('/^[a-f0-9]{'.$length.'}$/D',$e[$k])))throw new RuntimeException('RECOVERY_EVENT_INVALID');
        if(in_array($e['type'],['hold','release'],true)&&$e['hold_id']===null)throw new RuntimeException('RECOVERY_HOLD_REQUIRED');
    }
    public function snapshot():array{return $this->locked(fn($root,$key)=>$this->load($root,$key));}
    public function receipt(string $type,string $operation,string $evidence,string $binding):?array
    {
        return $this->locked(function($root,$key)use($type,$operation,$evidence,$binding){$s=$this->load($root,$key);
            foreach($s['events']as $index=>$e)if($e['type']===$type&&$e['operation_id']===$operation&&$e['evidence_id']===$evidence){
                if($e['binding_sha256']!==$binding)throw new RuntimeException('RECOVERY_OWNERSHIP_CHANGED');
                $raw=RegistrationRuntimeConfiguration::privateBytes($root.DIRECTORY_SEPARATOR.sprintf('%06d.json',$index+1),8192);$v=TrustedFactEnvelope::object($raw);
                if(($v['payload']['event']??null)!==$e||!hash_equals(hash_hmac('sha256',TrustedFactEnvelope::json($v['payload']),$key),$v['hmac_sha256']))throw new RuntimeException('RECOVERY_CHAIN_INVALID');
                return ['event'=>$e,'journal'=>['sequence'=>$index+1,'sha256'=>hash('sha256',$raw)]];
            }return null;
        });
    }
    public static function disposition(array $state,string $evidence,string $binding):array
    {
        $held=[];$deleted=false;$inflight=[];
        foreach($state['events']as $e)if($e['evidence_id']===$evidence){
            if($e['binding_sha256']!==$binding)throw new RuntimeException('RECOVERY_OWNERSHIP_CHANGED');
            if($e['type']==='hold')$held[$e['hold_id']]=true;if($e['type']==='release')unset($held[$e['hold_id']]);
            if($e['type']==='tombstone')$deleted=true;
            if($e['type']==='restore_intent')$inflight[$e['operation_id']]=true;
            if(in_array($e['type'],['restored','restore_denied','partial_quarantined'],true))unset($inflight[$e['operation_id']]);
        }return ['deleted'=>$deleted,'held'=>$held!==[],'inflight'=>$inflight];
    }
    public function append(string $type,string $operation,string $evidence,string $binding,?string $hold=null,?string $object=null):array
    {
        $e=['type'=>$type,'actor_id'=>$this->actor,'operation_id'=>$operation,'evidence_id'=>$evidence,'binding_sha256'=>$binding,'hold_id'=>$hold,'object_sha256'=>$object,'at'=>time()];self::event($e);
        return $this->locked(function($root,$key)use($e){$s=$this->load($root,$key);$d=self::disposition($s,$e['evidence_id'],$e['binding_sha256']);
            if($e['type']==='tombstone'&&$d['held'])throw new RuntimeException('RECOVERY_PRESERVATION_HOLD');
            if(in_array($e['type'],['backup_intent','backed_up','restore_intent','restored'],true)&&($d['deleted']||$d['held']))throw new RuntimeException('RECOVERY_DELETION_OR_HOLD_BLOCKS_COPY');
            foreach($s['events']as $index=>$old)if($old['type']===$e['type']&&$old['operation_id']===$e['operation_id']&&$old['evidence_id']===$e['evidence_id']){
                $compare=$e;$compare['at']=$old['at'];if($compare!==$old)throw new RuntimeException('RECOVERY_OPERATION_CONFLICT');
                $prior=RegistrationRuntimeConfiguration::privateBytes($root.DIRECTORY_SEPARATOR.sprintf('%06d.json',$index+1),8192);
                return ['sequence'=>$index+1,'sha256'=>hash('sha256',$prior)];
            }
            if($e['type']==='release'){
                $active=false;foreach($s['events']as $v)if($v['evidence_id']===$e['evidence_id']&&$v['hold_id']===$e['hold_id']){
                    if($v['type']==='hold')$active=true;if($v['type']==='release')$active=false;
                }if(!$active)throw new RuntimeException('RECOVERY_HOLD_NOT_ACTIVE');
            }
            if($s['sequence']>=10000)throw new RuntimeException('RECOVERY_ROTATION_REQUIRED');
            $next=['payload'=>['dataset_id'=>$this->p['dataset_id'],'sequence'=>$s['sequence']+1,'previous_sha256'=>$s['sha256'],'event'=>$e]];
            $next['hmac_sha256']=hash_hmac('sha256',TrustedFactEnvelope::json($next['payload']),$key);
            $raw=TrustedFactEnvelope::json($next);TrustedFactEnvelope::exclusiveRequest($root.DIRECTORY_SEPARATOR.sprintf('%06d.json',$s['sequence']+1),$next);
            $head=['sequence'=>$s['sequence']+1,'sha256'=>hash('sha256',$raw)];$tmp=$root.DIRECTORY_SEPARATOR.'HEAD.next';
            TrustedFactEnvelope::exclusiveRequest($tmp,$head);
            if(!rename($tmp,$root.DIRECTORY_SEPARATOR.'HEAD.json'))throw new RuntimeException('RECOVERY_HEAD_UNCERTAIN');
            return $head;
        });
    }
    public static function binding(array $e):string
    {
        $v=[];foreach(['intake_public','public_id','revision','side','storage_reference','content_sha256']as $k){if(!array_key_exists($k,$e))throw new RuntimeException('RECOVERY_OWNED_EVIDENCE_REQUIRED');$v[$k]=$e[$k];}
        if(!is_string($v['content_sha256'])||strlen($v['content_sha256'])!==32)throw new RuntimeException('RECOVERY_OWNED_EVIDENCE_REQUIRED');
        foreach(['intake_public','public_id']as $k)if(!is_string($v[$k])||!preg_match('/^[a-f0-9]{32}$/D',$v[$k]))throw new RuntimeException('RECOVERY_OWNED_EVIDENCE_REQUIRED');
        if(!in_array($v['side'],['front','back'],true)||(!is_int($v['revision'])&&(!is_string($v['revision'])||!ctype_digit($v['revision'])))||(int)$v['revision']<1||(int)$v['revision']>10
            ||!is_string($v['storage_reference'])||!preg_match('~^uploads/id_verify/[a-f0-9]{64}\.(?:jpg|png)$~D',$v['storage_reference']))throw new RuntimeException('RECOVERY_OWNED_EVIDENCE_REQUIRED');
        $v['content_sha256']=bin2hex($v['content_sha256']);$v['revision']=(int)$v['revision'];return hash('sha256',TrustedFactEnvelope::json($v));
    }
}
