<?php
declare(strict_types=1);
require_once __DIR__ . '/ComplaintEvidenceService.php';
require_once __DIR__ . '/VerificationService.php';
require_once __DIR__ . '/ResidentNotificationService.php';
final class ComplaintWorkflowService
{
    public const STATUSES=['received','under_review','in_progress','resolved','closed','pending','rejected'];
    public const CATEGORIES=['Infrastructure','Public Safety','Sanitation','Noise','Others','Traffic','Security','Other','General'];
    public const CLOSURE_REASONS=['resolved','spam','invalid_submission','abuse','duplicate','outside_jurisdiction'];
    private static function lock(PDO $pdo):string{return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';}
    private static function transaction(PDO $pdo,callable $work,?callable $uncertainOutcome=null): array {
        if ($pdo->inTransaction()) throw new ComplaintWorkflowException('Complaint mutations require their own transaction.',503);
        $commitAttempted=false;
        try {
            if ($pdo->beginTransaction()!==true) throw new RuntimeException('Complaint transaction unavailable.');
            $result=$work();
            $commitAttempted=true;
            if ($pdo->commit()!==true) throw new RuntimeException('Complaint commit could not be confirmed.');
            return $result;
        } catch (Throwable $e) {
            $cleanupSafe=false;
            try {
                if ($pdo->inTransaction()) $cleanupSafe=$pdo->rollBack()===true;
                else $cleanupSafe=!$commitAttempted;
            } catch (Throwable $ignored) { error_log('[complaint] Rollback confirmation unavailable.'); }
            if (!$cleanupSafe && $uncertainOutcome!==null) $uncertainOutcome();
            throw $e;
        }
    }
    private static function actor(PDO $pdo,int $actor,string $role): void {
        $s=$pdo->prepare('SELECT role,verification_status FROM users WHERE id=:id'.self::lock($pdo)); $s->execute(['id'=>$actor]); $row=$s->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['role']!==$role || $row['verification_status']==='suspended' || ($role==='resident' && $row['verification_status']!=='verified')) throw new ComplaintWorkflowException('This account cannot perform this complaint action.',403);
    }
    private static function text(mixed $value,int $limit,string $label): string {
        if (!is_string($value) || preg_match('//u',$value)!==1 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$value) || trim($value)==='' || mb_strlen($value,'UTF-8')>$limit) throw new ComplaintWorkflowException($label . ' is required and must contain at most ' . $limit . ' characters.');
        return trim($value);
    }
    private static function auditVersion(PDO $pdo,int $id): int {
        $expr=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?"JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.complaint_id'))":"CAST(json_extract(metadata_json,'$.complaint_id') AS TEXT)";
        $s=$pdo->prepare("SELECT id FROM admin_action_audit_logs WHERE action_type IN ('complaint_created','complaint_status_changed','complaint_response_changed') AND $expr=:id ORDER BY id DESC LIMIT 1"); $s->execute(['id'=>(string)$id]); return (int)$s->fetchColumn();
    }
    public static function present(PDO $pdo,array $row): array {
        $row['revision']=hash('sha256',json_encode([$row['id'],$row['status'],$row['response'],$row['updated_at']??null,self::auditVersion($pdo,(int)$row['id'])],JSON_THROW_ON_ERROR));
        $row['reference']='C-'.str_pad((string)$row['id'],8,'0',STR_PAD_LEFT);
        $expr=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?"JSON_UNQUOTE(JSON_EXTRACT(a.metadata_json,'$.complaint_id'))":"CAST(json_extract(a.metadata_json,'$.complaint_id') AS TEXT)";
        $s=$pdo->prepare("SELECT a.id,a.action_type,a.actor_user_id,a.created_at,a.metadata_json,u.name staff_name FROM admin_action_audit_logs a LEFT JOIN users u ON u.id=a.actor_user_id WHERE a.action_type IN ('complaint_created','complaint_status_changed','complaint_response_changed') AND $expr=? ORDER BY a.id DESC LIMIT 51");$s->execute([(string)$row['id']]);$events=$s->fetchAll(PDO::FETCH_ASSOC);$row['history_truncated']=count($events)>50;$row['history']=[];
        foreach(array_reverse(array_slice($events,0,50))as $event){$v=json_decode($event['metadata_json'],true,16,JSON_THROW_ON_ERROR);$row['history'][]=['event_id'=>(int)$event['id'],'event'=>$event['action_type'],'staff_name'=>$event['action_type']==='complaint_created'?null:$event['staff_name'],'recorded_at'=>$event['created_at'],'status'=>$v['new_status']??null,'reason'=>$v['reason']??null,'response'=>$event['action_type']==='complaint_response_changed'?($v['new_response']??null):null,'resolution'=>$v['resolution']??null,'closure_reason'=>$v['closure_reason']??null];}
        $row['image']=empty($row['image'])?null:'complaint/image/' . (int)$row['id']; return $row;
    }
    public static function rows(PDO $pdo,callable $query): array {
        $pdo->beginTransaction();
        try { $rows=array_map(static fn($row)=>self::present($pdo,$row),$query()); $pdo->commit(); return $rows; }
        catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
    private static function key(mixed $key): ?string {
        if ($key===null) throw new ComplaintWorkflowException('A request retry identifier is required.');
        if (!is_string($key) || preg_match('/^[A-Za-z0-9_-]{16,128}$/D',$key)!==1) throw new ComplaintWorkflowException('Invalid request retry identifier.');
        return hash('sha256',$key);
    }
    public static function create(PDO $pdo,int $actor,array $input,?array $file): array {
        $evidence=null;
        try {
            if(array_diff(array_keys($input),['user_id','category','subject','complaint_text','request_key']))throw new ComplaintWorkflowException('Unsupported complaint fields.');
            $user=filter_var($input['user_id']??$actor,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if ($user===false) throw new ComplaintWorkflowException('A valid user_id is required.');
            if ($user!==$actor) throw new ComplaintWorkflowException('Cannot submit for another account.',403);
            $category=self::text($input['category']??null,100,'Category');
            if (!in_array($category,self::CATEGORIES,true)) throw new ComplaintWorkflowException('Select a supported complaint category.');
            $text=self::text($input['complaint_text']??null,10000,'Complaint description'); $key=self::key($input['request_key']??null);
            $subject=isset($input['subject'])&&$input['subject']!==''?self::text($input['subject'],180,'Subject'):null;
            $result=self::transaction($pdo,static function() use($pdo,$actor,$category,$subject,$text,$key,$file,&$evidence): array {
                self::actor($pdo,$actor,'resident'); $image=ComplaintEvidenceService::inspect($file);
                $payload=hash('sha256',json_encode([$actor,$category,$subject,$text,$image['hash']??null],JSON_THROW_ON_ERROR));
                if ($key!==null) {
                    $s=$pdo->prepare("SELECT metadata_json FROM admin_action_audit_logs WHERE actor_user_id=:actor AND action_type='complaint_created' ORDER BY id DESC".self::lock($pdo)); $s->execute(['actor'=>$actor]);
                    foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $json) {
                        $entry=json_decode($json,true); if (($entry['request_key_hash']??null)!==$key) continue;
                        if (($entry['payload_hash']??null)!==$payload) throw new ComplaintWorkflowException('This retry identifier belongs to different complaint details.',409);
                        $s=$pdo->prepare('SELECT * FROM complaints WHERE id=:id AND user_id=:user'); $s->execute(['id'=>$entry['complaint_id'],'user'=>$actor]); $row=$s->fetch(PDO::FETCH_ASSOC);
                        if (!$row) throw new ComplaintWorkflowException('Original complaint is no longer available.',409);
                        return ['complaint'=>self::present($pdo,$row),'replayed'=>true];
                    }
                }
                $evidence=ComplaintEvidenceService::store($image);
                $s=$pdo->prepare('SELECT id FROM residents WHERE user_id=:id LIMIT 1'.self::lock($pdo)); $s->execute(['id'=>$actor]); $resident=$s->fetchColumn();
                if($resident===false)throw new ComplaintWorkflowException('A linked resident profile is required.',403);
                $pdo->prepare("INSERT INTO complaints(user_id,resident_id,request_source,created_by,category,subject,complaint_text,image,status,response) VALUES (:user,:resident,'online',:actor,:category,:subject,:text,:image,'received',NULL)")
                    ->execute(['user'=>$actor,'resident'=>$resident,'actor'=>$actor,'category'=>$category,'subject'=>$subject,'text'=>$text,'image'=>$evidence->reference]); $id=(int)$pdo->lastInsertId();
                VerificationService::auditLogStrict($pdo,'complaint_created',$actor,$actor,['complaint_id'=>$id,'new_status'=>'received','has_evidence'=>$evidence->reference!==null,'request_key_hash'=>$key,'payload_hash'=>$payload]);
                ResidentNotificationService::queueComplaint($pdo,$actor,$id,$actor,'received',self::auditVersion($pdo,$id));
                $s=$pdo->prepare('SELECT * FROM complaints WHERE id=:id'); $s->execute(['id'=>$id]);
                return ['complaint'=>self::present($pdo,$s->fetch(PDO::FETCH_ASSOC)),'replayed'=>false];
            },static function() use(&$evidence): void {
                // Unconfirmed commit or rollback cannot justify deleting possibly committed evidence.
                // Keep this new protected file for reconciliation; never risk a dangling complaint.
                $evidence?->retain();
            });
            $evidence?->retain(); return $result;
        } finally { $evidence?->discard(); ComplaintEvidenceService::cleanTemporary($file); }
    }
    public static function canTransition(string $from,string $to): bool { return in_array($from,self::STATUSES,true)&&($from===$to || in_array($to,['pending'=>['under_review','in_progress','closed'],'received'=>['under_review','closed'],'under_review'=>['in_progress','closed'],'in_progress'=>['resolved','closed'],'resolved'=>['closed']][$from]??[],true)); }
    public static function update(PDO $pdo,int $actor,array $input,bool $responseAction): array {
        $id=filter_var($input['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]); $revision=$input['expected_revision']??null;
        if ($id===false || !is_string($revision) || preg_match('/^[a-f0-9]{64}$/D',$revision)!==1) throw new ComplaintWorkflowException('A valid id and the reviewed expected_revision are required.');
        if(array_diff(array_keys($input),$responseAction?['id','expected_revision','response']:['id','expected_revision','status','reason','resolution','closure_reason']))throw new ComplaintWorkflowException('Unsupported complaint update fields.');
        $value=$responseAction?self::text($input['response']??null,10000,'Response'):($input['status']??null);
        if (!$responseAction && !in_array($value,self::STATUSES,true)) throw new ComplaintWorkflowException('Unsupported complaint status.');
        $reason=!$responseAction?self::text($input['reason']??null,2000,'Handling reason'):null;
        $resolution=isset($input['resolution'])?self::text($input['resolution'],10000,'Resolution'):null;
        $closure=$input['closure_reason']??null;
        if(!$responseAction&&$value==='resolved'&&$resolution===null)throw new ComplaintWorkflowException('Record the actual resolution before resolving.');
        if(!$responseAction&&$value==='closed'&&!in_array($closure,self::CLOSURE_REASONS,true))throw new ComplaintWorkflowException('Select a documented closure reason.');
        if($value!=='closed'&&$closure!==null)throw new ComplaintWorkflowException('Closure reason applies only to closing.');
        if($value!=='resolved'&&$resolution!==null)throw new ComplaintWorkflowException('Resolution applies only to resolving.');
        return self::transaction($pdo,static function() use($pdo,$actor,$id,$revision,$value,$responseAction,$reason,$resolution,$closure): array {
            self::actor($pdo,$actor,'admin'); $s=$pdo->prepare('SELECT * FROM complaints WHERE id=:id'.self::lock($pdo)); $s->execute(['id'=>$id]); $row=$s->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new ComplaintWorkflowException('Complaint not found.',404);
            $current=self::present($pdo,$row); $field=$responseAction?'response':'status';
            if ($row[$field]===$value&&($responseAction||($value==='resolved'?($row['resolution']??null)===$resolution:($value!=='closed'||($row['closure_reason']??null)===$closure)))) return ['complaint'=>$current,'replayed'=>true];
            if (!hash_equals($current['revision'],$revision)) throw new ComplaintWorkflowException('This complaint changed since you reviewed it. Reload before saving.',409);
            if (!$responseAction && !self::canTransition($row['status'],$value)) throw new ComplaintWorkflowException('Invalid complaint status transition.');
            if(!$responseAction&&$row['status']===$value)throw new ComplaintWorkflowException('Recorded terminal details cannot be silently rewritten.',409);
            if(!$responseAction&&$value==='closed'&&(($row['status']==='resolved')!==($closure==='resolved')))throw new ComplaintWorkflowException('Resolved closure requires a recorded resolution; other cases need an exceptional closure reason.');
            $pdo->prepare('UPDATE complaints SET ' . $field . '=:value WHERE id=:id')->execute(['value'=>$value,'id'=>$id]);
            if($resolution!==null)$pdo->prepare('UPDATE complaints SET resolution=? WHERE id=?')->execute([$resolution,$id]);
            if($closure!==null)$pdo->prepare('UPDATE complaints SET closure_reason=? WHERE id=?')->execute([$closure,$id]);
            VerificationService::auditLogStrict($pdo,$responseAction?'complaint_response_changed':'complaint_status_changed',$actor,(int)$row['user_id'],['complaint_id'=>$id,'previous_status'=>$row['status'],'new_status'=>$responseAction?$row['status']:$value,'reason'=>$reason,'resolution'=>$resolution,'closure_reason'=>$closure,'previous_response'=>$responseAction?$row['response']:null,'new_response'=>$responseAction?$value:null]);
            ResidentNotificationService::queueComplaint($pdo,$actor,$id,(int)$row['user_id'],$responseAction?'response':$value,self::auditVersion($pdo,$id));
            $s=$pdo->prepare('SELECT * FROM complaints WHERE id=:id'); $s->execute(['id'=>$id]);
            return ['complaint'=>self::present($pdo,$s->fetch(PDO::FETCH_ASSOC)),'replayed'=>false];
        });
    }
}
