<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeEvidenceAuthorization.php';

/** Trusted server adapter only; none is supplied for production while D04 is open. */
interface RegistrationIntakeReviewAuthorization extends RegistrationIntakeEvidenceAuthorization
{
    /** Actual server-configured body/version/hash, separate purposes, never client policy. */
    public function notices(): array;
    /** Private server key; never returned, logged, or used for password fingerprints. */
    public function operationKey(): string;
}
