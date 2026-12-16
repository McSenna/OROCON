<?php
declare(strict_types=1);
require_once __DIR__.'/DocumentPdfSchema.php';

/** Read-only compatibility inspection. Never executes schema statements. */
final class DocumentPdfMigrationPreflight
{
    public const NEW_TABLES=['document_pdf_artifacts','document_pdf_heads','document_pdf_events'];
    public static function evaluate(array $tables,array $ids,array $existing):array
    {
        $reasons=[];
        foreach(['users','document_requests']as $name){
            if(strcasecmp((string)($tables[$name]??''),'InnoDB')!==0)$reasons[]='REFERENCE_ENGINE_REVIEW_REQUIRED';
            $c=$ids[$name]??[];
            if(!is_string($c['column_type']??null)||preg_match('/^int(?:\([0-9]+\))? unsigned$/Di',$c['column_type'])!==1
                ||($c['nullable']??null)!=='NO'||($c['key']??null)!=='PRI')$reasons[]='REFERENCE_ID_TYPE_REVIEW_REQUIRED';
        }
        if($existing!==[])$reasons[]='EXISTING_PDF_SCHEMA_REQUIRES_EXACT_REVIEW';
        return ['status'=>$reasons===[]?'COMPATIBLE_ADDITIVE_PLAN_REQUIRES_DEPLOYMENT_APPROVAL':'STOP_SCHEMA_REVIEW_REQUIRED',
            'reasons'=>array_values(array_unique($reasons)),'new_tables'=>self::NEW_TABLES,'new_table_count'=>3,
            'ddl_executed'=>false,'row_values_read'=>0,'database_writes'=>0,
            'rollback'=>'Restore prior source/routing;retain new tables/artifacts;no automatic DROP or live database restore.'];
    }
    public static function inspect(PDO $db):array
    {
        if($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'||$db->query('SELECT DATABASE()')->fetchColumn()!=='oro_live_v2')throw new RuntimeException('EXACT_EXISTING_DATABASE_REQUIRED');
        $rows=$db->query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('users','document_requests','document_pdf_artifacts','document_pdf_heads','document_pdf_events')")->fetchAll(PDO::FETCH_ASSOC);
        $tables=[];$existing=[];foreach($rows as $r){$tables[$r['TABLE_NAME']]=$r['ENGINE'];if(in_array($r['TABLE_NAME'],self::NEW_TABLES,true))$existing[]=$r['TABLE_NAME'];}
        $rows=$db->query("SELECT TABLE_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_KEY FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('users','document_requests') AND COLUMN_NAME='id'")->fetchAll(PDO::FETCH_ASSOC);
        $ids=[];foreach($rows as $r)$ids[$r['TABLE_NAME']]=['column_type'=>$r['COLUMN_TYPE'],'nullable'=>$r['IS_NULLABLE'],'key'=>$r['COLUMN_KEY']];
        return self::evaluate($tables,$ids,$existing);
    }
}
