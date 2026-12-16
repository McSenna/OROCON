<?php
declare(strict_types=1);

/** New B2 disposable scope; never reads application database configuration. */
final class RegistrationIntakeB2Scope
{
    public const PORT=33930;
    public const DATABASE='oroconnect_module01a_b2_test';
    public static function root(): string
    {
        $name=getenv('OROCONNECT_B2_TEST_LAB')?:'lab';
        if(!in_array($name,['lab','lab-final','lab-validation'],true))throw new RuntimeException('B2_LAB_REFUSED');
        $root=realpath(__DIR__.'/../../.codex-tmp/module01a-b2-20261129-r1/'.$name);
        if (!$root || is_link($root)) throw new RuntimeException('B2_LAB_REQUIRED');
        return $root;
    }
    public static function config(): array
    {
        if (!in_array(PHP_SAPI,['cli','cli-server'],true)) throw new RuntimeException('B2_LAB_REQUIRED');
        $path=self::root().'/connection.json';
        if(is_link($path))throw new RuntimeException('B2_LAB_REFUSED');
        $c=json_decode((string)file_get_contents($path),true,16,JSON_THROW_ON_ERROR);
        if (($c['host']??null)!=='127.0.0.1' || ($c['port']??null)!==self::PORT || ($c['user']??null)!=='oro_b2_test'
            || !is_string($c['password']??null) || strlen($c['password'])!==64
            || ($c['datadir']??null)!==str_replace('\\','/',self::root()).'/data/') throw new RuntimeException('B2_LAB_REFUSED');
        return $c;
    }
    public static function connect(): PDO
    {
        $c=self::config();
        $p=new PDO('mysql:host=127.0.0.1;port='.self::PORT.';dbname='.self::DATABASE.';charset=utf8mb4',$c['user'],$c['password'],
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
        self::verify($p);return $p;
    }
    public static function verify(PDO $p): void
    {
        $r=$p->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS datadir,@@hostname AS hostname,VERSION() AS version,CURRENT_USER() AS account,@@foreign_key_checks AS fk,@@check_constraint_checks AS ck,@@sql_mode AS mode')->fetch(PDO::FETCH_ASSOC);
        if($r['db']!==self::DATABASE || (int)$r['port']!==self::PORT
            || strtolower(str_replace('\\','/',$r['datadir']))!==strtolower(str_replace('\\','/',self::root()).'/data/')
            || strcasecmp($r['hostname'],gethostname())!==0 || !str_contains($r['version'],'MariaDB')
            || version_compare($r['version'],'10.4','<') || $r['account']!=='oro_b2_test@127.0.0.1'
            || (int)$r['fk']!==1 || (int)$r['ck']!==1 || !str_contains($r['mode'],'STRICT_ALL_TABLES')) throw new RuntimeException('B2_DATABASE_REFUSED');
    }
}
