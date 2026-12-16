<?php
declare(strict_types=1);
require_once __DIR__.'/VerificationService.php';

/** Atomic in-app confirmation and durable SMS outbox in existing audit storage. */
final class AppointmentConfirmation
{
    private static function q(PDO $db,string $sql,array $args=[]):PDOStatement{$s=$db->prepare($sql);$s->execute($args);return $s;}
    public static function compose(array $r,string $instructions,string $event):string
    {
        return 'OroConnect appointment APT-'.str_pad((string)$r['id'],8,'0',STR_PAD_LEFT).': '.$r['reason'].'. '.$r['appointment_date'].' '.substr($r['start_time'],0,5).'-'.substr($r['end_time'],0,5).' (Asia/Manila), Barangay Hall. Status: '.$r['status'].'.'.($instructions!==''?' '.$instructions:'');
    }
    public static function enqueue(PDO $db,int $actor,array $row,string $instructions,string $event):void
    {
        if(!$db->inTransaction())throw new LogicException('Appointment notices require the scheduling transaction.');
        $message=self::compose($row,$instructions,$event);
        $key=hash('sha256',json_encode([$row['id'],$row['user_id'],$row['appointment_date'],$row['start_time'],$row['status'],$event],JSON_THROW_ON_ERROR));
        $sql="SELECT id FROM admin_action_audit_logs WHERE action_type='appointment_notice_queued' AND ".($db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?"JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.delivery_key'))":"json_extract(metadata_json,'$.delivery_key')").'=?';
        if(self::q($db,$sql,[$key])->fetchColumn()!==false)return;
        self::q($db,'INSERT INTO user_notifications(user_id,title,message) VALUES(?,?,?)',[(int)$row['user_id'],'Appointment '.$row['status'],$message]);
        VerificationService::auditLogStrict($db,'appointment_notice_queued',$actor,(int)$row['user_id'],['appointment_id'=>(int)$row['id'],'delivery_key'=>$key,'message'=>$message,'status'=>'queued_not_dispatched']);
    }
    /** Transport only after commit. At most one reservation per queued message; no uncertain resend. */
    public static function dispatch(PDO $db,int $actor,int $id,?callable $sender):array
    {
        if($db->inTransaction())throw new LogicException('Appointment transport must follow commit.');
        if($sender===null)return ['status'=>'queued_provider_not_authorized'];
        $result=[];$driver=$db->getAttribute(PDO::ATTR_DRIVER_NAME);$lock=$driver==='mysql'?' FOR UPDATE':'';
        $db->beginTransaction();
        try{
            $a=self::q($db,'SELECT role,verification_status FROM users WHERE id=?'.$lock,[$actor])->fetch(PDO::FETCH_ASSOC);
            $r=self::q($db,'SELECT user_id FROM appointments WHERE id=?'.$lock,[$id])->fetch(PDO::FETCH_ASSOC);
            if(!$a||!$r||$a['verification_status']==='suspended'||($a['role']!=='admin'&&(int)$r['user_id']!==$actor))throw new AppointmentWorkflowException('Appointment delivery not authorized.',403);
            $expr=$driver==='mysql'?"JSON_EXTRACT(metadata_json,'$.appointment_id')=CAST(? AS SIGNED)":"json_extract(metadata_json,'$.appointment_id')=CAST(? AS INTEGER)";
            $events=self::q($db,"SELECT action_type,metadata_json FROM admin_action_audit_logs WHERE action_type IN ('appointment_notice_queued','appointment_notice_reserved') AND $expr ORDER BY id",[$id])->fetchAll(PDO::FETCH_ASSOC);
            $reserved=[];foreach($events as $e)if($e['action_type']==='appointment_notice_reserved')$reserved[json_decode($e['metadata_json'],true,16,JSON_THROW_ON_ERROR)['delivery_key']]=true;
            $phone=self::q($db,'SELECT phone_number FROM users WHERE id=?',[$r['user_id']])->fetchColumn();
            $queues=array_values(array_filter($events,static fn($e)=>$e['action_type']==='appointment_notice_queued'));
            // Only the latest state is eligible for SMS; old queued confirmations remain evidence.
            foreach(array_slice($queues,-1) as $e){$v=json_decode($e['metadata_json'],true,16,JSON_THROW_ON_ERROR);if(isset($reserved[$v['delivery_key']]))continue;
                if(!preg_match('/^(?:09[0-9]{9}|(?:\+?63)9[0-9]{9})$/D',(string)$phone))continue;
                VerificationService::auditLogStrict($db,'appointment_notice_reserved',$actor,(int)$r['user_id'],['appointment_id'=>$id,'delivery_key'=>$v['delivery_key'],'status'=>'delivery_unknown']);$result[]=$v+['phone'=>$phone,'owner'=>(int)$r['user_id']];
            }
            if(!$db->commit())throw new RuntimeException('Notification reservation commit unconfirmed.');
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        $statuses=[];foreach($result as $v){$status='delivery_unknown';try{if($sender($v['phone'],$v['message'],$v['owner'],$v['delivery_key'])===true)$status='provider_accepted_delivery_unconfirmed';}catch(Throwable){}
            VerificationService::auditLogStrict($db,'appointment_notice_result',$actor,$v['owner'],['appointment_id'=>$id,'delivery_key'=>$v['delivery_key'],'status'=>$status]);$statuses[]=$status;
        }
        return ['status'=>$statuses?'dispatched_delivery_unconfirmed':'no_unreserved_notices','results'=>$statuses];
    }
}
