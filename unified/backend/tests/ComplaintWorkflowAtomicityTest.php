<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalCgiClient.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';
require_once __DIR__ . '/../services/ComplaintWorkflowService.php';
final class Oc08AuditFailurePdo extends PDO {
    public bool $fail=false;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if ($this->fail && str_contains($query,'INSERT INTO admin_action_audit_logs')) throw new RuntimeException('Injected audit outage.');
        return parent::prepare($query,$options);
    }
}
oc05FunctionalDatabase(); $config=oroconnect_func_load_config();
$pdo=new Oc08AuditFailurePdo('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',$config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$client=new FunctionalCgiClient(); $users=[]; $checks=0;
$check=static function(bool $ok,string $label) use(&$checks): void { if (!$ok) throw new RuntimeException('FAIL: ' . $label); ++$checks; echo 'PASS: ' . $label . PHP_EOL; };
$root=realpath($config['upload_root']);
try {
    $user=oc06User($pdo); $admin=oc06User($pdo,'admin'); $users=[$user,$admin];
    $input=['user_id'=>$user,'category'=>'Noise','complaint_text'=>'OC08 Synthetic audit'];
    $before=(int)$pdo->query('SELECT COUNT(*) FROM complaints')->fetchColumn(); $files=glob($root . '/complaint_evidence/*')?:[];
    $image=imagecreatetruecolor(2,2); ob_start(); imagepng($image); $png=ob_get_clean(); imagedestroy($image);
    $failed=$client->finish($client->open('complaint/create','POST',$input,'',[['name'=>'gallery.png','type'=>'image/png','bytes'=>$png]],true));
    $check($failed['status']===503 && ($failed['json']['audit_fault_reached']??false)===true && (int)$pdo->query('SELECT COUNT(*) FROM complaints')->fetchColumn()===$before,'real multipart reaches the injected audit failure and rolls back the complaint row');
    $check((glob($root . '/complaint_evidence/*')?:[])===$files,'failed persisted upload removes only its newly created evidence file');
    $made=ComplaintWorkflowService::create($pdo,$user,$input,null)['complaint']; $id=(int)$made['id'];
    foreach ([false,true] as $response) {
        $pdo->fail=true; $blocked=false;
        try { ComplaintWorkflowService::update($pdo,$admin,['id'=>$id,'expected_revision'=>$made['revision'],'status'=>'in_progress','response'=>'Synthetic rollback reply'],$response); }
        catch (RuntimeException $e) { $blocked=$e->getMessage()==='Injected audit outage.'; }
        finally { $pdo->fail=false; }
        $stored=$pdo->query('SELECT * FROM complaints WHERE id=' . $id)->fetch(PDO::FETCH_ASSOC);
        $check($blocked && $stored['status']==='pending' && $stored['response']===null && ComplaintWorkflowService::present($pdo,$stored)['revision']===$made['revision'],($response?'response':'status') . ' audit failure restores value, timestamp and revision');
    }
    $first=ComplaintWorkflowService::update($pdo,$admin,['id'=>$id,'expected_revision'=>$made['revision'],'response'=>'First synthetic reply'],true)['complaint'];
    $second=ComplaintWorkflowService::update($pdo,$admin,['id'=>$id,'expected_revision'=>$first['revision'],'response'=>'Second synthetic reply'],true)['complaint'];
    $restored=ComplaintWorkflowService::update($pdo,$admin,['id'=>$id,'expected_revision'=>$second['revision'],'response'=>'First synthetic reply'],true)['complaint'];
    $stale=false; try { ComplaintWorkflowService::update($pdo,$admin,['id'=>$id,'expected_revision'=>$first['revision'],'response'=>'Old editor overwrites'],true); } catch (ComplaintWorkflowException $e) { $stale=$e->httpStatus===409; }
    $check($stale && $restored['revision']!==$first['revision'],'changed and restored responses invalidate the earlier editor revision');
    $map=['pending'=>['pending','in_progress','rejected'],'in_progress'=>['in_progress','resolved'],'resolved'=>['resolved'],'rejected'=>['rejected']];
    foreach (ComplaintWorkflowService::STATUSES as $from) foreach (ComplaintWorkflowService::STATUSES as $to) $check(ComplaintWorkflowService::canTransition($from,$to)===in_array($to,$map[$from],true),'existing complaint policy ' . $from . ' -> ' . $to);
} finally {
    $pdo->fail=false; if ($pdo->inTransaction()) $pdo->rollBack();
    foreach ($users as $user) { $pdo->prepare('DELETE FROM complaints WHERE user_id=:user')->execute(['user'=>$user]); $pdo->prepare('DELETE FROM admin_action_audit_logs WHERE actor_user_id=:user OR target_user_id=:target')->execute(['user'=>$user,'target'=>$user]); $pdo->prepare('DELETE FROM users WHERE id=:user')->execute(['user'=>$user]); }
    $client->cleanup();
}
echo "$checks complaint audit/cleanup/transition checks passed.\n";
