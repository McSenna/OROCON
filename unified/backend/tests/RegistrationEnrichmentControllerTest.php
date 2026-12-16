<?php
declare(strict_types=1);

namespace Phase7cFixController {
    use PDO;
    use Throwable;
    use PDOException;
    use RuntimeException;
    use \ResidentMatchingService;
    use \VerificationService;
    use \ResidentEnrichmentService;
    use \RegistrationSubmissionService;
    final class Response extends \Exception {
        public function __construct(public array $payload,public int $status) { parent::__construct(); }
    }
    function getDatabase(): PDO { return $GLOBALS['registrationModel']; }
    function oroconnect_is_development(): bool { return false; }
    function jsonResponse(bool $ok,string $message,array $data=[],int $status=200): void {
        throw new Response(['success'=>$ok,'data'=>$data],$status);
    }
    function jsonValidationFailed(string $message): void { jsonResponse(false,'',[],422); }
    function oroconnect_report_controller_exception(Throwable $e,string $context): void {
        if ($e instanceof Response) throw $e;
        $GLOBALS['registrationError']=$e;
        jsonResponse(false,'',[],500);
    }
    function json_encode(mixed $value,int $flags=0,int $depth=512): string|false {
        // Intercept the completed response before production writes/flushes its
        // body and exits. Audit serialization uses the ordinary implementation.
        if (is_array($value) && ($value['success']??null)===true && isset($value['data']['user'])) throw new Response($value,200);
        return \json_encode($value,$flags,$depth);
    }
    final class RegistrationEmailOtpService {
        public static function normalizeEmail(mixed $v): string { return \RegistrationEmailOtpService::normalizeEmail($v); }
        public static function throttleAllows(string $v): bool { return true; }
        public static function consumeVerified(PDO $db,string $email,array $input): void {
            if (!$db->proofValid || $db->consumed) throw new RuntimeException('Synthetic proof denied.');
            $db->consumed=true;
        }
    }
    final class RegistrationAutoApprovalPolicy {
        public static function evaluate(array $match,array $submission,array $evidence): array {
            // Exercise real criteria; substitute ONLY the isolated-enable flag.
            // No flag is created and the real normal runtime remains disabled.
            $r=\RegistrationAutoApprovalPolicy::evaluate($match,$submission,$evidence);
            $r['eligible']=$r['pre_identity_criteria_met']; return $r;
        }
    }
    final class FaceVerificationController {
        public static function createRegistrationSubmission(PDO $db,int $id,array $match,array &$files): array {
            if ($db->failure==='evidence') throw new RuntimeException('Injected evidence failure.');
            $db->log=['id'=>303,'user_id'=>$id,'verification_status'=>'pending','matched_resident_id'=>$match['resident_id'],
                'masterlist_match_status'=>$match['status'],'reviewed_at'=>null,'reviewed_by'=>null];
            return ['verification_log_id'=>303,'selfie_path'=>'synthetic/selfie.png','government_id_path'=>'synthetic/id.png'];
        }
    }
}

