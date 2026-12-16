<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeEvidenceAuthorization.php';

/** No production implementation: D02/D04 and transport authorization remain gated.
 * Extends the existing B2 gate; authorize must support independent 'ocr' permission.
 */
interface RegistrationIntakeOcrAuthorization extends RegistrationIntakeEvidenceAuthorization
{
    public function scratchDirectory(): string;
    /** Optional SYNTHETIC-ONLY private preservation, not a retention-policy default. */
    public function preserveSyntheticText(string $operationId,string $evidenceHash,#[SensitiveParameter] string $text): void;
}
