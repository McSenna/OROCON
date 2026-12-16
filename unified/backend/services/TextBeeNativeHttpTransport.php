<?php
declare(strict_types=1);
require_once __DIR__.'/TextBeeV1Contract.php';

/** Fixed native HTTPS transport only. Dispatch authority, committed events and
 * durable quotas remain in TextBeeServerTransport/TextBeeCommittedDelivery. */
final class TextBeeNativeHttpTransport
{
    public static function validateRequest(array $request):void
    {
        if(($request['method']??null)==='GET'){
            if($request!==TextBeeV1Contract::usageReadRequest())throw new RuntimeException('TEXTBEE_FIXED_TRANSPORT_REQUIRED');
            return;
        }
        $body=$request['body']??null;$headers=$request['headers']??null;
        if(($request['method']??null)!=='POST'||!is_array($body)||!is_array($headers)
            ||!is_string($headers['Idempotency-Key']??null)||!preg_match('/^oro-([a-f0-9]{64})$/D',$headers['Idempotency-Key'],$m)
            ||!is_array($body['recipients']??null)||count($body['recipients'])!==1
            ||!is_string($body['deviceId']??null)||!is_string($body['recipients'][0]??null)||!is_string($body['message']??null))throw new RuntimeException('TEXTBEE_FIXED_TRANSPORT_REQUIRED');
        $expected=TextBeeV1Contract::sendRequest($body['deviceId'],$body['recipients'][0],$body['message'],$m[1]);
        if($expected!==$request)throw new RuntimeException('TEXTBEE_FIXED_TRANSPORT_REQUIRED');
    }
    public static function execute(array $request,#[SensitiveParameter]string $key):array
    {
        self::validateRequest($request);
        if(preg_match('/^txb_[A-Za-z0-9]{32}$/D',$key)!==1)throw new RuntimeException('TEXTBEE_PRIVATE_KEY_BINDING_REQUIRED');
        $ch=curl_init();if($ch===false)throw new RuntimeException('TEXTBEE_TRANSPORT_UNAVAILABLE');$raw='';
        try{
            $headers=['Accept: application/json','x-api-key: '.$key];
            foreach($request['headers']??[]as $name=>$value)$headers[]=$name.': '.$value;
            curl_setopt_array($ch,[CURLOPT_URL=>$request['url'],CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_PROXY=>'',CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>6,CURLOPT_TIMEOUT=>15,CURLOPT_HTTPHEADER=>$headers,
                CURLOPT_WRITEFUNCTION=>static function($c,string $chunk)use(&$raw):int{if(strlen($raw)+strlen($chunk)>65536)return 0;$raw.=$chunk;return strlen($chunk);}]);
            if($request['method']==='POST')curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($request['body'],JSON_THROW_ON_ERROR)]);
            $ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$type=(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE);
            if($ok===false||!preg_match('/^application\/json(?:;|$)/i',$type))return ['status'=>0,'body'=>''];
            return ['status'=>$status,'body'=>$raw];
        }finally{curl_close($ch);}
    }
}
