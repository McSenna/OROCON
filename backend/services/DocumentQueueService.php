<?php
declare(strict_types=1);
require_once __DIR__ . '/DocumentWorkflowException.php';
final class DocumentQueueService
{
    public const STATUSES=['pending','approved','rejected','in_progress','ready_for_pickup','released'];
    public static function read(PDO $pdo,array $query,string $default='queue'): array
    {
        $raw=$query['status']??$default;
        if (!is_string($raw)) { throw new DocumentWorkflowException('Invalid status filter.'); }
        $status=strtolower(trim($raw)); if ($status==='') { $status='all'; }
        if (!in_array($status,array_merge(['all','queue'],self::STATUSES),true)) { throw new DocumentWorkflowException('Invalid status filter.'); }
        $search=$query['q']??'';
        if (!is_string($search) || mb_strlen($search)>150) { throw new DocumentWorkflowException('Search must contain at most 150 characters.'); }
        $page=null; $perPage=null;
        if (isset($query['page']) || isset($query['per_page'])) {
            $page=filter_var($query['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $perPage=filter_var($query['per_page']??20,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100]]);
            if ($page===false || $perPage===false) { throw new DocumentWorkflowException('Invalid page or page size.'); }
        }
        $joins=' FROM document_requests dr LEFT JOIN users u ON u.id=dr.user_id LEFT JOIN residents r ON r.id=dr.resident_id';
        $where=''; $params=[];
        if (trim($search)!=='') {
            $literal='%' . strtr(trim($search),['='=>'==','%'=>'=%','_'=>'=_']) . '%';
            $columns=['dr.purpose','dr.document_type','u.name','u.email','r.resident_code',"CONCAT_WS(' ',r.first_name,r.middle_name,r.last_name,r.suffix)"];
            $parts=[];
            foreach ($columns as $i=>$column) { $parts[]=$column . " LIKE :q$i ESCAPE '='"; $params['q' . $i]=$literal; }
            $where=' WHERE (' . implode(' OR ',$parts) . ')';
        }
        $owns=!$pdo->inTransaction(); if ($owns) { $pdo->beginTransaction(); }
        try {
            $s=$pdo->prepare('SELECT dr.status,COUNT(*) AS n' . $joins . $where . ' GROUP BY dr.status');
            $s->execute($params); $counts=array_fill_keys(array_merge(['all','queue'],self::STATUSES),0);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $group) { $counts[$group['status']]=(int)$group['n']; $counts['all']+=(int)$group['n']; }
            $counts['queue']=$counts['pending']+$counts['in_progress'];
            $total=$counts[$status]; $pages=$perPage?max(1,(int)ceil($total/$perPage)):1;
            $page=$page===null?1:min($page,$pages);
            if ($status!=='all') {
                $where.=$where===''?' WHERE ':' AND ';
                if ($status==='queue') { $where.="dr.status IN ('pending','in_progress')"; }
                else { $where.='dr.status=:status'; $params['status']=$status; }
            }
            $sql="SELECT dr.id,dr.user_id,dr.resident_id,dr.request_source,dr.created_by,
                dr.document_type,dr.purpose,dr.status,dr.admin_notes,dr.created_at,dr.updated_at,dr.processed_at,dr.approved_by,
                u.name AS user_name,u.email AS user_email,u.phone_number AS user_phone,
                r.resident_code,r.purok AS resident_purok,r.address AS resident_address,
                NULLIF(TRIM(CONCAT_WS(' ',r.first_name,r.middle_name,r.last_name,r.suffix)),'') AS resident_name,
                cu.name AS created_by_name,bcd.application_type AS business_application_type,bcd.business_name,
                bcd.business_location,bcd.owner_manager,bcd.postal_address" . $joins .
                ' LEFT JOIN users cu ON cu.id=dr.created_by LEFT JOIN business_clearance_details bcd ON bcd.document_request_id=dr.id' . $where .
                ' ORDER BY dr.created_at DESC,dr.id DESC';
            if ($perPage!==null) { $sql.=' LIMIT ' . $perPage . ' OFFSET ' . (($page-1)*$perPage); }
            $s=$pdo->prepare($sql); $s->execute($params); $rows=$s->fetchAll(PDO::FETCH_ASSOC);
            if ($owns) { $pdo->commit(); }
            return ['requests'=>$rows,'counts'=>$counts,'filter'=>$status,'pagination'=>[
                'page'=>$page,'per_page'=>$perPage,'total'=>$total,'total_pages'=>$pages,
            ]];
        } catch (Throwable $e) { if ($owns && $pdo->inTransaction()) { $pdo->rollBack(); } throw $e; }
    }
}
