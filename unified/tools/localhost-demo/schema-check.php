<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(78);
$root=require __DIR__.'/local-root.php';$path=$root.'/configuration.json';
putenv('OROCONNECT_UNIFIED_CONFIG='.$path);putenv('OROCONNECT_UNIFIED_CONFIG_SHA256='.hash_file('sha256',$path));
require_once dirname(__DIR__,2).'/backend/config/UnifiedDevelopment.php';
$app=UnifiedDevelopment::database();
// The application has no TRIGGER privilege. Inspect metadata with the local
// maintenance account rather than reporting hidden triggers as missing.
$db=new PDO('mysql:host=127.0.0.1;port=3306;dbname=oroconnect_local_demo;charset=utf8mb4','root',getenv('OROCONNECT_LOCAL_ROOT_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$meta=[];
foreach(['TABLES'=>"TABLE_TYPE='BASE TABLE'",'COLUMNS'=>'1=1','STATISTICS'=>'1=1','TABLE_CONSTRAINTS'=>'1=1','KEY_COLUMN_USAGE'=>'1=1','REFERENTIAL_CONSTRAINTS'=>'1=1','TRIGGERS'=>'1=1']as $type=>$where){$column=$type==='TRIGGERS'?'TRIGGER_SCHEMA':($type==='REFERENTIAL_CONSTRAINTS'?'CONSTRAINT_SCHEMA':'TABLE_SCHEMA');$meta[strtolower($type)]=$db->query("SELECT * FROM information_schema.$type WHERE $column='oroconnect_local_demo' AND $where")->fetchAll(PDO::FETCH_ASSOC);}
$checks=[];foreach($meta['tables']as $table){$name=$table['TABLE_NAME'];$quoted='`'.str_replace('`','``',$name).'`';$r=$db->query('CHECK TABLE '.$quoted)->fetchAll(PDO::FETCH_ASSOC);$checks[]=['table'=>$name,'healthy'=>count(array_filter($r,fn($x)=>$x['Msg_type']==='error'))===0,'primary_key'=>count(array_filter($meta['table_constraints'],fn($x)=>$x['TABLE_NAME']===$name&&$x['CONSTRAINT_TYPE']==='PRIMARY KEY'))===1];}
$foreign=[];foreach($meta['key_column_usage']as $row)if($row['REFERENCED_TABLE_NAME']!==null)$foreign[$row['TABLE_NAME'].'/'.$row['CONSTRAINT_NAME']][]=$row;
$orphans=[];foreach($foreign as $name=>$rows){$joins=$notnull=[];foreach($rows as $r){foreach([$r['COLUMN_NAME'],$r['REFERENCED_COLUMN_NAME'],$r['TABLE_NAME'],$r['REFERENCED_TABLE_NAME']]as $identifier)if(!preg_match('/^[a-zA-Z0-9_]+$/D',$identifier))throw new RuntimeException('Unexpected schema identifier.');$joins[]='c.`'.$r['COLUMN_NAME'].'`=p.`'.$r['REFERENCED_COLUMN_NAME'].'`';$notnull[]='c.`'.$r['COLUMN_NAME'].'` IS NOT NULL';}$r=$rows[0];$count=(int)$db->query('SELECT COUNT(*) FROM `'.$r['TABLE_NAME'].'` c LEFT JOIN `'.$r['REFERENCED_TABLE_NAME'].'` p ON '.implode(' AND ',$joins).' WHERE '.implode(' AND ',$notnull).' AND p.`'.$r['REFERENCED_COLUMN_NAME'].'` IS NULL')->fetchColumn();$orphans[]=['constraint'=>$name,'orphans'=>$count];}
$report=['status'=>count(array_filter($checks,fn($x)=>!$x['healthy']||!$x['primary_key']))===0&&array_sum(array_column($orphans,'orphans'))===0?'PASS':'FAIL','schema'=>'oroconnect_local_demo','tables'=>count($meta['tables']),'triggers'=>count($meta['triggers']),'foreign_keys'=>count($foreign),'columns'=>count($meta['columns']),'indexes'=>count(array_unique(array_map(fn($x)=>$x['TABLE_NAME'].'/'.$x['INDEX_NAME'],$meta['statistics']))),'checks'=>$checks,'relationships'=>$orphans,'production_changed'=>false];
if(!is_dir(__DIR__.'/results'))mkdir(__DIR__.'/results',0700,true);
file_put_contents(__DIR__.'/results/schema.json',json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));
// Metadata only; no row values, credentials or private evidence in the inventory.
file_put_contents(__DIR__.'/results/schema-inventory.json',json_encode($meta,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));
echo json_encode(array_diff_key($report,array_flip(['checks','relationships']))),PHP_EOL;exit($report['status']==='PASS'?0:1);
