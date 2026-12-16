<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/FunctionalDatabase.php';
require_once __DIR__ . '/../../synthetic/notifications/DeliveryLedger.php';
oc05FunctionalDatabase();
$request=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
final class LedgerFaultPdo extends PDO
{
    public string $fault=''; public int $commits=0;
    public ?string $repairMarker=null;
    public function commit(): bool
    {
        $this->commits++;
        if ($this->fault==='claim_before_commit' && $this->commits===1) exit(70);
        if (($this->fault==='outcome_commit' && $this->commits===2) || ($this->fault==='audit_commit' && $this->commits===3)) throw new RuntimeException('Synthetic commit failure.');
        $result=parent::commit();
        if (($this->fault==='claim_after_commit' && $this->commits===1)
            || ($this->fault==='after_dispatch_commit' && $this->commits===1)
            || ($this->fault==='after_outcome_commit' && $this->commits===2)
            || ($this->fault==='after_audit_commit' && $this->commits===3)) exit(70);
        return $result;
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false
    {
        // This query follows repair's nonlocking attempt hint. The parent can
        // hold the root so both workers establish their snapshots before wait.
        if ($this->repairMarker!==null && $query==='SELECT id FROM notification_logs WHERE id=? FOR UPDATE') {
            if (file_put_contents($this->repairMarker,'ready',LOCK_EX)===false) throw new RuntimeException('Synthetic repair marker failed.');
        }
        if ($this->fault==='audit_insert' && str_starts_with($query,'INSERT INTO notification_logs')) throw new RuntimeException('Synthetic audit failure.');
        return parent::prepare($query,$options);
    }
}
$config=oroconnect_func_load_config(); oroconnect_func_assert_config($config);
$pdo=new LedgerFaultPdo('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',$config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$ledger=new DeliveryLedger($pdo); $pdo->fault=$request['fault']??'';
if (($request['action']??'')==='repair' && in_array($request['repair_marker']??null,['a','b'],true)) {
    $pdo->repairMarker=$request['base'].'/repair_entered_'.$request['repair_marker'];
}
try {
    if ($request['action']==='claim') { $ledger->claimRetry((int)$request['parent'],(int)$request['actor']); exit(0); }
    if ($request['action']==='repair') { $ledger->repair((int)$request['attempt']); exit(0); }
    $claim=$request['action']==='retry' ? $ledger->claimRetry((int)$request['parent'],(int)$request['actor']) : $ledger->attempt((int)$request['attempt']);
    $transport=new SyntheticNotificationTransport($request['outcome']??'accepted',static function() use ($request,$pdo): void {
        if ($pdo->inTransaction()) throw new LogicException('Transaction reached provider.');
        file_put_contents($request['base'].'/calls',"invocation\n",FILE_APPEND|LOCK_EX);
        if (($request['fault']??'')==='after_acceptance') exit(70);
        if (!empty($request['barrier'])) {
            file_put_contents($request['base'].'/entered','ready'); $deadline=microtime(true)+15;
            do { clearstatcache(true,$request['base'].'/hold'); if (!is_file($request['base'].'/hold')) break; if (microtime(true)>$deadline) throw new RuntimeException('Synthetic barrier deadline.'); usleep(10000); } while (true);
        }
    });
    $ledger->deliver((int)$claim['id'],$claim['claim_token'],$transport);
    exit(0);
} catch (LedgerRefusal $e) {
    if ($e->getMessage()==='Missing linked audit requires review.') fwrite(STDERR,"ledger_error=missing_linked_audit\n");
    exit(3);
}
catch (Throwable $e) {
    if ($e instanceof PDOException && (str_contains($e->getMessage(),'[2002]') || str_contains($e->getMessage(),'server has gone away'))) {
        fwrite(STDERR,"Database unavailable; testing stopped.\n"); exit(2);
    }
    exit(4);
}
