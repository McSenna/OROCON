<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

/** Test-only: no connection or query is performed by importing this file. */
final class FixtureDatabaseState
{
    public static function refuse(): never {
        throw new RuntimeException('Fixture cleanup unconfirmed; retain the private receipt and stop.');
    }
    /** Preserve existing numeric indexes and exact CHAR(32) challenge identities. */
    public static function rowKey(mixed $id): string {
        if (!is_string($id) && !is_int($id)) self::refuse();
        $id=(string)$id;
        if (preg_match('/^[1-9][0-9]{0,19}$/D',$id)===1) return $id;
        if (preg_match('/^[a-fA-F0-9]{32}$/D',$id)===1) return 'string:'.$id;
        self::refuse();
    }
    public static function identity(PDO $pdo): void {
        $r=$pdo->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
        if (!$r || $r['db']!=='oroconnect_func_test' || (int)$r['port']!==3307
            || strtolower(str_replace('\\','/',(string)$r['datadir']))!=='c:/users/user/documents/oroconnect_recovery_isolated_3307/data/') self::refuse();
        $isolation=$pdo->query('SELECT @@session.tx_isolation AS isolation_level')->fetchColumn();
        if (!in_array($isolation,['REPEATABLE-READ','SERIALIZABLE'],true)) self::refuse();
        // Whole-table locking reads must retain next-key/range locks through cleanup COMMIT.
        // Limited-account metadata is supplemented by the separately required administrative preflight.
        $n=$pdo->query("SELECT (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' AND (engine IS NULL OR engine<>'InnoDB')) + (SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema=DATABASE()) + (SELECT COUNT(*) FROM information_schema.key_column_usage WHERE (table_schema=DATABASE() AND referenced_table_schema IS NOT NULL AND referenced_table_schema<>DATABASE()) OR (referenced_table_schema=DATABASE() AND table_schema<>DATABASE())) AS unsafe")->fetchColumn();
        if ($n===false || (int)$n!==0) self::refuse();
    }
    /** Private in-memory rows only. Never print these or put them in diagnostics. */
    public static function read(PDO $pdo,bool $lock=false): array {
        if ($lock && !$pdo->inTransaction()) self::refuse();
        $out=[];
        $tables=$pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
        if ($tables===[]) self::refuse();
        foreach ($tables as $table) {
            if (!preg_match('/^[a-zA-Z0-9_]+$/D',$table)) self::refuse();
            $out[$table]=[];
            foreach ($pdo->query('SELECT * FROM `'.$table.'` ORDER BY id'.($lock?' FOR UPDATE':''))->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $id=self::rowKey($row['id']??null);
                if (isset($out[$table][$id])) self::refuse();
                ksort($row);$out[$table][$id]=$row;
            }
            ksort($out[$table],SORT_STRING);
        }
        ksort($out);return $out;
    }
    public static function hashes(array $rows): array {
        $out=[];foreach ($rows as $t=>$items) {
            $out[$t]=[];foreach ($items as $id=>$r) { ksort($r);$out[$t][$id]=hash('sha256',serialize($r)); }
            ksort($out[$t],SORT_STRING);
        } ksort($out);return $out;
    }
    public static function same(array $before,array $after): void {
        if (self::hashes($before)!==self::hashes($after)) self::refuse();
    }
}

/** Owns the original transaction, not merely whichever transaction happens to be active. */
final class FixtureRollbackGuard
{
    private bool $complete=false,$failed=false;
    private string $sentinel;
    private array $before;
    private function __construct(private PDO $pdo) {}
    public static function begin(PDO $pdo): self {
        FixtureDatabaseState::identity($pdo);
        if ($pdo->inTransaction()) FixtureDatabaseState::refuse();
        $g=new self($pdo);$g->sentinel='fixture_'.bin2hex(random_bytes(12));
        if (!$pdo->beginTransaction()) FixtureDatabaseState::refuse();
        try {
            $g->before=FixtureDatabaseState::read($pdo,true);
            if ($pdo->exec('SAVEPOINT '.$g->sentinel)===false) FixtureDatabaseState::refuse();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            FixtureDatabaseState::refuse();
        }
        return $g;
    }
    public function before(): array { return $this->before; }
    /** Releasing a unique sentinel detects an implicit COMMIT followed by a new BEGIN. */
    public function assertOriginal(): void {
        if (!$this->pdo->inTransaction() || $this->pdo->exec('RELEASE SAVEPOINT '.$this->sentinel)===false) FixtureDatabaseState::refuse();
    }
    public function finish(): void {
        if ($this->failed) FixtureDatabaseState::refuse();
        if ($this->complete) { FixtureDatabaseState::same($this->before,FixtureDatabaseState::read($this->pdo));return; }
        try {
            $this->assertOriginal();
            if (!$this->pdo->rollBack() || $this->pdo->inTransaction()) FixtureDatabaseState::refuse();
            // A fresh read after ROLLBACK checks fixture absence AND restoration of existing content.
            FixtureDatabaseState::identity($this->pdo);
            FixtureDatabaseState::same($this->before,FixtureDatabaseState::read($this->pdo));
            $this->complete=true;
        } catch (Throwable $e) {
            $this->failed=true;
            // No deletion/reconstruction and no optimistic success after a lost acknowledgement.
            FixtureDatabaseState::refuse();
        }
    }
}
