<?php
declare(strict_types=1);
namespace ResidentCreateControllerSpec {
    final class Response extends \RuntimeException {
        public function __construct(public bool $success,public array $data,public int $status) { parent::__construct(); }
    }
    function getDatabase(): \PDO { return $GLOBALS['createControllerPdo']; }
    function oroconnect_require_admin(): array {
        if (!$GLOBALS['createControllerAuthorized']) jsonResponse(false,'Denied.',[],401);
        return ['id'=>7,'role'=>'admin'];
    }
    function jsonResponse(bool $ok,string $message,array $data=[],int $status=200): never { throw new Response($ok,$data,$status); }
    function jsonValidationFailed(string $message,array $errors=[]): never { jsonResponse(false,$message,['errors'=>$errors],422); }
    function file_get_contents(string $path): string|false { return $path==='php://input'?$GLOBALS['createControllerInput']:\file_get_contents($path); }
}
namespace {
    if (PHP_SAPI!=='cli') { http_response_code(403);exit; }
    require_once __DIR__.'/../services/ResidentCreateService.php';
    require_once __DIR__.'/support/ResidentCreateMemoryPdo.php';
    // Execute the actual controller body; substitute only bootstrap/auth/response/input boundaries.
    $source=file_get_contents(__DIR__.'/../controllers/ResidentController.php');
    $source=preg_replace('/\A<\?php/','',$source);
    $source=preg_replace('/^declare\(strict_types=1\);\R/m','',$source);
    $source=preg_replace('/^require_once[^\r\n]*;\R/m','',$source);
    eval('namespace ResidentCreateControllerSpec; use \\ResidentCreateService; use \\ResidentCreateException; use \\ResidentUpdateService; use \\ResidentUpdateException; use \\PDO; use \\PDOException; use \\Throwable; use \\DateTimeImmutable;'.$source);
    $checks=0;
    $check=static function(bool $ok,string $label) use(&$checks): void {
        if (!$ok) throw new RuntimeException('FAIL: '.$label);$checks++;echo 'PASS: '.$label.PHP_EOL;
    };
    $call=static function(ResidentCreateMemoryPdo $db,array $input,bool $authorized=true,string $method='POST'): ResidentCreateControllerSpec\Response {
        $GLOBALS['createControllerPdo']=$db;$GLOBALS['createControllerAuthorized']=$authorized;$GLOBALS['createControllerInput']=json_encode($input,JSON_THROW_ON_ERROR);
        $_SERVER['REQUEST_METHOD']=$method;$_SESSION=['auth_version'=>'0'];
        try { ResidentCreateControllerSpec\ResidentController::createResident(); }
        catch (ResidentCreateControllerSpec\Response $r) { return $r; }
        throw new RuntimeException('Controller failed to respond.');
    };
    $input=['first_name'=>'Synthetic','middle_name'=>'','last_name'=>'Controller','suffix'=>'','address'=>'Synthetic address','purok'=>'Synthetic zone'];
    $db=new ResidentCreateMemoryPdo();$r=$call($db,$input);
    $check($r->status===201 && $r->success && count($db->store->audits)===1,'real create controller uses audited service and returns 201');
    $check(isset($r->data['resident']['update_token']) && $r->data['resident']['user_id']===null,'created row retains listing/edit response contract');
    $db=new ResidentCreateMemoryPdo();$r=$call($db,$input,false);
    $check($r->status===401 && count($db->store->residents)===1977,'unauthenticated controller request creates nothing');
    $r=$call($db,$input,true,'GET');$check($r->status===405 && $db->begins===0,'wrong method rejected before transaction');
    $r=$call($db,$input+['admin_id'=>8]);$check($r->status===422 && isset($r->data['errors']['admin_id']),'client cannot select the administrator actor');
    $db=new ResidentCreateMemoryPdo();$db->store->users[7]['role']='resident';$r=$call($db,$input);
    $check($r->status===403 && $db->store->audits===[],'post-gate demotion is rejected by actual controller/service path');
    $db=new ResidentCreateMemoryPdo();$r=$call($db,array_replace($input,['weight'=>'invalid']));
    $check($r->status===422 && isset($r->data['errors']['weight']),'invalid numeric input returns a field-specific response');
    $db=new ResidentCreateMemoryPdo();$call($db,$input);$r=$call($db,$input);
    $check($r->status===409 && ($r->data['duplicate_warning']??false) && isset($r->data['candidate']['id']),'duplicate response preserves form warning contract');
    $r=$call($db,$input+['allow_duplicate'=>true]);$check($r->status===422 && isset($r->data['errors']['duplicate_reason']),'missing override reason returns field-specific error');
    $r=$call($db,$input+['allow_duplicate'=>true,'duplicate_reason'=>'different_person_same_name']);
    $check($r->status===201 && count($db->store->audits)===2,'explicit override is accepted through the same existing endpoint');
    $db=new ResidentCreateMemoryPdo();$db->fault='audit_false';$r=$call($db,$input);
    $check($r->status===503 && !$r->success && count($db->store->residents)===1977,'audit failure returns safe denial and rolls back');
    $db=new ResidentCreateMemoryPdo();$db->fault='commit_lost';$r=$call($db,$input);
    $check($r->status===503 && ($r->data['review_required']??false) && count($db->store->audits)===1,'uncertain commit asks for review without automatically retrying');
    echo "$checks database-free resident creation controller checks passed.\n";
}
