<?php
declare(strict_types=1);
require_once __DIR__.'/support/FunctionalDatabase.php';
$pdo=oc05FunctionalDatabase();$checks=0;
$check=static function(bool $ok): void { if (!$ok) throw new RuntimeException('Approved ledger schema mismatch.'); };
$rows=$pdo->query("SELECT column_name,column_type,is_nullable,character_maximum_length FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='notification_delivery_attempts' ORDER BY ordinal_position")->fetchAll(PDO::FETCH_ASSOC);
$expected=['id','source_kind','source_id','attempt_no','retry_parent_id','requested_by','state','suppression_key','claim_token','payload_sha256','audit_log_id','provider_reference','error_code','claimed_at','dispatch_started_at','completed_at','updated_at'];
$check(array_column($rows,'column_name')===$expected);$checks++;
$map=array_column($rows,null,'column_name');
$check($map['state']['column_type']==="enum('claimed','dispatching','accepted','rejected','unknown')" && $map['source_kind']['column_type']==="enum('retry','scheduled')");$checks++;
foreach (['source_id','attempt_no','retry_parent_id','requested_by','audit_log_id'] as $field) { $check(preg_match('/^int\(\d+\) unsigned$/',$map[$field]['column_type'])===1);$checks++; }
foreach (['claim_token','payload_sha256','suppression_key'] as $field) { $check((int)$map[$field]['character_maximum_length']===64);$checks++; }
$check($map['suppression_key']['is_nullable']==='YES' && $map['claim_token']['is_nullable']==='NO');$checks++;
$indices=$pdo->query("SELECT index_name,non_unique,GROUP_CONCAT(column_name ORDER BY seq_in_index) AS fields FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='notification_delivery_attempts' GROUP BY index_name,non_unique")->fetchAll(PDO::FETCH_ASSOC);
$indices=array_column($indices,null,'index_name');
foreach (['uq_delivery_attempt'=>'source_kind,source_id,attempt_no','uq_delivery_suppression'=>'suppression_key','uq_delivery_claim_token'=>'claim_token'] as $name=>$fields) { $check(isset($indices[$name]) && (int)$indices[$name]['non_unique']===0 && $indices[$name]['fields']===$fields);$checks++; }
$check($pdo->query("SELECT engine FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='notification_delivery_attempts'")->fetchColumn()==='InnoDB');$checks++;
echo "$checks approved synthetic ledger schema checks passed.\n";
