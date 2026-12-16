<?php
declare(strict_types=1);
namespace OroConnectOcrDiagnosticsTest {
    function error_log(string $message): bool { $GLOBALS['ocrDiagnosticLogs'][]=$message; return true; }
    function oroconnect_security_config(): array { return ['environment'=>'production']; }
    function jsonResponse(bool $ok,string $message,array $data,int $status): void { \Fiber::suspend(compact('ok','message','data','status')); }
}
namespace {
    if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) exit(2);
    $source=file_get_contents(__DIR__.'/../helpers/exception.php');
    eval('namespace OroConnectOcrDiagnosticsTest; use Throwable; use ErrorException; '.substr($source,strpos($source,'function oroconnect_is_development')));
    $error=new RuntimeException('PRIVATE password=secret SQL raw OCR text /private/id.jpg');
    $GLOBALS['ocrDiagnosticLogs']=[];
    $fiber=new Fiber(static fn()=>OroConnectOcrDiagnosticsTest\oroconnect_report_controller_exception($error,'OCR:tesseract'));
    $response=$fiber->start(); $logs=implode('\n',$GLOBALS['ocrDiagnosticLogs']);
    $check=static function(bool $ok,string $label): void { if (!$ok) throw new RuntimeException('FAIL: '.$label); };
    $check($response['status']===500 && $response['ok']===false && $response['message']==='Internal server error.','unexpected errors retain safe HTTP 500');
    $reference=$response['data']['reference'];
    $check(preg_match('/\A[a-f0-9]{16}\z/D',$reference)===1 && str_contains($logs,$reference),'opaque public reference matches server diagnostic');
    $check(str_contains($logs,'source=tests/OcrExceptionDiagnosticsTest.php line=') && str_contains($logs,'OCR:tesseract'),'only relative static source and fixed context identify failure');
    $check(!preg_match('/PRIVATE|password|secret|SQL|raw OCR|private\/id|C:\\\\|C:\//i',$logs.json_encode($response)),'no private exception text, arguments or absolute paths');
    $check(!isset($response['data']['debug']),'production never exposes file/line');
    echo "5 database-free sanitized exception diagnostic checks passed.\n";
}
