<?php
declare(strict_types=1);
require_once __DIR__.'/../services/ScheduledNotificationTime.php';
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);$checks++;};
$original=date_default_timezone_get();
try {
    $now=new DateTimeImmutable('2026-12-09T00:00:00+00:00');
    foreach(['UTC','America/New_York','Asia/Manila']as $serverZone){
        date_default_timezone_set($serverZone);
        $date=ScheduledNotificationTime::parse('2026-12-09T09:00',$now);
        $check($date->format('c')==='2026-12-09T09:00:00+08:00','Manila interpretation independent of server timezone');
        $check($date->getTimezone()->getName()==='Asia/Manila','Explicit schedule timezone');
    }
    foreach(['tomorrow','2099-02-30T10:00','2099-13-01T10:00','2099-01-01T24:00','2099-01-01T10:60',
        '2099-01-01','2099-01-01T10:00Z','2099-01-01T10:00+08:00','2099-01-01T10:00 trailing',
        '2026-12-09T08:00','2026-12-09T07:59']as $invalid){
        $refused=false;try{ScheduledNotificationTime::parse($invalid,$now);}catch(InvalidArgumentException){$refused=true;}
        $check($refused,'Malformed, rolled calendar, equal or past time refused');
    }
    $check(ScheduledNotificationTime::parse('2028-02-29T12:00',$now)->format('Y-m-d H:i:s')==='2028-02-29 12:00:00','Leap day retained');
    echo "$checks scheduling time checks passed; no database or provider access.\n";
}finally{date_default_timezone_set($original);}
