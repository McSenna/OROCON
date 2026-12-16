<?php
declare(strict_types=1);

// Actual approval controller + actual linking/status/audit services, with an
// in-memory PDO model. No native driver, application bootstrap or provider.
namespace OroConnectManualLinkSynthetic {
    final class Response extends \RuntimeException {
        public function __construct(public int $status, public bool $ok) { parent::__construct(); }
    }
    function jsonResponse(bool $ok, string $message, array $data = [], int $status = 200): never {
        $GLOBALS['manualLinkTerminal'] ??= new Response($status, $ok);
        throw $GLOBALS['manualLinkTerminal'];
    }
    function getDatabase(): \PDO { ++$GLOBALS['manualLinkDbAccesses']; return $GLOBALS['manualLinkDb']; }
    function oroconnect_require_admin(): array {
        $role = $GLOBALS['manualLinkRole'];
        if ($role !== 'admin') jsonResponse(false, 'Denied.', [], $role === null ? 401 : 403);
        return ['id' => 1, 'role' => 'admin'];
    }
    function error_log(string $message): bool { return true; }
    final class ResidentEnrichmentService {
        public static function enrichFromSnapshot(\PDO $pdo, int $id, array $snapshot, array $context): void {
            if (!$pdo->inTransaction() || $context['admin_id'] !== 1 || $context['approval_method'] !== 'manual'
                || $context['mode'] !== 'apply') throw new \RuntimeException('Invalid modeled enrichment boundary.');
        }
    }
    final class VerificationService {
        public static function __callStatic(string $method, array $args): mixed {
            if ($method === 'notifyVerificationOutcome') {
                if ($args[0]->inTransaction() || !$args[0]->committed) throw new \RuntimeException('Premature notification.');
                ++$args[0]->notifications; return null;
            }
            if (!in_array($method, ['linkMasterlistResident', 'syncUserVerificationStatus', 'logReviewAuditStrict',
                'logTimelineEventStrict', 'auditLogStrict'], true)) throw new \RuntimeException('Unexpected service boundary.');
            return \VerificationService::$method(...$args);
        }
    }
}

