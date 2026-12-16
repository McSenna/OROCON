<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(78);
require_once __DIR__.'/../../backend/integration/Profile.php';
require_once __DIR__.'/../../backend/services/AdministrativeRecordService.php';
try{
 $c=Module01AProfile::config();if($c['environment']!=='isolated-development'||$c['db_port']!==33975||$c['production_enabled']!==false||$c['provider_dispatch_enabled']!==false)throw new RuntimeException();
 $db=Module01AProfile::db();Module01AProfile::verify($db);$root=Module01AProfile::root();
 $accounts=json_decode(file_get_contents($root.'/accounts.json'),true,8,JSON_THROW_ON_ERROR);$pdf=json_decode(file_get_contents($root.'/document-pdf-acceptance-r1/ACCOUNT-r2.PRIVATE.json'),true,8,JSON_THROW_ON_ERROR);
 if(($pdf['fictional_only']??null)!==true)throw new RuntimeException();$admin=(int)$accounts['admin']['id'];$actors=[(int)$accounts['resident']['id'],(int)$pdf['id']];$results=[];$checks=0;
 foreach($actors as $user){
  $q=$db->prepare("SELECT r.id FROM residents r JOIN users u ON u.id=r.user_id WHERE u.id=? AND u.email LIKE '%@fixture.invalid'");$q->execute([$user]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);if(count($ids)!==1)throw new RuntimeException();$id=(int)$ids[0];
  $v=(new AdministrativeRecordService($db))->residentUsage($admin,$id,['per_page'=>100]);$total=0;
  foreach(['appointments'=>'appointments','documents'=>'document_requests','complaints'=>'complaints']as $kind=>$table){
   $q=$db->prepare("SELECT status,COUNT(*) n FROM $table WHERE (resident_id=? AND (user_id=? OR user_id IS NULL)) OR (resident_id IS NULL AND user_id=?) GROUP BY status");$q->execute([$id,$user,$user]);$states=[];$n=0;foreach($q->fetchAll(PDO::FETCH_ASSOC)as $row){$states[$row['status']]=(int)$row['n'];$n+=(int)$row['n'];}
   $actual=(array)$v['summary']['services'][$kind]['statuses'];ksort($actual);ksort($states);if($actual!==$states||$v['summary']['services'][$kind]['total']!==$n)throw new RuntimeException();$checks+=2;$total+=$n;
  }
  if($v['summary']['total_transactions']!==$total||$v['pagination']['total']!==$total||count($v['transactions'])!==min($total,100))throw new RuntimeException();++$checks;
  $results[]=['resident_id'=>$id,'service_totals'=>array_map(fn($r)=>$r['total'],$v['summary']['services']),'database_counts_match'=>true,'history_pagination_total'=>$v['pagination']['total']];
 }
 echo json_encode(['status'=>'ISOLATED_MARIADB_RESIDENT_USAGE_COUNTS_PASS','checks'=>$checks,'cases'=>$results,'credentials_printed'=>false,'resident_values_printed'=>false,'database_writes'=>0,'production_changed'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable){echo '{"status":"LOCAL_USAGE_STORAGE_STOP_PRESERVE","database_writes":0}',PHP_EOL;exit(1);}
