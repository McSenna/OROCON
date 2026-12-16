<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==['sqlite'])exit(2);
require __DIR__.'/DocumentAutomationTest.php';
// Extend the existing minimal write fixture with the read-view columns.
$db->exec("ALTER TABLE users ADD COLUMN name TEXT;ALTER TABLE users ADD COLUMN email TEXT;ALTER TABLE residents ADD COLUMN resident_code TEXT");
$db->sqliteCreateFunction('CONCAT_WS',static fn($separator,...$values)=>implode($separator,array_filter($values,static fn($v)=>$v!==null)));
$linkedChecks=0;$target=(int)$db->query('SELECT id FROM document_requests ORDER BY id DESC LIMIT 1')->fetchColumn();
$view=DocumentQueueService::read($db,['request_id'=>$target,'status'=>'all','page'=>1,'per_page'=>8]);
if(count($view['requests'])!==1||(int)$view['requests'][0]['id']!==$target||$view['pagination']['total']!==1)throw new RuntimeException('EXACT_DOCUMENT_QUEUE_ID_REQUIRED');$linkedChecks++;
foreach(['0','-1','1 OR 1=1','2147483648',['1']]as $bad){$denied=false;try{DocumentQueueService::read($db,['request_id'=>$bad,'status'=>'all']);}catch(DocumentWorkflowException $e){$denied=$e->httpStatus===422;}if(!$denied)throw new RuntimeException('INVALID_LINKED_ID_NOT_DENIED');$linkedChecks++;}
$missing=DocumentQueueService::read($db,['request_id'=>2147483647,'status'=>'all']);if($missing['requests']!==[])throw new RuntimeException('MISSING_LINK_OPENED_ANOTHER_RECORD');$linkedChecks++;
echo json_encode(['status'=>'PASS','checks'=>$linkedChecks,'scope'=>'ACTUAL_SQLITE_EXACT_DOCUMENT_QUERY_AND_INVALID_ID_DENIAL','provider_requests'=>0,'production_changed'=>false]),PHP_EOL;
