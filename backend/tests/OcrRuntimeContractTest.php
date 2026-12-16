<?php
declare(strict_types=1);
namespace OroConnectOcrRuntimeTest {
    function getenv(string $key): string|false { return $key === 'TESSERACT_PATH' ? '/synthetic/tesseract' : false; }
    function is_file(string $path): bool { return ($GLOBALS['ocrRuntimeFault']??'') !== ($path==='/synthetic/tesseract'?'missing-binary':'missing-image'); }
    function is_readable(string $path): bool { return ($GLOBALS['ocrRuntimeFault']??'') !== 'unreadable-image'; }
    function is_executable(string $path): bool { return ($GLOBALS['ocrRuntimeFault']??'') !== 'unexecutable-binary'; }
    function realpath(string $path): string { return $path; }
    function function_exists(string $name): bool { return true; }
    function microtime(bool $asFloat = false): float { return 100.0; }
    // The old shell boundary deliberately merges diagnostics, reproducing the bug.
    function shell_exec(string $command): ?string { return "Warning: synthetic decoder warning\nSynthetic Resident"; }
    final class TesseractProcess {
        public static array $results = [];
        public static array $calls = [];
        public static function run(string $binary, string $path, bool $fallback, float $deadline): array {
            self::$calls[] = [$binary, $path, $fallback, $deadline];
            $result = array_shift(self::$results);
            if ($result instanceof \Throwable) throw $result;
            if (!is_array($result)) throw new \LogicException('Unexpected process call.');
            return $result;
        }
    }
}
namespace {
    if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) exit(2);
    require_once __DIR__.'/../services/OCRRuntimeException.php';
    // Only declarations; no application bootstrap, provider or executable runs.
    $source = file_get_contents(__DIR__ . '/../services/OCRService.php');
    eval('namespace OroConnectOcrRuntimeTest; use RuntimeException; use OCRRuntimeException; ' . substr($source, strpos($source, 'final class OCRService')));
    $checks = 0;
    $check = static function(bool $ok, string $label) use (&$checks): void { if (!$ok) throw new RuntimeException('FAIL: '.$label); ++$checks; };
    $process = OroConnectOcrRuntimeTest\TesseractProcess::class;
    $process::$results = [['stdout'=>'Synthetic Resident', 'stderr'=>'Warning: synthetic decoder warning', 'exit_code'=>0]];
    $text = OroConnectOcrRuntimeTest\OCRService::runOCR('/synthetic/id.jpg');
    $check($text === 'Synthetic Resident', 'stderr never becomes OCR content');
    $check(count($process::$calls) === 1 && $process::$calls[0][2] === false, 'one explicit-config process call');
    $process::$results = [['stdout'=>'', 'stderr'=>'', 'exit_code'=>0]];
    $check(OroConnectOcrRuntimeTest\OCRService::runOCR('/synthetic/id.jpg') === '', 'successful blank image remains a retake outcome');
    $process::$results = [['stdout'=>'PRIVATE partial output', 'stderr'=>'PRIVATE error path', 'exit_code'=>1]];
    try { OroConnectOcrRuntimeTest\OCRService::runOCR('/synthetic/id.jpg'); $check(false, 'nonzero process refused'); }
    catch (OCRRuntimeException $e) { $check($e->category === 'process_failed' && !str_contains($e->getMessage(),'PRIVATE'), 'nonzero process has safe typed failure'); }
    $process::$calls = [];
    $process::$results = [['stdout'=>'', 'stderr'=>'Error opening data file synthetic/eng.traineddata', 'exit_code'=>1], ['stdout'=>'Synthetic Resident', 'stderr'=>'warning', 'exit_code'=>0]];
    $check(OroConnectOcrRuntimeTest\OCRService::runOCR('/synthetic/id.jpg') === 'Synthetic Resident', 'one default-language fallback preserves successful text');
    $check(count($process::$calls) === 2 && $process::$calls[1][2] === true && $process::$calls[0][3] === $process::$calls[1][3], 'fallback shares exact original deadline');
    foreach (['timeout','process_unavailable','output_limit'] as $category) {
        $process::$results = [new OCRRuntimeException($category)];
        try { OroConnectOcrRuntimeTest\OCRService::runOCR('/synthetic/id.jpg'); $check(false, 'outage refused'); }
        catch (OCRRuntimeException $e) { $check($e->category === $category, 'outage category preserved without private detail'); }
    }
    $process::$results = [['stdout'=>'', 'stderr'=>'Failed loading language eng', 'exit_code'=>1], ['stdout'=>'PRIVATE diagnostics', 'stderr'=>'Failed loading language eng', 'exit_code'=>1]];
    try { OroConnectOcrRuntimeTest\OCRService::runOCR('/synthetic/id.jpg'); $check(false, 'failed fallback refused'); }
    catch (OCRRuntimeException $e) { $check($e->category === 'process_failed', 'failed fallback never returns process output'); }
    foreach (['missing-binary'=>'binary_unavailable','unexecutable-binary'=>'binary_unavailable','missing-image'=>'image_unavailable','unreadable-image'=>'image_unavailable'] as $fault=>$category) {
        $GLOBALS['ocrRuntimeFault']=$fault;
        try { OroConnectOcrRuntimeTest\OCRService::runOCR('/synthetic/id.jpg'); $check(false,'unavailable input/runtime accepted'); }
        catch (OCRRuntimeException $e) { $check($e->category===$category,'missing/readability/executable failure stays typed'); }
    }
    unset($GLOBALS['ocrRuntimeFault']);
    echo "$checks database-free OCR runtime contract checks passed.\n";
}
