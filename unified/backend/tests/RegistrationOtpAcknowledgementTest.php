<?php
declare(strict_types=1);

namespace OroConnectOtpAcknowledgement {
    use PDO;
    use PDOException;
    final class Response extends \RuntimeException {
        public function __construct(public bool $ok,public string $publicMessage,public array $data,public int $status) { parent::__construct(); }
    }
    function header(string $value): void {}
    function file_get_contents(string $path): string {
        if ($path!=='php://input') throw new \LogicException('Unreviewed input path.');
        return '';
    }
    function getDatabase(): PDO { return $GLOBALS['otpAcknowledgementDb']; }
    function jsonResponse(bool $ok,string $message,array $data=[],int $status=200): never { throw new Response($ok,$message,$data,$status); }
    // Service/transport substitutes isolate the real controller's commit boundary.
    // Actual OTP hashing/attempt/expiry/consumption has separate service tests.
    final class RegistrationEmailOtpService {
        public static int $calls=0;
        public static bool $serviceOk=true;
        public static bool $serviceThrows=false;
        public static function normalizeEmail(mixed $value): string { return is_string($value)?$value:''; }
        public static function throttleAllows(string $email,string $operation='submit'): bool { return true; }
        public static function acquireIssueLock(PDO $pdo,string $email): ?string { return 'synthetic-issue-mutex'; }
        public static function releaseIssueLock(PDO $pdo,string $name): void {}
        private static function result(PDO $pdo): array {
            ++self::$calls;
            if (!$pdo->inTransaction()) throw new \LogicException('OTP called without a transaction.');
            if (self::$serviceThrows) throw new PDOException('synthetic-private-storage-detail');
            return self::$serviceOk
                ? ['ok'=>true,'retry_after'=>60,'registration_challenge_id'=>'81','registration_attempt_id'=>str_repeat('a',64),'expires_in'=>600]
                : ['ok'=>false,'error'=>'Synthetic limit.','status'=>429,'retry_after'=>60,'attempts_remaining'=>0];
        }
        public static function requestOtp(PDO $pdo,string $email,callable $send,array $binding): array { return self::result($pdo); }
        public static function verifyOtp(PDO $pdo,string $email,string $otp,array $binding): array { return self::result($pdo); }
    }
    final class MemoryPdo extends PDO {
        public bool $active=false;
        public int $commits=0;
        public int $rollbacks=0;
        public function __construct(public string $fault='') {}
        public function beginTransaction(): bool { $this->active=true;return true; }
        public function inTransaction(): bool { return $this->active; }
        public function commit(): bool {
            ++$this->commits;
            if (str_ends_with($this->fault,'ended')) $this->active=false;
            if (str_starts_with($this->fault,'throw')) throw new PDOException('synthetic-private-commit-detail');
            if (str_starts_with($this->fault,'false')) return false;
            $this->active=false;return true;
        }
        public function rollBack(): bool { ++$this->rollbacks;$this->active=false;return true; }
    }
}

namespace {
    if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) exit(2);
    // Read one fixed controller as source. Its bootstrap/imports are never loaded.
    $source=file_get_contents(__DIR__.'/../controllers/AuthController.php');
    $at=is_string($source)?strpos($source,'class AuthController'):false;
    if ($at===false) throw new RuntimeException('Reviewed controller declaration missing.');
    eval('namespace OroConnectOtpAcknowledgement; use \\PDO; use \\PDOException; '.substr($source,$at));
    $checks=0;$failed=0;
    $check=static function(bool $ok,string $label) use (&$checks,&$failed): void {
        ++$checks;if (!$ok) { ++$failed;echo "FAIL: $label\n"; }
    };
    $invoke=static function(string $action,string $fault='',bool $serviceOk=true,bool $serviceThrows=false): array {
        $db=new \OroConnectOtpAcknowledgement\MemoryPdo($fault);
        $GLOBALS['otpAcknowledgementDb']=$db;
        \OroConnectOtpAcknowledgement\RegistrationEmailOtpService::$calls=0;
        \OroConnectOtpAcknowledgement\RegistrationEmailOtpService::$serviceOk=$serviceOk;
        \OroConnectOtpAcknowledgement\RegistrationEmailOtpService::$serviceThrows=$serviceThrows;
        $_SERVER['REQUEST_METHOD']='POST';
        $_POST=['email'=>'otp-boundary@synthetic.invalid','otp'=>'123456','registration_challenge_id'=>'81','registration_attempt_id'=>str_repeat('a',64)];
        try { \OroConnectOtpAcknowledgement\AuthController::$action();throw new RuntimeException('Missing response.'); }
        catch (\OroConnectOtpAcknowledgement\Response $response) { return [$response,$db]; }
    };
    foreach (['requestRegistrationOtp','verifyRegistrationOtp'] as $action) {
        [$response,$db]=$invoke($action);
        $check($response->ok && $response->status===200 && $db->commits===1 && !$db->active,"$action acknowledges confirmed commit");
        if ($action==='requestRegistrationOtp') {
            $check(($response->data['registration_challenge_id']??null)==='81' && ($response->data['expires_in']??null)===600,'request preserves committed challenge response');
        } else {
            $check($response->data===[],'verification exposes no OTP proof');
        }
        foreach (['false-active','false-ended','throw-active','throw-ended'] as $fault) {
            [$response,$db]=$invoke($action,$fault);
            $check(!$response->ok && $response->status===500,"$action $fault cannot acknowledge success");
            $check(!isset($response->data['registration_challenge_id']) && !str_contains($response->publicMessage,'synthetic-private'),"$action $fault exposes no proof or storage details");
            $check($db->rollbacks===(str_ends_with($fault,'active')?1:0),"$action $fault rolls back only a known active transaction");
        }
        [$response,$db]=$invoke($action,'',false);
        $check(!$response->ok && $response->status===429 && ($response->data['retry_after']??null)===60 && $db->commits===1,"$action persists rejection counters and preserves status");
        [$response,$db]=$invoke($action,'',true,true);
        $check(!$response->ok && $response->status===500 && $db->commits===0 && $db->rollbacks===1,"$action service failure denies and rolls back");
        $check(!str_contains($response->publicMessage,'synthetic-private') && $response->data===[],"$action service failure stays generic");
    }
    echo "$checks registration OTP controller acknowledgement checks; $failed failed.\n";
    exit($failed===0?0:1);
}
