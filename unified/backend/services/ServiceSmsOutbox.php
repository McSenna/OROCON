<?php
declare(strict_types=1);
require_once __DIR__.'/VerificationService.php';

/** SMS supplement only. Existing Gmail OTP and in-app writes are untouched.
 * Enqueue shares the locked service transaction; dispatch follows commit.
 * No worker is scheduled or production scope enabled by including this file.
 */
final class ServiceSmsOutbox
{
    private static function q(PDO $db,string $sql,array $args=[]):PDOStatement{$q=$db->prepare($sql);$q->execute($args);return $q;}
    public static function document(PDO $db,int $actor,int $id):void
    {
        if(!$db->inTransaction())throw new LogicException('Service SMS requires its transaction.');
        $r=self::q($db,'SELECT user_id,status FROM document_requests WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);
        if(!$r||empty($r['user_id'])||!in_array($r['status'],['pending','approved','in_progress','rejected','released'],true))return;
        $version=(int)self::q($db,'SELECT COUNT(*) FROM document_request_status_log WHERE document_request_id=?',[$id])->fetchColumn();
        self::enqueue($db,$actor,(int)$r['user_id'],'document_update',(string)$id,$version,$r['status'],
            'OroConnect document request #'.$id.': '.str_replace('_',' ',$r['status']).'. Open your request securely for details. Physical payment, if required, is handled at pickup.');
    }
    public static function registrationApproved(PDO $db,int $actor,string $intake,int $revision):void
    {
        if(!$db->inTransaction())throw new LogicException('Service SMS requires its transaction.');
        if(preg_match('/^[a-f0-9]{32}$/D',$intake)!==1||$revision<1)throw new LogicException('Registration reference required.');
        $r=self::q($db,"SELECT i.user_id,i.current_revision,u.verification_status FROM registration_intakes i JOIN users u ON u.id=i.user_id WHERE i.public_id=?",[$intake])->fetch(PDO::FETCH_ASSOC);
        if(!$r||(int)$r['current_revision']!==$revision||$r['verification_status']!=='verified')throw new LogicException('Committed manual approval required.');
        self::enqueue($db,$actor,(int)$r['user_id'],'registration_decision',$intake,$revision,'verified',
            'OroConnect: authorized staff approved your registration. Your account is active. Sign in to access permitted barangay services.');
    }
    private static function enqueue(PDO $db,int $actor,int $owner,string $scope,string $id,int $version,string $event,string $message):void
    {
        $key=hash('sha256',json_encode([$scope,$id,$owner,$version,$event],JSON_THROW_ON_ERROR));$expr=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?"JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.delivery_key'))":"json_extract(metadata_json,'$.delivery_key')";
        if(self::q($db,"SELECT id FROM admin_action_audit_logs WHERE action_type='service_sms_queued' AND $expr=?",[$key])->fetchColumn()!==false)return;
        VerificationService::auditLogStrict($db,'service_sms_queued',$actor,$owner,['delivery_key'=>$key,'scope'=>$scope,'record_id'=>$id,'version'=>$version,'event'=>$event,'message'=>$message,'status'=>'queued_not_dispatched']);
    }
    public static function dispatch(PDO $db,int $actor,string $key,?callable $sender):array
    {
        if($db->inTransaction())throw new LogicException('SMS dispatch follows service commit.');
        if(preg_match('/^[a-f0-9]{64}$/D',$key)!==1)throw new RuntimeException('TEXTBEE_COMMITTED_ID_REQUIRED');
        if($sender===null)return ['status'=>'queued_provider_not_authorized'];
        $lock=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';$expr=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?"JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.delivery_key'))":"json_extract(metadata_json,'$.delivery_key')";
        $db->beginTransaction();
        try{
            $a=self::q($db,'SELECT role,verification_status FROM users WHERE id=?'.$lock,[$actor])->fetch(PDO::FETCH_ASSOC);
            if(!$a||!in_array($a['role'],['admin','resident'],true)||$a['verification_status']!=='verified')throw new RuntimeException('TEXTBEE_DISPATCH_STAFF_REQUIRED');
            $rows=self::q($db,"SELECT action_type,actor_user_id,target_user_id,metadata_json FROM admin_action_audit_logs WHERE action_type IN ('service_sms_queued','service_sms_reserved') AND $expr=? ORDER BY id".$lock,[$key])->fetchAll(PDO::FETCH_ASSOC);
            if(count($rows)!==1||$rows[0]['action_type']!=='service_sms_queued'){$db->rollBack();return ['status'=>'absent_or_already_reserved_no_resend'];}
            $v=json_decode($rows[0]['metadata_json'],true,16,JSON_THROW_ON_ERROR);$owner=(int)$rows[0]['target_user_id'];
            // A verified resident may dispatch only the fixed notification from
            // their own committed document submission, never a staff decision,
            // another owner, or a client-supplied recipient/message.
            if($a['role']!=='admin'&&($v['scope']!=='document_update'||$owner!==$actor||(int)$rows[0]['actor_user_id']!==$actor))throw new RuntimeException('TEXTBEE_DISPATCH_STAFF_REQUIRED');
            $u=self::q($db,'SELECT phone_number,verification_status FROM users WHERE id=?'.$lock,[$owner])->fetch(PDO::FETCH_ASSOC);
            if(!$u||$u['verification_status']!=='verified'||!preg_match('/^(?:09[0-9]{9}|(?:\+?63)9[0-9]{9})$/D',(string)$u['phone_number'])){$db->rollBack();return ['status'=>'eligible_recipient_required'];}
            if($v['scope']==='document_update'){
                $r=self::q($db,'SELECT user_id,status FROM document_requests WHERE id=?'.$lock,[$v['record_id']])->fetch(PDO::FETCH_ASSOC);
                $version=(int)self::q($db,'SELECT COUNT(*) FROM document_request_status_log WHERE document_request_id=?',[$v['record_id']])->fetchColumn();
                $current=$r&&(int)$r['user_id']===$owner&&$r['status']===$v['event']&&$version===$v['version'];
            }
            elseif($v['scope']==='registration_decision'){$r=self::q($db,'SELECT user_id,current_revision FROM registration_intakes WHERE public_id=?'.$lock,[$v['record_id']])->fetch(PDO::FETCH_ASSOC);$current=$r&&(int)$r['user_id']===$owner&&(int)$r['current_revision']===$v['version'];}
            else $current=false;
            if(!$current){$db->rollBack();return ['status'=>'superseded_not_dispatched'];}
            VerificationService::auditLogStrict($db,'service_sms_reserved',$actor,$owner,['delivery_key'=>$key,'scope'=>$v['scope'],'status'=>'delivery_unknown']);
            if(!$db->commit())throw new RuntimeException('SMS reservation outcome unknown.');
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        $status='delivery_unknown';try{if($sender($u['phone_number'],$v['message'],$owner,$key)===true)$status='provider_accepted_delivery_unconfirmed';}catch(Throwable){}
        VerificationService::auditLogStrict($db,'service_sms_result',$actor,$owner,['delivery_key'=>$key,'scope'=>$v['scope'],'status'=>$status]);return ['status'=>$status];
    }
}
