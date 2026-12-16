<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
$base=sys_get_temp_dir().'/oc_error_'.bin2hex(random_bytes(10));$checks=0;
try {
    foreach (['','/config','/helpers','/controllers'] as $dir) mkdir($base.$dir,0700);
    copy(__DIR__.'/../controllers/OcrAnalyticsController.php',$base.'/controllers/OcrAnalyticsController.php');
    copy(__DIR__.'/../helpers/response.php',$base.'/helpers/response.php');
    file_put_contents($base.'/config/database.php',"<?php function getDatabase(): PDO {throw new PDOException('SYNTHETIC_SENSITIVE SQL /internal/path');}");
    file_put_contents($base.'/helpers/admin.php',"<?php function oroconnect_require_admin(): array {return ['id'=>1,'role'=>'admin'];}");
    file_put_contents($base.'/helpers/OcrLogsSchema.php','<?php class OcrLogsSchema {}');
    file_put_contents($base.'/entry.php','<?php $_SERVER["REQUEST_METHOD"]="GET";require __DIR__."/controllers/OcrAnalyticsController.php";$method=$argv[1];if ($method==="detail") OcrAnalyticsController::detail(1);else OcrAnalyticsController::$method();');
    foreach (['analytics','recent','detail'] as $method) {
        $p=proc_open([PHP_BINARY,'-n','-d','error_log='.$base.'/diagnostics.log','-d','zend.exception_ignore_args=1',$base.'/entry.php',$method],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if (!is_resource($p)) throw new RuntimeException('Cannot run pure controller test.');fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($p);
        $json=json_decode($out,true);
        if ($exit!==0 || !is_array($json) || $json['success']!==false || str_contains($out.$err,'SYNTHETIC_SENSITIVE') || str_contains($out,'/internal/path')) throw new RuntimeException('Controller error disclosure regression.');$checks++;
    }
    if (str_contains(file_get_contents($base.'/diagnostics.log'),'SYNTHETIC_SENSITIVE')) throw new RuntimeException('Controller diagnostic disclosure regression.');$checks++;
    echo "$checks database-free OCR error disclosure checks passed.\n";
} finally {
    if (is_dir($base)) {$items=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach ($items as $item) $item->isDir()?rmdir($item->getPathname()):unlink($item->getPathname());rmdir($base);}
}
