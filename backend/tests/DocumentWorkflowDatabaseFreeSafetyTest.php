<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/DocumentWorkflowService.php';

final class DocumentWorkflowTestPdo extends PDO
{
    public bool $active = false;
    public bool $beginResult = true;
    public bool $commitResult = true;
    public bool $rollbackResult = true;
    public array $statements = [];

    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool
    {
        if ($this->beginResult) { $this->active = true; }
        return $this->beginResult;
    }
    public function commit(): bool
    {
        if ($this->commitResult) { $this->active = false; }
        return $this->commitResult;
    }
    public function rollBack(): bool
    {
        if ($this->rollbackResult) { $this->active = false; }
        return $this->rollbackResult;
    }
    public function exec(string $statement): int|false
    {
        $this->statements[] = $statement;
        return 0;
    }
}

$checks = 0;
$check = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) { throw new RuntimeException($message); }
};
$transaction = new ReflectionMethod(DocumentWorkflowService::class, 'transaction');
$transaction->setAccessible(true);

$check(DocumentWorkflowService::residentOwnsSubmission(44, 44), 'A resident may submit only within their own account scope.');
$check(!DocumentWorkflowService::residentOwnsSubmission(44, 45), 'A resident must not submit for another account.');
$check(!DocumentWorkflowService::residentOwnsSubmission(0, 0), 'An anonymous account cannot establish a resident scope.');
$check(DocumentWorkflowService::shouldNotifySubmission(['replayed' => false], 44), 'A newly created linked request should retain its notification.');
$check(!DocumentWorkflowService::shouldNotifySubmission(['replayed' => true], 44), 'An idempotent replay must not duplicate its notification.');
$check(!DocumentWorkflowService::shouldNotifySubmission(['replayed' => false], null), 'A walk-in request without an account must not notify a user.');

$pdo = new DocumentWorkflowTestPdo();
$pdo->beginResult = false;
$workRan = false;
try {
    $transaction->invoke(null, $pdo, static function () use (&$workRan): array { $workRan = true; return []; });
    throw new RuntimeException('Expected begin acknowledgement failure.');
} catch (RuntimeException $e) {
    $check(str_contains($e->getMessage(), 'could not be started'), 'Begin failure must be explicit.');
}
$check(!$workRan, 'Work must not run without an acknowledged transaction.');

$pdo = new DocumentWorkflowTestPdo();
$pdo->commitResult = false;
try {
    $transaction->invoke(null, $pdo, static fn (): array => ['written' => true]);
    throw new RuntimeException('Expected commit acknowledgement failure.');
} catch (RuntimeException $e) {
    $check(str_contains($e->getMessage(), 'commit could not be confirmed'), 'Commit uncertainty must be explicit.');
}
$check(!$pdo->active, 'A failed commit acknowledgement must be followed by an acknowledged rollback.');

$pdo = new DocumentWorkflowTestPdo();
$pdo->rollbackResult = false;
try {
    $transaction->invoke(null, $pdo, static function (): array { throw new DomainException('synthetic work failure'); });
    throw new RuntimeException('Expected rollback acknowledgement failure.');
} catch (RuntimeException $e) {
    $check(str_contains($e->getMessage(), 'rollback was not acknowledged'), 'Rollback uncertainty must be explicit.');
}

echo "PASS: {$checks} database-free document transaction safety checks\n";
