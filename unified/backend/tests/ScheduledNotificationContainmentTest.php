<?php
declare(strict_types=1);

namespace OroConnectSchedulingSynthetic {
    final class Response extends \RuntimeException {
        public function __construct(public bool $ok,public string $publicMessage,public array $data,public int $status) { parent::__construct(); }
    }
    function jsonResponse(bool $ok,string $message,array $data=[],int $status=200): void {
        $GLOBALS['scheduleResponse'] ??= new Response($ok,$message,$data,$status);
        throw $GLOBALS['scheduleResponse'];
    }
    function oroconnect_require_admin(): array {
        $role=$GLOBALS['scheduleRole'];
        if ($role!=='admin') jsonResponse(false,'Denied.',[],$role===null?401:403);
        return ['id'=>1,'role'=>'admin'];
    }
    function getDatabase(): \PDO { ++$GLOBALS['scheduleAccesses'];return $GLOBALS['scheduleDb']; }
    final class MailService { public static function send(...$args): never { ++$GLOBALS['scheduleDispatches'];throw new \LogicException('Email dispatch prohibited.'); } }
    final class SMSService { public static function send(...$args): never { ++$GLOBALS['scheduleDispatches'];throw new \LogicException('SMS dispatch prohibited.'); } }
    final class NotificationRetryService { public static function retry(...$args): never { ++$GLOBALS['scheduleDispatches'];throw new \LogicException('Retries prohibited.'); } }
}

