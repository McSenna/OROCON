<?php
declare(strict_types=1);
require_once __DIR__.'/../RegistrationIntakeSubmissionAuthorization.php';

/** Composition-only bridge over E's existing OTP issuer, challenge binding and verifier.
 * Not a route or an authorization replacement. No mail is sent on construction.
 * Default deny; trusted factory must supply an admitted base authorization, a server
 * trial grant, exact participant email hashes and the existing MailService callback.
 */
final class DevelopmentOtpAuthorization implements RegistrationIntakeSubmissionAuthorization
{
    private readonly Closure $deliver;
    public function __construct(private readonly RegistrationIntakeSubmissionAuthorization $base,
        callable $deliver, private readonly array $grant = [])
    { $this->deliver=Closure::fromCallable($deliver); }
    public function assertBoundary(PDO $db):void { $this->base->assertBoundary($db); }
    public function authorize(PDO $db, array $scope, array $case, array $revision, string $operation):void
    { $this->base->authorize($db,$scope,$case,$revision,$operation); }
    public function authorizeContent(string $sha256):void { $this->base->authorizeContent($sha256); }
    public function notices():array { return $this->base->notices(); }
    public function operationKey():string { return $this->base->operationKey(); }
    public function rateKey():string { return $this->base->rateKey(); }
    /** Historical interface name retained to preserve E. Genuine delivery is an
     * explicit server composition, never selected by an HTTP/client flag. */
    public function deliverSyntheticOtp(#[SensitiveParameter] string $email, #[SensitiveParameter] string $code):bool
    {
        $g=$this->grant;
        if (($g['enabled']??false)!==true || ($g['mode']??null)!=='genuine-development'
            || !is_int($g['expires_at']??null) || $g['expires_at']<=time()
            || !is_string($g['authorization_sha256']??null)
            || !preg_match('/^[a-f0-9]{64}$/D',$g['authorization_sha256'])
            || !is_array($g['participant_email_sha256']??null)
            || !filter_var($email,FILTER_VALIDATE_EMAIL) || !preg_match('/^[0-9]{6}$/D',$code)) return false;
        // Match the exact canonical email already validated/bound by E; no normalization mismatch.
        $permitted=false;
        foreach($g['participant_email_sha256'] as $hash) {
            if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))return false;
            $permitted=hash_equals($hash,hash('sha256',$email))||$permitted;
        }
        if(!$permitted)return false;
        try { return ($this->deliver)($email,$code)===true; }
        catch(Throwable) { return false; } // No transport details, email or code in errors/logs.
    }
}
