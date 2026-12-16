<?php
declare(strict_types=1);
require_once __DIR__.'/StagingBootstrap.php';
try {
    StagingBootstrap::boot();
} catch(Throwable $e) {
    error_log('[staging] bootstrap refused; no controller dispatched.');
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['success'=>false,'message'=>'Staging API is not ready.','data'=>[]],JSON_UNESCAPED_SLASHES);
    exit;
}
require dirname(__DIR__).'/index.php';
