<?php
declare(strict_types=1);
require_once __DIR__.'/TextBeeCommittedDelivery.php';
require_once __DIR__.'/TextBeeNativeHttpTransport.php';

/** Disabled-by-default server composition. No key is read without a separately
 * approved private dispatch policy and native server environment switch.
 * This is not enabled by the successful read-only binding or by client input.
 */
final class TextBeeServerTransport
{
    public static function sender(string $scope):?Closure
    {
        try{return self::compose($scope);}catch(Throwable){error_log('TextBee approved transport unavailable; service notification remains queued.');return null;}
    }
    private static function compose(string $scope):?Closure
    {
        if(!in_array($scope,TextBeeCommittedDelivery::SCOPES,true))return null;
        if(!defined('OROCONNECT_UNIFIED_ACTIVE')||OROCONNECT_UNIFIED_ACTIVE!==true||getenv('OROCONNECT_TEXTBEE_DISPATCH_APPROVED')!=='1')return null;
        require_once __DIR__.'/../config/UnifiedDevelopment.php';$c=UnifiedDevelopment::configuration();
        if(!in_array($c['environment']??null,['genuine-development','official-release'],true))return null;
        $p=$c['textbee_dispatch']??null;
        if(!is_array($p)||!is_string($p['policy_file']??null)||!is_string($p['policy_sha256']??null)||preg_match('/^[a-f0-9]{64}$/D',$p['policy_sha256'])!==1)return null;
        require_once __DIR__.'/kyc/RegistrationRuntimeConfiguration.php';
        $raw=RegistrationRuntimeConfiguration::privateBytes($p['policy_file'],16384);
        if(!hash_equals($p['policy_sha256'],hash('sha256',$raw)))throw new RuntimeException('TEXTBEE_PRIVATE_POLICY_CHANGED');
        $policy=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if(($policy['schema']??null)!=='oroconnect-textbee-dispatch.v1'||($policy['approved']??null)!==true||!is_int($policy['expires_at']??null)||$policy['expires_at']<=time()
            ||!is_array($policy['scopes']??null)||!in_array($scope,$policy['scopes'],true)||array_diff($policy['scopes'],TextBeeCommittedDelivery::SCOPES)!==[]
            ||!is_string($policy['approval_reference']??null)||preg_match('/^[A-Za-z0-9._:\/-]{1,120}$/D',$policy['approval_reference'])!==1
            ||($policy['free_only']??null)!==true||($policy['automatic_retry']??null)!==false||($policy['daily_limit']??null)!==50||($policy['period_limit']??null)!==300
            ||($policy['database']??null)!==($c['db_name']??null)||!is_string($policy['device_id']??null)||!is_string($policy['binding_sha256']??null))throw new RuntimeException('TEXTBEE_APPROVED_DISPATCH_POLICY_REQUIRED');
        $sources=$policy['source_sha256']??null;
        foreach(['TextBeeServerTransport.php','TextBeeCommittedDelivery.php','TextBeeV1Contract.php','TextBeeNativeHttpTransport.php']as $name)
            if(!is_array($sources)||!is_string($sources[$name]??null)||!hash_equals(hash_file('sha256',__DIR__.'/'.$name),$sources[$name]))throw new RuntimeException('TEXTBEE_DISPATCH_SOURCE_CHANGED');
        $key=RegistrationRuntimeConfiguration::privateBytes($policy['api_key_file']??'',512);
        if(preg_match('/^txb_[A-Za-z0-9]{32}$/D',$key)!==1||!is_string($policy['api_key_sha256']??null)||!hash_equals($policy['api_key_sha256'],hash('sha256',$key)))throw new RuntimeException('TEXTBEE_PRIVATE_KEY_BINDING_REQUIRED');
        $hmac=RegistrationRuntimeConfiguration::privateBytes($policy['ledger_key_file']??'',32);
        if(strlen($hmac)!==32||!is_string($policy['ledger_key_sha256']??null)||!hash_equals($policy['ledger_key_sha256'],hash('sha256',$hmac)))throw new RuntimeException('TEXTBEE_PRIVATE_LEDGER_KEY_REQUIRED');
        $http=static fn(array $request):array=>TextBeeNativeHttpTransport::execute($request,$key);
        $authorize=static function(string $actual,int $owner,string $delivery,string $phone,string $message)use($policy,$scope,$c,$p):bool{
            if($actual!==$scope||$policy['expires_at']<=time()||getenv('OROCONNECT_TEXTBEE_DISPATCH_APPROVED')!=='1')return false;
            if(!hash_equals($p['policy_sha256'],hash('sha256',RegistrationRuntimeConfiguration::privateBytes($p['policy_file'],16384))))return false;
            $db=getDatabase();if($db->inTransaction())throw new RuntimeException('TEXTBEE_COMMITTED_OUTBOX_REQUIRED');UnifiedDevelopment::verifyDatabase($db,$c);
            $q=$db->prepare('SELECT phone_number FROM users WHERE id=? AND role=\'resident\' AND verification_status=\'verified\'');$q->execute([$owner]);$saved=$q->fetchColumn();
            if(!is_string($saved)||TextBeeCommittedDelivery::phone($saved)!==$phone)return false;
            $actions=match($scope){'appointment'=>['appointment_notice_queued','appointment_notice_reserved'],'complaint_update'=>['complaint_notice_queued','complaint_notice_reserved'],
                'document_pickup'=>['document_pickup_queued','document_pickup_dispatch_reserved'],default=>['service_sms_queued','service_sms_reserved']};
            $q=$db->prepare("SELECT action_type,metadata_json FROM admin_action_audit_logs WHERE target_user_id=? AND action_type IN (?,?) AND JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.delivery_key'))=? ORDER BY id");$q->execute([$owner,...$actions,$delivery]);$queued=$reserved=false;
            foreach($q->fetchAll(PDO::FETCH_ASSOC)as $r){$v=json_decode($r['metadata_json'],true,16,JSON_THROW_ON_ERROR);if(($v['scope']??$scope)!==$scope)return false;if($r['action_type']===$actions[0]&&($v['message']??null)===$message)$queued=true;if($r['action_type']===$actions[1])$reserved=true;}
            return $queued&&$reserved;
        };
        $usage=static function()use($http,$policy):array{$r=$http(TextBeeV1Contract::usageReadRequest());if($r['status']!==200)throw new RuntimeException('TEXTBEE_USAGE_UNCONFIRMED');$body=json_decode($r['body'],true,16,JSON_THROW_ON_ERROR);
            $u=TextBeeV1Contract::freeUsage($body);if($u['windows']['today']['limit']!==$policy['daily_limit']||$u['windows']['period']['limit']!==$policy['period_limit'])throw new RuntimeException('TEXTBEE_FREE_QUOTA_CHANGED');return ['observed_at'=>time(),'body'=>$body];};
        $ledger=new TextBeeCommittedDelivery($policy['ledger_file']??'',$policy['binding_sha256'],$policy['device_id'],$hmac,$authorize,$usage,$http);
        return $ledger->sender($scope);
    }
}
