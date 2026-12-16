<?php
declare(strict_types=1);
require_once __DIR__.'/DemoAccountPolicy.php';

/** Read-only projection; never merges simulations into operational service totals. */
final class SyntheticDemoReadService
{
    public static function read(PDO $pdo, array $input): array
    {
        $batches=$pdo->query('SELECT batch_id,status,relationship_mode,created_at,rolled_back_at FROM synthetic_demo_batches ORDER BY created_at DESC,batch_id')->fetchAll(PDO::FETCH_ASSOC);
        $batch=$input['batch']??($batches[0]['batch_id']??null);
        if ($batch===null) return ['batches'=>[],'items'=>[],'total'=>0,'page'=>1,'pages'=>0,'summary'=>null];
        if (!is_string($batch)) throw new InvalidArgumentException('Select a valid demo batch.');
        DemoAccountPolicy::batch($batch);
        $view=$input['view']??'accounts';
        if (!is_string($view) || !in_array($view,['accounts','documents','appointments','activity'],true)) throw new InvalidArgumentException('Unknown demo view.');
        $page=filter_var($input['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
        if ($page===false) throw new InvalidArgumentException('Invalid page.');
        $q=$input['q']??'';
        if (!is_string($q) || strlen($q)>150 || preg_match('//u',$q)!==1) throw new InvalidArgumentException('Invalid search.');
        $where='a.batch_id=?'; $args=[$batch];
        if ($q!=='') { $where.=" AND (LOCATE(?,u.name)>0 OR LOCATE(?,u.email)>0 OR CAST(a.resident_id AS CHAR)=?)";array_push($args,$q,$q,$q); }
        $join=' FROM synthetic_demo_accounts a JOIN users u ON u.id=a.user_id JOIN residents r ON r.id=a.resident_id JOIN synthetic_demo_batches b ON b.batch_id=a.batch_id';
        $fields="a.resident_id,a.user_id,a.id_type,u.name,u.email,u.verification_status,'synthetic_demo' AS source,a.batch_id,a.created_at,b.actor_user_id,b.relationship_mode,r.user_id AS real_user_id,
            (SELECT COUNT(*) FROM synthetic_demo_operations ac WHERE ac.batch_id=a.batch_id AND ac.resident_id=a.resident_id AND ac.kind='document') AS document_count,
            (SELECT COUNT(*) FROM synthetic_demo_operations ac WHERE ac.batch_id=a.batch_id AND ac.resident_id=a.resident_id AND ac.kind='appointment') AS appointment_count,
            (SELECT COUNT(*) FROM synthetic_demo_events ac WHERE ac.batch_id=a.batch_id AND ac.resident_id=a.resident_id) AS activity_count";
        if (in_array($view,['documents','appointments'],true)) {
            $join.=' JOIN synthetic_demo_operations o ON o.batch_id=a.batch_id AND o.resident_id=a.resident_id';
            $where.=' AND o.kind=?';$args[]=$view==='documents'?'document':'appointment';
            $fields.=',o.id AS operation_id,o.details_json,o.created_at AS operation_created_at';
        } elseif ($view==='activity') {
            $join.=' JOIN synthetic_demo_events e ON e.batch_id=a.batch_id AND e.resident_id=a.resident_id';
            $fields.=",e.id AS event_id,e.action,e.operation_id,e.created_at AS event_created_at,'demo_provisioner' AS actor_type";
        }
        $s=$pdo->prepare('SELECT COUNT(*)'.$join.' WHERE '.$where);$s->execute($args);$total=(int)$s->fetchColumn();
        $sort=$view==='activity'?'e.created_at,e.id':'a.resident_id';
        $offset=($page-1)*25;
        $s=$pdo->prepare('SELECT '.$fields.$join.' WHERE '.$where.' ORDER BY '.$sort.' LIMIT 25 OFFSET '.$offset);$s->execute($args);
        $items=$s->fetchAll(PDO::FETCH_ASSOC);
        foreach ($items as &$item) {
            $item['login_enabled']=false;
            $item['demo_association']=true;
            if (isset($item['details_json'])) {$item['details']=json_decode($item['details_json'],true,512,JSON_THROW_ON_ERROR);unset($item['details_json']);}
        } unset($item);
        $s=$pdo->prepare('SELECT COUNT(*) FROM synthetic_demo_accounts WHERE batch_id=?');$s->execute([$batch]);$accounts=(int)$s->fetchColumn();
        $s=$pdo->prepare('SELECT kind,COUNT(*) FROM synthetic_demo_operations WHERE batch_id=? GROUP BY kind');$s->execute([$batch]);$ops=$s->fetchAll(PDO::FETCH_KEY_PAIR);
        return ['batches'=>$batches,'batch_id'=>$batch,'view'=>$view,'items'=>$items,'total'=>$total,'page'=>$page,'pages'=>(int)ceil($total/25),
            'summary'=>['accounts'=>$accounts,'documents'=>(int)($ops['document']??0),'appointments'=>(int)($ops['appointment']??0),'source'=>'synthetic_demo']];
    }
}
