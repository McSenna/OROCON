<?php
declare(strict_types=1);

$uri=parse_url($_SERVER['REQUEST_URI'] ?? '/',PHP_URL_PATH) ?: '/';
if(str_starts_with($uri,'/api/index.php/')){
    $_SERVER['REQUEST_URI']=substr($uri,strlen('/api/index.php'));
    $_SERVER['SCRIPT_NAME']='/oroconnect/backend/func_test.php';
    $_SERVER['SCRIPT_FILENAME']=__DIR__.'/func_test.php';
    require __DIR__.'/func_test.php';
    return true;
}
if(str_starts_with($uri,'/func_test.php/')){
    $_SERVER['REQUEST_URI']=substr($uri,strlen('/func_test.php'));
    $_SERVER['SCRIPT_NAME']='/oroconnect/backend/func_test.php';
    $_SERVER['SCRIPT_FILENAME']=__DIR__.'/func_test.php';
    require __DIR__.'/func_test.php';
    return true;
}
$file=__DIR__.'/'.ltrim($uri,'/');
if(is_file($file)) return false;
http_response_code(404);
header('Content-Type: application/json');
echo json_encode(['success'=>false,'message'=>'Capstone route not found','data'=>[]],JSON_UNESCAPED_SLASHES);
return true;
