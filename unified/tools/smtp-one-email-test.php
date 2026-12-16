<?php
declare(strict_types=1);

// CLI diagnostic only. No application bootstrap, database, HTTP route or OTP proof.
const ORO_SMTP_ROOT = __DIR__ . '/..';
const ORO_SMTP_PRIVATE = 'C:/Users/USER/AppData/Local/oroconnect-unified-registration-mail';
const ORO_SMTP_ATTEMPT = ORO_SMTP_PRIVATE . '/one-email-test-20261206';
const ORO_SMTP_CA = 'C:/xampp/apache/bin/curl-ca-bundle.crt';
const ORO_SMTP_ADDRESS = 'oroconnect.services@gmail.com';

function oroSmtpManifest(string $pin): void
{
    if (!preg_match('/^[a-f0-9]{64}$/D', $pin)) throw new RuntimeException('MANIFEST_REQUIRED');
    $path = ORO_SMTP_ROOT . '/docs/SMTP-ONE-EMAIL-MANIFEST.json';
    if (!hash_equals($pin, hash_file('sha256', $path))) throw new RuntimeException('MANIFEST_MISMATCH');
    $manifest = json_decode(file_get_contents($path), true, 12, JSON_THROW_ON_ERROR);
    if (($manifest['scope'] ?? null) !== 'one-owner-operated-smtp-diagnostic-no-registration-proof'
        || ($manifest['max_messages'] ?? null) !== 1 || ($manifest['recipient'] ?? null) !== ORO_SMTP_ADDRESS
        || ($manifest['sender'] ?? null) !== ORO_SMTP_ADDRESS || ($manifest['host'] ?? null) !== 'smtp.gmail.com'
        || ($manifest['port'] ?? null) !== 587 || ($manifest['encryption'] ?? null) !== 'starttls'
        || ($manifest['max_child_seconds'] ?? null) !== 90 || ($manifest['automatic_retry'] ?? null) !== false)
        throw new RuntimeException('SCOPE_INVALID');
    foreach ($manifest['files'] as $entry) {
        $relative = $entry['path'];
        if (!is_string($relative) || str_contains($relative, '..') || str_contains($relative, ':') || str_starts_with($relative, '/')) throw new RuntimeException('PATH_INVALID');
        if (!hash_equals($entry['sha256'], hash_file('sha256', ORO_SMTP_ROOT . '/' . $relative))) throw new RuntimeException('SOURCE_MISMATCH');
    }
    foreach (['php' => 'C:/xampp/php/php.exe', 'ca' => ORO_SMTP_CA] as $key => $path) {
        if (!hash_equals($manifest['external_sha256'][$key], hash_file('sha256', $path))) throw new RuntimeException('RUNTIME_MISMATCH');
    }
}

function oroSmtpWriteOnce(string $name, array $record): void
{
    if (!in_array($name, ['ATTEMPT.json', 'RESULT.json'], true)) throw new RuntimeException('RECEIPT_NAME_INVALID');
    $body = json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
    $f = fopen(ORO_SMTP_ATTEMPT . '/' . $name, 'xb');
    if (!$f) throw new RuntimeException('EXCLUSIVE_RECEIPT_REQUIRED');
    try {
        if (fwrite($f, $body) !== strlen($body) || !fflush($f) || !fsync($f)) throw new RuntimeException('RECEIPT_PERSISTENCE_FAILED');
    } finally { fclose($f); }
}

function oroSmtpCredentialMetadata(): void
{
    $path=ORO_SMTP_PRIVATE . '/smtp-app-password.txt';
    clearstatcache(true,$path);
    $real=realpath($path);$stat=lstat($path);
    if (!$real || strtolower(str_replace('\\','/',$real)) !== strtolower($path) || is_link($path)
        || !$stat || ($stat['mode'] & 0170000) !== 0100000 || $stat['nlink'] !== 1
        || $stat['size'] !== 16 || !is_readable($path)) throw new RuntimeException('PRIVATE_CREDENTIAL_METADATA_REQUIRED');
}

// Offline tests may load definitions/classes without calling main or any socket.
require_once ORO_SMTP_ROOT . '/backend/vendor/phpmailer/phpmailer/src/Exception.php';
require_once ORO_SMTP_ROOT . '/backend/vendor/phpmailer/phpmailer/src/SMTP.php';
require_once ORO_SMTP_ROOT . '/backend/vendor/phpmailer/phpmailer/src/PHPMailer.php';
require_once ORO_SMTP_ROOT . '/backend/services/RegistrationSmtpTransport.php';

