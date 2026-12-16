<?php
declare(strict_types=1);
namespace OroConnectOcrUploadTest {
    use IdentityUploadException;
    function state(): object { return $GLOBALS['ocrUploadTestState']; }
    function error_log(string $message): bool { state()->logs[] = $message; return true; }
    function oroconnect_log_controller_exception(\Throwable $e, string $context=''): void { state()->logs[]=$context.' '.get_class($e); }
    function oroconnect_session_user_id(): ?int { return state()->user; }
    function getDatabase(): \PDO { throw new \LogicException('Real database boundary forbidden.'); }
    function oroconnect_rate_limit_allow(mixed ...$arguments): bool {
        ++state()->rateCalls;
        if (array_slice($arguments, 4) !== [true, true]) throw new \LogicException('OCR must distinguish storage outages and fail closed.');
        if (state()->fault === 'rate') throw new \RuntimeException('Sensitive SQL diagnostic.');
        return state()->fault !== 'throttle';
    }
    final class Stored {
        public string $reference = 'uploads/ids/synthetic.jpg';
        public function discard(): void { ++state()->discarded; }
        public function retain(): void { ++state()->retained; }
    }
    final class IdentityUploadService {
        public static function inspect(array $file, int $max): array {
            \IdentityUploadService::validateFileEnvelope($file, $max);
            if (str_ends_with($file['name'], '.gif')) throw new IdentityUploadException('Select a valid JPEG or PNG image.');
            return ['bytes' => 'synthetic-image', 'extension' => 'jpg'];
        }
        public static function store(array $image, string $bucket): Stored {
            if (state()->fault === 'storage') throw new IdentityUploadException('Image validation unavailable.', 503);
            if (state()->fault === 'unexpected') throw new \RuntimeException('Private path and credential diagnostic.');
            return new Stored();
        }
        public static function resolve(string $reference, string $bucket): array { return ['path' => '/synthetic/never-read.jpg']; }
    }
    final class OCRService {
        public static function runOCR(string $path): string {
            if (state()->fault === 'ocr') throw new \OCRRuntimeException('timeout');
            return state()->fault === 'empty' ? '' : (state()->raw ?? \syntheticIdDocuments()['national_id']);
        }
        public static function parseText(string $raw, string $type): array { return ['full_name' => 'Synthetic Resident', 'address' => '', 'birthdate' => '', 'id_number' => '']; }
        public static function calculateConfidence(array $data): string { return 'low'; }
    }
}
namespace {
    if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) exit(2);
    require_once __DIR__ . '/../services/IdentityUploadService.php';
    require_once __DIR__ . '/../services/OCRRuntimeException.php';
    require_once __DIR__ . '/../services/IdentityDocumentValidator.php';
    require_once __DIR__ . '/support/SyntheticIdDocuments.php';
    // Tokenize the reviewed controller; remove its imports and replace only
    // the exit/HTTP response boundary with Fiber suspension. No bootstrap runs.
    $source = file_get_contents(__DIR__ . '/../controllers/OcrController.php');
    $tokens = token_get_all($source, TOKEN_PARSE); $responseMethod = '';
    for ($i = 0, $count = count($tokens); $i < $count; ++$i) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) continue;
        $j = $i + 1;
        while (is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) ++$j;
        if (!is_array($tokens[$j]) || $tokens[$j][1] !== 'ocrJson') continue;
        $start = $i; while ($tokens[$i] !== '{') ++$i; $depth = 0;
        for (; $i < $count; ++$i) { if ($tokens[$i] === '{') ++$depth; if ($tokens[$i] === '}' && --$depth === 0) break; }
        $responseMethod = implode('', array_map(static fn($t) => is_array($t) ? $t[1] : $t, array_slice($tokens, $start, $i - $start + 1))); break;
    }
    if ($responseMethod === '') throw new RuntimeException('Reviewed response boundary missing.');
    $responseDouble = <<<'PHP'
