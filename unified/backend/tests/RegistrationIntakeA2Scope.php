<?php
declare(strict_types=1);

/** Explicit disposable-lab gate; never imports normal application credentials. */
final class RegistrationIntakeA2Scope
{
    public const DATABASES = ['oroconnect_module01a_a2_test','oroconnect_module01a_a2_partial'];
    public const PORT = 33929;
    public static function connect(string $configPath,string $database=self::DATABASES[0]): PDO
    {
        if (PHP_SAPI!=='cli' || !in_array($database,self::DATABASES,true)) throw new RuntimeException('A2_LAB_REQUIRED');
        $path=realpath($configPath);
        $root=realpath(__DIR__.'/../../.codex-tmp/module01a-a2-20261129-r1');
        if (!$path || !$root || dirname($path)!==$root || is_link($configPath)) throw new RuntimeException('A2_LAB_CONFIG_REFUSED');
        $c=json_decode((string)file_get_contents($path),true,16,JSON_THROW_ON_ERROR);
        if (($c['host']??null)!=='127.0.0.1' || ($c['port']??null)!==self::PORT || ($c['user']??null)!=='oro_a2_test'
            || !is_string($c['password']??null) || strlen($c['password'])<32 || ($c['datadir']??null)!==str_replace('\\','/',$root).'/data/') throw new RuntimeException('A2_LAB_CONFIG_REFUSED');
        $pdo=new PDO('mysql:host=127.0.0.1;port='.self::PORT.';dbname='.$database.';charset=utf8mb4',$c['user'],$c['password'],
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
        self::verify($pdo);
        return $pdo;
    }
    public static function verify(PDO $pdo): array
    {
        $row=$pdo->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS datadir,@@hostname AS hostname,VERSION() AS version,CURRENT_USER() AS account,@@foreign_key_checks AS fk,@@check_constraint_checks AS ck,@@sql_mode AS mode')->fetch(PDO::FETCH_ASSOC);
        $expected=strtolower(str_replace('\\','/',(string)realpath(__DIR__.'/../../.codex-tmp/module01a-a2-20261129-r1')).'/data/');
        if (!in_array($row['db'],self::DATABASES,true) || (int)$row['port']!==self::PORT
            || strtolower(str_replace('\\','/',$row['datadir']))!==$expected
            || strcasecmp($row['hostname'],gethostname())!==0 || !str_contains($row['version'],'MariaDB')
            || version_compare($row['version'],'10.4','<') || $row['account']!=='oro_a2_test@127.0.0.1'
            || (int)$row['fk']!==1 || (int)$row['ck']!==1 || !str_contains($row['mode'],'STRICT_ALL_TABLES')) throw new RuntimeException('A2_LAB_IDENTITY_REFUSED');
        return $row;
    }
}
