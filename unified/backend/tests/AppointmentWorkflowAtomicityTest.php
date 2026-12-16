<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Forbidden.'); }
require_once __DIR__ . '/support/FunctionalDatabase.php';
require_once __DIR__ . '/support/EnrichmentFixtures.php';
require_once __DIR__ . '/support/WorkflowFixtureSet.php';
require_once __DIR__ . '/../services/AppointmentWorkflowService.php';
final class Oc09FailurePdo extends PDO {
    public bool $failAudit=false;
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if ($this->failAudit && str_contains($query,'INSERT INTO admin_action_audit_logs')) throw new RuntimeException('Injected appointment audit outage.');
        return parent::prepare($query,$options);
    }
}
oc05FunctionalDatabase(); $config=oroconnect_func_load_config();
$pdo=new Oc09FailurePdo('mysql:host=127.0.0.1;port=3307;dbname=oroconnect_func_test;charset=utf8mb4',$config['db_user'],$config['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$users=[]; $checks=0; $fixtures=new WorkflowFixtureSet($pdo); $testCompleted=false; $testFailure=null;
$check=static function(bool $ok,string $label) use(&$checks): void { if (!$ok) throw new RuntimeException('FAIL: ' . $label); ++$checks; echo 'PASS: ' . $label . PHP_EOL; };
$cursor=new DateTimeImmutable('2084-02-01',new DateTimeZone('Asia/Manila'));
do { $cursor=$cursor->modify('+1 day'); $date=$cursor->format('Y-m-d'); $s=$pdo->prepare('SELECT (SELECT COUNT(*) FROM appointment_settings WHERE date=:a)+(SELECT COUNT(*) FROM appointments WHERE appointment_date=:b)+(SELECT COUNT(*) FROM appointment_announcements WHERE date=:c)'); $s->execute(['a'=>$date,'b'=>$date,'c'=>$date]); } while ((int)$cursor->format('N')===7 || (int)$s->fetchColumn()>0);
$snapshot=static function() use($pdo): array { return array_map(static fn($t)=>(int)$pdo->query('SELECT COUNT(*) FROM ' . $t)->fetchColumn(),['appointments','appointment_settings','appointment_announcements','admin_action_audit_logs']); };
$fails=static function(callable $work) use($pdo): bool { $pdo->failAudit=true; try { $work(); return false; } catch (RuntimeException $e) { return $e->getMessage()==='Injected appointment audit outage.'; } finally { $pdo->failAudit=false; } };
try {
    $admin=oc06User($pdo,'admin'); $user=oc06User($pdo); $users=[$admin,$user];
    $official=$fixtures->official(); $officialId=(int)$official['id'];
    $before=$snapshot();
    $check($fails(static fn()=>AppointmentWorkflowService::book($pdo,$user,$user,['date'=>$date,'reason'=>'OC09 Atomicity','official_id'=>$officialId])) && $snapshot()===$before && !$pdo->inTransaction(),'booking audit failure rolls back the appointment completely');
    $settings=AppointmentWorkflowService::settings($pdo,$date);
    $save=['date'=>$date,'start_working_time'=>'09:00','end_working_time'=>'10:00','expected_revision'=>$settings['revision']];
    $check($fails(static fn()=>AppointmentWorkflowService::saveSettings($pdo,$admin,$save)) && $snapshot()===$before
        && AppointmentWorkflowService::settings($pdo,$date)['revision']===$settings['revision'],'settings audit failure preserves hours and revision');
    $check($fails(static fn()=>AppointmentWorkflowService::announce($pdo,$admin,['date'=>$date,'message'=>'OC09 Atomic closure','type'=>'unavailable']))
        && $snapshot()===$before && !AppointmentWorkflowService::settings($pdo,$date)['is_unavailable'],'announcement audit failure cannot leave a partial closure');
    $one=AppointmentWorkflowService::saveSettings($pdo,$admin,$save)['settings'];
    $restored=AppointmentWorkflowService::saveSettings($pdo,$admin,['date'=>$date,'start_working_time'=>'08:00','end_working_time'=>'17:00','expected_revision'=>$one['revision']])['settings'];
    $blocked=false; try { AppointmentWorkflowService::saveSettings($pdo,$admin,$save); } catch (AppointmentWorkflowException $e) { $blocked=$e->httpStatus===409; }
    $check($blocked && $restored['revision']!==$settings['revision'],'changing and restoring hours still invalidates an old revision');
    $booked=AppointmentWorkflowService::book($pdo,$user,$user,['date'=>$date,'reason'=>'OC09 Atomicity','official_id'=>$officialId]); $id=(int)$booked['appointment']['id']; $before=$snapshot();
    $check((int)$booked['appointment']['official_id']===$officialId
        && $booked['appointment']['official_name_snapshot']===$official['full_name']
        && $booked['appointment']['official_position_snapshot']===$official['position'],'booking retains generated official identity and snapshots');
    $missingReason=false;
    try { AppointmentWorkflowService::status($pdo,$admin,['id'=>$id,'status'=>'rejected','expected_status'=>'pending']); }
    catch (AppointmentWorkflowException $e) { $missingReason=$e->httpStatus===422; }
    $check($missingReason && $snapshot()===$before,'pending rejection requires a reason without persistence');
    $check($fails(static fn()=>AppointmentWorkflowService::status($pdo,$admin,['id'=>$id,'status'=>'rejected','expected_status'=>'pending','rejection_reason'=>'Synthetic audit failure']))
        && $snapshot()===$before && $pdo->query('SELECT status FROM appointments WHERE id='.$id)->fetchColumn()==='pending'
        && $pdo->query('SELECT rejection_reason FROM appointments WHERE id='.$id)->fetchColumn()===null,'rejection audit failure rolls back status and reason together');
    $check($fails(static fn()=>AppointmentWorkflowService::status($pdo,$admin,['id'=>$id,'status'=>'approved','expected_status'=>'pending']))
        && $snapshot()===$before && $pdo->query('SELECT status FROM appointments WHERE id=' . $id)->fetchColumn()==='pending','status audit failure rolls back status and history together');
    $pdo->beginTransaction();
    $check($fails(static fn()=>AppointmentWorkflowService::status($pdo,$admin,['id'=>$id,'status'=>'approved','expected_status'=>'pending']))
        && $pdo->inTransaction() && $pdo->query('SELECT status FROM appointments WHERE id=' . $id)->fetchColumn()==='pending','caller-owned transaction restores failed appointment mutation to its savepoint');
    if (!$pdo->rollBack() || $pdo->inTransaction()) throw new RuntimeException('Appointment savepoint fixture rollback unconfirmed.');
    AppointmentWorkflowService::status($pdo,$admin,['id'=>$id,'status'=>'approved','expected_status'=>'pending']);
    AppointmentWorkflowService::status($pdo,$admin,['id'=>$id,'status'=>'completed','expected_status'=>'approved']);
    $check($pdo->query('SELECT status FROM appointments WHERE id=' . $id)->fetchColumn()==='completed','valid existing lifecycle reaches completed');
    $blocked=false; try { AppointmentWorkflowService::status($pdo,$admin,['id'=>$id,'status'=>'cancelled','expected_status'=>'completed']); } catch (AppointmentWorkflowException $e) { $blocked=$e->httpStatus===422; }
    $check($blocked,'completed appointment remains terminal');
    $available=new ReflectionMethod(AppointmentWorkflowService::class,'available'); $slot=['start'=>'09:00:00','end'=>'09:30:00'];
    $check(!$available->invoke(null,$slot,[],$date,new DateTimeImmutable($date . ' 09:01:00',new DateTimeZone('Asia/Manila'))),'elapsed same-day slot cannot be assigned');
    $check(!$available->invoke(null,$slot,[],$date,new DateTimeImmutable($date . ' 09:00:00',new DateTimeZone('Asia/Manila'))),'slot at the current instant cannot be assigned');
    $check($available->invoke(null,$slot,[],$date,new DateTimeImmutable($date . ' 08:59:59',new DateTimeZone('Asia/Manila'))),'future same-day slot remains available');
    $check(!$available->invoke(null,$slot,[['start_time'=>'08:45:00','end_time'=>'09:15:00']],$date,new DateTimeImmutable($date . ' 08:00:00',new DateTimeZone('Asia/Manila'))),'overlap detection prevents partial-interval double booking');
    // Model a committed request whose preferred date passed while its response was lost.
    $past=new DateTimeImmutable('yesterday',new DateTimeZone('Asia/Manila')); while ((int)$past->format('N')===7) $past=$past->modify('-1 day');
    $past=$past->format('Y-m-d'); $retryKey='oc09-midnight-' . bin2hex(random_bytes(16)); $reason='OC09 Atomicity';
    VerificationService::auditLogStrict($pdo,'appointment_created',$user,$user,['appointment_id'=>$id,'date'=>$date,'requested_date'=>$past,
        'official_id'=>$officialId,'request_key_hash'=>hash('sha256',$retryKey),'payload_hash'=>hash('sha256',json_encode([$user,$past,$reason,$officialId],JSON_THROW_ON_ERROR))]);
    $before=$snapshot(); $again=AppointmentWorkflowService::book($pdo,$user,$user,['date'=>$past,'reason'=>$reason,'official_id'=>$officialId,'request_key'=>$retryKey]);
    $check($again['replayed'] && (int)$again['appointment']['id']===$id && $snapshot()===$before,'committed retry remains recoverable after preferred date passes midnight');
    $rejectUser=oc06User($pdo); $users[]=$rejectUser;
    $reject=AppointmentWorkflowService::book($pdo,$rejectUser,$rejectUser,['date'=>$date,'reason'=>'OC09 Rejection fixture','official_id'=>$officialId]);
    $rejectId=(int)$reject['appointment']['id'];
    AppointmentWorkflowService::status($pdo,$admin,['id'=>$rejectId,'status'=>'rejected','expected_status'=>'pending','rejection_reason'=>'  Synthetic rejection reason  ']);
    $rejected=$pdo->query('SELECT status,rejection_reason FROM appointments WHERE id='.$rejectId)->fetch(PDO::FETCH_ASSOC);
    $check($rejected===['status'=>'rejected','rejection_reason'=>'Synthetic rejection reason'],'rejection persists its trimmed reason');
    $blocked=false; try { AppointmentWorkflowService::status($pdo,$admin,['id'=>$rejectId,'status'=>'approved','expected_status'=>'pending']); }
    catch (AppointmentWorkflowException $e) { $blocked=$e->httpStatus===409; }
    $check($blocked,'stale approval cannot overwrite rejection');
    $blocked=false; try { AppointmentWorkflowService::status($pdo,$admin,['id'=>$rejectId,'status'=>'approved','expected_status'=>'rejected']); }
    catch (AppointmentWorkflowException $e) { $blocked=$e->httpStatus===422; }
    $check($blocked,'rejected appointment remains terminal');
    $expected=['pending'=>['pending','approved','cancelled','rejected'],'approved'=>['approved','completed','cancelled'],'completed'=>['completed'],'cancelled'=>['cancelled'],'rejected'=>['rejected']];
    foreach (AppointmentWorkflowService::STATUSES as $from) foreach (AppointmentWorkflowService::STATUSES as $to)
        $check(AppointmentWorkflowService::canTransition($from,$to)===in_array($to,$expected[$from],true),'existing appointment transition ' . $from . ' -> ' . $to);
    $testCompleted=true;
} catch (Throwable $e) {
    $testFailure=$e; throw $e;
} finally {
    if (!$testCompleted) throw new RuntimeException('Appointment test incomplete; retain fixtures and reconcile using the private run receipt.',0,$testFailure);
    AcceptanceExecutionGate::requireLegacy('database');
    $pdo->failAudit=false; if ($pdo->inTransaction() && !$pdo->rollBack()) throw new RuntimeException('Appointment rollback unconfirmed; retain fixtures.');
    foreach ($users as $id) { $pdo->prepare('DELETE FROM appointments WHERE user_id=:id')->execute(['id'=>$id]); $pdo->prepare('DELETE FROM admin_action_audit_logs WHERE actor_user_id=:id OR target_user_id=:target')->execute(['id'=>$id,'target'=>$id]); $pdo->prepare('DELETE FROM users WHERE id=:id')->execute(['id'=>$id]); }
    $pdo->prepare('DELETE FROM appointment_settings WHERE date=:date')->execute(['date'=>$date]); $pdo->prepare('DELETE FROM appointment_announcements WHERE date=:date')->execute(['date'=>$date]);
    $fixtures->cleanup();
}
echo "$checks appointment atomicity/time/transition checks passed.\n";
