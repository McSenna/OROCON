<?php
declare(strict_types=1);
$mode=getenv('OROCONNECT_IDENTITY_TEST_MODE');
if (PHP_SAPI!=='cgi-fcgi' || !in_array($mode,['capture','insert','update','resident','timeline','commit','false_commit','commit_lost','storage','registration','registration_insert','registration_timeline','id_storage','profile_update','ocr','ocr_failure'],true)
    || !str_starts_with($_SERVER['REMOTE_ADDR']??'','phase3d-')) { http_response_code(403); exit; }
require_once __DIR__ . '/../../helpers/func_test_guard.php';
$config=oroconnect_func_boot();
$root=realpath($config['upload_root']); $sessions=realpath((string)ini_get('session.save_path'));
if ($root===false || $sessions===false || dirname($sessions)!==$root || !str_starts_with(basename($sessions),'phase3d_sessions_')) { http_response_code(403); exit; }
require_once __DIR__ . '/../../controllers/FaceVerificationController.php';
require_once __DIR__ . '/../../controllers/ProfileController.php';
require_once __DIR__ . '/../../controllers/OcrController.php';
final class IdentityFaultPdo extends PDO {
    private function reached(): void { file_put_contents((string)ini_get('session.save_path') . '/identity_fault.txt','1'); }
    public function prepare(string $sql,array $options=[]): PDOStatement|false {
        $map=['insert'=>'INSERT INTO face_verification_logs','registration_insert'=>'INSERT INTO face_verification_logs','update'=>'UPDATE users','resident'=>'UPDATE residents','timeline'=>'INSERT INTO verification_timelines','registration_timeline'=>'INSERT INTO verification_timelines','profile_update'=>'UPDATE users SET profile_photo'];
        $needle=$map[getenv('OROCONNECT_IDENTITY_TEST_MODE')]??null;
        if ($needle!==null && str_contains($sql,$needle)) { $this->reached(); throw new RuntimeException('Synthetic identity storage failure.'); }
        return parent::prepare($sql,$options);
    }
    public function commit(): bool {
        $mode=getenv('OROCONNECT_IDENTITY_TEST_MODE');
        if (in_array($mode,['commit','false_commit','commit_lost'],true)) {
            $this->reached();
            if ($mode==='commit_lost') { parent::commit(); }
            if ($mode==='false_commit') { return false; }
            throw new RuntimeException('Synthetic identity commit failure.');
        }
        return parent::commit();
    }
}
$pdo=new IdentityFaultPdo('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',$config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$identity=$pdo->query('SELECT @@port AS port,DATABASE() AS db,@@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
if ((int)$identity['port']!==3307 || $identity['db']!=='oroconnect_func_test'
    || strtolower(str_replace('\\','/',$identity['datadir']))!=='c:/users/user/documents/oroconnect_recovery_isolated_3307/data/') { http_response_code(403); exit; }
$GLOBALS['identityFaultPdo']=$pdo;
class IdentityTestFace extends FaceVerificationController {
    protected static function database(): PDO { return $GLOBALS['identityFaultPdo']; }
    protected static function storeImage(array $image,string $bucket): IdentityUploadService {
        if (getenv('OROCONNECT_IDENTITY_TEST_MODE')==='storage' || (getenv('OROCONNECT_IDENTITY_TEST_MODE')==='id_storage' && $bucket==='id_verify')) {
            file_put_contents((string)ini_get('session.save_path') . '/identity_fault.txt','1');
            throw new IdentityUploadException('Image storage unavailable.',503);
        }
        return parent::storeImage($image,$bucket);
    }
}
class IdentityTestProfile extends ProfileController { protected static function database(): PDO { return $GLOBALS['identityFaultPdo']; } }
class IdentityTestOcr extends OcrController {
    protected static function runOcr(string $path): string {
        if (getenv('OROCONNECT_IDENTITY_TEST_MODE')==='ocr_failure') { throw new RuntimeException('Synthetic OCR failure.'); }
        return "Last Name: SYNTHETIC\nFirst Name: FIXTURE\nMiddle Name: EXAMPLE\nAddress: 123 Test Street\nDate of Birth: 01/01/1990\nID No: 0000-0000-0000-0000";
    }
}
$route=trim((string)($_SERVER['PATH_INFO']??''),'/');
if (str_starts_with($mode,'registration') || $mode==='id_storage') {
    // Exercise the real registration evidence method with a caller-owned
    // transaction and synthetic authenticated user; never bypass email proof
    // in the actual registration route.
    $user=oroconnect_require_session_user_id(); $owned=[];
    try {
        $pdo->beginTransaction(); $made=IdentityTestFace::createRegistrationSubmission($pdo,$user,null,$owned);
        $pdo->rollBack(); foreach ($owned as $image) { $image->discard(); }
        jsonResponse(true,'Synthetic registration evidence validated.',['id'=>$made['verification_log_id']]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); } foreach ($owned as $image) { $image->discard(); }
        jsonResponse(false,'Synthetic registration evidence rejected.',[],422);
    }
}
if ($route==='face/verify') { IdentityTestFace::verify(); }
elseif ($route==='ocr/register-extract-id') { IdentityTestOcr::registerExtractId(); }
elseif ($route==='ocr/extract-id') { IdentityTestOcr::extractId(); }
elseif ($route==='profile/photo' && ($_SERVER['REQUEST_METHOD']??'GET')==='POST') { IdentityTestProfile::uploadPhoto(); }
elseif ($route==='profile/photo/remove') { IdentityTestProfile::removePhoto(); }
else { http_response_code(404); }
