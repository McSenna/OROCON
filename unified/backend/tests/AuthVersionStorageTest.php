<?php
declare(strict_types=1);
require_once __DIR__.'/support/FunctionalDatabase.php';
require_once __DIR__.'/support/EnrichmentFixtures.php';
require_once __DIR__.'/../services/PasswordChangeService.php';
putenv('OROCONNECT_ENV=testing');require_once __DIR__.'/../helpers/session.php';
final class RetainedVersionStorage implements SessionHandlerInterface {
    public function __construct(public string $encoded){}
    public function open(string $path,string $name): bool{return true;}
    public function close(): bool{return true;}
    public function read(string $id): string|false{return $this->encoded;}
    public function write(string $id,string $data): bool{return false;}
    public function destroy(string $id): bool{return false;}
    public function gc(int $max_lifetime): int|false{return 0;}
}
$pdo=oc05FunctionalDatabase();$id=oc06User($pdo);$current=bin2hex(random_bytes(20));$next=bin2hex(random_bytes(20));$failed=false;
$pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($current,PASSWORD_DEFAULT),$id]);
$stored='user_id|'.serialize($id).'auth_version|'.serialize('0');$storage=new RetainedVersionStorage($stored);
session_set_save_handler($storage,true);set_error_handler(static fn():bool=>true);
try{
    oroconnect_session_start();
    if(oroconnect_session_user_id()!==$id)throw new RuntimeException('FAIL: current stored version failed restoration.');
    PasswordChangeService::change($pdo,$id,$current,$next);
    if(oroconnect_session_user_id()!==null || $_SESSION!==[])throw new RuntimeException('FAIL: failed deletion retained revoked request authority.');
    // The handler deliberately retains its old serialized session after failure.
    if($storage->encoded!==$stored)throw new RuntimeException('FAIL: retained storage was silently upgraded.');
    oroconnect_session_start();
    if(oroconnect_session_user_id()!==null)throw new RuntimeException('FAIL: reopened undeleted session bypassed version revocation.');
    echo "4 credential-version storage-failure checks passed.\n";
}catch(Throwable $e){fwrite(STDERR,str_starts_with($e->getMessage(),'FAIL:')?$e->getMessage()."\n":"Versioned storage test failed; diagnostics suppressed.\n");$failed=true;}
finally{
    if(session_status()===PHP_SESSION_ACTIVE)session_abort();restore_error_handler();
    $pdo->prepare("DELETE FROM rate_limit_events WHERE scope='password_change' AND subject_key=?")->execute([(string)$id]);$pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
}
exit($failed?1:0);
