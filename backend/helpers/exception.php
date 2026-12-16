<?php
declare(strict_types=1);
require_once __DIR__.'/response.php';
require_once __DIR__.'/security.php';

function oroconnect_is_development(): bool
{
    try { return oroconnect_security_config()['environment']==='development'; }
    catch (Throwable $e) { return false; }
}
function oroconnect_log_controller_exception(Throwable $e,string $context=''): void
{
    $context=substr(preg_replace('/[^A-Za-z0-9_: -]/','',$context),0,100);
    // Exception messages/arguments may contain SQL, credentials, tokens or PII.
    $root=str_replace('\\','/',dirname(__DIR__)).'/';
    $file=str_replace('\\','/',$e->getFile());
    $relative=str_starts_with($file,$root)?substr($file,strlen($root)):'';
    $source=preg_match('#\A[A-Za-z0-9_/-]+\.php\z#D',$relative)?$relative:'unknown';
    error_log('['.($context?:'API').'] Operation failed ('.get_class($e).'). reference='.oroconnect_exception_reference().' source='.$source.' line='.$e->getLine());
}
/** Diagnostic reference only: never an authentication or execution capability. */
function oroconnect_exception_reference(): string
{
    static $reference=null;
    return $reference??=substr(hash('sha256',(string)hrtime(true).':'.(string)getmypid()),0,16);
}
function oroconnect_report_controller_exception(Throwable $e,string $context=''): void
{
    oroconnect_log_controller_exception($e,$context);
    $data=['reference'=>oroconnect_exception_reference()];
    if (oroconnect_is_development()) $data['debug']=['type'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine()];
    jsonResponse(false,'Internal server error.',$data,500);
}
function oroconnect_install_error_handlers(): void
{
    ini_set('display_errors','0'); ini_set('display_startup_errors','0');ini_set('log_errors','1');ini_set('zend.exception_ignore_args','1');
    $base=ob_get_level();ob_start();
    $clear=static function() use ($base): void { while (ob_get_level()>$base) ob_end_clean(); };
    set_exception_handler(static function(Throwable $e) use ($clear): void { $clear();oroconnect_report_controller_exception($e); });
    set_error_handler(static function(int $severity,string $message,string $file,int $line): bool {
        if (!(error_reporting() & $severity)) return false;
        throw new ErrorException('Internal runtime error.',0,$severity,$file,$line);
    });
    register_shutdown_function(static function() use ($clear): void {
        $last=error_get_last();
        if ($last && in_array($last['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR],true)) {
            $clear();error_log('[API] Fatal runtime failure.');jsonResponse(false,'Internal server error.',[],500);
        }
    });
}
