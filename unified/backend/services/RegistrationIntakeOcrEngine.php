<?php
declare(strict_types=1);
require_once __DIR__.'/OCRService.php';

interface RegistrationIntakeOcrEngine
{
    /** Trusted processing snapshot and deadline only; never request options. */
    public function extract(string $image,float $deadline): string;
}

/** Reuses the existing no-shell process runner and diagnostic classification.
 * Preserves stdout privately instead of using legacy guessing/name/date parsing.
 */
interface RegistrationOrientationAwareOcrEngine extends RegistrationIntakeOcrEngine
{public function orientation(string $image,float $deadline,array $policy):array;}
final class RegistrationIntakeTesseractEngine implements RegistrationOrientationAwareOcrEngine
{
    private readonly string $binary;
    public function __construct(string $binary)
    {
        $resolved=realpath($binary);
        if(!$resolved || is_link($binary) || !is_file($resolved) || !is_executable($resolved)) throw new OCRRuntimeException('binary_unavailable');
        $this->binary=$resolved;
    }
    public function extract(string $image,float $deadline): string
    {
        $deadline=min($deadline,microtime(true)+25.0);
        $r=TesseractProcess::run($this->binary,$image,false,$deadline);
        if($r['exit_code']!==0 && preg_match('/error opening data file|failed loading language|traineddata|could not initialize tesseract/i',$r['stderr']))
            $r=TesseractProcess::run($this->binary,$image,true,$deadline);
        if($r['exit_code']!==0)throw new OCRRuntimeException('process_failed');
        OCRService::validateRuntimeOutput($r['stdout']);
        return $r['stdout']; // Never stderr, never logged, original whitespace retained.
    }
    public function orientation(string $image,float $deadline,array $policy):array
    {require_once __DIR__.'/DocumentTextOrientation.php';return DocumentTextOrientation::assess($this->binary,$image,$deadline,$policy);}
}
