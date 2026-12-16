<?php
declare(strict_types=1);
final class RegistrationIntakeCScope
{
    public static function root():string
    {
        $name=getenv('OROCONNECT_C_TEST_LAB')?:'lab';
        if(!in_array($name,['lab','lab-final','lab-validation'],true))throw new RuntimeException('C_FIXED_LAB_REQUIRED');
        $r=realpath(__DIR__.'/../../.codex-tmp/module01a-c-20261129-r1/'.$name);
        if(!$r || is_link($r) || !in_array(PHP_SAPI,['cli','cli-server'],true))throw new RuntimeException('C_LAB_REQUIRED');
        return $r;
    }
    public static function config():array
    {
        $p=self::root().'/connection.json';if(is_link($p))throw new RuntimeException('C_CONFIG_REFUSED');
        $c=json_decode(file_get_contents($p),true,16,JSON_THROW_ON_ERROR);
        if($c['host']!=='127.0.0.1' || $c['port']!==33932 || $c['user']!=='oro_c_test' || strlen($c['password'])!==64
            || $c['datadir']!==str_replace('\\','/',self::root()).'/data/')throw new RuntimeException('C_CONFIG_REFUSED');
        return $c;
    }
    public static function connect(string $class=PDO::class):PDO
    {
        if(!in_array($class,[PDO::class,'CUncertainPDO'],true))throw new RuntimeException('C_PDO_REFUSED');
        $c=self::config();$p=new $class('mysql:host=127.0.0.1;port=33932;dbname=oroconnect_module01a_c_test;charset=utf8mb4',$c['user'],$c['password'],
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
        self::verify($p);return $p;
    }
    public static function verify(PDO $db):void
    {
        $r=$db->query('SELECT DATABASE() AS db,@@port AS port,@@datadir AS dir,@@hostname AS host,CURRENT_USER() AS account,VERSION() AS version,@@foreign_key_checks AS fk,@@check_constraint_checks AS ck,@@sql_mode AS mode')->fetch(PDO::FETCH_ASSOC);
        if($r['db']!=='oroconnect_module01a_c_test' || (int)$r['port']!==33932 || $r['account']!=='oro_c_test@127.0.0.1'
            || strtolower(str_replace('\\','/',$r['dir']))!==strtolower(str_replace('\\','/',self::root()).'/data/')
            || strcasecmp($r['host'],gethostname())!==0 || !str_contains($r['version'],'MariaDB') || version_compare($r['version'],'10.4','<')
            || (int)$r['fk']!==1 || (int)$r['ck']!==1 || !str_contains($r['mode'],'STRICT_ALL_TABLES'))throw new RuntimeException('C_DB_IDENTITY_REFUSED');
    }
}
