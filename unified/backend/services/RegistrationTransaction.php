<?php
declare(strict_types=1);
/** DB-scoped mutex acquired BEFORE row transactions/masterlist mutexes. Existing
 * stores retain row locks. Contention fails closed; no automatic retry. PHP owns
 * reentrancy, avoiding repeated GET_LOCK calls. Persistent PDO is not admitted. */
final class RegistrationTransaction
{
    private static ?WeakMap $owned=null;
    public static function enter(PDO $db):void
    {
        self::$owned??=new WeakMap();
        if(isset(self::$owned[$db])){if(self::$owned[$db]->depth<1)throw new RuntimeException('REGISTRATION_TRANSACTION_OUTCOME_UNCERTAIN');self::$owned[$db]->depth++;return;}
        if($db->inTransaction()||$db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'||$db->getAttribute(PDO::ATTR_PERSISTENT))throw new RuntimeException('REGISTRATION_LOCK_BEFORE_TRANSACTION_REQUIRED');
        $name=$db->query('SELECT DATABASE()')->fetchColumn();
        if(!is_string($name)||$name==='')throw new RuntimeException('REGISTRATION_DATABASE_REQUIRED');
        $lock='oc_registration_'.substr(hash('sha256',$name),0,44);
        $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);
        if((string)$q->fetchColumn()!=='1')throw new RuntimeException('REGISTRATION_BUSY_RECONCILE_BEFORE_RETRY');
        self::$owned[$db]=(object)['depth'=>1,'name'=>$lock];
    }
    public static function leave(PDO $db):void
    {
        if(!isset(self::$owned[$db]))throw new RuntimeException('REGISTRATION_LOCK_NOT_OWNED');
        $entry=self::$owned[$db];if($entry->depth<1)throw new RuntimeException('REGISTRATION_TRANSACTION_OUTCOME_UNCERTAIN');if(--$entry->depth>0)return;
        if($db->inTransaction())throw new RuntimeException('REGISTRATION_TRANSACTION_OUTCOME_UNCERTAIN');
        $q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$entry->name]);
        if((string)$q->fetchColumn()!=='1')throw new RuntimeException('REGISTRATION_LOCK_RELEASE_UNCERTAIN');
        unset(self::$owned[$db]);
    }
    public static function guard(PDO $db,callable $work):mixed
    {
        self::enter($db);
        try{$result=$work();}
        catch(Throwable $primary){
            try{self::leave($db);}catch(Throwable $cleanup){
                // Preserve the existing safe reconciliation contract. The
                // poisoned connection cannot acquire another registration lock.
                if(($primary instanceof RegistrationIntakePersistenceException&&$primary->reason==='RECONCILIATION_REQUIRED')
                    ||($primary instanceof RegistrationKycException&&$primary->reason==='KYC_STORAGE_UNCONFIRMED'))throw $primary;
                throw new RuntimeException('REGISTRATION_TRANSACTION_OUTCOME_UNCERTAIN',0,$primary);
            }
            throw $primary;
        }
        self::leave($db);return $result;
    }
    public static function uncertain(PDO $db):void
    {if(self::$owned!==null&&isset(self::$owned[$db]))self::$owned[$db]->depth=0;}
}
