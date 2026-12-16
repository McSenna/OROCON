<?php
declare(strict_types=1);
final class DocumentServiceTransaction
{
    public static function run(PDO $db,Closure $work):array
    {
        $own=!$db->inTransaction();
        if($own){if(!$db->beginTransaction())throw new RuntimeException('Service transaction unavailable.');}
        elseif($db->exec('SAVEPOINT oc_service_policy')===false)throw new RuntimeException('Service savepoint unavailable.');
        try{$v=$work();
            if($own){if(!$db->commit())throw new RuntimeException('Service commit unconfirmed.');}
            elseif($db->exec('RELEASE SAVEPOINT oc_service_policy')===false)throw new RuntimeException('Service commit unconfirmed.');
            return $v;
        }catch(Throwable $e){
            if(!$db->inTransaction())throw new RuntimeException('Service outcome requires reconciliation.',0,$e);
            if($own){if(!$db->rollBack())throw new RuntimeException('Service rollback unconfirmed.',0,$e);}
            elseif($db->exec('ROLLBACK TO SAVEPOINT oc_service_policy')===false||$db->exec('RELEASE SAVEPOINT oc_service_policy')===false)throw new RuntimeException('Service rollback unconfirmed.',0,$e);
            throw $e;
        }
    }
}
