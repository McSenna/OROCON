<?php
declare(strict_types=1);

// Explicitly inert: no PDO constructor, connection factory, application bootstrap,
// configuration, provider, filesystem mutation or child-process dependency.
if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) exit(2);
require_once __DIR__ . '/../services/DocumentWorkflowService.php';

final class DocumentCreateLockStatement extends PDOStatement
{
    private array $rows = [];
    public function __construct(private DocumentCreateLockPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->rows = $this->db->run($this->sql, $params ?? []);
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return array_shift($this->rows) ?? false;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        $row = array_shift($this->rows);
        return $row === null ? false : array_values($row)[$column];
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $mode === PDO::FETCH_COLUMN
            ? array_map(static fn(array $row): mixed => array_values($row)[0], $this->rows)
            : $this->rows;
    }
}

final class DocumentCreateLockPdo extends PDO
{
    public array $trace = [], $requests = [], $logs = [], $audits = [], $fees = [];
    public bool $active = false, $serviceActive = true, $denyActor = false, $failCommit = false, $feeConfigured = true;
    public string $failOn = '';
    public string $feeVersion = 'ffffffffffffffffffffffffffffffff';
    private array $transactionState = [], $savepointState = [];
    private int $nextId = 1, $lastId = 0;

    // Deliberately omit parent::__construct(): opening a real connection is impossible.
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    private function state(): array { return [$this->requests, $this->logs, $this->audits, $this->fees]; }
    private function restore(array $state): void { [$this->requests, $this->logs, $this->audits, $this->fees] = $state; }
    public function getAttribute(int $attribute):mixed {return $attribute===PDO::ATTR_DRIVER_NAME?'mysql':null;}
    public function beginTransaction(): bool
    {
        if ($this->active) throw new LogicException('Unexpected nested BEGIN.');
        $this->trace[] = 'BEGIN';
        $this->transactionState = $this->state();
        $this->active = true;
        return true;
    }
    public function commit(): bool
    {
        $this->trace[] = 'COMMIT';
        if ($this->failCommit) return false;
        $this->active = false;
        return true;
    }
    public function rollBack(): bool
    {
        $this->trace[] = 'ROLLBACK';
        $this->restore($this->transactionState);
        $this->active = false;
        return true;
    }
    public function exec(string $statement): int|false
    {
        if (!$this->active) throw new LogicException('Savepoint outside transaction.');
        $this->trace[] = $statement;
        if ($statement === 'SAVEPOINT oc11_document') $this->savepointState = $this->state();
        elseif ($statement === 'ROLLBACK TO SAVEPOINT oc11_document') $this->restore($this->savepointState);
        elseif ($statement !== 'RELEASE SAVEPOINT oc11_document') throw new LogicException('Unexpected statement.');
        return 0;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new DocumentCreateLockStatement($this, $query);
    }
    public function lastInsertId(?string $name = null): string|false { return (string) $this->lastId; }
    public function run(string $sql, array $params): array
    {
        if (!$this->active) throw new LogicException('Document query escaped its transaction.');
        $this->trace[] = $sql;
        if ($this->failOn !== '' && str_contains($sql, $this->failOn)) throw new RuntimeException('Synthetic persistence failure.');
        if(str_starts_with($sql,'SELECT id,document_type,amount_centavos,currency,policy_ref,created_at FROM document_fee_versions'))return $this->feeConfigured?[['id'=>$this->feeVersion,'document_type'=>'Barangay Certification','amount_centavos'=>0,'currency'=>'PHP','policy_ref'=>'SYNTHETIC-approved-waiver','created_at'=>'2026-12-02 00:00:00']]:[];
        // Finance now reads the full authoritative request so its compliance
        // snapshot includes purpose; retain the same locked stored fixture row.
        if($sql==='SELECT * FROM document_requests WHERE id=? FOR UPDATE'||str_starts_with($sql,'SELECT id,user_id,resident_id,document_type,status FROM document_requests'))return isset($this->requests[$params[0]])?[$this->requests[$params[0]]]:[];
        if(str_starts_with($sql,'INSERT INTO document_request_fees')){$this->fees[$params[0]]=$params;return [];}
        if (str_starts_with($sql, 'SELECT id,role,verification_status FROM users')) {
            return [['id' => $params['id'], 'role' => $params['id'] === 1 ? 'admin' : 'resident',
                'verification_status' => $this->denyActor ? 'suspended' : 'verified']];
        }
        if (str_starts_with($sql, 'SELECT MAX(')) return [['full_assurance' => 1, 'name_only' => 0]];
        if (str_starts_with($sql, 'SELECT id FROM residents WHERE user_id=')) return [['id' => 107]];
        if (str_starts_with($sql, 'SELECT id,user_id,masterlist_status FROM residents')) {
            return [['id' => 107, 'user_id' => 7, 'masterlist_status' => 'active']];
        }
        if (str_starts_with($sql, 'SELECT name FROM document_types')) {
            return $this->serviceActive ? [['name' => $params['name']]] : [];
        }
        if (str_starts_with($sql, 'SELECT metadata_json FROM admin_action_audit_logs')) {
            return array_map(static fn(array $row): array => ['metadata_json' => $row['metadata_json']],
                array_values(array_filter($this->audits, static fn(array $row): bool =>
                    $row['actor_user_id'] === $params['id'] && $row['action_type'] === 'document_request_created')));
        }
        if (str_starts_with($sql, 'SELECT id FROM document_requests WHERE user_id=')) {
            foreach ($this->requests as $row) {
                if ($row['user_id'] === $params['user'] && $row['document_type'] === $params['type']
                    && in_array($row['status'], ['pending', 'in_progress', 'approved'], true)) return [['id' => $row['id']]];
            }
            return [];
        }
        if (str_starts_with($sql, 'INSERT INTO document_requests(')) {
            $this->lastId = $this->nextId++;
            $this->requests[$this->lastId] = ['id' => $this->lastId, 'user_id' => $params['user'],
                'resident_id' => $params['resident'], 'request_source' => $params['source'],
                'created_by' => $params['actor'], 'document_type' => $params['type'], 'purpose' => $params['purpose'],
                'status' => 'pending', 'created_at' => '2026-11-20 09:00:00', 'updated_at' => '2026-11-20 09:00:00'];
            return [];
        }
        if (str_starts_with($sql, 'INSERT INTO document_request_status_log')) {
            $this->logs[] = ['document_request_id' => $params['id'], 'actor_id' => $params['actor'], 'new_status' => 'pending'];
            return [];
        }
        if (str_starts_with($sql, 'INSERT INTO admin_action_audit_logs')) {
            $this->audits[] = ['action_type' => $params[':action_type'], 'actor_user_id' => $params[':actor_user_id'],
                'target_user_id' => $params[':target_user_id'], 'metadata_json' => $params[':metadata_json']];
            return [];
        }
        if (str_starts_with($sql, 'SELECT id,user_id,resident_id,request_source,created_by,document_type,purpose,status,created_at,updated_at FROM document_requests')) {
            return isset($this->requests[$params['id']]) ? [$this->requests[$params['id']]] : [];
        }
        throw new LogicException('Unexpected SQL in inert document test.');
    }
}

