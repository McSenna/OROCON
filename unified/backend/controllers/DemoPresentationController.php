<?php
declare(strict_types=1);
require_once __DIR__.'/../helpers/admin.php';
require_once __DIR__.'/../services/DemoIdentityReadService.php';
require_once __DIR__.'/../services/DemoPresentationScenario.php';

/** Additive GET endpoint. Uses the existing admin session and dedicated DEMO tables only. */
final class DemoPresentationController
{
    public static function index():void
    {
        if(($_SERVER['REQUEST_METHOD']??'')!=='GET')jsonResponse(false,'Method not allowed.',[],405);
        oroconnect_require_admin();header('Cache-Control: no-store');
        try{
            $data=DemoPresentationReadService::read(getDatabase(),$_GET);
            jsonResponse(true,'DEMO simulations only. Illustrative histories are not stored resident actions.',$data);
        }catch(InvalidArgumentException $e){jsonResponse(false,$e->getMessage(),[],422);}
        catch(Throwable){error_log('[demo presentation] Read unavailable.');jsonResponse(false,'DEMO presentation unavailable. Stop and verify the reviewed installation.',[],503);}
    }
}
