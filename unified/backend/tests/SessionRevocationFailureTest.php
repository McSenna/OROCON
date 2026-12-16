<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
putenv('OROCONNECT_ENV=testing');
require_once __DIR__.'/../helpers/session.php';
final class FailingRevocationStorage implements SessionHandlerInterface {
    public function open(string $path,string $name): bool {return true;}
    public function close(): bool {return true;}
    public function read(string $id): string|false {return '';}
    public function write(string $id,string $data): bool {return true;}
    public function destroy(string $id): bool {return false;}
    public function gc(int $max_lifetime): int|false {return 0;}
}
session_set_save_handler(new FailingRevocationStorage(),true);
oroconnect_session_start();$_SESSION=['user_id'=>123];
// Suppressed storage warnings must not become a successful acknowledgement.
set_error_handler(static fn(): bool => true);
$revoked=oroconnect_session_destroy();
restore_error_handler();$clear=$_SESSION===[];
if (session_status()===PHP_SESSION_ACTIVE) session_abort();
if ($revoked!==false || !$clear) {
    fwrite(STDERR,"FAIL: rejected storage deletion was not accurately reported.\n");exit(1);
}
echo "1 session revocation failure check passed.\n";
