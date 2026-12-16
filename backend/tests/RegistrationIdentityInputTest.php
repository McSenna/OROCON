<?php
declare(strict_types=1);
namespace OroConnectRegistrationIdentityTest {
    final class IdentityUploadService {
        public static function inspect(array $file, int $max): array { \IdentityUploadService::validateFileEnvelope($file, $max); return ['bytes' => 'synthetic']; }
        public static function store(array $image, string $bucket): self { throw new \RuntimeException('Stopped before real storage.'); }
    }
    final class MemoryPdo extends \PDO {
        public function __construct() {}
        public function inTransaction(): bool { return true; }
        public function prepare(string $query, array $options = []): \PDOStatement|false { throw new \LogicException('No database access permitted.'); }
    }
}
namespace {
    if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) exit(2);
    require_once __DIR__ . '/../services/IdentityUploadService.php';
    // Evaluate only the reviewed class declaration, with all external storage
    // doubled. No configuration imports, database rows or real files are used.
    $source = file_get_contents(__DIR__ . '/../controllers/FaceVerificationController.php');
    $at = strpos($source, 'class FaceVerificationController');
    if ($at === false) throw new RuntimeException('Reviewed controller missing.');
    eval('namespace OroConnectRegistrationIdentityTest; use PDO; use Throwable; use RuntimeException; use IdentityUploadException; ' . substr($source, $at));
    $checks = 0;
    $reset = static function (): void {
        $image = ['error' => UPLOAD_ERR_OK, 'name' => 'synthetic.jpg', 'size' => 1000, 'tmp_name' => '/synthetic-never-read.jpg'];
        $_FILES = ['selfie' => $image, 'government_id' => $image];
        $_POST = ['id_type' => 'national_id', 'ocr_data' => '{"full_name":"Synthetic Resident"}'];
    };
    $expect = static function (int $status) use (&$checks): void {
        try { OroConnectRegistrationIdentityTest\FaceVerificationController::createRegistrationSubmission(new OroConnectRegistrationIdentityTest\MemoryPdo(), 1); }
        catch (IdentityUploadException $e) { if ($e->httpStatus !== $status) throw new RuntimeException('Unexpected status.'); ++$checks; return; }
        throw new RuntimeException('Invalid identity payload accepted.');
    };
    foreach (['selfie', 'government_id'] as $field) {
        $reset(); $_FILES[$field] = 'not a file'; $expect(422);
        $reset(); unset($_FILES[$field]); $expect(422);
        $reset(); $_FILES[$field]['size'] = 4_000_001; $expect(413);
    }
    $reset(); $_POST['id_type'] = []; $expect(422);
    $reset(); $_POST['ocr_data'] = []; $expect(422);
    foreach (['full_name', 'address', 'birthdate', 'id_number'] as $field) { $reset(); $_POST['ocr_data'] = json_encode([$field => []]); $expect(422); }
    $reset();
    try { OroConnectRegistrationIdentityTest\FaceVerificationController::createRegistrationSubmission(new OroConnectRegistrationIdentityTest\MemoryPdo(), 1); }
    catch (RuntimeException $e) { if ($e->getMessage() !== 'Stopped before real storage.') throw $e; ++$checks; }
    echo "$checks database-free registration identity-input checks passed.\n";
}
