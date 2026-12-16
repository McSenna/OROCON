<?php
declare(strict_types=1);
require_once __DIR__.'/security.php';

/** Same explicit origin list/session-CSRF foundation for intake and legacy routes. */
function oroconnect_unified_cors_decision(array $server,array $security): array
{
    $origin=$server['HTTP_ORIGIN']??'';
    if(!is_string($origin)||($origin!==''&&!in_array($origin,array_merge([$security['api_origin']],$security['cors_origins']),true)))return ['status'=>403,'headers'=>[]];
    $headers=['Vary'=>'Origin','Access-Control-Allow-Headers'=>'Content-Type, X-CSRF-Token',
        'Access-Control-Allow-Methods'=>'GET, HEAD, POST, PUT, PATCH, DELETE, OPTIONS'];
    if($origin!==''){$headers['Access-Control-Allow-Origin']=$origin;$headers['Access-Control-Allow-Credentials']='true';}
    return ['status'=>($server['REQUEST_METHOD']??'GET')==='OPTIONS'?204:200,'headers'=>$headers];
}
