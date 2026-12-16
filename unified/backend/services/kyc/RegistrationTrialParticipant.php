<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationRuntimeConfiguration.php';
/** Development-only admission to REAL-data intake before account creation.
 * The controller issues a short-lived participant grant outside HTTP; no public
 * issue endpoint. Keep the bearer secret in hidden input/memory, never URLs/logs.
 * It authorizes trial participation, not identity, OTP, KYC or account approval.
 */
final class RegistrationTrialParticipant
{
    public static function issue(string $emailHash,string $key,array $a,int $expires,int $now):string
    {
        RegistrationRuntimeConfiguration::validate($a,$now);
        if(strlen($key)!==32||!in_array($emailHash,$a['trial']['participant_email_sha256'],true)||$expires<=$now||$expires>$a['trial']['expires_at'])throw new RegistrationKycException('REGISTRATION_TRIAL_GRANT_REFUSED',403);
        $payload=['purpose'=>'registration-development','trial_sha256'=>$a['pins']['trial'],'email_sha256'=>$emailHash,
            'expires_at'=>$expires,'nonce'=>bin2hex(random_bytes(16))];
        $encoded=rtrim(strtr(base64_encode(json_encode($payload,JSON_THROW_ON_ERROR)),'+/','-_'),'=');
        return $encoded.'.'.hash_hmac('sha256',$encoded,$key);
    }
    public static function verify(string $grant,string $key,array $a,int $now):string
    {
        if(strlen($key)!==32||strlen($grant)>4096||!preg_match('/^([A-Za-z0-9_-]+)\.([a-f0-9]{64})$/D',$grant,$m))throw new RegistrationKycException('REGISTRATION_TRIAL_ACCESS_REQUIRED',403);
        if(!hash_equals(hash_hmac('sha256',$m[1],$key),$m[2]))throw new RegistrationKycException('REGISTRATION_TRIAL_ACCESS_REQUIRED',403);
        $raw=base64_decode(strtr($m[1],'-_','+/'),true);if(!is_string($raw))throw new RegistrationKycException('REGISTRATION_TRIAL_ACCESS_REQUIRED',403);
        $v=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        if(($v['purpose']??null)!=='registration-development'||($v['trial_sha256']??null)!==$a['pins']['trial']
            ||!is_int($v['expires_at']??null)||$v['expires_at']<=$now||$v['expires_at']>$a['trial']['expires_at']
            ||!is_string($v['email_sha256']??null)||!in_array($v['email_sha256'],$a['trial']['participant_email_sha256'],true)
            ||!is_string($v['nonce']??null)||!preg_match('/^[a-f0-9]{32}$/D',$v['nonce']))throw new RegistrationKycException('REGISTRATION_TRIAL_ACCESS_REQUIRED',403);
        return $v['email_sha256'];
    }
}
