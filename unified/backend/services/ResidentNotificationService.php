<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/MailService.php';
require_once __DIR__ . '/SMSService.php';
require_once __DIR__ . '/VerificationService.php';
require_once __DIR__ . '/ComplaintWorkflowException.php';

final class ResidentNotificationService
{
    /** Internal only: caller already owns the intake transaction/row lock.
     * Same existing notification/audit stores; no email, SMS or biometric data.
     * Replays share the immutable intake/revision/event key. Any failure rolls
     * back the registration transition; no successful-but-lost in-app notice.
     */
    public static function queueRegistration(PDO $db,string $intake,int $revision,string $event):void
    {
        if(!$db->inTransaction())throw new LogicException('Registration notice requires its transaction.');
        $messages=[
            'submitted'=>['Registration received','Your registration was received. Verification is pending.'],
            'resubmitted'=>['Registration resubmitted','Your corrections were received. Fresh verification is pending.'],
            'automatically_approved'=>['Registration approved','Your account was automatically approved. Sign in again to access resident services.'],
        ];
        if(!preg_match('/^[a-f0-9]{32}$/D',$intake)||$revision<1||!isset($messages[$event]))throw new LogicException('Invalid registration notice.');
        $s=$db->prepare('SELECT i.user_id,i.current_revision,i.workflow_state,u.role,u.verification_status FROM registration_intakes i JOIN users u ON u.id=i.user_id WHERE i.public_id=?');$s->execute([$intake]);$row=$s->fetch(PDO::FETCH_ASSOC);
        $approved=$event==='automatically_approved';
        if(!$row||(int)$row['user_id']<1||(int)$row['current_revision']!==$revision||$row['role']!=='resident'
            ||$row['verification_status']!==($approved?'verified':'pending')
            ||!in_array($row['workflow_state'],['awaiting_biometrics','admin_review'],true))throw new LogicException('Registration notice state changed.');
        $key=hash('sha256',json_encode([$intake,$revision,$event],JSON_THROW_ON_ERROR));
        $expr=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?"JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.delivery_key'))":"json_extract(metadata_json,'$.delivery_key')";
        $s=$db->prepare("SELECT id FROM admin_action_audit_logs WHERE action_type='registration_notice_queued' AND $expr=?");$s->execute([$key]);if($s->fetchColumn()!==false)return;
        [$title,$message]=$messages[$event];$owner=(int)$row['user_id'];
        $db->prepare('INSERT INTO user_notifications(user_id,title,message) VALUES(?,?,?)')->execute([$owner,$title,$message]);
        VerificationService::auditLogStrict($db,'registration_notice_queued',$owner,$owner,['intake_id'=>$intake,'revision'=>$revision,'event'=>$event,'delivery_key'=>$key,'status'=>'in_app_recorded_no_external_dispatch']);
    }
    /** Same audit-backed outbox pattern as appointments; no new notification store. */
    public static function queueComplaint(PDO $db,int $actor,int $id,int $owner,string $event,int $version):void
    {
        if(!$db->inTransaction())throw new LogicException('Complaint notifications require the complaint transaction.');
        $key=hash('sha256',json_encode([$id,$owner,$event,$version],JSON_THROW_ON_ERROR));
        $expr=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?"JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.delivery_key'))":"json_extract(metadata_json,'$.delivery_key')";
        $s=$db->prepare("SELECT id FROM admin_action_audit_logs WHERE action_type='complaint_notice_queued' AND $expr=?");$s->execute([$key]);if($s->fetchColumn()!==false)return;
        $reference='C-'.str_pad((string)$id,8,'0',STR_PAD_LEFT);
        $message='OroConnect complaint '.$reference.($event==='received'?' was received. Receipt does not confirm the allegations.':($event==='response'?' has an official response.':' has a handling update: '.str_replace('_',' ',$event).'.')).' Open My Complaints securely for details. OroConnect is not emergency dispatch.';
        $db->prepare('INSERT INTO user_notifications(user_id,title,message) VALUES(?,?,?)')->execute([$owner,$event==='received'?'Complaint received':($event==='response'?'Complaint response':'Complaint update'),$message]);
        VerificationService::auditLogStrict($db,'complaint_notice_queued',$actor,$owner,['complaint_id'=>$id,'delivery_key'=>$key,'message'=>$message,'status'=>'queued_not_dispatched']);
    }
    /** At most one dispatch reservation; uncertain SMS must never be retried blindly. */
    public static function dispatchComplaint(PDO $db,int $actor,int $id,?callable $sender):array
    {
        if($db->inTransaction())throw new LogicException('Complaint transport must follow commit.');
        if($sender===null)return ['status'=>'queued_provider_not_authorized'];
        $driver=$db->getAttribute(PDO::ATTR_DRIVER_NAME);$lock=$driver==='mysql'?' FOR UPDATE':'';$send=null;
        $db->beginTransaction();
        try{
            $s=$db->prepare('SELECT role,verification_status FROM users WHERE id=?'.$lock);$s->execute([$actor]);$a=$s->fetch(PDO::FETCH_ASSOC);
            $s=$db->prepare('SELECT user_id FROM complaints WHERE id=?'.$lock);$s->execute([$id]);$owner=$s->fetchColumn();
            if(!$a||$owner===false||$a['verification_status']==='suspended'||($a['role']!=='admin'&&(int)$owner!==$actor))throw new ComplaintWorkflowException('Complaint notification access denied.',403);
            $expr=$driver==='mysql'?"JSON_EXTRACT(metadata_json,'$.complaint_id')=CAST(? AS SIGNED)":"json_extract(metadata_json,'$.complaint_id')=CAST(? AS INTEGER)";
            $s=$db->prepare("SELECT action_type,metadata_json FROM admin_action_audit_logs WHERE action_type IN ('complaint_notice_queued','complaint_notice_reserved') AND $expr ORDER BY id");$s->execute([$id]);$events=$s->fetchAll(PDO::FETCH_ASSOC);$queued=[];$reserved=[];
            foreach($events as $e){$v=json_decode($e['metadata_json'],true,16,JSON_THROW_ON_ERROR);if($e['action_type']==='complaint_notice_queued')$queued[]=$v;else $reserved[$v['delivery_key']]=true;}
            $s=$db->prepare('SELECT phone_number FROM users WHERE id=?');$s->execute([(int)$owner]);$phone=$s->fetchColumn();
            $v=$queued?end($queued):null;
            if($v&&!isset($reserved[$v['delivery_key']])&&preg_match('/^(?:09[0-9]{9}|(?:\+?63)9[0-9]{9})$/D',(string)$phone)){
                VerificationService::auditLogStrict($db,'complaint_notice_reserved',$actor,(int)$owner,['complaint_id'=>$id,'delivery_key'=>$v['delivery_key'],'status'=>'delivery_unknown']);$send=$v+['phone'=>$phone,'owner'=>(int)$owner];
            }
            if(!$db->commit())throw new RuntimeException('Complaint notification reservation unconfirmed.');
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        if($send===null)return ['status'=>'no_unreserved_notices'];
        $status='delivery_unknown';try{if($sender($send['phone'],$send['message'],$send['owner'],$send['delivery_key'])===true)$status='provider_accepted_delivery_unconfirmed';}catch(Throwable){}
        VerificationService::auditLogStrict($db,'complaint_notice_result',$actor,$send['owner'],['complaint_id'=>$id,'delivery_key'=>$send['delivery_key'],'status'=>$status]);
        return ['status'=>$status];
    }
    public static function notify(int $userId, string $title, string $message, bool $email = true, bool $sms = false, string $template = 'service_update'): void
    {
        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare('INSERT INTO user_notifications (user_id, title, message) VALUES (:user_id, :title, :message)');
            $stmt->execute([':user_id' => $userId, ':title' => $title, ':message' => $message]);

            $user = $pdo->prepare('SELECT name, email, phone_number FROM users WHERE id = :id LIMIT 1');
            $user->execute([':id' => $userId]);
            $recipient = $user->fetch(PDO::FETCH_ASSOC);
            if (!$recipient) return;

            if ($email) {
                MailService::send(
                    (string) $recipient['email'],
                    $title . ' - OroConnect',
                    '<p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>',
                    $userId,
                    null,
                    null,
                    $template
                );
            }
            if ($sms) {
                SMSService::send((string) $recipient['phone_number'], $message, $userId, null, null, $template);
            }
        } catch (Throwable $e) {
            error_log('[resident notification] Notification processing failed.');
        }
    }
}
