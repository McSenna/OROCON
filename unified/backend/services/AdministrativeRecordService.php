<?php
declare(strict_types=1);
require_once __DIR__.'/AdministrativeAnalytics.php';

/** Read models over existing sources. No new history table, inferred events,
 * request contents, biometrics, document images, OTPs or audit metadata export. */
final class AdministrativeRecordService
{
    public function __construct(private readonly PDO $db,private readonly ?Closure $preservedAdmin=null){}
    private function q(string $sql,array $args=[]):PDOStatement{$s=$this->db->prepare($sql);$s->execute($args);return $s;}
    private function actor(int $id,bool $admin=true):array
    {
        $u=$this->q('SELECT role,verification_status FROM users WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);
        if(!$u||($admin?$u['role']!=='admin':!in_array($u['role'],['admin','resident'],true))
            ||($u['verification_status']!=='verified'&&($u['role']!=='admin'||$u['verification_status']!=='unverified'
                ||$this->preservedAdmin===null||($this->preservedAdmin)($id,$u)!==true)))
            throw new DocumentWorkflowException('Authorized record access required.',403);return $u;
    }
    private function read(Closure $work):array
    {
        if($this->db->inTransaction())throw new DocumentWorkflowException('Records require an independent read snapshot.',409);
        if($this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql')$this->db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->db->beginTransaction();try{$v=$work();$this->db->commit();return $v;}catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public static function page(array $input):array
    {
        $out=[];foreach(['page'=>[1,2147483647,1],'per_page'=>[1,100,25]]as $k=>[$min,$max,$default]){
            $v=$input[$k]??$default;if(is_bool($v)||is_array($v)||filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]])===false)throw new DocumentWorkflowException('Invalid records page.',422);$out[$k]=(int)$v;
        }return $out;
    }
    private static function text(array $input,string $key,int $max):string
    {$v=$input[$key]??'';if(!is_string($v)||preg_match('//u',$v)!==1||mb_strlen($v)>$max)throw new DocumentWorkflowException('Invalid record filter.',422);return trim($v);}
    /** One row per service transaction. Counts are lifetime current states; filters affect history only. */
    public function residentUsage(int $actor,int $residentId,array $input=[]):array
    {
        if($residentId<1)throw new DocumentWorkflowException('Invalid resident reference.',422);
        $page=self::page($input);$search=self::text($input,'q',150);$service=self::text($input,'service',20);$status=self::text($input,'status',30);
        $order=self::text($input,'sort',10)?:'newest';
        if(!in_array($service,['','appointments','documents','complaints'],true)||!in_array($order,['newest','oldest'],true)
            ||!in_array($status,['','pending','approved','confirmed','completed','cancelled','rejected','no_show','in_progress','ready_for_pickup','released','received','under_review','resolved','closed'],true))
            throw new DocumentWorkflowException('Unsupported service history filter.',422);
        $from=self::text($input,'from',10);$through=self::text($input,'through',10);$range=null;
        if($from!==''||$through!==''){
            // Lifetime history is the default; explicitly supplied date ranges may span years.
            $zone=new DateTimeZone('Asia/Manila');$dates=[];
            foreach([$from,$through]as $value){$date=DateTimeImmutable::createFromFormat('!Y-m-d',$value,$zone);if(!$date||$date->format('Y-m-d')!==$value)throw new DocumentWorkflowException('Use valid start and end dates.',422);$dates[]=$date;}
            if($dates[1]<$dates[0])throw new DocumentWorkflowException('End date must follow start date.',422);
            $range=[$dates[0]->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),$dates[1]->modify('+1 day')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')];
        }
        return $this->read(function()use($actor,$residentId,$page,$search,$service,$status,$order,$from,$through,$range):array{
            $this->actor($actor);
            $profile=$this->q('SELECT r.id,r.user_id,r.resident_code,r.first_name,r.middle_name,r.last_name,r.suffix,r.verification_status,r.masterlist_status,r.created_at resident_record_created_at,u.verification_status account_verification_status,u.created_at registration_date FROM residents r LEFT JOIN users u ON u.id=r.user_id AND u.role=\'resident\' WHERE r.id=?',[$residentId])->fetch(PDO::FETCH_ASSOC);
            if(!$profile)throw new DocumentWorkflowException('Resident record not found.',404);
            $owner=$profile['account_verification_status']===null?null:$profile['user_id'];
            // Account-only historical rows are safe only when exactly one Masterlist row links that account.
            $unique=$owner!==null&&(int)$this->q('SELECT COUNT(*) FROM residents WHERE user_id=?',[$owner])->fetchColumn()===1;
            $scope='(s.resident_id=? AND (s.user_id IS NULL'.($owner!==null?' OR s.user_id=?':'').'))';$bind=[$residentId];if($owner!==null)$bind[]=$owner;
            if($unique){$scope='('.$scope.' OR (s.resident_id IS NULL AND s.user_id=?))';$bind[]=$owner;}
            $mysql=$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql';$parts=[];$args=[];
            foreach(['appointments'=>['appointments','APT','Appointment'],'documents'=>['document_requests','DOC',null],'complaints'=>['complaints','C','Complaint']]as $kind=>[$table,$prefix,$label]){
                $type=$label===null?'s.document_type':"'$label'";
                $completion='NULL';
                if($kind==='documents')$completion="CASE WHEN s.status='released' THEN (SELECT MAX(l.created_at) FROM document_request_status_log l WHERE l.document_request_id=s.id AND l.new_status='released') ELSE NULL END";
                else{
                    $idKey=$kind==='appointments'?'appointment_id':'complaint_id';$terminal=$kind==='appointments'?"'completed'":"'resolved','closed'";$action=$kind==='appointments'?'appointment_status_changed':'complaint_status_changed';
                    $jsonId=$mysql?"JSON_UNQUOTE(JSON_EXTRACT(a.metadata_json,'$.$idKey'))":"json_extract(a.metadata_json,'$.$idKey')";
                    $jsonStatus=$mysql?"JSON_UNQUOTE(JSON_EXTRACT(a.metadata_json,'$.new_status'))":"json_extract(a.metadata_json,'$.new_status')";
                    $completion="CASE WHEN s.status IN ($terminal) THEN (SELECT MAX(a.created_at) FROM admin_action_audit_logs a WHERE a.action_type='$action' AND $jsonId=s.id AND $jsonStatus=s.status) ELSE NULL END";
                }
                $parts[]="SELECT '$kind' service,s.id transaction_id,'$prefix' reference_prefix,$type document_type,s.status,s.created_at submitted_at,$completion completed_at FROM $table s WHERE $scope";
                $args=array_merge($args,$bind);
            }
            $union=implode(' UNION ALL ',$parts);$totals=[];$total=0;
            foreach(['appointments','documents','complaints']as $kind)$totals[$kind]=['total'=>0,'statuses'=>new stdClass()];
            foreach($this->q('SELECT service,status,COUNT(*) n FROM ('.$union.') history GROUP BY service,status',$args)->fetchAll(PDO::FETCH_ASSOC)as $r){$n=(int)$r['n'];$totals[$r['service']]['total']+=$n;$totals[$r['service']]['statuses']->{$r['status']}=$n;$total+=$n;}
            $where=' WHERE 1=1';$filteredArgs=$args;
            foreach(['service'=>$service,'status'=>$status]as $key=>$value)if($value!==''){$where.=' AND '.$key.'=?';$filteredArgs[]=$value;}
            if($range!==null){$where.=' AND submitted_at>=? AND submitted_at<?';$filteredArgs=array_merge($filteredArgs,$range);}
            if($search!==''){
                if(preg_match('/^(APT|DOC|C|CMP)-([0-9]{1,12})$/iD',$search,$match)){
                    $where.=' AND service=? AND transaction_id=?';$filteredArgs[]=['APT'=>'appointments','DOC'=>'documents','C'=>'complaints','CMP'=>'complaints'][strtoupper($match[1])];$filteredArgs[]=(int)$match[2];
                }else{
                    $where.=" AND (document_type LIKE ? ESCAPE '=' OR CAST(transaction_id AS CHAR) LIKE ? ESCAPE '=')";
                    $term='%'.strtr($search,['='=>'==','%'=>'=%','_'=>'=_']).'%';$filteredArgs[]=$term;$filteredArgs[]=$term;
                }
            }
            $count=(int)$this->q('SELECT COUNT(*) FROM ('.$union.') history'.$where,$filteredArgs)->fetchColumn();
            $direction=$order==='oldest'?'ASC':'DESC';
            $rows=$this->q('SELECT * FROM ('.$union.') history'.$where.' ORDER BY submitted_at '.$direction.',service,transaction_id '.$direction.' LIMIT '.$page['per_page'].' OFFSET '.(($page['page']-1)*$page['per_page']),$filteredArgs)->fetchAll(PDO::FETCH_ASSOC);
            $format=static function(array $r):array{$r['transaction_id']=(int)$r['transaction_id'];$r['reference']=$r['reference_prefix'].'-'.str_pad((string)$r['transaction_id'],8,'0',STR_PAD_LEFT);unset($r['reference_prefix']);return $r;};
            $latest=$this->q('SELECT * FROM ('.$union.') history ORDER BY submitted_at DESC,service,transaction_id DESC LIMIT 1',$args)->fetch(PDO::FETCH_ASSOC);
            return ['contract'=>'resident-service-history.v1','profile'=>$profile,'summary'=>['services'=>$totals,'total_transactions'=>$total,'most_recent'=>$latest?$format($latest):null],
                'transactions'=>array_map($format,$rows),'pagination'=>$page+['total'=>$count,'pages'=>max(1,(int)ceil($count/$page['per_page']))],
                'filters'=>['service'=>$service,'status'=>$status,'q'=>$search,'sort'=>$order,'from'=>$from,'through'=>$through],'timezone'=>'Asia/Manila','snapshot_consistent'=>true,
                'account_only_history_included'=>$unique,'definition'=>'Lifetime saved service records and current status counts. Filters limit history only. Registration date is account creation, not approval. Completion dates require actual matching lifecycle audit events; missing dates remain unknown. Conflicting owner links and ambiguous account-only rows are excluded; names are never used to link records.'];
        });
    }
    public function transactions(int $actor,string $from,string $through,array $input=[]):array
    {
        $range=UnifiedAnalytics::range($from,$through);$f=AdministrativeAnalytics::filters($input);$page=self::page($input);$search=self::text($input,'q',150);
        $sort=$input['sort']??'newest';if(!in_array($sort,['newest','oldest'],true))throw new DocumentWorkflowException('Invalid record sort.',422);$direction=$sort==='oldest'?'ASC':'DESC';
        $resident=$input['resident_id']??null;if($resident!==null&&(is_bool($resident)||filter_var($resident,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false))throw new DocumentWorkflowException('Invalid resident reference.',422);
        return $this->read(function()use($actor,$range,$f,$page,$search,$resident,$from,$through,$direction):array{
            $u=$this->actor($actor,false);[$where,$args]=AdministrativeAnalytics::documentWhere($f);$where='d.created_at>=? AND d.created_at<?'.$where;$args=array_merge($range,$args);
            if($u['role']==='resident'){$where.=' AND d.user_id=?';$args[]=$actor;}
            if($resident!==null){$where.=' AND d.resident_id=?';$args[]=(int)$resident;}
            if($search!==''){$where.=" AND (d.document_type LIKE ? ESCAPE '=' OR r.first_name LIKE ? ESCAPE '=' OR r.last_name LIKE ? ESCAPE '=' OR CAST(d.id AS CHAR) LIKE ? ESCAPE '=')";$term='%'.strtr($search,['='=>'==','%'=>'=%','_'=>'=_']).'%';$args=array_merge($args,array_fill(0,4,$term));}
            $join=' FROM document_requests d LEFT JOIN residents r ON r.id=d.resident_id LEFT JOIN document_request_fees ff ON ff.request_id=d.id LEFT JOIN document_receipts rc ON '.AdministrativeAnalytics::receiptBinding().' LEFT JOIN document_receipt_events re ON re.receipt_id=rc.id LEFT JOIN users staff ON staff.id=rc.actor_id';
            $total=(int)$this->q('SELECT COUNT(*)'.$join.' WHERE '.$where,$args)->fetchColumn();$offset=($page['page']-1)*$page['per_page'];
            $rows=$this->q("SELECT d.id request_id,d.resident_id,d.document_type,d.status release_status,d.created_at request_created_at,ff.amount_centavos saved_fee_centavos,ff.fee_version_id,
                r.first_name,r.middle_name,r.last_name,r.suffix,rc.id receipt_id,rc.receipt_number,rc.amount_centavos recorded_amount_centavos,rc.created_at payment_recorded_at,rc.actor_id recorded_by,staff.name staff_name,
                re.kind reversal_kind,re.reason_code reversal_reason,re.created_at reversal_recorded_at,".AdministrativeAnalytics::paymentStateSql()." payment_status".$join.' WHERE '.$where.' ORDER BY d.created_at '.$direction.',d.id '.$direction.' LIMIT '.$page['per_page'].' OFFSET '.$offset,$args)->fetchAll(PDO::FETCH_ASSOC);
            foreach($rows as &$row){$row['resident_name']=implode(' ',array_values(array_filter(array_map(fn($k)=>$row[$k]??null,['first_name','middle_name','last_name','suffix']),fn($v)=>is_string($v)&&trim($v)!=='')));
                foreach(['first_name','middle_name','last_name','suffix']as $k)unset($row[$k]);$row['reference']='DOC-'.$row['request_id'];
                foreach(['request_id','resident_id','saved_fee_centavos','recorded_amount_centavos','recorded_by']as $key)if($row[$key]!==null)$row[$key]=(int)$row[$key];
            }unset($row);
            return ['transactions'=>$rows,'pagination'=>$page+['total'=>$total,'pages'=>max(1,(int)ceil($total/$page['per_page']))],'from'=>$from,'through'=>$through,'filters'=>$f,'timezone'=>'Asia/Manila','definition'=>'Requests created in range; saved fees and current owned receipt/reversal/release states. A request is not payment. Receipt numbers are internal digital records, not asserted fiscal numbers.'];
        });
    }
    /**
     * Fees & Payment Records summary cards. Administrator-only. Uses exactly the
     * transactions() range, filters and payment-state rule, except that the
     * payment_status filter is ignored so the cards always show the breakdown.
     * Collected = recorded receipts whose current state is 'paid' (refunded and
     * voided receipts are excluded); free, unpaid and unconfigured never count.
     */
    public function paymentSummary(int $actor,string $from,string $through,array $input=[]):array
    {
        $range=UnifiedAnalytics::range($from,$through);$f=AdministrativeAnalytics::filters(array_replace($input,['payment_status'=>'']));
        return $this->read(function()use($actor,$range,$f,$from,$through):array{
            $this->actor($actor);[$where,$args]=AdministrativeAnalytics::documentWhere($f);$where='d.created_at>=? AND d.created_at<?'.$where;$args=array_merge($range,$args);
            $rows=$this->q('SELECT s.payment_status,COUNT(*) n,COALESCE(SUM(s.saved_fee_centavos),0) saved,COALESCE(SUM(s.recorded_centavos),0) recorded FROM (SELECT '
                .AdministrativeAnalytics::paymentStateSql().' payment_status,ff.amount_centavos saved_fee_centavos,rc.amount_centavos recorded_centavos FROM document_requests d'
                .' LEFT JOIN document_request_fees ff ON ff.request_id=d.id LEFT JOIN document_receipts rc ON '.AdministrativeAnalytics::receiptBinding()
                .' WHERE '.$where.') s GROUP BY s.payment_status',$args)->fetchAll(PDO::FETCH_ASSOC);
            $counts=array_fill_keys(['paid','unpaid','free','refunded','voided','unknown','not_due'],0);$saved=$counts;$recorded=$counts;
            foreach($rows as $row){$k=(string)$row['payment_status'];if(!array_key_exists($k,$counts))continue;$counts[$k]=(int)$row['n'];$saved[$k]=(int)$row['saved'];$recorded[$k]=(int)$row['recorded'];}
            return ['summary'=>[
                'total_transactions'=>$counts['paid']+$counts['unpaid']+$counts['free']+$counts['refunded']+$counts['voided'],
                'paid_transactions'=>$counts['paid'],'unpaid_transactions'=>$counts['unpaid'],'free_services_issued'=>$counts['free'],
                'refunded_transactions'=>$counts['refunded'],'voided_transactions'=>$counts['voided'],
                'fee_not_configured'=>$counts['unknown'],'rejected_not_due'=>$counts['not_due'],
                'collected_centavos'=>$recorded['paid'],'outstanding_centavos'=>$saved['unpaid'],'currency'=>'PHP',
            ],'from'=>$from,'through'=>$through,'filters'=>$f,'timezone'=>'Asia/Manila',
            'definition'=>'Requests created in range by current payment state. Collected counts only recorded payments that are not refunded or voided. Free, unpaid, rejected and unconfigured requests never count as collected. Not an official revenue statement.'];
        });
    }
    public function resident(int $actor,int $residentId,string $from,string $through,array $input=[]):array
    {
        if($residentId<1)throw new DocumentWorkflowException('Invalid resident reference.',422);$range=UnifiedAnalytics::range($from,$through);$page=self::page($input);
        return $this->read(function()use($actor,$residentId,$range,$page,$from,$through):array{
            $this->actor($actor);$profile=$this->q('SELECT r.id,r.user_id,r.resident_code,r.first_name,r.middle_name,r.last_name,r.suffix,r.birthdate,r.place_of_birth,r.gender,r.civil_status,r.nationality,r.occupation,r.educational_attainment,r.height,r.weight,r.weight_unit,r.house_no,r.purok,r.address,r.contact_number,r.verification_status,r.masterlist_status,r.record_source,r.created_at,u.verification_status account_verification_status FROM residents r LEFT JOIN users u ON u.id=r.user_id WHERE r.id=?',[$residentId])->fetch(PDO::FETCH_ASSOC);
            if(!$profile)throw new DocumentWorkflowException('Resident record not found.',404);
            $owner=$profile['user_id'];$parts=[];$args=[];
            $add=function(string $sql,array $values)use(&$parts,&$args){$parts[]=$sql;$args=array_merge($args,$values);};
            $add("SELECT 'resident_record' source,r.id reference,r.created_at recorded_at,r.verification_status state,'Current resident record; not an activation event' label,'record_snapshot' basis FROM residents r WHERE r.id=?",[$residentId]);
            if($owner!==null){
                $add("SELECT 'account_record' source,u.id reference,u.created_at recorded_at,u.verification_status state,'Resident account created; current verification status' label,'record_snapshot' basis FROM users u WHERE u.id=? AND u.role='resident'",[$owner]);
                $add("SELECT 'verification_event' source,v.id reference,v.created_at recorded_at,v.event_type state,'Recorded registration verification event' label,'recorded_event' basis FROM verification_timelines v WHERE v.user_id=?",[$owner]);
                $add("SELECT 'automatic_account_activation' source,o.id reference,o.completed_at recorded_at,o.result_code state,'Recorded server automatic activation' label,'recorded_event' basis FROM registration_intake_operations o JOIN registration_intakes i ON i.id=o.intake_id WHERE i.user_id=? AND o.action='auto_approve' AND o.status='succeeded'",[$owner]);
                $add("SELECT 'intake_record' source,i.id reference,i.created_at recorded_at,i.workflow_state state,'Registration intake; current processing state' label,'record_snapshot' basis FROM registration_intakes i WHERE i.user_id=?",[$owner]);
            }
            // Explicit resident binding must agree with current linked owner. Old
            // user-only rows are scoped only where their resident link is absent.
            $scope="((s.resident_id=? AND (s.user_id=? OR s.user_id IS NULL)) OR (s.resident_id IS NULL AND s.user_id=?))";$bind=[$residentId,$owner,$owner];
            foreach(['document_requests'=>'Document request','appointments'=>'Appointment','complaints'=>'Complaint']as $table=>$label)
                $add("SELECT '$table' source,s.id reference,s.created_at recorded_at,s.status state,'$label; current status' label,'record_snapshot' basis FROM $table s WHERE $scope",$bind);
            $add("SELECT 'document_status_event' source,l.id reference,l.created_at recorded_at,l.new_status state,'Recorded document lifecycle transition' label,'recorded_event' basis FROM document_request_status_log l JOIN document_requests s ON s.id=l.document_request_id WHERE $scope",$bind);
            foreach(['appointments'=>['appointment_id','appointment_status_changed'],'complaints'=>['complaint_id','complaint_status_changed']]as $table=>[$key,$action])
                $add("SELECT '$action' source,a.id reference,a.created_at recorded_at,JSON_EXTRACT(a.metadata_json,'$.new_status') state,'Recorded service status change' label,'recorded_event' basis FROM admin_action_audit_logs a JOIN $table s ON JSON_EXTRACT(a.metadata_json,'$.$key')=s.id WHERE a.action_type='$action' AND $scope",$bind);
            foreach(['complaint_created','complaint_response_changed']as $action)
                $add("SELECT '$action' source,a.id reference,a.created_at recorded_at,'recorded' state,'Recorded complaint receipt/official response' label,'recorded_event' basis FROM admin_action_audit_logs a JOIN complaints s ON JSON_EXTRACT(a.metadata_json,'$.complaint_id')=s.id WHERE a.action_type='$action' AND $scope",$bind);
            $add("SELECT 'document_automatic_approval' source,a.id reference,a.created_at recorded_at,'approved' state,'Recorded server-owned document approval' label,'recorded_event' basis FROM admin_action_audit_logs a JOIN document_requests s ON JSON_EXTRACT(a.metadata_json,'$.request_id')=s.id WHERE a.action_type='document_request_status_changed' AND JSON_EXTRACT(a.metadata_json,'$.approval_mode')='server_owned_eligibility' AND $scope",$bind);
            $add("SELECT 'finance_event' source,a.id reference,a.created_at recorded_at,a.event_type state,'Recorded payment/receipt audit event' label,'recorded_event' basis FROM document_finance_audit a JOIN document_requests s ON s.id=a.request_id WHERE $scope",$bind);
            $union=implode(' UNION ALL ',$parts);$args=array_merge($args,$range);$where=' WHERE recorded_at>=? AND recorded_at<?';
            $total=(int)$this->q('SELECT COUNT(*) FROM ('.$union.') history'.$where,$args)->fetchColumn();
            $events=$this->q('SELECT * FROM ('.$union.') history'.$where.' ORDER BY recorded_at DESC,source,reference DESC LIMIT '.$page['per_page'].' OFFSET '.(($page['page']-1)*$page['per_page']),$args)->fetchAll(PDO::FETCH_ASSOC);
            return ['profile'=>$profile,'activity'=>$events,'pagination'=>$page+['total'=>$total,'pages'=>max(1,(int)ceil($total/$page['per_page']))],'from'=>$from,'through'=>$through,'timezone'=>'Asia/Manila',
                'definition'=>'Recorded event rows and explicitly labelled current record snapshots. A created row/current verified flag is not proof of historical activation. No missing event, deleted record or historical state is reconstructed. Complaint contents/attachments and raw audit payloads are excluded.'];
        });
    }
}
