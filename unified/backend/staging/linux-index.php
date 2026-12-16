<?php
declare(strict_types=1);
require_once __DIR__.'/LinuxAcceptanceBootstrap.php';
try {
    LinuxAcceptanceBootstrap::boot();
} catch (Throwable) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['success'=>false,'message'=>'Linux acceptance API is unavailable.','data'=>[]],JSON_UNESCAPED_SLASHES);
    exit;
}
require dirname(__DIR__).'/index.php';
