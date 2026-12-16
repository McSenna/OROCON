<?php
declare(strict_types=1);
require_once __DIR__.'/ResidentMatchingService.php';
require_once __DIR__.'/OfficialMasterlistImportService.php';
require_once __DIR__.'/RegistrationTransaction.php';

/** Shared advisory-lock identities used by registration and resident creation. */
final class RegistrationMasterlistLock
{
    public const WAIT_SECONDS=5;

    public static function nameLock(string $database,array $row): string
    {
        return 'oc_resident_create_'.substr(hash('sha256',$database."\0".json_encode(self::fourNames($row),JSON_THROW_ON_ERROR)),0,44);
    }

    /** Comparison keys shared with registration and administrative duplicate checks. */
    public static function fourNames(array $row): array
    {
        // Invalid legacy rows stay distinct; request validation rejects invalid
        // new names before any lock or insert. Do not rewrite existing records.
        return ResidentMatchingService::comparisonNames($row) ?? [$row['last_name']??null,$row['first_name']??null,
            $row['middle_name']??'',$row['suffix']??''];
    }

    /** Import mutex first, then the exact namesake mutex. */
    public static function registrationLocks(string $database,array $row): array
    {
        return [OfficialMasterlistImportService::IMPORT_LOCK_NAME,self::nameLock($database,$row)];
    }

    /** @return list<string> Names acquired on this PDO connection. */
    public static function acquire(PDO $pdo,string $database,array $row): array
    {
        RegistrationTransaction::enter($pdo);
        $acquired=[];
        try {
            foreach(self::registrationLocks($database,$row) as $name) {
                $stmt=$pdo->prepare('SELECT GET_LOCK(:name,:wait)');
                if(!$stmt || !$stmt->execute([':name'=>$name,':wait'=>self::WAIT_SECONDS]) || (string)$stmt->fetchColumn()!=='1') {
                    throw new RuntimeException('Registration matching is temporarily unavailable.');
                }
                $acquired[]=$name;
            }
            return $acquired;
        } catch(Throwable $e) {
            self::releaseNamed($pdo,$acquired);RegistrationTransaction::leave($pdo);
            throw $e;
        }
    }

    public static function release(PDO $pdo,array $names): bool
    {
        $ok=self::releaseNamed($pdo,$names);
        try{RegistrationTransaction::leave($pdo);}catch(Throwable){$ok=false;}
        return $ok;
    }
    private static function releaseNamed(PDO $pdo,array $names): bool
    {
        $ok=true;
        foreach(array_reverse($names) as $name) {
            try {
                $stmt=$pdo->prepare('SELECT RELEASE_LOCK(:name)');
                if(!$stmt || !$stmt->execute([':name'=>$name]) || (string)$stmt->fetchColumn()!=='1') $ok=false;
            } catch(Throwable $e) {$ok=false;}
        }
        return $ok;
    }

    public static function releaseBestEffort(PDO $pdo,array $names): void
    {
        if($names!==[] && !self::release($pdo,$names)) error_log('[registration] matching lock release unconfirmed.');
    }
}
