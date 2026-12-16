<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(78);
require_once __DIR__.'/../../backend/integration/Profile.php';require_once __DIR__.'/../../backend/migrations/DocumentPdfSchema.php';
try{$c=Module01AProfile::config();if($c['environment']!=='isolated-development'||$c['db_port']!==33975||$c['production_enabled']!==false||$c['provider_dispatch_enabled']!==false)throw new RuntimeException();$db=Module01AProfile::db();Module01AProfile::verify($db);
 $before=[];foreach(['users','residents','document_requests']as $name)$before[$name]=(int)$db->query('SELECT COUNT(*) FROM '.$name)->fetchColumn();
 foreach(['document_pdf_artifacts','document_pdf_heads','document_pdf_events']as $name){$q=$db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$name]);if((int)$q->fetchColumn()!==0)throw new RuntimeException();}
 foreach(DocumentPdfSchema::statements('mysql')as $sql)$db->exec($sql);
 foreach($before as $name=>$count)if((int)$db->query('SELECT COUNT(*) FROM '.$name)->fetchColumn()!==$count)throw new RuntimeException();
 echo json_encode(['status'=>'ISOLATED_PDF_SCHEMA_ADDED','new_tables'=>3,'existing_records_preserved'=>true,'production_changed'=>false]),PHP_EOL;
}catch(Throwable){echo json_encode(['status'=>'PDF_SCHEMA_STOP_PRESERVE_NO_RETRY','production_changed'=>false]),PHP_EOL;exit(1);}
