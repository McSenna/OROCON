<?php
declare(strict_types=1);
namespace RegistrationDocumentTest {
    function state(): object { return $GLOBALS['registrationDocumentState']; }
    function error_log(string $message): bool { state()->logs[] = $message; return true; }
    final class IdentityUploadService {
        public function __construct(public string $reference) {}
        public static function inspect(array $file, int $max): array {
            \IdentityUploadService::validateFileEnvelope($file, $max);
            return ['bytes'=>'reviewed synthetic transport boundary'];
        }
        public static function store(array $file, string $bucket): self { state()->stored[]=$bucket; return new self('uploads/'.$bucket.'/owned.png'); }
        public static function resolve(string $ref, string $bucket): ?array {
            if ($ref !== 'uploads/id_verify/owned.png' || $bucket !== 'id_verify') throw new \LogicException('Wrong evidence scope.');
            return state()->unavailable ? null : ['path'=>'/synthetic/operation-owned.png'];
        }
    }
    final class OCRService {
        public static function runOCR(string $path): string {
            if ($path !== '/synthetic/operation-owned.png') throw new \LogicException('Client path was trusted.');
            ++state()->reads;
            if (state()->outage) throw new \OCRRuntimeException('timeout');
            return state()->text;
        }
    }
    final class VerificationService {
        public static function computeRiskLevel(mixed ...$args): string { return 'high_risk'; }
        public static function logTimelineEventStrict(mixed ...$args): void { ++state()->timeline; }
    }
    final class MemoryStatement extends \PDOStatement {
        public function __construct() {}
        public function execute(?array $params=null): bool { state()->rows[]=$params; return true; }
    }
    final class MemoryPdo extends \PDO {
        public function __construct() {}
        public function inTransaction(): bool { return true; }
        public function prepare(string $query, array $options=[]): \PDOStatement|false { ++state()->prepares; return new MemoryStatement(); }
        public function lastInsertId(?string $name=null): string|false { return '17'; }
    }
}
namespace {
    if (PHP_SAPI !== 'cli' || PDO::getAvailableDrivers() !== []) exit(2);
    require_once __DIR__.'/../services/IdentityDocumentValidator.php';
    require_once __DIR__.'/../services/IdentityUploadService.php';
    require_once __DIR__.'/support/SyntheticIdDocuments.php';
    // Real classifier and real registration evidence method; only image IO,
    // native OCR and SQL are inert doubles. No controller/config imports run.
    $source=file_get_contents(__DIR__.'/../services/IdentityDocumentValidator.php');
    eval('namespace RegistrationDocumentTest; use IdentityDocumentException; use IdentityUploadException; use OCRRuntimeException; '.substr($source,strpos($source,'final class IdentityDocumentValidator')));
    $source=file_get_contents(__DIR__.'/../controllers/FaceVerificationController.php');
    eval('namespace RegistrationDocumentTest; use PDO; use Throwable; use RuntimeException; use IdentityUploadException; '.substr($source,strpos($source,'class FaceVerificationController')));
    $checks=0;
    $check=static function(bool $ok,string $label) use (&$checks): void { if (!$ok) throw new RuntimeException('FAIL: '.$label); ++$checks; };
    $reset=static function(string $text,string $type='national_id'): object {
        $image=['error'=>UPLOAD_ERR_OK,'name'=>'synthetic.png','tmp_name'=>'/never-read.png','size'=>1000];
        $_FILES=['selfie'=>$image,'government_id'=>$image];
        $_POST=['id_type'=>$type,'ocr_data'=>json_encode(['full_name'=>'FORGED CLIENT','birthdate'=>'2001-01-01','id_number'=>'FORGED']),
            'recognized_type'=>$type,'document_verified'=>'true','document_validation'=>['outcome'=>'content_recognized']];
        return $GLOBALS['registrationDocumentState']=(object)['text'=>$text,'outage'=>false,'unavailable'=>false,'reads'=>0,'stored'=>[],'prepares'=>0,'rows'=>[],'timeline'=>0,'logs'=>[]];
    };
    $run=static function(): array { $files=[]; return RegistrationDocumentTest\FaceVerificationController::createRegistrationSubmission(new RegistrationDocumentTest\MemoryPdo(),1,null,$files); };
    $refuse=static function(int $status) use ($run,$check): void {
        try { $run(); } catch (IdentityUploadException $e) {
            $s=RegistrationDocumentTest\state();
            $check($e->httpStatus===$status && $s->prepares===0 && $s->rows===[] && $s->timeline===0,'registration refuses before evidence SQL or timeline'); return;
        }
        throw new RuntimeException('Registration bypass accepted.');
    };
    $docs=syntheticIdDocuments();
    foreach ($docs as $type=>$text) {
        $s=$reset($text,$type); $result=$run();
        $fields=json_decode($s->rows[0][4],true,512,JSON_THROW_ON_ERROR);
        $check($s->reads===1 && $s->prepares===1 && $s->timeline===1 && $result['verification_log_id']===17,'server OCR required for '.$type);
        $check($fields['full_name']==='TEST RESIDENT SAMPLE' && !str_contains(json_encode($fields),'FORGED'),'client OCR values never authoritative');
        $check($s->rows[0][5]==='pending','OCR content never confers verified identity');
    }
    foreach (['','SELFIE PHOTO','LANDSCAPE PHOTO','NAME: TEST SAMPLE','PASSPORT'] as $text) { $reset($text); $refuse(422); }
    $reset($docs['national_id'],'postal_id'); $refuse(422);
    $reset($docs['postal_id'],'national_id'); $refuse(422);
    $s=$reset($docs['national_id']); $s->outage=true; $refuse(503);
    $check(!str_contains(implode(' ',$s->logs),'FORGED') && !str_contains(implode(' ',$s->logs),'TEST RESIDENT'),'fixed diagnostic excludes document data');
    $s=$reset($docs['national_id']); $s->unavailable=true; $refuse(503); $check($s->reads===0,'unresolved storage cannot invoke OCR');
    $s=$reset($docs['national_id']); unset($_FILES['government_id']); $refuse(422); $check($s->reads===0,'missing image cannot reuse prior scan or client proof');
    $s=$reset($docs['national_id'],'passport'); $refuse(422); $check($s->reads===0,'unsupported selected type cannot confer authority');
    $s=$reset($docs['national_id']); unset($_POST['id_type']); $refuse(422); $check($s->reads===0,'missing selected type cannot reuse a claimed recognized type');
    echo "$checks database-free real registration document-enforcement checks passed (inert IO only).\n";
}
