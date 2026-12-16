<?php
declare(strict_types=1);
/** Test-only adapter: actual SQLite data SQL, INERT MariaDB metadata/advisory locks.
 * NEVER use as a runtime provider or claim native MariaDB acceptance.
 */
final class DemoIdentityArrayStatement extends PDOStatement
{
    private array $rows;private int $at=0;
    public function __construct(array $rows){$this->rows=$rows;}
    public function execute(?array $params=null):bool{return true;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->rows[$this->at++]??false;}
    public function fetchColumn(int $column=0):mixed{$r=$this->rows[$this->at++]??null;return $r===null?false:array_values($r)[$column];}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{
        if($mode===PDO::FETCH_KEY_PAIR){$out=[];foreach($this->rows as $r){$v=array_values($r);$out[$v[0]]=$v[1];}return $out;}
        return $this->rows;
    }
}
final class DemoIdentitySqliteLab extends PDO
{
    public PDO $db;
    public bool $busy=false,$failAudit=false,$failCommit=false,$commitThenFail=false,$externalReference=false,$trigger=false,$constraintsDisabled=false;
    public function __construct(){
        $this->db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $this->db->exec('PRAGMA foreign_keys=ON');
        $this->db->exec(<<<'SQL'
CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,verification_status TEXT);
CREATE TABLE residents(id INTEGER PRIMARY KEY,user_id INTEGER UNIQUE REFERENCES users(id),first_name TEXT,middle_name TEXT,last_name TEXT,suffix TEXT,purok TEXT,record_source TEXT,masterlist_status TEXT);
CREATE TABLE admin_action_audit_logs(id INTEGER PRIMARY KEY,action_type TEXT NOT NULL,actor_user_id INTEGER NOT NULL REFERENCES users(id),target_user_id INTEGER,metadata_json TEXT NOT NULL);
CREATE TABLE demo_identity_batches(batch_id TEXT PRIMARY KEY,status TEXT CHECK(status IN ('complete','rolled_back')),actor_user_id INTEGER REFERENCES users(id),anchor_date TEXT,generator_version TEXT,fixture_sha256 TEXT,target_sha256 TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP,rolled_back_at TEXT);
CREATE TABLE demo_identity_residents(demo_resident_id TEXT PRIMARY KEY,batch_id TEXT REFERENCES demo_identity_batches(batch_id),ordinal INTEGER,display_name TEXT,UNIQUE(batch_id,ordinal),UNIQUE(batch_id,demo_resident_id));
CREATE TABLE demo_identity_accounts(demo_account_id TEXT PRIMARY KEY,batch_id TEXT,demo_resident_id TEXT,account_label TEXT,id_type TEXT CHECK(id_type IN ('national_id','drivers_license','postal_id')),login_enabled INTEGER NOT NULL CHECK(login_enabled=0),UNIQUE(batch_id,demo_account_id),UNIQUE(batch_id,demo_resident_id),FOREIGN KEY(batch_id,demo_resident_id) REFERENCES demo_identity_residents(batch_id,demo_resident_id));
CREATE TABLE demo_identity_operations(operation_id TEXT PRIMARY KEY,batch_id TEXT,demo_account_id TEXT,kind TEXT CHECK(kind IN ('document','appointment')),details_json TEXT,UNIQUE(batch_id,demo_account_id,kind),UNIQUE(batch_id,operation_id),FOREIGN KEY(batch_id,demo_account_id) REFERENCES demo_identity_accounts(batch_id,demo_account_id));
CREATE TABLE demo_identity_events(event_id TEXT PRIMARY KEY,batch_id TEXT,demo_account_id TEXT,action TEXT,operation_id TEXT,UNIQUE(batch_id,demo_account_id,action),FOREIGN KEY(batch_id,demo_account_id) REFERENCES demo_identity_accounts(batch_id,demo_account_id),FOREIGN KEY(batch_id,operation_id) REFERENCES demo_identity_operations(batch_id,operation_id));
SQL);
        $s=$this->db->prepare('INSERT INTO users VALUES(?,?,?)');for($n=1;$n<=17;$n++)$s->execute([$n,$n===1?'admin':'resident','verified']);
        $s=$this->db->prepare('INSERT INTO residents VALUES(?,?,?,?,?,?,?,?,?)');
        for($n=1;$n<=1993;$n++)$s->execute([$n,$n<=16?$n+1:null,'FAKE LAB '.$n,'','SYNTHETIC','','','existing_system','active']);
        // Any accidental operational write during provisioning/rollback MUST abort.
        foreach(['users','residents'] as $t)foreach(['INSERT','UPDATE','DELETE'] as $verb)$this->db->exec("CREATE TRIGGER guard_{$t}_$verb BEFORE $verb ON $t BEGIN SELECT RAISE(ABORT,'operational writes forbidden'); END");
    }
    public function getAttribute(int $attribute):mixed{return match($attribute){PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,default=>$this->db->getAttribute($attribute)};}
    private function meta(string $query):?PDOStatement{
        if(str_contains($query,'DATABASE() AS db'))return new DemoIdentityArrayStatement([['db'=>'synthetic_memory_only','host'=>'inert-lab','server_id'=>'999','port'=>'0']]);
        if($query==='SELECT DATABASE()')return new DemoIdentityArrayStatement([['db'=>'synthetic_memory_only']]);
        if(str_contains($query,'@@foreign_key_checks'))return new DemoIdentityArrayStatement([['fk_checks'=>$this->constraintsDisabled?0:1,'check_checks'=>1]]);
        if(str_contains($query,'information_schema.TABLES'))return new DemoIdentityArrayStatement(array_map(fn($t)=>['TABLE_NAME'=>$t,'ENGINE'=>'InnoDB'],[...DemoIdentityService::TABLES,'users','admin_action_audit_logs']));
        if(str_contains($query,'information_schema.TRIGGERS'))return new DemoIdentityArrayStatement([['n'=>$this->trigger?1:0]]);
        if(str_contains($query,'information_schema.KEY_COLUMN_USAGE'))return new DemoIdentityArrayStatement($this->externalReference?[['TABLE_SCHEMA'=>'synthetic_memory_only','TABLE_NAME'=>'outside','REFERENCED_TABLE_NAME'=>'demo_identity_accounts']]:[]);
        if(str_contains($query,'GET_LOCK'))return new DemoIdentityArrayStatement([['ok'=>$this->busy?0:1]]);
        if(str_contains($query,'RELEASE_LOCK'))return new DemoIdentityArrayStatement([['ok'=>1]]);
        return null;
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        if($this->failAudit&&str_contains($query,'INSERT INTO admin_action_audit_logs'))throw new RuntimeException('Injected audit failure');
        $query=str_replace(' FOR UPDATE','',$query);
        if(str_starts_with(ltrim($query),'UPDATE residents '))$query=preg_replace('/ LIMIT 1\s*$/','',$query);
        return $this->meta($query)??$this->db->prepare($query,$options);
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{
        $s=$this->meta($query);if($s)return $s;
        return $fetchMode===null?$this->db->query(str_replace(' FOR UPDATE','',$query)):$this->db->query(str_replace(' FOR UPDATE','',$query),$fetchMode,...$args);
    }
    public function beginTransaction():bool{return $this->db->beginTransaction();}
    public function inTransaction():bool{return $this->db->inTransaction();}
    public function commit():bool{if($this->failCommit)throw new RuntimeException('Injected commit failure');$ok=$this->db->commit();if($this->commitThenFail)throw new RuntimeException('Commit acknowledgment lost');return $ok;}
    public function rollBack():bool{return $this->db->rollBack();}
    public function snapshot():string{return hash('sha256',json_encode([$this->db->query('SELECT * FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),$this->db->query('SELECT * FROM residents ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)],JSON_THROW_ON_ERROR));}
}
