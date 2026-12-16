<?php
declare(strict_types=1);
require_once __DIR__.'/../services/DemoIdentityReadService.php';
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$v=DemoIdentityReadService::read($db,[]);
assert($v['configuration_available']===false&&$v['code']==='DEMO_DATA_NOT_INSTALLED');
assert($v['total']===null&&$v['summary']===null&&$v['items']===[]);
assert((int)$db->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table'")->fetchColumn()===0);
$db->exec('CREATE TABLE demo_identity_batches(batch_id TEXT,status TEXT,created_at TEXT,rolled_back_at TEXT)');
foreach(['accounts','residents','operations','events']as $suffix)$db->exec('CREATE TABLE demo_identity_'.$suffix.'(id INTEGER)');
$v=DemoIdentityReadService::read($db,[]);assert($v['configuration_available']===true&&$v['total']===0);
$db->exec('DROP TABLE demo_identity_batches');$db->exec('CREATE TABLE demo_identity_batches(wrong_column TEXT)');
$failed=false;try{DemoIdentityReadService::read($db,[]);}catch(PDOException){$failed=true;}assert($failed);
echo "DemoIdentityAvailabilityTest: 5 checks passed; no production access\n";
