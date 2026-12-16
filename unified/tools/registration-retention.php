<?php
declare(strict_types=1);
/** Controller-operated CLI, never routed through public HTTP. No schedules,
 * policies, credentials or dispatch gates are supplied/enabled by this tool.
 */
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../backend/config/UnifiedDevelopment.php';
require_once __DIR__.'/../backend/integration/Authorization.php';
require_once __DIR__.'/../backend/services/RegistrationRetention.php';
require_once __DIR__.'/../backend/services/RegistrationGenuineIntakeAuthorization.php';
require_once __DIR__.'/../backend/services/RegistrationIntakeMetadataAsset.php';
try{
    if(($argv[1]??null)==='--check-only'){
        echo json_encode(['status'=>'RETENTION_CODE_PRESENT_NOT_EXECUTED','source_images'=>'owned encrypted-file erasure + durable reservation/tombstone',
            'holds'=>'serialized with deletion and activation','uncertain_completion'=>'same-reservation absence reconciliation only',
            'provider_backup_erasure'=>'requires independently authorized adapter/receipt; NOT_ASSERTED','metadata_audit_retention'=>'new intake/OCR/review and encrypted assessment minimization implemented; consent/legacy/audit schedules remain independent',
            'services_started'=>false,'database_connections'=>0,'deletion_operations'=>0]),PHP_EOL;exit;
    }
    if(count($argv)<7||count($argv)>8||getenv('OROCONNECT_RETENTION_EXECUTION_ENABLED')!=='1')throw new RuntimeException('RETENTION_EXECUTION_DISABLED');
    [$self,$action,$actor,$intake,$evidence,$request]=$argv;
    if(!ctype_digit($actor)||(int)$actor<1||!in_array($action,['erase','purge-metadata','retention_hold','retention_release','consent_withdrawn'],true))throw new RuntimeException('RETENTION_COMMAND_SCOPE');
    $c=UnifiedDevelopment::configuration();if($c['environment']==='isolated-development')throw new RuntimeException('RETENTION_USE_SYNTHETIC_TEST_HARNESS');
    $a=RegistrationRuntimeConfiguration::load($c);$policy=$a['retention'];
    if(($policy['execution_authorized']??null)!==true||$policy['version']!==($argv[6]??null))throw new RuntimeException('RETENTION_APPROVED_POLICY_REQUIRED');
    $db=UnifiedDevelopment::database();$gate=new RegistrationGenuineIntakeAuthorization($c,$a,'retention-operator');
    $authorize=static function(int $actor,string $operation,array $p)use($db):void{
        $list=$operation==='retention_release'?($p['hold_release_user_ids']??[]):($p['worker_user_ids']??[]);
        if(!in_array($actor,$list,true))throw new RuntimeException('RETENTION_OPERATOR_NOT_ASSIGNED');
        $q=$db->prepare("SELECT COUNT(*) FROM users WHERE id=? AND role='admin' AND verification_status='verified'");$q->execute([$actor]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('RETENTION_OPERATOR_NOT_AUTHORIZED');
    };
    $category=$action==='purge-metadata'?'intake_metadata':'source_images';
    $asset=$category==='source_images'?new RegistrationPrivateEvidenceAsset(UnifiedDevelopment::identityCipher()):new RegistrationIntakeMetadataAsset($db,$gate->codec(),new RegistrationKycEvidenceEnvelope(
        RegistrationRuntimeConfiguration::privateBytes($c['kyc_metadata_key_file'],32),$c['kyc_metadata_key_id']),(int)$actor);
    $service=new RegistrationRetention($db,$gate->codec(),static fn(PDO $p)=>UnifiedDevelopment::verifyDatabase($p,$c),$authorize,$policy,$asset,static fn():int=>time(),$category);
    $result=in_array($action,['erase','purge-metadata'],true)?$service->execute((int)$actor,$intake,$evidence,$request):$service->control((int)$actor,$intake,$evidence,$request,$action,$argv[7]??null);
    echo json_encode(['status'=>'RETENTION_OPERATION_RECORDED','result'=>$result,'production_deployment_performed'=>false]),PHP_EOL;
}catch(Throwable $e){$message=$e->getMessage();$safe=preg_match('/^RETENTION_[A-Z0-9_]{1,80}$/D',$message)?$message:'RETENTION_OPERATION_UNCONFIRMED';echo json_encode(['status'=>'STOP_PRESERVE_RESERVATION_RECONCILE_NO_AUTOMATIC_RETRY','code'=>$safe]),PHP_EOL;exit(78);}
