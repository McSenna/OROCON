<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
$root=dirname(__DIR__); $owned=[]; $checks=0;
$request=static function(string $relative,string $method='GET'): array {
    $context=stream_context_create(['http'=>['method'=>$method,'ignore_errors'=>true,'follow_location'=>0,'timeout'=>10]]);
    $body=@file_get_contents('http://localhost/oroconnect/backend/' . $relative,false,$context);
    if ($body===false || !isset($http_response_header[0])) { throw new RuntimeException('Local Apache unavailable; HTTP checks stopped.'); }
    preg_match('/\s(\d{3})\s/',$http_response_header[0],$m);
    return [(int)($m[1]??0),$body];
};
try {
    // Prove configuration/worker denial using exclusive harmless files before
    // requesting any existing sensitive path. This test has no API/DB requests.
    foreach (['config','cron'] as $dir) {
        $name='__oc5c_' . bin2hex(random_bytes(10)) . '.php'; $file=$root . '/' . $dir . '/' . $name;
        $f=fopen($file,'x'); if (!$f) { throw new RuntimeException('Cannot create owned HTTP canary.'); }
        fwrite($f,'<?php echo "OC5C-EXECUTED";'); fclose($f); $owned[]=$file;
        [$status,$body]=$request($dir . '/' . $name);
        if ($status!==403 || str_contains($body,'OC5C-EXECUTED')) { throw new RuntimeException('Apache protection unverified; sensitive paths not requested.'); }
        $checks++;
    }
    foreach (['test-email.php','test-email.php/extra','test-sms.php','test-sms.php/extra',
        'cron/process_scheduled_notifications.php','cron/process_scheduled_notifications.php/extra',
        'config/mail.php','config/sms.php','config/notifications.local.php','.env.example'] as $path) {
        foreach (['GET','POST','HEAD'] as $method) {
            [$status,$body]=$request($path,$method);
            if ($status!==403 || str_contains($body,'<?php') || str_contains($body,'Stack trace')) {
                throw new RuntimeException('Notification Apache access assertion failed; response suppressed.');
            }
            $checks++;
        }
    }
    // Keep existing maintenance denial effective without hitting a main-DB API.
    foreach (['scripts/','scripts/debug_document_create.php','scripts/debug_document_create.php/extra',
        'scripts/import_official_masterlist.php','scripts/e2e_doc_create.json'] as $path) {
        [$status,$body]=$request($path);
        if ($status!==403) { throw new RuntimeException('Existing maintenance HTTP denial failed.'); }
        $checks++;
    }
    echo "$checks notification/maintenance Apache HTTP checks passed.\n";
} finally { foreach ($owned as $file) { unlink($file); } }
