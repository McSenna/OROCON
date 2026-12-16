<?php
declare(strict_types=1);
require_once __DIR__.'/BasicRegistrationPrivatePolicy.php';
require_once __DIR__.'/BasicRegistrationProductionRuntime.php';
require_once __DIR__.'/RegistrationRetentionWorker.php';
require_once __DIR__.'/RegistrationRecoveryRuntime.php';

/** Private operator for approved BASIC evidence minimization. No public route,
 * timer, default duration, biometric dependency or automatic erasure schedule.
 * Backup, consent, decision and audit expiry remain separately governed; this
 * operator cannot delete accounts/Masterlist rows or issue provider deletions.
 */
final class BasicRegistrationRetentionWorker
{
    public static function plan(array $c,array $a,string $category,string $action,?int $now=null):array
    {
        $now??=time();$p=$a['retention']??[];$actor=$c['retention_operator_user_id']??null;
        if(($c['environment']??null)!=='official-release'||($c['release_scope']??null)!==BasicRegistrationProductionPolicy::SCOPE
            ||($c['production_enabled']??null)!==true||($c['biometric_processing_authorized']??null)!==false
            ||($c['automatic_account_activation_authorized']??null)!==false
            ||!is_int($actor)||$actor<1||!in_array($actor,$a['basic']['reviewer_ids']??[],true)
            ||!in_array($action,['initialize','erase','retention_hold','retention_release','consent_withdrawn'],true)
            ||!in_array('basic_registration.retention.'.$action,$c['staff_capabilities'][(string)$actor]??[],true)
            ||($c['registration_recovery']['execution_authorized']??null)!==true
            ||($c['registration_recovery']['journal']['execution_authorized']??null)!==true)
            throw new RuntimeException('BASIC_RETENTION_OPERATOR_FORBIDDEN');
        if($action==='initialize')return ['actor_id'=>$actor,'action'=>$action,'category'=>'journal','engine_policy'=>null];
        if(($p['execution_authorized']??null)!==true||!is_int($p['expires_at']??null)||$p['expires_at']<=$now)
            throw new RuntimeException('BASIC_RETENTION_EXECUTION_NOT_APPROVED');
        $engine=match($category){'identity_documents'=>'source_images','ocr_results','revisions'=>'intake_metadata','manual_face_photos'=>'manual_face_photos',default=>null};
        if($engine===null)throw new RuntimeException('BASIC_RETENTION_CATEGORY_NOT_SUPPORTED');
        $rule=$p['categories'][$category]??[];
        if($category==='manual_face_photos'&&($rule['trigger']??null)==='processed')
            throw new RuntimeException('BASIC_PHOTO_HAS_NO_AUTOMATED_PROCESSING_EVENT');
        if(!in_array($rule['trigger']??null,['created','submitted','processed','manual_decision'],true)
            ||!is_string($rule['deletion_authority']??null)||trim($rule['deletion_authority'])==='')
            throw new RuntimeException('BASIC_RETENTION_APPROVED_RULE_REQUIRED');
        if($engine==='intake_metadata'&&($p['categories']['ocr_results']??null)!==($p['categories']['revisions']??null))
            throw new RuntimeException('BASIC_RETENTION_COMBINED_METADATA_RULE_REQUIRED');
        $policy=['version'=>$p['version']??null,'execution_authorized'=>true,'expire_active_cases'=>false,'categories'=>[$engine=>$rule]];
        RegistrationRetention::due($policy,$engine,1,1);
        return ['actor_id'=>$actor,'action'=>$action,'category'=>$category,'engine_category'=>$engine,
            'policy_sha256'=>hash('sha256',RegistrationIntakePersistenceData::json($p)),'engine_policy'=>$policy];
    }
    /** Immutable final manual decision for THIS revision only, never a mutable
     * user/account timestamp or a fabricated processing date. */
    public static function manualDecisionEvent(PDO $db,array $e):?string
    {
        $q=$db->prepare("SELECT completed_at FROM registration_intake_operations WHERE intake_id=? AND revision=? AND action='basic_manual_review' AND status='succeeded' AND result_code IN ('basic_manually_approved','basic_manually_rejected') ORDER BY id LIMIT 2");
        $q->execute([$e['intake_id'],$e['revision']]);$rows=$q->fetchAll(PDO::FETCH_COLUMN);
        if(count($rows)!==1||!is_string($rows[0])||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?$/D',$rows[0]))return null;
        return $rows[0];
    }
    public static function run(PDO $db,BasicRegistrationPrivatePolicy $policy,string $category,string $action,
        string $intake,string $evidence,string $operation,?string $hold=null):array
    {
        if(PHP_SAPI!=='cli'||getenv('OROCONNECT_BASIC_RETENTION_EXECUTION_ENABLED')!=='1'
            ||!defined('OROCONNECT_UNIFIED_ACTIVE')||OROCONNECT_UNIFIED_ACTIVE!==true)throw new RuntimeException('BASIC_RETENTION_PRIVATE_CLI_ONLY');
        $c=$policy->configuration();$a=$policy->artifacts();$plan=self::plan($c,$a,$category,$action);$actor=$plan['actor_id'];
        $boundary=static function(PDO $db)use($policy,$c,$a,$category,$action,$actor):void{
            $fresh=BasicRegistrationPrivatePolicy::fromServer();
            if($fresh->configuration()!==$c||$fresh->release()!==$policy->release()||$fresh->artifacts()!==$a)
                throw new RuntimeException('BASIC_RETENTION_POLICY_CHANGED');
            self::plan($c,$a,$category,$action);UnifiedDevelopment::verifyDatabase($db,$c);
            if(!BasicRegistrationProductionRuntime::storageBound($c,oroconnect_uploads_root()))throw new RuntimeException('BASIC_RETENTION_STORAGE_CHANGED');
            $q=$db->prepare("SELECT id FROM users WHERE id=? AND role='admin' AND verification_status='verified'");$q->execute([$actor]);
            if((int)$q->fetchColumn()!==$actor)throw new RuntimeException('BASIC_RETENTION_OPERATOR_FORBIDDEN');
        };
        $boundary($db);$journal=RegistrationRecoveryRuntime::journal($c);
        if($action==='initialize'){$journal->initialize();return ['status'=>'BASIC_RECOVERY_JOURNAL_INITIALIZED','checkpoint'=>$journal->snapshot(),'files_erased'=>0];}
        $journal->snapshot();
        $codec=BasicRegistrationProductionRuntime::codecForArtifacts($a);
        $authorize=static function(int $claimed,string $action,array $p)use($actor,$boundary,$db):void{
            if($claimed!==$actor)throw new RuntimeException('BASIC_RETENTION_OPERATOR_FORBIDDEN');$boundary($db);
        };
        if(in_array($plan['engine_category'],['source_images','manual_face_photos'],true)){
            $key=RegistrationRuntimeConfiguration::privateBytes($c['identity_key_file'],32);
            if(strlen($key)!==32||!hash_equals($c['identity_key_sha256'],hash('sha256',$key)))throw new RuntimeException('BASIC_PRIVATE_IDENTITY_KEY_CHANGED');
            $asset=new RegistrationJournaledRetentionAsset(new RegistrationPrivateEvidenceAsset(new IdentityEvidenceCipher($key,$c['identity_key_id'])),$journal,$operation);unset($key);
        }else $asset=new RegistrationIntakeMetadataAsset($db,$codec,null,$actor);
        $asset=new RegistrationRetentionGuardedAsset($asset,static fn()=>$authorize($actor,$action,$plan['engine_policy']));
        $event=static fn(PDO $db,string $trigger,array $e):?string=>$trigger==='manual_decision'?self::manualDecisionEvent($db,$e):null;
        $worker=new RegistrationRetention($db,$codec,$boundary,$authorize,$plan['engine_policy'],$asset,static fn():int=>time(),$plan['engine_category'],$journal,$event,$plan['engine_category']==='manual_face_photos');
        return $action==='erase'?$worker->execute($actor,$intake,$evidence,$operation):$worker->control($actor,$intake,$evidence,$operation,$action,$hold);
    }
}
