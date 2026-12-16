<?php
declare(strict_types=1);
require_once __DIR__.'/DemoIdentityFixture.php';

/** Bounded owner-operated CLI gate, not an application runtime bootstrap.
 * No approval, credentials, defaults or environment-based authorization created.
 */
final class DemoIdentityOperatorGate
{
    public const SOURCES=[
        'backend/services/DemoIdentityFixture.php',
        'backend/services/DemoIdentityService.php',
        'backend/services/DemoIdentityReadService.php',
        'backend/services/DemoIdentityOperatorGate.php',
        'backend/migrations/20261122_dedicated_demo_identities.sql',
        'tools/synthetic-demo/dedicated-operator.php',
    ];
    public static function validate(array $c,string $action,int $now,array $actualHashes):array
    {
        if(!in_array($action,['preview','apply','verify','rollback'],true)||($c['action']??null)!==$action)throw new RuntimeException('Action not approved.');
        if(($c['kind']??null)!=='owner-reviewed-demo-identity-v3'||!is_int($c['not_before']??null)||!is_int($c['expires_at']??null)||$c['not_before']>$now||$c['expires_at']<=$now||$c['expires_at']-$c['not_before']>3600)throw new RuntimeException('Approval absent or expired.');
        $batch=$c['batch_id']??null;$anchor=$c['anchor_date']??null;
        if(!is_string($batch)||!is_string($anchor))throw new RuntimeException('Missing batch.');
        $p=DemoIdentityFixture::plan($batch,$anchor);
        foreach(['fixture_sha256','target_sha256','schema_sha256'] as $key)if(!is_string($c[$key]??null)||preg_match('/\A[a-f0-9]{64}\z/D',$c[$key])!==1)throw new RuntimeException('Missing receipt.');
        if(!hash_equals($p['fixture_sha256'],$c['fixture_sha256']))throw new RuntimeException('Fixture not approved.');
        if(!is_int($c['actor_user_id']??null)||$c['actor_user_id']<1||$c['actor_user_id']>2147483647||!is_string($c['database']??null)||!preg_match('/\A[a-zA-Z0-9_]{1,64}\z/D',$c['database']))throw new RuntimeException('Invalid approved database or administrator.');
        if(($c['socket']??null)!=='/run/mysqld/mysqld.sock'||($c['credential_file']??null)!=='/etc/oroconnect/demo-identity/credentials.json')throw new RuntimeException('Private local database only.');
        if(!is_string($c['reason']??null)||strlen($c['reason'])<20||strlen($c['reason'])>300)throw new RuntimeException('Explicit owner reason required.');
        $expected=$c['source_sha256']??null;
        if(!is_array($expected)||count($expected)!==count(self::SOURCES))throw new RuntimeException('Source receipt missing.');
        foreach(self::SOURCES as $s)if(!is_string($expected[$s]??null)||!isset($actualHashes[$s])||!hash_equals($actualHashes[$s],$expected[$s]))throw new RuntimeException('Reviewed source differs.');
        return $c;
    }
    public static function grants(array $grants,string $database):void
    {
        $required=[
            'users'=>['SELECT'],
            'admin_action_audit_logs'=>['INSERT'],
            'demo_identity_batches'=>['SELECT','INSERT','UPDATE'],
            'demo_identity_residents'=>['SELECT','INSERT','DELETE'],
            'demo_identity_accounts'=>['SELECT','INSERT','DELETE'],
            'demo_identity_operations'=>['SELECT','INSERT','DELETE'],
            'demo_identity_events'=>['SELECT','INSERT','DELETE'],
        ];
        $seen=[];
        foreach($grants as $grant){
            if(!is_string($grant)||stripos($grant,'WITH GRANT OPTION')!==false)throw new RuntimeException('Unreviewed grants.');
            if(preg_match('/\AGRANT USAGE ON \*\.\* TO /i',$grant))continue;
            if(!preg_match('/\AGRANT ([A-Z, ]+) ON `'.preg_quote($database,'/').'`\.`([a-z_]+)` TO /D',$grant,$m))throw new RuntimeException('Broad or inherited grant refused.');
            $allowed=$required[$m[2]]??[];
            $actual=explode(', ',$m[1]);if($allowed===[]||array_diff($actual,$allowed))throw new RuntimeException('Operational mutation grant refused.');
            $seen[$m[2]]=array_unique(array_merge($seen[$m[2]]??[],$actual));
        }
        foreach($required as $table=>$rights)if(array_diff($rights,$seen[$table]??[]))throw new RuntimeException('Required bounded grants unavailable.');
    }
    public static function privateJson(string $file):array
    {
        if(PHP_SAPI!=='cli'||PHP_OS_FAMILY!=='Linux'||!function_exists('posix_geteuid')||posix_geteuid()!==0)throw new RuntimeException('Independent privileged owner operator required.');
        if(!in_array($file,['/etc/oroconnect/demo-identity/approval.json','/etc/oroconnect/demo-identity/credentials.json'],true)||realpath($file)!==$file)throw new RuntimeException('Untrusted control path.');
        // Refuse aliases, non-root ownership and group/world writable ancestors.
        $part=$file;
        while($part!=='/'){
            $s=lstat($part);
            if(!$s||is_link($part)||$s['uid']!==0||($s['mode']&0022)!==0)throw new RuntimeException('Untrusted control ownership.');
            $part=dirname($part);
        }
        $s=lstat($file);
        if(!$s||!is_file($file)||$s['nlink']!==1||($s['mode']&0077)!==0||$s['size']>16384)throw new RuntimeException('Private control file required.');
        $data=file_get_contents($file);if($data===false)throw new RuntimeException('Control unavailable.');
        $c=json_decode($data,true,32,JSON_THROW_ON_ERROR);if(!is_array($c))throw new RuntimeException('Invalid control.');return $c;
    }
}
