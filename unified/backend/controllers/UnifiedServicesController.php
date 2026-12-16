<?php
declare(strict_types=1);
require_once __DIR__.'/../config/database.php';
require_once __DIR__.'/../helpers/admin.php';
require_once __DIR__.'/../services/RegistrationIntakeJson.php';
require_once __DIR__.'/../services/DocumentFinanceService.php';
require_once __DIR__.'/../services/UnifiedServerAuthority.php';
require_once __DIR__.'/../services/UnifiedAnalytics.php';
require_once __DIR__.'/../services/ServiceAssistant.php';
require_once __DIR__.'/../services/ServiceAssistantRuntime.php';
require_once __DIR__.'/../services/DocumentComplianceService.php';
require_once __DIR__.'/../services/DocumentEligibilityInbox.php';
require_once __DIR__.'/../helpers/rate_limit.php';
require_once __DIR__.'/../services/AppointmentWorkflowService.php';

final class UnifiedServicesController
{
    private static function user(): int
    { $u=oroconnect_current_user();if(!$u)jsonResponse(false,'Sign in required.',[],401);return (int)$u['id']; }
    private static function input(string $operation): array
    {
        // Bounded read BEFORE strict duplicate-key decoder; no request logging.
        $raw=file_get_contents('php://input',false,null,0,RegistrationIntakeJson::MAX_BYTES+1);
        $r=RegistrationIntakeJson::decode($raw===false?'':$raw,$operation,$_SERVER['CONTENT_TYPE']??'');
        if(!$r['valid'])jsonResponse(false,'Invalid request.',['code'=>$r['code'],'errors'=>$r['errors']],$r['http_status']);
        return (array)$r['data'];
    }
    private static function positive(mixed $v): int
    {if(!is_int($v)||$v<1)throw new DocumentWorkflowException('A positive integer request ID is required.');return $v;}
    private static function text(array $v,string $key): string
    {if(!is_string($v[$key]??null))throw new DocumentWorkflowException('The documented text fields are required.');return $v[$key];}
    private static function respond(Closure $work): void
    {
        try{$result=$work();}
        catch(DocumentWorkflowException $e){jsonResponse(false,$e->getMessage(),[],$e->httpStatus);}
        catch(Throwable){jsonResponse(false,'Service operation unconfirmed. Reload its state before any further action.',[],503);}
        jsonResponse(true,'Service state loaded.',$result);
    }
    private static function service(PDO $db): DocumentFinanceService
    {
        $c=UnifiedDevelopment::configuration();
        // Missing configuration still denies settlement. Only admitted private
        // server configuration may install the signed institutional-ledger adapter.
        return new DocumentFinanceService($db,UnifiedServerAuthority::fromConfiguration($c));
    }
    public static function fees(): void
    {self::respond(function(){$actor=self::user();$s=self::service(getDatabase());$rows=[];
        foreach(array_keys(DocumentRequestCatalog::services())as $type)$rows[]=['document_type'=>$type,'fee'=>$s->fee($type)];
        return ['services'=>$rows,'can_configure'=>$s->canConfigureFee($actor),'payment_method'=>'Pay upon pickup','payment_location'=>'Barangay Hall'];});}
    public static function configureFee(): void
    {self::respond(function(){$actor=(int)oroconnect_require_admin()['id'];$v=self::input('finance_fee');return ['fee'=>self::service(getDatabase())->configureFee($actor,self::text($v,'document_type'),$v['amount_centavos']??null,is_string($v['policy_ref']??null)?$v['policy_ref']:'',self::text($v,'operation_id'))];});}
    public static function requester(): void
    {self::respond(function(){$actor=(int)oroconnect_require_admin()['id'];$v=self::input('finance_requester');$db=getDatabase();
        $c=UnifiedDevelopment::configuration();$service=new DocumentComplianceService($db,DocumentServicePolicy::fromConfiguration($c),UnifiedServerAuthority::fromConfiguration($c));
        if(($v['requirements']??null)instanceof stdClass)$v['requirements']=(array)$v['requirements'];
        return $service->recordRequester($actor,self::positive($v['request_id']??null),$v);});}
    public static function receipt(): void
    {self::respond(function(){$actor=(int)oroconnect_require_admin()['id'];$v=self::input('finance_receipt');return ['receipt'=>self::service(getDatabase())->issueReceipt($actor,self::positive($v['request_id']??null),self::text($v,'payment_reference'),self::text($v,'operation_id'))];});}
    public static function eligibility():void
    {self::respond(function(){$actor=(int)oroconnect_require_admin()['id'];$v=self::input('document_eligibility');$db=getDatabase();$c=UnifiedDevelopment::configuration();
        $authority=UnifiedServerAuthority::fromConfiguration($c);$compliance=new DocumentComplianceService($db,DocumentServicePolicy::fromConfiguration($c),$authority);
        return (new DocumentEligibilityService($db,$compliance,$authority,DocumentEligibilityInbox::fromConfiguration($c)))->evaluate($actor,self::positive($v['request_id']??null),self::text($v,'operation_id'));});}
    public static function cashPayment():void
    {self::respond(function(){$actor=(int)oroconnect_require_admin()['id'];$v=self::input('finance_cash_payment');return ['receipt'=>self::service(getDatabase())->recordPhysicalPayment($actor,self::positive($v['request_id']??null),$v['amount_received_centavos']??null,$v['cash_received_confirmed']??null,self::text($v,'operation_id'))];});}
    public static function cashReconcile():void
    {self::respond(function(){$actor=(int)oroconnect_require_admin()['id'];$v=self::input('finance_cash_reconcile');return ['receipt'=>self::service(getDatabase())->recordPhysicalReversal($actor,self::text($v,'receipt_id'),self::text($v,'kind'),self::text($v,'reason_code'),$v['physical_action_confirmed']??null,self::text($v,'operation_id'))];});}
    public static function reconcile(): void
    {self::respond(function(){$actor=(int)oroconnect_require_admin()['id'];$v=self::input('finance_reconcile');return ['receipt'=>self::service(getDatabase())->changeReceipt($actor,self::text($v,'receipt_id'),self::text($v,'kind'),self::text($v,'ledger_reference'),self::text($v,'reason_code'),self::text($v,'operation_id'))];});}
    public static function receipts(): void
    {self::respond(fn()=>['receipts'=>self::service(getDatabase())->receipts(self::user())]);}
    public static function receiptPdf(): void
    {
        try{
            $actor=self::user();$id=self::text($_GET,'receipt_id');$r=self::service(getDatabase())->ownedReceipt($actor,$id);
            require_once __DIR__.'/../services/PaymentRecordPdf.php';
            $private=UnifiedDevelopment::configuration()['private_root'].DIRECTORY_SEPARATOR.'pdf-scratch';
            if(is_link($private)||!is_dir($private)||!is_writable($private))throw new RuntimeException('PRIVATE_PDF_SCRATCH_REQUIRED');
            $body=PaymentRecordPdf::render($r,$private);
            if(strlen($body)>1048576)throw new RuntimeException('PAYMENT_PDF_SIZE_LIMIT');
        }catch(DocumentWorkflowException $e){jsonResponse(false,$e->getMessage(),[],$e->httpStatus);}
        catch(Throwable){jsonResponse(false,'Payment record PDF is unavailable.',[],503);}
        header('Content-Type: application/pdf');header('Cache-Control: private, no-store');
        header('Content-Disposition: attachment; filename="oroconnect-payment-'.$id.'.pdf"');echo $body;exit;
    }
    public static function summary(): void
    {self::respond(function(){$actor=self::user();$id=filter_var($_GET['request_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($id===false)throw new DocumentWorkflowException('A request ID is required.');return self::service(getDatabase())->summary($actor,$id);});}
    public static function documentReview():void
    {self::respond(function(){$actor=self::user();$id=filter_var($_GET['request_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($id===false)throw new DocumentWorkflowException('A request ID is required.');$c=UnifiedDevelopment::configuration();
        return (new DocumentComplianceService(getDatabase(),DocumentServicePolicy::fromConfiguration($c),UnifiedServerAuthority::fromConfiguration($c)))->view($actor,$id);});}
    public static function analytics(): void
    {self::getOnly();self::respond(function(){$actor=(int)oroconnect_require_admin()['id'];return (new UnifiedAnalytics(getDatabase(),self::staffCompatibility()))->dashboard($actor,self::text($_GET,'from'),self::text($_GET,'through'),$_GET);});}
    private static function staffCompatibility():Closure
    {require_once __DIR__.'/../services/OfficialStaffCompatibility.php';return OfficialStaffCompatibility::fromConfiguration(UnifiedDevelopment::configuration());}
    private static function getOnly():void
    {if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET')jsonResponse(false,'Method not allowed.',[],405);}
    public static function transactions():void
    {self::getOnly();self::respond(function(){require_once __DIR__.'/../services/AdministrativeRecordService.php';return (new AdministrativeRecordService(getDatabase(),self::staffCompatibility()))->transactions(self::user(),self::text($_GET,'from'),self::text($_GET,'through'),$_GET);});}
    public static function paymentSummary():void
    {self::getOnly();self::respond(function(){require_once __DIR__.'/../services/AdministrativeRecordService.php';$actor=(int)oroconnect_require_admin()['id'];return (new AdministrativeRecordService(getDatabase(),self::staffCompatibility()))->paymentSummary($actor,self::text($_GET,'from'),self::text($_GET,'through'),$_GET);});}
    public static function residentActivity():void
    {self::getOnly();self::respond(function(){require_once __DIR__.'/../services/AdministrativeRecordService.php';$actor=(int)oroconnect_require_admin()['id'];$id=filter_var($_GET['resident_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false)throw new DocumentWorkflowException('A valid resident reference is required.',422);
        return (new AdministrativeRecordService(getDatabase(),self::staffCompatibility()))->resident($actor,(int)$id,self::text($_GET,'from'),self::text($_GET,'through'),$_GET);});}
    public static function residentUsage():void
    {self::getOnly();self::respond(function(){require_once __DIR__.'/../services/AdministrativeRecordService.php';$actor=(int)oroconnect_require_admin()['id'];$id=filter_var($_GET['resident_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false)throw new DocumentWorkflowException('A valid resident reference is required.',422);
        return (new AdministrativeRecordService(getDatabase(),self::staffCompatibility()))->residentUsage($actor,(int)$id,$_GET);});}
    public static function assistant(): void
    {self::respond(function(){$actor=self::user();$v=self::input('service_assistant');$c=UnifiedDevelopment::configuration();$db=getDatabase();$s=self::service($db);
        if(!oroconnect_rate_limit_allow('orobot',hash('sha256','orobot:'.$actor),12,60,true,true))throw new DocumentWorkflowException('OroBot is receiving too many questions. Please wait a minute.',429);
        $schedule=static function()use($db):array{$date=(new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->format('Y-m-d');$v=AppointmentWorkflowService::settings($db,$date);return array_intersect_key($v,array_flip(['date','policy_configured','start_working_time','end_working_time','is_unavailable']));};
        return ServiceAssistantRuntime::compose($c,$actor,$schedule)->chat(self::text($v,'question'),fn($type)=>$s->fee($type),isset($v['context_service'])?self::text($v,'context_service'):null);});}
}
