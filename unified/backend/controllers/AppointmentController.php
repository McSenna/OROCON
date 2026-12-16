<?php
/** Appointment scheduling: existing automatic 30-minute allocation and status policy. */
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/admin.php';
require_once __DIR__ . '/../helpers/verification.php';
require_once __DIR__ . '/../services/MailService.php';
require_once __DIR__ . '/../services/ResidentNotificationService.php';
require_once __DIR__ . '/../services/AppointmentWorkflowService.php';
require_once __DIR__ . '/../services/AppointmentOfficialService.php';
require_once __DIR__ . '/../services/AppointmentCalendarDay.php';

class AppointmentController
{
    private static function input(): array {
        $body=json_decode(file_get_contents('php://input')?:'',true);
        return is_array($body)?array_merge($_POST,$body):$_POST;
    }
    private static function assertSessionOwnsUser(int $id): void { oroconnect_assert_session_owns_user($id); }
    private static function method(string $method): void { if ($_SERVER['REQUEST_METHOD']!==$method) jsonResponse(false,'Method not allowed.',[],405); }
    private static function respond(callable $work,string $message): void {
        try { jsonResponse(true,$message,$work()); }
        catch (AppointmentWorkflowException $e) { jsonResponse(false,$e->getMessage(),$e->data,$e->httpStatus); }
        catch (Throwable $e) { error_log('[appointment] Operation failed.'); jsonResponse(false,'Could not complete this appointment operation. Refresh and retry.',[],503); }
    }
    private static function deliver(PDO $pdo,int $actor,int $id):void {
        try { require_once __DIR__.'/../services/SMSService.php'; AppointmentConfirmation::dispatch($pdo,$actor,$id,SMSService::appointmentSender()); }
        catch(Throwable){error_log('[appointment] Delivery unconfirmed; scheduling result is preserved.');}
    }
    public static function reschedule():void {
        self::method('POST');$actor=oroconnect_require_session_user_id();$input=self::input();
        self::respond(static function()use($actor,$input):array{$pdo=getDatabase();$result=AppointmentWorkflowService::reschedule($pdo,$actor,$input);self::deliver($pdo,$actor,(int)$result['appointment']['id']);return $result;},'Appointment rescheduled and confirmed.');
    }
    public static function createAppointment(): void {
        self::method('POST');
        $actor=oroconnect_require_session_user_id(); oroconnect_require_verified_user(); oroconnect_require_full_identity_assurance();
        $input=self::input(); $user=filter_var($input['user_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($user===false) jsonResponse(false,'A valid user_id is required.',[],422);
        if ($actor!==$user) jsonResponse(false,'Cannot book for another account.',[],403);
        self::respond(static function() use($actor,$user,$input): array {
            $pdo=getDatabase(); $result=AppointmentWorkflowService::book($pdo,$actor,$user,$input); $row=$result['appointment'];
            self::deliver($pdo,$actor,(int)$row['id']);
            if(!$result['replayed']) {
                // Existing SMTP integration and its unified-development deny gate remain intact.
                try{$s=$pdo->prepare('SELECT name,email FROM users WHERE id=?');$s->execute([$user]);$recipient=$s->fetch(PDO::FETCH_ASSOC);
                    if($recipient)MailService::sendAppointmentConfirmationEmail($recipient['email'],$recipient['name'],$row['appointment_date'],$row['start_time'],$row['end_time'],$user);
                }catch(Throwable){error_log('[appointment] Email confirmation unconfirmed.');}
            }
            return $result;
        },'Appointment booked. Time was assigned automatically.');
    }
    public static function getAllAppointments(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', [],405);
        }

        oroconnect_require_admin();

        try {
            $pdo = getDatabase();
            $stmt = $pdo->query(
                "SELECT a.id, a.user_id, a.resident_id, a.request_source, a.created_by,
                        a.reason, a.appointment_date, a.start_time, a.end_time, a.status, a.created_at,
                        a.official_id, a.official_name_snapshot, a.official_position_snapshot, a.rejection_reason,
                        u.name AS user_name, u.email AS user_email, u.phone_number AS user_phone,
                        r.resident_code AS resident_code, r.purok AS resident_purok, r.address AS resident_address,
                        NULLIF(TRIM(CONCAT_WS(' ', r.first_name, r.middle_name, r.last_name, r.suffix)), '') AS resident_name,
                        cu.name AS created_by_name
                 FROM appointments a
                 LEFT JOIN users u ON u.id = a.user_id
                 LEFT JOIN residents r ON r.id = a.resident_id
                 LEFT JOIN users cu ON cu.id = a.created_by
                 ORDER BY a.appointment_date ASC, a.start_time ASC, a.id ASC"
            );
            $rows = array_map([AppointmentWorkflowService::class,'decorate'],$stmt->fetchAll(\PDO::FETCH_ASSOC));

            $byDate = [];
            foreach ($rows as $row) {
                $d = (string) $row['appointment_date'];
                if (!isset($byDate[$d])) {
                    $byDate[$d] = [];
                }
                $byDate[$d][] = $row;
            }

            jsonResponse(true, 'Appointments loaded.', [
                'appointments' => $rows,
                'by_date'      => $byDate,
            ]);
        } catch (\PDOException $e) {
            jsonResponse(false, 'Could not load appointments. Please retry.', [],503);
        }
    }

    /**
     * GET /appointment/user/{id}
     */
    public static function getUserAppointments(int $userId): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', [],405);
        }

