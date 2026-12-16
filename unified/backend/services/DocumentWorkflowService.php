<?php
declare(strict_types=1);
require_once __DIR__ . '/DocumentWorkflowException.php';
require_once __DIR__ . '/DocumentQueueService.php';
require_once __DIR__ . '/DocumentRequestCatalog.php';
require_once __DIR__ . '/VerificationService.php';
require_once __DIR__ . '/DocumentFinanceService.php';
require_once __DIR__ . '/DocumentComplianceService.php';

final class DocumentWorkflowService
{
    /**
     * Statement-consistent, read-only history. Scope is chosen by the server's
     * authenticated route, never by a submitted owner or administrator flag.
     * The log has no public notes: do not join private notes or audit metadata.
     */
    public static function statusHistory(PDO $pdo,int $actorId,int $requestId,bool $administrator): array
    {
        if ($requestId<1) throw new DocumentWorkflowException('A valid request_id is required.');
        $params=['actor_id'=>$actorId,'request_id'=>$requestId];
        $scope='';
        if (!$administrator) { $scope=' AND dr.user_id=:owner_id';$params['role']='resident';$params['owner_id']=$actorId; }
        $viewerScope=$administrator
            ? 'JOIN users viewer ON viewer.id=:actor_id AND viewer.role=\'admin\''
            : 'JOIN users viewer ON viewer.id=:actor_id AND viewer.role=:role AND viewer.verification_status=\'verified\'';
        $stmt=$pdo->prepare(
            'SELECT dr.id AS request_id,dr.status AS current_status,
                    log.id AS event_id,log.previous_status AS event_previous_status,
                    log.new_status AS event_status,log.created_at AS event_created_at
             FROM document_requests dr
             '.$viewerScope.'
             LEFT JOIN document_request_status_log log ON log.document_request_id=dr.id
             WHERE dr.id=:request_id'.$scope.'
             ORDER BY log.created_at ASC,log.id ASC'
        );
        if (!$stmt || !$stmt->execute($params)) throw new RuntimeException('Document history read failed.');
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        // Foreign, deleted and absent requests deliberately have the same response.
        if ($rows===[]) throw new DocumentWorkflowException('Document request not found.',404);
        $events=[];
        foreach ($rows as $row) {
            if ($row['event_id']===null) continue;
            $events[]=['id'=>(string)$row['event_id'],'previous_status'=>$row['event_previous_status'],
                'status'=>(string)$row['event_status'],'created_at'=>(string)$row['event_created_at']];
        }
        $current=(string)$rows[0]['current_status'];
        return ['request_id'=>$requestId,'current_status'=>$current,'history'=>$events,
            'history_matches_current_status'=>$events!==[] && $events[count($events)-1]['status']===$current];
    }

    public static function residentOwnsSubmission(int $sessionUserId,int $submittedUserId): bool
    {
        return $sessionUserId>0 && $submittedUserId===$sessionUserId;
    }

