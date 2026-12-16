<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) exit(2);
require_once __DIR__ . '/../services/IdentityUploadService.php';
require_once __DIR__ . '/../services/IdentityRequestLimits.php';
require_once __DIR__ . '/../services/OCRService.php';
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void { if (!$ok) throw new RuntimeException('FAIL: ' . $label); ++$checks; };
$base = ['error' => UPLOAD_ERR_OK, 'name' => 'synthetic.jpg', 'tmp_name' => '/synthetic-not-read.jpg', 'size' => 1024];
$reject = static function (array $file, int $max, int $status) use ($check): void {
    try { IdentityUploadService::validateFileEnvelope($file, $max); $check(false, 'invalid envelope accepted'); }
    catch (IdentityUploadException $e) { $check($e->httpStatus === $status, 'expected upload status'); }
};
IdentityUploadService::validateFileEnvelope($base, 4_000_000); $check(true, 'small image envelope accepted');
IdentityUploadService::validateFileEnvelope(array_replace($base, ['size' => 5_000_000]), 5_000_000); $check(true, 'OCR exact byte boundary accepted');
$reject(array_replace($base, ['size' => 5_000_001]), 5_000_000, 413);
$reject(array_replace($base, ['size' => 4_000_001]), 4_000_000, 413);
$reject([], 4_000_000, 422);
$reject(array_replace($base, ['size' => 0]), 4_000_000, 422);
foreach ([UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE] as $error) $reject(array_replace($base, ['error' => $error, 'size' => 0]), 4_000_000, 413);
foreach ([UPLOAD_ERR_PARTIAL, UPLOAD_ERR_NO_FILE] as $error) $reject(array_replace($base, ['error' => $error]), 4_000_000, 422);
foreach ([UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION] as $error) $reject(array_replace($base, ['error' => $error]), 4_000_000, 503);
foreach (['error', 'name', 'size', 'tmp_name'] as $field) $reject(array_replace($base, [$field => []]), 4_000_000, 422);
$check(IdentityRequestLimits::iniBytes('8M') === 8_388_608 && IdentityRequestLimits::iniBytes('512K') === 524288, 'PHP shorthand byte parsing');
$check(!IdentityRequestLimits::exceeded(['CONTENT_LENGTH' => '8388608'], '16M'), 'application envelope exact boundary');
$check(IdentityRequestLimits::exceeded(['CONTENT_LENGTH' => '8388609'], '16M'), 'large multipart rejected at application budget');
$check(IdentityRequestLimits::exceeded(['CONTENT_LENGTH' => '3000000'], '2M'), 'lower actual PHP post limit is respected');
$check(IdentityRequestLimits::exceeded(['CONTENT_LENGTH' => '9000000'], '0'), 'unlimited PHP setting cannot remove application envelope bound');
$check(!IdentityRequestLimits::exceeded([], '8M'), 'missing content length remains subject to file validation');
foreach (["/bin/sh: tesseract: not found", 'Error opening data file /synthetic/private/eng.traineddata', 'Failed loading language eng', 'Could not initialize tesseract.'] as $diagnostic) {
    try { OCRService::validateRuntimeOutput($diagnostic); $check(false, 'runtime diagnostic accepted'); }
    catch (RuntimeException $e) { $check($e->getMessage() === 'OCR runtime unavailable.', 'runtime diagnostic is not ID content or public detail'); }
}
OCRService::validateRuntimeOutput("Republic of the Philippines\nSynthetic Resident"); $check(true, 'ordinary OCR text is preserved');
$index = file_get_contents(__DIR__ . '/../index.php');
$check(strpos($index, 'IdentityRequestLimits::exceeded') < strpos($index, 'oroconnect_csrf_require()'), 'size overflow is recognized before an empty PHP multipart body reaches mutation validation');
$check(str_contains($index, "if (in_array(\$method,['POST','PUT','PATCH','DELETE'],true)) oroconnect_csrf_require();"), 'normal mutation CSRF requirement remains present');
echo "$checks database-free upload envelope and OCR diagnostic checks passed.\n";
