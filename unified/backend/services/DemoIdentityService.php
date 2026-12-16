<?php
declare(strict_types=1);
require_once __DIR__.'/DemoIdentityFixture.php';

/** CLI-only mutations in dedicated tables. No account auth, uploads or providers. */
final class DemoIdentityService
{
    public const TABLES=['demo_identity_batches','demo_identity_residents','demo_identity_accounts','demo_identity_operations','demo_identity_events'];
    private static function sql(PDO $pdo,string $sql,array $args=[]): PDOStatement
    {
        $s=$pdo->prepare($sql);if(!$s||!$s->execute($args))throw new RuntimeException('DEMO persistence unavailable.');return $s;
    }
    public static function target(PDO $pdo): string
    {
        $r=$pdo->query('SELECT DATABASE() AS db,@@hostname AS host,@@server_id AS server_id,@@port AS port')->fetch(PDO::FETCH_ASSOC);
        if(!$r||!is_string($r['db']??null)||$r['db']===''||!is_string($r['host']??null)||$r['host']===''||!ctype_digit((string)($r['server_id']??''))||!ctype_digit((string)($r['port']??'')))throw new RuntimeException('DEMO target unavailable.');
        return DemoIdentityFixture::hash([$r['db'],$r['host'],(string)$r['server_id'],(string)$r['port']]);
    }
    private static function schema(PDO $pdo): void
    {
        if($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'||$pdo->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION||$pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES))throw new RuntimeException('Reviewed native MariaDB PDO required.');
        $checks=$pdo->query('SELECT @@foreign_key_checks AS fk_checks,@@check_constraint_checks AS check_checks')->fetch(PDO::FETCH_ASSOC);
        if(!$checks||(int)$checks['fk_checks']!==1||(int)$checks['check_checks']!==1)throw new RuntimeException('Database constraint enforcement required.');
        $tables=$pdo->query('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach([...self::TABLES,'users','admin_action_audit_logs'] as $t)if(($tables[$t]??null)!=='InnoDB')throw new RuntimeException('DEMO transactional schema unavailable.');
        // Never permit trigger-driven writes or cross-table cleanup effects hidden from this code.
        $args=[...self::TABLES,'admin_action_audit_logs'];$marks=implode(',',array_fill(0,count($args),'?'));
        if((int)self::sql($pdo,"SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ($marks)",$args)->fetchColumn()!==0)throw new RuntimeException('DEMO/audit trigger review required.');
        $refs=self::sql($pdo,"SELECT TABLE_SCHEMA,TABLE_NAME,REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IN (".implode(',',array_fill(0,count(self::TABLES),'?')).")",self::TABLES)->fetchAll(PDO::FETCH_ASSOC);
        $db=$pdo->query('SELECT DATABASE()')->fetchColumn();
        foreach($refs as $r)if($r['TABLE_SCHEMA']!==$db||!in_array($r['TABLE_NAME'],self::TABLES,true))throw new RuntimeException('External DEMO dependency: reconcile before mutation.');
    }
    private static function admin(PDO $pdo,int $actor): void
    {
        if($actor<1||$actor>2147483647)throw new RuntimeException('Administrator ID cannot be represented by the audit schema.');
        if(!self::sql($pdo,"SELECT id FROM users WHERE id=? AND role='admin' AND verification_status IS NOT NULL AND verification_status<>'suspended'",[$actor])->fetchColumn())throw new RuntimeException('Active administrator required.');
    }
    public static function preview(PDO $pdo,int $actor,string $batch,string $anchor,callable $verifyTarget): array
    {
        $verifyTarget($pdo);self::schema($pdo);self::admin($pdo,$actor);$plan=DemoIdentityFixture::plan($batch,$anchor);$target=self::target($pdo);
        $old=self::sql($pdo,'SELECT * FROM demo_identity_batches WHERE batch_id=?',[$batch])->fetch(PDO::FETCH_ASSOC);
        if($old&&($old['status']!=='complete'||$old['fixture_sha256']!==$plan['fixture_sha256']||$old['target_sha256']!==$target))throw new RuntimeException('Retired or changed DEMO batch.');
        if($old)self::verify($pdo,$batch);
        return ['batch_id'=>$batch,'anchor_date'=>$anchor,'fixture_sha256'=>$plan['fixture_sha256'],'target_sha256'=>$target,'counts'=>$plan['counts'],'existing'=>$old!==false,'source'=>DemoIdentityFixture::VERSION,'login_enabled'=>false,'operational_resident_writes'=>0,'operational_user_writes'=>0];
    }
    private static function transaction(PDO $pdo,callable $work): array
    {
        if(PHP_SAPI!=='cli'||$pdo->inTransaction())throw new RuntimeException('Own CLI transaction required.');
        $key='oc_demo_identity_'.substr(self::target($pdo),0,40);
        if((int)self::sql($pdo,'SELECT GET_LOCK(?,5)',[$key])->fetchColumn()!==1)throw new RuntimeException('DEMO batch busy.');
        try{
            if(!$pdo->beginTransaction())throw new RuntimeException('DEMO transaction unavailable.');
            try{$result=$work();if(!$pdo->commit())throw new RuntimeException('Commit unconfirmed: reconcile same batch.');return $result;}
            catch(Throwable $e){if($pdo->inTransaction()&&!$pdo->rollBack())throw new RuntimeException('Rollback unconfirmed: retain evidence.',0,$e);throw $e;}
        }finally{if((int)self::sql($pdo,'SELECT RELEASE_LOCK(?)',[$key])->fetchColumn()!==1)throw new RuntimeException('Lock release unconfirmed: reconcile same batch.');}
    }
    private static function audit(PDO $pdo,int $actor,string $batch,string $action): void
    {
        self::sql($pdo,'INSERT INTO admin_action_audit_logs(action_type,actor_user_id,target_user_id,metadata_json) VALUES(?,?,NULL,?)',[$action,$actor,json_encode(['source'=>'synthetic_demo','batch_id'=>$batch,'actor_type'=>'demo_provisioner','accounts'=>357,'no_human_participation_asserted'=>true,'operational_user_writes'=>0,'operational_resident_writes'=>0],JSON_THROW_ON_ERROR)]);
    }
    public static function apply(PDO $pdo,int $actor,string $batch,string $anchor,string $approvedFixture,string $approvedTarget,callable $verifyTarget): array
    {
        $pre=self::preview($pdo,$actor,$batch,$anchor,$verifyTarget);
        if(!hash_equals($pre['fixture_sha256'],$approvedFixture)||!hash_equals($pre['target_sha256'],$approvedTarget))throw new RuntimeException('Approved fixture/target differs.');
        return self::transaction($pdo,static function()use($pdo,$actor,$batch,$anchor,$approvedFixture,$approvedTarget,$verifyTarget):array{
            self::admin($pdo,$actor);$verifyTarget($pdo);self::schema($pdo);
            if(!hash_equals(self::target($pdo),$approvedTarget))throw new RuntimeException('DEMO target drift.');
            $old=self::sql($pdo,'SELECT * FROM demo_identity_batches WHERE batch_id=? FOR UPDATE',[$batch])->fetch(PDO::FETCH_ASSOC);
            if($old){$r=self::verify($pdo,$batch);self::admin($pdo,$actor);$verifyTarget($pdo);return $r+['replayed'=>true];}
            $p=DemoIdentityFixture::plan($batch,$anchor);
            self::sql($pdo,"INSERT INTO demo_identity_batches(batch_id,status,actor_user_id,anchor_date,generator_version,fixture_sha256,target_sha256) VALUES(?,'complete',?,?,?,?,?)",[$batch,$actor,$anchor,DemoIdentityFixture::VERSION,$approvedFixture,$approvedTarget]);
            foreach($p['identities'] as $r){
                self::sql($pdo,'INSERT INTO demo_identity_residents(demo_resident_id,batch_id,ordinal,display_name) VALUES(?,?,?,?)',[$r['demo_resident_id'],$batch,$r['ordinal'],$r['display_name']]);
                self::sql($pdo,'INSERT INTO demo_identity_accounts(demo_account_id,batch_id,demo_resident_id,account_label,id_type,login_enabled) VALUES(?,?,?,?,?,0)',[$r['demo_account_id'],$batch,$r['demo_resident_id'],$r['account_label'],$r['id_type']]);
                foreach($r['operations'] as $o)self::sql($pdo,'INSERT INTO demo_identity_operations(operation_id,batch_id,demo_account_id,kind,details_json) VALUES(?,?,?,?,?)',[$o['operation_id'],$batch,$r['demo_account_id'],$o['kind'],$o['details_json']]);
                foreach($r['events'] as $e)self::sql($pdo,'INSERT INTO demo_identity_events(event_id,batch_id,demo_account_id,action,operation_id) VALUES(?,?,?,?,?)',[$e['event_id'],$batch,$r['demo_account_id'],$e['action'],$e['operation_id']]);
            }
            self::audit($pdo,$actor,$batch,'synthetic_demo_batch_provisioned');$result=self::verify($pdo,$batch);self::admin($pdo,$actor);$verifyTarget($pdo);return $result+['replayed'=>false];
        });
    }
    public static function verify(PDO $pdo,string $batch): array
    {
        DemoIdentityFixture::batch($batch);
        $b=self::sql($pdo,'SELECT * FROM demo_identity_batches WHERE batch_id=?',[$batch])->fetch(PDO::FETCH_ASSOC);
        if(!$b||$b['status']!=='complete'||$b['generator_version']!==DemoIdentityFixture::VERSION||$b['target_sha256']!==self::target($pdo))throw new RuntimeException('DEMO batch unavailable/unbound.');
        $p=DemoIdentityFixture::plan($batch,$b['anchor_date']);if(!hash_equals($p['fixture_sha256'],$b['fixture_sha256']))throw new RuntimeException('DEMO fixture receipt changed.');
        $res=self::sql($pdo,'SELECT demo_resident_id,ordinal,display_name FROM demo_identity_residents WHERE batch_id=? ORDER BY ordinal',[$batch])->fetchAll(PDO::FETCH_ASSOC);
        $accounts=self::sql($pdo,'SELECT demo_account_id,demo_resident_id,account_label,id_type,login_enabled FROM demo_identity_accounts WHERE batch_id=? ORDER BY demo_resident_id',[$batch])->fetchAll(PDO::FETCH_ASSOC);
        $ops=self::sql($pdo,'SELECT operation_id,demo_account_id,kind,details_json FROM demo_identity_operations WHERE batch_id=? ORDER BY operation_id',[$batch])->fetchAll(PDO::FETCH_ASSOC);
        $events=self::sql($pdo,'SELECT event_id,demo_account_id,action,operation_id FROM demo_identity_events WHERE batch_id=? ORDER BY event_id',[$batch])->fetchAll(PDO::FETCH_ASSOC);
        $er=[];$ea=[];$eo=[];$ee=[];
        foreach($p['identities'] as $r){$er[]=['demo_resident_id'=>$r['demo_resident_id'],'ordinal'=>$r['ordinal'],'display_name'=>$r['display_name']];$ea[]=['demo_account_id'=>$r['demo_account_id'],'demo_resident_id'=>$r['demo_resident_id'],'account_label'=>$r['account_label'],'id_type'=>$r['id_type'],'login_enabled'=>0];foreach($r['operations'] as $o)$eo[]=['operation_id'=>$o['operation_id'],'demo_account_id'=>$r['demo_account_id'],'kind'=>$o['kind'],'details_json'=>$o['details_json']];foreach($r['events'] as $e)$ee[]=['event_id'=>$e['event_id'],'demo_account_id'=>$r['demo_account_id'],'action'=>$e['action'],'operation_id'=>$e['operation_id']];}
        foreach($res as &$r)$r['ordinal']=(int)$r['ordinal'];unset($r);foreach($accounts as &$a)$a['login_enabled']=(int)$a['login_enabled'];unset($a);
        usort($ea,static fn($a,$b)=>strcmp($a['demo_resident_id'],$b['demo_resident_id']));usort($eo,static fn($a,$b)=>strcmp($a['operation_id'],$b['operation_id']));usort($ee,static fn($a,$b)=>strcmp($a['event_id'],$b['event_id']));
        // JSON is compared semantically to tolerate MariaDB JSON whitespace normalization.
        foreach($ops as &$o)$o['details_json']=json_decode($o['details_json'],true,32,JSON_THROW_ON_ERROR);unset($o);foreach($eo as &$o)$o['details_json']=json_decode($o['details_json'],true,32,JSON_THROW_ON_ERROR);unset($o);
        if($res!==$er||$accounts!==$ea||$ops!==$eo||$events!==$ee)throw new RuntimeException('Changed/unowned DEMO rows: independent reconciliation required.');
        return ['batch_id'=>$batch,'source'=>DemoIdentityFixture::VERSION,'fixture_sha256'=>$p['fixture_sha256'],'target_sha256'=>$b['target_sha256'],'counts'=>$p['counts'],'login_enabled'=>false,'operational_user_writes'=>0,'operational_resident_writes'=>0];
    }
    public static function rollback(PDO $pdo,int $actor,string $batch,callable $verifyTarget): array
    {
        $verifyTarget($pdo);self::schema($pdo);self::admin($pdo,$actor);DemoIdentityFixture::batch($batch);
        return self::transaction($pdo,static function()use($pdo,$actor,$batch,$verifyTarget):array{
            self::sql($pdo,'SELECT batch_id FROM demo_identity_batches WHERE batch_id=? FOR UPDATE',[$batch])->fetchAll();
            self::admin($pdo,$actor);self::schema($pdo);self::verify($pdo,$batch);
            foreach(['demo_identity_events','demo_identity_operations','demo_identity_accounts','demo_identity_residents'] as $table)self::sql($pdo,"SELECT batch_id FROM $table WHERE batch_id=? FOR UPDATE",[$batch])->fetchAll();
            self::verify($pdo,$batch);
            foreach(['demo_identity_events'=>1428,'demo_identity_operations'=>714,'demo_identity_accounts'=>357,'demo_identity_residents'=>357] as $table=>$count)if(self::sql($pdo,"DELETE FROM $table WHERE batch_id=?",[$batch])->rowCount()!==$count)throw new RuntimeException('DEMO cleanup count unconfirmed.');
            if(self::sql($pdo,"UPDATE demo_identity_batches SET status='rolled_back',rolled_back_at=CURRENT_TIMESTAMP WHERE batch_id=? AND status='complete'",[$batch])->rowCount()!==1)throw new RuntimeException('DEMO retirement unconfirmed.');
            self::audit($pdo,$actor,$batch,'synthetic_demo_batch_rolled_back');self::admin($pdo,$actor);$verifyTarget($pdo);return ['batch_id'=>$batch,'status'=>'rolled_back','accounts_removed'=>357,'operational_user_writes'=>0,'operational_resident_writes'=>0];
        });
    }
}
