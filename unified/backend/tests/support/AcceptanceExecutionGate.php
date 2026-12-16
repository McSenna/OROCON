<?php
declare(strict_types=1);

/**
 * Test-only contract. Importing this file has no side effects.
 * There is deliberately no environment/file loader, credential reader, connector
 * or trusted verifier here. Installation is closed pending a separately reviewed
 * external authority and runner implementation.
 */
final class AcceptanceExecutionGate
{
    private static ?array $approval=null;
    private static ?array $evidence=null;
    private static ?Closure $cleanupObserver=null;

    public static function target(string $lane): array
    {
        return match ($lane) {
            'legacy-functional-v1'=>[
                'host'=>'127.0.0.1','port'=>'3307','database'=>'oroconnect_func_test','user'=>'oroconnect_func',
                'datadir'=>'C:/Users/USER/Documents/oroconnect_recovery_isolated_3307/data/',
                'transport'=>'cgi','runtime_sapi'=>'cgi-fcgi',
            ],
            'staging-http-v1'=>[
                'host'=>'127.0.0.1','port'=>'3317','database'=>'oroconnect_acceptance_local','user'=>'oroconnect_acceptance_app',
                'datadir'=>'C:/xampp/oroconnect-staging/mariadb/data',
                'transport'=>'https','runtime_sapi'=>'apache2handler','origin'=>'https://oroconnect-staging.test:8443',
            ],
            default=>throw new RuntimeException('Acceptance lane refused.'),
        };
    }

    public static function proofNames(): array
    {
        return ['database_identity','schema_constraints','least_privilege','exclusive_synthetic',
            'storage_acl','delivery_egress','cleanup_recovery','source_integrity'];
    }

    public static function hashValue(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[a-f0-9]{64}\z/D',$value)===1;
    }

    private static function canonical(mixed $value): mixed
    {
        if (!is_array($value)) return $value;
        if (!array_is_list($value)) ksort($value,SORT_STRING);
        foreach ($value as $key=>$item) $value[$key]=self::canonical($item);
        return $value;
    }

