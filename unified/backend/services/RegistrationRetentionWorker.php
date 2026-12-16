<?php
declare(strict_types=1);
require_once __DIR__.'/RegistrationIntakeMetadataAsset.php';
require_once __DIR__.'/RegistrationBackupAsset.php';
require_once __DIR__.'/RegistrationGenuineIntakeAuthorization.php';
require_once __DIR__.'/kyc/RegistrationGenuineRuntime.php';

/** Recheck policy, scope and actor immediately at each local asset boundary. */
final class RegistrationRetentionGuardedAsset implements RegistrationRetentionAsset
{
    public function __construct(private readonly RegistrationRetentionAsset $asset,private readonly Closure $admit){}
    public function inspect(array $e):array{($this->admit)();return $this->asset->inspect($e);}
    public function erase(array $r):void{($this->admit)();$this->asset->erase($r);}
    public function absent(array $r):bool{($this->admit)();return $this->asset->absent($r);}
}

/** Operator composition for the EXISTING local erasure engine. No public route,
 * schedule, retention period, provider deletion or institutional approval is
 * supplied. The CLI is limited to separately admitted genuine DEVELOPMENT.
 */
final class RegistrationRetentionWorker
{
    public static function plan(array $c,array $a,string $category,string $action,?int $now=null):array
    {
        $now??=time();$p=$a['retention']??[];$actor=$c['retention_operator_user_id']??null;
        if(($c['environment']??null)!=='genuine-development'||($c['production_enabled']??null)!==false
            ||isset($c['_official_release'])||($p['execution_authorized']??null)!==true
            ||!is_int($p['expires_at']??null)||$p['expires_at']<=$now
            ||!is_int($actor)||$actor<1||!in_array($actor,$a['trial']['reviewer_user_ids']??[],true)
            ||!in_array($category,['source_images','review_metadata','backup'],true)
            ||!in_array($action,['erase','retention_hold','retention_release','consent_withdrawn'],true)
            ||!in_array('registration.retention.'.$action,$c['staff_capabilities'][(string)$actor]??[],true))
            throw new RuntimeException('RETENTION_OPERATOR_ADMISSION_REQUIRED');
        $rule=$p['categories'][$category]??[];
        if(!in_array($rule['trigger']??null,['created','submitted','processed'],true))
            throw new RuntimeException('RETENTION_APPROVED_TRIGGER_REQUIRED');
        RegistrationRetention::due($p,$category,1,1);
        if($category==='backup'){
            $b=$c['registration_backup_inventory']??[];
            if(!is_array($b)||array_keys($b)!==['execution_authorized','inventory_file','inventory_sha256']
                ||$b['execution_authorized']!==true||!is_string($b['inventory_file'])||!is_string($b['inventory_sha256'])
                ||!preg_match('/^[a-f0-9]{64}$/D',$b['inventory_sha256']))throw new RuntimeException('BACKUP_APPROVED_INVENTORY_REQUIRED');
        }
        return ['actor_id'=>$actor,'category'=>$category,'action'=>$action,'policy_version'=>$p['version'],
            'engine_category'=>$category==='review_metadata'?'intake_metadata':$category,
            'policy_sha256'=>hash('sha256',TrustedFactEnvelope::json($p)),
            'provider_backup_erasure'=>'PROVIDER_AND_OTHER_BACKUPS_NOT_ASSERTED'];
    }

    public static function run(PDO $db,array $c,array $a,string $category,string $action,
        string $intake,string $evidence,string $operation,?string $hold=null):array
    {
        $plan=self::plan($c,$a,$category,$action);$actor=$plan['actor_id'];
        $scope=new UnifiedRegistrationDatabaseBoundary($c);$scope->verify($db);
        $boundary=static function(PDO $db)use($scope,$c,$category,$action,$plan):void{
            $current=UnifiedDevelopment::configuration();
            if($current!==$c)throw new RuntimeException('RETENTION_CONFIGURATION_CHANGED');
            $fresh=RegistrationRuntimeConfiguration::load($current);
            if(self::plan($c,$fresh,$category,$action)['policy_sha256']!==$plan['policy_sha256'])
                throw new RuntimeException('RETENTION_POLICY_CHANGED');
            $scope->verify($db);
            if(realpath(oroconnect_uploads_root())!==realpath($c['private_root'].DIRECTORY_SEPARATOR.'private-images'))
                throw new RuntimeException('RETENTION_PRIVATE_STORAGE_REQUIRED');
        };
        $authorize=static function(int $claimed,string $operation,array $policy)use($db,$actor,$boundary):void{
            $boundary($db);
            if($claimed!==$actor)throw new RuntimeException('RETENTION_OPERATOR_MISMATCH');
            $s=$db->prepare("SELECT id FROM users WHERE id=? AND role='admin' AND verification_status='verified'");$s->execute([$actor]);
            if((int)$s->fetchColumn()!==$actor)throw new RuntimeException('RETENTION_OPERATOR_FORBIDDEN');
        };
        $codec=(new RegistrationGenuineIntakeAuthorization($c,$a,'retention-operator'))->codec();
        if($category==='source_images')$asset=new RegistrationPrivateEvidenceAsset(UnifiedDevelopment::identityCipher());
        elseif($category==='backup')$asset=new RegistrationBackupAsset($c['registration_backup_inventory']??[]);
        else{
            $key=RegistrationRuntimeConfiguration::privateBytes($c['kyc_metadata_key_file']??'',32);
            $asset=new RegistrationIntakeMetadataAsset($db,$codec,new RegistrationKycEvidenceEnvelope($key,$c['kyc_metadata_key_id']??''),$actor);
        }
        require_once __DIR__.'/RegistrationRecoveryRuntime.php';
        $journal=RegistrationRecoveryRuntime::journal($c);
        if($category==='source_images')$asset=new RegistrationJournaledRetentionAsset($asset,$journal,$operation);
        $guarded=new RegistrationRetentionGuardedAsset($asset,static fn()=>$authorize($actor,$action,$a['retention']));
        // The database's immutable-row triggers authorize only intake_metadata.
        // Keep the reviewed policy input name, translate its exact rule rather
        // than bypassing those triggers or rewriting old reservation history.
        $enginePolicy=$a['retention'];$engineCategory=$plan['engine_category'];
        if($category==='review_metadata')$enginePolicy['categories'][$engineCategory]=$a['retention']['categories'][$category];
        $worker=new RegistrationRetention($db,$codec,$boundary,$authorize,$enginePolicy,$guarded,static fn():int=>time(),$engineCategory,$journal);
        return $action==='erase'?$worker->execute($actor,$intake,$evidence,$operation)
            :$worker->control($actor,$intake,$evidence,$operation,$action,$hold);
    }
}
