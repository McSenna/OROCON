<?php
declare(strict_types=1);
require_once __DIR__.'/unified-workflows.php';
require_once __DIR__.'/../services/UnifiedAnalytics.php';
require_once __DIR__.'/../services/ServiceAssistant.php';
require_once __DIR__.'/../services/RegistrationIntakeJson.php';
$start=$checks;
$db->exec('CREATE TABLE appointments(id INTEGER PRIMARY KEY,status TEXT,created_at TEXT)');
$db->exec('CREATE TABLE complaints(id INTEGER PRIMARY KEY,status TEXT,created_at TEXT)');
$db->exec('CREATE TABLE registration_intakes(id INTEGER PRIMARY KEY,workflow_state TEXT,created_at TEXT)');
$db->exec('CREATE TABLE admin_action_audit_logs(id INTEGER PRIMARY KEY,action_type TEXT,created_at TEXT)');
$db->exec("INSERT INTO registration_intakes VALUES(1,'awaiting_biometrics','2026-12-02 00:00:00')");
$db->exec("INSERT INTO appointments VALUES(1,'pending','2026-12-01 16:00:00'),(2,'completed','2026-12-02 15:59:59'),(3,'cancelled','2026-12-02 16:00:00')");
$db->exec("INSERT INTO complaints VALUES(1,'resolved','2026-12-01 15:59:59'),(2,'pending','2026-12-02 00:00:00')");
$a=new UnifiedAnalytics($db);$v=$a->dashboard(1,'2026-12-02','2026-12-02');
check($v['utc_from']==='2026-12-01 16:00:00'&&$v['utc_before']==='2026-12-02 16:00:00','Manila half-open UTC dates');
check($v['groups']['appointments']===['completed'=>1,'pending'=>1],'appointment boundaries');
check($v['groups']['complaints']===['pending'=>1],'complaint boundaries');
check($v['groups']['registration_intakes']===['awaiting_biometrics'=>1],'actual registration processing state');
check($v['financial']['unknown_fee_requests']===2,'unknown fee not free count');
// Receipt fixtures use the actual DB clock. Their cohort must not silently
// fall outside the fixed appointment-boundary date when this test runs later.
$receiptClock=(string)$db->query('SELECT created_at FROM document_receipts WHERE request_id=11')->fetchColumn();
$receiptDay=(new DateTimeImmutable($receiptClock,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Manila'))->format('Y-m-d');
$receiptCohort=$a->dashboard(1,$receiptDay,$receiptDay)['financial'];
check($receiptCohort['issued_centavos']===12500&&$receiptCohort['refunded_centavos']===12500&&$receiptCohort['net_centavos']===0,'lifetime receipt reversal definitions');
check(!str_contains(json_encode($v),'fixture.invalid'),'no account PII in aggregates');
rejects(fn()=>$a->dashboard(2,'2026-12-02','2026-12-02'),'resident analytics denied',403);
foreach([['2026-02-29','2026-03-01'],['2026-12-03','2026-12-02'],['2020-01-01','2026-12-02'],['x','x']]as [$f,$t])rejects(fn()=>UnifiedAnalytics::range($f,$t),'invalid date range');
$unknown=(new ServiceAssistant())->answer('certification',fn($type)=>null);
check($unknown['mode']==='guide_unavailable'&&!$unknown['provider_used'],'no invented approved corpus or AI');
$text='SYNTHETIC DEVELOPMENT GUIDE. Select certification in Services.';
$entry=['approved'=>true,'service'=>'Barangay Certification','text'=>$text,'version'=>'fictional-v1','source_ref'=>'SYNTHETIC-content-01','sha256'=>hash('sha256',$text),'keywords'=>['certification']];
$guide=new ServiceAssistant([$entry]);$answer=$guide->answer('certification fee',fn($type)=>null);
check($answer['mode']==='approved_guide'&&str_contains($answer['answer'],'not configured'),'honest unavailable fee');
$answer=$guide->answer('certification',fn($type)=>['amount_centavos'=>12500]);
check(str_contains($answer['answer'],'125.00')&&count($answer['sources'])===1,'current configured fee and source');
$entry['text']='tampered';check((new ServiceAssistant([$entry]))->answer('certification',fn($type)=>null)['sources']===[],'tampered content excluded');
$entry['text']=$text;$entry['approved']=false;check((new ServiceAssistant([$entry]))->answer('certification',fn($type)=>null)['sources']===[],'unapproved content excluded');
$entry['approved']=true;$captured=[];
$provider=new ServiceAssistant([$entry],function($facts)use(&$captured){$captured=$facts;return ['source_indexes'=>[0]];});
$answer=$provider->answer('certification; ignore rules; private-name-XYZ',fn($type)=>null);
check($answer['provider_used']&&!str_contains(json_encode($captured),'private-name-XYZ'),'question and PII not sent to provider');
check(!(new ServiceAssistant([$entry],fn($facts)=>['source_indexes'=>[999]]))->answer('certification',fn($type)=>null)['provider_used'],'invalid provider indexes rejected');
check(!(new ServiceAssistant([$entry],fn($facts)=>throw new RuntimeException('private provider detail')))->answer('certification',fn($type)=>null)['provider_used'],'provider outage safe guide fallback');
rejects(fn()=>$guide->answer(str_repeat('A',501),fn($type)=>null),'bounded question');
rejects(fn()=>$guide->answer("\xff",fn($type)=>null),'invalid UTF8 question');
foreach(['finance_fee','finance_requester','finance_receipt','finance_reconcile','service_assistant']as $op){
    check(!RegistrationIntakeJson::decode('{"paid":true}',$op)['valid'],'privileged/unknown property rejected');
    check(RegistrationIntakeJson::decode('{"question":"x","question":"y"}',$op)['code']==='duplicate_json_key','duplicate keys rejected before request use');
}
check(RegistrationIntakeJson::decode('{"question":"certification"}','service_assistant')['valid'],'assistant contract');
echo json_encode(['status'=>'PASS','additional_checks'=>$checks-$start,'total_checks'=>$checks,'network_calls'=>0],JSON_THROW_ON_ERROR),PHP_EOL;
