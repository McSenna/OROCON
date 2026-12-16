<?php
declare(strict_types=1);

/** Read-only illustrative scenarios. Never persisted, counted as extra events or attributed to residents. */
final class DemoPresentationScenario
{
    public const VERSION='oroconnect-demo-presentation-v1';
    public const DOCUMENT_STATUSES=['pending','in_progress','approved','ready_for_pickup','released','rejected'];
    public const APPOINTMENT_STATUSES=['pending','approved','completed','cancelled','rejected'];
    public static function make(int $ordinal,string $anchor):array
    {
        if($ordinal<1||$ordinal>357)throw new InvalidArgumentException('DEMO ordinal unavailable.');
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$anchor,new DateTimeZone('Asia/Manila'));
        if(!$date||$date->format('Y-m-d')!==$anchor||$anchor<'2020-01-01'||$anchor>'2100-12-31')throw new InvalidArgumentException('DEMO date unavailable.');
        $first=['Ana','Marco','Lia','Paolo','Maya','Rafael','Nina','Carlo','Sofia','Miguel','Elena','Luis','Clara','Adrian','Isabel','Gabriel','Julia'];
        $last=['Reyes','Santos','Cruz','Garcia','Ramos','Mendoza','Torres','Flores','Rivera','Castillo','Bautista','Aquino','Navarro','Mercado','Villanueva','Soriano','Del Rosario','Santiago','Dizon','Salazar','Valdez'];
        $name=$first[($ordinal-1)%count($first)].' '.$last[intdiv($ordinal-1,count($first))];
        $documentStatus=self::DOCUMENT_STATUSES[($ordinal-1)%6];
        $appointmentStatus=self::APPOINTMENT_STATUSES[($ordinal-1)%5];
        $documentDate=$date->modify('-'.(45-($ordinal-1)%40).' days')->setTime(8,0);
        $documentPath=['pending','in_progress','approved','ready_for_pickup','released'];
        $documentPath=$documentStatus==='rejected'?['pending','in_progress','rejected']:array_slice($documentPath,0,array_search($documentStatus,$documentPath,true)+1);
        $history=static function(array $statuses,DateTimeImmutable $start):array{
            $out=[];foreach($statuses as $i=>$status)$out[]=['status'=>$status,'at'=>$start->modify('+'.($i*2).' hours')->format(DateTimeInterface::ATOM),'simulation_only'=>true,'attribution'=>'illustrative scenario; not a recorded resident action'];return $out;
        };
        $scheduled=$date->modify((in_array($appointmentStatus,['pending','approved'],true)?'+':'-').(($ordinal-1)%14+1).' days')->setTime(9,0);
        $appointmentPath=match($appointmentStatus){'pending'=>['pending'],'approved'=>['pending','approved'],'completed'=>['pending','approved','completed'],default=>['pending',$appointmentStatus]};
        $appointmentHistory=$history($appointmentPath,$scheduled->modify('-3 days'));
        if($appointmentStatus==='completed')$appointmentHistory[count($appointmentHistory)-1]['at']=$scheduled->modify('+30 minutes')->format(DateTimeInterface::ATOM);
        $documents=['Barangay Clearance','Barangay Certification','Certificate of Indigency','Business Clearance'];
        return ['version'=>self::VERSION,'simulation_only'=>true,'presentation_only'=>true,
            'notice'=>'Fictional alias, statuses and timeline are illustrative. Stored batch data and operational statistics are unchanged.',
            'fictional_name'=>'DEMO · '.$name.' · '.str_pad((string)$ordinal,3,'0',STR_PAD_LEFT),
            'document'=>['document_type'=>$documents[($ordinal-1)%4],'purpose'=>'DEMO simulated proof of residency / service inquiry',
                'status'=>$documentStatus,'submitted_at'=>$documentDate->format(DateTimeInterface::ATOM),'history'=>$history($documentPath,$documentDate)],
            'appointment'=>['reason'=>'DEMO simulated barangay service consultation','status'=>$appointmentStatus,
                'appointment_date'=>$scheduled->format('Y-m-d'),'start_time'=>'09:00:00','end_time'=>'09:30:00','timezone'=>'Asia/Manila',
                'reserves_capacity'=>false,'official_id'=>null,'history'=>$appointmentHistory],
            'event_times'=>['registration_simulated'=>$date->modify('-60 days')->setTime(8,0)->format(DateTimeInterface::ATOM),
                'demo_association_simulated'=>$date->modify('-59 days')->setTime(8,0)->format(DateTimeInterface::ATOM),
                'document_request_simulated'=>$documentDate->format(DateTimeInterface::ATOM),
                'appointment_simulated'=>$scheduled->modify('-3 days')->format(DateTimeInterface::ATOM)]];
    }
}

/** Projection over the existing read model; no changes to its fixture/provisioner. */
final class DemoPresentationReadService
{
    public static function read(PDO $pdo,array $input):array
    {
        require_once __DIR__.'/DemoIdentityReadService.php';
        $data=DemoIdentityReadService::read($pdo,$input);
        if(!isset($data['batch_id']))return $data;
        $s=$pdo->prepare('SELECT anchor_date,generator_version FROM demo_identity_batches WHERE batch_id=?');$s->execute([$data['batch_id']]);$batch=$s->fetch(PDO::FETCH_ASSOC);
        if(!$batch||$batch['generator_version']!==DemoIdentityFixture::VERSION)throw new RuntimeException('DEMO generator differs.');
        foreach($data['items'] as &$item){
            if(!preg_match('/\ADEMO-ACCOUNT-'.preg_quote($data['batch_id'],'/').'-(\d{3})\z/D',$item['demo_account_id'],$m))throw new RuntimeException('DEMO identity format differs.');
            $item['scenario']=DemoPresentationScenario::make((int)$m[1],$batch['anchor_date']);
        }unset($item);
        $s=$pdo->prepare('SELECT r.ordinal,o.kind FROM demo_identity_operations o JOIN demo_identity_accounts a ON a.batch_id=o.batch_id AND a.demo_account_id=o.demo_account_id JOIN demo_identity_residents r ON r.batch_id=a.batch_id AND r.demo_resident_id=a.demo_resident_id WHERE o.batch_id=? ORDER BY r.ordinal,o.kind LIMIT 715');$s->execute([$data['batch_id']]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)>714)throw new RuntimeException('DEMO operation bound exceeded.');
        $counts=['document'=>[],'appointment'=>[]];
        foreach($rows as $r){$scenario=DemoPresentationScenario::make((int)$r['ordinal'],$batch['anchor_date']);
            if(!isset($counts[$r['kind']]))throw new RuntimeException('DEMO operation kind differs.');
            $status=$scenario[$r['kind']]['status'];$counts[$r['kind']][$status]=($counts[$r['kind']][$status]??0)+1;
        }
        $data['scenario_statistics']=['presentation_only'=>true,'source'=>'existing selected-batch operations','statuses'=>$counts,
            'notice'=>'Illustrative status distribution; excluded from operational dashboard totals.'];
        return $data;
    }
}