    public static function digest(array $value): string
    {
        return hash('sha256',json_encode(self::canonical($value),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
    }

    /** Pure shape/allowlist validation; this does not establish approval authority. */
    public static function validate(array $approval,int $now): array
    {
        $keys=['version','execution_authorized','approval_reference','run_id','lane','target','not_before','expires_at',
            'schema_sha256','fixture_manifest_sha256','capabilities','tests'];
        if (array_diff($keys,array_keys($approval))!==[] || array_diff(array_keys($approval),$keys)!==[]
            || $approval['version']!==1 || $approval['execution_authorized']!==true
            || !is_string($approval['approval_reference'])
            || preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.:\/-]{2,159}\z/D',$approval['approval_reference'])!==1
            || !self::hashValue($approval['run_id']) || !self::hashValue($approval['schema_sha256'])
            || !self::hashValue($approval['fixture_manifest_sha256']) || !is_string($approval['lane'])
            || !is_array($approval['target']) || self::digest($approval['target'])!==self::digest(self::target($approval['lane']))
            || !is_int($approval['not_before']) || !is_int($approval['expires_at'])
            || $approval['not_before']>$now || $approval['expires_at']<=$now
            || $approval['expires_at']-$approval['not_before']>3600
            || !is_array($approval['capabilities']) || !array_is_list($approval['capabilities']) || $approval['capabilities']===[]
            || !is_array($approval['tests']) || $approval['tests']===[]) {
            throw new RuntimeException('Acceptance execution approval refused.');
        }
        $allowed=$approval['lane']==='legacy-functional-v1'?['database','cgi']:['http'];
        $seen=[];
        foreach ($approval['capabilities'] as $capability) {
            if (!is_string($capability) || !in_array($capability,$allowed,true) || isset($seen[$capability])) {
                throw new RuntimeException('Acceptance capability refused.');
            }
            $seen[$capability]=true;
        }
        foreach ($approval['tests'] as $file=>$hash) {
            if (!is_string($file) || preg_match('/\A[A-Za-z][A-Za-z0-9]*Test\.php\z/D',$file)!==1 || !self::hashValue($hash)) {
                throw new RuntimeException('Acceptance source manifest refused.');
            }
        }
        return $approval;
    }

    /** References must come from the trusted verifier, not test-supplied booleans. */
    public static function validateEvidence(array $approval,array $evidence,int $now): void
    {
        self::validate($approval,$now);
        if (array_diff(array_keys($evidence),['run_id','approval_sha256','verified_at','expires_at','proofs'])!==[]
            || ($evidence['run_id']??null)!==$approval['run_id']
            || ($evidence['approval_sha256']??null)!==self::digest($approval)
            || !is_int($evidence['verified_at']??null) || $evidence['verified_at']<$approval['not_before']
            || $evidence['verified_at']>$now || ($evidence['expires_at']??null)!==$approval['expires_at']
            || !is_array($evidence['proofs']??null)
            || array_diff(self::proofNames(),array_keys($evidence['proofs']))!==[]
            || array_diff(array_keys($evidence['proofs']),self::proofNames())!==[]) {
            throw new RuntimeException('Acceptance isolation evidence refused.');
        }
        foreach ($evidence['proofs'] as $proof) if (!self::hashValue($proof)) {
            throw new RuntimeException('Acceptance isolation proof missing.');
        }
    }

    /**
     * Retired callback boundary. No external authority/ACL boundary is provisioned.
     * Never invoke supplied callables or install a capability from test-process data.
     */
    public static function install(array $approval,callable $verify,callable $observeCleanup): void
    {
        throw new RuntimeException('Trusted execution authority is not provisioned; installation refused.');
    }

    /** Pure check; never interrogate an unrecognized cached PDO. */
    public static function assertCachedConnection(array $statics,?PDO $verified): void
    {
        if (!array_key_exists('pdo',$statics) || ($statics['pdo']!==null && $statics['pdo']!==$verified)) {
            throw new RuntimeException('Pre-existing or unknown shared database connection refused.');
        }
    }

    /** Exact reviewed content manifest, not a mutable branch name or caller boolean. */
    public static function assertSourceIntegrity(array $approved,array $observed,string $revision): void
    {
        if ($approved===[] || !self::hashValue($revision)) throw new RuntimeException('Source revision unavailable.');
        $aliases=[];
        foreach ($approved as $path=>$hash) {
            if (!is_string($path) || str_contains($path,'..') || str_contains($path,'//') || str_contains($path,'/./')
                || preg_match('#\Abackend/(?:(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_.-]+\.(?:php|sql)|composer\.(?:json|lock))\z#D',$path)!==1
                || !self::hashValue($hash) || isset($aliases[strtolower($path)])) throw new RuntimeException('Source manifest refused.');
            $aliases[strtolower($path)]=true;
        }
        if (!hash_equals($revision,self::digest($approved)) || self::digest($approved)!==self::digest($observed)) {
            throw new RuntimeException('Source integrity mismatch.');
        }
    }

    public static function requireLegacy(string $capability): array
    {
        if (PHP_SAPI!=='cli' || (getenv('OROCONNECT_STAGING_PROFILE')!==false && getenv('OROCONNECT_STAGING_PROFILE')!=='')
            || getenv('OROCONNECT_ENV')==='staging' || defined('OROCONNECT_STAGING_ACTIVE')) {
            throw new RuntimeException('Legacy harness cannot execute in staging.');
        }
        return self::requireCapability('legacy-functional-v1',$capability);
    }

    public static function requireCapability(string $lane,string $capability): array
    {
        if (self::$approval===null || self::$evidence===null) throw new RuntimeException('Explicit verified acceptance execution approval required.');
        $approval=self::validate(self::$approval,time());
        self::validateEvidence($approval,self::$evidence,time());
        if ($approval['lane']!==$lane || !in_array($capability,$approval['capabilities'],true)) {
            throw new RuntimeException('Acceptance execution capability unavailable.');
        }
        $script=realpath((string)($_SERVER['SCRIPT_FILENAME']??''));
        $file=$script===false?'':basename($script);
        $expected=realpath(__DIR__.'/../'.$file);
        if ($script===false || $expected===false || $script!==$expected || is_link($script)
            || !isset($approval['tests'][$file]) || !hash_equals($approval['tests'][$file],(string)hash_file('sha256',$script))) {
            throw new RuntimeException('Unapproved acceptance test source.');
        }
        return $approval;
    }

    public static function verifyCleanup(array $receipt): void
    {
        $approval=self::requireLegacy('database');
        if (self::$cleanupObserver===null) throw new RuntimeException('Independent cleanup observer unavailable.');
        $observation=(self::$cleanupObserver)($receipt,$approval);
        self::requireLegacy('database'); // Observer work must not outlive the approval.
        if (!is_array($observation) || !is_array($observation['receipt']??null) || !is_array($observation['observation']??null)) {
            throw new RuntimeException('Independent cleanup observation refused.');
        }
        require_once __DIR__.'/AcceptanceFixtureReceipt.php';
        AcceptanceFixtureReceipt::verify($receipt,[
            'run_id'=>$approval['run_id'],'approval_sha256'=>self::digest($approval),
            'target_sha256'=>self::digest($approval['target']),'fixture_manifest_sha256'=>$approval['fixture_manifest_sha256'],
        ],$observation['receipt'],$observation['observation']);
    }
}
