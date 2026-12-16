<?php
declare(strict_types=1);
require_once __DIR__.'/../services/VerificationService.php';
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE registration_intakes(id INTEGER PRIMARY KEY,user_id INTEGER)');
$db->exec('INSERT INTO registration_intakes VALUES(1,99)');
$checks=0;$db->beginTransaction();
foreach([
    fn()=>VerificationService::syncUserVerificationStatus($db,99,'verified'),
    fn()=>VerificationService::syncNameOnlyAccountApproval($db,99,'FICTIONAL'),
    fn()=>VerificationService::linkMasterlistResident($db,99,1),
    fn()=>VerificationService::reinstateAutoApproved($db,1,99,'FICTIONAL'),
]as $work){try{$work();throw new LogicException('Activation bypass');}catch(RuntimeException $e){if($e->getMessage()!=='INTAKE_LEGACY_ACTIVATION_FORBIDDEN')throw $e;$checks++;}}
RegistrationIntakeActivationGuard::legacy($db,88);$checks++;
$db->rollBack();
echo json_encode(['status'=>'PASS','checks'=>$checks,'database'=>'sqlite::memory:','account_mutations'=>0]),PHP_EOL;
