<?php
declare(strict_types=1);
require_once __DIR__.'/../helpers/admin.php';
require_once __DIR__.'/../helpers/csrf.php';
require_once __DIR__.'/../services/scheduled/ScheduledEmailHttp.php';
require_once __DIR__.'/../services/scheduled/ScheduledEmailRuntime.php';

final class ScheduledEmailController
{
    private static function handle(string $action): void
    {
        $http=new ScheduledEmailHttp(Closure::fromCallable('oroconnect_require_admin'),
            static fn(array $server,array $session):bool=>oroconnect_csrf_valid($server,$session),
            static fn()=>ScheduledEmailRuntime::queue(getDatabase()));
        $raw=$action==='index'?'':file_get_contents('php://input',false,null,0,131073);
        $r=$http->dispatch($action,$_SERVER,$_SESSION??[],$_GET,is_string($raw)?$raw:'');
        jsonResponse($r['body']['success'],$r['body']['message'],$r['body']['data'],$r['status']);
    }
    public static function index(): void { self::handle('index'); }
    public static function create(): void { self::handle('create'); }
    public static function cancel(): void { self::handle('cancel'); }
}
