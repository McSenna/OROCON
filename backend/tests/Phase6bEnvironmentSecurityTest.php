<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit; }
$runtimeFile=__DIR__.'/../synthetic/browser/Runtime.php';
if (!is_file($runtimeFile)) { fwrite(STDERR,"FAIL: read-only acceptance runtime not implemented.\n"); exit(1); }
require $runtimeFile;
$checks=0; $root=dirname(__DIR__).'/uploads_func_test/phase6b_operator_'.bin2hex(random_bytes(16));
$check=static function(bool $ok) use(&$checks): void { if (!$ok) throw new RuntimeException('Environment guard assertion failed.'); ++$checks; };
mkdir($root,0700); mkdir($root.'/sessions',0700); mkdir($root.'/mailbox',0700);
$config=['run_id'=>substr(basename($root),strlen('phase6b_operator_')),'mutations_approved'=>false,'accounts'=>new stdClass()];
$completed=false;
register_shutdown_function(static function() use(&$completed,$root): void {
    // A bootstrap exit must never masquerade as a passing test. This closure
    // owns this exact fresh path even if exit bypasses the normal finally.
    if (is_dir($root)) {
        foreach (glob($root.'/mailbox/*')?:[] as $file) unlink($file);
        if (is_dir($root.'/mailbox')) rmdir($root.'/mailbox');
        if (is_dir($root.'/sessions')) rmdir($root.'/sessions');
        foreach (glob($root.'/*')?:[] as $file) if (is_file($file)) unlink($file);
        rmdir($root);
    }
    if (!$completed) { fwrite(STDERR,"FAIL: environment checks did not reach completion.\n");exit(1); }
});
try {
    file_put_contents($root.'/runtime.json',json_encode($config,JSON_THROW_ON_ERROR));
    $runtime=Phase6bRuntime::load($root);
    $check($runtime->accountCount()===0);
    foreach (['POST','PUT','PATCH','DELETE','UNKNOWN'] as $method) $check(!$runtime->allowsMethod($method));
    foreach (['GET','HEAD','OPTIONS'] as $method) $check($runtime->allowsMethod($method));
    $config['mutations_approved']=true; file_put_contents($root.'/runtime.json',json_encode($config)); $denied=false;
    try { Phase6bRuntime::load($root); } catch (Throwable $ignored) { $denied=true; } $check($denied);
    $config['mutations_approved']=false; file_put_contents($root.'/runtime.json',json_encode($config));
    $denied=false; try { Phase6bRuntime::load(dirname($root)); } catch (Throwable $ignored) { $denied=true; } $check($denied);
    $GLOBALS['phase6b_runtime']=$runtime;
    define('OROCONNECT_PHASE6B_INERT_BOOT',true);
    require __DIR__.'/../synthetic/browser/Transport.php';
    $mail=new PHPMailer\PHPMailer\PHPMailer();
    $mail->Host='localhost';$mail->Port=2525;$mail->Username='local-inert-only';$mail->Password='local-inert-only';
    $mail->addAddress('administrator@phase6b.invalid');$mail->Subject='OroConnect Admin Login Verification';
    $value=str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);$mail->Body='<p>'.$value.'</p>';
    $check($mail->send());
    $capture=json_decode(file_get_contents($root.'/mailbox/'.hash('sha256','administrator@phase6b.invalid').'.json'),true,512,JSON_THROW_ON_ERROR);
    $check(hash_equals($value,$capture['code']) && $capture['channel']==='admin');
    $check($runtime->safeMetadata()['transport']['external_delivery']===false);
    $check(!str_contains(json_encode($runtime->safeMetadata()),$value));
    $denied=false;try { (new PHPMailer\PHPMailer\PHPMailer())->addAddress('private@real-domain.com'); } catch (Throwable $ignored) { $denied=true; } $check($denied);
    $handle=curl_init();curl_setopt_array($handle,[CURLOPT_URL=>'https://api.textbee.dev/api/v1/gateway/devices/local-inert-device/send-sms',CURLOPT_POSTFIELDS=>json_encode(['recipients'=>['+639000000000'],'message'=>'Synthetic'])]);
    $check(json_decode(curl_exec($handle),true)['synthetic']===true);
    $handle=curl_init();curl_setopt_array($handle,[CURLOPT_URL=>'https://unapproved.invalid',CURLOPT_POSTFIELDS=>'{}']);$denied=false;
    try { curl_exec($handle); } catch (Throwable $ignored) { $denied=true; } $check($denied);
    $check(!extension_loaded('pdo_mysql') && !extension_loaded('curl'));
    $completed=true;echo "$checks database-free Phase 6B environment/transport checks passed.\n";
} finally {
    foreach (glob($root.'/mailbox/*')?:[] as $file) unlink($file);
    rmdir($root.'/mailbox');rmdir($root.'/sessions');
    foreach (glob($root.'/*')?:[] as $file) if (is_file($file)) unlink($file);
    rmdir($root);
}
