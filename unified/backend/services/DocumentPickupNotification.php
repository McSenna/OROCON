<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentServiceTransaction.php';
require_once __DIR__.'/DocumentFinanceService.php';
require_once __DIR__.'/VerificationService.php';
require_once __DIR__.'/DocumentServicePolicy.php';

/** Durable outbox in the existing strict audit ledger; never sends inside SQL.
 * An uncertain dispatch is NOT retried: provider acceptance is not delivery. */
final class DocumentPickupNotification
{
    private static function q(PDO $db,string $sql,array $args=[]):PDOStatement{$s=$db->prepare($sql);$s->execute($args);return $s;}
    public static function compose(array $r,array $fee):string
    {
        if(!isset(DocumentServicePolicy::TEMPLATES[$r['document_type']??''])||!is_int($fee['amount_centavos']??null)||$fee['amount_centavos']<0)throw new DocumentWorkflowException('A current saved pickup fee is required.',409);
        $amount=$fee['amount_centavos']===0?'Free document; no payment required.':'Prepare PHP '.number_format($fee['amount_centavos']/100,2,'.','').'; pay upon pickup.';
        return 'OroConnect: '.$r['document_type'].' request #'.(int)$r['id'].' is ready for pickup at Barangay Hall. '.$amount.' Bring the requester proof required by the approved service instructions.';
    }
    private static function events(PDO $db,int $id):array
    {
        $rows=self::q($db,"SELECT action_type,metadata_json FROM admin_action_audit_logs WHERE action_type IN ('document_pickup_queued','document_pickup_dispatch_reserved','document_pickup_dispatch_result') AND JSON_EXTRACT(metadata_json,'$.request_id')=CAST(? AS SIGNED) ORDER BY id",[$id])->fetchAll(PDO::FETCH_ASSOC);
        return array_map(fn($r)=>['action'=>$r['action_type'],'data'=>json_decode($r['metadata_json'],true,16,JSON_THROW_ON_ERROR)],$rows);
    }
    public static function enqueue(PDO $db,int $actor,int $id):void
    {
        if(!$db->inTransaction())throw new LogicException('Pickup outbox requires the status transaction.');
        if(self::events($db,$id)!==[])return;
        $r=self::q($db,'SELECT * FROM document_requests WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);
        if(!$r||$r['status']!=='ready_for_pickup')throw new DocumentWorkflowException('Only ready documents can queue pickup notices.',409);
        if(empty($r['user_id']))return; // Walk-in without linked account: no invented recipient.
        $fee=self::q($db,'SELECT amount_centavos,currency FROM document_request_fees WHERE request_id=?',[$id])->fetch(PDO::FETCH_ASSOC);
        if(!$fee||$fee['amount_centavos']===null||$fee['currency']!=='PHP')throw new DocumentWorkflowException('Saved fee required.',409);
        $fee['amount_centavos']=(int)$fee['amount_centavos'];$message=self::compose($r,$fee);
        $key=hash('sha256','document-pickup:'.$id.':'.$r['user_id'].':'.hash('sha256',$message));
        VerificationService::auditLogStrict($db,'document_pickup_queued',$actor,(int)$r['user_id'],['request_id'=>$id,'delivery_key'=>$key,'message'=>$message,'status'=>'queued_not_dispatched']);
        self::q($db,'INSERT INTO user_notifications(user_id,title,message) VALUES(?,?,?)',[(int)$r['user_id'],'Document ready for pickup',$message]);
    }
    public static function dispatch(PDO $db,int $actor,int $id,?callable $sender):array
    {
        if($db->inTransaction())throw new LogicException('SMS dispatch must follow committed preparation.');
        $reservation=DocumentServiceTransaction::run($db,function()use($db,$actor,$id,$sender):array{
            $lock=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
            $u=self::q($db,'SELECT role,verification_status FROM users WHERE id=?'.$lock,[$actor])->fetch(PDO::FETCH_ASSOC);
            if(!$u||$u['role']!=='admin'||$u['verification_status']!=='verified')throw new DocumentWorkflowException('Pickup dispatch is not authorized.',403);
            $r=self::q($db,'SELECT * FROM document_requests WHERE id=?'.$lock,[$id])->fetch(PDO::FETCH_ASSOC);
            if(!$r||$r['status']!=='ready_for_pickup')throw new DocumentWorkflowException('The document is not ready for pickup.',409);
            $events=self::events($db,$id);if($events===[])return ['status'=>'not_queued'];
            $queue=$events[0]['data'];
            foreach($events as $event)if($event['action']==='document_pickup_dispatch_reserved')return ['status'=>'already_reserved_no_resend'];
            if($sender===null)return ['status'=>'queued_provider_not_authorized'];
            $owner=self::q($db,'SELECT phone_number FROM users WHERE id=?',[$r['user_id']])->fetch(PDO::FETCH_ASSOC);
            if(!$owner||!preg_match('/^(?:09[0-9]{9}|(?:\+?63)9[0-9]{9})$/D',(string)$owner['phone_number']))return ['status'=>'queued_valid_recipient_required'];
            VerificationService::auditLogStrict($db,'document_pickup_dispatch_reserved',$actor,(int)$r['user_id'],['request_id'=>$id,'delivery_key'=>$queue['delivery_key'],'status'=>'reserved_delivery_unknown']);
            return ['status'=>'reserved','phone'=>$owner['phone_number'],'owner'=>(int)$r['user_id'],'message'=>$queue['message'],'delivery_key'=>$queue['delivery_key']];
        });
        if($reservation['status']!=='reserved')return $reservation;
        $status='delivery_unknown';try{if($sender($reservation['phone'],$reservation['message'],$reservation['owner'],$reservation['delivery_key'])===true)$status='provider_accepted_delivery_unconfirmed';}catch(Throwable){/* Never expose provider payload or resend uncertain work. */}
        DocumentServiceTransaction::run($db,function()use($db,$actor,$id,$reservation,$status):array{
            VerificationService::auditLogStrict($db,'document_pickup_dispatch_result',$actor,$reservation['owner'],['request_id'=>$id,'delivery_key'=>$reservation['delivery_key'],'status'=>$status]);return [];
        });
        return ['status'=>$status];
    }
    public static function status(PDO $db,int $id):array
    {
        $events=self::events($db,$id);if($events===[])return ['status'=>'not_queued'];
        return ['status'=>$events[count($events)-1]['data']['status']];
    }
}
