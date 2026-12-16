<?php
declare(strict_types=1);
require_once __DIR__.'/../helpers/admin.php';
require_once __DIR__.'/../services/DemoIdentityReadService.php';

final class SyntheticDemoController
{
    public static function index(): void
    {
        if ($_SERVER['REQUEST_METHOD']!=='GET') jsonResponse(false,'Method not allowed.',[],405);
        oroconnect_require_admin();
        header('Cache-Control: no-store');
        try {
            $data=DemoIdentityReadService::read(getDatabase(),$_GET);
        } catch (InvalidArgumentException $e) {
            jsonResponse(false,$e->getMessage(),[],422);
        } catch (Throwable $e) {
            error_log('[synthetic demo] Read unavailable.');
            jsonResponse(false,'Demo data is unavailable. Ask the operator to verify the demo migration.',[],503);
        }
        jsonResponse(true,'Simulated activity only; no human participation or official issuance asserted.',$data);
    }
}