namespace {
    // No native PDO driver, bootstrap, secrets, subprocesses or external services.
    if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) exit(2);
    require_once __DIR__.'/../services/ScheduledNotificationTime.php';
    require_once __DIR__.'/../services/ScheduledNotificationInput.php';
    final class SchedulingMemoryStatement extends PDOStatement {
        public function __construct(private SchedulingMemoryPdo $db,private string $sql) {}
        public function execute(?array $params=null): bool {
            if ($this->db->failExecute) return false;
            if (!str_starts_with(trim($this->sql),'INSERT INTO scheduled_notifications')) throw new LogicException('Unexpected synthetic SQL.');
            $this->db->rows[]=['id'=>++$this->db->last,'type'=>$params[':type'],'recipient'=>$params[':recipient'],
                'payload_json'=>$params[':payload_json'],'template_type'=>$params[':template_type'],'scheduled_for'=>$params[':scheduled_for'],
                'status'=>'pending','created_at'=>'2098-01-01 00:00:00'];
            ++$this->db->writes;return true;
        }
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {
            if (!str_contains($this->sql,'FROM scheduled_notifications')) throw new LogicException('Unexpected synthetic read.');
            $rows=$this->db->rows;
            usort($rows,static fn($a,$b)=>[$b['scheduled_for'],$b['id']]<=>[$a['scheduled_for'],$a['id']]);
            return array_map(static function($r){unset($r['payload_json']);return $r;},array_slice($rows,0,100));
        }
    }
    final class SchedulingMemoryPdo extends PDO {
        public array $rows=[];public int $last=100;public int $writes=0;public bool $failExecute=false;public bool $failQuery=false;
        public function __construct() {
            foreach (['pending','sent','failed','cancelled'] as $i=>$status) $this->rows[]=['id'=>$i+1,'type'=>$i%2?'sms':'email',
                'recipient'=>$i%2?'+639000000000':'synthetic@example.invalid','template_type'=>'synthetic_history',
                'scheduled_for'=>'2020-01-01 00:00:00','status'=>$status,'created_at'=>'2019-01-01 00:00:00'];
        }
        public function prepare(string $query,array $options=[]): PDOStatement|false { return new SchedulingMemoryStatement($this,$query); }
        public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {
            if ($this->failQuery) return false;
            if (!str_starts_with(trim($query),'SELECT id, type, recipient, template_type, scheduled_for, status, created_at')) throw new LogicException('Unexpected synthetic query.');
            return new SchedulingMemoryStatement($this,$query);
        }
        public function lastInsertId(?string $name=null): string|false { return (string)$this->last; }
    }
    // Evaluate only the reviewed controller, excluding every configuration/provider import.
    $source=file_get_contents(__DIR__.'/../controllers/NotificationController.php');
    $source=preg_replace('/^<\?php|^declare\(strict_types=1\);|^require_once .*?;\r?$/m','',$source);
    eval('namespace OroConnectSchedulingSynthetic;'.$source);
    $checks=0;
    $check=static function(bool $ok,string $label) use (&$checks): void {
        if (!$ok) throw new RuntimeException('FAIL: '.$label);
        ++$checks;echo 'PASS: '.$label.PHP_EOL;
    };
    $GLOBALS['scheduleDispatches']=0;
    $call=static function(string $method,array $input=[],?string $role='admin',?string $verb=null): OroConnectSchedulingSynthetic\Response {
        unset($GLOBALS['scheduleResponse']);$GLOBALS['scheduleRole']=$role;$GLOBALS['scheduleAccesses']=0;
        $_POST=$input;$_GET=[];$_SERVER['REQUEST_METHOD']=$verb ?? ($method==='schedule'?'POST':'GET');
        try { OroConnectSchedulingSynthetic\NotificationController::$method(); }
        catch (OroConnectSchedulingSynthetic\Response $r) {return $r;}
        throw new RuntimeException('Expected terminal controller response.');
    };
    $capabilities=static function(array $data) use ($check): void {
        $caps=$data['capabilities'] ?? [];
        $check(($caps['dispatch_available'] ?? null)===false,'dispatch is explicitly unavailable');
        $check(($caps['record_creation_supported'] ?? null)===true,'record creation is preserved');
        $check(($caps['edit_supported'] ?? null)===false && ($caps['cancel_supported'] ?? null)===false,'edit and cancel are explicitly unsupported');
    };
    $GLOBALS['scheduleDb']=$db=new SchedulingMemoryPdo();$before=$db->rows;
    $r=$call('scheduled');
    $check($r->ok && $r->status===200,'administrator can read schedule history');
    $capabilities($r->data);
    $check(count($r->data['notifications'])===4 && array_column($r->data['notifications'],'status')===['cancelled','failed','sent','pending'],'all historical statuses remain visible without rewriting');
    $check($db->rows===$before && $db->writes===0,'history listing never changes schedules');
    foreach (['email','sms'] as $type) {
        $r=$call('schedule',['type'=>$type,'recipient'=>$type==='email'?'synthetic@example.invalid':'+639000000000',
            'subject'=>'Synthetic subject','message'=>'Synthetic message','scheduled_for'=>'2099-01-01T10:00']);
        $check($r->ok && $r->status===201 && $r->data['status']==='pending' && $r->data['id']===$db->last,'creation preserves saved-record response and pending status');
        $check($r->data['scheduled_for']==='2099-01-01 10:00:00' && $r->data['timezone']==='Asia/Manila','creation preserves requested Manila calendar time');
        $check(str_contains(strtolower($r->publicMessage),'record saved') && str_contains(strtolower($r->publicMessage),'delivery is unavailable'),'creation confirms storage and warns that delivery is unavailable');
        $capabilities($r->data);
        $check(array_slice($db->rows,0,4)===$before && $GLOBALS['scheduleDispatches']===0,'creation does not change historical rows or dispatch notifications');
    }
    foreach (['schedule','scheduled'] as $method) {
        foreach (['anonymous','resident','staff','pending_admin_2fa'] as $role) {
            $r=$call($method,[],$role==='anonymous'?null:$role);
            $check($r->status===($role==='anonymous'?401:403) && $GLOBALS['scheduleAccesses']===0,'authorization blocks '.$role.' before persistence access');
        }
        $r=$call($method,[],'admin',$method==='schedule'?'GET':'POST');
        $check($r->status===405 && $GLOBALS['scheduleAccesses']===0,'wrong method is rejected before persistence access');
    }
    $r=$call('schedule');
    $check($r->status===422 && $GLOBALS['scheduleAccesses']===0,'invalid record input is rejected before persistence');
    foreach(['tomorrow','2099-02-30T10:00','2099-01-01T24:00','2099-01-01T10:00Z']as $invalidTime){
        $r=$call('schedule',['type'=>'email','recipient'=>'synthetic@example.invalid','subject'=>'Synthetic','message'=>'Synthetic','scheduled_for'=>$invalidTime]);
        $check($r->status===422 && $GLOBALS['scheduleAccesses']===0,'ambiguous or invalid calendar time refused before persistence');
    }
    $valid=['type'=>'email','recipient'=>'synthetic@example.invalid','subject'=>'Synthetic','message'=>'Synthetic','scheduled_for'=>'2099-01-01T10:00'];
    foreach ([['recipient'=>'not-an-email'],['recipient'=>"synthetic@example.invalid\r\nBcc: injected@example.invalid"],
        ['recipient'=>['synthetic@example.invalid']],['subject'=>"Synthetic\nInjected"],['subject'=>str_repeat('x',999)],
        ['message'=>str_repeat('x',65536)],['message'=>"invalid\xFF"],['template_type'=>str_repeat('x',101)],
        ['type'=>'sms','recipient'=>'not-a-phone'],['type'=>'sms','recipient'=>'+00000000000']] as $invalid) {
        $r=$call('schedule',array_replace($valid,$invalid));
        $check($r->status===422 && $GLOBALS['scheduleAccesses']===0,'malformed recipient or payload refused before persistence');
    }
    $GLOBALS['scheduleDb']=$db=new SchedulingMemoryPdo();$db->failExecute=true;
    $r=$call('schedule',['type'=>'sms','recipient'=>'+639000000000','message'=>'Synthetic','scheduled_for'=>'2099-01-01T10:00']);
    $check(!$r->ok && $r->status===500 && $db->writes===0,'failed insert cannot claim a saved schedule record');
    $db->failQuery=true;$r=$call('scheduled');
    $check(!$r->ok && $r->status===500,'failed history query is an error rather than an empty history');
    $routes=require __DIR__.'/../routes/api.php';
    $check($routes['POST']['notifications/schedule']===['NotificationController','schedule'] && $routes['GET']['notifications/scheduled']===['NotificationController','scheduled'],'existing scheduling routes are preserved');
    $unsupported=[];
    foreach ($routes as $map) foreach ($map as $path=>$target) if (preg_match('~^notifications/(?:scheduled/)?(?:edit|update|cancel|delete)(?:/|$)~',$path)) $unsupported[]=$path;
    $check($unsupported===[],'no unsupported scheduling mutation routes were introduced');
    $cron=file_get_contents(__DIR__.'/../cron/process_scheduled_notifications.php');
    $code='';foreach (token_get_all($cron) as $token) $code.=is_array($token) ? (in_array($token[0],[T_COMMENT,T_DOC_COMMENT],true)?'':$token[1]) : $token;
    $check(str_contains($code,'NotificationScript::enter(__FILE__, true)') && str_contains($code,'exit(2);'),'retired worker retains refusal and entry authorization');
    $check(!preg_match('/\b(?:MailService|SMSService|PDO|dispatch|send|execute|query)\s*(?:::|\()/i',$code),'retired worker contains no dispatch or database operations');
    $check($GLOBALS['scheduleDispatches']===0,'no notification provider or retry was called');
    echo "$checks database-free scheduling containment checks passed.\n";
}
