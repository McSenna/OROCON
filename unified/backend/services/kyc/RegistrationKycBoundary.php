<?php
declare(strict_types=1);

/** Server adapter ONLY. No production implementation is enabled by this foundation.
 * Future adapters must reuse A2 owned() and current session/OTP authorization,
 * private B2 evidence ownership and approved notices. A client boolean is not a gate.
 */
interface RegistrationKycBoundary
{
    public function assertSyntheticDevelopment(): void;
    /** Returns server-owned pending intake/revision/ID-evidence metadata only. */
    public function ownedPendingIntake(int $userId, string $intakeId): array;
    /** Purpose is facial_capture or facial_processing; no invented legal notice. */
    public function notice(string $purpose): array;
    public function now(): int;
    /** Resolve an EXISTING owned synthetic capture reference, never a client path. */
    public function ownedCapture(int $userId, string $attemptId, string $evidenceId): array;
    /** Must verify actual current staff permission/session, not a supplied role. */
    public function requireReviewer(int $reviewerId): void;
}

/** Staff review is a separate authority from acting as the applicant. */
interface RegistrationKycReviewBoundary extends RegistrationKycBoundary
{
    public function reviewPendingIntake(int $ownerId,string $intakeId):array;
}

/** Trusted local processing authority, distinct from synthetic fixtures and
 * AWS/PAD acceptance. Implementations must verify current D02/D04 artifacts,
 * participant authorization, DB identity and private evidence custody. No
 * implementation/default approval is conferred by this interface. */
interface RegistrationKycLocalAdvisoryBoundary extends RegistrationKycBoundary
{
    public function assertLocalProcessingAuthorized():void;
    public function localProfileApproved(string $idType,string $profileId):bool;
}
