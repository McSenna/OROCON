<?php
declare(strict_types=1);
require_once __DIR__ . '/AppointmentWorkflowException.php';
require_once __DIR__ . '/VerificationService.php';
require_once __DIR__ . '/AppointmentOfficialService.php';

final class AppointmentWorkflowService
{
    public const STATUSES=['pending','approved','completed','cancelled','rejected'];
    public const OCCUPY=['pending','approved','completed'];
    private static function now(): DateTimeImmutable { return new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')); }
    public static function date(mixed $value): string {
        if (!is_string($value) || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$value)) throw new AppointmentWorkflowException('Use a date in YYYY-MM-DD format.');
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value,new DateTimeZone('Asia/Manila'));
        if (!$date || $date->format('Y-m-d')!==$value || $date->format('Y')<'1000') throw new AppointmentWorkflowException('Enter a valid calendar date.');
        return $value;
    }
    public static function time(mixed $value): string {
        if (!is_string($value) || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::00)?$/D',$value)) throw new AppointmentWorkflowException('Use a valid HH:MM time with zero seconds.');
        return strlen($value)===5?$value . ':00':$value;
    }
    public static function zone(mixed $value): void {
        if ($value!==null && $value!=='Asia/Manila') throw new AppointmentWorkflowException('Appointment dates and times use Asia/Manila.');
    }
    private static function text(mixed $value,int $limit,string $label): string {
        if (!is_string($value) || trim($value)==='' || mb_strlen($value)>$limit) throw new AppointmentWorkflowException($label . ' is required and must contain at most ' . $limit . ' characters.');
        return trim($value);
    }
    private static function transaction(PDO $pdo,callable $work): array {
        $owns=!$pdo->inTransaction();
        if ($owns) { if (!$pdo->beginTransaction()) throw new RuntimeException('Appointment transaction begin was not acknowledged.'); }
        elseif ($pdo->exec('SAVEPOINT oc09_appointment')===false) throw new RuntimeException('Appointment savepoint was not acknowledged.');
        try {
            $result=$work();
            if ($owns) { if (!$pdo->commit()) throw new RuntimeException('Appointment transaction commit was not acknowledged.'); }
            elseif ($pdo->exec('RELEASE SAVEPOINT oc09_appointment')===false) throw new RuntimeException('Appointment savepoint release was not acknowledged.');
            return $result;
        }
        catch (Throwable $e) {
            if (!$pdo->inTransaction()) throw new RuntimeException('Appointment transaction ended before rollback could be confirmed.',0,$e);
            if ($owns) {
                if (!$pdo->rollBack()) throw new RuntimeException('Appointment transaction rollback was not acknowledged.',0,$e);
            } else {
                if ($pdo->exec('ROLLBACK TO SAVEPOINT oc09_appointment')===false || $pdo->exec('RELEASE SAVEPOINT oc09_appointment')===false) throw new RuntimeException('Appointment savepoint rollback was not acknowledged.',0,$e);
            }
            throw $e;
        }
    }
    private static function actor(PDO $pdo,int $id,string $role): void {
        $s=$pdo->prepare('SELECT role,verification_status FROM users WHERE id=:id FOR UPDATE'); $s->execute(['id'=>$id]); $row=$s->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['role']!==$role || $row['verification_status']==='suspended' || ($role==='resident' && $row['verification_status']!=='verified')) throw new AppointmentWorkflowException('This account cannot perform this appointment action.',403);
        if ($role==='resident') {
            $s=$pdo->prepare('SELECT verification_status FROM face_verification_logs WHERE user_id=:id FOR UPDATE'); $s->execute(['id'=>$id]); $statuses=$s->fetchAll(PDO::FETCH_COLUMN);
            if (in_array('auto_approved',$statuses,true) && !array_intersect(['verified','manually_approved'],$statuses)) throw new AppointmentWorkflowException('Additional identity verification is required before booking.',403);
        }
    }
    /** One lock namespace per database/date, shared by every schedule mutation. Held until commit. */
    private static function mutate(PDO $pdo,int $actor,string $role,string $date,callable $work): array {
        $lock='oc09:' . substr(hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),0,16) . ':' . $date;
        $held=false;
        try {
            return self::transaction($pdo,static function() use($pdo,$actor,$role,$lock,$work,&$held): array {
                self::actor($pdo,$actor,$role);
                $s=$pdo->prepare('SELECT GET_LOCK(:name,5)'); $s->execute(['name'=>$lock]); $held=(int)$s->fetchColumn()===1;
                if (!$held) throw new AppointmentWorkflowException('This date is being updated. Please retry.',409);
                return $work();
            });
        } finally { if ($held) { $pdo->prepare('SELECT RELEASE_LOCK(:name)')->execute(['name'=>$lock]); } }
    }
    private static function day(PDO $pdo,string $date,bool $locking=false): array {
        $suffix=$locking?' FOR UPDATE':'';
        $s=$pdo->prepare('SELECT id,date,start_working_time,end_working_time FROM appointment_settings WHERE date=:date' . $suffix); $s->execute(['date'=>$date]); $row=$s->fetch(PDO::FETCH_ASSOC)?:null;
        $s=$pdo->prepare('SELECT id,date,message,type,created_at FROM appointment_announcements WHERE date=:date ORDER BY id' . $suffix); $s->execute(['date'=>$date]); $announcements=$s->fetchAll(PDO::FETCH_ASSOC);
        $s=$pdo->prepare("SELECT id FROM admin_action_audit_logs WHERE action_type='appointment_settings_changed' AND JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.date'))=:date ORDER BY id DESC LIMIT 1" . $suffix); $s->execute(['date'=>$date]); $version=(int)$s->fetchColumn();
        $s=$pdo->prepare('SELECT id,user_id,reason,start_time,end_time,status FROM appointments WHERE appointment_date=:date ORDER BY id' . $suffix); $s->execute(['date'=>$date]); $appointments=$s->fetchAll(PDO::FETCH_ASSOC);
        $occupied=array_values(array_filter($appointments,static fn($r)=>in_array($r['status'],self::OCCUPY,true)));
        $closed=(int)(new DateTimeImmutable($date,new DateTimeZone('Asia/Manila')))->format('N')===7; $note=$closed?'Sunday is closed.':'';
        foreach ($announcements as $notice) if ($notice['type']==='unavailable') { $closed=true; $note=$notice['message']; }
        return ['settings'=>['date'=>$date,'start_working_time'=>$row['start_working_time']??'08:00:00','end_working_time'=>$row['end_working_time']??'17:00:00',
            'uses_default'=>$row===null,'revision'=>hash('sha256',json_encode([$date,$row,$version,$announcements],JSON_THROW_ON_ERROR)),
            'is_unavailable'=>$closed,'unavailable_note'=>$note,'existing_bookings'=>count($occupied)], 'announcements'=>$announcements,'occupied'=>$occupied];
    }
    public static function settings(PDO $pdo,mixed $date): array {
        $date=self::date($date);
        return self::transaction($pdo,static fn()=>self::day($pdo,$date)['settings']);
    }
    private static function slots(array $settings): array {
        $date=$settings['date']; $zone=new DateTimeZone('Asia/Manila');
        $start=new DateTimeImmutable($date . ' ' . $settings['start_working_time'],$zone); $end=new DateTimeImmutable($date . ' ' . $settings['end_working_time'],$zone); $slots=[];
        while (($next=$start->modify('+30 minutes'))<=$end) { $slots[]=['start'=>$start->format('H:i:s'),'end'=>$next->format('H:i:s')]; $start=$next; }
        return $slots;
    }
    private static function available(array $slot,array $occupied,string $date,DateTimeImmutable $now): bool {
        if ($date<$now->format('Y-m-d') || ($date===$now->format('Y-m-d') && $slot['start']<=$now->format('H:i:s'))) return false;
        foreach ($occupied as $row) if ($slot['start']<$row['end_time'] && $row['start_time']<$slot['end']) return false;
        return true;
    }
    public static function availability(PDO $pdo,mixed $date): array {
        $date=self::date($date);
        return self::transaction($pdo,static function() use($pdo,$date): array {
            $day=self::day($pdo,$date); $settings=$day['settings']; $slots=[]; $now=self::now(); $count=0;
            foreach (self::slots($settings) as $slot) { $slot['available']=!$settings['is_unavailable'] && self::available($slot,$day['occupied'],$date,$now); $count+=(int)$slot['available']; $slots[]=$slot; }
            return ['date'=>$date,'timezone'=>'Asia/Manila','duration_minutes'=>30,'auto_assign'=>true,'settings'=>$settings,
                'announcements'=>$day['announcements'],'slots'=>$slots,'available_count'=>$count];
        });
    }
    private static function key(mixed $key): ?string {
        if ($key===null) return null;
        if (!is_string($key) || preg_match('/^[A-Za-z0-9_-]{16,128}$/D',$key)!==1) throw new AppointmentWorkflowException('Invalid request retry identifier.');
        return hash('sha256',$key);
    }
    private static function replay(PDO $pdo,string $action,int $actor,?string $key,string $payload): ?array {
        if ($key===null) return null;
        $s=$pdo->prepare('SELECT metadata_json FROM admin_action_audit_logs WHERE actor_user_id=:actor AND action_type=:action ORDER BY id DESC FOR UPDATE'); $s->execute(['actor'=>$actor,'action'=>$action]);
        foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $json) {
            $entry=json_decode($json,true);
            if (($entry['request_key_hash']??null)!==$key) continue;
            if (($entry['payload_hash']??null)!==$payload) throw new AppointmentWorkflowException('This retry identifier belongs to different details.',409);
            return $entry;
        }
        return null;
    }
    public static function book(PDO $pdo,int $actor,int $userId,array $input): array {
        if ($actor!==$userId) throw new AppointmentWorkflowException('Cannot book for another account.',403);
        $date=self::date($input['date']??null); self::zone($input['timezone']??null); $reason=self::text($input['reason']??null,2000,'Reason');
        $officialId=AppointmentOfficialService::validateId($input['official_id']??null);
        foreach (['time','start_time','end_time','time_slot'] as $field) if (array_key_exists($field,$input)) throw new AppointmentWorkflowException('Appointment times are assigned automatically.');
        if ((int)(new DateTimeImmutable($date,new DateTimeZone('Asia/Manila')))->format('N')===7) throw new AppointmentWorkflowException('Sunday is closed.');
        $key=self::key($input['request_key']??null); $payload=hash('sha256',json_encode([$actor,$date,$reason,$officialId],JSON_THROW_ON_ERROR));
        $cursor=new DateTimeImmutable($date,new DateTimeZone('Asia/Manila'));
        for ($i=0;$i<120;$i++,$cursor=$cursor->modify('+1 day')) {
            if ((int)$cursor->format('N')===7) continue;
            $dayDate=$cursor->format('Y-m-d');
            $result=self::mutate($pdo,$actor,'resident',$dayDate,static function() use($pdo,$actor,$date,$dayDate,$reason,$key,$payload,$officialId): array {
                $entry=self::replay($pdo,'appointment_created',$actor,$key,$payload);
                if ($entry!==null) {
                    $s=$pdo->prepare('SELECT * FROM appointments WHERE id=:id AND user_id=:user'); $s->execute(['id'=>$entry['appointment_id'],'user'=>$actor]); $row=$s->fetch(PDO::FETCH_ASSOC);
                    if (!$row) throw new AppointmentWorkflowException('Original appointment is no longer available.',409);
                    $row['requested_date']=$date; return ['appointment'=>$row,'replayed'=>true];
                }
                if ($date<self::now()->format('Y-m-d')) throw new AppointmentWorkflowException('Cannot book a date in the past.');
                $s=$pdo->prepare('SELECT id FROM appointments WHERE user_id=:user AND reason=:reason AND created_at>=DATE_SUB(NOW(),INTERVAL 30 SECOND) LIMIT 1 FOR UPDATE'); $s->execute(['user'=>$actor,'reason'=>$reason]);
                if ($s->fetchColumn()!==false) throw new AppointmentWorkflowException('An identical appointment was just submitted. Refresh My Appointments before retrying.',409);
                $s=$pdo->prepare('SELECT id,full_name,position FROM barangay_officials WHERE id=:id AND is_active=1 AND appointment_eligible=1 FOR UPDATE'); $s->execute(['id'=>$officialId]); $official=$s->fetch(PDO::FETCH_ASSOC);
                if (!$official) throw new AppointmentWorkflowException('Choose an active appointment-eligible official.',422);
                $day=self::day($pdo,$dayDate,true);
                if ($day['settings']['is_unavailable']) { if ($dayDate===$date) throw new AppointmentWorkflowException('The office is closed on that date. Choose another day.'); return ['no_slot'=>true]; }
                $s=$pdo->prepare('SELECT id FROM residents WHERE user_id=:user LIMIT 1 FOR UPDATE'); $s->execute(['user'=>$actor]); $resident=$s->fetchColumn();
                foreach (self::slots($day['settings']) as $slot) {
                    if (!self::available($slot,$day['occupied'],$dayDate,self::now())) continue;
                    $s=$pdo->prepare("INSERT INTO appointments(user_id,resident_id,request_source,created_by,reason,appointment_date,start_time,end_time,status,official_id,official_name_snapshot,official_position_snapshot) VALUES (:user,:resident,'online',:actor,:reason,:date,:start,:end,'pending',:official,:official_name,:official_position)");
                    $s->execute(['user'=>$actor,'resident'=>$resident===false?null:$resident,'actor'=>$actor,'reason'=>$reason,'date'=>$dayDate,'start'=>$slot['start'],'end'=>$slot['end'],'official'=>$officialId,'official_name'=>$official['full_name'],'official_position'=>$official['position']]); $id=(int)$pdo->lastInsertId();
                    VerificationService::auditLogStrict($pdo,'appointment_created',$actor,$actor,['appointment_id'=>$id,'date'=>$dayDate,'official_id'=>$officialId,'request_key_hash'=>$key,'payload_hash'=>$payload]);
                    return ['appointment'=>['id'=>$id,'user_id'=>$actor,'resident_id'=>$resident===false?null:$resident,'request_source'=>'online','created_by'=>$actor,'reason'=>$reason,
                        'appointment_date'=>$dayDate,'start_time'=>$slot['start'],'end_time'=>$slot['end'],'status'=>'pending','official_id'=>$officialId,'official_name_snapshot'=>$official['full_name'],'official_position_snapshot'=>$official['position'],'rejection_reason'=>null,'requested_date'=>$date],'replayed'=>false];
                }
                return ['no_slot'=>true];
            });
            if (empty($result['no_slot'])) return $result;
        }
        throw new AppointmentWorkflowException('No available slot found in the next few months. Choose another start date.',409);
    }
    public static function saveSettings(PDO $pdo,int $actor,array $input): array {
        $date=self::date($input['date']??null); self::zone($input['timezone']??null); $start=self::time($input['start_working_time']??null); $end=self::time($input['end_working_time']??null);
        if ($end<=$start || strtotime($end)-strtotime($start)<1800) throw new AppointmentWorkflowException('Working hours must contain at least one complete 30-minute slot.');
        $expected=$input['expected_revision']??null;
        if (!is_string($expected) || preg_match('/^[a-f0-9]{64}$/D',$expected)!==1) throw new AppointmentWorkflowException('Reload the date and include its reviewed revision.');
        return self::mutate($pdo,$actor,'admin',$date,static function() use($pdo,$actor,$date,$start,$end,$expected): array {
            $day=self::day($pdo,$date,true);
            if (!hash_equals($day['settings']['revision'],$expected)) throw new AppointmentWorkflowException('Settings changed since you loaded this date. Reload before saving.',409,['date'=>$date]);
            $proposed=$day['settings']; $proposed['start_working_time']=$start; $proposed['end_working_time']=$end; $slots=self::slots($proposed);
            foreach ($day['occupied'] as $row) if (!array_filter($slots,static fn($slot)=>$slot['start']===$row['start_time'] && $slot['end']===$row['end_time'])) throw new AppointmentWorkflowException('These hours conflict with existing appointments. Review them before changing the schedule.',409,['date'=>$date,'existing_bookings'=>count($day['occupied'])]);
            $s=$pdo->prepare('INSERT INTO appointment_settings(date,start_working_time,end_working_time) VALUES (:date,:start,:end) ON DUPLICATE KEY UPDATE start_working_time=VALUES(start_working_time),end_working_time=VALUES(end_working_time)'); $s->execute(['date'=>$date,'start'=>$start,'end'=>$end]);
            VerificationService::auditLogStrict($pdo,'appointment_settings_changed',$actor,null,['date'=>$date,'before'=>$day['settings'],'start_working_time'=>$start,'end_working_time'=>$end]);
            return ['settings'=>self::day($pdo,$date,true)['settings']];
        });
    }
    public static function announce(PDO $pdo,int $actor,array $input): array {
        $date=self::date($input['date']??null); $message=self::text($input['message']??null,5000,'Announcement'); $type=$input['type']??'info';
        if (!is_string($type) || !in_array($type,['info','warning','unavailable'],true)) throw new AppointmentWorkflowException('Enter a supported announcement type.');
        $key=self::key($input['request_key']??null); $payload=hash('sha256',json_encode([$date,$message,$type],JSON_THROW_ON_ERROR));
        return self::mutate($pdo,$actor,'admin',$date,static function() use($pdo,$actor,$date,$message,$type,$key,$payload): array {
            $entry=self::replay($pdo,'appointment_announcement_created',$actor,$key,$payload);
            if ($entry!==null) return ['announcement'=>['id'=>$entry['announcement_id'],'date'=>$date,'message'=>$message,'type'=>$type],'existing_bookings'=>self::day($pdo,$date,true)['settings']['existing_bookings'],'replayed'=>true];
            $day=self::day($pdo,$date,true);
            $pdo->prepare('INSERT INTO appointment_announcements(date,message,type) VALUES (:date,:message,:type)')->execute(['date'=>$date,'message'=>$message,'type'=>$type]); $id=(int)$pdo->lastInsertId();
            VerificationService::auditLogStrict($pdo,'appointment_announcement_created',$actor,null,['announcement_id'=>$id,'date'=>$date,'type'=>$type,'request_key_hash'=>$key,'payload_hash'=>$payload,'existing_bookings'=>$day['settings']['existing_bookings']]);
            return ['announcement'=>['id'=>$id,'date'=>$date,'message'=>$message,'type'=>$type],'existing_bookings'=>$day['settings']['existing_bookings'],'replayed'=>false];
        });
    }
    public static function canTransition(string $from,string $to): bool { return $from===$to || in_array($to,['pending'=>['approved','cancelled','rejected'],'approved'=>['completed','cancelled']][$from]??[],true); }
    public static function validateRejectionReason(mixed $reason): string {
        if (!is_string($reason) || trim($reason)==='' || mb_strlen(trim($reason))>1000) throw new AppointmentWorkflowException('A rejection reason is required and must contain at most 1000 characters.',422);
        return trim($reason);
    }
    /** A resident may cancel only a future slot, interpreted as Manila wall time by the scheduling API. */
    public static function assertCancellationEligible(array $row,DateTimeImmutable $now): void {
        if (!in_array($row['status']??null,['pending','approved'],true)) throw new AppointmentWorkflowException('Only pending or approved appointments can be cancelled.',409);
        $date=$row['appointment_date']??null; $time=$row['start_time']??null;
        if (!is_string($date) || !is_string($time) || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$date)!==1 || preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$/D',$time)!==1) {
            throw new AppointmentWorkflowException('The scheduled appointment time is invalid.',422);
        }
        $zone=new DateTimeZone('Asia/Manila');
        $scheduled=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$date . ' ' . $time,$zone);
        $errors=DateTimeImmutable::getLastErrors();
        if (!$scheduled || ($errors!==false && ($errors['warning_count']>0 || $errors['error_count']>0)) || $scheduled->format('Y-m-d H:i:s')!==$date . ' ' . $time) {
            throw new AppointmentWorkflowException('The scheduled appointment time is invalid.',422);
        }
        if ($scheduled <= $now->setTimezone($zone)) throw new AppointmentWorkflowException('Appointments can only be cancelled before their scheduled start time.',409);
    }
    /** Resident cancellation has narrower eligibility than booking: a previously booked, non-suspended resident may release their own slot. */
    public static function cancel(PDO $pdo,int $actor,mixed $appointmentId): array {
        $id=filter_var($appointmentId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($id===false) throw new AppointmentWorkflowException('A valid appointment id is required.',422);
        $lock=null;
        $held=false;
        try {
            return self::transaction($pdo,static function() use($pdo,$actor,$id,&$lock,&$held): array {
                $s=$pdo->prepare('SELECT role,verification_status FROM users WHERE id=:id FOR UPDATE'); $s->execute(['id'=>$actor]); $user=$s->fetch(PDO::FETCH_ASSOC);
                if (!$user || $user['role']!=='resident' || $user['verification_status']==='suspended') throw new AppointmentWorkflowException('This account cannot perform this appointment action.',403);
                $s=$pdo->prepare('SELECT appointment_date FROM appointments WHERE id=:id AND user_id=:user'); $s->execute(['id'=>$id,'user'=>$actor]); $date=$s->fetchColumn();
                if (!is_string($date) || $date==='') throw new AppointmentWorkflowException('Appointment not found.',404);
                $lock='oc09:' . substr(hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),0,16) . ':' . $date;
                $s=$pdo->prepare('SELECT GET_LOCK(:name,5)'); $s->execute(['name'=>$lock]); $held=(int)$s->fetchColumn()===1;
                if (!$held) throw new AppointmentWorkflowException('This date is being updated. Please retry.',409);
                $s=$pdo->prepare('SELECT * FROM appointments WHERE id=:id FOR UPDATE'); $s->execute(['id'=>$id]); $row=$s->fetch(PDO::FETCH_ASSOC);
                if (!$row) throw new AppointmentWorkflowException('Appointment not found.',404);
                if ((string)$row['appointment_date']!==$date) throw new AppointmentWorkflowException('Appointment date changed. Reload before cancelling.',409);
                if ((int)$row['user_id']!==$actor) throw new AppointmentWorkflowException('You can cancel only your own appointment.',403);
                self::assertCancellationEligible($row,self::now());
                $s=$pdo->prepare("UPDATE appointments SET status='cancelled' WHERE id=:id AND user_id=:user AND status=:status");
                $s->execute(['id'=>$id,'user'=>$actor,'status'=>$row['status']]);
                if ($s->rowCount()!==1) throw new AppointmentWorkflowException('Appointment changed while cancellation was being processed.',409);
                VerificationService::auditLogStrict($pdo,'appointment_status_changed',$actor,$actor,['appointment_id'=>$id,'date'=>$date,'previous_status'=>$row['status'],'new_status'=>'cancelled','cancellation_source'=>'resident']);
                $row['status']='cancelled';
                return ['appointment'=>$row,'replayed'=>false];
            });
        } finally { if ($held && is_string($lock)) $pdo->prepare('SELECT RELEASE_LOCK(:name)')->execute(['name'=>$lock]); }
    }
    public static function status(PDO $pdo,int $actor,array $input): array {
        $id=filter_var($input['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); $to=$input['status']??null; $expected=$input['expected_status']??null;
        if ($id===false || !in_array($to,self::STATUSES,true) || !in_array($expected,self::STATUSES,true)) throw new AppointmentWorkflowException('A valid id, supported status and reviewed expected_status are required.');
        $rejectionReason=$to==='rejected'?self::validateRejectionReason($input['rejection_reason']??null):null;
        $s=$pdo->prepare('SELECT appointment_date FROM appointments WHERE id=:id'); $s->execute(['id'=>$id]); $date=$s->fetchColumn();
        if (!$date) throw new AppointmentWorkflowException('Appointment not found.',404);
        return self::mutate($pdo,$actor,'admin',$date,static function() use($pdo,$actor,$id,$to,$expected,$date,$rejectionReason): array {
            $s=$pdo->prepare('SELECT * FROM appointments WHERE id=:id FOR UPDATE'); $s->execute(['id'=>$id]); $row=$s->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new AppointmentWorkflowException('Appointment not found.',404);
            if ($row['appointment_date']!==$date) throw new AppointmentWorkflowException('Appointment date changed. Reload before deciding.',409);
            if ($row['status']===$to) return ['appointment'=>$row,'replayed'=>true];
            if ($row['status']!==$expected) throw new AppointmentWorkflowException('Appointment changed since you reviewed it. Reload before deciding.',409);
            if (!self::canTransition($row['status'],$to)) throw new AppointmentWorkflowException('Invalid appointment status transition.');
            if ($to==='rejected' && $row['status']!=='pending') throw new AppointmentWorkflowException('Only pending appointments can be rejected.');
            $update=$pdo->prepare('UPDATE appointments SET status=:status,rejection_reason=:reason WHERE id=:id AND status=:expected');
            $update->execute(['status'=>$to,'reason'=>$rejectionReason,'id'=>$id,'expected'=>$expected]);
            if ($update->rowCount()!==1) throw new AppointmentWorkflowException('Appointment changed while the status update was being processed.',409);
            VerificationService::auditLogStrict($pdo,'appointment_status_changed',$actor,(int)$row['user_id'],['appointment_id'=>$id,'date'=>$date,'previous_status'=>$row['status'],'new_status'=>$to,'rejection_reason'=>$rejectionReason]);
            $row['status']=$to; $row['rejection_reason']=$rejectionReason; return ['appointment'=>$row,'replayed'=>false];
        });
    }
}
