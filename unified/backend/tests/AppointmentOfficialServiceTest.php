<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Forbidden.'); }
if (PDO::getAvailableDrivers() !== []) throw new RuntimeException('Database-free policy suite requires php -n without PDO drivers.');
require_once __DIR__ . '/../services/AppointmentOfficialService.php';
require_once __DIR__ . '/../services/AppointmentWorkflowService.php';
$checks=0;
$check=static function(bool $condition,string $label) use (&$checks): void { if (!$condition) throw new RuntimeException('FAIL: ' . $label); ++$checks; };
$expected=[
 ['Hon. Mariano Oriel A. Maddela','Punong Barangay'],
 ['Hon. Jose Howard S. Guan','SK Chairman'],
 ['Hon. Josephine A. Bandola','Barangay Kagawad'],
 ['Hon. Joanne Marie Lee-Buban','Barangay Kagawad'],
 ['Hon. Eliza F. Cas','Barangay Kagawad'],
 ['Hon. Jalaloden D. Cawasatig','Barangay Kagawad'],
 ['Hon. Manuel L. Deladia','Barangay Kagawad'],
 ['Hon. Jose L. Lumbes','Barangay Kagawad'],
 ['Hon. Analiza B. Sultan','Barangay Kagawad'],
];
$check(AppointmentOfficialService::initialOfficials()===$expected,'initial directory matches the nine supplied names and positions exactly');
$migration=file_get_contents(__DIR__ . '/../migrations/20261023_appointment_official_directory.sql');
$schema=file_get_contents(__DIR__ . '/../schema.sql');
foreach ($expected as [$name,$position]) {
    $check(str_contains($migration,"'" . $name . "'") && str_contains($migration,"'" . $position . "'"),"migration contains exact supplied official: $name");
    $check(str_contains($schema,"'" . $name . "'") && str_contains($schema,"'" . $position . "'"),"fresh schema contains exact supplied official: $name");
}
$check(AppointmentOfficialService::validateText('full_name',' Hon. Joanne Marie Lee-Buban ')==='Hon. Joanne Marie Lee-Buban','official names are trimmed without altering punctuation');
foreach ([['', 'full_name'],[str_repeat('x',201),'full_name'],[42,'full_name']] as [$value,$field]) {
 try { AppointmentOfficialService::validateText($field,$value); $check(false,"invalid $field rejected"); } catch (AppointmentWorkflowException) { $check(true,"invalid $field rejected"); }
}
$check(AppointmentOfficialService::validateFlags(1,true)===[1,1],'boolean and integer directory flags normalize safely');
$check(AppointmentOfficialService::validateId('17')===17,'official IDs accept a positive numeric request value');
foreach ([0,-1,'01','1x',1.2,true] as $id) {
 try { AppointmentOfficialService::validateId($id); $check(false,'invalid official ID rejected'); } catch (AppointmentWorkflowException $e) { $check($e->httpStatus===422,'invalid official ID rejected before booking'); }
}
foreach ([[2,1],['1',1],[1,'yes']] as [$active,$eligible]) {
 try { AppointmentOfficialService::validateFlags($active,$eligible); $check(false,'non-boolean directory flags rejected'); } catch (AppointmentWorkflowException) { $check(true,'non-boolean directory flags rejected'); }
}
foreach ([null,''," \n",str_repeat('r',1001)] as $reason) {
 try { AppointmentWorkflowService::validateRejectionReason($reason); $check(false,'missing or oversized rejection reason rejected'); } catch (AppointmentWorkflowException $e) { $check($e->httpStatus===422,'missing or oversized rejection reason returns validation error'); }
}
$check(AppointmentWorkflowService::validateRejectionReason('  Incomplete documents.  ')==='Incomplete documents.','rejection reason is normalized');
$check(AppointmentWorkflowService::canTransition('pending','rejected'),'pending appointment may be rejected');
$check(!AppointmentWorkflowService::canTransition('approved','rejected'),'approved appointment cannot be rejected');
$check(!AppointmentWorkflowService::canTransition('completed','rejected'),'completed appointment cannot be rejected');
$check(!in_array('rejected',AppointmentWorkflowService::OCCUPY,true),'rejected appointment does not occupy shared slot capacity');
$routes=file_get_contents(__DIR__ . '/../routes/api.php');
$controller=file_get_contents(__DIR__ . '/../controllers/AppointmentController.php');
$check(is_string($schema) && str_contains($schema,'CREATE TABLE IF NOT EXISTS `barangay_officials`'),'canonical officials table is in baseline schema');
$check(is_string($migration) && preg_match('/INSERT INTO `barangay_officials`[\\s\\S]+WHERE NOT EXISTS/s',$migration)===1,'migration inserts missing officials only');
$check(preg_match('/INSERT INTO `barangay_officials`\\s*\\([^)]*`id`/',$migration)!==1 && !preg_match('/UPDATE `barangay_officials`/',$migration),'seed relies on generated stable IDs and never overwrites existing officials');
$check(is_string($routes) && str_contains($routes,"'appointment/officials'") && str_contains($routes,"'admin/officials'") && str_contains($routes,"'admin/officials/create'") && str_contains($routes,"'admin/officials/update'"),'resident directory is separate from admin-only management routes');
$check(is_string($controller) && str_contains($controller,'official_name_snapshot') && str_contains($controller,'rejection_reason'),'appointment API exposes stable official snapshots and rejection reason');
$check(substr_count((string)$controller,'oroconnect_require_admin()')>=3,'official management and appointment status mutation require administrator authorization');
$check(str_contains((string)$controller,'oroconnect_require_full_identity_assurance()'),'resident directory listing uses the appointment service assurance gate');
$workflow=file_get_contents(__DIR__ . '/../services/AppointmentWorkflowService.php');
$check(is_string($workflow) && str_contains($workflow,'official_id,official_name_snapshot,official_position_snapshot') && str_contains($workflow,'WHERE id=:id AND status=:expected'),'booking snapshots official in its transaction and status update is compare-and-set');
$check(AppointmentWorkflowService::OCCUPY===['pending','approved','completed','no_show'],'active, completed and no-show history consume scheduling capacity');
$check(str_contains((string)$workflow,"WHERE id=:id AND is_active=1 AND appointment_eligible=1"),'booking locks and revalidates the selected official inside the transaction');
echo "$checks database-free appointment official/rejection checks passed.\n";
