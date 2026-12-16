<?php
declare(strict_types=1);
require_once __DIR__.'/../migrations/DocumentPdfMigrationPreflight.php';
$n=0;function mp(bool $ok):void{global $n;++$n;if(!$ok)throw new RuntimeException('PDF_ADDITIVE_PREFLIGHT_REGRESSION');}
$tables=['users'=>'InnoDB','document_requests'=>'InnoDB'];$ids=['users'=>['column_type'=>'int(10) unsigned','nullable'=>'NO','key'=>'PRI'],'document_requests'=>['column_type'=>'int unsigned','nullable'=>'NO','key'=>'PRI']];
$v=DocumentPdfMigrationPreflight::evaluate($tables,$ids,[]);mp($v['status']==='COMPATIBLE_ADDITIVE_PLAN_REQUIRES_DEPLOYMENT_APPROVAL');mp($v['ddl_executed']===false&&$v['row_values_read']===0&&$v['database_writes']===0);
foreach(['int(11)','bigint unsigned','varchar(32)','integer','int unsigned garbage']as $type){$r=$ids;$r['users']['column_type']=$type;mp(DocumentPdfMigrationPreflight::evaluate($tables,$r,[])['status']==='STOP_SCHEMA_REVIEW_REQUIRED');}
foreach(['users','document_requests']as $name){$t=$tables;$t[$name]='MyISAM';mp(DocumentPdfMigrationPreflight::evaluate($t,$ids,[])['status']==='STOP_SCHEMA_REVIEW_REQUIRED');}
$r=$ids;$r['users']['nullable']='YES';mp(DocumentPdfMigrationPreflight::evaluate($tables,$r,[])['status']==='STOP_SCHEMA_REVIEW_REQUIRED');
$r=$ids;$r['document_requests']['key']='UNI';mp(DocumentPdfMigrationPreflight::evaluate($tables,$r,[])['status']==='STOP_SCHEMA_REVIEW_REQUIRED');
foreach(DocumentPdfMigrationPreflight::NEW_TABLES as $name)mp(DocumentPdfMigrationPreflight::evaluate($tables,$ids,[$name])['status']==='STOP_SCHEMA_REVIEW_REQUIRED');
mp(DocumentPdfMigrationPreflight::evaluate([],[],[])['status']==='STOP_SCHEMA_REVIEW_REQUIRED');
$ddl=DocumentPdfSchema::statements('mysql');mp(count($ddl)===3);
foreach($ddl as $statement){mp(str_starts_with($statement,'CREATE TABLE document_pdf_'));mp(!preg_match('/\b(?:DROP|ALTER|DELETE|UPDATE|INSERT|TRUNCATE)\b/i',$statement));mp(str_contains($statement,'ENGINE=InnoDB'));}
mp(str_contains($ddl[0],'MEDIUMBLOB'));mp(str_contains($ddl[0],'REFERENCES document_requests(id)'));mp(str_contains($ddl[0],'REFERENCES users(id)'));
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'ADDITIVE_PDF_MIGRATION_PREFLIGHT_ONLY','native_database_inspected'=>false,'ddl_executed'=>false,'database_connections'=>0,'production_changed'=>false]),"\n";
