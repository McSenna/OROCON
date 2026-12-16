<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
require_once __DIR__.'/../../backend/integration/Profile.php';
require_once __DIR__.'/../../backend/services/AppointmentWorkflowService.php';
$c=Module01AProfile::config();$root=realpath($c['private_root']);
if($c['environment']!=='isolated-development'||$c['provider_dispatch_enabled']!==false||$c['mail_transport']!=='fake'
 ||!str_contains(str_replace('\\','/',$root),'/oroconnect-unified-local-'))throw new RuntimeException('LOCAL_FICTIONAL_CONTEXT_REQUIRED');
$db=Module01AProfile::db();$accounts=json_decode(file_get_contents($root.'/accounts.json'),true,16,JSON_THROW_ON_ERROR);
if((int)$db->query("SELECT COUNT(*) FROM users WHERE email NOT LIKE '%@fixture.invalid'")->fetchColumn()!==0)throw new RuntimeException('FICTIONAL_DATABASE_REQUIRED');
if((int)$db->query("SELECT COUNT(*) FROM admin_action_audit_logs WHERE action_type='appointment_policy_changed'")->fetchColumn()!==0)throw new RuntimeException('PRESERVE_EXISTING_LOCAL_POLICY');
$date=(new DateTimeImmutable('tomorrow',new DateTimeZone('Asia/Manila')))->format('Y-m-d');
$s=AppointmentWorkflowService::settings($db,$date);$policy=AppointmentSchedulePolicy::legacy();
$policy['instructions']='FICTIONAL LOCAL TEST: recovered Mon-Sat 08:00-17:00,30-minute single-occupancy schedule. Default technical daily ceiling is not an approved institutional daily quota. No new holiday/break policy inferred.';
AppointmentWorkflowService::saveSettings($db,$accounts['admin']['id'],['date'=>$date,'scope'=>'weekly','start_working_time'=>'08:00','end_working_time'=>'17:00','expected_revision'=>$s['revision'],'policy'=>$policy]);
echo json_encode(['status'=>'FICTIONAL_LOCAL_SCHEDULE_CONFIGURED','production_changed'=>false,'official_policy_created'=>false]),PHP_EOL;
