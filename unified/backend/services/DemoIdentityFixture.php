<?php
declare(strict_types=1);

/** Deterministic fake personas only. No Masterlist, file, provider or environment input. */
final class DemoIdentityFixture
{
    public const VERSION='oroconnect-dedicated-demo-v3';
    public const SIZE=357;
    public const ID_TYPES=['national_id','drivers_license','postal_id'];
    public static function batch(string $batch): void
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/D',$batch)) throw new InvalidArgumentException('Invalid demo batch.');
    }
    public static function hash(array $value): string {return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));}
    public static function plan(string $batch,string $anchor): array
    {
        self::batch($batch);
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$anchor,new DateTimeZone('Asia/Manila'));
        if (!$date || $date->format('Y-m-d')!==$anchor || $anchor<'2020-01-01' || $anchor>'2100-12-31') throw new InvalidArgumentException('Invalid simulation anchor date.');
        if ($date->format('N')==='7') $date=$date->modify('+1 day');
        $rows=[];
        for($n=1;$n<=self::SIZE;$n++) {
            if($n>1 && ($n-1)%16===0) {do {$date=$date->modify('+1 day');}while($date->format('N')==='7');}
            $ordinal=str_pad((string)$n,3,'0',STR_PAD_LEFT);
            $resident='DEMO-RESIDENT-'.$batch.'-'.$ordinal;
            $account='DEMO-ACCOUNT-'.$batch.'-'.$ordinal;
            $start=$date->setTime(8,0)->modify('+'.((($n-1)%16)*30).' minutes');
            $document=['source'=>self::VERSION,'simulation_only'=>true,'document_type'=>'Barangay Certification','purpose_code'=>'proof_of_residency','purpose'=>'Proof of Residency','status'=>'simulation_only'];
            $appointment=['source'=>self::VERSION,'simulation_only'=>true,'reason'=>'DEMO synthetic service inquiry','appointment_date'=>$date->format('Y-m-d'),'start_time'=>$start->format('H:i:s'),'end_time'=>$start->modify('+30 minutes')->format('H:i:s'),'timezone'=>'Asia/Manila','duration_minutes'=>30,'official_id'=>null,'reserves_capacity'=>false,'status'=>'simulation_only'];
            $ops=[];foreach(['document'=>$document,'appointment'=>$appointment] as $kind=>$details)$ops[]=['operation_id'=>hash('sha256',$batch.':'.$ordinal.':'.$kind),'kind'=>$kind,'details_json'=>json_encode($details,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)];
            $events=[];foreach(['registration_simulated'=>null,'demo_association_simulated'=>null,'document_request_simulated'=>$ops[0]['operation_id'],'appointment_simulated'=>$ops[1]['operation_id']] as $action=>$op)$events[]=['event_id'=>hash('sha256',$batch.':'.$ordinal.':'.$action),'action'=>$action,'operation_id'=>$op];
            $rows[]=['ordinal'=>$n,'demo_resident_id'=>$resident,'display_name'=>'DEMO SYNTHETIC RESIDENT '.$ordinal,'demo_account_id'=>$account,'account_label'=>'DEMO NON-LOGIN ACCOUNT '.$ordinal,'id_type'=>self::ID_TYPES[($n-1)%3],'operations'=>$ops,'events'=>$events];
        }
        $payload=['version'=>self::VERSION,'batch_id'=>$batch,'anchor_date'=>$anchor,'identities'=>$rows];
        return $payload+['fixture_sha256'=>self::hash($payload),'counts'=>['residents'=>357,'accounts'=>357,'documents'=>357,'appointments'=>357,'events'=>1428,'id_types'=>array_fill_keys(self::ID_TYPES,119)],'operational_resident_writes'=>0,'operational_user_writes'=>0,'login_enabled'=>false];
    }
}
