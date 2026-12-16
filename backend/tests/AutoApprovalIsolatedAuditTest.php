<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || PDO::getAvailableDrivers()!==['sqlite'] || extension_loaded('curl')) exit(78);
require_once __DIR__.'/../services/VerificationService.php';
/** SQLite executes real service SQL. Only MySQL locking/UPDATE syntax is adapted;
 * this is a state/rollback test, explicitly NOT a native concurrency proof. */
final class ApprovalAuditDatabase extends PDO
{
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        $query=preg_replace('/\s+FOR UPDATE\b/i','',$query);
        if (preg_match('/^\s*UPDATE\b/i',$query)) $query=preg_replace('/\s+LIMIT 1\s*$/i','',$query);
        return parent::prepare($query,$options);
    }
}
$db=new ApprovalAuditDatabase('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,verification_status TEXT,verification_updated_at TEXT,verification_notes TEXT);
CREATE TABLE residents(id INTEGER PRIMARY KEY,user_id INTEGER UNIQUE,first_name TEXT,last_name TEXT,masterlist_status TEXT,record_source TEXT,verification_status TEXT);
CREATE TABLE face_verification_logs(id INTEGER PRIMARY KEY,user_id INTEGER,verification_status TEXT,created_at TEXT);
CREATE TABLE verification_review_logs(verification_log_id INTEGER,admin_id INTEGER,action TEXT,previous_status TEXT,new_status TEXT,notes TEXT);
CREATE TABLE verification_timelines(user_id INTEGER,verification_log_id INTEGER,event_type TEXT,event_title TEXT,event_description TEXT);
CREATE TABLE admin_action_audit_logs(action_type TEXT,actor_user_id INTEGER,target_user_id INTEGER,metadata_json TEXT);
INSERT INTO users VALUES(101,'resident','verified',NULL,NULL),(404,'admin','verified',NULL,NULL);
INSERT INTO residents VALUES(202,101,'SYNTHETIC','SAMPLE','active','existing_system','pending');
INSERT INTO face_verification_logs VALUES(303,101,'auto_approved','2026-11-27');");
$checks=0;$check=static function(bool $ok,string $label) use(&$checks):void {if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;};
$denied=static function(callable $f):bool {try{$f();return false;}catch(RuntimeException $e){return true;}};
$resident=static fn()=> $db->query('SELECT * FROM residents WHERE id=202')->fetch(PDO::FETCH_ASSOC);
$account=static fn()=> $db->query('SELECT verification_status FROM users WHERE id=101')->fetchColumn();
$initial=$resident();
$db->beginTransaction();
$check(VerificationService::hasNameOnlyApproval($db,101),'automatic log establishes name-only assurance, not full identity');
$check($denied(static fn()=>VerificationService::suspendAutoApproved($db,404,101,'')),'suspension requires a reason');
VerificationService::suspendAutoApproved($db,404,101,'Synthetic disputed linkage review');
$check($account()==='suspended','suspension freezes account status');
$after=$resident();
$check($after['user_id']===$initial['user_id'] && $after['first_name']===$initial['first_name'] && $after['last_name']===$initial['last_name'],'suspension never unlinks or renames');
$check($after['verification_status']==='pending','disputed resident claim returns to pending');
$check($db->query('SELECT verification_status FROM face_verification_logs WHERE id=303')->fetchColumn()==='auto_approved','original verification evidence preserved');
$check((int)$db->query('SELECT COUNT(*) FROM verification_review_logs')->fetchColumn()===1
    && (int)$db->query('SELECT COUNT(*) FROM admin_action_audit_logs')->fetchColumn()===1,'suspension has required review and action audit');
$check($denied(static fn()=>VerificationService::reinstateAutoApproved($db,404,101,'')),'reinstatement requires a reason');
$db->exec("UPDATE residents SET masterlist_status='inactive'");
$check($denied(static fn()=>VerificationService::reinstateAutoApproved($db,404,101,'Synthetic review')),'inactive official link cannot be reinstated');
$db->exec("UPDATE residents SET masterlist_status='active',user_id=NULL");
$check($denied(static fn()=>VerificationService::reinstateAutoApproved($db,404,101,'Synthetic review')),'released link cannot be reinstated');
$db->exec('UPDATE residents SET user_id=101');
VerificationService::reinstateAutoApproved($db,404,101,'Synthetic independent administrator review');
$check($account()==='verified' && $resident()['user_id']===101,'reviewed reinstatement preserves linkage');
$check(VerificationService::hasNameOnlyApproval($db,101),'reinstatement never upgrades identity assurance');
$check((int)$db->query('SELECT COUNT(*) FROM verification_review_logs')->fetchColumn()===2,'reinstatement preserves earlier review and adds its own');
$db->rollBack();
$check($account()==='verified' && $resident()===$initial,'transaction rollback restores original account and resident');
$db->beginTransaction();
$db->exec("INSERT INTO face_verification_logs VALUES(304,101,'manually_approved','2026-11-27')");
$check(!VerificationService::hasNameOnlyApproval($db,101),'independent full review is distinguished from a name-only log');
$check($denied(static fn()=>VerificationService::suspendAutoApproved($db,404,101,'Synthetic dispute')),'full-assurance account cannot use name-only suspension action');
$db->rollBack();
$db->beginTransaction();$db->exec('DROP TABLE admin_action_audit_logs');
$check($denied(static fn()=>VerificationService::suspendAutoApproved($db,404,101,'Synthetic audit outage')),'audit failure propagates rather than acknowledging partial state');
$db->rollBack();
$check($account()==='verified' && $resident()===$initial && (int)$db->query('SELECT COUNT(*) FROM verification_review_logs')->fetchColumn()===0,'caller rollback restores status linkage and history after audit failure');
echo json_encode(['passed'=>$checks,'failed'=>0,'database'=>'sqlite:memory:','native_locking_tested'=>false],JSON_PRETTY_PRINT)."\n";
