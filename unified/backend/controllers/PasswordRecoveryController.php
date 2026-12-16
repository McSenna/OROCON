<?php
declare(strict_types=1);

require_once __DIR__.'/../config/database.php';
require_once __DIR__.'/../helpers/response.php';
require_once __DIR__.'/../services/PasswordRecoveryService.php';
require_once __DIR__.'/../services/MailService.php';

final class PasswordRecoveryController
{
    private static function deliver(string $to,?string $otp):bool
    {
        if(defined('OROCONNECT_UNIFIED_ACTIVE')&&OROCONNECT_UNIFIED_ACTIVE===true){
            $c=UnifiedDevelopment::configuration();
            if(($c['environment']??null)==='isolated-development'){
                if(($c['production_enabled']??null)!==false||($c['provider_dispatch_enabled']??null)!==false
                    ||($c['mail_transport']??null)!=='fake'||!str_ends_with($to,'@fixture.invalid'))return false;
                if($otp===null)return true;
                require_once __DIR__.'/../integration/Profile.php';
                return Module01AProfile::deliver($to,$otp);
            }
        }
        return MailService::sendPasswordRecoveryOtp($to,$otp);
    }
    private static function input(): array
    {
        $raw=file_get_contents('php://input')?:'';$json=json_decode($raw,true);
        return is_array($json)?array_merge($_POST,$json):$_POST;
    }

    private static function respond(array $result): void
    {
        header('Cache-Control: no-store');
        jsonResponse((bool)$result['success'],(string)$result['message'],(array)$result['data'],(int)$result['status']);
    }

    public static function request(): void
    {
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') jsonResponse(false,'Method not allowed.',[],405);
        try {
            $input=self::input();
            $result=PasswordRecoveryService::request(getDatabase(),$input['email']??null,(string)($_SERVER['REMOTE_ADDR']??''),
                static fn(string $to,?string $otp):bool=>self::deliver($to,$otp));
            self::respond($result);
        } catch (Throwable $e) {
            error_log('[password recovery] Request unavailable.');
            jsonResponse(false,'Password recovery is temporarily unavailable. Please try again later.',[],503);
        }
    }

    public static function verify(): void
    {
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') jsonResponse(false,'Method not allowed.',[],405);
        try { $input=self::input();self::respond(PasswordRecoveryService::verify(getDatabase(),$input['challenge_id']??null,$input['otp']??null)); }
        catch (Throwable $e) { error_log('[password recovery] Verification unavailable.');jsonResponse(false,'Could not verify the recovery code. Please try again later.',[],503); }
    }

    public static function complete(): void
    {
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') jsonResponse(false,'Method not allowed.',[],405);
        try {
            $input=self::input();
            self::respond(PasswordRecoveryService::complete(getDatabase(),$input['challenge_id']??null,$input['reset_token']??null,$input['password']??null,$input['password_confirmation']??null));
        } catch (PasswordRecoveryUnconfirmed $e) {
            error_log('[password recovery] Completion acknowledgement unavailable.');
            jsonResponse(false,'Password update could not be confirmed. Sign in with the new password if it was accepted; otherwise request a new code.',[],503);
        } catch (Throwable $e) {
            error_log('[password recovery] Completion unavailable.');
            jsonResponse(false,'Password recovery is temporarily unavailable. Please try again later.',[],503);
        }
    }
}
