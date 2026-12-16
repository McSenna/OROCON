<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403);exit; }
try {
    require __DIR__.'/Runtime.php';
    $runtime=Phase6bRuntime::load((string)getenv('OROCONNECT_PHASE6B_RUNTIME'));
    echo json_encode(['success'=>true,'data'=>$runtime->safeMetadata()+['database'=>$runtime->connect()]],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),PHP_EOL;
} catch (Throwable $error) { fwrite(STDERR,"Read-only environment unavailable; raw diagnostics suppressed.\n");exit(2); }
