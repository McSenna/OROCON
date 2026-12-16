<?php
declare(strict_types=1);
require_once __DIR__.'/UnifiedAnalytics.php';
require_once __DIR__.'/DocumentRequestCatalog.php';
require_once __DIR__.'/DocumentQueueService.php';

/** Fixed-identifier aggregates only. Called inside UnifiedAnalytics' read snapshot. */
final class AdministrativeAnalytics
{
    public function __construct(private readonly PDO $db){}
    public static function filters(array $input):array
    {
        $out=[];$sets=['document_type'=>array_keys(DocumentRequestCatalog::services()),'request_status'=>DocumentQueueService::STATUSES,
            'resident_status'=>['active','inactive','moved_out','deceased'],'payment_status'=>['paid','unpaid','free','refunded','voided','unknown','not_due']];
        foreach($sets as $key=>$allowed){$v=$input[$key]??'';if(!is_string($v)||($v!==''&&!in_array($v,$allowed,true)))throw new DocumentWorkflowException('Unsupported report filter.',422);$out[$key]=$v;}
        $v=$input['purok']??'';if(!is_string($v)||preg_match('//u',$v)!==1||mb_strlen($v)>100)throw new DocumentWorkflowException('Invalid purok filter.',422);$out['purok']=trim($v);
        return $out;
    }
    private function rows(string $sql,array $params=[]):array{$s=$this->db->prepare($sql);$s->execute($params);return $s->fetchAll(PDO::FETCH_ASSOC);}
    private function count(string $sql,array $params=[]):int{return (int)$this->rows($sql,$params)[0]['n'];}
    public static function residentWhere(array $f,string $alias='r'):array
    {
        $sql='';$args=[];foreach(['resident_status'=>'masterlist_status','purok'=>'purok']as $key=>$field)if($f[$key]!==''){$sql.=" AND $alias.$field=?";$args[]=$f[$key];}return [$sql,$args];
    }
    public static function documentWhere(array $f):array
    {
        [$resident,$args]=self::residentWhere($f);$sql=$resident===''?'':" AND EXISTS(SELECT 1 FROM residents r WHERE r.id=d.resident_id$resident)";
        foreach(['document_type'=>'document_type','request_status'=>'status']as $key=>$field)if($f[$key]!==''){$sql.=" AND d.$field=?";$args[]=$f[$key];}
        if($f['payment_status']!==''){$sql.=' AND '.self::paymentStateSql().'=?';$args[]=$f['payment_status'];}return [$sql,$args];
    }
    public static function receiptBinding():string
    {return 'rc.request_id=d.id AND (rc.owner_user_id=d.user_id OR (rc.owner_user_id IS NULL AND d.user_id IS NULL)) AND (rc.resident_id=d.resident_id OR (rc.resident_id IS NULL AND d.resident_id IS NULL))';}
    public static function paymentStateSql():string
    {
        $bind=self::receiptBinding();return "CASE WHEN EXISTS(SELECT 1 FROM document_receipts rc JOIN document_receipt_events re ON re.receipt_id=rc.id WHERE $bind AND re.kind='refund') THEN 'refunded'
         WHEN EXISTS(SELECT 1 FROM document_receipts rc JOIN document_receipt_events re ON re.receipt_id=rc.id WHERE $bind AND re.kind='void') THEN 'voided'
         WHEN EXISTS(SELECT 1 FROM document_request_fees ff WHERE ff.request_id=d.id AND ff.amount_centavos=0) THEN 'free'
         WHEN EXISTS(SELECT 1 FROM document_receipts rc WHERE $bind AND rc.amount_centavos>0) THEN 'paid'
         WHEN d.status='rejected' THEN 'not_due'
         WHEN EXISTS(SELECT 1 FROM document_request_fees ff WHERE ff.request_id=d.id AND ff.amount_centavos>0) THEN 'unpaid' ELSE 'unknown' END";
    }
    private function day(string $column):string
    {return $this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?"DATE(DATE_ADD($column,INTERVAL 8 HOUR))":"date($column,'+8 hours')";}
    private function groups(string $sql,array $args):array
    {$v=[];foreach($this->rows($sql,$args)as $r){$key=trim((string)($r['state']??''));if($key==='')$key='Not recorded';$v[$key]=($v[$key]??0)+(int)$r['n'];}return $v;}
    private function trend(string $table,string $column,string $where,array $args):array
    {$day=$this->day($column);return array_map(fn($r)=>['day'=>$r['day'],'total'=>(int)$r['total']],$this->rows("SELECT $day AS day,COUNT(*) AS total FROM $table WHERE $where GROUP BY $day ORDER BY $day",$args));}
    public function report(string $from,string $through,array $f):array
    {
        $range=UnifiedAnalytics::range($from,$through);[$rw,$ra]=self::residentWhere($f);[$dw,$da]=self::documentWhere($f);
        $resident=['total_records'=>$this->count("SELECT COUNT(*) n FROM residents r WHERE 1=1$rw",$ra),
            'registered_residents'=>$this->count("SELECT COUNT(DISTINCT u.id) n FROM residents r JOIN users u ON u.id=r.user_id AND u.role='resident' WHERE 1=1$rw",$ra),
            'verified_active'=>$this->count("SELECT COUNT(DISTINCT u.id) n FROM residents r JOIN users u ON u.id=r.user_id AND u.role='resident' AND u.verification_status='verified' WHERE r.verification_status='verified' AND r.masterlist_status='active' AND LOWER(TRIM(COALESCE(u.email,''))) NOT LIKE '%@demo.invalid'$rw",$ra),
            'new_resident_records'=>$this->count("SELECT COUNT(*) n FROM residents r WHERE r.created_at>=? AND r.created_at<?$rw",array_merge($range,$ra))];
        $uw=($rw==='')?'':" AND EXISTS(SELECT 1 FROM residents r WHERE r.user_id=u.id$rw)";
        $accounts=$this->groups("SELECT u.verification_status state,COUNT(*) n FROM users u WHERE u.role='resident' AND u.created_at>=? AND u.created_at<?$uw GROUP BY u.verification_status",array_merge($range,$rw===''?[]:$ra));
        $iw=$rw===''?'':" AND EXISTS(SELECT 1 FROM residents r WHERE r.user_id=i.user_id$rw)";
        $intakes=$this->groups("SELECT i.workflow_state state,COUNT(*) n FROM registration_intakes i WHERE i.created_at>=? AND i.created_at<?$iw GROUP BY i.workflow_state",array_merge($range,$rw===''?[]:$ra));
        $backlog=['pending_accounts'=>$this->count("SELECT COUNT(*) n FROM users u WHERE u.role='resident' AND u.verification_status='pending'$uw",$rw===''?[]:$ra),
            'correction_requested'=>$this->count("SELECT COUNT(*) n FROM registration_intakes i WHERE i.workflow_state='correction_requested'$iw",$rw===''?[]:$ra),
            'admin_review'=>$this->count("SELECT COUNT(*) n FROM registration_intakes i WHERE i.workflow_state='admin_review'$iw",$rw===''?[]:$ra)];
        $docArgs=array_merge($range,$da);$status=$this->groups("SELECT d.status state,COUNT(*) n FROM document_requests d WHERE d.created_at>=? AND d.created_at<?$dw GROUP BY d.status",$docArgs);
        $types=$this->groups("SELECT d.document_type state,COUNT(*) n FROM document_requests d WHERE d.created_at>=? AND d.created_at<?$dw GROUP BY d.document_type",$docArgs);
        $types=array_replace(array_fill_keys(array_keys(DocumentRequestCatalog::services()),0),$types);
        $auto=$this->count("SELECT COUNT(*) n FROM document_requests d WHERE d.created_at>=? AND d.created_at<?$dw AND EXISTS(SELECT 1 FROM admin_action_audit_logs a WHERE a.action_type='document_request_status_changed' AND JSON_EXTRACT(a.metadata_json,'$.request_id')=d.id AND JSON_EXTRACT(a.metadata_json,'$.approval_mode')='server_owned_eligibility')",$docArgs);
        $fees=$this->rows("SELECT COUNT(*) requests,COALESCE(SUM(ff.amount_centavos),0) expected_centavos,SUM(CASE WHEN ff.amount_centavos IS NULL THEN 1 ELSE 0 END) unknown_fee_requests FROM document_requests d LEFT JOIN document_request_fees ff ON ff.request_id=d.id WHERE d.created_at>=? AND d.created_at<?$dw",$docArgs)[0];$fees=array_map('intval',$fees);
        $fees['unpaid_due_centavos']=(int)$this->rows('SELECT COALESCE(SUM(ff.amount_centavos),0) amount FROM document_requests d JOIN document_request_fees ff ON ff.request_id=d.id WHERE d.created_at>=? AND d.created_at<?'.$dw.' AND '.self::paymentStateSql()."='unpaid'",$docArgs)[0]['amount'];
        $payments=$this->groups('SELECT '.self::paymentStateSql()." state,COUNT(*) n FROM document_requests d WHERE d.created_at>=? AND d.created_at<?$dw GROUP BY ".self::paymentStateSql(),$docArgs);
        $cashRef=$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?"CONCAT('CASH-',rc.id)":"'CASH-'||rc.id";
        $cashJoin=' FROM document_receipts rc JOIN document_requests d ON '.self::receiptBinding();
        $cashGuard=" AND rc.payment_ref=$cashRef AND EXISTS(SELECT 1 FROM document_finance_audit fa WHERE fa.request_id=d.id AND fa.event_type='physical_cash_received' AND JSON_EXTRACT(fa.metadata_json,'$.receipt_id')=rc.id)";
        $cash=$this->rows("SELECT COUNT(*) receipt_count,COALESCE(SUM(rc.amount_centavos),0) collected_centavos$cashJoin WHERE rc.created_at>=? AND rc.created_at<?$cashGuard$dw",$docArgs)[0];$cash=array_map('intval',$cash);
        $cash['refunded_centavos']=0;$cash['voided_centavos']=0;
        foreach($this->rows("SELECT re.kind,COALESCE(SUM(rc.amount_centavos),0) amount FROM document_receipt_events re JOIN document_receipts rc ON rc.id=re.receipt_id JOIN document_requests d ON ".self::receiptBinding()." WHERE re.created_at>=? AND re.created_at<?$cashGuard$dw GROUP BY re.kind",$docArgs)as $row)$cash[$row['kind']==='refund'?'refunded_centavos':'voided_centavos']=(int)$row['amount'];
        $cash['net_centavos']=$cash['collected_centavos']-$cash['refunded_centavos']-$cash['voided_centavos'];
        $cash['digital_receipts']=$this->count("SELECT COUNT(*) n$cashJoin WHERE rc.created_at>=? AND rc.created_at<?$dw",$docArgs);
        $day=$this->day('rc.created_at');$cashTrend=$this->rows("SELECT $day day,COALESCE(SUM(rc.amount_centavos),0) amount_centavos$cashJoin WHERE rc.created_at>=? AND rc.created_at<?$cashGuard$dw GROUP BY $day ORDER BY $day",$docArgs);
        $cashTrend=array_map(fn($r)=>['day'=>$r['day'],'amount_centavos'=>(int)$r['amount_centavos']],$cashTrend);
        $services=[];$trends=[];
        foreach(['appointments','complaints']as $table){$where='s.created_at>=? AND s.created_at<?';$args=$range;
            if($rw!==''){$where.=" AND EXISTS(SELECT 1 FROM residents r WHERE r.id=s.resident_id$rw)";$args=array_merge($args,$ra);}
            $services[$table]=$this->groups("SELECT s.status state,COUNT(*) n FROM $table s WHERE $where GROUP BY s.status",$args);
            $trends[$table]=$this->trend("$table s",'s.created_at',$where,$args);
        }
        $upcomingArgs=$range;$aw='a.appointment_date>=? AND a.appointment_date<=?';$upcomingArgs=[$from,$through];
        if($rw!==''){$aw.=" AND EXISTS(SELECT 1 FROM residents r WHERE r.id=a.resident_id$rw)";$upcomingArgs=array_merge($upcomingArgs,$ra);}
        $upcoming=$this->count("SELECT COUNT(*) n FROM appointments a WHERE $aw AND a.status IN ('pending','approved') AND a.appointment_date>=?",array_merge($upcomingArgs,[(new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->format('Y-m-d')]));
        return ['contract'=>'administrative-analytics.v1','from'=>$from,'through'=>$through,'timezone'=>'Asia/Manila','filters'=>$f,'generated_at_utc'=>gmdate('Y-m-d\TH:i:s\Z'),
            'residents'=>$resident,'registration_backlog'=>$backlog,'accounts_created'=>$accounts,'intake_states'=>$intakes,'purok_distribution'=>$this->groups("SELECT r.purok state,COUNT(*) n FROM residents r WHERE 1=1$rw GROUP BY r.purok",$ra),
            'documents'=>['total'=>array_sum($status),'status'=>$status,'types'=>$types,'automatically_approved'=>$auto,'preparation'=>($status['approved']??0)+($status['in_progress']??0),'cancellation_supported'=>false],
            'expected_fees'=>$fees,'payment_states'=>$payments,'physical_payments'=>$cash,'services'=>$services,'upcoming_appointments'=>$upcoming,'slot_availability'=>['state'=>'use_existing_date_specific_booking_schedule','reason'=>'Appointment rows alone do not establish available capacity.'],
            'trends'=>array_merge($trends,['registrations'=>$this->trend('users u','u.created_at',"u.role='resident' AND u.created_at>=? AND u.created_at<?$uw",array_merge($range,$rw===''?[]:$ra)),
                'documents'=>$this->trend('document_requests d','d.created_at',"d.created_at>=? AND d.created_at<?$dw",$docArgs),'physical_collections'=>$cashTrend]),
            'definitions'=>['population'=>'All current masterlist rows matching resident/purok filters, not a census estimate. Linked/verified-active counts use distinct account IDs, not duplicate masterlist links. Verified active requires a linked verified resident account plus verified active masterlist record and excludes the existing login-disabled @demo.invalid namespace.',
                'period'=>'Account/intake/request/appointment/complaint cohorts were created within the selected inclusive Manila dates and use their current status. No historical status reconstruction.',
                'money'=>'Expected fees are all saved quotes for requests created in range, including rejected records, not revenue or a receivable total. Unpaid due excludes free/rejected/settled requests. Physical cash requires a matching owned CASH receipt and collection audit. Collections/reversals are dated independently in range; negative net is valid. Other historical recorded receipts remain distinct.',
                'filters'=>'Resident/purok filters apply across sections. Document type/status/payment filters affect documents and finances only. Population/purok/registration backlog are current stock; all trends and new-account cohorts use the selected period. Upcoming appointments use scheduled dates in range, relative to today.',
                'automatic'=>'Only the recorded server-owned approval audit proves automatic approval; status approved alone is not proof. Deleted rows are not reconstructed. No document cancellation status is invented.']];
    }
}
