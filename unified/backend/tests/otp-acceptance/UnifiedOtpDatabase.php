<?php
declare(strict_types=1);
require_once __DIR__.'/../../config/UnifiedDevelopment.php';

/** Test-only admission. No defaults, legacy connector or SMTP path. */
final class UnifiedOtpDatabase
{
    public static function scope(array $c,string $lab):void
    {
        if(!preg_match('/^[a-f0-9]{16}$/D',$lab)
            ||($c['environment']??null)!=='isolated-development'
            ||($c['production_enabled']??null)!==false
            ||($c['provider_dispatch_enabled']??null)!==false
            ||($c['mail_transport']??null)!=='fake'
            ||($c['db_host']??null)!=='127.0.0.1'
            ||($c['db_port']??null)!==33965
            ||($c['db_name']??null)!=='oroconnect_defense2_unified_'.$lab
            ||($c['db_user']??null)!=='oc_unified_'.substr($lab,0,8)
            ||basename(str_replace('\\','/', $c['private_root']??''))!=='oroconnect-unified-registration-'.$lab
            ||str_replace('\\','/', $c['private_datadir']??'')!==rtrim(str_replace('\\','/',$c['private_root']??''),'/').'/data'
            ||($c['synthetic_approval']['enabled']??null)!==false) {
            throw new RuntimeException('OTP_FRESH_SYNTHETIC_LAB_REQUIRED');
        }
    }
    public static function connect():PDO
    {
        // These explicit parent-harness grants are necessary, never sufficient.
        if(PHP_SAPI!=='cli'||getenv('OROCONNECT_OTP_NATIVE_TEST')!=='synthetic-only')
            throw new RuntimeException('OTP_NATIVE_TEST_NOT_ADMITTED');
        $lab=getenv('OROCONNECT_OTP_LAB_ID');$pin=getenv('OROCONNECT_UNIFIED_CONFIG_SHA256');
        $path=getenv('OROCONNECT_UNIFIED_CONFIG');
        if(!is_string($lab)||!is_string($pin)||!preg_match('/^[a-f0-9]{64}$/D',$pin)
            ||!is_string($path)||!is_file($path)||is_link($path)||filesize($path)>16384
            ||!hash_equals($pin,hash_file('sha256',$path)))throw new RuntimeException('OTP_PRIVATE_CONFIGURATION_PIN_REQUIRED');
        $c=UnifiedDevelopment::configuration();self::scope($c,$lab);
        $root=realpath($c['private_root']);
        if(realpath($path)!==$root.DIRECTORY_SEPARATOR.'configuration.json')throw new RuntimeException('OTP_PRIVATE_CONFIGURATION_LOCATION_REQUIRED');
        $receipt=$root.DIRECTORY_SEPARATOR.'ATTEMPT.json';
        if(!is_file($receipt)||is_link($receipt)||filesize($receipt)>8192)throw new RuntimeException('OTP_LAB_RECEIPT_REQUIRED');
        $a=json_decode(file_get_contents($receipt),true,12,JSON_THROW_ON_ERROR);
        if(($a['lab_id']??null)!==$lab||($a['status']??null)!=='RUNNING'
            ||realpath($a['private_lab']??'')!==$root||is_file($root.DIRECTORY_SEPARATOR.'RESULT.json'))
            throw new RuntimeException('OTP_LAB_GENERATION_NOT_RUNNING');
        // Existing verifier checks exact schema, port, datadir, current DB user,
        // foreign keys, CHECK constraints and STRICT_ALL_TABLES on EACH connection.
        $db=UnifiedDevelopment::database();UnifiedDevelopment::verifyDatabase($db,$c);
        $server=$db->query('SELECT @@hostname AS host,VERSION() AS version')->fetch(PDO::FETCH_ASSOC);
        if(strcasecmp($server['host']??'',gethostname())!==0||!str_contains($server['version']??'','MariaDB')
            ||version_compare($server['version'],'10.4','<'))throw new RuntimeException('OTP_LOCAL_SUPPORTED_MARIADB_REQUIRED');
        $unsafe=$db->query("SELECT
            (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' AND (engine IS NULL OR engine<>'InnoDB')) +
            (SELECT COUNT(*) FROM information_schema.key_column_usage WHERE (table_schema=DATABASE() AND referenced_table_schema IS NOT NULL AND referenced_table_schema<>DATABASE()) OR (referenced_table_schema=DATABASE() AND table_schema<>DATABASE()))")->fetchColumn();
        // Approved immutable/audit/activation-fence triggers installed by the
        // checksum-pinned fresh setup are retained, never dropped to pass tests.
        if($unsafe===false||(int)$unsafe!==0)throw new RuntimeException('OTP_ROLLBACK_OR_CROSS_SCHEMA_SAFETY_REFUSED');
        if((int)$db->query("SELECT COUNT(*) FROM users WHERE email NOT LIKE '%@fixture.invalid'")->fetchColumn()!==0)
            throw new RuntimeException('OTP_ONLY_FICTIONAL_ACCOUNTS_REQUIRED');
        return $db;
    }
}