namespace {
    if (PHP_SAPI!=='cli' || extension_loaded('pdo_mysql')) exit(1);
    require_once __DIR__.'/support/EnrichmentMemoryDatabase.php';
    require_once __DIR__.'/../services/ResidentEnrichmentService.php';
    require_once __DIR__.'/../services/RegistrationSubmissionService.php';
    require_once __DIR__.'/../services/RegistrationEmailOtpService.php';
    require_once __DIR__.'/../services/RegistrationAutoApprovalPolicy.php';
    require_once __DIR__.'/../services/RegistrationNameInput.php';
    require_once __DIR__.'/../services/RegistrationMasterlistLock.php';
    final class RegistrationControllerModel extends EnrichmentMemoryDatabase {
        public bool $consumed=false;
        public bool $proofValid=true;
        public string $failure='';
        public array $submission=[];
        public bool $committed=false;
        private array $extras=[];
        public function getAttribute(int $attribute): mixed { return match($attribute){PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_PERSISTENT=>false,default=>null}; }
        private int $insertId=0;
        public function __construct() {
            $this->transaction=false; $this->user=[]; $this->log=[];
            $this->resident=array_replace($this->resident,['user_id'=>null,'first_name'=>'Synthetic','middle_name'=>'Only',
                'last_name'=>'Applicant','suffix'=>'III','purok'=>'Purok 1']);
        }
        public function beginTransaction(): bool { $this->extras=[$this->consumed,$this->submission]; return parent::beginTransaction(); }
        public function rollBack(): bool { [$this->consumed,$this->submission]=$this->extras; return parent::rollBack(); }
        public function commit(): bool { if ($this->failure==='commit') return false; $this->committed=true; return parent::commit(); }
        public function lastInsertId(?string $name=null): string|false { return (string)$this->insertId; }
        public function run(string $sql,array $p): array {
            $sql=preg_replace('/\s+/',' ',trim($sql));
            $p=array_combine(array_map(static fn($k)=>ltrim((string)$k,':'),array_keys($p)),array_values($p));
            // RegistrationTransaction + RegistrationMasterlistLock named locks, and RegistrationIntakeActivationGuard (no new-intake membership).
            if ($sql==='SELECT DATABASE()') return [['db'=>'oroconnect_synthetic']];
            if (str_starts_with($sql,'SELECT GET_LOCK(') || str_starts_with($sql,'SELECT RELEASE_LOCK(')) return [['ok'=>'1']];
            if (str_starts_with($sql,'SELECT id FROM registration_intakes WHERE user_id=?')) return [];
            if (str_starts_with($sql,'SELECT id FROM users WHERE email')) return $this->user ? [$this->user] : [];
            if (str_starts_with($sql,'SELECT id, user_id, first_name, middle_name, last_name, suffix,')) return [$this->resident];
            if (str_starts_with($sql,'INSERT INTO users ')) {
                preg_match('/INSERT INTO users \(([^)]+)\) VALUES \(([^)]+)\)/',$sql,$m);
                $columns=array_map('trim',explode(',',$m[1])); $values=array_map('trim',explode(',',$m[2]));
                $this->user=['id'=>101,'verification_status'=>'unverified'];
                foreach ($columns as $i=>$c) $this->user[$c]=str_starts_with($values[$i],':') ? $p[substr($values[$i],1)] : trim($values[$i],"'");
                $this->insertId=101; return [];
            }
            if (str_starts_with($sql,'INSERT INTO residents ')) { $this->writes[]='online_profile'; return []; }
            if (str_starts_with($sql,'SELECT user_id FROM face_verification_logs')) return [['user_id'=>$this->log['user_id']]];
            if (str_starts_with($sql,'INSERT INTO registration_submissions')) { $this->submission=$p; $this->insertId=505; return []; }
            if (str_starts_with($sql,'SELECT submitted_name, first_name, middle_name,')) return [$this->submission];
            if (str_starts_with($sql,'SELECT id, user_id, masterlist_status, record_source')) return [$this->resident];
            if (str_starts_with($sql,'SELECT id FROM residents WHERE user_id')) return $this->resident['user_id']===$p['user_id'] ? [$this->resident] : [];
            if (str_starts_with($sql,'UPDATE residents SET user_id =')) { $this->resident['user_id']=$p['user_id']; return []; }
            if (str_starts_with($sql,"UPDATE face_verification_logs SET verification_status = 'auto_approved'")) {
                $this->log['verification_status']='auto_approved'; $this->log['reviewed_at']='2026-10-20 00:00:00'; return [];
            }
            if (str_starts_with($sql,"UPDATE users SET verification_status = 'verified'")) {
                $this->user['verification_status']='verified'; return [];
            }
            if (str_starts_with($sql,'INSERT INTO admin_action_audit_logs') && $this->failure==='final_audit') throw new RuntimeException('Injected final audit failure.');
            return parent::run($sql,$p);
        }
    }
    // Execute the unchanged controller body with only bootstrap/platform seams
    // substituted. No application DB configuration, images, HTTP or mail loads.
    $source=file_get_contents(__DIR__.'/../controllers/AuthController.php');
    $source=preg_replace('/^<\?php\s*|^declare\(strict_types=1\);\s*|^require_once[^\n]*\n/m','',$source);
    eval('namespace Phase7cFixController; use PDO; use PDOException; use Throwable; use RuntimeException; use \\ResidentMatchingService; use \\VerificationService; use \\ResidentEnrichmentService; use \\RegistrationSubmissionService; use \\RegistrationNameInput; use \\RegistrationMasterlistLock;'.$source);
    $checks=0;
    $check=static function(bool $ok,string $label) use(&$checks): void { if (!$ok) throw new RuntimeException('FAIL: '.$label); ++$checks; echo 'PASS: '.$label.PHP_EOL; };
    $call=static function(RegistrationControllerModel $db,bool $mismatch=false): \Phase7cFixController\Response {
        $GLOBALS['registrationModel']=$db; unset($GLOBALS['registrationError']);
        $_SERVER['REQUEST_METHOD']='POST';
        $_POST=['first_name'=>'Synthetic','middle_name'=>'Only','last_name'=>$mismatch?'Applicanx':'Applicant','suffix'=>'III',
            'email'=>'synthetic-controller@example.invalid','password'=>bin2hex(random_bytes(16)),'phone_number'=>'09000000000',
            'purok'=>'Purok 99','address'=>'Synthetic proposed address','id_type'=>'national_id'];
        try { \Phase7cFixController\AuthController::register(); }
        catch (\Phase7cFixController\Response $r) { return $r; }
        throw new RuntimeException('No controller response.');
    };
    $db=new RegistrationControllerModel(); $r=$call($db,true);
    $check($r->status===200 && $db->committed, 'mismatch registration commits in the controller model');
    $check($db->user['verification_status']==='pending' && $r->payload['data']['user']['verification_status']==='pending', 'pending response equals the explicitly persisted pending status');
    $check($db->resident['user_id']===null && $db->resident['verification_status']==='pending', 'mismatch does not claim or approve masterlist resident');
    $db=new RegistrationControllerModel(); $r=$call($db);
    $check($r->status===200 && $db->committed && $db->user['verification_status']==='verified', 'exact registration executes name-only approval and real enrichment through commit');
    $check($db->resident['user_id']===101 && $db->resident['verification_status']==='pending' && $db->resident['address']===null, 'exact registration links without promoting identity or applying applicant fields');
    $check($db->consumed && count($db->history)===1 && $db->history[1]['applied']===0 && count($db->reviews)===2, 'proof boundary and registration/enrichment audits join the same transaction');
    foreach (['evidence','final_audit','commit','enrichment_audit'] as $failure) {
        $db=new RegistrationControllerModel(); $db->failure=$failure; $db->failAudit=$failure==='enrichment_audit';
        $r=$call($db);
        $check($r->status===500 && !$db->committed && !$db->consumed && $db->user===[] && $db->resident['user_id']===null && $db->history===[] && $db->reviews===[] && $db->submission===[], $failure.' rolls back the controller model account/link/proof/history');
    }
    $db=new RegistrationControllerModel(); $db->proofValid=false; $r=$call($db);
    $check($r->status===422 && !$db->committed && $db->user===[] && $db->history===[], 'missing email proof never reaches account or enrichment creation');
    $check(RegistrationAutoApprovalPolicy::AUTOMATIC_APPROVAL_ENABLED===false && !RegistrationAutoApprovalPolicy::isEnabled(), 'real normal-runtime automatic approval remains disabled');
    echo "$checks database-free controller checks passed; transport, proof storage and enablement are controlled boundaries.\n";
}
