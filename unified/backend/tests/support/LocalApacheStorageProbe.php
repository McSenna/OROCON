<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[])exit(1);
ini_set('display_errors','0');
set_error_handler(static function():never{throw new RuntimeException('Storage operation unavailable');});
$owned=null;$digest=null;$ok=false;
try{
    require_once __DIR__.'/../../synthetic/apache/LocalApacheEnvironment.php';
    LocalApacheEnvironment::assertPrivateDirectory(LocalApacheEnvironment::SESSION_ROOT);
    LocalApacheEnvironment::assertPrivateDirectory(LocalApacheEnvironment::CAPTURE_ROOT);
    // This is a transport-storage probe, not an OTP challenge or mail request.
    $body='Synthetic inert storage probe. No OTP, registration or notification request.';
    $owned=LocalApacheEnvironment::captureAt(LocalApacheEnvironment::CAPTURE_ROOT,'probe@local.invalid','Private capture verification',$body);
    $bytes=file_get_contents($owned);if($bytes===false)throw new RuntimeException('Probe unavailable');
    $digest=hash('sha256',$bytes);$record=json_decode($bytes,true,512,JSON_THROW_ON_ERROR);
    if($record['body']!==$body||$record['recipient']!=='probe@local.invalid'||$record['transport']!=='private_inert')throw new RuntimeException('Probe differs');
    $ok=true;
}catch(Throwable $e){$ok=false;}
finally{
    if($owned!==null){
        try{if($digest===null||!hash_equals($digest,hash_file('sha256',$owned))||!unlink($owned))$ok=false;}
        catch(Throwable $e){$ok=false;}
    }
}
echo json_encode(['private_storage_probe'=>$ok?'PASS':'BLOCKED','database_connection'=>false,'otp_or_notification_issued'=>false,
    'capture_round_trip'=>$ok,'exact_owned_probe_removed'=>$ok],JSON_THROW_ON_ERROR),PHP_EOL;
exit($ok?0:1);
