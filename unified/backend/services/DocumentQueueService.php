<?php
declare(strict_types=1);
require_once __DIR__ . '/DocumentWorkflowException.php';
require_once __DIR__ . '/DocumentServicePolicy.php';
final class DocumentQueueService
{
    public const STATUSES=['pending','approved','rejected','in_progress','ready_for_pickup','released'];
    /** Read visibility does not confer document decision, printing or fee authority. */
    public static function policyForRead(array $configuration): ?DocumentServicePolicy
    {
        try { return DocumentServicePolicy::fromConfiguration($configuration); }
        catch (DocumentWorkflowException) { return null; }
    }
    public static function policyState(?DocumentServicePolicy $policy,string $type): array
    {
        try {
            $service=$policy?->service($type);
            return ['document_actions_available'=>$service!==null,
                'document_policy_configured'=>$service!==null,
                'automatic_approval_required'=>$service['automatic_approval_enabled']??false];
        } catch (DocumentWorkflowException) {
            return ['document_actions_available'=>false,'document_policy_configured'=>false,'automatic_approval_required'=>false];
        }
    }
    public static function read(PDO $pdo,array $query,string $default='queue'): array
    {
        $policy=null;$retainedPdf=false;$runtime=defined('OROCONNECT_UNIFIED_ACTIVE')&&OROCONNECT_UNIFIED_ACTIVE===true;
        if($runtime){require_once __DIR__.'/../config/UnifiedDevelopment.php';$configuration=UnifiedDevelopment::configuration();$policy=self::policyForRead($configuration);$retainedPdf=isset($configuration['document_pdf_review']);}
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
        if(array_key_exists('request_id',$query)){
            $id=$query['request_id'];
            if((!is_int($id)&&!is_string($id))||preg_match('/^[1-9][0-9]{0,9}$/D',(string)$id)!==1||(int)$id>2147483647)throw new DocumentWorkflowException('A valid request reference is required.',422);
            $where.=$where===''?' WHERE ':' AND ';$where.='dr.id=:linked_request_id';$params['linked_request_id']=(int)$id;
        }
        $owns=!$pdo->inTransaction(); if ($owns) { $pdo->beginTransaction(); }
        try {
            $s=$pdo->prepare('SELECT dr.status,COUNT(*) AS n' . $joins . $where . ' GROUP BY dr.status');
            $s->execute($params); $counts=array_fill_keys(array_merge(['all','queue'],self::STATUSES),0);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $group) { $counts[$group['status']]=(int)$group['n']; $counts['all']+=(int)$group['n']; }
            $counts['queue']=$counts['pending']+$counts['in_progress']+$counts['approved'];
            $total=$counts[$status]; $pages=$perPage?max(1,(int)ceil($total/$perPage)):1;
            $page=$page===null?1:min($page,$pages);
            if ($status!=='all') {
                $where.=$where===''?' WHERE ':' AND ';
                if ($status==='queue') { $where.="dr.status IN ('pending','in_progress','approved')"; }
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
            if($runtime&&$rows!==[]){
                $ids=array_map(fn($r)=>(int)$r['id'],$rows);$marks=implode(',',array_fill(0,count($ids),'?'));
                $s=$pdo->prepare('SELECT request_id,schema_json FROM document_request_policy_snapshots WHERE request_id IN ('.$marks.')');$s->execute($ids);$snapshots=[];
                foreach($s->fetchAll(PDO::FETCH_ASSOC)as $snapshot)$snapshots[(int)$snapshot['request_id']]=json_decode($snapshot['schema_json'],true,24,JSON_THROW_ON_ERROR);
                foreach($rows as &$row){$v=$snapshots[(int)$row['id']]??[];
                    $row=array_merge($row,self::policyState($policy,$row['document_type']));
                    $row['retained_pdf_workflow_available']=$retainedPdf;
                    if(($v['snapshot_contract']??null)==='document-request-information.v1'){
                        $row['applicant_information']=$v['applicant_information'];$row['resident_name']=$v['applicant_information']['full_name'];
                        $business=$v['request_information']['business']??[];
                        foreach(['business_name','business_location','owner_manager','postal_address']as $key)if(isset($business[$key]))$row[$key]=$business[$key];
                        $row['business_application_type']=$business['application_type']??null;
                    }
                }unset($row);
            }
            if ($owns) { $pdo->commit(); }
            return ['requests'=>$rows,'counts'=>$counts,'filter'=>$status,'document_policy_configured'=>$runtime?$policy!==null:null,'pagination'=>[
                'page'=>$page,'per_page'=>$perPage,'total'=>$total,'total_pages'=>$pages,
            ]];
        } catch (Throwable $e) { if ($owns && $pdo->inTransaction()) { $pdo->rollBack(); } throw $e; }
    }
}
