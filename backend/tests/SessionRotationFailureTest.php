<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
putenv('OROCONNECT_ENV=testing');
require_once __DIR__.'/../helpers/session.php';
final class FailingRotationStorage implements SessionHandlerInterface {
    public function open(string $path,string $name): bool {return true;}
    public function close(): bool {return true;}
    public function read(string $id): string|false {return '';}
    public function write(string $id,string $data): bool {return true;}
    public function destroy(string $id): bool {return false;}
    public function gc(int $max_lifetime): int|false {return 0;}
}
session_set_save_handler(new FailingRotationStorage(),true);
oroconnect_session_start();$_SESSION=['user_id'=>123,'pending_admin_2fa'=>['admin_id'=>123]];
set_error_handler(static function(int $severity,string $message): never {throw new ErrorException('Synthetic storage warning.',0,$severity);});
$failed=false;
try {oroconnect_registration_status_session(123);} catch (Throwable $e) {$failed=true;}
restore_error_handler();$clear=$_SESSION===[];
if (session_status()===PHP_SESSION_ACTIVE) session_abort();
if (!$failed || !$clear) {fwrite(STDERR,"FAIL: rotation storage warning retained prior session authority.\n");exit(1);}
echo "1 session rotation failure check passed.\n";
