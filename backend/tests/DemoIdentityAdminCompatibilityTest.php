<?php
declare(strict_types=1);
// Diagnostic regression for frozen r3: real SQLite-memory predicates only.
// Declaration-only dependencies; no app bootstrap, credentials, OTP issue or delivery.
$frozen=($argv[1]??'')==='--frozen';
$proposal=!$frozen;
require_once $frozen
    ? __DIR__.'/../../release-candidates/oroconnect-dedicated-demo-20261122-r3-source/backend/services/DemoIdentityService.php'
    : __DIR__.'/../services/DemoIdentityService.php';
require_once __DIR__.'/../services/AdminLoginOtpService.php';
if(PHP_SAPI!=='cli'||PDO::getAvailableDrivers()!==['sqlite'])throw new RuntimeException('SQLite-only test required.');

final class DemoAdminCompatibilityMemory extends PDO
{
    public PDO $db;
    public array $queries=[];
    public function __construct(){
        $this->db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $this->db->exec('PRAGMA foreign_keys=ON');
        $this->db->exec(<<<'SQL'
CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT,email TEXT,phone_number TEXT,role TEXT,profile_photo TEXT,verification_status TEXT,verification_updated_at TEXT,verification_notes TEXT,created_at TEXT);
INSERT INTO users VALUES(1,'DEMO TEST ACTOR','fixture@unit.invalid',NULL,'admin',NULL,'unverified',NULL,NULL,'2026-11-22 00:00:00');
CREATE TABLE admin_action_audit_logs(id INTEGER PRIMARY KEY,action_type TEXT NOT NULL,actor_user_id INTEGER NOT NULL REFERENCES users(id),target_user_id INTEGER,metadata_json TEXT CHECK(json_valid(metadata_json)),created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
SQL);
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $this->queries[]=$query;
        // Inert capability metadata only; all account predicates execute in SQLite.
        if(str_contains($query,'information_schema.columns'))return $this->db->prepare('SELECT 0');
        return $this->db->prepare(str_replace(' FOR UPDATE','',$query),$options);
    }
}

$checks=0;$rows=[];
$check=static function(bool $ok,string $label)use(&$checks):void{$checks++;if(!$ok)throw new RuntimeException($label);};
$pdo=new DemoAdminCompatibilityMemory();
$r3=new ReflectionMethod(DemoIdentityService::class,'admin');
$otp=new ReflectionMethod(AdminLoginOtpService::class,'actor');
$accepts=static function(ReflectionMethod $method,PDO $db,int $id,bool $nullable):bool{
    try{$result=$method->invoke(null,$db,$id);return !$nullable||$result!==null;}
    catch(RuntimeException){return false;}
};
foreach(['unverified','pending','verified','rejected','suspended'] as $status){
    $s=$pdo->db->prepare("UPDATE users SET role='admin',verification_status=? WHERE id=1");$s->execute([$status]);
    $auth=$accepts($otp,$pdo,1,true);$demo=$accepts($r3,$pdo,1,false);
    $check($auth===($status!=='suspended'),'Existing OTP actor eligibility '.$status);
    $check($demo===($proposal?$status!=='suspended':$status==='verified'),'Reviewed CLI actor eligibility '.$status);
    $rows[]=['role'=>'admin','status'=>$status,'existing_otp_actor_eligible'=>$auth,'demo_actor_eligible'=>$demo];
    $pdo->db->exec("UPDATE users SET role='resident' WHERE id=1");
    $check(!$accepts($otp,$pdo,1,true),'OTP rejects resident '.$status);
    $check(!$accepts($r3,$pdo,1,false),'r3 rejects resident '.$status);
}
$check(!$accepts($otp,$pdo,999,true),'OTP rejects missing actor');
$check(!$accepts($r3,$pdo,999,false),'r3 rejects missing actor');
$pdo->db->exec("UPDATE users SET role='admin',verification_status='unverified' WHERE id=1");
$check((int)$pdo->db->query("SELECT COUNT(*) FROM users WHERE role='admin' AND verification_status='verified'")->fetchColumn()===0,'Reproduce zero verified admin aggregate');
$check($accepts($otp,$pdo,1,true)&&$accepts($r3,$pdo,1,false)===$proposal,'Reproduce frozen mismatch / proposed alignment');
// Guard malformed/unknown state conservatively, without promoting a real account.
$pdo->db->exec('UPDATE users SET verification_status=NULL WHERE id=1');
$check(!$accepts($r3,$pdo,1,false),'Missing verification-state metadata refused');
$pdo->db->exec("UPDATE users SET verification_status='unverified' WHERE id=1");
$pdo->db->exec("INSERT INTO users(id,role,verification_status) VALUES(2147483648,'admin','verified')");
$check($accepts($r3,$pdo,2147483648,false)===!$proposal,'Proposed signed audit actor range protection');
$pdo->db->exec("INSERT INTO users(id,role,verification_status) VALUES(2147483647,'admin','verified')");
$check($accepts($r3,$pdo,2147483647,false),'Signed audit maximum accepted');
$check(!$accepts($r3,$pdo,0,false),'Zero actor refused');
$check(!$accepts($r3,$pdo,-1,false),'Negative actor refused');
// Validate generated audit data with a synthetic JSON CHECK/default model only.
$audit=new ReflectionMethod(DemoIdentityService::class,'audit');
$audit->invoke(null,$pdo,1,str_repeat('a',32),'synthetic_demo_batch_provisioned');
$row=$pdo->db->query('SELECT metadata_json,created_at,target_user_id FROM admin_action_audit_logs')->fetch(PDO::FETCH_ASSOC);
$data=json_decode($row['metadata_json'],true,32,JSON_THROW_ON_ERROR);
$check($data['accounts']===357&&$data['no_human_participation_asserted']===true,'Valid JSON audit payload');
$check($row['created_at']!==null&&$row['target_user_id']===null,'Default timestamp and nullable target model');
$check($pdo->db->query('SELECT verification_status FROM users WHERE id=1')->fetchColumn()==='unverified','Audit does not promote administrator status');
echo json_encode(['status'=>'PASS','checks'=>$checks,'review_mode'=>$proposal?'APPROVED_LOCAL_R3_1':'FROZEN_R3','finding'=>$proposal?'NON_SUSPENDED_ADMIN_ROLE_WITH_SIGNED_AUDIT_ACTOR_BOUND':'FROZEN_R3_REQUIRES_RESIDENT_VERIFICATION_FOR_ADMIN_OPERATOR','cases'=>$rows,'engine'=>'SQLite :memory: with inert capability metadata','native_mariadb'=>false,'otp_issue_or_delivery_called'=>false,'production_access'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
