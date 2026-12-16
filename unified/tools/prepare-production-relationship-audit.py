"""Prepare the master-audit aggregate constraint check; never query production locally."""
from pathlib import Path
import hashlib
php=r'''<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
$phase='LOCAL_SOCKET_READ_ONLY';$db=null;$started=microtime(true);
try {
    $db=new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=oro_live_v2;charset=utf8mb4','root','',[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
    $db->exec('SET SESSION max_statement_time=2');
    $db->exec('SET SESSION TRANSACTION READ ONLY');
    $db->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
    if($db->query('SELECT DATABASE()')->fetchColumn()!=='oro_live_v2')throw new RuntimeException('DATABASE_BINDING_REQUIRED');
    $quote=static function(string $name):string{if(!preg_match('/^[A-Za-z0-9_]+$/D',$name))throw new RuntimeException('SCHEMA_IDENTIFIER_REQUIRED');return '`'.$name.'`';};
    $bounded=static function()use($started):void{if(microtime(true)-$started>24)throw new RuntimeException('READ_ONLY_AUDIT_TIME_BOUND');};
    $phase='FOREIGN_KEY_METADATA';$groups=[];
    $rows=$db->query("SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='oro_live_v2' AND REFERENCED_TABLE_SCHEMA='oro_live_v2' ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION")->fetchAll(PDO::FETCH_ASSOC);
    foreach($rows as $r)$groups[$r['TABLE_NAME'].'/'.$r['CONSTRAINT_NAME']][]=$r;
    if(count($groups)>256)throw new RuntimeException('FOREIGN_KEY_BOUND');
    $foreign=[];
    foreach($groups as $key=>$columns){
        $bounded();$phase='FOREIGN_KEY_AGGREGATE';$first=$columns[0];$match=[];$nonnull=[];
        foreach($columns as $c){$match[]='p.'.$quote($c['REFERENCED_COLUMN_NAME']).'=c.'.$quote($c['COLUMN_NAME']);$nonnull[]='c.'.$quote($c['COLUMN_NAME']).' IS NOT NULL';}
        $sql='SELECT COUNT(*) FROM '.$quote($first['TABLE_NAME']).' c WHERE '.implode(' AND ',$nonnull).' AND NOT EXISTS (SELECT 1 FROM '.$quote($first['REFERENCED_TABLE_NAME']).' p WHERE '.implode(' AND ',$match).')';
        $foreign[]=['constraint'=>$key,'orphan_count'=>(int)$db->query($sql)->fetchColumn()];
    }
    $phase='UNIQUE_KEY_METADATA';$groups=[];
    $rows=$db->query("SELECT TABLE_NAME,INDEX_NAME,COLUMN_NAME,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='oro_live_v2' AND NON_UNIQUE=0 ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX")->fetchAll(PDO::FETCH_ASSOC);
    foreach($rows as $r)$groups[$r['TABLE_NAME'].'/'.$r['INDEX_NAME']][]=$r;
    if(count($groups)>256)throw new RuntimeException('UNIQUE_KEY_BOUND');
    $unique=[];$skipped=[];
    foreach($groups as $key=>$columns){
        $bounded();$phase='UNIQUE_KEY_AGGREGATE';$fields=[];$nonnull=[];
        foreach($columns as $c){
            if(!is_string($c['COLUMN_NAME'])){$skipped[]=$key;continue 2;}
            $field=$quote($c['COLUMN_NAME']);$nonnull[]=$field.' IS NOT NULL';
            $fields[]=$c['SUB_PART']===null?$field:'LEFT('.$field.','.(int)$c['SUB_PART'].')';
        }
        $sql='SELECT COUNT(*) FROM (SELECT '.implode(',',$fields).' FROM '.$quote($columns[0]['TABLE_NAME']).' WHERE '.implode(' AND ',$nonnull).' GROUP BY '.implode(',',$fields).' HAVING COUNT(*)>1) duplicate_groups';
        $unique[]=['index'=>$key,'duplicate_key_groups'=>(int)$db->query($sql)->fetchColumn()];
    }
    $phase='READ_ONLY_CLOSURE';$db->exec('ROLLBACK');
    $orphans=array_sum(array_column($foreign,'orphan_count'));$duplicates=array_sum(array_column($unique,'duplicate_key_groups'));
    echo json_encode(['status'=>($orphans===0&&$duplicates===0&&$skipped===[])?'PASS':'REVIEW_REQUIRED','database'=>'oro_live_v2',
        'foreign_keys_checked'=>count($foreign),'orphan_rows'=>$orphans,'foreign_key_results'=>$foreign,
        'unique_indexes_checked'=>count($unique),'duplicate_unique_key_groups'=>$duplicates,'unique_key_results'=>$unique,'unsupported_expression_indexes'=>$skipped,
        'snapshot_consistent'=>true,'constraint_nullable_semantics_preserved'=>true,'resident_values_printed'=>false,'application_rows_returned_to_client'=>0,
        'database_connections'=>1,'database_writes'=>0,'migration_executed'=>false,'files_changed'=>0,'repair_executed'=>false,'identity_similarity_duplicates_tested'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){
    if($db instanceof PDO&&$db->inTransaction())$db->rollBack();
    echo json_encode(['status'=>'READ_ONLY_AUDIT_STOP_NO_RETRY','phase'=>$phase,'code'=>$e instanceof RuntimeException&&!($e instanceof PDOException)?$e->getMessage():get_class($e),'resident_values_printed'=>false,'database_writes'=>0,'repair_executed'=>false]),PHP_EOL;exit(1);
}
'''
B=Path(__file__).resolve().parents[1]
before="""for oro_core in apache2.service mariadb.service; do case "$oro_core" in apache2.service) oro_pin=a7a00f0da0a447f0a5d4ed5f02bc6663 ;; mariadb.service) oro_pin=7c8c6540be9f48a3a8b59f347c1eceb6 ;; esac; test "$(/usr/bin/systemctl show "$oro_core" --property=InvocationID --value)" = "$oro_pin"; done
"""
command="(\nset +x\nset +v\nset -eu\ntest \"$(/usr/bin/id -u):$(/usr/bin/hostname -s)\" = '0:srv2145834'\n"+before+"if /usr/bin/timeout --foreground 35s /usr/bin/php8.3 -d auto_prepend_file= -d auto_append_file= -d display_errors=0 -d log_errors=0 <<'ORO_DECLARED_RELATIONSHIPS_READ_ONLY'\n"+php+"ORO_DECLARED_RELATIONSHIPS_READ_ONLY\nthen oro_audit_exit=0; else oro_audit_exit=$?; fi\n"+before+"printf 'PRODUCTION_RELATIONSHIP_AUDIT_EXIT_CODE=%s\\n' \"$oro_audit_exit\"\nexit \"$oro_audit_exit\"\n)\n"
p=B/'tools/PRODUCTION-RELATIONSHIP-AUDIT.READONLY.COMMAND.txt';assert not p.exists();p.write_text(command,encoding='utf-8',newline='\n')
fixture=B/'frontend/.build-private/relationship-audit-source.php';assert not fixture.exists();fixture.write_text(php,encoding='utf-8',newline='\n')
print(hashlib.sha256(p.read_bytes()).hexdigest())