function ocrJson(bool $success, string $message, array $data, string $rawText, string $confidence, ?int $processingTimeMs, int $statusCode = 422, ?array $documentValidation = null): void {
    \Fiber::suspend(['success'=>$success,'message'=>$message,'data'=>$data,'raw_text'=>$rawText,'status'=>$success?200:$statusCode,'document_validation'=>$documentValidation]);
    throw new \LogicException('Response must not resume.');
}
PHP;
    $classSource = substr($source, strpos($source, 'class OcrController'));
    $classSource = str_replace($responseMethod, $responseDouble, $classSource);
    eval('namespace OroConnectOcrUploadTest; use Throwable; use IdentityUploadException; use OCRRuntimeException; use IdentityDocumentValidator; use IdentityDocumentException; ' . $classSource);
    $checks = 0;
    $check = static function (bool $ok, string $label) use (&$checks): void { if (!$ok) throw new RuntimeException('FAIL: ' . $label); ++$checks; };
    $reset = static function (): object {
        $_SERVER = ['REQUEST_METHOD' => 'POST', 'REMOTE_ADDR' => '192.0.2.1'];
        $_POST = ['id_type' => 'national_id'];
        $_FILES = ['image' => ['error' => UPLOAD_ERR_OK, 'name' => 'synthetic.jpg', 'tmp_name' => '/synthetic-not-read.jpg', 'size' => 1000]];
        return $GLOBALS['ocrUploadTestState'] = (object) ['fault' => '', 'logs' => [], 'user' => null, 'rateCalls' => 0, 'discarded' => 0, 'retained' => 0];
    };
    $run = static function (string $method = 'registerExtractId'): array {
        $fiber = new Fiber(static fn() => OroConnectOcrUploadTest\OcrController::$method());
        $result = $fiber->start(); if (!is_array($result) || !$fiber->isSuspended()) throw new RuntimeException('Expected inert response.'); return $result;
    };
    foreach ([5_000_001, 6_000_000] as $size) { $s = $reset(); $_FILES['image']['size'] = $size; $check($run()['status'] === 413 && $s->rateCalls === 0, 'oversized OCR image refused before database-backed throttling'); }
    $s = $reset(); $_FILES = []; $check($run()['status'] === 422 && $s->rateCalls === 0, 'missing image is validation failure');
    $s = $reset(); $_FILES['image']['error'] = UPLOAD_ERR_INI_SIZE; $check($run()['status'] === 413, 'PHP per-file overflow is 413');
    $s = $reset(); $_FILES['image']['name'] = 'synthetic.gif'; $check($run()['status'] === 422, 'unsupported image is 422');
    $s = $reset(); $_POST['id_type'] = []; $check($run()['status'] === 422, 'malformed ID type avoids array-to-string runtime error');
    foreach (['rate', 'storage', 'unexpected', 'ocr'] as $fault) {
        $s = $reset(); $s->fault = $fault; $response = $run();
        $check($response['status'] === ($fault === 'unexpected' ? 500 : 503) && !$response['success'], 'expected outage is 503; unexpected programming exception remains 500');
        $check($response['raw_text'] === '' && !preg_match('/Private|Sensitive|credential|SQL/', json_encode($response)), 'runtime response excludes private diagnostics');
    }
    $s = $reset(); $s->fault = 'empty'; $check($run()['status'] === 422 && $s->discarded === 1, 'unreadable ID permits retake and discards only the owned temporary image');
    $s = $reset(); $s->fault = 'throttle'; $check($run()['status'] === 429, 'OCR rate limit remains enforced');
    $s = $reset(); $_POST['user_id'] = 7; $check($run()['status'] === 400 && $s->rateCalls === 0, 'guest OCR cannot claim account ownership');
    $s = $reset(); $check($run('extractId')['status'] === 401, 'authenticated OCR still requires a session');
    $s = $reset(); $s->user = 7; $_POST['user_id'] = 8; $check($run('extractId')['status'] === 403, 'authenticated OCR preserves account ownership');
    $s = $reset(); $response = $run(); $check($response['status'] === 200 && $response['success'] && $s->discarded === 1 && $s->retained === 0, 'guest extraction succeeds only on confirmed OCR output and deletes its temporary image');
    foreach (['SELFIE PHOTO'=>'document_not_id', 'LANDSCAPE PHOTO'=>'document_not_id', 'PASSPORT'=>'document_unsupported', syntheticIdDocuments()['postal_id']=>'document_type_mismatch', syntheticIdDocuments()['national_id']."\nPOSTAL IDENTITY CARD"=>'document_ambiguous'] as $raw=>$outcome) {
        $s=$reset(); $s->raw=$raw; $response=$run();
        $check($response['status']===422 && !$response['success'] && $s->discarded===1 && $s->retained===0, 'invalid content is 422 and discarded');
        $check($response['document_validation']['outcome']===$outcome && $response['raw_text']==='' && $response['data']['full_name']==='', 'distinct safe refusal with no extracted personal data');
    }
    echo "$checks database-free OCR pipeline checks passed with inert storage/runtime boundaries.\n";
}
