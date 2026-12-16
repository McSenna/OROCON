<?php
declare(strict_types=1);
require_once __DIR__.'/AcceptanceFixtureReceipt.php';
require_once __DIR__.'/../../services/DocumentRequestCatalog.php';

/** Legacy-only generated directory fixtures; never edits a pre-existing row. */
final class WorkflowFixtureSet
{
    private array $owned=[];
    private bool $uncertain=false;
    private readonly array $context;

    public function __construct(private readonly PDO $pdo)
    {
        $approval=AcceptanceExecutionGate::requireLegacy('database');
        FixtureDatabaseState::identity($pdo);
        $this->context=['run_id'=>$approval['run_id'],'approval_sha256'=>AcceptanceExecutionGate::digest($approval),
            'target_sha256'=>AcceptanceExecutionGate::digest($approval['target']),
            'fixture_manifest_sha256'=>$approval['fixture_manifest_sha256']];
    }

    private function insert(string $table,string $sql,array $values): array
    {
        AcceptanceExecutionGate::requireLegacy('database');
        if ($this->uncertain || $this->pdo->inTransaction()) throw new RuntimeException('Fixture setup boundary refused.');
        try {
            $s=$this->pdo->prepare($sql);
            if (!$s->execute($values) || $s->rowCount()!==1) throw new RuntimeException('Fixture insert not acknowledged.');
            $id=(string)$this->pdo->lastInsertId();
            if (preg_match('/^[1-9][0-9]*$/D',$id)!==1) throw new RuntimeException('Fixture identifier unavailable.');
            // Keep partial ownership evidence even if the reload fails.
            $this->owned[$table][$id]=['id'=>$id];
            $s=$this->pdo->prepare('SELECT * FROM `'.$table.'` WHERE id=:id'); $s->execute(['id'=>$id]);
            $row=$s->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) throw new RuntimeException('Fixture reload unavailable.');
            $this->owned[$table][$id]=$row;
            return $row;
        } catch (Throwable $e) {
            $this->uncertain=true;
            throw new RuntimeException('Fixture setup uncertain; preserve ownership evidence and stop.',0,$e);
        }
    }

    public function documentTypes(): void
    {
        AcceptanceExecutionGate::requireLegacy('database');
        foreach (array_keys(DocumentRequestCatalog::services()) as $name) {
            $s=$this->pdo->prepare('SELECT id,name,is_active FROM document_types WHERE name=:name'); $s->execute(['name'=>$name]);
            $row=$s->fetch(PDO::FETCH_ASSOC);
            if ($row!==false) {
                if ($row['name']!==$name || (int)$row['is_active']!==1) throw new RuntimeException('Existing canonical fixture type differs or is inactive; no rewrite permitted.');
                continue;
            }
            $this->insert('document_types','INSERT INTO document_types(name,description,is_active) VALUES (:name,:description,1)',
                ['name'=>$name,'description'=>'P1-04B synthetic workflow fixture']);
        }
    }

    public function official(): array
    {
        return $this->insert('barangay_officials',
            'INSERT INTO barangay_officials(full_name,position,is_active,appointment_eligible) VALUES (:name,:position,1,1)',
            ['name'=>'P1-04B Synthetic Official '.bin2hex(random_bytes(12)),'position'=>'Synthetic acceptance fixture']);
    }

    public function receipt(): array
    {
        $rows=[]; foreach ($this->owned as $table=>$items) $rows[$table]=array_values($items);
        $receipt=AcceptanceFixtureReceipt::create($this->context,$rows,[]);
        return $this->uncertain?AcceptanceFixtureReceipt::uncertain($receipt):$receipt;
    }

    /** Validate every owned row/reference before any deletion, then require independent observation. */
    public function cleanup(): void
    {
        if ($this->uncertain) throw new RuntimeException('Fixture outcome uncertain; retain receipt and stop.');
        if ($this->owned===[]) return;
        AcceptanceExecutionGate::requireLegacy('database');
        if ($this->pdo->inTransaction()) throw new RuntimeException('Fixture cleanup requires its own transaction.');
        try {
            if (!$this->pdo->beginTransaction()) throw new RuntimeException('Fixture cleanup begin unacknowledged.');
            foreach ($this->owned as $table=>$items) foreach ($items as $id=>$expected) {
                $s=$this->pdo->prepare('SELECT * FROM `'.$table.'` WHERE id=:id FOR UPDATE'); $s->execute(['id'=>$id]);
                $actual=$s->fetch(PDO::FETCH_ASSOC);
                if (!is_array($actual)) throw new RuntimeException('Owned fixture disappeared.');
                ksort($actual,SORT_STRING); ksort($expected,SORT_STRING);
                if (hash('sha256',serialize($actual))!==hash('sha256',serialize($expected))) throw new RuntimeException('Owned fixture changed.');
                $reference=$table==='document_types'
                    ? ['SELECT id FROM document_requests WHERE document_type=:value LIMIT 1 FOR UPDATE',$expected['name']]
                    : ['SELECT id FROM appointments WHERE official_id=:value LIMIT 1 FOR UPDATE',$id];
                $s=$this->pdo->prepare($reference[0]); $s->execute(['value'=>$reference[1]]);
                if ($s->fetchColumn()!==false) throw new RuntimeException('Owned directory fixture still has request references.');
            }
            AcceptanceExecutionGate::verifyCleanup($this->receipt());
            AcceptanceExecutionGate::requireLegacy('database');
            foreach ($this->owned as $table=>$items) foreach ($items as $id=>$expected) {
                $s=$this->pdo->prepare('DELETE FROM `'.$table.'` WHERE id=:id');
                if (!$s->execute(['id'=>$id]) || $s->rowCount()!==1) throw new RuntimeException('Owned fixture deletion unacknowledged.');
            }
            AcceptanceExecutionGate::requireLegacy('database');
            if (!$this->pdo->commit() || $this->pdo->inTransaction()) throw new RuntimeException('Fixture cleanup commit unacknowledged.');
            $this->owned=[];
        } catch (Throwable $e) {
            $this->uncertain=true;
            if ($this->pdo->inTransaction()) {
                try { $this->pdo->rollBack(); } catch (Throwable) { /* Preserve uncertainty. */ }
            }
            throw new RuntimeException('Fixture cleanup uncertain; retain receipt and reconcile independently.',0,$e);
        }
    }
}
