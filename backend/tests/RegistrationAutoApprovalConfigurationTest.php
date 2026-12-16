<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once __DIR__.'/../services/RegistrationAutoApprovalPolicy.php';
require_once __DIR__.'/../services/RegistrationAutoApprovalConfiguration.php';
$checks=0;$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);++$checks;};
final class LocalApprovalStatement extends PDOStatement {
    public function __construct(private array $rows){}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return array_shift($this->rows)?:false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetchColumn(int $column=0):mixed{return $this->rows[0][$column]??false;}
}
final class LocalApprovalPdo extends PDO {
    public string $fault='';public int $queries=0;
    public function __construct(){}
    public function query(string $sql,?int $fetchMode=null,mixed ...$args):PDOStatement|false{
        ++$this->queries;if($this->fault==='outage')throw new PDOException('private database diagnostics');
        if(str_contains($sql,'CURRENT_USER()'))return new LocalApprovalStatement([['database_name'=>$this->fault==='main'?'oroconnect_db':'oroconnect_func_test','port'=>$this->fault==='port'?3306:3307,'data_directory'=>$this->fault==='directory'?'other':'C:\\Users\\USER\\Documents\\oroconnect_recovery_isolated_3307\\data\\','account'=>$this->fault==='account'?'root@localhost':'oroconnect_func@localhost']]);
        if(str_contains($sql,'AS database_name'))return new LocalApprovalStatement([['database_name'=>'oroconnect_func_test','port'=>3307,'data_directory'=>'C:\\Users\\USER\\Documents\\oroconnect_recovery_isolated_3307\\data\\']]);
        if(str_contains($sql,'information_schema.TABLES')){ $rows=[];foreach(RegistrationAutoApprovalConfiguration::SCHEMA as $t=>$_)$rows[]=['TABLE_NAME'=>$t,'ENGINE'=>$this->fault==='engine'?'MyISAM':'InnoDB'];return new LocalApprovalStatement($rows);}
        if(str_contains($sql,'information_schema.COLUMNS')){$rows=[];foreach(RegistrationAutoApprovalConfiguration::SCHEMA as $t=>$columns)foreach($columns as $c)if(!($this->fault==='column'&&$c==='consumed_at'))$rows[]=['TABLE_NAME'=>$t,'COLUMN_NAME'=>$c,'COLUMN_TYPE'=>($this->fault==='enum'?'enum(\'pending\')':"enum('pending','verified','auto_approved','resident','admin_entry','online_registration','active')"),'IS_NULLABLE'=>$this->fault==='nullable'?'NO':'YES'];return new LocalApprovalStatement($rows);}
        if(str_contains($sql,'information_schema.STATISTICS'))return new LocalApprovalStatement(
            str_contains($sql,"TABLE_NAME='residents'")
                ? ($this->fault==='resident_unique'?[]:[['INDEX_NAME'=>'unique_resident_user','COLUMN_NAME'=>'user_id','SEQ_IN_INDEX'=>1]])
                : ($this->fault==='unique'?[]:[['INDEX_NAME'=>'unique_email','COLUMN_NAME'=>'email','SEQ_IN_INDEX'=>1]]));
        if(str_contains($sql,'information_schema.triggers'))return new LocalApprovalStatement([[$this->fault==='trigger'?1:0]]);
        throw new RuntimeException('Unexpected SQL; test permits SELECT metadata only');
    }
}
$names=['OROCONNECT_ENV','OROCONNECT_REGISTRATION_AUTO_APPROVAL','OROCONNECT_TEST_DB_HOST','OROCONNECT_TEST_DB_PORT','OROCONNECT_TEST_DB_NAME','OROCONNECT_TEST_DB_USER','OROCONNECT_TEST_UPLOAD_ROOT','OROCONNECT_TEST_SESSION_NAME','OROCONNECT_AUTO_APPROVAL_TEST_FLAG'];$previous=[];foreach($names as $n)$previous[$n]=getenv($n);
try{
    foreach($names as $n)putenv($n);
    $check(PDO::getAvailableDrivers()===[],'database-free');
    $check(!RegistrationAutoApprovalPolicy::isEnabled(new LocalApprovalPdo()),'ordinary default disabled');
    $profile=['OROCONNECT_ENV'=>'development','OROCONNECT_REGISTRATION_AUTO_APPROVAL'=>'local','OROCONNECT_TEST_DB_HOST'=>'127.0.0.1','OROCONNECT_TEST_DB_PORT'=>'3307','OROCONNECT_TEST_DB_NAME'=>'oroconnect_func_test','OROCONNECT_TEST_DB_USER'=>'oroconnect_func','OROCONNECT_TEST_UPLOAD_ROOT'=>dirname(__DIR__).'/uploads_func_test','OROCONNECT_TEST_SESSION_NAME'=>'oroconnect_func_session'];
    foreach($profile as $n=>$v)putenv($n.'='.$v);$pdo=new LocalApprovalPdo();
    $check(RegistrationAutoApprovalPolicy::isEnabled($pdo),'explicit compatible local mode enabled without test flag file');
    $check(!RegistrationAutoApprovalConfiguration::status($pdo,['REMOTE_ADDR'=>'203.0.113.5'])['enabled'],'public peer denied');
    foreach(['production','prod','testing','unknown',''] as $env){putenv('OROCONNECT_ENV='.$env);$p=new LocalApprovalPdo();$check(!RegistrationAutoApprovalPolicy::isEnabled($p)&&$p->queries===0,'nondevelopment environment denied before SQL');}
    putenv('OROCONNECT_ENV=development');
    foreach(['disabled','true','1','unknown',''] as $mode){putenv('OROCONNECT_REGISTRATION_AUTO_APPROVAL='.$mode);$p=new LocalApprovalPdo();$check(!RegistrationAutoApprovalPolicy::isEnabled($p)&&$p->queries===0,'explicit disabled or invalid mode never falls back to test flag');}
    putenv('OROCONNECT_REGISTRATION_AUTO_APPROVAL=local');
    foreach(['OROCONNECT_TEST_DB_HOST'=>'localhost','OROCONNECT_TEST_DB_PORT'=>'3306','OROCONNECT_TEST_DB_NAME'=>'oroconnect_db','OROCONNECT_TEST_DB_USER'=>'root','OROCONNECT_TEST_SESSION_NAME'=>'normal_session','OROCONNECT_TEST_UPLOAD_ROOT'=>dirname(__DIR__).'/uploads'] as $n=>$v){putenv($n.'='.$v);$p=new LocalApprovalPdo();$check(!RegistrationAutoApprovalPolicy::isEnabled($p)&&$p->queries===0,'wrong isolated configuration refused before SQL');putenv($n.'='.$profile[$n]);}
    foreach(['main','port','directory','account','engine','column','unique','resident_unique','trigger','outage','enum','nullable'] as $fault){$p=new LocalApprovalPdo();$p->fault=$fault;$check(!RegistrationAutoApprovalPolicy::isEnabled($p),'live identity/schema failure closes approval: '.$fault);}
    $check(!RegistrationAutoApprovalPolicy::isEnabled(),'missing live PDO denied');
    $check(!RegistrationAutoApprovalPolicy::INDEPENDENT_IDENTITY_ASSURANCE_AVAILABLE,'name approval is not independent identity');
    foreach(['127.0.0.1','::1'] as $peer)$check(RegistrationAutoApprovalConfiguration::status(new LocalApprovalPdo(),['REMOTE_ADDR'=>$peer])['enabled'],'direct loopback accepted');
    foreach(['HTTP_FORWARDED','HTTP_X_FORWARDED_FOR','HTTP_X_FORWARDED_PROTO'] as $header)$check(!RegistrationAutoApprovalConfiguration::status(new LocalApprovalPdo(),['REMOTE_ADDR'=>'127.0.0.1',$header=>'untrusted'])['enabled'],'proxy assertion cannot activate local feature');
    $candidate=['id'=>202,'user_id'=>null,'record_source'=>'admin_entry','masterlist_status'=>'active','verification_status'=>'pending','exact_four_field_name_match'=>true];
    $match=['classification'=>ResidentMatchingService::POSSIBLE_MATCH,'candidate_count'=>1,'strong_candidate_count'=>1,'candidates'=>[$candidate]];
    $submission=['user_id'=>101,'submitted_name'=>'Synthetic Middle Applicant III','first_name'=>'Synthetic','middle_name'=>'Middle','last_name'=>'Applicant','suffix'=>'III','email'=>'synthetic@example.invalid','phone_number'=>'09000000000'];
    $evidence=['pdo'=>new LocalApprovalPdo(),'user_id'=>101,'verification_log_id'=>303,'verification_status'=>'pending','government_id_type'=>'national_id','selfie_path'=>'synthetic/selfie','government_id_path'=>'synthetic/id','email_ownership_verified'=>true];
    $check(RegistrationAutoApprovalPolicy::evaluate($match,$submission,$evidence)['eligible'],'tested exact unique name-only policy reused');
    foreach([null,''] as $blank){$optional=array_replace($submission,['middle_name'=>$blank,'suffix'=>$blank]);$check(RegistrationAutoApprovalPolicy::evaluate($match,$optional,$evidence)['eligible'],'optional names need not be populated');}
    foreach(['selfie_path','government_id_path','government_id_type','verification_log_id'] as $field){$changed=$evidence;$changed[$field]='';$check(!RegistrationAutoApprovalPolicy::evaluate($match,$submission,$changed)['eligible'],'required identity evidence retained: '.$field);}
    foreach(['failed','rejected','manually_approved'] as $status){$changed=$evidence;$changed['verification_status']=$status;$check(!RegistrationAutoApprovalPolicy::evaluate($match,$submission,$changed)['eligible'],'failed or finalized identity cannot auto approve');}
    $changed=$evidence;$changed['email_ownership_verified']=false;$check(!RegistrationAutoApprovalPolicy::evaluate($match,$submission,$changed)['eligible'],'email OTP remains mandatory');
    $changed=$evidence;$changed['user_id']=999;$check(!RegistrationAutoApprovalPolicy::evaluate($match,$submission,$changed)['eligible'],'evidence ownership retained');
    $changed=$match;$changed['candidate_count']=2;$changed['candidates'][]=$candidate;$check(!RegistrationAutoApprovalPolicy::evaluate($changed,$submission,$evidence)['eligible'],'ambiguity cannot approve');
    $changed=$match;$changed['candidates'][0]['user_id']=999;$check(!RegistrationAutoApprovalPolicy::evaluate($changed,$submission,$evidence)['eligible'],'conflicting link cannot approve');
    $changed=$match;$changed['candidates'][0]['exact_four_field_name_match']=false;$check(!RegistrationAutoApprovalPolicy::evaluate($changed,$submission,$evidence)['eligible'],'name mismatch cannot approve');
    $submission['purok']='Different';$submission['barangay']='Different';$check(RegistrationAutoApprovalPolicy::evaluate($match,$submission,$evidence)['eligible'],'location remains outside name-match conditions');
    $check(ResidentMatchingService::normalizeSuffix('Jr.')===ResidentMatchingService::normalizeSuffix('jr'),'existing suffix normalization retained');
    $flag=sys_get_temp_dir().'/local-approval-compat-'.bin2hex(random_bytes(8)).'.flag';file_put_contents($flag,'owned synthetic test');
    try{
        putenv('OROCONNECT_REGISTRATION_AUTO_APPROVAL');putenv('OROCONNECT_ENV=testing');putenv('OROCONNECT_AUTO_APPROVAL_TEST_FLAG='.$flag);
        $check(RegistrationAutoApprovalPolicy::isEnabled(new LocalApprovalPdo()),'existing isolated test seam retained when new mode absent');
        $missingUnique=new LocalApprovalPdo();$missingUnique->fault='resident_unique';
        $check(!RegistrationAutoApprovalPolicy::isEnabled($missingUnique),'legacy seam also requires unique resident linking');
        putenv('OROCONNECT_REGISTRATION_AUTO_APPROVAL=disabled');$check(!RegistrationAutoApprovalPolicy::isEnabled(new LocalApprovalPdo()),'explicit disable overrides legacy flag');
        putenv('OROCONNECT_REGISTRATION_AUTO_APPROVAL');putenv('OROCONNECT_ENV=production');$check(!RegistrationAutoApprovalPolicy::isEnabled(new LocalApprovalPdo()),'production denies legacy seam too');
    }finally{unlink($flag);}
}finally{foreach($previous as $n=>$v){if($v===false)putenv($n);else putenv($n.'='.$v);}}
echo "$checks database-free local approval configuration checks passed.\n";
