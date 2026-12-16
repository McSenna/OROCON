<?php
declare(strict_types=1);
require_once __DIR__.'/AcceptanceExecutionGate.php';
require_once __DIR__.'/FixtureDatabaseState.php';

/** Pure receipt format and comparison. Never queries, deletes or writes files. */
final class AcceptanceFixtureReceipt
{
    private static function context(array $context): void
    {
        $keys=['run_id','approval_sha256','target_sha256','fixture_manifest_sha256'];
        if (array_diff($keys,array_keys($context))!==[] || array_diff(array_keys($context),$keys)!==[]) {
            throw new RuntimeException('Fixture receipt context refused.');
        }
        foreach ($context as $value) if (!AcceptanceExecutionGate::hashValue($value)) {
            throw new RuntimeException('Fixture receipt binding missing.');
        }
    }

    public static function create(array $context,array $tables,array $files): array
    {
        self::context($context); $rows=[]; $ownedFiles=[]; $fileAliases=[];
        foreach ($tables as $table=>$items) {
            if (!is_string($table) || preg_match('/\A[a-zA-Z0-9_]+\z/D',$table)!==1 || !is_array($items)) {
                throw new RuntimeException('Fixture receipt table refused.');
            }
            $rows[$table]=[];
            foreach ($items as $row) {
                if (!is_array($row)) throw new RuntimeException('Fixture receipt row refused.');
                $key=FixtureDatabaseState::rowKey($row['id']??null);
                if (isset($rows[$table][$key])) throw new RuntimeException('Duplicate fixture receipt key.');
                ksort($row,SORT_STRING);
                $rows[$table][$key]=['id'=>(string)$row['id'],'sha256'=>hash('sha256',serialize($row))];
            }
            ksort($rows[$table],SORT_STRING);
        }
        ksort($rows,SORT_STRING);
        foreach ($files as $path=>$hash) {
            if (!is_string($path) || preg_match('#\A(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*\z#D',$path)!==1
                || !AcceptanceExecutionGate::hashValue($hash) || isset($fileAliases[strtolower($path)])) throw new RuntimeException('Fixture file receipt refused.');
            $fileAliases[strtolower($path)]=true;
            $ownedFiles[$path]=$hash;
        }
        ksort($ownedFiles,SORT_STRING);
        return ['version'=>1,'state'=>'owned','context'=>$context,'rows'=>$rows,'files'=>$ownedFiles];
    }

    public static function uncertain(array $receipt): array
    {
        $receipt['state']='uncertain'; return $receipt;
    }

    public static function validateReceipt(array $receipt): void
    {
        $keys=['version','state','context','rows','files'];
        if (array_diff($keys,array_keys($receipt))!==[] || array_diff(array_keys($receipt),$keys)!==[]
            || $receipt['version']!==1 || $receipt['state']!=='owned' || !is_array($receipt['context'])
            || !is_array($receipt['rows']) || !is_array($receipt['files'])) throw new RuntimeException('Fixture receipt shape refused.');
        self::context($receipt['context']);
        foreach ($receipt['rows'] as $table=>$rows) {
            if (!is_string($table) || preg_match('/\A[a-zA-Z0-9_]+\z/D',$table)!==1 || !is_array($rows)) throw new RuntimeException('Fixture table receipt refused.');
            foreach ($rows as $key=>$entry) {
                if (!is_array($entry) || array_keys($entry)!==['id','sha256'] || !is_string($entry['id'])
                    || (string)$key!==FixtureDatabaseState::rowKey($entry['id']) || !AcceptanceExecutionGate::hashValue($entry['sha256'])) {
                    throw new RuntimeException('Fixture key receipt refused.');
                }
            }
        }
        $fileAliases=[];
        foreach ($receipt['files'] as $path=>$hash) {
            if (!is_string($path) || preg_match('#\A(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*\z#D',$path)!==1
                || !AcceptanceExecutionGate::hashValue($hash) || isset($fileAliases[strtolower($path)])) throw new RuntimeException('Fixture file receipt refused.');
            $fileAliases[strtolower($path)]=true;
        }
    }

    /** No cleanup permission without an exact independent observation and closure proofs. */
    public static function verify(array $receipt,array $context,array $observed,array $observation): void
    {
        self::context($context);
        self::validateReceipt($receipt); self::validateReceipt($observed);
        $required=['backlinks','baseline','files','children_quiesced'];
        if (($receipt['version']??null)!==1 || ($receipt['state']??null)!=='owned'
            || ($observed['state']??null)!=='owned' || AcceptanceExecutionGate::digest($receipt['context'])!==AcceptanceExecutionGate::digest($context)
            || AcceptanceExecutionGate::digest($receipt)!==AcceptanceExecutionGate::digest($observed)
            || ($observation['run_id']??null)!==$context['run_id']
            || ($observation['receipt_sha256']??null)!==AcceptanceExecutionGate::digest($receipt)
            || !is_array($observation['proofs']??null)
            || array_diff($required,array_keys($observation['proofs']))!==[]
            || array_diff(array_keys($observation['proofs']),$required)!==[]) {
            throw new RuntimeException('Fixture cleanup unverified; preserve receipt and stop.');
        }
        foreach ($observation['proofs'] as $proof) if (!AcceptanceExecutionGate::hashValue($proof)) {
            throw new RuntimeException('Independent fixture ownership proof missing.');
        }
    }
}
