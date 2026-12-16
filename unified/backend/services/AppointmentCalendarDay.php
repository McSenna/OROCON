<?php
declare(strict_types=1);

/** Display metadata only. Never allocates,changes or approves an appointment. */
final class AppointmentCalendarDay
{
    public static function present(array $day,?DateTimeImmutable $now=null):array
    {
        $date=$day['date'];$settings=$day['settings'];
        $available=!$settings['is_unavailable']&&$day['available_count']>0;
        $today=($now??new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->setTimezone(new DateTimeZone('Asia/Manila'))->format('Y-m-d');
        $status=$available?'available':'no_slots';
        if(!$available){
            if($date<$today)$status='past';
            elseif(($settings['policy_configured']??false)!==true)$status='unconfigured';
            elseif(array_filter($day['announcements'],static fn(array $a):bool=>$a['type']==='unavailable'))$status='blocked';
            elseif(($settings['policy']['holiday']??false)===true)$status='holiday';
            elseif($settings['is_unavailable'])$status='closed';
        }
        // Zero eligible slots may mean capacity,owner/official conflicts or elapsed
        // times. Do not label all of those "fully booked" or disclose other users.
        return ['date'=>$date,'available'=>$available,'status'=>$status];
    }
}
