<?php
declare(strict_types=1);

/** Durable OTP reservation only. No SMTP,OTP values,email addresses or providers.
 * Separate from the enhanced facial/provider trial quota. An uncertain send
 * keeps its reservation; this component never releases/retries it automatically.
 */
final class BasicRegistrationMailQuota
{
    public function __construct(private readonly string $file,private readonly string $releaseSha256,private readonly array $limits)
    {
        if(preg_match('/^[a-f0-9]{64}$/D',$releaseSha256)!==1||array_diff(array_keys($limits),['per_hour','per_utc_day','per_recipient_per_hour','total_per_release'])!==[]||count($limits)!==4)
            throw new RuntimeException('BASIC_MAIL_QUOTA_POLICY_REQUIRED');
        foreach(['per_hour'=>1000,'per_utc_day'=>5000,'per_recipient_per_hour'=>20,'total_per_release'=>10000]as $key=>$max)
            if(!is_int($limits[$key]??null)||$limits[$key]<1||$limits[$key]>$max)throw new RuntimeException('BASIC_MAIL_QUOTA_POLICY_REQUIRED');
        if($limits['per_recipient_per_hour']>$limits['per_hour']||$limits['per_hour']>$limits['per_utc_day']||$limits['per_utc_day']>$limits['total_per_release'])throw new RuntimeException('BASIC_MAIL_QUOTA_POLICY_REQUIRED');
        $parent=dirname($file);$real=realpath($parent);
        if($real===false||!is_dir($parent)||is_link($parent)||strtolower(str_replace('\\','/',$real))!==strtolower(str_replace('\\','/',$parent))
            ||str_contains(strtolower(str_replace('\\','/',$real)),'/htdocs/')||basename($file)!=='basic-registration-mail-quota.json')throw new RuntimeException('BASIC_MAIL_PRIVATE_LEDGER_REQUIRED');
        if(PHP_OS_FAMILY!=='Windows'&&(fileperms($parent)&0077)!==0)throw new RuntimeException('BASIC_MAIL_PRIVATE_LEDGER_REQUIRED');
    }
    /** deliverySha256 is the stable private-key HMAC of the existing challenge,
     * not a newly generated attempt ID. recipientSha256 is separately keyed.
     * Neither the six-digit code nor recipient address is retained here. */
    public function reserve(string $deliverySha256,string $recipientSha256,?int $now=null):void
    {
        $now??=time();if($now<1||preg_match('/^[a-f0-9]{64}$/D',$deliverySha256)!==1||preg_match('/^[a-f0-9]{64}$/D',$recipientSha256)!==1)throw new RuntimeException('BASIC_MAIL_RESERVATION_ID_REQUIRED');
        clearstatcache(true,$this->file);
        if(file_exists($this->file)||is_link($this->file)){
            $s=lstat($this->file);if(!$s||is_link($this->file)||!is_file($this->file)||$s['nlink']!==1||$s['size']>2097152||(PHP_OS_FAMILY!=='Windows'&&($s['mode']&0077)!==0))throw new RuntimeException('BASIC_MAIL_LEDGER_CUSTODY_REQUIRED');
        }
        $created=false;$mask=umask(0077);
        try{$f=@fopen($this->file,'x+b');if($f!==false)$created=true;else $f=@fopen($this->file,'r+b');}finally{umask($mask);}
        if($f===false)throw new RuntimeException('BASIC_MAIL_LEDGER_UNAVAILABLE');
        try{
            if(!flock($f,LOCK_EX|LOCK_NB))throw new RuntimeException('BASIC_MAIL_LEDGER_BUSY');
            $s=fstat($f);$current=lstat($this->file);
            if(!$s||!$current||($s['mode']&0170000)!==0100000||$s['nlink']!==1||$s['ino']!==$current['ino']||$s['dev']!==$current['dev']||is_link($this->file))throw new RuntimeException('BASIC_MAIL_LEDGER_CUSTODY_REQUIRED');
            $raw=stream_get_contents($f,2097153);if($raw===false||strlen($raw)>2097152)throw new RuntimeException('BASIC_MAIL_LEDGER_INVALID');
            $binding=hash('sha256',json_encode([$this->releaseSha256,$this->limits],JSON_THROW_ON_ERROR));
            if($raw===''){
                // An empty existing file can be an uncertain previous write; only a
                // just-created zero-byte file may initialize this reservation ledger.
                if(!$created)throw new RuntimeException('BASIC_MAIL_LEDGER_INVALID');
                $state=['schema'=>'basic-registration-mail-quota.v1','binding'=>$binding,'reservations'=>[]];
            }else{
                try{$state=json_decode($raw,true,12,JSON_THROW_ON_ERROR);}catch(JsonException){throw new RuntimeException('BASIC_MAIL_LEDGER_INVALID');}
                if(!is_array($state)||array_keys($state)!==['schema','binding','reservations']||$state['schema']!=='basic-registration-mail-quota.v1'||!is_string($state['binding']??null)||!hash_equals($binding,$state['binding'])||!is_array($state['reservations'])||!array_is_list($state['reservations'])||count($state['reservations'])>10000)throw new RuntimeException('BASIC_MAIL_LEDGER_INVALID');
            }
            $hour=gmdate('Y-m-d H',$now);$day=gmdate('Y-m-d',$now);$hourCount=0;$dayCount=0;$recipientCount=0;$seen=[];
            foreach($state['reservations']as $record){
                if(!is_array($record)||array_keys($record)!==['delivery','recipient','reserved_at']||!is_string($record['delivery']??null)||!is_string($record['recipient']??null)||preg_match('/^[a-f0-9]{64}$/D',$record['delivery'])!==1||preg_match('/^[a-f0-9]{64}$/D',$record['recipient'])!==1||!is_int($record['reserved_at']??null)||$record['reserved_at']<1||$record['reserved_at']>$now||isset($seen[$record['delivery']]))throw new RuntimeException('BASIC_MAIL_LEDGER_INVALID');
                $seen[$record['delivery']]=true;
                if(hash_equals($record['delivery'],$deliverySha256))throw new RuntimeException('BASIC_MAIL_ALREADY_RESERVED_NO_RETRY');
                if(gmdate('Y-m-d H',$record['reserved_at'])===$hour){$hourCount++;if(hash_equals($record['recipient'],$recipientSha256))$recipientCount++;}
                if(gmdate('Y-m-d',$record['reserved_at'])===$day)$dayCount++;
            }
            if(count($state['reservations'])>=$this->limits['total_per_release']||$hourCount>=$this->limits['per_hour']||$dayCount>=$this->limits['per_utc_day']||$recipientCount>=$this->limits['per_recipient_per_hour'])throw new RuntimeException('BASIC_MAIL_QUOTA_EXHAUSTED');
            $state['reservations'][]=['delivery'=>$deliverySha256,'recipient'=>$recipientSha256,'reserved_at'=>$now];$next=json_encode($state,JSON_THROW_ON_ERROR);
            if(!rewind($f)||fwrite($f,$next)!==strlen($next)||!ftruncate($f,strlen($next))||!fflush($f)||(function_exists('fsync')&&!fsync($f)))throw new RuntimeException('BASIC_MAIL_RESERVATION_UNCONFIRMED_NO_DISPATCH');
        }finally{flock($f,LOCK_UN);fclose($f);}
    }
}
