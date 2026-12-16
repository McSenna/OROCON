<?php
declare(strict_types=1);

/** Offline request/response contract only. No network,credentials,dispatch or retry. */
final class TextBeeV1Contract
{
    private const BASE='https://api.textbee.dev/api/v1';
    private static function id(string $id):void
    {if(!preg_match('/^[a-f0-9]{24}$/D',$id))throw new InvalidArgumentException('TEXTBEE_DEVICE_BINDING_REQUIRED');}
    public static function deviceReadRequest(string $device):array
    {self::id($device);return ['method'=>'GET','url'=>self::BASE.'/gateway/devices/'.$device,'body'=>null];}
    public static function usageReadRequest():array
    {return ['method'=>'GET','url'=>self::BASE.'/billing/usage','body'=>null];}
    /** deliveryKey is the already committed outbox identity,not a fresh retry ID. */
    public static function sendRequest(string $device,string $phone,#[SensitiveParameter]string $message,string $deliveryKey):array
    {
        self::id($device);
        if(!preg_match('/^\+639[0-9]{9}$/D',$phone)||!preg_match('/^[a-f0-9]{64}$/D',$deliveryKey))throw new InvalidArgumentException('TEXTBEE_DELIVERY_BINDING_REQUIRED');
        if(trim($message)===''||preg_match('//u',$message)!==1||str_contains($message,"\0"))throw new InvalidArgumentException('TEXTBEE_MESSAGE_INVALID');
        // Provider counts astral characters as six bytes (modified UTF-8).
        $astral=preg_match_all('/[\x{10000}-\x{10FFFF}]/u',$message);
        if($astral===false||strlen($message)+2*$astral>9000)throw new InvalidArgumentException('TEXTBEE_MESSAGE_TOO_LONG');
        return ['method'=>'POST','url'=>self::BASE.'/gateway/send-sms','headers'=>['Content-Type'=>'application/json','Idempotency-Key'=>'oro-'.$deliveryKey],
            'body'=>['deviceId'=>$device,'recipients'=>[$phone],'message'=>$message]];
    }
    /** Never equates queue acceptance with handset delivery. Uncertain sends never retry automatically. */
    public static function sendOutcome(int $status,#[SensitiveParameter]string $raw):array
    {
        $base=['accepted'=>false,'delivery_state'=>'unknown','sms_batch_id'=>null,'automatic_retry'=>false];
        $code=match($status){0=>'TRANSPORT_UNCONFIRMED',400=>'REQUEST_OR_GATEWAY_CONFIGURATION',401=>'ACCOUNT_KEY_REJECTED',404=>'DEVICE_OR_ROUTE_BINDING_NOT_FOUND',409=>'IN_FLIGHT_OR_UNCERTAIN',422=>'IDEMPOTENCY_PAYLOAD_CONFLICT',429=>'QUOTA_EXHAUSTED',503=>'PROVIDER_UNAVAILABLE',default=>'UNCONFIRMED_RESPONSE'};
        if($status!==200||strlen($raw)>65536)return $base+['code'=>$code];
        try{$v=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(Throwable){return $base+['code'=>'UNCONFIRMED_RESPONSE'];}
        $d=is_array($v)?($v['data']??null):null;
        if(!is_array($d)||($d['success']??null)!==true||!is_string($d['smsBatchId']??null)||!preg_match('/^[a-f0-9]{24}$/D',$d['smsBatchId'])
            ||($d['recipientCount']??null)!==1||!empty($v['error'])||!empty($v['errors'])||!empty($d['error'])||!empty($d['errors'])
            ||(array_key_exists('success',$v)&&$v['success']!==true))return $base+['code'=>'UNCONFIRMED_RESPONSE'];
        return ['accepted'=>true,'delivery_state'=>'pending','sms_batch_id'=>$d['smsBatchId'],'automatic_retry'=>false,'code'=>'QUEUED_NOT_DELIVERED'];
    }
    /** Fixed free-plan metadata only. Does not authorize a recipient or reserve local quotas. */
    public static function freeUsage(array $v):array
    {
        if(($v['plan']['name']??null)!=='free'||($v['status']??null)!=='active'||!array_key_exists('price',$v['plan'])||$v['plan']['price']!==null
            ||!array_key_exists('interval',$v['plan'])||$v['plan']['interval']!==null||($v['paymentHold']??null)!==false)throw new RuntimeException('TEXTBEE_FREE_PLAN_NOT_CONFIRMED');
        $windows=[];
        foreach(['today','period']as $key){
            $w=$v['messages'][$key]??null;
            if(!is_array($w))throw new RuntimeException('TEXTBEE_USAGE_INVALID');
            foreach(['used','limit','remaining']as $field)if(!is_int($w[$field]??null)||$w[$field]<0)throw new RuntimeException('TEXTBEE_USAGE_INVALID');
            if($w['remaining']!==max(0,$w['limit']-$w['used']))throw new RuntimeException('TEXTBEE_USAGE_INCONSISTENT');
            $windows[$key]=array_intersect_key($w,array_flip(['used','limit','remaining']));
        }
        return ['plan'=>'free','windows'=>$windows,'has_allowance'=>$windows['today']['remaining']>0&&$windows['period']['remaining']>0,'send_authorized'=>false];
    }
}
