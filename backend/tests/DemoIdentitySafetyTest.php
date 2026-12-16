<?php
declare(strict_types=1);
// No PDO drivers, app imports, DB credentials or application execution.
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==[])exit(2);
require_once __DIR__.'/../services/DemoIdentityOperatorGate.php';
require_once __DIR__.'/../../tools/synthetic-demo/dedicated-operator.php';
$n=0;
function safety(bool $ok,string $label):void{global $n;$n++;if(!$ok)throw new RuntimeException('FAIL '.$label);}
function deny(callable $f,string $label):void{try{$f();}catch(Throwable){safety(true,$label);return;}safety(false,$label);}
// INERT descriptors only; never written, signed, installed or connected.
$hashes=array_fill_keys(DemoIdentityOperatorGate::SOURCES,str_repeat('f',64));$plan=DemoIdentityFixture::plan(str_repeat('a',32),'2026-11-22');
$c=['kind'=>'owner-reviewed-demo-identity-v3','action'=>'apply','batch_id'=>$plan['batch_id'],'anchor_date'=>$plan['anchor_date'],'not_before'=>10,'expires_at'=>100,'fixture_sha256'=>$plan['fixture_sha256'],'target_sha256'=>str_repeat('d',64),'schema_sha256'=>str_repeat('e',64),'actor_user_id'=>1,'database'=>'inert_test_only','socket'=>'/run/mysqld/mysqld.sock','credential_file'=>'/etc/oroconnect/demo-identity/credentials.json','reason'=>'INERT TEST ONLY NO EXECUTION APPROVAL','source_sha256'=>$hashes];
safety(DemoIdentityOperatorGate::validate($c,'apply',20,$hashes)===$c,'valid inert descriptor parsing');
foreach(['kind'=>'forged','action'=>'rollback','not_before'=>21,'expires_at'=>20,'batch_id'=>'bad','anchor_date'=>'2026-02-30','fixture_sha256'=>str_repeat('0',64),'target_sha256'=>'','schema_sha256'=>'','actor_user_id'=>0,'database'=>'x;DROP','socket'=>'127.0.0.1','credential_file'=>'/etc/oroconnect/load-production.php','reason'=>'','source_sha256'=>[]] as $field=>$value){$bad=$c;$bad[$field]=$value;deny(fn()=>DemoIdentityOperatorGate::validate($bad,'apply',20,$hashes),'refuse '.$field);}
$bad=$c;$bad['expires_at']=4000;deny(fn()=>DemoIdentityOperatorGate::validate($bad,'apply',20,$hashes),'bounded approval lifetime');
$bad=$c;$bad['actor_user_id']=2147483648;deny(fn()=>DemoIdentityOperatorGate::validate($bad,'apply',20,$hashes),'signed audit actor bound at operator entry');
$actual=$hashes;$actual[array_key_first($actual)]=str_repeat('0',64);deny(fn()=>DemoIdentityOperatorGate::validate($c,'apply',20,$actual),'source drift');
deny(fn()=>DemoIdentityOperatorGate::privateJson(__FILE__),'no environment-only or arbitrary-file authority');
deny(fn()=>demoIdentityOperator(['test','invalid']),'operator unknown action before credentials/connection');
if(PHP_OS_FAMILY!=='Linux')deny(fn()=>demoIdentityOperator(['test','apply']),'no trusted runtime authority installed on this Windows test host');
$grants=['GRANT USAGE ON *.* TO `fake`@`localhost`'];
foreach(['users'=>'SELECT','admin_action_audit_logs'=>'INSERT','demo_identity_batches'=>'SELECT, INSERT, UPDATE','demo_identity_residents'=>'SELECT, INSERT, DELETE','demo_identity_accounts'=>'SELECT, INSERT, DELETE','demo_identity_operations'=>'SELECT, INSERT, DELETE','demo_identity_events'=>'SELECT, INSERT, DELETE'] as $table=>$priv)$grants[]='GRANT '.$priv.' ON `inert_test_only`.`'.$table.'` TO `fake`@`localhost`';
DemoIdentityOperatorGate::grants($grants,'inert_test_only');safety(true,'bounded grant set');
// A minimum-rights check must not silently accept extra dedicated-table DML.
deny(fn()=>DemoIdentityOperatorGate::grants([...$grants,'GRANT DELETE ON `inert_test_only`.`demo_identity_batches` TO `fake`@`localhost`'],'inert_test_only'),'batch tombstones cannot be deleted by operator grants');
foreach(['demo_identity_residents','demo_identity_accounts','demo_identity_operations','demo_identity_events'] as $table){
    deny(fn()=>DemoIdentityOperatorGate::grants([...$grants,'GRANT UPDATE ON `inert_test_only`.`'.$table.'` TO `fake`@`localhost`'],'inert_test_only'),'unexpected UPDATE refused on '.$table);
}
$split=[];foreach($grants as $grant){
    if(!str_contains($grant,' ON `inert_test_only`.`')){$split[]=$grant;continue;}
    preg_match('/\AGRANT (.+) ON (.+)\z/D',$grant,$parts);
    foreach(explode(', ',$parts[1]) as $right)$split[]='GRANT '.$right.' ON '.$parts[2];
}
DemoIdentityOperatorGate::grants($split,'inert_test_only');safety(true,'exact privileges can be represented by split grant statements');
foreach(['GRANT ALL PRIVILEGES ON `inert_test_only`.* TO `fake`@`localhost`','GRANT SELECT ON *.* TO `fake`@`localhost`','GRANT UPDATE ON `inert_test_only`.`residents` TO `fake`@`localhost`','GRANT `admin_role` TO `fake`@`localhost`','GRANT SELECT ON `inert_test_only`.`users` TO `fake`@`localhost` WITH GRANT OPTION'] as $grant)deny(fn()=>DemoIdentityOperatorGate::grants([...$grants,$grant],'inert_test_only'),'unsafe grant refused');
deny(fn()=>DemoIdentityOperatorGate::grants([],'inert_test_only'),'missing grants refused');
$root=dirname(__DIR__,2);
$controller=file_get_contents($root.'/backend/controllers/SyntheticDemoController.php');
safety(strpos($controller,'oroconnect_require_admin();')<strpos($controller,'getDatabase()'),'admin gate precedes data access');
safety(str_contains($controller,"!==\u{0027}GET\u{0027}")&&str_contains($controller,'405'),'read-only endpoint');
safety(str_contains($controller,'DemoIdentityReadService::read')&&!str_contains($controller,'SyntheticDemoReadService'),'dedicated projection active');
$admin=file_get_contents($root.'/backend/helpers/admin.php');
safety(str_contains($admin,'401')&&str_contains($admin,'403')&&str_contains($admin,'oroconnect_current_user()'),'existing missing/resident session gate retained (static)');
$routes=file_get_contents($root.'/backend/routes/api.php');
safety(str_contains($routes,"'admin/demo-batches' => ['SyntheticDemoController', 'index']"),'registered read route');
$read=file_get_contents($root.'/backend/services/DemoIdentityReadService.php');
safety(!preg_match('/(?:JOIN|FROM)\s+(?:residents|users|document_requests|appointments)\b/i',$read),'projection never reads operational records');
$ddl=file_get_contents($root.'/backend/migrations/20261122_dedicated_demo_identities.sql');
safety(substr_count($ddl,'CREATE TABLE ')===5&&!preg_match('/(?:ALTER TABLE|INSERT INTO|UPDATE|DELETE FROM)\s+(?:residents|users|document_requests|appointments)\b/i',$ddl),'strictly additive five-table DDL');
safety(!str_contains($ddl,'residents.user_id')&&!str_contains($ddl,'REFERENCES residents('),'no operational resident association');
$operator=file_get_contents($root.'/tools/synthetic-demo/dedicated-operator.php');
safety(!str_contains($operator,'getenv(')&&!str_contains($operator,'load-production.php')&&!str_contains($operator,'config/database.php'),'no ordinary config/env fallback');
safety(strpos($operator,'::validate(')<strpos($operator,'new PDO('),'source authorization before connection');
$artifact=json_decode(file_get_contents($root.'/docs/defense-testing/synthetic-demo/dedicated-fixture-20261122.json'),true,32,JSON_THROW_ON_ERROR);
safety($artifact['plan']===DemoIdentityFixture::plan(str_repeat('d',32),'2026-11-23'),'357-row source artifact exactly matches generator');
safety($artifact['generator_source_sha256']===hash_file('sha256',$root.'/backend/services/DemoIdentityFixture.php'),'honest new generator provenance');
echo json_encode(['status'=>'PASS','checks'=>$n,'database_drivers'=>PDO::getAvailableDrivers(),'controller_authorization'=>'STATIC_INSPECTION_NOT_HTTP_ACCEPTANCE','authorization_created'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
