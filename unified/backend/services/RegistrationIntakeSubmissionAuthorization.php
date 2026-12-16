<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeReviewAuthorization.php';

/** Server-owned intake authorization. Isolated and approved native adapters
 * implement this contract; HTTP input supplies no authority or default grant. */
interface RegistrationIntakeSubmissionAuthorization extends RegistrationIntakeReviewAuthorization
{
    public function deliverSyntheticOtp(#[SensitiveParameter] string $email, #[SensitiveParameter] string $code):bool;
    /** Trusted client/network limiter key, never a JSON field. */
    public function rateKey():string;
}

/** Optional trusted composition; legacy/enhanced implementations keep their state. */
interface RegistrationIntakeManualMode
{
    public function basicManualReviewEnabled(PDO $db):bool;
}

/** Optional trusted hybrid approval adapter. It is not granted by JSON, role,
 * mobile state or an OCR result; production adapters must admit it explicitly. */
interface RegistrationIntakeAutomaticApproval
{
    public function automaticApprovalEnabled(PDO $db):bool;
    public function evaluateAutomaticApproval(PDO $db,array $match,array $details,array $evidence):array;
}

/** Optional production mail admission bound to the existing persisted challenge.
 * Existing fictional/enhanced adapters retain their two-argument mail contract. */
interface RegistrationIntakeBoundOtpDelivery extends RegistrationIntakeSubmissionAuthorization
{
    public function deliverForRequest(PDO $db,string $requestId,#[SensitiveParameter]string $email,#[SensitiveParameter]string $code):bool;
}
