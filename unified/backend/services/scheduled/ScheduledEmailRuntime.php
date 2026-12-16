<?php
declare(strict_types=1);
require_once __DIR__.'/ScheduledEmailQueue.php';
require_once __DIR__.'/../../config/UnifiedDevelopment.php';
require_once __DIR__.'/../DemoAccountPolicy.php';

/** Explicit private data binding. No legacy worker, runtime flag or HTTP input
 * activates this feature. The production table still requires approved DDL. */
final class ScheduledEmailRuntime
{
    public const SOURCES=['services/scheduled/ScheduledEmailQueue.php','services/scheduled/ScheduledEmailHttp.php',
        'services/scheduled/ScheduledEmailWorker.php','services/scheduled/ScheduledGmailTransport.php',
        'services/scheduled/ScheduledEmailRuntime.php','controllers/ScheduledEmailController.php','bin/scheduled-email-worker.php'];
    public static function validatePolicy(array $c,array $p,int $now): void
    {
        if ((!CoreReleasePolicy::active($c) && !BasicRegistrationProductionPolicy::active($c)) || !CoreReleasePolicy::emailAllowed($c)
            || ($p['version']??null)!=='scheduled-email.v1' || ($p['enabled']??null)!==true
            || ($p['release_approval_sha256']??null)!==($c['official_release']['sha256']??null)
            || !is_string($p['release_approval_sha256']??null) || !preg_match('/^[a-f0-9]{64}$/D',$p['release_approval_sha256'])
            || !is_int($p['issued_at']??null) || $p['issued_at']>$now
            || !is_int($p['expires_at']??null) || $p['expires_at']<=$now
            || $p['expires_at']>($c['_official_release']['expires_at']??0)
            || !is_string($p['approval_reference']??null) || !preg_match('/^[A-Za-z0-9._:-]{1,120}$/D',$p['approval_reference'])
            || ($p['notification_configuration_sha256']??null)!==($c['notifications']['configuration']['sha256']??null)
            || !preg_match('/^[a-f0-9]{64}$/D',$p['notification_configuration_sha256']??''))
            throw new RuntimeException('SCHEDULED_EMAIL_POLICY_REQUIRED');
        if (($p['schema_sha256']??null)!==hash_file('sha256',__DIR__.'/../../migrations/20261209_scheduled_email_dispatches.REVIEW.sql'))
            throw new RuntimeException('SCHEDULED_EMAIL_SCHEMA_BINDING_REQUIRED');
        $pins=$p['source_sha256']??null;
        if (!is_array($pins) || array_diff(array_keys($pins),self::SOURCES) || array_diff(self::SOURCES,array_keys($pins)))
            throw new RuntimeException('SCHEDULED_EMAIL_SOURCE_BINDING_REQUIRED');
        foreach (self::SOURCES as $name)
            if (!is_string($pins[$name]) || !hash_equals(hash_file('sha256',__DIR__.'/../../'.$name),$pins[$name]))
                throw new RuntimeException('SCHEDULED_EMAIL_SOURCE_BINDING_REQUIRED');
        foreach (['worker_unit_sha256','worker_timer_sha256'] as $name)
            if (!is_string($p[$name]??null) || !preg_match('/^[a-f0-9]{64}$/D',$p[$name])) throw new RuntimeException('SCHEDULED_EMAIL_WORKER_BINDING_REQUIRED');
    }
    private static function rootFilePin(string $path,string $pin): void
    {
        clearstatcache(true,$path);$s=lstat($path);
        if (!$s || is_link($path) || realpath($path)!==$path || ($s['mode']&0170000)!==0100000
            || $s['uid']!==0 || $s['nlink']!==1 || ($s['mode']&0022)!==0 || $s['size']>16384
            || !hash_equals($pin,hash_file('sha256',$path))) throw new RuntimeException('SCHEDULED_EMAIL_NATIVE_UNIT_REQUIRED');
    }
    /** Pure profile check is separately tested; files are read from the actual unit cgroup. */
    public static function validateNativeProfile(string $group,array $limits,int $available): void
    {
        if ($group!=='0::/system.slice/oroconnect-scheduled-email.service'
            || !ctype_digit($limits['memory.max']??'') || (int)$limits['memory.max']>134217728 || (int)$limits['memory.max']<33554432
            || ($limits['memory.swap.max']??null)!=='0'
            || !ctype_digit($limits['pids.max']??'') || (int)$limits['pids.max']<1 || (int)$limits['pids.max']>32
            || !preg_match('/^([1-9][0-9]*) ([1-9][0-9]*)$/D',$limits['cpu.max']??'',$cpu)
            || (int)$cpu[1]/(int)$cpu[2]>.1 || $available<2147483648)
            throw new RuntimeException('SCHEDULED_EMAIL_NATIVE_LIMITS_REQUIRED');
    }
    private static function nativeWorker(array $p): void
    {
        if (PHP_SAPI!=='cli' || PHP_OS_FAMILY!=='Linux') throw new RuntimeException('SCHEDULED_EMAIL_NATIVE_WORKER_REQUIRED');
        $group=trim((string)file_get_contents('/proc/self/cgroup'));
        $root='/sys/fs/cgroup/system.slice/oroconnect-scheduled-email.service';$limits=[];
        foreach (['memory.max','memory.swap.max','pids.max','cpu.max'] as $name) $limits[$name]=trim((string)file_get_contents($root.'/'.$name));
        $mem=(string)file_get_contents('/proc/meminfo');
        if (!preg_match('/^MemAvailable:\s+([0-9]+) kB$/m',$mem,$match)) throw new RuntimeException('SCHEDULED_EMAIL_HOST_RESERVE_REQUIRED');
        self::validateNativeProfile($group,$limits,(int)$match[1]*1024);
        self::rootFilePin('/etc/systemd/system/oroconnect-scheduled-email.service',$p['worker_unit_sha256']);
        self::rootFilePin('/etc/systemd/system/oroconnect-scheduled-email.timer',$p['worker_timer_sha256']);
    }
    private static function admitted(bool $worker): array
    {
        $c=UnifiedDevelopment::configuration();RegistrationReleaseAdmission::verify($c);
        $ref=$c['scheduled_email_policy']??null;
        if (!is_array($ref) || array_keys($ref)!==['path','sha256'] || !is_string($ref['path'])
            || !is_string($ref['sha256']) || !preg_match('/^[a-f0-9]{64}$/D',$ref['sha256']))
            throw new RuntimeException('SCHEDULED_EMAIL_POLICY_REQUIRED');
        $raw=RegistrationRuntimeConfiguration::privateBytes($ref['path'],16384);
        if (!hash_equals($ref['sha256'],hash('sha256',$raw))) throw new RuntimeException('SCHEDULED_EMAIL_POLICY_CHANGED');
        $p=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
        if (!is_array($p)) throw new RuntimeException('SCHEDULED_EMAIL_POLICY_REQUIRED');
        self::validatePolicy($c,$p,time());
        // HTTP may enroll only after the reviewed worker unit/timer are installed.
        self::rootFilePin('/etc/systemd/system/oroconnect-scheduled-email.service',$p['worker_unit_sha256']);
        self::rootFilePin('/etc/systemd/system/oroconnect-scheduled-email.timer',$p['worker_timer_sha256']);
        $process=proc_open(['/usr/bin/timeout','--signal=KILL','2s','/usr/bin/systemctl','show',
            'oroconnect-scheduled-email.timer','--property=ActiveState','--value'],
            [0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);
        if (!is_resource($process)) throw new RuntimeException('SCHEDULED_EMAIL_TIMER_REQUIRED');
        try { $active=stream_get_contents($pipes[1],64);fclose($pipes[1]);$exit=proc_close($process); }
        finally { if (is_resource($process)) proc_close($process); }
        if ($exit!==0 || trim((string)$active)!=='active') throw new RuntimeException('SCHEDULED_EMAIL_TIMER_REQUIRED');
        if ($worker) self::nativeWorker($p);
        return $c;
    }
    public static function admitWorker(): void { self::admitted(true); }
    public static function verify(PDO $db,bool $worker): array
    {
        $c=self::admitted($worker);UnifiedDevelopment::verifyDatabase($db,$c);
        return $c;
    }
    /** Preserve only the already reviewed legacy administrator exception. */
    public static function accountEligible(array $c,array $row,int $actor): bool
    {
        $status=$row['verification_status']??null;$email=$row['email']??null;
        return $actor>0 && ($row['role']??null)==='admin'
            && ($status==='verified' || ($actor===1 && $status==='unverified' && ($c['preserved_admin_statuses'][1]??null)==='unverified'))
            && is_string($email) && filter_var($email,FILTER_VALIDATE_EMAIL)!==false
            && !DemoAccountPolicy::reserved($email) && !preg_match('/@[^@]*\.invalid$/i',$email);
    }
    public static function queue(PDO $db,bool $worker=false): ?ScheduledEmailQueue
    {
        $c=UnifiedDevelopment::configuration();
        if (!array_key_exists('scheduled_email_policy',$c) && !$worker) return null;
        self::verify($db,$worker);
        return new ScheduledEmailQueue($db,new ScheduledEmailRuntimeAuthorization($worker));
    }
    public static function transport(PDO $db): ScheduledEmailTransport
    {
        require_once __DIR__.'/ScheduledGmailTransport.php';require_once __DIR__.'/../../helpers/NotificationConfig.php';
        return new ScheduledGmailTransport(static function()use($db):array {
            self::verify($db,true);return NotificationConfig::mail();
        });
    }
}

final class ScheduledEmailRuntimeAuthorization implements ScheduledEmailAuthorization
{
    public function __construct(private bool $worker) {}
    public function requireAdministrator(PDO $db,int $actor): void
    {
        if ($this->worker || $actor<1) throw new RuntimeException('SCHEDULED_EMAIL_ADMIN_REQUIRED');
        $c=ScheduledEmailRuntime::verify($db,false);
        $q=$db->prepare('SELECT role,verification_status,email FROM users WHERE id=?');$q->execute([$actor]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if (!$row || !ScheduledEmailRuntime::accountEligible($c,$row,$actor))
            throw new RuntimeException('SCHEDULED_EMAIL_ADMIN_REQUIRED');
    }
    public function requireWorker(PDO $db): void
    {
        if (!$this->worker) throw new RuntimeException('SCHEDULED_EMAIL_WORKER_REQUIRED');
        ScheduledEmailRuntime::verify($db,true);
    }
    public function requireOriginator(PDO $db,int $actor): void
    {
        if (!$this->worker) throw new RuntimeException('SCHEDULED_EMAIL_WORKER_REQUIRED');
        $c=ScheduledEmailRuntime::verify($db,true);
        $q=$db->prepare('SELECT role,verification_status,email FROM users WHERE id=?');$q->execute([$actor]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if (!$row || !ScheduledEmailRuntime::accountEligible($c,$row,$actor))
            throw new ScheduledEmailOriginatorDenied('SCHEDULED_EMAIL_ORIGINATOR_REVOKED');
    }
    public function now(): DateTimeImmutable { return new DateTimeImmutable('now',new DateTimeZone('UTC')); }
}
