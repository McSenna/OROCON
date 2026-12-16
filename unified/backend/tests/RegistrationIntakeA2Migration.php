<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeA2Scope.php';

/** Lab-only DDL rehearsal. Production application contains no migration runner. */
final class RegistrationIntakeA2Migration
{
    public static function statements(): array
    {
        $body=(string)file_get_contents(__DIR__.'/../migrations/20261129_registration_intake_a2.sql');
        return array_map('trim',array_slice(explode('-- @statement',$body),1));
    }
    public static function apply(PDO $pdo,?array $reviewedPartial=null): array
    {
        RegistrationIntakeA2Scope::verify($pdo);
        if ($pdo->inTransaction()) throw new RuntimeException('A2_DDL_TRANSACTION_REFUSED');
        $statements=self::statements();$present=self::present($pdo);
        $expected=[];
        foreach($statements as $statement){preg_match('/^CREATE (?:TABLE|TRIGGER) (\w+)/',$statement,$object);$expected[]=$object[1];}
        if(array_diff($present,$expected)!==[])throw new RuntimeException('A2_SCHEMA_DRIFT');
        if (count($present)!==0 && count($present)!==count($statements)) {
            $receipt=self::fingerprint($pdo);
            if ($reviewedPartial!==$receipt) throw new RuntimeException('A2_PARTIAL_SCHEMA_REVIEW_REQUIRED');
        }
        foreach ($statements as $sql) {
            preg_match('/^CREATE (TABLE|TRIGGER) (\w+)/',$sql,$m);
            if (!$m || !str_starts_with($m[2],'registration_intake') && !str_starts_with($m[2],'ri_')) throw new RuntimeException('A2_DDL_SCOPE_REFUSED');
            if (in_array($m[2],$present,true)) { self::verifyObject($pdo,$sql);continue; }
            $pdo->exec($sql);
            self::verifyObject($pdo,$sql);
        }
        return self::fingerprint($pdo);
    }
    public static function fingerprint(PDO $pdo): array
    {
        RegistrationIntakeA2Scope::verify($pdo);$objects=[];
        foreach (self::statements() as $sql) {
            preg_match('/^CREATE (TABLE|TRIGGER) (\w+)/',$sql,$m);
            if (in_array($m[2],self::present($pdo),true)) {
                $row=$pdo->query('SHOW CREATE '.$m[1].' `'.$m[2].'`')->fetch(PDO::FETCH_ASSOC);
                $ddl=$row[$m[1]==='TABLE'?'Create Table':'SQL Original Statement'];
                $ddl=preg_replace('/ AUTO_INCREMENT=\d+/','',$ddl);
                $objects[$m[2]]=hash('sha256',$ddl);
            }
        }
        return ['migration_sha256'=>hash_file('sha256',__DIR__.'/../migrations/20261129_registration_intake_a2.sql'),'objects'=>$objects];
    }
    private static function present(PDO $pdo): array
    {
        $tables=$pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE 'registration_intake%' UNION SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME LIKE 'ri_%'")->fetchAll(PDO::FETCH_COLUMN);
        return $tables;
    }
    private static function normalized(string $sql): string
    {
        return (string)preg_replace('/[\s`]+/','',$sql);
    }
    public static function verifyObject(PDO $pdo,string $sql): void
    {
        preg_match('/^CREATE (TABLE|TRIGGER) (\w+)/',$sql,$m);$name=$m[2];
        if ($m[1]==='TRIGGER') {
            $s=$pdo->prepare('SELECT ACTION_STATEMENT,EVENT_MANIPULATION,EVENT_OBJECT_TABLE,ACTION_TIMING FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME=?');$s->execute([$name]);$row=$s->fetch(PDO::FETCH_ASSOC);
            preg_match('/CREATE TRIGGER \w+ (\w+) (\w+) ON (\w+) FOR EACH ROW\s+(.+);$/s',$sql,$parts);
            if (!$row || $row['ACTION_TIMING']!==$parts[1] || $row['EVENT_MANIPULATION']!==$parts[2] || $row['EVENT_OBJECT_TABLE']!==$parts[3]
                || self::normalized($row['ACTION_STATEMENT'])!==self::normalized($parts[4])) throw new RuntimeException('A2_SCHEMA_DRIFT');
            return;
        }
        $s=$pdo->prepare('SELECT ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$s->execute([$name]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['ENGINE']!=='InnoDB' || $row['TABLE_COLLATION']!=='utf8mb4_unicode_ci') throw new RuntimeException('A2_SCHEMA_DRIFT');
        // Let this exact MariaDB version canonicalize the expected CHECK AST,
        // display widths and defaults. The probe is TEMPORARY, contains no data,
        // has no FK and is never a fifth persistent application table.
        $probe=preg_replace('/^CREATE TABLE \w+/', 'CREATE TEMPORARY TABLE a2_schema_expected_probe', $sql);
        $probe=preg_replace('/^ CONSTRAINT \w+ FOREIGN KEY[^\n]+\n/m','',$probe);
        $pdo->exec($probe);
        try {
            $expected=$pdo->query('SHOW CREATE TABLE a2_schema_expected_probe')->fetch(PDO::FETCH_NUM)[1];
            $actual=$pdo->query('SHOW CREATE TABLE `'.$name.'`')->fetch(PDO::FETCH_NUM)[1];
            $clean=static function(string $ddl,string $table):string {
                $ddl=str_replace(['CREATE TEMPORARY TABLE','`'.$table.'`'],['CREATE TABLE','`EXPECTED`'],$ddl);
                $ddl=preg_replace('/^  CONSTRAINT `[^`]+` FOREIGN KEY[^\n]+\n/m','',$ddl);
                return (string)preg_replace('/ AUTO_INCREMENT=\d+/','',$ddl);
            };
            if($clean($actual,$name)!==$clean($expected,'a2_schema_expected_probe'))throw new RuntimeException('A2_SCHEMA_DRIFT');
        } finally { $pdo->exec('DROP TEMPORARY TABLE a2_schema_expected_probe'); }
        preg_match_all('/CONSTRAINT (\w+) FOREIGN KEY \(([^)]+)\) REFERENCES (\w+)\(([^)]+)\) ON DELETE RESTRICT ON UPDATE RESTRICT/',$sql,$fks,PREG_SET_ORDER);
        $s=$pdo->prepare('SELECT CONSTRAINT_NAME,REFERENCED_TABLE_NAME,DELETE_RULE,UPDATE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME=?');$s->execute([$name]);$actualFks=[];foreach($s as $fk)$actualFks[$fk['CONSTRAINT_NAME']]=$fk;
        if(count($fks)!==count($actualFks))throw new RuntimeException('A2_SCHEMA_DRIFT');
        foreach($fks as $fk)if(($actualFks[$fk[1]]['REFERENCED_TABLE_NAME']??null)!==$fk[3] || $actualFks[$fk[1]]['DELETE_RULE']!=='RESTRICT' || $actualFks[$fk[1]]['UPDATE_RULE']!=='RESTRICT')throw new RuntimeException('A2_SCHEMA_DRIFT');
        foreach($fks as $fk) {
            $s=$pdo->prepare('SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION) AS cols,GROUP_CONCAT(REFERENCED_COLUMN_NAME ORDER BY ORDINAL_POSITION) AS refs FROM information_schema.KEY_COLUMN_USAGE WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_NAME=?');$s->execute([$name,$fk[1]]);$a=$s->fetch(PDO::FETCH_ASSOC);
            if($a['cols']!==$fk[2] || $a['refs']!==$fk[4])throw new RuntimeException('A2_SCHEMA_DRIFT');
        }
    }
}
