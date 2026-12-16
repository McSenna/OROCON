<?php
declare(strict_types=1);
require_once __DIR__.'/TextBeeV1Contract.php';

/** Private durable dispatch ledger. No credentials, recipient numbers or bodies
 * are retained. One file/lock must cover ALL scopes using a provider binding.
 * A reserved/uncertain delivery is never retried, even after provider key expiry.
 * Transports and approval checks are server-owned dependencies, never JSON flags.
 */
final class TextBeeCommittedDelivery
{
    public const SCOPES=['appointment','complaint_update','document_update','document_pickup','registration_decision'];
    public function __construct(private readonly string $file,private readonly string $binding,
        private readonly string $device,#[SensitiveParameter] private readonly string $hmacKey,
        private readonly Closure $authorize,private readonly Closure $readUsage,private readonly Closure $send)
    {
        if(preg_match('/^[a-f0-9]{64}$/D',$binding)!==1||strlen($hmacKey)!==32)throw new RuntimeException('TEXTBEE_PRIVATE_BINDING_REQUIRED');
        TextBeeV1Contract::deviceReadRequest($device);
        $parent=dirname($file);$real=realpath($parent);
        if($real===false||!is_dir($real)||is_link($parent)||strtolower(str_replace('\\','/',$real))!==strtolower(str_replace('\\','/',$parent))
            ||str_contains(strtolower(str_replace('\\','/',$real)),'/htdocs/')||basename($file)!=='textbee-delivery-ledger.json'
            ||(PHP_OS_FAMILY!=='Windows'&&(fileperms($real)&0077)!==0))throw new RuntimeException('TEXTBEE_PRIVATE_LEDGER_REQUIRED');
    }
    private static function hex(string $v):void{if(preg_match('/^[a-f0-9]{64}$/D',$v)!==1)throw new RuntimeException('TEXTBEE_COMMITTED_ID_REQUIRED');}
    public static function phone(string $v):string
    {
        if(preg_match('/^09[0-9]{9}$/D',$v))$v='+63'.substr($v,1);
        elseif(preg_match('/^639[0-9]{9}$/D',$v))$v='+'.$v;
        if(preg_match('/^\+639[0-9]{9}$/D',$v)!==1)throw new RuntimeException('TEXTBEE_PH_RECIPIENT_REQUIRED');return $v;
    }
    private static function persist($f,array $state):void
    {
        $raw=json_encode($state,JSON_THROW_ON_ERROR);
        if(!rewind($f)||fwrite($f,$raw)!==strlen($raw)||!ftruncate($f,strlen($raw))||!fflush($f)||!fsync($f))throw new RuntimeException('TEXTBEE_LEDGER_WRITE_UNCONFIRMED_NO_RETRY');
    }
    /** Returns provider acceptance only, never a fabricated delivery receipt.
     * $delivery must be the immutable key from a committed service outbox.
     * Authorization rechecks scope/owner/delivery, policy expiry and source
     * commitment; a mere success Boolean from an HTTP client is insufficient.
     */
    public function deliver(string $scope,string $phone,#[SensitiveParameter]string $message,int $owner,string $delivery,?int $now=null):array
    {
        $nativeClock=$now===null;$now??=time();self::hex($delivery);
        if(!in_array($scope,self::SCOPES,true)||$owner<1||$now<1)throw new RuntimeException('TEXTBEE_SCOPE_REQUIRED');
        $phone=self::phone($phone);$request=TextBeeV1Contract::sendRequest($this->device,$phone,$message,$delivery);
        // No private ledger or transport access until the actual server grant.
        if(($this->authorize)($scope,$owner,$delivery,$phone,$message)!==true)throw new RuntimeException('TEXTBEE_SEND_NOT_AUTHORIZED');
        clearstatcache(true,$this->file);
        if(file_exists($this->file)||is_link($this->file)){
            $s=lstat($this->file);if(!$s||!is_file($this->file)||is_link($this->file)||$s['nlink']!==1||$s['size']>4194304||(PHP_OS_FAMILY!=='Windows'&&($s['mode']&0077)!==0))throw new RuntimeException('TEXTBEE_LEDGER_CUSTODY_REQUIRED');
        }
        $created=false;$mask=umask(0077);try{$f=@fopen($this->file,'x+b');if($f!==false)$created=true;else $f=@fopen($this->file,'r+b');}finally{umask($mask);}
        if($f===false)throw new RuntimeException('TEXTBEE_LEDGER_UNAVAILABLE');
        try{
            if(!flock($f,LOCK_EX|LOCK_NB))throw new RuntimeException('TEXTBEE_DISPATCH_BUSY');
            $s=fstat($f);$p=lstat($this->file);
            if(!$s||!$p||($s['mode']&0170000)!==0100000||$s['nlink']!==1||$s['ino']!==$p['ino']||$s['dev']!==$p['dev']||is_link($this->file))throw new RuntimeException('TEXTBEE_LEDGER_CUSTODY_REQUIRED');
            $raw=stream_get_contents($f,4194305);if($raw===false||strlen($raw)>4194304)throw new RuntimeException('TEXTBEE_LEDGER_INVALID');
            if($raw===''){
                if(!$created)throw new RuntimeException('TEXTBEE_LEDGER_INVALID');
                $state=['schema'=>'textbee-committed-delivery.v1','binding'=>$this->binding,'records'=>[]];
            }else{
                try{$state=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(Throwable){throw new RuntimeException('TEXTBEE_LEDGER_INVALID');}
            }
            if(!is_array($state)||array_keys($state)!==['schema','binding','records']||$state['schema']!=='textbee-committed-delivery.v1'
                ||$state['binding']!==$this->binding||!is_array($state['records'])||!array_is_list($state['records'])||count($state['records'])>10000)throw new RuntimeException('TEXTBEE_LEDGER_INVALID');
            if($created)self::persist($f,$state);
            $payload=hash_hmac('sha256',json_encode([$scope,$phone,$message,$owner],JSON_THROW_ON_ERROR),$this->hmacKey);
            $seen=[];
            foreach($state['records']as $r){
                if(!is_array($r)||array_keys($r)!==['delivery','payload','reserved_at','outcome']||!is_string($r['delivery'])||!is_string($r['payload'])
                    ||preg_match('/^[a-f0-9]{64}$/D',$r['delivery'])!==1||preg_match('/^[a-f0-9]{64}$/D',$r['payload'])!==1||!is_int($r['reserved_at'])||$r['reserved_at']<1||$r['reserved_at']>$now||!is_array($r['outcome'])||isset($seen[$r['delivery']]))throw new RuntimeException('TEXTBEE_LEDGER_INVALID');
                $seen[$r['delivery']]=true;
                if($r['delivery']===$delivery){
                    if(!hash_equals($r['payload'],$payload))throw new RuntimeException('TEXTBEE_DELIVERY_PAYLOAD_CONFLICT');
                    return ['accepted'=>false,'delivery_state'=>'reserved_no_resend','sms_batch_id'=>$r['outcome']['sms_batch_id']??null,'automatic_retry'=>false,'code'=>'ALREADY_RESERVED_NO_RETRY'];
                }
            }
            if(count($state['records'])>=10000)throw new RuntimeException('TEXTBEE_LEDGER_REVIEW_REQUIRED');
            // Keep the private lock across the usage GET and send. SQL remains
            // outside this class; callers must commit their outbox beforehand.
            $snapshot=($this->readUsage)();
            // The usage GET may cross a clock boundary. Evaluate its returned
            // observation and reserve quota at the post-read time, rather than
            // rejecting a fresh response as future-dated against request start.
            // Explicit test clocks remain fixed; future observations still fail.
            if($nativeClock)$now=time();
            if(!is_array($snapshot)||!is_int($snapshot['observed_at']??null)||$snapshot['observed_at']>$now||$now-$snapshot['observed_at']>60||!is_array($snapshot['body']??null))throw new RuntimeException('TEXTBEE_FRESH_USAGE_REQUIRED');
            $u=TextBeeV1Contract::freeUsage($snapshot['body']);$period=$snapshot['body']['messages']['period'];
            $start=strtotime((string)($period['startedAt']??''));$end=strtotime((string)($period['resetsAt']??''));
            if($start===false||$end===false||$start>$now||$end<=$now||$end<=$start)throw new RuntimeException('TEXTBEE_PERIOD_WINDOW_REQUIRED');
            $daily=0;$periodCount=0;
            foreach($state['records']as $r){if(gmdate('Y-m-d',$r['reserved_at'])===gmdate('Y-m-d',$now))$daily++;if($r['reserved_at']>=$start)$periodCount++;}
            // Deliberately conservative: all local reservations, including
            // uncertain ones, count in addition to current provider usage. We
            // never reclaim quota by guessing whether a failed call sent.
            if(!$u['has_allowance']||$daily>=$u['windows']['today']['remaining']||$periodCount>=$u['windows']['period']['remaining'])throw new RuntimeException('TEXTBEE_QUOTA_RESERVED_OR_EXHAUSTED');
            if(($this->authorize)($scope,$owner,$delivery,$phone,$message)!==true)throw new RuntimeException('TEXTBEE_SEND_NOT_AUTHORIZED');
            $unknown=['accepted'=>false,'delivery_state'=>'unknown','sms_batch_id'=>null,'automatic_retry'=>false,'code'=>'TRANSPORT_UNCONFIRMED'];
            $index=count($state['records']);$state['records'][]=['delivery'=>$delivery,'payload'=>$payload,'reserved_at'=>$now,'outcome'=>$unknown];self::persist($f,$state);
            // Reservation is durable BEFORE the one and only provider POST.
            try{$response=($this->send)($request);$out=is_array($response)&&is_int($response['status']??null)&&is_string($response['body']??null)?TextBeeV1Contract::sendOutcome($response['status'],$response['body']):$unknown;}catch(Throwable){$out=$unknown;}
            $state['records'][$index]['outcome']=$out;self::persist($f,$state);return $out;
        }finally{flock($f,LOCK_UN);fclose($f);}
    }
    public function sender(string $scope):Closure
    {return function(string $phone,string $message,int $owner,string $delivery)use($scope):bool{return $this->deliver($scope,$phone,$message,$owner,$delivery)['accepted']===true;};}
}
