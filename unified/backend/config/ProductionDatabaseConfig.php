<?php
declare(strict_types=1);

/** Pure deployment contract. Inputs are supplied by the owning entry point. */
final class ProductionDatabaseConfig
{
    public const CONNECTION_ENV_KEYS=[
        'OROCONNECT_DB_HOST','OROCONNECT_DB_PORT','OROCONNECT_DB_NAME',
        'OROCONNECT_DB_USER','OROCONNECT_DB_PASSWORD',
    ];
    public const CONFLICT_ENV_KEYS=[
        'OROCONNECT_TEST_DB_HOST','OROCONNECT_TEST_DB_PORT','OROCONNECT_TEST_DB_NAME',
        'OROCONNECT_TEST_DB_USER','OROCONNECT_TEST_DB_PASS','OROCONNECT_TEST_SESSION_NAME',
        'OROCONNECT_TEST_UPLOAD_ROOT','OROCONNECT_E2E_MODE','OROCONNECT_ALLOW_PORT_3306',
        'OROCONNECT_STAGING_PROFILE','OROCONNECT_STAGING_ACTIVE','OROCONNECT_ACCEPTANCE_LOCAL',
        'OROCONNECT_LOCAL_APACHE_PROFILE','OROCONNECT_LOCAL_APACHE_ACTIVE',
        'OROCONNECT_FUNC_TEST_CONFIG','OROCONNECT_AUTO_APPROVAL_TEST_FLAG',
        'OROCONNECT_MAINTENANCE_ALLOW_WRITES','OROCONNECT_NOTIFICATION_ALLOW_DELIVERY',
    ];
    public const CONFLICT_CONSTANTS=[
        'OROCONNECT_STAGING_ACTIVE','OROCONNECT_LOCAL_APACHE_ACTIVE',
    ];

    /** @return array{dsn:string,username:string,password:string}|null */
    public static function resolve(array $environment,array $definedConstants=[]): ?array
    {
        $mode=$environment['OROCONNECT_ENV']??null;
        if (!is_string($mode) || !in_array(strtolower(trim($mode)),['production','prod'],true)) { return null; }
        foreach (self::CONFLICT_ENV_KEYS as $key) {
            $value=array_key_exists($key,$environment)?$environment[$key]:false;
            if ($value!==false && $value!=='') { self::refuse(); }
        }
        foreach (self::CONFLICT_CONSTANTS as $constant) {
            if (array_key_exists($constant,$definedConstants)) { self::refuse(); }
        }
        foreach (self::CONNECTION_ENV_KEYS as $key) {
            $value=$environment[$key]??null;
            if (!is_string($value) || trim($value)==='' || strlen($value)>4096 || preg_match('/[\x00-\x1f\x7f]/',$value)) { self::refuse(); }
        }
        $host=$environment['OROCONNECT_DB_HOST'];
        $port=$environment['OROCONNECT_DB_PORT'];
        $name=$environment['OROCONNECT_DB_NAME'];
        $user=$environment['OROCONNECT_DB_USER'];
        $password=$environment['OROCONNECT_DB_PASSWORD'];
        // Numeric loopback keeps the explicit TCP port meaningful on Unix.
        if (!in_array($host,['127.0.0.1','::1'],true)
            || preg_match('/\A[1-9][0-9]{0,4}\z/D',$port)!==1 || (int)$port>65535) { self::refuse(); }
        foreach ([$name,$user] as $identifier) {
            if (preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,63}\z/D',$identifier)!==1
                || in_array(strtolower($identifier),['root','admin','mysql','sys','information_schema','performance_schema','oroconnect','oroconnect_db','oroconnect_app','oroconnect_user'],true)
                || preg_match('/test|staging|acceptance|synthetic|demo|example|placeholder|replace|changeme|change_me|your_/i',$identifier)) { self::refuse(); }
        }
        if (in_array(strtolower($password),['password','secret','admin','root','test','changeme','change_me','replace_me','replace-me','your_password','your-password','example','placeholder'],true)
            || preg_match('/\A(?:password|secret|admin|root)[0-9!@#]*\z/iD',$password)
            || preg_match('/<|\$\{|\A(?:change|replace|your)[_-]/i',$password)
            || $password===$name || $password===$user) { self::refuse(); }
        return ['dsn'=>'mysql:host='.$host.';port='.$port.';dbname='.$name.';charset=utf8mb4','username'=>$user,'password'=>$password];
    }

    private static function refuse(): never
    {
        throw new RuntimeException('Production database configuration unavailable.');
    }
}
