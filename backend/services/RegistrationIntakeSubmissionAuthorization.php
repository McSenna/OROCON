<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeReviewAuthorization.php';

/** Trusted isolated adapter only. No production implementation/default is supplied. */
interface RegistrationIntakeSubmissionAuthorization extends RegistrationIntakeReviewAuthorization
{
    public function deliverSyntheticOtp(#[SensitiveParameter] string $email, #[SensitiveParameter] string $code):bool;
    /** Trusted client/network limiter key, never a JSON field. */
    public function rateKey():string;
}
