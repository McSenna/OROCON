<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403);exit; }
$file=__DIR__.'/../synthetic/browser/RegistrationCleanupGuard.php';
if (!is_file($file)) { fwrite(STDERR,"FAIL: conservative evidence/backlink cleanup guard is absent.\n");exit(1); }
require_once $file;
$checks=0;
$check=static function(bool $ok) use (&$checks): void { if (!$ok) throw new RuntimeException('Cleanup guard failed.');++$checks; };
$context=['users'=>[10],'residents'=>[20],'logs'=>[30],'emails'=>[10=>'p7b-fixture@example.invalid']];
$check(Phase7bCleanupGuard::referencesOwned([['table'=>'face_verification_logs','id'=>30]],['face_verification_logs'=>[30]]));
foreach (['document_requests','appointments','complaints','resident_field_history','verification_timelines'] as $table) $check(!Phase7bCleanupGuard::referencesOwned([['table'=>$table,'id'=>99]],['residents'=>[20]]));
$audit=['actor_user_id'=>10,'target_user_id'=>10,'action_type'=>'resident_registration_manual_review_required','metadata_json'=>'{"identity_assurance":"name_match_only"}'];
$check(Phase7bCleanupGuard::rowAllowed('admin_action_audit_logs',$audit,$context));
$check(!Phase7bCleanupGuard::rowAllowed('admin_action_audit_logs',array_replace($audit,['actor_user_id'=>99]),$context));
$check(!Phase7bCleanupGuard::rowAllowed('admin_action_audit_logs',array_replace($audit,['action_type'=>'resident_updated']),$context));
$review=['verification_log_id'=>30,'admin_id'=>null,'action'=>'auto_approved','previous_status'=>'pending','new_status'=>'auto_approved'];
$check(Phase7bCleanupGuard::rowAllowed('verification_review_logs',$review,$context));
$check(!Phase7bCleanupGuard::rowAllowed('verification_review_logs',array_replace($review,['admin_id'=>99]),$context));
$check(!Phase7bCleanupGuard::rowAllowed('verification_review_logs',array_replace($review,['verification_log_id'=>99]),$context));
$timeline=['user_id'=>10,'verification_log_id'=>30,'event_type'=>'verification_submitted'];
$check(Phase7bCleanupGuard::rowAllowed('verification_timelines',$timeline,$context));
$check(!Phase7bCleanupGuard::rowAllowed('verification_timelines',array_replace($timeline,['event_type'=>'admin_changed_status']),$context));
$log=['user_id'=>10,'type'=>'email','recipient'=>'p7b-fixture@example.invalid','template_type'=>'welcome_email','retry_of_id'=>null,'retry_count'=>0];
$check(Phase7bCleanupGuard::rowAllowed('notification_logs',$log,$context));
$check(!Phase7bCleanupGuard::rowAllowed('notification_logs',array_replace($log,['retry_of_id'=>55]),$context));
$check(!Phase7bCleanupGuard::rowAllowed('notification_logs',array_replace($log,['recipient'=>'unknown@example.invalid']),$context));
$check(!Phase7bCleanupGuard::rowAllowed('notification_logs',array_replace($log,['template_type'=>'unknown']),$context));
$check(!Phase7bCleanupGuard::rowAllowed('anything',[],$context));
$check(!extension_loaded('pdo_mysql'));
echo "$checks database-free cleanup evidence/backlink checks passed.\n";
