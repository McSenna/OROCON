<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationEmailOtpService.php';

/** Read-only historical email-ownership status for one sealed intake revision.
 * Never returns challenge IDs,verifiers,codes or an account-activation decision.
 */
final class RegistrationIntakeEmailVerification
{
    public static function forRevision(PDO $db,int $intake,int $revision,mixed $email):?bool
    {
        if(!$db->inTransaction())throw new LogicException('INTAKE_EMAIL_STATUS_SNAPSHOT_REQUIRED');
        $email=RegistrationEmailOtpService::normalizeEmail($email);
        if($intake<1||$revision<1||$email==='')return null;
        $q=$db->prepare("SELECT action,response_schema_json FROM registration_intake_operations WHERE intake_id=? AND revision=? AND action IN ('email_otp','otp_verify') AND status='succeeded' ORDER BY id DESC");
        $q->execute([$intake,$revision]);$issued=$verified=null;
        foreach($q->fetchAll(PDO::FETCH_ASSOC)as $row){
            if($row['action']==='email_otp'&&$issued!==null||$row['action']==='otp_verify'&&$verified!==null)continue;
            try{$v=json_decode($row['response_schema_json'],true,16,JSON_THROW_ON_ERROR);}catch(JsonException){return null;}
            if(!is_array($v))return null;
            if($row['action']==='email_otp')$issued=$v;else $verified=$v;
        }
        $challenge=$issued['challenge_id']??null;
        if(!is_string($challenge)||preg_match('/^[1-9][0-9]{0,19}$/D',$challenge)!==1
            ||($verified['challenge_id']??null)!==$challenge||($verified['verified']??null)!==true)return null;
        $q=$db->prepare('SELECT email,verified_at,consumed_at FROM registration_email_otps WHERE id=?');$q->execute([$challenge]);$proof=$q->fetch(PDO::FETCH_ASSOC);
        if(!$proof||RegistrationEmailOtpService::normalizeEmail($proof['email'])!==$email
            ||$proof['verified_at']===null||$proof['consumed_at']===null)return null;
        return true;
    }
}
