<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
if (PDO::getAvailableDrivers() !== []) throw new RuntimeException('This suite must run without a PDO database driver.');

require_once __DIR__ . '/../services/DocumentWorkflowService.php';

final class DocumentGuardPdo extends PDO
{
    public bool $active = false;
    public bool $beginOk = true;
    public bool $commitOk = true;
    public bool $rollbackOk = true;
    public function __construct() {}
    public function beginTransaction(): bool { if (!$this->beginOk) return false; $this->active = true; return true; }
    public function commit(): bool { if (!$this->active || !$this->commitOk) return false; $this->active = false; return true; }
    public function rollBack(): bool { if (!$this->active || !$this->rollbackOk) return false; $this->active = false; return true; }
    public function inTransaction(): bool { return $this->active; }
}

$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$method = new ReflectionMethod(DocumentWorkflowService::class, 'transaction');
$method->setAccessible(true);

$pdo = new DocumentGuardPdo();
$pdo->beginOk = false;
$called = false;
try { $method->invoke(null, $pdo, static function () use (&$called): array { $called = true; return []; }); }
catch (Throwable) {}
$check(!$called && !$pdo->inTransaction(), 'failed begin prevents all workflow writes');

$pdo = new DocumentGuardPdo();
$pdo->commitOk = false;
$rolledBack = false;
try { $method->invoke(null, $pdo, static function () use (&$rolledBack): array { $rolledBack = true; return []; }); }
catch (Throwable) {}
$check($rolledBack && !$pdo->inTransaction(), 'unacknowledged commit is reported only after acknowledged rollback');

$pdo = new DocumentGuardPdo();
$pdo->commitOk = false;
$pdo->rollbackOk = false;
$uncertain = false;
try { $method->invoke(null, $pdo, static fn(): array => []); }
catch (Throwable $e) { $uncertain = str_contains($e->getMessage(), 'rollback'); }
$check($uncertain && $pdo->inTransaction(), 'failed rollback is surfaced as cleanup uncertainty');

$pdo = new DocumentGuardPdo();
$result = $method->invoke(null, $pdo, static fn(): array => ['ok' => true]);
$check($result === ['ok' => true] && !$pdo->inTransaction(), 'acknowledged transaction commits normally');

echo $checks . " database-free document transaction guard checks passed." . PHP_EOL;
