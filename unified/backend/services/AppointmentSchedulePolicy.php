<?php
declare(strict_types=1);
require_once __DIR__.'/AppointmentWorkflowException.php';

/** Scheduling arithmetic only. Legacy defaults are compatibility, not approved office policy. */
final class AppointmentSchedulePolicy
{
    public static function legacy():array { return ['working_days'=>[1,2,3,4,5,6], 'opening_time'=>'08:00:00','closing_time'=>'17:00:00','duration_minutes'=>30, 'slot_capacity'=>1, 'daily_capacity'=>1000, 'breaks'=>[], 'closed'=>false, 'holiday'=>false, 'instructions'=>'']; }
    public static function validate(array $p):array
    {
        if(array_diff(array_keys($p),array_keys(self::legacy())))throw new AppointmentWorkflowException('Unknown scheduling policy field.');
        $p=array_replace(self::legacy(),$p);
        $p['opening_time']=AppointmentWorkflowService::time($p['opening_time']);$p['closing_time']=AppointmentWorkflowService::time($p['closing_time']);
        if($p['closing_time']<=$p['opening_time'])throw new AppointmentWorkflowException('Closing time must be after opening time.');
        foreach(['duration_minutes'=>[5,480],'slot_capacity'=>[1,100],'daily_capacity'=>[1,10000]] as $k=>$bounds)
            if(!is_int($p[$k])||$p[$k]<$bounds[0]||$p[$k]>$bounds[1])throw new AppointmentWorkflowException('Invalid '.$k.'.');
        if(!is_array($p['working_days'])||!array_is_list($p['working_days'])||count($p['working_days'])>7||count(array_unique($p['working_days'],SORT_REGULAR))!==count($p['working_days']))throw new AppointmentWorkflowException('Choose distinct working days.');
        foreach($p['working_days'] as $d)if(!is_int($d)||$d<1||$d>7)throw new AppointmentWorkflowException('Working days must use 1 (Monday) to 7 (Sunday).');
        sort($p['working_days']);
        foreach(['closed','holiday']as $k)if(!is_bool($p[$k]))throw new AppointmentWorkflowException('Invalid closure flag.');
        if(!is_string($p['instructions'])||mb_strlen($p['instructions'])>1000)throw new AppointmentWorkflowException('Attendance instructions must contain at most 1000 characters.');
        if(!is_array($p['breaks'])||!array_is_list($p['breaks'])||count($p['breaks'])>8)throw new AppointmentWorkflowException('Use at most eight break periods.');
        $last='00:00:00';$breaks=[];
        foreach($p['breaks']as $b){
            if(!is_array($b)||array_diff(array_keys($b),['start','end']))throw new AppointmentWorkflowException('Invalid break period.');
            $s=AppointmentWorkflowService::time($b['start']??null);$e=AppointmentWorkflowService::time($b['end']??null);
            if($e<=$s)throw new AppointmentWorkflowException('A break must end after it starts.');
            $breaks[]=['start'=>$s,'end'=>$e];
        }
        usort($breaks,static fn($a,$b)=>strcmp($a['start'],$b['start']));
        foreach($breaks as $b){if($b['start']<$last)throw new AppointmentWorkflowException('Break periods must not overlap.');$last=$b['end'];}
        $p['breaks']=$breaks;return $p;
    }
    public static function slots(array $s):array
    {
        $p=$s['policy']??self::legacy();$zone=new DateTimeZone('Asia/Manila');
        $at=new DateTimeImmutable($s['date'].' '.$s['start_working_time'],$zone);$end=new DateTimeImmutable($s['date'].' '.$s['end_working_time'],$zone);$out=[];
        while(($next=$at->modify('+'.$p['duration_minutes'].' minutes'))<=$end){
            $slot=['start'=>$at->format('H:i:s'),'end'=>$next->format('H:i:s')];$blocked=false;
            foreach($p['breaks']as $b)if($slot['start']<$b['end']&&$b['start']<$slot['end'])$blocked=true;
            if(!$blocked)$out[]=$slot;$at=$next;
        }
        return $out;
    }
    public static function available(array $slot,array $occupied,string $date,DateTimeImmutable $now,array $p):bool
    {
        $now=$now->setTimezone(new DateTimeZone('Asia/Manila'));
        if($date<$now->format('Y-m-d')||($date===$now->format('Y-m-d')&&$slot['start']<=$now->format('H:i:s'))||count($occupied)>=$p['daily_capacity'])return false;
        // Sweep actual intervals; historical partial overlaps cannot overfill any instant.
        $points=[$slot['start']];foreach($occupied as $r)if($r['start_time']>$slot['start']&&$r['start_time']<$slot['end'])$points[]=$r['start_time'];
        foreach($points as $t){$n=0;foreach($occupied as $r)if($r['start_time']<=$t&&$t<$r['end_time'])$n++;if($n>=$p['slot_capacity'])return false;}
        return true;
    }
    public static function preserves(array $s,array $occupied):bool
    {
        if(!$occupied)return true;
        if($s['is_unavailable']||count($occupied)>$s['policy']['daily_capacity'])return false;
        $slots=self::slots($s);
        foreach($occupied as $r){
            if(!array_filter($slots,static fn($t)=>$t['start']===$r['start_time']&&$t['end']===$r['end_time']))return false;
            $others=array_values(array_filter($occupied,static fn($other)=>$other['id']!==$r['id']));
            if(!self::available(['start'=>$r['start_time'],'end'=>$r['end_time']],$others,$s['date'],new DateTimeImmutable('1000-01-01',new DateTimeZone('Asia/Manila')),$s['policy']))return false;
        }
        return true;
    }
}
