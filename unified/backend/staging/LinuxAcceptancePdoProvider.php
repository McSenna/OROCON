<?php
declare(strict_types=1);
require_once __DIR__.'/LinuxAcceptanceProfile.php';

/** Proposed target and observation contracts, with no native connector/cache. */
final class LinuxAcceptancePdoProvider
{
    public static function specification(array $config): array
    {
        $config=LinuxAcceptanceProfile::validate($config);
        return ['dsn'=>'mysql:host='.$config['db_host'].';port='.$config['db_port'].';dbname='.$config['db_name'].';charset=utf8mb4',
            'user'=>$config['db_user'],'options'=>[
                PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_PERSISTENT=>false,
            ]];
    }

    public static function assertIdentity(array $config,array $identity,array $grants): void
    {
        LinuxAcceptanceProfile::validate($config);
        LinuxAcceptanceProfile::keys($identity,['host','port','database','datadir','account']);
        if ($identity['host']!==$config['db_host'] || !in_array($identity['port'],[$config['db_port'],(int)$config['db_port']],true)
            || $identity['database']!==$config['db_name'] || $identity['account']!==$config['db_account']
            || !in_array($identity['datadir'],[$config['expected_datadir'],$config['expected_datadir'].'/'],true)
            || $grants===[] || !array_is_list($grants)) self::refuse();
        $permissions=[];
        $account='`'.$config['db_user'].'`@`localhost`';
        foreach ($grants as $grant) {
            if (!is_string($grant) || str_contains($grant,'WITH GRANT OPTION') || str_contains($grant,'PROXY')) self::refuse();
            if ($grant==='GRANT USAGE ON *.* TO '.$account) continue;
            if (preg_match('/\AGRANT (?:SELECT|INSERT|UPDATE|DELETE)(?:, (?:SELECT|INSERT|UPDATE|DELETE))* ON `oroconnect_acceptance_linux`\.\* TO '.preg_quote($account,'/').'\z/D',$grant)!==1) self::refuse();
            $clause=substr($grant,strlen('GRANT '),strpos($grant,' ON ')-strlen('GRANT '));
            foreach (explode(', ',$clause) as $permission) { $permissions[$permission]=true; }
        }
        if (array_diff(['SELECT','INSERT','UPDATE','DELETE'],array_keys($permissions))!==[]) self::refuse();
    }

    public static function connect(#[SensitiveParameter] array $claims=[]): never { self::refuse(); }
    public static function install(PDO $unverified): never { self::refuse(); }
    public static function getDatabase(): PDO { self::refuse(); }
    private static function refuse(): never { throw new RuntimeException('Linux acceptance database runtime unavailable.'); }
}
