<?php
declare(strict_types=1);
// New presentation tests only. Synthetic in-memory SQL; no native/production claims.
require_once __DIR__.'/../services/DemoPresentationScenario.php';
$checks=0;
function checkPresentation(bool $ok,string $reason):void{global $checks;$checks++;if(!$ok)throw new RuntimeException($reason);}
$names=[];$documentStatuses=[];$appointmentStatuses=[];
for($i=1;$i<=357;$i++){
    $p=DemoPresentationScenario::make($i,'2026-11-24');$names[]=$p['fictional_name'];
    checkPresentation(str_starts_with($p['fictional_name'],'DEMO · '),'every alias labeled synthetic');
    checkPresentation($p['presentation_only']&&$p['simulation_only'],'presentation provenance');
    foreach(['document','appointment'] as $kind){
        $history=$p[$kind]['history'];$times=array_column($history,'at');$sorted=$times;sort($sorted);
        checkPresentation($times===$sorted,'monotonic simulated history');
        checkPresentation(end($history)['status']===$p[$kind]['status'],'terminal scenario status');
    }
    checkPresentation($p['appointment']['official_id']===null&&!$p['appointment']['reserves_capacity'],'no operational booking');
    $documentStatuses[$p['document']['status']]=true;$appointmentStatuses[$p['appointment']['status']]=true;
}
checkPresentation(count(array_unique($names))===357,'unique fictional aliases');
checkPresentation(count($documentStatuses)===6&&count($appointmentStatuses)===5,'varied lifecycle states');
checkPresentation(DemoPresentationScenario::make(1,'2026-11-24')===DemoPresentationScenario::make(1,'2026-11-24'),'deterministic presentation');
foreach([[0,'2026-11-24'],[358,'2026-11-24'],[1,'2026-02-30'],[1,'1999-01-01']] as [$i,$date]){
    try{DemoPresentationScenario::make($i,$date);throw new LogicException('Accepted invalid input.');}
    catch(InvalidArgumentException){checkPresentation(true,'invalid scenario refused');}
}
$p=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$p->exec(<<<'SQL'
CREATE TABLE demo_identity_batches(batch_id TEXT,status TEXT,created_at TEXT,rolled_back_at TEXT,actor_user_id INTEGER,anchor_date TEXT,generator_version TEXT);
CREATE TABLE demo_identity_residents(demo_resident_id TEXT,batch_id TEXT,ordinal INTEGER,display_name TEXT);
CREATE TABLE demo_identity_accounts(demo_account_id TEXT,demo_resident_id TEXT,batch_id TEXT,account_label TEXT,id_type TEXT);
CREATE TABLE demo_identity_operations(operation_id TEXT,batch_id TEXT,demo_account_id TEXT,kind TEXT,details_json TEXT);
CREATE TABLE demo_identity_events(event_id TEXT,batch_id TEXT,demo_account_id TEXT,action TEXT,operation_id TEXT);
SQL);
$batch=str_repeat('a',32);$p->exec("INSERT INTO demo_identity_batches VALUES('$batch','complete','2026-11-24',NULL,1,'2026-11-24','oroconnect-dedicated-demo-v3')");
for($i=1;$i<=2;$i++){
    $suffix=str_pad((string)$i,3,'0',STR_PAD_LEFT);$resident='DEMO-RESIDENT-'.$batch.'-'.$suffix;$account='DEMO-ACCOUNT-'.$batch.'-'.$suffix;
    $p->prepare('INSERT INTO demo_identity_residents VALUES(?,?,?,?)')->execute([$resident,$batch,$i,'DEMO SYNTHETIC RESIDENT '.$suffix]);
    $p->prepare('INSERT INTO demo_identity_accounts VALUES(?,?,?,?,?)')->execute([$account,$resident,$batch,'DEMO NON-LOGIN ACCOUNT '.$suffix,'postal_id']);
    $p->prepare('INSERT INTO demo_identity_operations VALUES(?,?,?,?,?)')->execute(['operation-'.$i,$batch,$account,'document','{"simulation_only":true,"status":"simulation_only"}']);
}
$before=$p->query('SELECT * FROM demo_identity_operations')->fetchAll();
$result=DemoPresentationReadService::read($p,['view'=>'documents']);
checkPresentation($result['total']===2&&$result['summary']['accounts']===2&&$result['summary']['documents']===2,'actual API totals, not hardcoded357');
checkPresentation(array_sum($result['scenario_statistics']['statuses']['document'])===2,'statistics from actual operations');
checkPresentation($result['scenario_statistics']['statuses']['appointment']===[],'no invented appointments');
checkPresentation($result['items'][0]['details']['status']==='simulation_only','stored fixture details preserved');
checkPresentation($result['items'][0]['scenario']['document']['status']==='pending','scenario in separate field');
checkPresentation($p->query('SELECT * FROM demo_identity_operations')->fetchAll()===$before,'read projection performs no mutation');
$controller=(string)file_get_contents(__DIR__.'/../controllers/DemoPresentationController.php');
checkPresentation(strpos($controller,'oroconnect_require_admin();')<strpos($controller,'DemoPresentationReadService::read('),'admin authority before data');
checkPresentation(str_contains($controller,"!=='GET'"),'GET only');
echo json_encode(['status'=>'DEMO_PRESENTATION_LOCAL_PASS','checks'=>$checks,'native_mariadb'=>false,'production_access'=>false],JSON_THROW_ON_ERROR)."\n";
