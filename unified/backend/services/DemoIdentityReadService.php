<?php
declare(strict_types=1);
require_once __DIR__.'/DemoIdentityFixture.php';

/** Admin-controller-only read projection. Never joins operational resident/account tables. */
final class DemoIdentityReadService
{
    public static function read(PDO $pdo,array $input): array
    {
        $view=$input['view']??'accounts';
        if(!is_string($view)||!in_array($view,['accounts','documents','appointments','activity'],true))throw new InvalidArgumentException('Unknown DEMO view.');
        $page=filter_var($input['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
        $q=$input['q']??'';
        if($page===false||!is_string($q)||strlen($q)>100||preg_match('//u',$q)!==1)throw new InvalidArgumentException('Invalid page or search.');
        // Optional synthetic tables are outside the operational migration.
        // Absence is configuration state, not a query returning zero residents.
        $tables="'demo_identity_batches','demo_identity_accounts','demo_identity_residents','demo_identity_operations','demo_identity_events'";
        $driver=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if($driver==='mysql'){
            $found=$pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' AND TABLE_NAME IN ($tables)")->fetchAll(PDO::FETCH_ASSOC);
            $available=count(array_intersect(['demo_identity_batches','demo_identity_accounts','demo_identity_residents','demo_identity_operations','demo_identity_events'],array_column($found,'TABLE_NAME')))===5;
        }
        elseif($driver==='sqlite')$available=(int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name IN ($tables)")->fetchColumn()===5;
        else throw new RuntimeException('Unsupported synthetic metadata driver.');
        if(!$available)return ['configuration_available'=>false,'code'=>'DEMO_DATA_NOT_INSTALLED','batches'=>[],'items'=>[],
            'total'=>null,'page'=>1,'pages'=>0,'summary'=>null];
        $batches=$pdo->query('SELECT batch_id,status,created_at,rolled_back_at FROM demo_identity_batches ORDER BY created_at DESC,batch_id')->fetchAll(PDO::FETCH_ASSOC);
        $batch=$input['batch']??($batches[0]['batch_id']??null);
        if($batch===null)return ['configuration_available'=>true,'batches'=>[],'items'=>[],'total'=>0,'page'=>1,'pages'=>0,'summary'=>null];
        if(!is_string($batch))throw new InvalidArgumentException('Invalid DEMO batch.');
        DemoIdentityFixture::batch($batch);
        if(!in_array($batch,array_column($batches,'batch_id'),true))throw new InvalidArgumentException('Unknown DEMO batch.');
        $where='a.batch_id=?';$args=[$batch];
        if($q!==''){
            // Escape SQL wildcard characters. Bound values cannot become SQL identifiers.
            $search='%'.str_replace(['!','%','_'],['!!','!%','!_'],$q).'%';
            $where.=" AND (r.display_name LIKE ? ESCAPE '!' OR a.demo_account_id LIKE ? ESCAPE '!' OR r.demo_resident_id LIKE ? ESCAPE '!')";
            array_push($args,$search,$search,$search);
        }
        $join=' FROM demo_identity_accounts a JOIN demo_identity_residents r ON r.batch_id=a.batch_id AND r.demo_resident_id=a.demo_resident_id JOIN demo_identity_batches b ON b.batch_id=a.batch_id';
        $fields='a.demo_account_id,a.demo_resident_id,a.account_label,a.id_type,r.display_name,a.batch_id,b.created_at,b.actor_user_id,
            (SELECT COUNT(*) FROM demo_identity_operations x WHERE x.batch_id=a.batch_id AND x.demo_account_id=a.demo_account_id AND x.kind=\'document\') AS document_count,
            (SELECT COUNT(*) FROM demo_identity_operations x WHERE x.batch_id=a.batch_id AND x.demo_account_id=a.demo_account_id AND x.kind=\'appointment\') AS appointment_count,
            (SELECT COUNT(*) FROM demo_identity_events x WHERE x.batch_id=a.batch_id AND x.demo_account_id=a.demo_account_id) AS activity_count';
        $sort='r.ordinal,a.demo_account_id';
        if(in_array($view,['documents','appointments'],true)){
            $join.=' JOIN demo_identity_operations o ON o.batch_id=a.batch_id AND o.demo_account_id=a.demo_account_id';
            $where.=' AND o.kind=?';$args[]=$view==='documents'?'document':'appointment';
            $fields.=',o.operation_id,o.details_json';$sort.=',o.operation_id';
        }elseif($view==='activity'){
            $join.=' JOIN demo_identity_events e ON e.batch_id=a.batch_id AND e.demo_account_id=a.demo_account_id';
            $fields.=',e.event_id,e.action,e.operation_id';$sort.=',e.event_id';
        }
        $s=$pdo->prepare('SELECT COUNT(*)'.$join.' WHERE '.$where);$s->execute($args);$total=(int)$s->fetchColumn();
        $s=$pdo->prepare('SELECT '.$fields.$join.' WHERE '.$where.' ORDER BY '.$sort.' LIMIT 25 OFFSET '.(($page-1)*25));$s->execute($args);$items=$s->fetchAll(PDO::FETCH_ASSOC);
        foreach($items as &$item){
            $item['login_enabled']=false;$item['simulation_only']=true;$item['source']=DemoIdentityFixture::VERSION;$item['actor_type']='demo_provisioner';
            if(isset($item['details_json'])){$item['details']=json_decode($item['details_json'],true,32,JSON_THROW_ON_ERROR);unset($item['details_json']);}
        }unset($item);
        $s=$pdo->prepare('SELECT COUNT(*) FROM demo_identity_accounts WHERE batch_id=?');$s->execute([$batch]);$accounts=(int)$s->fetchColumn();
        $s=$pdo->prepare('SELECT kind,COUNT(*) FROM demo_identity_operations WHERE batch_id=? GROUP BY kind');$s->execute([$batch]);$ops=$s->fetchAll(PDO::FETCH_KEY_PAIR);
        $s=$pdo->prepare('SELECT COUNT(*) FROM demo_identity_events WHERE batch_id=?');$s->execute([$batch]);$events=(int)$s->fetchColumn();
        return ['batches'=>$batches,'batch_id'=>$batch,'view'=>$view,'items'=>$items,'total'=>$total,'page'=>$page,'pages'=>(int)ceil($total/25),'summary'=>['accounts'=>$accounts,'documents'=>(int)($ops['document']??0),'appointments'=>(int)($ops['appointment']??0),'events'=>$events]];
    }
}
