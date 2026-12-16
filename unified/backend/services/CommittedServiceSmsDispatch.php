<?php
declare(strict_types=1);
require_once __DIR__.'/ServiceSmsOutbox.php';
require_once __DIR__.'/TextBeeServerTransport.php';

/** Post-commit application hooks. The injected factory is server-owned; HTTP
 * input cannot select a transport, scope, recipient, body or approval Boolean.
 * Without the separately approved private transport, notifications stay queued.
 */
final class CommittedServiceSmsDispatch
{
    public static function document(PDO $db,int $actor,int $id,?Closure $factory=null):array
    {return self::dispatch($db,$actor,'document_update',(string)$id,$factory);}
    public static function registration(PDO $db,int $actor,array $decision,?Closure $factory=null):array
    {
        if(($decision['registration_status']??null)!=='verified'||($decision['manual_decision']??null)!==true)return ['status'=>'no_approved_activation_notification'];
        return self::dispatch($db,$actor,'registration_decision',$decision['intake_id']??'',$factory);
    }
    private static function dispatch(PDO $db,int $actor,string $scope,string $record,?Closure $factory):array
    {
        try{
            if($db->inTransaction())throw new LogicException('POST_COMMIT_SMS_REQUIRED');
            if($actor<1||($scope==='document_update'?preg_match('/^[1-9][0-9]{0,9}$/D',$record)!==1:preg_match('/^[a-f0-9]{32}$/D',$record)!==1))throw new InvalidArgumentException();
            $sender=$factory?($factory)($scope):TextBeeServerTransport::sender($scope);
            if($sender===null)return ['status'=>'queued_provider_not_authorized'];
            if(!is_callable($sender))throw new LogicException('SERVER_SENDER_REQUIRED');
            $json=static fn(string $field):string=>$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?"JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.".$field."'))":"CAST(json_extract(metadata_json,'$.".$field."') AS TEXT)";
            $q=$db->prepare("SELECT metadata_json FROM admin_action_audit_logs WHERE action_type='service_sms_queued' AND ".$json('scope').'=? AND '.$json('record_id').'=? ORDER BY id DESC LIMIT 1');
            $q->execute([$scope,$record]);$raw=$q->fetchColumn();
            if(!is_string($raw))return ['status'=>'no_committed_notification'];
            $v=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
            return ServiceSmsOutbox::dispatch($db,$actor,$v['delivery_key']??'',$sender);
        }catch(Throwable){
            // A notification failure cannot change a committed service result.
            // Retained outbox/ledger reservations determine whether it was sent.
            error_log('Committed service SMS unavailable; inspect retained notification evidence.');
            return ['status'=>'notification_unconfirmed_inspect_no_automatic_retry'];
        }
    }
}
