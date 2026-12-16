<?php
declare(strict_types=1);
require_once __DIR__ . '/AppointmentWorkflowException.php';
require_once __DIR__ . '/VerificationService.php';
require_once __DIR__ . '/AppointmentOfficialService.php';
require_once __DIR__ . '/AppointmentSchedulePolicy.php';
require_once __DIR__ . '/AppointmentConfirmation.php';

final class AppointmentWorkflowService
{
    public const STATUSES=['pending','approved','completed','cancelled','rejected','no_show'];
    public const OCCUPY=['pending','approved','completed','no_show'];
    private static function suffix(PDO $pdo):string { return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''; }
    private static function lock(PDO $pdo,string $name):bool {
        if($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'){ $s=$pdo->prepare('SELECT GET_LOCK(:name,5)');$s->execute(['name'=>$name]);return (int)$s->fetchColumn()===1; }
        if($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)!=='sqlite')throw new LogicException('Unsupported scheduling database.');
        foreach($pdo->query('PRAGMA database_list')->fetchAll(PDO::FETCH_ASSOC)as $db)if($db['file']!=='')throw new LogicException('SQLite scheduling tests must be memory only.');
        return true;
    }
    private static function unlock(PDO $pdo,string $name):void {if($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'){$s=$pdo->prepare('SELECT RELEASE_LOCK(:name)');$s->execute(['name'=>$name]);if((int)$s->fetchColumn()!==1)throw new RuntimeException('Appointment lock release was not acknowledged.');}}
    private static function namespace(PDO $pdo):string { return 'oc09:'.substr(hash('sha256',$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?(string)$pdo->query('SELECT DATABASE()')->fetchColumn():'memory'),0,16); }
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
    private static function actor(PDO $pdo,int $id,string $role,?Closure $preservedStaff=null): void {
        $s=$pdo->prepare('SELECT role,verification_status FROM users WHERE id=:id' . self::suffix($pdo)); $s->execute(['id'=>$id]); $row=$s->fetch(PDO::FETCH_ASSOC);
        // Preserve only the observed legacy administrator under a pinned private
        // release mapping. This is not resident verification or financial/KYC authority.
        $legacyAdmin=$role==='admin'&&$id===1&&$row&&$row['role']==='admin'&&$row['verification_status']==='unverified'
            &&$preservedStaff!==null&&$preservedStaff($id,$row)===true;
        if (!$row || $row['role']!==($role==='cancel_owner'?'resident':$role) || $row['verification_status']==='suspended' || (in_array($role,['resident','admin'],true) && $row['verification_status']!=='verified'&&!$legacyAdmin)) throw new AppointmentWorkflowException('This account cannot perform this appointment action.',403);
        if ($role==='resident') {
            if (VerificationService::hasNameOnlyApproval($pdo,$id)) throw new AppointmentWorkflowException('Additional identity verification is required before booking.',403);
        }
    }
    /** One lock namespace per database/date, shared by every schedule mutation. Held until commit. */
    private static function mutate(PDO $pdo,int $actor,string $role,string $date,callable $work): array {
        if($pdo->inTransaction())throw new LogicException('Scheduling mutations must own their transaction and lock lifetime.');
        $global=self::namespace($pdo).':policy';$lock=self::namespace($pdo).':'.$date;$g=false;$held=false;
        try {
            // Same order for bookings/settings/cancellation/rescheduling. Locks precede row locks.
            $g=self::lock($pdo,$global);if(!$g)throw new AppointmentWorkflowException('Scheduling policy is being updated. Please retry.',409);
            $held=self::lock($pdo,$lock);if(!$held)throw new AppointmentWorkflowException('This date is being updated. Please retry.',409);
            $preservedStaff=null;
            if($role==='admin'&&defined('OROCONNECT_UNIFIED_ACTIVE')&&OROCONNECT_UNIFIED_ACTIVE===true){
                require_once __DIR__.'/OfficialStaffCompatibility.php';
                $preservedStaff=OfficialStaffCompatibility::fromConfiguration(UnifiedDevelopment::configuration());
            }
            return self::transaction($pdo,static function()use($pdo,$actor,$role,$work,$preservedStaff):array{self::actor($pdo,$actor,$role,$preservedStaff);return $work();});
        } finally {if(!$pdo->inTransaction()){try{if($held)self::unlock($pdo,$lock);}finally{if($g)self::unlock($pdo,$global);}}}
    }
    private static function policyRow(PDO $pdo,string $action,?string $date=null):array {
        $sql="SELECT id,metadata_json FROM admin_action_audit_logs WHERE action_type=:action";
        $args=['action'=>$action];
        if($date!==null){$sql.=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?" AND JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.date'))=:date":" AND json_extract(metadata_json,'$.date')=:date";$args['date']=$date;}
        $s=$pdo->prepare($sql.' ORDER BY id DESC LIMIT 1');$s->execute($args);return $s->fetch(PDO::FETCH_ASSOC)?:[];
    }
    /** Recognize a preserved pre-policy schedule only when its audit matches saved hours. */
    private static function preservedLegacySchedule(PDO $pdo):bool {
        $extract=static fn(string $field):string=>$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'
            ?"JSON_UNQUOTE(JSON_EXTRACT(a.metadata_json,'$.".$field."'))"
            :"json_extract(a.metadata_json,'$.".$field."')";
        $sql="SELECT 1 FROM appointment_settings s JOIN admin_action_audit_logs a ON a.action_type='appointment_settings_changed'"
            ." AND ".$extract('date')."=s.date AND ".$extract('start_working_time')."=s.start_working_time"
            ." AND ".$extract('end_working_time')."=s.end_working_time"
            ." WHERE ".$extract('policy')." IS NULL LIMIT 1";
        return $pdo->query($sql)->fetchColumn()!==false;
    }
    private static function day(PDO $pdo,string $date,bool $locking=false): array {
        $suffix=$locking?self::suffix($pdo):'';
        $s=$pdo->prepare('SELECT id,date,start_working_time,end_working_time FROM appointment_settings WHERE date=:date' . $suffix); $s->execute(['date'=>$date]); $row=$s->fetch(PDO::FETCH_ASSOC)?:null;
        $s=$pdo->prepare('SELECT id,date,message,type,created_at FROM appointment_announcements WHERE date=:date ORDER BY id' . $suffix); $s->execute(['date'=>$date]); $announcements=$s->fetchAll(PDO::FETCH_ASSOC);
        $weekly=self::policyRow($pdo,'appointment_policy_changed');$override=self::policyRow($pdo,'appointment_settings_changed',$date);
        $global=json_decode($weekly['metadata_json']??'{}',true,32,JSON_THROW_ON_ERROR);$local=json_decode($override['metadata_json']??'{}',true,32,JSON_THROW_ON_ERROR);
        $policy=AppointmentSchedulePolicy::validate($local['policy']??$global['policy']??[]);$version=[$weekly['id']??0,$override['id']??0];
        $s=$pdo->prepare('SELECT id,user_id,official_id,reason,start_time,end_time,status FROM appointments WHERE appointment_date=:date ORDER BY id' . $suffix); $s->execute(['date'=>$date]); $appointments=$s->fetchAll(PDO::FETCH_ASSOC);
        $occupied=array_values(array_filter($appointments,static fn($r)=>in_array($r['status'],self::OCCUPY,true)));
        // The original service used Monday-Saturday, 08:00-17:00, 30-minute
        // single-occupancy slots, dated overrides and unavailable notices. Its
        // audit did not contain the newer policy object. Preserve that verified
        // history without enabling an unconfigured fresh installation.
        $explicitPolicy=isset($local['policy'])||isset($global['policy']);
        $legacyPolicy=!$explicitPolicy&&self::preservedLegacySchedule($pdo);
        $configured=$explicitPolicy||$legacyPolicy;
        $closed=!$configured||$policy['closed']||$policy['holiday']||!in_array((int)(new DateTimeImmutable($date,new DateTimeZone('Asia/Manila')))->format('N'),$policy['working_days'],true); $note=!$configured?'The office schedule requires administrator configuration.':($closed?($policy['holiday']?'Configured holiday.':'Configured non-working day.') : '');
        foreach ($announcements as $notice) if ($notice['type']==='unavailable') { $closed=true; $note=$notice['message']; }
        return ['settings'=>['date'=>$date,'start_working_time'=>$row['start_working_time']??$policy['opening_time'],'end_working_time'=>$row['end_working_time']??$policy['closing_time'],
            'policy'=>$policy,'policy_configured'=>$configured,'policy_source'=>$explicitPolicy?'configured':($legacyPolicy?'preserved_legacy':'missing'),'policy_scope'=>isset($local['policy'])?'date':'weekly','uses_default'=>$row===null,'revision'=>hash('sha256',json_encode([$date,$row,$version,$announcements,$legacyPolicy],JSON_THROW_ON_ERROR)),
            'is_unavailable'=>$closed,'unavailable_note'=>$note,'existing_bookings'=>count($occupied)], 'announcements'=>$announcements,'occupied'=>$occupied];
    }
    public static function settings(PDO $pdo,mixed $date): array {
        $date=self::date($date);
        return self::transaction($pdo,static fn()=>self::day($pdo,$date)['settings']);
    }
    private static function slots(array $settings):array { return AppointmentSchedulePolicy::slots($settings); }
    private static function available(array $slot,array $occupied,string $date,DateTimeImmutable $now,?array $policy=null):bool {return AppointmentSchedulePolicy::available($slot,$occupied,$date,$now,$policy??AppointmentSchedulePolicy::legacy());}
    private static function participantsFree(array $slot,array $occupied,int $owner,int $official):bool {
        foreach($occupied as $r)if($slot['start']<$r['end_time']&&$r['start_time']<$slot['end']&&(($owner>0&&(int)$r['user_id']===$owner)||($official>0&&(int)($r['official_id']??0)===$official)))return false;
        return true;
    }
    public static function availability(PDO $pdo,mixed $date,int $owner=0,int $official=0): array {
        $date=self::date($date);
        return self::transaction($pdo,static function() use($pdo,$date,$owner,$official): array {
            $day=self::day($pdo,$date); $settings=$day['settings']; $slots=[]; $now=self::now(); $count=0;
            foreach (self::slots($settings) as $slot) { $slot['available']=!$settings['is_unavailable'] && self::available($slot,$day['occupied'],$date,$now,$settings['policy']) && self::participantsFree($slot,$day['occupied'],$owner,$official); $count+=(int)$slot['available']; $slots[]=$slot; }
            return ['date'=>$date,'timezone'=>'Asia/Manila','duration_minutes'=>$settings['policy']['duration_minutes'],'auto_assign'=>true,'settings'=>$settings,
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
        $expr=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?"JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.request_key_hash'))":"json_extract(metadata_json,'$.request_key_hash')";
        $s=$pdo->prepare('SELECT metadata_json FROM admin_action_audit_logs WHERE actor_user_id=:actor AND action_type=:action AND '.$expr.'=:key ORDER BY id DESC LIMIT 2' . self::suffix($pdo)); $s->execute(['actor'=>$actor,'action'=>$action,'key'=>$key]);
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
        foreach(['status','approved','verified','resident_id','created_by']as $field)if(array_key_exists($field,$input))throw new AppointmentWorkflowException('Scheduling status and ownership are server controlled.');
        $key=self::key($input['request_key']??null);$payload=hash('sha256',json_encode([$actor,$date,$reason,$officialId],JSON_THROW_ON_ERROR));
        return self::mutate($pdo,$actor,'resident',$date,static function()use($pdo,$actor,$date,$reason,$officialId,$key,$payload):array{
            $entry=self::replay($pdo,'appointment_created',$actor,$key,$payload);
            if($entry!==null){$s=$pdo->prepare('SELECT * FROM appointments WHERE id=:id AND user_id=:user');$s->execute(['id'=>$entry['appointment_id'],'user'=>$actor]);$row=$s->fetch(PDO::FETCH_ASSOC);if(!$row)throw new AppointmentWorkflowException('Original appointment is no longer available.',409);return ['appointment'=>self::decorate($row),'replayed'=>true];}
            if($date<self::now()->format('Y-m-d'))throw new AppointmentWorkflowException('Cannot book a date in the past.');
            $s=$pdo->prepare("SELECT id FROM appointments WHERE user_id=:user AND reason=:reason AND appointment_date=:date AND status IN ('pending','approved')".self::suffix($pdo));$s->execute(['user'=>$actor,'reason'=>$reason,'date'=>$date]);
            if($s->fetchColumn()!==false)throw new AppointmentWorkflowException('An active appointment for this purpose and date already exists. Check My Appointments.',409);
            $s=$pdo->prepare('SELECT id,full_name,position FROM barangay_officials WHERE id=:id AND is_active=1 AND appointment_eligible=1'.self::suffix($pdo));$s->execute(['id'=>$officialId]);$official=$s->fetch(PDO::FETCH_ASSOC);
            if(!$official)throw new AppointmentWorkflowException('Choose an active appointment-eligible official.');
            $day=self::day($pdo,$date,true);if($day['settings']['is_unavailable'])throw new AppointmentWorkflowException('The office is closed on that date. Choose another date.',409);
            $s=$pdo->prepare('SELECT id,verification_status,masterlist_status FROM residents WHERE user_id=:user ORDER BY id LIMIT 2'.self::suffix($pdo));$s->execute(['user'=>$actor]);$profiles=$s->fetchAll(PDO::FETCH_ASSOC);
            if(count($profiles)!==1||$profiles[0]['verification_status']!=='verified'||$profiles[0]['masterlist_status']!=='active')throw new AppointmentWorkflowException('A unique verified active resident profile is required.',409);
            $residents=[(int)$profiles[0]['id']];
            foreach(self::slots($day['settings'])as $slot){
                if(!self::available($slot,$day['occupied'],$date,self::now(),$day['settings']['policy'])||!self::participantsFree($slot,$day['occupied'],$actor,$officialId))continue;
                $s=$pdo->prepare("INSERT INTO appointments(user_id,resident_id,request_source,created_by,reason,appointment_date,start_time,end_time,status,official_id,official_name_snapshot,official_position_snapshot) VALUES (:user,:resident,'online',:actor,:reason,:date,:start,:end,'approved',:official,:official_name,:official_position)");
                $s->execute(['user'=>$actor,'resident'=>$residents[0],'actor'=>$actor,'reason'=>$reason,'date'=>$date,'start'=>$slot['start'],'end'=>$slot['end'],'official'=>$officialId,'official_name'=>$official['full_name'],'official_position'=>$official['position']]);$id=(int)$pdo->lastInsertId();
                VerificationService::auditLogStrict($pdo,'appointment_created',$actor,$actor,['appointment_id'=>$id,'date'=>$date,'official_id'=>$officialId,'request_key_hash'=>$key,'payload_hash'=>$payload,'decision'=>'automatic_scheduled_approved','schedule_revision'=>$day['settings']['revision']]);
                $row=['id'=>$id,'user_id'=>$actor,'resident_id'=>(int)$residents[0],'request_source'=>'online','created_by'=>$actor,'reason'=>$reason,'appointment_date'=>$date,'requested_date'=>$date,'start_time'=>$slot['start'],'end_time'=>$slot['end'],'status'=>'approved','official_id'=>$officialId,'official_name_snapshot'=>$official['full_name'],'official_position_snapshot'=>$official['position'],'rejection_reason'=>null];
                VerificationService::auditLogStrict($pdo,'appointment_status_changed',$actor,$actor,['appointment_id'=>$id,'date'=>$date,'previous_status'=>null,'new_status'=>'approved','decision'=>'automatic_scheduled_approved']);
                AppointmentConfirmation::enqueue($pdo,$actor,$row,$day['settings']['policy']['instructions'],'booked');
                return ['appointment'=>self::decorate($row),'replayed'=>false];
            }
            throw new AppointmentWorkflowException('This date has no remaining eligible capacity. Choose another date; your booking was not moved.',409);
        });
    }
    public static function decorate(array $row):array {return $row+['reference'=>'APT-'.str_pad((string)$row['id'],8,'0',STR_PAD_LEFT),'location'=>'Barangay Hall'];}
    public static function saveSettings(PDO $pdo,int $actor,array $input):array {
        $date=self::date($input['date']??null);self::zone($input['timezone']??null);$start=self::time($input['start_working_time']??null);$end=self::time($input['end_working_time']??null);
        $expected=$input['expected_revision']??null;$scope=$input['scope']??'date';
        if(!is_string($expected)||!preg_match('/^[a-f0-9]{64}$/D',$expected)||!in_array($scope,['date','weekly'],true))throw new AppointmentWorkflowException('Reload the date and include its reviewed revision and valid scope.');
        if(isset($input['policy'])&&!is_array($input['policy']))throw new AppointmentWorkflowException('Invalid scheduling policy.');
        return self::mutate($pdo,$actor,'admin',$date,static function()use($pdo,$actor,$date,$start,$end,$expected,$input,$scope):array{
            $day=self::day($pdo,$date,true);if(!hash_equals($day['settings']['revision'],$expected))throw new AppointmentWorkflowException('Settings changed. Reload before saving.',409);
            $policy=AppointmentSchedulePolicy::validate(array_replace($input['policy']??$day['settings']['policy'],['opening_time'=>$start,'closing_time'=>$end]));
            if($scope==='weekly'&&($policy['holiday']||$policy['closed']))throw new AppointmentWorkflowException('Set holidays and date closures using a date override.');
            if($end<=$start||(strtotime($end)-strtotime($start))<$policy['duration_minutes']*60)throw new AppointmentWorkflowException('Working hours must contain at least one complete slot.');
            // Weekly defaults include hours; explicit date overrides retain their reviewed schedule.
            $dates=$scope==='weekly'?$pdo->query("SELECT DISTINCT appointment_date FROM appointments WHERE status IN ('pending','approved','completed','no_show') AND appointment_date>='".self::now()->format('Y-m-d')."'")->fetchAll(PDO::FETCH_COLUMN):[$date];
            foreach($dates as $target){$current=self::day($pdo,$target,true);if($scope==='weekly'&&$current['settings']['policy_scope']==='date')continue;$proposed=$current['settings'];$proposed['policy']=$policy;
                if($scope==='date'||$current['settings']['uses_default']){$proposed['start_working_time']=$start;$proposed['end_working_time']=$end;}
                $proposed['is_unavailable']=$policy['closed']||$policy['holiday']||!in_array((int)(new DateTimeImmutable($target))->format('N'),$policy['working_days'],true);
                foreach($current['announcements']as $n)if($n['type']==='unavailable')$proposed['is_unavailable']=true;
                if(!AppointmentSchedulePolicy::preserves($proposed,$current['occupied']))throw new AppointmentWorkflowException('Schedule changes conflict with existing appointments. Resolve them explicitly first.',409,['date'=>$target]);
            }
            if($scope==='weekly')VerificationService::auditLogStrict($pdo,'appointment_policy_changed',$actor,null,['policy'=>$policy,'scope'=>'weekly']);
            else{
                $sql=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?'INSERT INTO appointment_settings(date,start_working_time,end_working_time) VALUES (:date,:start,:end) ON DUPLICATE KEY UPDATE start_working_time=VALUES(start_working_time),end_working_time=VALUES(end_working_time)':'INSERT INTO appointment_settings(date,start_working_time,end_working_time) VALUES (:date,:start,:end) ON CONFLICT(date) DO UPDATE SET start_working_time=excluded.start_working_time,end_working_time=excluded.end_working_time';
                $pdo->prepare($sql)->execute(['date'=>$date,'start'=>$start,'end'=>$end]);VerificationService::auditLogStrict($pdo,'appointment_settings_changed',$actor,null,['date'=>$date,'before'=>$day['settings'],'policy'=>$policy,'start_working_time'=>$start,'end_working_time'=>$end]);
            }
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
            if($type==='unavailable'&&$day['occupied'])throw new AppointmentWorkflowException('Existing appointments require explicit resolution before blocking this date.',409);
            $pdo->prepare('INSERT INTO appointment_announcements(date,message,type) VALUES (:date,:message,:type)')->execute(['date'=>$date,'message'=>$message,'type'=>$type]); $id=(int)$pdo->lastInsertId();
            VerificationService::auditLogStrict($pdo,'appointment_announcement_created',$actor,null,['announcement_id'=>$id,'date'=>$date,'type'=>$type,'request_key_hash'=>$key,'payload_hash'=>$payload,'existing_bookings'=>$day['settings']['existing_bookings']]);
            return ['announcement'=>['id'=>$id,'date'=>$date,'message'=>$message,'type'=>$type],'existing_bookings'=>$day['settings']['existing_bookings'],'replayed'=>false];
        });
    }
    public static function canTransition(string $from,string $to): bool { return $from===$to || in_array($to,['pending'=>['approved','cancelled','rejected'],'approved'=>['completed','cancelled','no_show']][$from]??[],true); }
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
        $s=$pdo->prepare('SELECT appointment_date FROM appointments WHERE id=:id AND user_id=:user');$s->execute(['id'=>$id,'user'=>$actor]);$date=$s->fetchColumn();
        if(!is_string($date))throw new AppointmentWorkflowException('Appointment not found.',404);
        // Cancellation remains available to non-suspended owners who have lost booking assurance.
        return self::mutate($pdo,$actor,'cancel_owner',$date,static function()use($pdo,$actor,$id,$date):array{
            $s=$pdo->prepare('SELECT * FROM appointments WHERE id=:id AND user_id=:user'.self::suffix($pdo));$s->execute(['id'=>$id,'user'=>$actor]);$row=$s->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new AppointmentWorkflowException('Appointment not found.',404);if($row['appointment_date']!==$date)throw new AppointmentWorkflowException('Appointment changed. Reload.',409);
            if($row['status']==='cancelled')return ['appointment'=>self::decorate($row),'replayed'=>true];
            self::assertCancellationEligible($row,self::now());$s=$pdo->prepare("UPDATE appointments SET status='cancelled' WHERE id=:id AND user_id=:user AND status=:status");$s->execute(['id'=>$id,'user'=>$actor,'status'=>$row['status']]);
            if($s->rowCount()!==1)throw new AppointmentWorkflowException('Appointment changed.',409);
            VerificationService::auditLogStrict($pdo,'appointment_status_changed',$actor,$actor,['appointment_id'=>$id,'date'=>$date,'previous_status'=>$row['status'],'new_status'=>'cancelled','cancellation_source'=>'resident']);$row['status']='cancelled';
            AppointmentConfirmation::enqueue($pdo,$actor,$row,'','cancelled');return ['appointment'=>self::decorate($row),'replayed'=>false];
        });
    }
    public static function reschedule(PDO $pdo,int $actor,array $input):array {
        $id=filter_var($input['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$date=self::date($input['date']??null);
        if($id===false)throw new AppointmentWorkflowException('A valid appointment id is required.');
        foreach(['time','start_time','end_time','user_id','resident_id','status','official_id']as $field)if(array_key_exists($field,$input))throw new AppointmentWorkflowException('Time, owner and status remain server controlled.');
        $key=self::key($input['request_key']??null);if($key===null)throw new AppointmentWorkflowException('A rescheduling request key is required.');
        $s=$pdo->prepare('SELECT role FROM users WHERE id=?');$s->execute([$actor]);$role=$s->fetchColumn();
        if(!in_array($role,['admin','resident'],true))throw new AppointmentWorkflowException('Not authorized.',403);
        return self::mutate($pdo,$actor,$role,$date,static function()use($pdo,$actor,$role,$id,$date,$input,$key):array{
            $s=$pdo->prepare('SELECT * FROM appointments WHERE id=?'.self::suffix($pdo));$s->execute([$id]);$r=$s->fetch(PDO::FETCH_ASSOC);
            if(!$r||($role!=='admin'&&(int)$r['user_id']!==$actor))throw new AppointmentWorkflowException('Appointment not found.',404);
            $payload=hash('sha256',json_encode([$id,$date,$input['expected_date']??null,$input['expected_start']??null],JSON_THROW_ON_ERROR));
            if(self::replay($pdo,'appointment_rescheduled',$actor,$key,$payload)!==null)return ['appointment'=>self::decorate($r),'replayed'=>true];
            if($r['appointment_date']!==($input['expected_date']??null)||$r['start_time']!==($input['expected_start']??null))throw new AppointmentWorkflowException('Appointment changed. Reload before rescheduling.',409);
            self::assertCancellationEligible($r,self::now());$day=self::day($pdo,$date,true);
            if($day['settings']['is_unavailable'])throw new AppointmentWorkflowException('Choose an open date.',409);
            $occupied=array_values(array_filter($day['occupied'],static fn($a)=>(int)$a['id']!==$id));
            foreach($occupied as $a)if((int)$a['user_id']===(int)$r['user_id']&&$a['reason']===$r['reason']&&in_array($a['status'],['pending','approved'],true))throw new AppointmentWorkflowException('An active appointment already exists for this purpose and date.',409);
            $s=$pdo->prepare('SELECT id FROM barangay_officials WHERE id=? AND is_active=1 AND appointment_eligible=1'.self::suffix($pdo));$s->execute([$r['official_id']]);if(!$s->fetchColumn())throw new AppointmentWorkflowException('The assigned official is no longer available.',409);
            foreach(self::slots($day['settings'])as $slot){
                if(!self::available($slot,$occupied,$date,self::now(),$day['settings']['policy'])||!self::participantsFree($slot,$occupied,(int)$r['user_id'],(int)$r['official_id']))continue;
                $before=['date'=>$r['appointment_date'],'start'=>$r['start_time'],'end'=>$r['end_time']];
                $pdo->prepare("UPDATE appointments SET appointment_date=?,start_time=?,end_time=?,status='approved' WHERE id=?")->execute([$date,$slot['start'],$slot['end'],$id]);
                $r['appointment_date']=$date;$r['start_time']=$slot['start'];$r['end_time']=$slot['end'];$r['status']='approved';
                VerificationService::auditLogStrict($pdo,'appointment_rescheduled',$actor,(int)$r['user_id'],['appointment_id'=>$id,'date'=>$date,'before'=>$before,'request_key_hash'=>$key,'payload_hash'=>$payload,'decision'=>'automatic_scheduled_approved']);
                AppointmentConfirmation::enqueue($pdo,$actor,$r,$day['settings']['policy']['instructions'],'rescheduled');return ['appointment'=>self::decorate($r),'replayed'=>false];
            }
            throw new AppointmentWorkflowException('No eligible capacity on this date. The original appointment is unchanged.',409);
        });
    }
    public static function status(PDO $pdo,int $actor,array $input): array {
        $id=filter_var($input['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); $to=$input['status']??null; $expected=$input['expected_status']??null;
        if ($id===false || !in_array($to,self::STATUSES,true) || !in_array($expected,self::STATUSES,true)) throw new AppointmentWorkflowException('A valid id, supported status and reviewed expected_status are required.');
        $rejectionReason=$to==='rejected'?self::validateRejectionReason($input['rejection_reason']??null):null;
        $s=$pdo->prepare('SELECT appointment_date FROM appointments WHERE id=:id'); $s->execute(['id'=>$id]); $date=$s->fetchColumn();
        if (!$date) throw new AppointmentWorkflowException('Appointment not found.',404);
        return self::mutate($pdo,$actor,'admin',$date,static function() use($pdo,$actor,$id,$to,$expected,$date,$rejectionReason): array {
            $s=$pdo->prepare('SELECT * FROM appointments WHERE id=:id' . self::suffix($pdo)); $s->execute(['id'=>$id]); $row=$s->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new AppointmentWorkflowException('Appointment not found.',404);
            if ($row['appointment_date']!==$date) throw new AppointmentWorkflowException('Appointment date changed. Reload before deciding.',409);
            if ($row['status']===$to) return ['appointment'=>$row,'replayed'=>true];
            if ($row['status']!==$expected) throw new AppointmentWorkflowException('Appointment changed since you reviewed it. Reload before deciding.',409);
            if (!self::canTransition($row['status'],$to)) throw new AppointmentWorkflowException('Invalid appointment status transition.');
            if ($to==='rejected' && $row['status']!=='pending') throw new AppointmentWorkflowException('Only pending appointments can be rejected.');
            if(in_array($to,['completed','no_show'],true)&&new DateTimeImmutable($row['appointment_date'].' '.$row['end_time'],new DateTimeZone('Asia/Manila'))>self::now())throw new AppointmentWorkflowException('Attendance can be recorded only after the scheduled slot ends.',409);
            $update=$pdo->prepare('UPDATE appointments SET status=:status,rejection_reason=:reason WHERE id=:id AND status=:expected');
            $update->execute(['status'=>$to,'reason'=>$rejectionReason,'id'=>$id,'expected'=>$expected]);
            if ($update->rowCount()!==1) throw new AppointmentWorkflowException('Appointment changed while the status update was being processed.',409);
            VerificationService::auditLogStrict($pdo,'appointment_status_changed',$actor,(int)$row['user_id'],['appointment_id'=>$id,'date'=>$date,'previous_status'=>$row['status'],'new_status'=>$to,'rejection_reason'=>$rejectionReason]);
            $row['status']=$to; $row['rejection_reason']=$rejectionReason; AppointmentConfirmation::enqueue($pdo,$actor,$row,'','status_'.$to); return ['appointment'=>$row,'replayed'=>false];
        });
    }
}
