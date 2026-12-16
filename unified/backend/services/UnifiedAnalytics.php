<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentWorkflowException.php';

final class UnifiedAnalytics
{
    public function __construct(private readonly PDO $db,private readonly ?Closure $preservedAdmin=null) {}
    /** Inclusive local dates, half-open UTC query range. Definitions travel with counts. */
    public static function range(string $from,string $to): array
    {
        $zone=new DateTimeZone('Asia/Manila');$values=[];
        foreach([$from,$to]as $text){$d=DateTimeImmutable::createFromFormat('!Y-m-d',$text,$zone);
            if(!$d||$d->format('Y-m-d')!==$text)throw new DocumentWorkflowException('Use valid YYYY-MM-DD dates.');$values[]=$d;}
        if($values[1]<$values[0]||$values[0]->diff($values[1])->days>366)throw new DocumentWorkflowException('Select an ordered range of at most 367 days.');
        return [$values[0]->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            $values[1]->modify('+1 day')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')];
    }
    private function group(string $table,string $field,array $range): array
    {
        // All identifiers are fixed server constants in dashboard(), never request input.
        $s=$this->db->prepare("SELECT $field AS state,COUNT(*) AS total FROM $table WHERE created_at>=? AND created_at<? GROUP BY $field");$s->execute($range);
        $counts=[];foreach($s->fetchAll(PDO::FETCH_ASSOC)as $r)$counts[$r['state']]=(int)$r['total'];ksort($counts);return $counts;
    }
    public function dashboard(int $actor,string $from,string $to,?array $filters=null): array
    {
        // Own a read-only consistent snapshot. Never commit a caller's transaction.
        if($this->db->inTransaction())throw new DocumentWorkflowException('Analytics requires an independent read snapshot.',409);
        if($this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql')$this->db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->db->beginTransaction();
        try{$v=$this->snapshot($actor,$from,$to);
            if($filters!==null){require_once __DIR__.'/AdministrativeAnalytics.php';$v['details']=(new AdministrativeAnalytics($this->db))->report($from,$to,AdministrativeAnalytics::filters($filters));}
            $this->db->commit();return $v;}
        catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    private function snapshot(int $actor,string $from,string $to):array
    {
        $s=$this->db->prepare('SELECT role,verification_status FROM users WHERE id=?');$s->execute([$actor]);$u=$s->fetch(PDO::FETCH_ASSOC);
        if(!$u||$u['role']!=='admin'||($u['verification_status']!=='verified'
            &&($u['verification_status']!=='unverified'||$this->preservedAdmin===null||($this->preservedAdmin)($actor,$u)!==true)))
            throw new DocumentWorkflowException('Administrator access required.',403);
        $range=self::range($from,$to);
        $groups=['accounts'=>$this->group('users','verification_status',$range),
            'registration_intakes'=>$this->group('registration_intakes','workflow_state',$range),
            'resident_verification'=>$this->group('residents','verification_status',$range),
            'resident_masterlist'=>$this->group('residents','masterlist_status',$range),
            'resident_record_sources'=>$this->group('residents','record_source',$range),
            'documents'=>$this->group('document_requests','status',$range),
            'appointments'=>$this->group('appointments','status',$range),
            'complaints'=>$this->group('complaints','status',$range),
            'admin_activity'=>$this->group('admin_action_audit_logs','action_type',$range)];
        $s=$this->db->prepare("SELECT COUNT(*) AS issued_count,COALESCE(SUM(r.amount_centavos),0) AS issued_centavos,
            COALESCE(SUM(CASE WHEN e.kind='refund' THEN r.amount_centavos ELSE 0 END),0) AS refunded_centavos,
            COALESCE(SUM(CASE WHEN e.kind='void' THEN r.amount_centavos ELSE 0 END),0) AS voided_centavos
            FROM document_receipts r LEFT JOIN document_receipt_events e ON e.receipt_id=r.id WHERE r.created_at>=? AND r.created_at<?");
        $s->execute($range);$financial=array_map('intval',$s->fetch(PDO::FETCH_ASSOC));
        $financial['net_centavos']=$financial['issued_centavos']-$financial['refunded_centavos']-$financial['voided_centavos'];
        $s=$this->db->prepare('SELECT COUNT(*) FROM document_requests d LEFT JOIN document_request_fees f ON f.request_id=d.id WHERE d.created_at>=? AND d.created_at<? AND f.amount_centavos IS NULL');$s->execute($range);
        $financial['unknown_fee_requests']=(int)$s->fetchColumn();
        $s=$this->db->prepare('SELECT event_type,COUNT(*) AS total FROM document_finance_audit WHERE created_at>=? AND created_at<? GROUP BY event_type');$s->execute($range);
        $activity=[];foreach($s->fetchAll(PDO::FETCH_ASSOC)as $r)$activity[$r['event_type']]=(int)$r['total'];
        $s=$this->db->prepare('SELECT COUNT(*) AS records,SUM(CASE WHEN user_id IS NULL THEN 1 ELSE 0 END) AS unlinked_records FROM residents WHERE created_at>=? AND created_at<?');$s->execute($range);
        $residents=array_map('intval',$s->fetch(PDO::FETCH_ASSOC));$residents['linked_records']=$residents['records']-$residents['unlinked_records'];
        $s=$this->db->prepare("SELECT COALESCE(SUM(amount_centavos),0) FROM document_receipts WHERE created_at>=? AND created_at<?");$s->execute($range);$cash=['recorded_centavos'=>(int)$s->fetchColumn(),'refunded_centavos'=>0,'voided_centavos'=>0];
        $s=$this->db->prepare("SELECT e.kind,COALESCE(SUM(r.amount_centavos),0) AS total FROM document_receipt_events e JOIN document_receipts r ON r.id=e.receipt_id WHERE e.created_at>=? AND e.created_at<? GROUP BY e.kind");$s->execute($range);
        foreach($s->fetchAll(PDO::FETCH_ASSOC)as $event)$cash[$event['kind']==='refund'?'refunded_centavos':'voided_centavos']=(int)$event['total'];
        $cash['net_recorded_centavos']=$cash['recorded_centavos']-$cash['refunded_centavos']-$cash['voided_centavos'];
        return ['snapshot_consistent'=>true,'resident_records'=>$residents,'resident_definition'=>'Resident records created in range, grouped by current verification/masterlist state. Accounts and activity are separate cohorts; this is not a census population estimate.',
            'financial_events'=>$cash,'financial_events_definition'=>'Recorded collections and trusted reversals dated in range, independently of original receipt date. Not an official revenue statement.',
            'timezone'=>'Asia/Manila','from'=>$from,'through'=>$to,'utc_from'=>$range[0],'utc_before'=>$range[1],
            'definition'=>'Cohorts created in range, grouped by current status; financial reversals are current lifetime state of receipts issued in range, not cash flow by reversal date.',
            'groups'=>$groups,'financial'=>$financial,'finance_activity'=>$activity,'currency'=>'PHP',
            'issued_document_count'=>$groups['documents']['released']??0];
    }
}
