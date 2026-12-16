<?php
declare(strict_types=1);

/** Trusted server adapter, NEVER constructed from multipart/JSON/session flags.
 * No production adapter is supplied while D02/D04 remain unapproved.
 * Implementations must independently authorize current ownership, purpose/version,
 * profile, consent and operation; a stored accepted=true alone is insufficient.
 */
interface RegistrationIntakeEvidenceAuthorization
{
    public function assertBoundary(PDO $db): void;
    public function authorize(PDO $db, #[SensitiveParameter] array $scope,
        #[SensitiveParameter] array $case, #[SensitiveParameter] array $revision, string $operation): void;
    public function authorizeContent(string $sha256): void;
}
