<?php

declare(strict_types=1);

// Run with php -n, loading only mbstring. No database or transport driver is allowed.
if (!class_exists(PDO::class) || PDO::getAvailableDrivers() !== [] || extension_loaded('curl')
    || !extension_loaded('mbstring')) {
    fwrite(STDERR, "Audit acknowledgement test requires PDO without drivers, mbstring, and no curl.\n");
    exit(1);
}

final class NotificationAuditStatement extends PDOStatement
{
    public bool $result = true;
    /** @var list<array<string, mixed>|null> */
    public array $executions = [];

    public function __construct() {}

    public function execute(?array $params = null): bool
    {
        $this->executions[] = $params;
        return $this->result;
    }
}

final class NotificationAuditPdo extends PDO
{
    public NotificationAuditStatement $statement;
    public ?string $prepareException = null;
    public int $prepareCalls = 0;

    public function __construct()
    {
        $this->statement = new NotificationAuditStatement();
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->prepareCalls++;
        if ($this->prepareException !== null) {
            throw new RuntimeException($this->prepareException);
        }
        return $this->statement;
    }
}

$fixture = sys_get_temp_dir() . '/oroconnect_audit_ack_' . bin2hex(random_bytes(8));
$files = ['config/database.php', 'services/MailService.php', 'services/SMSService.php',
    'services/NotificationLogService.php', 'services/ResidentNotificationService.php', 'diagnostics.log'];
$oldLog = ini_get('error_log');
$failures = [];
$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks, &$failures): void {
    $checks++;
    if (!$condition) $failures[] = $label;
};
$sensitive = 'synthetic-private-' . bin2hex(random_bytes(12));

try {
    if (!mkdir($fixture) || !mkdir($fixture . '/config') || !mkdir($fixture . '/services')) {
        throw new RuntimeException('Fixture creation failed.');
    }
    file_put_contents($fixture . '/config/database.php', '<?php function getDatabase(): PDO { return $GLOBALS["notificationAuditPdo"]; }');
    foreach (['MailService', 'SMSService'] as $service) {
        file_put_contents($fixture . '/services/' . $service . '.php', '<?php class ' . $service
            . ' { public static function send(...$args): bool { throw new RuntimeException("Transport invocation forbidden."); } }');
    }
    foreach (['NotificationLogService', 'ResidentNotificationService'] as $service) {
        if (!copy(__DIR__ . '/../services/' . $service . '.php', $fixture . '/services/' . $service . '.php')) {
            throw new RuntimeException('Production source copy failed.');
        }
    }
    ini_set('error_log', $fixture . '/diagnostics.log');
    require $fixture . '/services/NotificationLogService.php';
    require $fixture . '/services/ResidentNotificationService.php';

    $GLOBALS['notificationAuditPdo'] = $pdo = new NotificationAuditPdo();
    $check(NotificationLogService::log(null, 'email', 'synthetic@example.invalid', 'Synthetic', 'success', null,
        ['subject' => 'Synthetic', 'body_html' => 'Synthetic'], 'synthetic', 1, 3, 7), 'successful insert acknowledged');
    $params = $pdo->statement->executions[0] ?? [];
    $check(($params[':retry_of_id'] ?? null) === 7 && ($params[':retry_count'] ?? null) === 1
        && ($params[':max_retries'] ?? null) === 3 && ($params[':status'] ?? null) === 'success'
        && ($params[':payload_json'] ?? null) === '{"subject":"Synthetic","body_html":"Synthetic"}',
        'successful audit preserves payload and retry history');

    $GLOBALS['notificationAuditPdo'] = $pdo = new NotificationAuditPdo();
    $pdo->statement->result = false;
    $check(NotificationLogService::log(null, 'sms', '+639000000000', 'Synthetic', 'failed') === false,
        'execute false is not acknowledged');

    $GLOBALS['notificationAuditPdo'] = $pdo = new NotificationAuditPdo();
    $check(NotificationLogService::log(null, 'email', 'synthetic@example.invalid', 'Synthetic', 'failed', null,
        ['body_html' => "\xB1\x31"]) === false, 'unencodable payload rejected');
    $check($pdo->prepareCalls === 0, 'unencodable payload creates no partial audit');

    $GLOBALS['notificationAuditPdo'] = $pdo = new NotificationAuditPdo();
    $payloadFailure = new class($sensitive) implements JsonSerializable {
        public function __construct(private string $sensitive) {}
        public function jsonSerialize(): mixed { throw new RuntimeException($this->sensitive); }
    };
    try {
        $result = NotificationLogService::log(null, 'email', 'synthetic@example.invalid', 'Synthetic', 'failed', null,
            ['body_html' => $payloadFailure]);
        $check($result === false, 'payload serialization exception returns false');
    } catch (Throwable $e) {
        $check(false, 'payload serialization exception returns false');
    }
    $check($pdo->prepareCalls === 0, 'serialization exception creates no partial audit');

    file_put_contents($fixture . '/diagnostics.log', '');
    $check(NotificationLogService::log(null, $sensitive, 'synthetic@example.invalid', 'Synthetic', 'failed') === false,
        'invalid channel rejected');
    $check(!str_contains((string) file_get_contents($fixture . '/diagnostics.log'), $sensitive),
        'invalid channel diagnostic excludes input');

    file_put_contents($fixture . '/diagnostics.log', '');
    $check(NotificationLogService::log(null, 'email', 'synthetic@example.invalid', 'Synthetic', $sensitive) === false,
        'invalid outcome rejected');
    $check(!str_contains((string) file_get_contents($fixture . '/diagnostics.log'), $sensitive),
        'invalid outcome diagnostic excludes input');

    file_put_contents($fixture . '/diagnostics.log', '');
    $GLOBALS['notificationAuditPdo'] = $pdo = new NotificationAuditPdo();
    $pdo->prepareException = $sensitive;
    $check(NotificationLogService::log(null, 'email', 'synthetic@example.invalid', 'Synthetic', 'failed') === false,
        'database exception returns false');
    $check(!str_contains((string) file_get_contents($fixture . '/diagnostics.log'), $sensitive),
        'database exception diagnostic excludes sensitive detail');

    file_put_contents($fixture . '/diagnostics.log', '');
    ResidentNotificationService::notify(1, 'Synthetic', 'Synthetic', false, false);
    $residentDiagnostic = (string) file_get_contents($fixture . '/diagnostics.log');
    $check($residentDiagnostic !== '' && !str_contains($residentDiagnostic, $sensitive),
        'resident notification diagnostic excludes exception detail');
} catch (Throwable $e) {
    $failures[] = 'controlled test setup or execution';
} finally {
    ini_set('error_log', $oldLog === false ? '' : $oldLog);
    foreach ($files as $file) {
        if (is_file($fixture . '/' . $file)) unlink($fixture . '/' . $file);
    }
    foreach (['services', 'config'] as $directory) {
        if (is_dir($fixture . '/' . $directory)) rmdir($fixture . '/' . $directory);
    }
    if (is_dir($fixture)) rmdir($fixture);
}

foreach ($failures as $label) fwrite(STDERR, 'FAIL: ' . $label . "\n");
if ($failures !== []) exit(1);
echo 'Notification audit acknowledgement checks passed: ' . $checks . "\n";
