<?php

declare(strict_types=1);

// No application bootstrap, PDO constructor, database driver, or service is used.
namespace OroConnectPhase5E2Test {
    function oroconnect_current_user(): ?array { return $GLOBALS['capabilityTestUser']; }
    function getDatabase(): \PDO {
        if ($GLOBALS['capabilityTestConnectionFailure'] ?? false) {
            throw new \PDOException('Synthetic unavailable connection');
        }
        return $GLOBALS['capabilityTestPdo'];
    }
    function jsonResponse(bool $success, string $message, array $data = [], int $httpCode = 200): void {
        throw new Response($success, $data, $httpCode);
    }
    final class Response extends \RuntimeException {
        public function __construct(public bool $success, public array $data, public int $status) { parent::__construct(); }
    }
}

namespace {
    if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }

    $checks = 0;
    $check = static function (bool $ok, string $label) use (&$checks): void {
        if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
        $checks++;
        echo 'PASS: ' . $label . PHP_EOL;
    };
    $helper = __DIR__ . '/../helpers/service_capabilities.php';
    if (is_file($helper)) { require_once $helper; }
    $check(function_exists('oroconnect_service_capabilities'), 'service capability contract is available');

    final class CapabilityStatement extends PDOStatement {
        public function __construct(private CapabilityPdo $owner, private string $sql) {}
        public function execute(?array $params = null): bool {
            if ($params !== [':id' => 990001]) { throw new RuntimeException('Wrong account scope'); }
            if ($this->owner->failure === 'execute') { throw new PDOException('Synthetic query failure'); }
            return $this->owner->failure !== 'execute_false';
        }
        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
            if ($this->owner->failure === 'fetch') { throw new PDOException('Synthetic fetch failure'); }
            if ($this->owner->failure === 'empty') { return false; }
            if ($this->owner->failure === 'malformed') { return ['name_only_approval' => 1]; }
            // Interpret only the existing assurance policy boundary. Wrong SQL
            // cannot silently return the expected fixture and mask a regression.
            $sql = preg_replace('/\s+/', ' ', trim($this->sql));
            $expected = "SELECT MAX(CASE WHEN verification_status IN ('manually_approved', 'verified') THEN 1 ELSE 0 END) AS full_assurance, MAX(CASE WHEN verification_status = 'auto_approved' THEN 1 ELSE 0 END) AS name_only_approval FROM face_verification_logs WHERE user_id = :id";
            if ($sql !== $expected) { throw new RuntimeException('Unexpected assurance policy query'); }
            if ($this->owner->logs === []) { return ['full_assurance' => null, 'name_only_approval' => null]; }
            return [
                'full_assurance' => count(array_intersect($this->owner->logs, ['manually_approved', 'verified'])) > 0 ? '1' : '0',
                'name_only_approval' => in_array('auto_approved', $this->owner->logs, true) ? '1' : '0',
            ];
        }
    }
    final class CapabilityPdo extends PDO {
        public int $queries = 0;
        public function __construct(public array $logs = [], public string $failure = '') {}
        public function prepare(string $query, array $options = []): PDOStatement|false {
            $this->queries++;
            if ($this->failure === 'prepare') { throw new PDOException('Synthetic prepare failure'); }
            if ($this->failure === 'prepare_false') { return false; }
            return new CapabilityStatement($this, $query);
        }
    }

    $resident = ['id' => 990001, 'name' => 'Synthetic Resident', 'role' => 'resident', 'verification_status' => 'verified'];
    $full = ['document_requests' => true, 'appointments' => true, 'complaints' => true, 'identity_assurance' => 'full'];
    $nameOnly = ['document_requests' => false, 'appointments' => false, 'complaints' => true, 'identity_assurance' => 'name_only'];
    $restricted = ['document_requests' => false, 'appointments' => false, 'complaints' => false, 'identity_assurance' => 'restricted'];
    $unavailable = ['document_requests' => false, 'appointments' => false, 'complaints' => false, 'identity_assurance' => 'unavailable'];

    foreach ([
        'legacy verified without approval logs' => [[], $full],
        'manual identity approval' => [['manually_approved'], $full],
        'biometric verification' => [['verified'], $full],
        'name-only approval' => [['auto_approved'], $nameOnly],
        'later manual approval' => [['auto_approved', 'manually_approved'], $full],
        'earlier manual approval follows historical MAX policy' => [['manually_approved', 'auto_approved'], $full],
        'biometric approval overrides name-only history' => [['auto_approved', 'verified'], $full],
        'failed attempt does not revoke legacy verification' => [['failed'], $full],
        'failed attempt does not elevate name-only approval' => [['auto_approved', 'failed'], $nameOnly],
    ] as $label => [$logs, $expected]) {
        $check(oroconnect_service_capabilities(new CapabilityPdo($logs), $resident) === $expected, $label);
    }

    foreach (['pending', 'rejected', 'suspended', 'unverified', 'under_review', 'failed', '', 'VERIFIED'] as $status) {
        $pdo = new CapabilityPdo(['manually_approved']);
        $user = array_replace($resident, ['verification_status' => $status, 'email_verified' => true]);
        $check(oroconnect_service_capabilities($pdo, $user) === $restricted && $pdo->queries === 0, 'restricted status cannot inherit assurance: ' . ($status ?: 'missing'));
    }
    $check(oroconnect_service_capabilities(new CapabilityPdo(), array_replace($resident, ['id' => 0])) === $restricted, 'missing account authority is restricted');
    $pdo = new CapabilityPdo([], 'prepare');
    $check(oroconnect_service_capabilities($pdo, array_replace($resident, ['role' => 'admin', 'verification_status' => 'pending'])) === $full && $pdo->queries === 0, 'existing admin verification bypass remains available');
    $check(oroconnect_service_capabilities(new CapabilityPdo(), array_replace($resident, ['role' => 'admin', 'verification_status' => 'suspended'])) === $restricted, 'session suspension applies to administrators too');

    foreach (['prepare', 'execute', 'fetch', 'prepare_false', 'execute_false', 'empty', 'malformed'] as $failure) {
        $check(oroconnect_service_capabilities(new CapabilityPdo([], $failure), $resident) === $unavailable, 'capability lookup fails closed: ' . $failure);
    }

    // Execute the actual controller class/method, excluding only top-level
    // dependency bootstraps. Namespace-local boundary doubles keep current-user,
    // PDO acquisition and JSON transport isolated from sessions/network/services.
    // Runtime includes inside me() remain intact and load the real helper.
    $controller = file_get_contents(__DIR__ . '/../controllers/AuthController.php');
    $controller = preg_replace('/^<\?php\s*|^declare\(strict_types=1\);\s*|^require_once[^\n]*\n/m', '', $controller);
    eval('namespace OroConnectPhase5E2Test; use \\Throwable; use \\PDOException; use \\PDO;' . $controller);
    $callMe = static function (): \OroConnectPhase5E2Test\Response {
        try { \OroConnectPhase5E2Test\AuthController::me(); }
        catch (\OroConnectPhase5E2Test\Response $response) { return $response; }
        throw new RuntimeException('Expected /me JSON response');
    };
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $GLOBALS['capabilityTestUser'] = $resident;
    $GLOBALS['capabilityTestPdo'] = new CapabilityPdo(['auto_approved']);
    $response = $callMe();
    $check($response->status === 200 && $response->success && ($response->data['user']['service_capabilities'] ?? null) === $nameOnly, '/me exposes capabilities on the authenticated user');
    $userWithoutCapabilities = $response->data['user'];
    unset($userWithoutCapabilities['service_capabilities']);
    $check($userWithoutCapabilities === $resident, '/me preserves existing user fields');
    $GLOBALS['capabilityTestPdo'] = new CapabilityPdo([], 'execute');
    $response = $callMe();
    $check($response->status === 200 && $response->success && ($response->data['user']['id'] ?? null) === 990001 && ($response->data['user']['service_capabilities'] ?? null) === $unavailable, '/me retains authenticated user when capability query fails');
    $GLOBALS['capabilityTestConnectionFailure'] = true;
    $response = $callMe();
    $check($response->status === 200 && $response->success && ($response->data['user']['service_capabilities'] ?? null) === $unavailable, '/me capability acquisition failure does not become a logout');
    $GLOBALS['capabilityTestConnectionFailure'] = false;
    $GLOBALS['capabilityTestUser'] = null;
    $check($callMe()->status === 401, '/me keeps anonymous access unauthorized');
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $check($callMe()->status === 405, '/me remains GET only');

    echo "$checks database-free service capability checks passed.\n";
}
