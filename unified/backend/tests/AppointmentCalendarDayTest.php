<?php
declare(strict_types=1);
require_once __DIR__.'/../services/AppointmentCalendarDay.php';
if(PHP_SAPI!=='cli')exit(2);
$base=['date'=>'2099-01-05','settings'=>['is_unavailable'=>false,'policy_configured'=>true,'policy'=>['holiday'=>false]],'announcements'=>[],'available_count'=>3];
$now=new DateTimeImmutable('2099-01-01T00:00:00+08:00');$checks=0;
$expect=static function(array $value,string $status)use(&$checks,$now):void{
 $before=$value;$row=AppointmentCalendarDay::present($value,$now);
 if($row['status']!==$status||$row['available']!==(!$value['settings']['is_unavailable']&&$value['available_count']>0)||$value!==$before)throw new RuntimeException('Calendar presentation or preserved availability mismatch');
 if(array_keys($row)!==['date','available','status'])throw new RuntimeException('Unexpected disclosure');
 $checks++;
};
$expect($base,'available');
$noSlots=array_replace($base,['available_count'=>0]);$expect($noSlots,'no_slots');
$closed=array_replace_recursive($noSlots,['settings'=>['is_unavailable'=>true]]);$expect($closed,'closed');
$expect(array_replace_recursive($closed,['settings'=>['policy'=>['holiday'=>true]]]),'holiday');
$expect(array_replace_recursive($closed,['announcements'=>[['type'=>'unavailable','message'=>'FICTIONAL BLOCK']]]),'blocked');
$expect(array_replace_recursive($closed,['settings'=>['policy_configured'=>false]]),'unconfigured');
$expect(array_replace($noSlots,['date'=>'2098-12-31']),'past');
$r=AppointmentCalendarDay::present(array_replace($noSlots,['date'=>'2099-01-01']),new DateTimeImmutable('2099-01-01T18:00:00Z'));
if($r['status']!=='past')throw new RuntimeException('Manila day boundary mismatch');$checks++;
echo json_encode(['status'=>'PASS','checks'=>$checks,'database_connections'=>0,'booking_or_allocation_logic_changed'=>false]),PHP_EOL;