    public static function shouldNotifySubmission(array $result,mixed $userId): bool
    {
        return empty($result['replayed']) && filter_var($userId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])!==false;
    }

    public static function canTransition(string $from,string $to): bool
    {
        if ($from===$to) { return true; }
        $allowed=['pending'=>['in_progress','approved','rejected'],'in_progress'=>['approved','rejected','ready_for_pickup'],
            'approved'=>['ready_for_pickup'],'rejected'=>[],'ready_for_pickup'=>['released'],'released'=>[]];
        return in_array($to,$allowed[$from]??[],true);
    }

    private static function transaction(PDO $pdo,callable $work): array
    {
        $owns=!$pdo->inTransaction();
        if ($owns) {
            if ($pdo->beginTransaction()!==true) { throw new RuntimeException('Document transaction could not be started.'); }
        } elseif ($pdo->exec('SAVEPOINT oc11_document')===false) {
            throw new RuntimeException('Document transaction savepoint could not be created.');
        }
        try {
            $result=$work();
            if ($owns) {
                if ($pdo->commit()!==true) { throw new RuntimeException('Document transaction commit could not be confirmed.'); }
            } elseif ($pdo->exec('RELEASE SAVEPOINT oc11_document')===false) {
                throw new RuntimeException('Document transaction savepoint release could not be confirmed.');
            }
            return $result;
        } catch (Throwable $e) {
            if (!$pdo->inTransaction()) {
                throw new RuntimeException('Document transaction ended before rollback could be confirmed.',0,$e);
            }
            if ($owns) {
                if ($pdo->rollBack()!==true) { throw new RuntimeException('Document transaction rollback was not acknowledged.',0,$e); }
            } else {
                if ($pdo->exec('ROLLBACK TO SAVEPOINT oc11_document')===false
                    || $pdo->exec('RELEASE SAVEPOINT oc11_document')===false) {
                    throw new RuntimeException('Document transaction savepoint rollback was not acknowledged.',0,$e);
                }
            }
            throw $e;
        }
    }

    private static function actor(PDO $pdo,int $id,string $role,?Closure $preservedStaff=null): array
    {
        $s=$pdo->prepare('SELECT id,role,verification_status FROM users WHERE id=:id'.self::lock($pdo));
        $s->execute(['id'=>$id]); $actor=$s->fetch(PDO::FETCH_ASSOC);
        // Same narrow legacy-staff mapping as AppointmentWorkflowService: only the
        // observed admin under the pinned private release. Not KYC or financial
        // authority; release/fee/receipt checks keep their own verified-actor rules.
        $candidate=$role==='admin'&&$id===1&&$actor&&$actor['role']==='admin'&&$actor['verification_status']==='unverified';
        if($candidate&&$preservedStaff===null&&defined('OROCONNECT_UNIFIED_ACTIVE')&&OROCONNECT_UNIFIED_ACTIVE===true){
            require_once __DIR__.'/OfficialStaffCompatibility.php';
            $preservedStaff=OfficialStaffCompatibility::fromConfiguration(UnifiedDevelopment::configuration());
        }
        $legacyAdmin=$candidate&&$preservedStaff!==null&&$preservedStaff($id,$actor)===true;
        if (!$actor || $actor['role']!==$role || ($actor['verification_status']!=='verified'&&!$legacyAdmin)) {
            throw new DocumentWorkflowException('This account cannot perform this document action.',403);
        }
        return $actor;
    }
    private static function lock(PDO $pdo):string
    {return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';}

    private static function request(PDO $pdo,int $id): array
    {
        $s=$pdo->prepare('SELECT id,user_id,resident_id,request_source,created_by,document_type,purpose,status,created_at,updated_at FROM document_requests WHERE id=:id');
        $s->execute(['id'=>$id]); $row=$s->fetch(PDO::FETCH_ASSOC);
        if (!$row) { throw new DocumentWorkflowException('Document request not found.',404); }
        return $row;
    }

    public static function create(PDO $pdo,int $actorId,int $userId,?int $residentId,string $type,string $purpose,array $business,string $source,mixed $requestKey=null,mixed $purposeCode=null,mixed $customPurpose=null,mixed $expectedFeeVersion=null,mixed $expectedPolicyPin=null,?DocumentComplianceService $testCompliance=null): array
    {
        if($type==='Barangay Business Clearance'){
            $limits=['application_type'=>7,'business_name'=>255,'business_location'=>500,'owner_manager'=>255,'postal_address'=>500];
            if(array_diff(array_keys($business),array_keys($limits))!==[])throw new DocumentWorkflowException('Unsupported business details.',422);
            foreach($limits as $field=>$max)if(!is_string($business[$field]??null)||preg_match('//u',$business[$field])!==1||trim($business[$field])===''||mb_strlen($business[$field])>$max)throw new DocumentWorkflowException('Complete the required business details.',422,['missing_fields'=>[$field]]);
            if(!in_array($business['application_type'],['new','renewal'],true))throw new DocumentWorkflowException('Select new or renewal.',422);
        }elseif($business!==[])throw new DocumentWorkflowException('Business information does not apply to this service.',422);
        if (!in_array($source,['online','walk_in'],true)) {
            throw new DocumentWorkflowException('Invalid document request source.');
        }
        $purposeResult=DocumentRequestCatalog::resolvePurpose($type,$purposeCode,$customPurpose);
        if (!$purposeResult['ok'] || $purposeResult['purpose']===null || $purpose!==$purposeResult['purpose']) {
            throw new DocumentWorkflowException($purposeResult['error']??'Purpose does not match the selected document service.');
        }
        if ($requestKey!==null && (!is_string($requestKey) || preg_match('/^[A-Za-z0-9_-]{16,128}$/D',$requestKey)!==1)) {
            throw new DocumentWorkflowException('Invalid request retry identifier.');
        }
        if($expectedFeeVersion!==null && (!is_string($expectedFeeVersion)||!preg_match('/^[a-f0-9]{32}$/D',$expectedFeeVersion))) {
            throw new DocumentWorkflowException('A valid fee quote version is required.');
        }
        // The actor row serializes creates for this resident (or walk-in admin).
        // A new transaction's first consistent read follows that actor lock, so
        // prior same-actor commits are visible without empty-range gap locks.
        // An outer transaction may already have an older snapshot: retain its
        // current locking reads and existing savepoint contract.
        $rangeLock=$pdo->inTransaction()?self::lock($pdo):'';
        return self::transaction($pdo,static function() use($pdo,$actorId,$userId,$residentId,$type,$purpose,$business,$source,$requestKey,$rangeLock,$expectedFeeVersion,$expectedPolicyPin,$testCompliance): array {
            self::actor($pdo,$actorId,$source==='online'?'resident':'admin');
            if ($source==='online') {
                if (!self::residentOwnsSubmission($actorId,$userId)) { throw new DocumentWorkflowException('Cannot submit for another account.',403); }
                if (VerificationService::hasNameOnlyApproval($pdo,$actorId)) {
                    throw new DocumentWorkflowException('Additional identity verification is required before requesting this service.',403);
                }
                $s=$pdo->prepare('SELECT id FROM residents WHERE user_id=:id LIMIT 1'.self::lock($pdo));
                $s->execute(['id'=>$actorId]); $id=$s->fetchColumn(); $residentId=$id===false?null:(int)$id;
            } else {
                $s=$pdo->prepare('SELECT id,user_id,masterlist_status FROM residents WHERE id=:id'.self::lock($pdo));
                $s->execute(['id'=>$residentId]); $resident=$s->fetch(PDO::FETCH_ASSOC);
                if (!$resident) { throw new DocumentWorkflowException('Resident not found.',404); }
                if ($resident['masterlist_status']!=='active') { throw new DocumentWorkflowException('Resident is not active.'); }
                $userId=(int)($resident['user_id']??0);
            }
            $s=$pdo->prepare('SELECT name FROM document_types WHERE name=:name AND is_active=1'.self::lock($pdo));
            $s->execute(['name'=>$type]); $canonical=$s->fetchColumn();
            if ($canonical===false) { throw new DocumentWorkflowException('This document type is no longer active.'); }
            $type=(string)$canonical; ksort($business);
            $fee=(new DocumentFinanceService($pdo))->fee($type,true);
            if ($fee===null) {
                throw new DocumentWorkflowException('The approved fee schedule is not configured. Ask the office before submitting this service.',409);
            }
            $payload=[$source,$userId,$residentId,$type,trim($purpose),$business];
            if($expectedFeeVersion!==null)$payload[]=$expectedFeeVersion;
            if($expectedPolicyPin!==null)$payload[]=$expectedPolicyPin;
            $payloadHash=hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR));
            $keyHash=$requestKey===null?null:hash('sha256',$requestKey);
            if ($keyHash!==null) {
                $s=$pdo->prepare("SELECT metadata_json FROM admin_action_audit_logs WHERE actor_user_id=:id AND action_type='document_request_created' ORDER BY id DESC".$rangeLock);
                $s->execute(['id'=>$actorId]);
                foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $json) {
                    $entry=json_decode((string)$json,true);
                    if (($entry['request_key_hash']??null)!==$keyHash) { continue; }
                    if (($entry['payload_hash']??null)!==$payloadHash) { throw new DocumentWorkflowException('This retry identifier belongs to different request details.',409); }
                    return ['request'=>self::request($pdo,(int)$entry['request_id']),'replayed'=>true];
                }
            }
            // A genuine retry keeps its ORIGINAL snapshot even after a fee change.
            // Only a new request must match the currently reviewed quote.
            if(defined('OROCONNECT_UNIFIED_ACTIVE')&&OROCONNECT_UNIFIED_ACTIVE===true&&$expectedFeeVersion===null)throw new DocumentWorkflowException('Review the current fee quote before submitting.',409);
            if($expectedFeeVersion!==null && !hash_equals($fee['id'],$expectedFeeVersion)) {
                throw new DocumentWorkflowException('The fee quote changed. Reload and review the current fee before submitting.',409);
            }
            if ($source==='online') {
                $since=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?'DATE_SUB(NOW(),INTERVAL 24 HOUR)':"datetime('now','-24 hours')";
                $s=$pdo->prepare("SELECT id FROM document_requests WHERE user_id=:user AND document_type=:type AND created_at>=".$since." AND status IN ('pending','in_progress','approved') LIMIT 1".$rangeLock);
                $s->execute(['user'=>$userId,'type'=>$type]);
                if ($s->fetchColumn()!==false) { throw new DocumentWorkflowException('You already requested this document type in the last 24 hours.',409); }
            }
            $s=$pdo->prepare("INSERT INTO document_requests(user_id,resident_id,request_source,created_by,document_type,purpose,status) VALUES (:user,:resident,:source,:actor,:type,:purpose,'pending')");
            $s->execute(['user'=>$userId>0?$userId:null,'resident'=>$residentId,'source'=>$source,'actor'=>$actorId,'type'=>$type,'purpose'=>trim($purpose)]);
            $id=(int)$pdo->lastInsertId();
            (new DocumentFinanceService($pdo))->snapshotCreatedRequest($id);
            if (strcasecmp($type,'Barangay Business Clearance')===0) {
                $s=$pdo->prepare('INSERT INTO business_clearance_details(document_request_id,application_type,business_name,business_location,owner_manager,postal_address) VALUES (:id,:application_type,:business_name,:business_location,:owner_manager,:postal_address)');
                $s->execute(['id'=>$id]+$business);
            }
            $compliance=DocumentComplianceService::forRuntime($pdo)??$testCompliance;
            $compliance?->bindCreatedRequest($id,$expectedPolicyPin);
            $pdo->prepare("INSERT INTO document_request_status_log(document_request_id,previous_status,new_status,actor_id) VALUES (:id,NULL,'pending',:actor)")->execute(['id'=>$id,'actor'=>$actorId]);
            VerificationService::auditLogStrict($pdo,'document_request_created',$actorId,$userId>0?$userId:null,[
                'request_id'=>$id,'source'=>$source,'request_key_hash'=>$keyHash,'payload_hash'=>$payloadHash,
            ]);
            $decision=null;if($compliance!==null){require_once __DIR__.'/DocumentEligibilityService.php';
                $decision=DocumentEligibilityService::forSubmission($pdo,$compliance)->onSubmission($actorId,$id);}
            require_once __DIR__.'/DocumentPdfWorkflow.php';$pdf=DocumentPdfWorkflow::autoPrepare($pdo,$id);
            require_once __DIR__.'/ServiceSmsOutbox.php';ServiceSmsOutbox::document($pdo,$actorId,$id);
            return ['request'=>self::request($pdo,$id),'eligibility'=>$decision,'pdf_preparation'=>$pdf,'replayed'=>false];
        });
    }

    public static function updateStatus(PDO $pdo,int $actorId,int $id,string $status,mixed $expected,string $notes,?DocumentComplianceService $testCompliance=null,?DocumentFinanceAuthority $testAuthority=null): array
    {
        if (!in_array($status,DocumentQueueService::STATUSES,true) || !is_string($expected) || !in_array($expected,DocumentQueueService::STATUSES,true)) {
            throw new DocumentWorkflowException('A supported status and the reviewed expected_status are required.');
        }
        if (mb_strlen($notes)>5000) { throw new DocumentWorkflowException('Admin notes must contain at most 5000 characters.'); }
        return self::transaction($pdo,static function() use($pdo,$actorId,$id,$status,$expected,$notes,$testCompliance,$testAuthority): array {
            self::actor($pdo,$actorId,'admin');
            $s=$pdo->prepare('SELECT * FROM document_requests WHERE id=:id'.self::lock($pdo));
            $s->execute(['id'=>$id]); $before=$s->fetch(PDO::FETCH_ASSOC);
            if (!$before) { throw new DocumentWorkflowException('Document request not found.',404); }
            $from=(string)$before['status'];
            if ($from===$status) { return ['request'=>self::request($pdo,$id),'replayed'=>true]; }
            if ($from!==$expected) { throw new DocumentWorkflowException('This request changed since you reviewed it. Reload it before deciding.',409,['status'=>$from]); }
            if (!self::canTransition($from,$status)) { throw new DocumentWorkflowException('Invalid status transition.',422,['from'=>$from,'to'=>$status]); }
            $runtimeCompliance=DocumentComplianceService::forRuntime($pdo);$compliance=$runtimeCompliance??$testCompliance;
            if(in_array($status,['approved','ready_for_pickup','released'],true))$compliance?->assertStage($before,'processing');
            if($status==='released')$compliance?->assertStage($before,'pickup');
            if(in_array($status,['ready_for_pickup','released'],true)){require_once __DIR__.'/DocumentPdfWorkflow.php';DocumentPdfWorkflow::forRuntime($pdo)?->assertReleaseReady($id);}
            if($status==='approved'&&$compliance!==null&&$compliance->policy->service($before['document_type'])['automatic_approval_enabled']){
                throw new DocumentWorkflowException('Ordinary approval is server-owned. Resolve the recorded eligibility exception instead.',409);
            }
            if ($status==='released') {
                $authority=$testAuthority??new DeniedDocumentFinanceAuthority();
                if($runtimeCompliance!==null){require_once __DIR__.'/UnifiedServerAuthority.php';$authority=UnifiedServerAuthority::fromConfiguration(UnifiedDevelopment::configuration());}
                (new DocumentFinanceService($pdo,$authority))->assertRelease($before);
            }
            $s=$pdo->prepare('UPDATE document_requests SET status=:status,admin_notes=:notes,processed_at=CASE WHEN :finished=1 THEN CURRENT_TIMESTAMP ELSE NULL END,approved_by=CASE WHEN :approval_decision=1 THEN :actor ELSE approved_by END WHERE id=:id');
            $s->execute(['status'=>$status,'notes'=>$notes===''?null:$notes,'finished'=>(int)in_array($status,['approved','rejected','ready_for_pickup','released'],true),
                'approval_decision'=>(int)($status==='approved'),'actor'=>$status==='approved'?$actorId:null,'id'=>$id]);
            $pdo->prepare('INSERT INTO document_request_status_log(document_request_id,previous_status,new_status,actor_id) VALUES (:id,:previous,:next,:actor)')
                ->execute(['id'=>$id,'previous'=>$from,'next'=>$status,'actor'=>$actorId]);
            VerificationService::auditLogStrict($pdo,'document_request_status_changed',$actorId,isset($before['user_id'])?(int)$before['user_id']:null,[
                'request_id'=>$id,'previous_status'=>$from,'new_status'=>$status,'admin_notes'=>$notes,
            ]);
            if($status==='ready_for_pickup'&&$compliance!==null){require_once __DIR__.'/DocumentPickupNotification.php';DocumentPickupNotification::enqueue($pdo,$actorId,$id);}
            require_once __DIR__.'/ServiceSmsOutbox.php';ServiceSmsOutbox::document($pdo,$actorId,$id);
            return ['request'=>self::request($pdo,$id),'replayed'=>false];
        });
    }
}
