<?php
declare(strict_types=1);

/** Shared credential epoch; the legacy enabled() predicate remains test-target scoped. */
final class CredentialVersion
{
    public const MAX='18446744073709551615';
    /** @var WeakMap<PDO,bool>|null */
    private static ?WeakMap $schemaCache=null;

    public static function enabled(PDO $pdo): bool
    {
        $row=$pdo->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !isset($row['db'],$row['port'],$row['datadir'])) throw new RuntimeException('Authentication target unavailable.');
        return $row['db']==='oroconnect_func_test' && (int)$row['port']===3307
            && strtolower(str_replace('\\','/',$row['datadir']))==='c:/users/user/documents/oroconnect_recovery_isolated_3307/data/';
    }

    /** General schema capability used only after the reviewed migration exists. */
    public static function available(PDO $pdo): bool
    {
        self::$schemaCache ??= new WeakMap();
        if (isset(self::$schemaCache[$pdo])) return self::$schemaCache[$pdo];
        $statement=$pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users' AND column_name='auth_version'");
        if (!$statement || !$statement->execute()) throw new RuntimeException('Credential version schema unavailable.');
        $count=$statement->fetchColumn();
        if (!is_numeric($count)) throw new RuntimeException('Credential version schema unavailable.');
        return self::$schemaCache[$pdo]=(int)$count===1;
    }

    /** Canonical decimal strings avoid precision loss across unsigned BIGINT. */
    public static function normalize(mixed $value): ?string
    {
        if (is_int($value) && $value>=0) $value=(string)$value;
        if (!is_string($value) || !preg_match('/^(?:0|[1-9][0-9]{0,19})$/D',$value)) return null;
        if (strlen($value)===20 && strcmp($value,self::MAX)>0) return null;
        return $value;
    }

    public static function equal(mixed $proved,mixed $live): bool
    {
        $proved=self::normalize($proved);$live=self::normalize($live);
        return $proved!==null && $live!==null && hash_equals($proved,$live);
    }

    public static function projection(PDO $pdo): string {return self::available($pdo)?',auth_version':'';}

    /** This validates an existing proof; it never assigns the live version. */
    public static function current(PDO $pdo,int $user,mixed $proved): bool
    {
        if (!self::available($pdo)) return true;
        if (self::normalize($proved)===null) return false;
        $s=$pdo->prepare('SELECT auth_version FROM users WHERE id=?');
        if (!$s || !$s->execute([$user])) throw new RuntimeException('Credential version unavailable.');
        $row=$s->fetch(PDO::FETCH_ASSOC);
        return $row && self::equal($proved,$row['auth_version']);
    }
}
