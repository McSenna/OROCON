<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalDatabase.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';
require_once __DIR__ . '/../services/FaceVerificationPersistence.php';
final class FaceFaultPdo extends PDO {
    public string $fault='';
    public function prepare(string $sql,array $options=[]): PDOStatement|false {
        foreach (['insert'=>'INSERT INTO face_verification_logs','update'=>'UPDATE users','timeline'=>'INSERT INTO verification_timelines','resident'=>'UPDATE residents'] as $mode=>$needle) {
            if ($this->fault===$mode && str_contains($sql,$needle)) { throw new RuntimeException('Synthetic persistence fault.'); }
        }
        return parent::prepare($sql,$options);
    }
    public function commit(): bool {
        if ($this->fault==='commit') { throw new RuntimeException('Synthetic commit failure.'); }
        if ($this->fault==='false_commit') { return false; }
        return parent::commit();
    }
}
oc05FunctionalDatabase(); $config=oroconnect_func_load_config();
$pdo=new FaceFaultPdo('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',$config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$ids=[]; $checks=0;
$check=static function(bool $ok,string $label) use (&$checks): void { if (!$ok) { throw new RuntimeException('Face assertion failed: ' . $label); } $checks++; };
try {
    foreach (['insert','update','resident','timeline','commit','false_commit',''] as $fault) {
        $id=oc06User($pdo); $ids[]=$id;
        $revision=FaceVerificationPersistence::revision($pdo,$id);
        $pdo->fault=$fault; $saved=null; $failed=false;
        try { $saved=FaceVerificationPersistence::save($pdo,$id,$revision,'verified','uploads/face_verify/synthetic.png',true,false,0,'pending','Synthetic manual review',null); }
        catch (Throwable $e) { $failed=true; }
        finally { $pdo->fault=''; }
        $q=$pdo->prepare('SELECT COUNT(*) FROM face_verification_logs WHERE user_id=?'); $q->execute([$id]); $logs=(int)$q->fetchColumn();
        $q=$pdo->prepare('SELECT verification_status FROM users WHERE id=?'); $q->execute([$id]); $status=$q->fetchColumn();
        $q=$pdo->prepare('SELECT COUNT(*) FROM verification_timelines WHERE user_id=?'); $q->execute([$id]); $timeline=(int)$q->fetchColumn();
        if ($fault!=='') { $check($failed && $logs===0 && $status==='verified' && $timeline===0 && !$pdo->inTransaction(),'fault rolls back every related row ' . $fault); }
        else {
            $check(!$failed && $saved>0 && $logs===1 && $status==='pending' && $timeline===4,'confirmed successful persistence');
            $blocked=false; try { FaceVerificationPersistence::save($pdo,$id,$revision,'verified',null,false,false,0,'pending','Duplicate',null); }
            catch (IdentityUploadException $e) { $blocked=$e->httpStatus===409; }
            $check($blocked,'stale or duplicate submission cannot overwrite newer state');
        }
    }
    echo "$checks face persistence/rollback checks passed.\n";
} finally {
    $pdo->fault=''; if ($pdo->inTransaction()) { $pdo->rollBack(); }
    foreach ($ids as $id) { $pdo->prepare('DELETE FROM verification_timelines WHERE user_id=?')->execute([$id]); $pdo->prepare('DELETE FROM face_verification_logs WHERE user_id=?')->execute([$id]); $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]); }
}
