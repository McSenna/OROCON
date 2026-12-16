<?php
declare(strict_types=1);
namespace OroConnectRegistrationScalarTest {
    function jsonResponse(bool $ok,string $message,array $data=[],int $status=200): void { \Fiber::suspend(compact('ok','message','data','status')); }
    function jsonValidationFailed(string $message,array $errors=[],array $data=[],int $status=422): void { jsonResponse(false,$message,$data,$status); }
    function oroconnect_report_controller_exception(\Throwable $e,string $context=''): void { jsonResponse(false,'Internal server error.',[],500); }
    function getDatabase(): \PDO { throw new \LogicException('Database boundary forbidden.'); }
    function oroconnect_is_development(): bool { return false; }
    final class RegistrationEmailOtpService {
        public static function normalizeEmail(mixed $email): string { return is_string($email)?strtolower(trim($email)):''; }
        public static function throttleAllows(string $email): bool { throw new \LogicException('Throttle boundary forbidden.'); }
    }
}
namespace {
    if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) exit(2);
    require_once __DIR__.'/../services/RegistrationNameInput.php';
    $baseline=($argv[1]??'')==='--reviewed-baseline';
    $source=file_get_contents($baseline ? __DIR__.'/../../release-candidates/admin-activity-logs-20261113/backend/controllers/AuthController.php' : __DIR__.'/../controllers/AuthController.php');
    eval('namespace OroConnectRegistrationScalarTest; use PDO; use Throwable; use RuntimeException; use RegistrationNameInput; '.substr($source,strpos($source,'class AuthController')));
    $payload=['first_name'=>'Synthetic','last_name'=>'Resident','email'=>'synthetic@example.invalid','password'=>'synthetic-password','phone_number'=>'09000000000'];
    $checks=0;
    // Model the real API's warning-to-exception boundary, without installing its
    // bootstrap, private security configuration, session or database functions.
    set_error_handler(static function(): never { throw new ErrorException('Internal runtime error.'); });
    try {
        foreach (['phone_number','password','email','address','purok','birthdate','place_of_birth','gender','house_no','id_number'] as $field) {
            foreach ([[],new stdClass()] as $invalid) {
                $_SERVER=['REQUEST_METHOD'=>'POST']; $_POST=array_replace($payload,[$field=>$invalid]);
                $fiber=new Fiber(static fn()=>OroConnectRegistrationScalarTest\AuthController::register());
                $response=$fiber->start();
                if ($baseline) {
                    if ($field!=='phone_number' || $response['status']!==500) throw new RuntimeException('FAIL: reviewed baseline reproduction changed.');
                    echo "Reproduced HTTP 500 for phone_number[] in the reviewed pre-fix controller, with inert dependencies.\n";
                    return;
                }
                if (($response['status']??null)!==422 || array_keys($response['data']['errors']??[])!==[$field]) throw new RuntimeException('FAIL: '.$field.' must be field-specific 422 before any side effect; got '.($response['status']??'none').'.');
                ++$checks;
            }
        }
    } finally { restore_error_handler(); }
    echo "$checks database-free registration scalar/type checks passed with the real warning boundary modeled.\n";
}