$checks = 0;
$check = static function(bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$make = static function(bool $nested): DocumentCreateLockPdo {
    $db = new DocumentCreateLockPdo();
    if ($nested) { $db->beginTransaction(); $db->trace = []; }
    return $db;
};
$create = static function(DocumentCreateLockPdo $db, string $key = 'synthetic_retry_key_0001', bool $walkIn = false, string $purposeCode = 'proof_of_residency',mixed $expectedFee=null): array {
    $purpose = DocumentRequestCatalog::resolvePurpose('Barangay Certification', $purposeCode, null);
    return DocumentWorkflowService::create($db, $walkIn ? 1 : 7, $walkIn ? 999 : 7,
        $walkIn ? 107 : null, 'Barangay Certification', $purpose['purpose'], [], $walkIn ? 'walk_in' : 'online', $key, $purposeCode, null,$expectedFee);
};
$queries = static fn(DocumentCreateLockPdo $db, string $prefix): array =>
    array_values(array_filter($db->trace, static fn(string $sql): bool => str_starts_with($sql, $prefix)));
$isLocked = static fn(string $sql): bool => str_ends_with(trim($sql), 'FOR UPDATE');
$assertFailure = static function(callable $work, int $status) use ($check): void {
    try { $work(); throw new RuntimeException('Expected validation refusal.'); }
    catch (DocumentWorkflowException $e) { $check($e->httpStatus === $status, 'expected validation HTTP ' . $status); }
};

foreach ([false, true] as $nested) {
    $label = $nested ? 'caller-owned' : 'service-owned';
    $db = $make($nested);
    $unconfigured=$make($nested);$unconfigured->feeConfigured=false;
    $assertFailure(static fn()=>$create($unconfigured),409);
    $check($unconfigured->requests===[]&&$unconfigured->fees===[],'unconfigured schedule creates no stranded request');
    $stale=$make($nested);$assertFailure(static fn()=>$create($stale,'synthetic_quote_key_0001',false,'proof_of_residency',str_repeat('e',32)),409);
    $check($stale->requests===[]&&$stale->fees===[],'stale client quote never silently changes the fee');
    $result = $create($db);
    $check(!$result['replayed'] && count($db->requests) === 1 && count($db->logs) === 1 && count($db->audits) === 1, $label . ' creation writes request, history and actual audit once');
    $check(count($db->fees)===1,$label.' immutable fee snapshot joins request transaction');
    $check($db->active === $nested, $label . ' preserves transaction ownership');
    foreach (['SELECT id,role,verification_status FROM users', 'SELECT id FROM residents WHERE user_id=', 'SELECT name FROM document_types'] as $prefix) {
        $rows = $queries($db, $prefix);
        $check(count($rows) === 1 && $isLocked($rows[0]), $label . ' retains actor/resident/type locking: ' . $prefix);
    }
    foreach (['SELECT metadata_json FROM admin_action_audit_logs', 'SELECT id FROM document_requests WHERE user_id='] as $prefix) {
        $rows = $queries($db, $prefix);
        $check(count($rows) === 1 && $isLocked($rows[0]) === $nested, $label . ' uses snapshot-safe range read: ' . $prefix);
    }
    $check($nested
        ? in_array('SAVEPOINT oc11_document', $db->trace, true) && in_array('RELEASE SAVEPOINT oc11_document', $db->trace, true) && !in_array('COMMIT', $db->trace, true)
        : $db->trace[0] === 'BEGIN' && end($db->trace) === 'COMMIT', $label . ' acknowledges correct commit/savepoint');
    $before = [$db->requests, $db->logs, $db->audits];
    $replayed = $create($db);
    $check($replayed['replayed'] && $replayed['request']['id'] === $result['request']['id'] && [$db->requests, $db->logs, $db->audits] === $before, $label . ' same-key retry has no duplicate side effects');
    $assertFailure(static fn() => $create($db, 'synthetic_retry_key_0001', false, 'employment_requirement'), 409);
    $check([$db->requests, $db->logs, $db->audits] === $before && $db->active === $nested, $label . ' changed retry payload leaves original request intact');
    $assertFailure(static fn() => $create($db, 'synthetic_retry_key_0002'), 409);
    $check([$db->requests, $db->logs, $db->audits] === $before && $db->active === $nested, $label . ' same-day duplicate refusal leaves original request intact');

    $inactive = $make($nested); $inactive->serviceActive = false;
    $assertFailure(static fn() => $create($inactive), 422);
    $check($inactive->requests === [] && $inactive->logs === [] && $inactive->audits === [] && $inactive->active === $nested, $label . ' inactive service refuses before persistence');

    $denied = $make($nested); $denied->denyActor = true;
    $assertFailure(static fn() => $create($denied), 403);
    $check($denied->requests === [] && $denied->logs === [] && $denied->audits === [], $label . ' revoked actor is refused before request writes');

    foreach (['INSERT INTO document_request_fees','INSERT INTO document_request_status_log', 'INSERT INTO admin_action_audit_logs'] as $fault) {
        $failed = $make($nested); $failed->failOn = $fault;
        try { $create($failed); throw new LogicException('Failure injection was not reached.'); }
        catch (RuntimeException $e) { $check($e->getMessage() === 'Synthetic persistence failure.', $label . ' reports injected persistence failure'); }
        $check($failed->requests === [] && $failed->logs === [] && $failed->audits === [] && $failed->active === $nested, $label . ' atomically rolls back partial request/history/audit');
        $check($failed->fees===[],$label.' fee snapshot rolls back with failed request');
        $check(in_array($nested ? 'ROLLBACK TO SAVEPOINT oc11_document' : 'ROLLBACK', $failed->trace, true), $label . ' acknowledges rollback');
    }

    $walkIn = $make($nested); $walk = $create($walkIn, 'synthetic_walkin_key_0001', true);
    $check($walk['request']['created_by'] === 1 && $walk['request']['user_id'] === 7 && $walk['request']['resident_id'] === 107, $label . ' walk-in derives ownership from locked resident');
    $residentReads = $queries($walkIn, 'SELECT id,user_id,masterlist_status FROM residents');
    $check(count($residentReads) === 1 && $isLocked($residentReads[0]), $label . ' walk-in retains resident lock');
    $retryReads = $queries($walkIn, 'SELECT metadata_json FROM admin_action_audit_logs');
    $check(count($retryReads) === 1 && $isLocked($retryReads[0]) === $nested, $label . ' walk-in preserves correct retry read mode');
    $before = [$walkIn->requests, $walkIn->logs, $walkIn->audits];
    $walkRetry = $create($walkIn, 'synthetic_walkin_key_0001', true);
    $check($walkRetry['replayed'] && [$walkIn->requests, $walkIn->logs, $walkIn->audits] === $before, $label . ' same-admin walk-in retry writes once');
}

$failedCommit = $make(false); $failedCommit->failCommit = true;
try { $create($failedCommit); throw new LogicException('Commit failure not reached.'); }
catch (RuntimeException $e) { $check($e->getMessage() === 'Document transaction commit could not be confirmed.', 'unconfirmed commit is reported'); }
$check(!$failedCommit->active && $failedCommit->requests === [] && $failedCommit->logs === [] && $failedCommit->audits === [], 'unconfirmed commit with active transaction rolls back all writes');
$quote=$make(false);$first=$create($quote,'synthetic_quote_replay01',false,'proof_of_residency',str_repeat('f',32));
$quote->feeVersion=str_repeat('e',32);$again=$create($quote,'synthetic_quote_replay01',false,'proof_of_residency',str_repeat('f',32));
$check($again['replayed']&&$again['request']['id']===$first['request']['id']&&count($quote->fees)===1,'quote change does not invalidate original request replay');

echo "$checks document-create locking/atomicity checks passed (inert PDO; native concurrency requires separate isolated acceptance).\n";
