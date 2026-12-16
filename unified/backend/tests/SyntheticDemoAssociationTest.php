<?php
declare(strict_types=1);
// Database-free: no PDO driver, credentials, bootstrap, file mutation or providers.
if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==[]) exit(2);
require_once __DIR__.'/../services/SyntheticDemoService.php';

final class DemoAssociationStatement extends PDOStatement
{
    private array $rows=[]; private int $affected=0;
    public function __construct(private DemoAssociationMemory $db,private string $sql) {}
    public function execute(?array $params=null): bool { [$this->rows,$this->affected]=$this->db->executeMemory($this->sql,$params??[]); return true; }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0): mixed { return array_shift($this->rows)??false; }
    public function fetchColumn(int $column=0): mixed { $row=array_shift($this->rows);return $row===null?false:(array_values($row)[$column]??false); }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {
        if ($mode===PDO::FETCH_KEY_PAIR) return array_column($this->rows,array_keys($this->rows[0]??[0,1])[1]??1,array_keys($this->rows[0]??[0,1])[0]??0);
        if ($mode===PDO::FETCH_COLUMN) return array_map(static fn($r)=>array_values($r)[0],$this->rows);
        return $this->rows;
    }
    public function rowCount(): int { return $this->affected; }
}
final class DemoAssociationMemory extends PDO
{
    public array $tables=[],$sql=[];public string $fault='';public bool $registrationWrites=false;
    private bool $tx=false;private array $snapshot=[];private int $last=10000;
    public function __construct() {
        $this->tables=array_fill_keys(['users','residents','admin_action_audit_logs','synthetic_demo_batches','synthetic_demo_accounts','synthetic_demo_operations','synthetic_demo_events'],[]);
        foreach ([1=>'admin',2=>'resident',3=>'resident'] as $id=>$role) $this->tables['users'][$id]=['id'=>$id,'name'=>'Synthetic actor','email'=>'actor'.$id.'@fixture.invalid','password'=>'unchanged-sentinel','role'=>$role,'verification_status'=>'verified'];
        for ($id=1;$id<=360;$id++) $this->tables['residents'][$id]=['id'=>$id,'first_name'=>'Synthetic'.str_pad((string)$id,4,'0',STR_PAD_LEFT),'middle_name'=>'Fixture','last_name'=>'Only','suffix'=>'','record_source'=>'admin_entry','masterlist_status'=>'active','verification_status'=>'pending','user_id'=>$id===360?2:null];
    }
    public function getAttribute(int $attribute): mixed {return match($attribute){PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,default=>throw new RuntimeException('Unexpected attribute')};}
    public function prepare(string $query,array $options=[]): PDOStatement|false { return new DemoAssociationStatement($this,$query); }
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false { $s=$this->prepare($query);$s->execute();return $s; }
    public function beginTransaction(): bool { $this->snapshot=$this->tables;$this->tx=true;return true; }
    public function inTransaction(): bool {return $this->tx;}
    public function commit(): bool {if($this->fault==='commit')return false;$this->tx=false;return true;}
    public function rollBack(): bool {$this->tables=$this->snapshot;$this->tx=false;return true;}
    public function lastInsertId(?string $name=null): string|false {return (string)$this->last;}
    public function executeMemory(string $raw,array $p): array {
        $q=preg_replace('/\s+/',' ',trim($raw));$this->sql[]=$q;
        if(preg_match('/^(?:UPDATE|INSERT INTO|DELETE FROM) residents\b/i',$q) && !$this->registrationWrites) throw new RuntimeException('Demo must never mutate residents.');
        if($q==='SELECT DATABASE()')return [[['db'=>'synthetic_memory']],0];
        if(str_starts_with($q,'SELECT DATABASE() AS db,'))return [[['db'=>'synthetic_memory','host'=>'inert-fixture','server_id'=>71,'port'=>33317]],0];
        if(str_contains($q,'information_schema.TABLES'))return [array_map(static fn($name)=>['TABLE_NAME'=>$name,'ENGINE'=>'InnoDB'],array_keys($this->tables)),0];
        if(str_contains($q,'information_schema.COLUMNS'))return [array_map(static fn($name)=>['COLUMN_NAME'=>$name],['relationship_mode','provenance_sha256','provenance_target']),0];
        if(str_starts_with($q,'SHOW INDEX'))return [[['Non_unique'=>0,'Key_name'=>'unique_key','Column_name'=>str_contains($q,'residents')?'user_id':'email']],0];
        if(str_contains($q,'information_schema.KEY_COLUMN_USAGE'))return [[['TABLE_NAME'=>'residents','COLUMN_NAME'=>'user_id']],0];
        if(str_starts_with($q,'SELECT GET_LOCK'))return [[['lock'=>$this->fault==='lock'?0:1]],0];
        if(str_starts_with($q,'SELECT RELEASE_LOCK'))return [[['lock'=>1]],0];
        if(str_starts_with($q,"SELECT COUNT(*) FROM residents WHERE record_source"))return [[['count'=>count($this->tables['residents'])]],0];
        if(str_starts_with($q,'SELECT r.* FROM residents r')) {
            $rows=[];
            foreach($this->tables['residents'] as $r) {
                if(!in_array($r['id'],$p,true)||$r['user_id']!==null||$r['masterlist_status']!=='active'||!in_array($r['record_source'],['admin_entry','existing_system'],true))continue;
                if(array_filter($this->tables['synthetic_demo_accounts'],static fn($a)=>$a['resident_id']===$r['id']))continue;
                $names=ResidentMatchingService::exactNames($r);$duplicates=0;
                foreach($this->tables['residents'] as $other)if($other['id']!==$r['id']&&in_array($other['record_source'],['admin_entry','existing_system'],true)&&ResidentMatchingService::exactNames($other)===$names)$duplicates++;
                if(!$duplicates)$rows[]=$r;
            }
            usort($rows,static fn($a,$b)=>$a['id']<=>$b['id']);return [$rows,0];
        }
        if(str_starts_with($q,'SELECT id FROM users WHERE id=? AND role='))return [isset($this->tables['users'][$p[0]])&&$this->tables['users'][$p[0]]['role']==='admin'&&$this->tables['users'][$p[0]]['verification_status']!=='suspended'?[['id'=>$p[0]]]:[],0];
        if(str_starts_with($q,'SELECT * FROM synthetic_demo_batches'))return [isset($this->tables['synthetic_demo_batches'][$p[0]])&&(!str_contains($q,"status='complete'")||$this->tables['synthetic_demo_batches'][$p[0]]['status']==='complete')?[$this->tables['synthetic_demo_batches'][$p[0]]]:[],0];
        if(str_starts_with($q,'INSERT INTO synthetic_demo_batches')) { $this->tables['synthetic_demo_batches'][$p[0]]=['batch_id'=>$p[0],'status'=>'complete','actor_user_id'=>$p[1],'masterlist_count'=>$p[2],'selection_sha256'=>$p[3],'relationship_mode'=>'isolated_association','provenance_sha256'=>$p[4],'provenance_target'=>$p[5]];return [[],1]; }
        if(str_starts_with($q,'INSERT INTO users')) { $id=++$this->last;$this->tables['users'][$id]=['id'=>$id,'name'=>$p[0],'email'=>$p[1],'phone_number'=>'','password'=>$p[2],'role'=>'resident','verification_status'=>'suspended','verification_notes'=>'Synthetic demo; login disabled; no identity/residency proof'];return [[],1]; }
        if(str_starts_with($q,'INSERT INTO synthetic_demo_accounts')) {foreach($this->tables['synthetic_demo_accounts'] as $a)if($a['resident_id']===$p[1]||$a['user_id']===$p[2])throw new RuntimeException('Duplicate marker');$id=++$this->last;$this->tables['synthetic_demo_accounts'][$id]=array_combine(['batch_id','resident_id','user_id','id_type','resident_sha256','user_sha256'],$p)+['activity_sha256'=>null];return [[],1];}
        foreach(['synthetic_demo_operations'=>['batch_id','resident_id','kind','details_json'],'synthetic_demo_events'=>['batch_id','resident_id','action','operation_id']] as $table=>$columns) {
            if(str_starts_with($q,'INSERT INTO '.$table)) {$id=++$this->last;$this->tables[$table][$id]=['id'=>$id]+array_combine($columns,$p);return [[],1];}
        }
        if(str_starts_with($q,'UPDATE synthetic_demo_accounts SET activity_sha256=')) {foreach($this->tables['synthetic_demo_accounts'] as &$a)if($a['batch_id']===$p[1]&&$a['resident_id']===$p[2])$a['activity_sha256']=$p[0];unset($a);return [[],1];}
        if(str_starts_with($q,'INSERT INTO admin_action_audit_logs')) {if($this->fault==='audit')throw new RuntimeException('Synthetic audit fault');$id=++$this->last;$this->tables['admin_action_audit_logs'][$id]=['id'=>$id,'action_type'=>$p[':action_type'],'actor_user_id'=>$p[':actor_user_id'],'target_user_id'=>$p[':target_user_id'],'metadata_json'=>$p[':metadata_json']];return [[],1];}
        if(preg_match('/^SELECT \* FROM (residents|users) WHERE id=\?/',$q,$m))return [isset($this->tables[$m[1]][$p[0]])?[$this->tables[$m[1]][$p[0]]]:[],0];
        if(preg_match('/^SELECT \* FROM (synthetic_demo_accounts|synthetic_demo_operations|synthetic_demo_events) WHERE batch_id=\?/',$q,$m))return [array_values(array_filter($this->tables[$m[1]],static fn($r)=>$r['batch_id']===$p[0]&&(!isset($p[1])||$r['resident_id']===$p[1]))),0];
        if(str_starts_with($q,'SELECT kind,COUNT(*)')||str_starts_with($q,'SELECT action,COUNT(*)')) {$events=str_contains($q,'SELECT action');$field=$events?'action':'kind';$counts=[];foreach($this->tables[$events?'synthetic_demo_events':'synthetic_demo_operations'] as $r)if($r['batch_id']===$p[0])$counts[$r[$field]]=($counts[$r[$field]]??0)+1;return [array_map(static fn($k,$v)=>[$field=>$k,'n'=>$v],array_keys($counts),array_values($counts)),0];}
        if(preg_match('/^SELECT (?:id|batch_id) FROM (users|residents|synthetic_demo_batches|synthetic_demo_operations|synthetic_demo_events) WHERE/',$q,$m) && !str_contains($q,':'))return [[],0];
        if(str_starts_with($q,'SELECT 1 FROM residents WHERE user_id='))return [array_filter($this->tables['residents'],static fn($r)=>$r['user_id']===$p[0])?[[1]]:[],0];
        if(str_starts_with($q,'SELECT 1 FROM admin_action_audit_logs WHERE'))return [array_filter($this->tables['admin_action_audit_logs'],static fn($r)=>$r['actor_user_id']===$p[0]||$r['target_user_id']===$p[1])?[[1]]:[],0];
        if(str_starts_with($q,'SELECT 1 FROM `residents` WHERE `user_id`='))return [array_filter($this->tables['residents'],static fn($r)=>$r['user_id']===$p[0])?[[1]]:[],0];
        if(preg_match('/^DELETE FROM (synthetic_demo_events|synthetic_demo_operations|synthetic_demo_accounts) WHERE batch_id=\?/',$q,$m)) {$n=0;foreach($this->tables[$m[1]] as $k=>$r)if($r['batch_id']===$p[0]){unset($this->tables[$m[1]][$k]);$n++;}return [[], $n];}
        if(str_starts_with($q,'DELETE FROM users WHERE id=')) {$u=$this->tables['users'][$p[0]]??null;if(!$u||$u['email']!==$p[1]||$u['password']!==$p[2])return [[],0];unset($this->tables['users'][$p[0]]);return [[],1];}
        if(str_starts_with($q,"UPDATE synthetic_demo_batches SET status='rolled_back'")) {$this->tables['synthetic_demo_batches'][$p[0]]['status']='rolled_back';return [[],1];}
        // Actual registration linking SQL, permitted ONLY for the dedicated test phase.
        if(str_starts_with($q,'SELECT id, user_id, masterlist_status, record_source FROM residents WHERE id = :id'))return [isset($this->tables['residents'][$p[':id']])?[$this->tables['residents'][$p[':id']]]:[],0];
        if(str_starts_with($q,'SELECT id FROM residents WHERE user_id = :user_id'))return [array_values(array_filter($this->tables['residents'],static fn($r)=>$r['user_id']===$p[':user_id'])),0];
        if(str_starts_with($q,'UPDATE residents SET user_id = :user_id')) {$id=$p[':id'];if($this->tables['residents'][$id]['user_id']!==null)return [[],0];$this->tables['residents'][$id]['user_id']=$p[':user_id'];return [[],1];}
        // RegistrationIntakeActivationGuard: synthetic legacy accounts have no new-intake membership.
        if(str_starts_with($q,'SELECT id FROM registration_intakes WHERE user_id=?'))return [[],0];
        throw new RuntimeException('Unreviewed memory SQL: '.$q);
    }
}
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);$checks++;};
$reject=static function(callable $work,string $label)use($check):void{try{$work();}catch(RuntimeException|InvalidArgumentException){$check(true,$label);return;}throw new RuntimeException('Expected refusal: '.$label);};
$manifestFor=static function(DemoAssociationMemory $db):array{return ['format'=>'oroconnect-synthetic-residents-v1','target'=>SyntheticDemoProvenance::connectionTarget($db),'dataset_sha256'=>str_repeat('d',64),'verification_receipt_sha256'=>str_repeat('e',64),'residents'=>array_map(static fn($r)=>['resident_id'=>$r['id'],'resident_sha256'=>DemoAccountPolicy::fingerprint($r)],array_values(array_slice($db->tables['residents'],0,357,true)))];};
// This is an INERT synthetic authority double; never a production approval.
$approve=static fn()=>true;
$target=static function(PDO $db):void {if($db->query('SELECT DATABASE()')->fetchColumn()!=='synthetic_memory')throw new RuntimeException('Wrong memory target');};
$batch=str_repeat('b',32);$db=new DemoAssociationMemory();$manifest=$manifestFor($db);
$reject(fn()=>SyntheticDemoProvenance::fromManifest($manifest),'missing authority');
$reject(fn()=>SyntheticDemoProvenance::fromManifest($manifest,static fn()=>false),'unapproved authority');
$seen=[];$proof=SyntheticDemoProvenance::fromManifest($manifest,static function(...$args)use(&$seen):bool{$seen=$args;return true;});
$check(count($seen)===4&&$seen[0]===$proof->digest&&$seen[1]===$manifest['target'],'exact digest and target reach independent authority');
$changed=$manifest;$changed['dataset_sha256']=str_repeat('a',64);
$reject(fn()=>SyntheticDemoProvenance::fromManifest($changed,static fn($digest)=>$digest===$proof->digest),'altered manifest refused by pinned authority');
$bad=$manifest;$bad['residents'][1]=$bad['residents'][0];$reject(fn()=>SyntheticDemoProvenance::fromManifest($bad,$approve),'duplicate/out-of-order IDs');
$bad=$manifest;array_pop($bad['residents']);$reject(fn()=>SyntheticDemoProvenance::fromManifest($bad,$approve),'insufficient provenance members');
$reject(fn()=>$proof->assertResident($db->tables['residents'][358]),'unlisted official resident is never inferred synthetic');
$reject(fn()=>SyntheticDemoService::preview($db,1,$batch),'preview missing proof');
$reject(fn()=>SyntheticDemoService::apply($db,1,$batch,str_repeat('0',64),$target),'apply missing proof');
$wrong=$manifest;$wrong['target']='other-target';$wrong=SyntheticDemoProvenance::fromManifest($wrong,$approve);
$reject(fn()=>SyntheticDemoService::preview($db,1,$batch,$wrong),'same manifest cannot target another instance');
$beforeResidents=$db->tables['residents'];$beforeUsers=$db->tables['users'];
$preview=SyntheticDemoService::preview($db,1,$batch,$proof);
$check($preview['resident_ids']===range(1,357)&&$preview['real_links_changed']===0,'only approved distinct synthetic members selected');
$db->tables['residents'][1]['user_id']=2;$reject(fn()=>SyntheticDemoService::preview($db,1,$batch,$proof),'already linked candidate excluded');$db->tables['residents']=$beforeResidents;
$db->tables['residents'][1]['masterlist_status']='inactive';$reject(fn()=>SyntheticDemoService::preview($db,1,$batch,$proof),'inactive candidate excluded');$db->tables['residents']=$beforeResidents;
$reject(fn()=>SyntheticDemoService::apply($db,2,$batch,$preview['selection_sha256'],$target,$proof),'non-admin refused');
$reject(fn()=>SyntheticDemoService::apply($db,1,$batch,str_repeat('0',64),$target,$proof),'selection mismatch refused');
$db->tables['residents'][1]['user_id']=3;
$reject(fn()=>SyntheticDemoService::apply($db,1,$batch,$preview['selection_sha256'],$target,$proof),'real registration between preview and apply is preserved');
$check($db->tables['residents'][1]['user_id']===3&&$db->tables['synthetic_demo_accounts']===[],'stale demo apply does not overwrite a new real owner');$db->tables['residents']=$beforeResidents;
$db->tables['residents'][1]['last_name']='Changed';$reject(fn()=>SyntheticDemoService::apply($db,1,$batch,$preview['selection_sha256'],$target,$proof),'fingerprint drift refused');$db->tables['residents']=$beforeResidents;
foreach(['audit','commit','lock'] as $fault) {$db->fault=$fault;$reject(fn()=>SyntheticDemoService::apply($db,1,$batch,$preview['selection_sha256'],$target,$proof),'transaction fault '.$fault);$check($db->tables['residents']===$beforeResidents&&$db->tables['users']===$beforeUsers&&$db->tables['synthetic_demo_accounts']===[],'full rollback '.$fault);}$db->fault='';
$result=SyntheticDemoService::apply($db,1,$batch,$preview['selection_sha256'],$target,$proof);
$check($result['accounts']===357&&$result['documents']===357&&$result['appointments']===357&&array_sum($result['events'])===1428,'complete batch simulations retained');
$check($db->tables['residents']===$beforeResidents,'all resident fields and real links byte-for-byte unchanged');
$check(count($db->tables['users'])===360&&count($db->tables['admin_action_audit_logs'])===1,'additive users and exactly one real audit');
$again=SyntheticDemoService::apply($db,1,$batch,$preview['selection_sha256'],$target,$proof);
$check($again['replayed']===true&&count($db->tables['admin_action_audit_logs'])===1,'idempotent replay has no duplicate audit');
$otherApproval=SyntheticDemoProvenance::fromManifest($changed,$approve);
$reject(fn()=>SyntheticDemoService::apply($db,1,$batch,$preview['selection_sha256'],$target,$otherApproval),'different provenance cannot replay a completed batch');
$reject(fn()=>SyntheticDemoService::preview($db,1,str_repeat('c',32),$proof),'existing demo associations cannot be claimed by a new batch');
foreach($db->tables['synthetic_demo_accounts'] as $a){$check($db->tables['residents'][$a['resident_id']]['user_id']===null,'demo does not occupy registration link');$u=$db->tables['users'][$a['user_id']];$check($u['verification_status']==='suspended'&&!password_verify('test',$u['password']),'every demo remains non-login');}
// Run real matching and real link service against a demo-associated resident.
$resident=$db->tables['residents'][1];$match=ResidentMatchingService::classifyCandidates($resident,array_values($db->tables['residents']));
$check($match['classification']===ResidentMatchingService::POSSIBLE_MATCH,'demo-associated resident remains eligible for normal registration');
$db->registrationWrites=true;$db->beginTransaction();VerificationService::linkMasterlistResident($db,3,1);$db->commit();$db->registrationWrites=false;
$check($db->tables['residents'][1]['user_id']===3,'actual registration link service assigns real account');
$check(SyntheticDemoService::verify($db,$batch)['accounts']===357,'real account registration does not corrupt separate demo association');
$registered=$db->tables['residents'];
$firstDemo=reset($db->tables['synthetic_demo_accounts']);$db->tables['residents'][1]['user_id']=$firstDemo['user_id'];
$reject(fn()=>SyntheticDemoService::rollback($db,1,$batch,$target),'unexpected real ownership of demo user refuses cleanup');
$check($db->tables['residents'][1]['user_id']===$firstDemo['user_id'],'refusal never unlinks an unexpected owner');$db->tables['residents']=$registered;
$op=array_key_first($db->tables['synthetic_demo_operations']);$saved=$db->tables['synthetic_demo_operations'][$op];$db->tables['synthetic_demo_operations'][$op]['details_json']='{}';
$reject(fn()=>SyntheticDemoService::rollback($db,1,$batch,$target),'changed simulation prevents unsafe cleanup');$check(count($db->tables['synthetic_demo_accounts'])===357,'failed cleanup retains complete batch');$db->tables['synthetic_demo_operations'][$op]=$saved;
$rollback=SyntheticDemoService::rollback($db,1,$batch,$target);
$check($rollback['accounts_removed']===357&&$db->tables['residents']===$registered&&$db->tables['residents'][1]['user_id']===3,'rollback preserves newly registered real owner and every resident field');
$check($db->tables['users']===$beforeUsers&&count($db->tables['admin_action_audit_logs'])===2,'rollback removes only demo accounts and retains actual audit');
$check($db->tables['synthetic_demo_operations']===[]&&$db->tables['synthetic_demo_events']===[],'only batch simulations cleaned');
$db->tables['synthetic_demo_batches'][$batch]['relationship_mode']='legacy_owner_link';$db->tables['synthetic_demo_batches'][$batch]['status']='complete';
$reject(fn()=>SyntheticDemoService::preview($db,1,$batch,$proof),'legacy batch cannot silently replay');
$reject(fn()=>SyntheticDemoService::verify($db,$batch),'legacy verification does not assert isolated registration safety');
$reject(fn()=>SyntheticDemoService::rollback($db,1,$batch,$target),'legacy rollback does not unlink an existing resident');
$check(count(array_filter($db->sql,static fn($q)=>preg_match('/^(UPDATE|INSERT INTO|DELETE FROM) residents\b/i',$q)))===1,'the only resident write is the dedicated real-registration service call');
echo "$checks database-free isolated-association checks passed (memory PDO; no MariaDB or HTTP acceptance).\n";