class OroSmtpObservation extends \PHPMailer\PHPMailer\SMTP
{
    public int $connections = 0;
    public int $authAttempts = 0;
    public int $dataAttempts = 0;
    public bool $tlsConfirmed = false;
    public bool $authConfirmed = false;
    public bool $dataAccepted = false;
    public function connect($host, $port = null, $timeout = 30, $options = [])
    {
        if (++$this->connections !== 1 || $host !== 'smtp.gmail.com' || $port !== 587) throw new RuntimeException('CONNECTION_SCOPE_REFUSED');
        return parent::connect($host, $port, min((int)$timeout, 10), $options);
    }
    public function startTLS()
    {
        $this->tlsConfirmed = parent::startTLS() === true;
        return $this->tlsConfirmed;
    }
    public function authenticate($username, #[SensitiveParameter] $password, $authtype = null, $OAuth = null)
    {
        if (++$this->authAttempts !== 1 || !$this->tlsConfirmed || $username !== ORO_SMTP_ADDRESS || $authtype !== 'LOGIN') throw new RuntimeException('AUTH_SCOPE_REFUSED');
        $this->authConfirmed = parent::authenticate($username, $password, $authtype, $OAuth) === true;
        return $this->authConfirmed;
    }
    public function data(#[SensitiveParameter] $msg_data)
    {
        if (++$this->dataAttempts !== 1 || !$this->authConfirmed) throw new RuntimeException('MESSAGE_SCOPE_REFUSED');
        $this->dataAccepted = parent::data($msg_data) === true;
        return $this->dataAccepted;
    }
    public function summary(bool $sendReturned): array
    {
        $accepted = $sendReturned && $this->tlsConfirmed && $this->authConfirmed && $this->dataAccepted
            && $this->connections === 1 && $this->authAttempts === 1 && $this->dataAttempts === 1;
        return [
            'status' => $accepted ? 'SMTP_ACCEPTED_NOT_INBOX_CONFIRMED' : 'STOP_UNCONFIRMED_DO_NOT_RETRY',
            'tls_confirmed' => $this->tlsConfirmed,
            'smtp_authentication_confirmed' => $this->authConfirmed,
            'smtp_data_acceptance_confirmed' => $this->dataAccepted,
            'data_outcome_uncertain' => $this->dataAttempts > 0 && !$this->dataAccepted,
            'connection_attempts' => $this->connections, 'authentication_attempts' => $this->authAttempts,
            'message_data_attempts' => $this->dataAttempts, 'transport_returned_success' => $sendReturned,
            'inbox_receipt' => 'NOT_OBSERVED', 'registration_otp_verification' => 'NOT_RUN',
            'account_activation' => false, 'database_connections' => 0, 'retry_permitted' => false,
        ];
    }
}

final class OroSmtpDiagnosticMail extends \PHPMailer\PHPMailer\PHPMailer
{
    private int $sendCalls = 0;
    // Existing transport assigns this mailer property; actual command bound is
    // applied to SMTP below. Do not change accepted application transport here.
    public $Timelimit = 10;
    public function __construct(OroSmtpObservation $smtp, private readonly string $runId)
    { parent::__construct(true); $smtp->Timelimit = 10; $this->setSMTPInstance($smtp); }
    public function send()
    {
        if (++$this->sendCalls !== 1 || $this->Host !== 'smtp.gmail.com' || $this->Port !== 587
            || $this->Username !== ORO_SMTP_ADDRESS || $this->From !== ORO_SMTP_ADDRESS
            || $this->getToAddresses() !== [[ORO_SMTP_ADDRESS, '']] || $this->getCcAddresses() !== [] || $this->getBccAddresses() !== []
            || $this->SMTPDebug !== 0 || $this->SMTPSecure !== 'tls'
            || ($this->SMTPOptions['ssl'] ?? null) !== ['verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false]) {
            throw new RuntimeException('DIAGNOSTIC_MESSAGE_SCOPE_REFUSED');
        }
        $this->SMTPOptions['ssl']['cafile'] = ORO_SMTP_CA;
        $this->AuthType = 'LOGIN'; $this->SMTPKeepAlive = false;
        $this->Subject = 'OroConnect SMTP test - development only';
        $this->Body .= "\n\nDelivery test only. This code cannot verify registration, log in, or activate an account.\nTest reference: " . $this->runId;
        $this->MessageID = '<oroconnect-smtp-test-' . $this->runId . '@gmail.com>';
        $this->addCustomHeader('X-OroConnect-SMTP-Test-ID', $this->runId);
        return parent::send();
    }
}

function oroSmtpMain(array $argv): int
{
    if (PHP_SAPI !== 'cli' || count($argv) !== 3 || !in_array($argv[1], ['--source-check-only', '--check-only', '--execute-approved-one-email'], true)) return 78;
    $observer = null; $code = null; $attemptWritten = false;
    try {
        oroSmtpManifest($argv[2]);
        if (PDO::getAvailableDrivers() !== [] || !extension_loaded('openssl') || !is_readable(ORO_SMTP_CA)) throw new RuntimeException('ISOLATED_PHP_RUNTIME_REQUIRED');
        $c = ['enabled'=>true, 'host'=>'smtp.gmail.com', 'port'=>587, 'encryption'=>'starttls',
            'from'=>ORO_SMTP_ADDRESS, 'username'=>ORO_SMTP_ADDRESS,
            'password_file'=>ORO_SMTP_PRIVATE . '/smtp-app-password.txt', 'authorization_sha256'=>$argv[2]];
        RegistrationSmtpTransport::validate($c);
        if ($argv[1] !== '--execute-approved-one-email') {
            if ($argv[1] === '--check-only') oroSmtpCredentialMetadata();
            echo json_encode(['status'=>'SMTP_STATIC_CHECK_PASS_NO_EMAIL','smtp_configuration_shape'=>'PASS',
                'credential_metadata'=>$argv[1] === '--check-only' ? 'PASS' : 'OWNER_CHECK_REQUIRED',
                'credential_contents_read'=>false,'credential_authentication'=>'NOT_TESTED','database_drivers'=>0,'network_calls'=>0]), PHP_EOL;
            return 0;
        }
        oroSmtpCredentialMetadata();
        $canonical = realpath(ORO_SMTP_ATTEMPT);
        if (!$canonical || is_link(ORO_SMTP_ATTEMPT) || strtolower(str_replace('\\','/',$canonical)) !== strtolower(ORO_SMTP_ATTEMPT)
            || count(array_diff(scandir(ORO_SMTP_ATTEMPT), ['.','..'])) !== 0) throw new RuntimeException('EXCLUSIVE_PRIVATE_ATTEMPT_REQUIRED');
        $id = bin2hex(random_bytes(16));
        oroSmtpWriteOnce('ATTEMPT.json', ['status'=>'ONE_ATTEMPT_RESERVED_BEFORE_DISPATCH','test_reference'=>$id,
            'manifest_sha256'=>$argv[2],'created_at_utc'=>gmdate('c'),'max_messages'=>1,'automatic_retry'=>false,
            'recipient_sha256'=>hash('sha256',ORO_SMTP_ADDRESS),'registration_proof'=>false]);
        $attemptWritten = true;
        $observer = new OroSmtpObservation();
        $permitCalls = 0;
        $permit = static function() use (&$permitCalls): void {
            if (++$permitCalls !== 1 || !is_file(ORO_SMTP_ATTEMPT . '/ATTEMPT.json') || is_file(ORO_SMTP_ATTEMPT . '/RESULT.json')) throw new RuntimeException('ONE_DISPATCH_RESERVATION_REQUIRED');
        };
        $transport = new RegistrationSmtpTransport($c, $permit,
            static fn() => new OroSmtpDiagnosticMail($observer, $id));
        $code = str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
        $sent = $transport->deliver(ORO_SMTP_ADDRESS, $code);
        $result = $observer->summary($sent) + ['test_reference'=>$id,'manifest_sha256'=>$argv[2],'completed_at_utc'=>gmdate('c')];
        oroSmtpWriteOnce('RESULT.json', $result);
        echo json_encode($result, JSON_THROW_ON_ERROR), PHP_EOL;
        return $result['status'] === 'SMTP_ACCEPTED_NOT_INBOX_CONFIRMED' ? 0 : 1;
    } catch (Throwable) {
        echo json_encode(['status'=>'SMTP_TEST_STOP_PRESERVE_STATE_DO_NOT_RETRY','attempt_reserved'=>$attemptWritten,
            'registration_otp_verification'=>'NOT_RUN','database_connections'=>0,'inbox_receipt'=>'NOT_OBSERVED']), PHP_EOL;
        return 1;
    } finally { unset($code, $transport, $c); }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) exit(oroSmtpMain($argv));
