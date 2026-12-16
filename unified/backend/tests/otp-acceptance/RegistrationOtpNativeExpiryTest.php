<?php
declare(strict_types=1);
require_once __DIR__.'/UnifiedOtpDatabase.php';
require_once __DIR__.'/../../services/RegistrationEmailOtpService.php';
$db=UnifiedOtpDatabase::connect();$checks=0;
$check=static function(bool $ok)use(&$checks):void{if(!$ok)throw new RuntimeException('OTP_NATIVE_EXPIRY_ASSERTION');++$checks;};
$email='expiry-'.bin2hex(random_bytes(8)).'@fixture.invalid';$code='';
try{
    $db->beginTransaction();
    $binding=RegistrationEmailOtpService::requestOtp($db,$email,static function(string $to,string $value)use(&$code):bool{$code=$value;return true;});
    $check($binding['ok']===true);
    $s=$db->prepare('SELECT TIMESTAMPDIFF(SECOND,created_at,expires_at) AS lifetime FROM registration_email_otps WHERE id=?');$s->execute([$binding['registration_challenge_id']]);
    $check((int)$s->fetchColumn()===600);$db->commit();
    $started=microtime(true);$deadline=$started+630;
    do{
        $s=$db->prepare('SELECT expires_at<=NOW() FROM registration_email_otps WHERE id=?');$s->execute([$binding['registration_challenge_id']]);
        $expired=(int)$s->fetchColumn()===1;
        if(!$expired){if(microtime(true)>$deadline)throw new RuntimeException('OTP_DB_EXPIRY_OBSERVATION_TIMEOUT');usleep(500000);}
    }while(!$expired);
    $db->beginTransaction();$r=RegistrationEmailOtpService::verifyOtp($db,$email,$code,$binding);
    $check(!$r['ok']&&$r['status']===410);$db->commit();
    $db->beginTransaction();$refused=false;
    try{RegistrationEmailOtpService::consumeVerified($db,$email,$binding);}catch(RuntimeException $e){if($e instanceof PDOException)throw $e;$refused=true;}
    $check($refused);$db->rollBack();
    $check(microtime(true)-$started>=590); // DB second precision and scheduling tolerance.
    echo json_encode(['status'=>'PASS','checks'=>$checks,'natural_database_expiry'=>true,'smtp_calls'=>0]),PHP_EOL;
}finally{if($db->inTransaction())$db->rollBack();unset($code);}