namespace {
    if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) exit(2);
    require_once __DIR__ . '/../services/EnrichmentProposalContext.php';
    require_once __DIR__ . '/../services/RegistrationSubmissionService.php';
    require_once __DIR__ . '/../services/RegistrationAutoApprovalPolicy.php';

    final class ManualLinkStatement extends PDOStatement {
        private array $rows = [];
        private int $affected = 0;
        public function __construct(private ManualLinkPdo $db, private string $sql) {}
        public function execute(?array $params = null): bool { [$this->rows, $this->affected] = $this->db->run($this->sql, $params ?? []); return true; }
        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $orientation = PDO::FETCH_ORI_NEXT, int $offset = 0): mixed { return array_shift($this->rows) ?? false; }
        public function fetchColumn(int $column = 0): mixed { $r = array_shift($this->rows); return $r === null ? false : array_values($r)[$column]; }
        public function rowCount(): int { return $this->affected; }
    }
    final class ManualLinkPdo extends PDO {
        public array $admin = ['role' => 'admin', 'verification_status' => 'unverified'];
        public array $user = ['id' => 10, 'role' => 'resident', 'verification_status' => 'pending'];
        public array $rows;
        public array $log = ['id' => 30, 'user_id' => 10, 'verification_status' => 'pending', 'created_at' => '2026-01-01 00:00:00',
            'masterlist_match_status' => 'possible_match', 'matched_resident_id' => 101];
        public array $audits = [];
        public bool $committed = false;
        public bool $failAudit = false;
        public int $latest = 30;
        public int $notifications = 0;
        public int $rollbacks = 0;
        private bool $transaction = false;
        private array $baseline = [];
        public function __construct() {
            $this->rows = [101 => ['id' => 101, 'user_id' => null, 'first_name' => 'AARON', 'middle_name' => 'ADAMOS',
                'last_name' => 'MAGAYANES', 'suffix' => null, 'record_source' => 'existing_system', 'masterlist_status' => 'active', 'verification_status' => 'pending'],
                102 => ['id' => 102, 'user_id' => 88, 'first_name' => 'Unrelated', 'middle_name' => null,
                    'last_name' => 'Fixture', 'suffix' => null, 'record_source' => 'admin_entry', 'masterlist_status' => 'active', 'verification_status' => 'verified']];
        }
        public function inTransaction(): bool { return $this->transaction; }
        public function beginTransaction(): bool { $this->baseline = [$this->user, $this->rows, $this->log, $this->audits]; $this->transaction = true; return true; }
        public function commit(): bool { $this->transaction = false; $this->committed = true; return true; }
        public function rollBack(): bool { [$this->user, $this->rows, $this->log, $this->audits] = $this->baseline; $this->transaction = false; ++$this->rollbacks; return true; }
        public function prepare(string $query, array $options = []): PDOStatement|false { return new ManualLinkStatement($this, $query); }
        public function run(string $sql, array $params): array {
            $sql = preg_replace('/\s+/', ' ', trim($sql)); $p = [];
            foreach ($params as $k => $v) $p[ltrim((string)$k, ':')] = $v;
            if (str_starts_with($sql, 'SELECT')) {
                if (str_contains($sql, 'FROM users')) return [[($p['id'] === 1 ? $this->admin : $this->user)], 0];
                if (str_contains($sql, 'SELECT created_at')) return [[['created_at' => $this->log['created_at']]], 0];
                if (str_contains($sql, 'FROM face_verification_logs')) return [[str_contains($sql, 'ORDER BY id DESC') ? ['id' => $this->latest] : $this->log], 0];
                // RegistrationIntakeActivationGuard: a legacy registration has no new-intake membership.
                if (str_starts_with($sql, 'SELECT id FROM registration_intakes WHERE user_id=?')) return [[], 0];
                if (str_contains($sql, 'FROM registration_submissions')) return [[['first_name' => 'Aaron', 'middle_name' => 'Adamos', 'last_name' => 'Magayanes', 'suffix' => null]], 0];
                if (str_contains($sql, 'FROM residents')) return [str_contains($sql, 'WHERE user_id')
                    ? array_values(array_filter($this->rows, static fn($r) => $r['user_id'] === $p['user_id']))
                    : (isset($this->rows[$p['id']]) ? [$this->rows[$p['id']]] : []), 0];
            }
            if (str_starts_with($sql, 'UPDATE residents SET user_id')) {
                if ($this->rows[$p['id']]['user_id'] !== null) return [[], 0];
                $this->rows[$p['id']]['user_id'] = $p['user_id']; return [[], 1];
            }
            if (str_starts_with($sql, 'UPDATE users')) { $this->user['verification_status'] = $p['st']; return [[], 1]; }
            if (str_starts_with($sql, 'UPDATE residents SET verification_status')) {
                foreach ($this->rows as &$row) if ($row['user_id'] === $p['uid']) $row['verification_status'] = $p['st'];
                unset($row); return [[], 1];
            }
            if (str_starts_with($sql, 'UPDATE face_verification_logs')) { $this->log['verification_status'] = 'manually_approved'; return [[], 1]; }
            foreach (['verification_review_logs', 'verification_timelines', 'admin_action_audit_logs'] as $t) {
                if (str_starts_with($sql, 'INSERT INTO ' . $t)) {
                    if ($this->failAudit) throw new RuntimeException('Modeled audit failure.');
                    $this->audits[] = [$t, $p]; return [[], 1];
                }
            }
            throw new RuntimeException('Unexpected modeled SQL.');
        }
    }
    foreach ([EnrichmentProposalContext::class, EnrichmentEligibilityException::class, RegistrationSubmissionService::class] as $class)
        class_alias($class, 'OroConnectManualLinkSynthetic\\' . $class);
    $source = file_get_contents(__DIR__ . '/../controllers/VerificationReviewController.php');
    $source = preg_replace('/^<\?php|^declare\(strict_types=1\);|^require_once .*?;\r?$/m', '', $source);
    $source = str_replace('$raw = (string) file_get_contents(\'php://input\');', '$raw = json_encode(["verification_id"=>30,"review_notes"=>"Synthetic independent administrator review"]);', $source, $replaced);
    if ($replaced !== 1) throw new RuntimeException('Unexpected request boundary.');
    eval('namespace OroConnectManualLinkSynthetic; use \\PDO; use \\PDOException; use \\Throwable; use \\RuntimeException;' . $source);
    $checks = 0;
    $check = static function(bool $ok, string $label) use (&$checks): void { if (!$ok) throw new RuntimeException('FAIL: ' . $label); ++$checks; };
    putenv('OROCONNECT_ENV=production');
    putenv('OROCONNECT_REGISTRATION_AUTO_APPROVAL=staging');
    $check(!RegistrationAutoApprovalPolicy::isEnabled(new ManualLinkPdo()), 'production refuses automatic approval regardless of requested mode');
    $call = static function(ManualLinkPdo $db, ?string $role = 'admin', string $method = 'POST'): OroConnectManualLinkSynthetic\Response {
        $GLOBALS['manualLinkDb'] = $db; $GLOBALS['manualLinkRole'] = $role; $GLOBALS['manualLinkDbAccesses'] = 0;
        unset($GLOBALS['manualLinkTerminal']); $_SERVER['REQUEST_METHOD'] = $method;
        try { OroConnectManualLinkSynthetic\VerificationReviewController::approve(); }
        catch (OroConnectManualLinkSynthetic\Response $r) { return $r; }
        throw new RuntimeException('Expected response.');
    };
    $db = new ManualLinkPdo(); $before = $db->rows;
    $proposal = ResidentMatchingService::classifyCandidates(['first_name' => 'Aaron', 'middle_name' => 'Adamos', 'last_name' => 'Magayanes', 'suffix' => ''], array_values($db->rows));
    $check($proposal['classification'] === 'possible_match' && !$proposal['candidates'][0]['exact_four_field_name_match'], 'formatting-only proposal is not isolated automatic-approval evidence');
    $check($db->rows === $before && $db->user['verification_status'] === 'pending', 'matching alone grants no link or account approval');
    $result = $call($db);
    $check($result->ok && $result->status === 200 && $db->committed, 'actual administrator controller approves');
    $check($db->rows[101]['user_id'] === 10 && $db->user['verification_status'] === 'verified' && $db->rows[101]['verification_status'] === 'verified', 'actual linking and status services commit together');
    $check($db->rows[101]['first_name'] === 'AARON' && $db->rows[101]['middle_name'] === 'ADAMOS' && $db->rows[101]['last_name'] === 'MAGAYANES', 'official formatting is retained');
    $check($db->rows[102] === $before[102] && count($db->rows) === 2 && count($db->audits) === 6 && $db->notifications === 1, 'unrelated rows preserved, no duplicate, audited and notification boundary after commit');
    foreach ([[null, 401], ['resident', 403]] as [$role, $status]) {
        $db = new ManualLinkPdo(); $result = $call($db, $role);
        $check($result->status === $status && $GLOBALS['manualLinkDbAccesses'] === 0 && !$db->committed, 'unauthorized actor cannot reach database or approve');
    }
    foreach (['already owned', 'account already linked', 'ambiguous', 'conflicting', 'suspended admin', 'suspended claimant', 'superseded', 'audit failure', 'repeated approval'] as $case) {
        $db = new ManualLinkPdo();
        if ($case === 'already owned') $db->rows[101]['user_id'] = 77;
        if ($case === 'account already linked') $db->rows[102]['user_id'] = 10;
        if ($case === 'ambiguous') $db->log['masterlist_match_status'] = 'ambiguous_match';
        if ($case === 'conflicting') $db->log['masterlist_match_status'] = 'conflicting_identity';
        if ($case === 'suspended admin') $db->admin['verification_status'] = 'suspended';
        if ($case === 'suspended claimant') $db->user['verification_status'] = 'suspended';
        if ($case === 'superseded') $db->latest = 31;
        if ($case === 'audit failure') $db->failAudit = true;
        if ($case === 'repeated approval') $db->log['verification_status'] = 'manually_approved';
        $before = [$db->user, $db->rows, $db->log]; $result = $call($db);
        $check(!$result->ok && $result->status === ($case === 'audit failure' ? 500 : 409), $case . ' refuses approval');
        $check([$db->user, $db->rows, $db->log] === $before && !$db->committed && $db->notifications === 0 && $db->audits === [], $case . ' preserves state and sends nothing');
    }
    $db = new ManualLinkPdo(); $result = $call($db, 'admin', 'GET');
    $check($result->status === 405 && $GLOBALS['manualLinkDbAccesses'] === 0, 'incorrect method has no database access');
    echo "$checks manual-link controller/service checks passed (in-memory PDO; no database or providers).\n";
}
