<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(78);
$db=new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4','root',getenv('OROCONNECT_LOCAL_ROOT_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if((int)$db->query('SELECT @@port')->fetchColumn()!==3306)throw new RuntimeException('Local XAMPP only.');
$file=__DIR__.'/OROCONNECT-LOCAL-FIXED.sql';$scratch='oroconnect_local_demo_restore_'.bin2hex(random_bytes(6));$success=false;
$db->exec('CREATE DATABASE `'.$scratch.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try{
 $args=['C:/xampp/mysql/bin/mysql.exe','--host=127.0.0.1','--port=3306','--user=root',$scratch];
 if(getenv('OROCONNECT_LOCAL_ROOT_PASSWORD'))throw new RuntimeException('Use a protected mysql defaults file for a password-protected restore; no credentials on command line.');
 $process=proc_open($args,[0=>['file',$file,'r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);if(!is_resource($process))throw new RuntimeException('Restore process unavailable.');
 stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($process)!==0)throw new RuntimeException('SQL restore failed; scratch retained for inspection.');
 $tables=$db->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA='oroconnect_local_demo' ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_COLUMN);$rows=[];
 foreach($tables as $table){if(!preg_match('/^[a-z0-9_]+$/D',$table))throw new RuntimeException('Unexpected identifier.');$source=(int)$db->query('SELECT COUNT(*) FROM oroconnect_local_demo.`'.$table.'`')->fetchColumn();$restored=(int)$db->query('SELECT COUNT(*) FROM `'.$scratch.'`.`'.$table.'`')->fetchColumn();$rows[]=['table'=>$table,'rows'=>$source,'restored_rows'=>$restored];if($source!==$restored)throw new RuntimeException('Restored row counts differ.');}
 $q=$db->prepare('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=?');$q->execute([$scratch]);$triggers=(int)$q->fetchColumn();if($triggers!==12)throw new RuntimeException('Restored trigger count differs.');
 $db->exec('USE `'.$scratch.'`');$migration=file_get_contents(dirname(__DIR__,2).'/backend/migrations/20261213_document_pdf_review.sql');
 foreach([1,2]as $run)$db->exec($migration);
 foreach($rows as $row)if((int)$db->query('SELECT COUNT(*) FROM `'.$row['table'].'`')->fetchColumn()!==$row['rows'])throw new RuntimeException('Migration changed existing records.');
 $success=true;$report=['status'=>'PASS','tables'=>count($tables),'triggers'=>$triggers,'row_counts'=>$rows,'incremental_migration_runs'=>2,'data_preserved'=>true,'export_sha256'=>hash_file('sha256',$file),'export_bytes'=>filesize($file),'production_changed'=>false];
 file_put_contents(__DIR__.'/results/sql-restore.json',json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));echo json_encode(array_diff_key($report,['row_counts'=>true])),PHP_EOL;
}finally{
 // Only this invocation's newly created, exact scratch schema is removed.
 if($success&&preg_match('/^oroconnect_local_demo_restore_[a-f0-9]{12}$/D',$scratch))$db->exec('DROP DATABASE `'.$scratch.'`');
}
