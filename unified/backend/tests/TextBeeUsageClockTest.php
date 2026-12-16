<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../services/TextBeeCommittedDelivery.php';
// Exercise the native wall clock across a simulated slow quota GET. No socket,
// real provider, private credential, or application database is used.
$root=sys_get_temp_dir().DIRECTORY_SEPARATOR.'oroconnect-textbee-clock-'.bin2hex(random_bytes(8));
if(!mkdir($root,0700))throw new RuntimeException('PRIVATE_TEST_DIRECTORY_REQUIRED');
$file=$root.DIRECTORY_SEPARATOR.'textbee-delivery-ledger.json';$checks=0;$posts=0;$reads=0;$observed=0;$ok=false;
function clockCheck(bool $value):void{global $checks;if(!$value)throw new RuntimeException('TEXTBEE_NATIVE_CLOCK_CHECK_FAILED');$checks++;}
try{
    $read=static function()use(&$reads,&$observed):array{
        $reads++;$start=time();$deadline=microtime(true)+2;
        do{usleep(10000);}while(time()===$start&&microtime(true)<$deadline);
        if(time()<=$start)throw new RuntimeException('CLOCK_BOUNDARY_NOT_OBSERVED');
        $observed=time();
        return ['observed_at'=>$observed,'body'=>['plan'=>['name'=>'free','price'=>null,'interval'=>null],'status'=>'active','paymentHold'=>false,
            'messages'=>['today'=>['used'=>0,'limit'=>50,'remaining'=>50],
            'period'=>['used'=>0,'limit'=>300,'remaining'=>300,'startedAt'=>gmdate('Y-m-01\T00:00:00\Z',$observed),
                'resetsAt'=>gmdate('Y-m-d\TH:i:s\Z',strtotime('+1 month',strtotime(gmdate('Y-m-01',$observed).'T00:00:00Z')))]]]];
    };
    $send=static function(array $request)use(&$posts):array{
        $posts++;return ['status'=>200,'body'=>json_encode(['data'=>['success'=>true,'smsBatchId'=>str_repeat('c',24),'recipientCount'=>1]],JSON_THROW_ON_ERROR)];
    };
    $ledger=new TextBeeCommittedDelivery($file,str_repeat('b',64),str_repeat('a',24),str_repeat('k',32),static fn()=>true,$read,$send);
    $delivery=str_repeat('7',64);
    $out=$ledger->deliver('appointment','+639000000000','FICTIONAL OFFLINE CLOCK TEST',2,$delivery);
    clockCheck($out['accepted']===true&&$posts===1&&$reads===1);
    $saved=json_decode(file_get_contents($file),true,16,JSON_THROW_ON_ERROR);
    clockCheck($saved['records'][0]['reserved_at']>=$observed);
    $out=$ledger->deliver('appointment','+639000000000','FICTIONAL OFFLINE CLOCK TEST',2,$delivery);
    clockCheck($out['code']==='ALREADY_RESERVED_NO_RETRY'&&$posts===1&&$reads===1);
    $ok=true;
    echo json_encode(['status'=>'PASS','checks'=>$checks,'scope'=>'NATIVE_CLOCK_CROSSES_USAGE_READ_BOUNDARY','network_calls'=>0,'sms_sent'=>0,'real_keys_read'=>0,'production_changed'=>false]),PHP_EOL;
}finally{if($ok){if(is_file($file))unlink($file);rmdir($root);}}