        if ($userId < 1) {
            jsonResponse(false, 'Invalid user id.', [], 422);
        }

        self::assertSessionOwnsUser($userId);

        try {
            $pdo = getDatabase();
            $stmt = $pdo->prepare(
                'SELECT id, user_id, resident_id, request_source, created_by, reason, appointment_date, start_time, end_time, status, created_at,
                        official_id, official_name_snapshot, official_position_snapshot, rejection_reason
                 FROM appointments
                 WHERE user_id = :uid
                 ORDER BY appointment_date DESC, start_time DESC, id DESC'
            );
            $stmt->execute([':uid' => $userId]);
            $rows = array_map([AppointmentWorkflowService::class,'decorate'],$stmt->fetchAll(\PDO::FETCH_ASSOC));

            jsonResponse(true, 'Appointments loaded.', [
                'appointments' => $rows,
            ]);
        } catch (\PDOException $e) {
            jsonResponse(false, 'Could not load appointments. Please retry.', [],503);
        }
    }

    /**
     * GET /admin/residents/{resident_id}/appointments (admin) — resident-scoped history.
     */
    public static function getResidentAppointments(int $residentId): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            jsonResponse(false, 'Method not allowed', [], 405);
        }
        oroconnect_require_admin();
        if ($residentId < 1) {
            jsonResponse(false, 'A valid numeric resident_id is required.', [], 422);
        }
        try {
            $pdo = getDatabase();
            $exists = $pdo->prepare('SELECT 1 FROM residents WHERE id = :id LIMIT 1');
            $exists->execute([':id' => $residentId]);
            if (!$exists->fetchColumn()) {
                jsonResponse(false, 'Resident not found.', [], 404);
            }

            $stmt = $pdo->prepare(
                'SELECT id, user_id, resident_id, request_source, created_by, reason, appointment_date, start_time, end_time, status, created_at,
                        official_id, official_name_snapshot, official_position_snapshot, rejection_reason
                 FROM appointments
                 WHERE resident_id = :resident_id
                 ORDER BY appointment_date DESC, start_time DESC, id DESC'
            );
            $stmt->execute([':resident_id' => $residentId]);

            jsonResponse(true, 'Resident appointment history loaded.', [
                'appointments' => array_map([AppointmentWorkflowService::class,'decorate'],$stmt->fetchAll(\PDO::FETCH_ASSOC)),
            ]);
        } catch (\PDOException $e) {
            jsonResponse(false, 'Database error.', [], 500);
        }
    }


    public static function updateStatus(): void {
        self::method('POST'); $admin=oroconnect_require_admin(); $input=self::input();
        self::respond(static function() use($admin,$input): array {
            $result=AppointmentWorkflowService::status(getDatabase(),(int)$admin['id'],$input); $row=$result['appointment'];
            self::deliver(getDatabase(),(int)$admin['id'],(int)$row['id']);
            return ['id'=>$row['id'],'status'=>$row['status'],'rejection_reason'=>$row['rejection_reason']??null,'replayed'=>$result['replayed']];
        },'Appointment status saved.');
    }
    public static function cancelAppointment(): void {
        self::method('POST'); $actor=oroconnect_require_session_user_id(); $input=self::input();
        self::respond(static function() use($actor,$input): array {
            $pdo=getDatabase(); $result=AppointmentWorkflowService::cancel($pdo,$actor,$input['id']??null); $row=$result['appointment']; self::deliver($pdo,$actor,(int)$row['id']);
            return ['id'=>(int)$row['id'],'status'=>$row['status'],'appointment_date'=>$row['appointment_date'],'start_time'=>$row['start_time'],'replayed'=>$result['replayed']];
        },'Appointment cancelled.');
    }
    public static function updateSettings(): void {
        self::method('POST'); $admin=oroconnect_require_admin(); $input=self::input();
        self::respond(static fn()=>AppointmentWorkflowService::saveSettings(getDatabase(),(int)$admin['id'],$input),'Working hours saved for this date.');
    }
    public static function getSettings(): void {
        self::method('GET'); oroconnect_require_admin();
        self::respond(static fn()=>['settings'=>AppointmentWorkflowService::settings(getDatabase(),$_GET['date']??null)],'Settings loaded.');
    }
    public static function createAnnouncement(): void {
        self::method('POST'); $admin=oroconnect_require_admin(); $input=self::input();
        self::respond(static fn()=>AppointmentWorkflowService::announce(getDatabase(),(int)$admin['id'],$input),'Announcement saved. Existing appointments are retained.');
    }
    public static function getAnnouncements(): void {
        self::method('GET'); oroconnect_require_admin();
        self::respond(static function(): array {
            $pdo=getDatabase(); $date=$_GET['date']??'';
            if ($date!=='') { $date=AppointmentWorkflowService::date($date); $s=$pdo->prepare('SELECT id,date,message,type,created_at FROM appointment_announcements WHERE date=:date ORDER BY id DESC'); $s->execute(['date'=>$date]); }
            else $s=$pdo->query('SELECT id,date,message,type,created_at FROM appointment_announcements ORDER BY date DESC,id DESC');
            return ['announcements'=>$s->fetchAll(PDO::FETCH_ASSOC)];
        },'Appointment announcements loaded.');
    }
    public static function getAvailability():void {
        self::method('GET');$actor=oroconnect_require_session_user_id();oroconnect_require_verified_user();oroconnect_require_full_identity_assurance();
        self::respond(static function()use($actor):array{
            AppointmentWorkflowService::zone($_GET['timezone']??null);$pdo=getDatabase();$official=0;
            if(isset($_GET['official_id'])){
                $official=AppointmentOfficialService::validateId($_GET['official_id']);
                $s=$pdo->prepare('SELECT id FROM barangay_officials WHERE id=? AND is_active=1 AND appointment_eligible=1');$s->execute([$official]);
                if(!$s->fetchColumn())throw new AppointmentWorkflowException('Choose an eligible official.');
            }
            if(!isset($_GET['month']))return AppointmentWorkflowService::availability($pdo,$_GET['date']??null,$actor,$official);
            $month=$_GET['month'];if(!is_string($month)||!preg_match('/^[0-9]{4}-(?:0[1-9]|1[0-2])$/D',$month))throw new AppointmentWorkflowException('Use a valid YYYY-MM month.');
            $first=AppointmentWorkflowService::date($month.'-01');$d=new DateTimeImmutable($first,new DateTimeZone('Asia/Manila'));$days=[];
            for($i=1;$i<=(int)$d->format('t');$i++){$date=$month.'-'.str_pad((string)$i,2,'0',STR_PAD_LEFT);$v=AppointmentWorkflowService::availability($pdo,$date,$actor,$official);$days[]=AppointmentCalendarDay::present($v);}
            return ['month'=>$month,'timezone'=>'Asia/Manila','days'=>$days];
        },'Availability loaded. Capacity is rechecked when booking.');
    }

    public static function getEligibleOfficials(): void {
        self::method('GET'); oroconnect_require_session_user_id(); oroconnect_require_verified_user(); oroconnect_require_full_identity_assurance();
        self::respond(static fn()=>['officials'=>AppointmentOfficialService::eligible(getDatabase())],'Appointment officials loaded.');
    }

    public static function getAdminOfficials(): void {
        self::method('GET'); oroconnect_require_admin();
        self::respond(static fn()=>['officials'=>AppointmentOfficialService::adminList(getDatabase())],'Appointment officials loaded.');
    }

    public static function createOfficial(): void {
        self::method('POST'); $admin=oroconnect_require_admin(); $input=self::input();
        self::respond(static fn()=>['official'=>AppointmentOfficialService::create(getDatabase(),(int)$admin['id'],$input)],'Appointment official created.');
    }

    public static function updateOfficial(): void {
        self::method('POST'); $admin=oroconnect_require_admin(); $input=self::input();
        self::respond(static fn()=>['official'=>AppointmentOfficialService::update(getDatabase(),(int)$admin['id'],$input)],'Appointment official updated.');
    }
}
