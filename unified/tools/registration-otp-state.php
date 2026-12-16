<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/tests/otp-acceptance/UnifiedOtpDatabase.php';
$db=UnifiedOtpDatabase::connect();$id=$argv[1]??'';
if($id!==''&&!preg_match('/^[a-f0-9]{32}$/D',$id))throw new RuntimeException('OTP_STATE_INTAKE_ID_INVALID');
$r=[];foreach(['users','registration_intakes']as $t)$r[$t]=(int)$db->query('SELECT COUNT(*) FROM '.$t)->fetchColumn();
$r['successful_submissions']=(int)$db->query("SELECT COUNT(*) FROM registration_intake_operations WHERE action='submit' AND status='succeeded'")->fetchColumn();
$r['sealed_revisions']=(int)$db->query('SELECT COUNT(*) FROM registration_intake_revisions WHERE sealed_at IS NOT NULL')->fetchColumn();
if($id!==''){
    $s=$db->prepare('SELECT u.verification_status,r.sealed_at IS NOT NULL AS sealed FROM registration_intakes i JOIN users u ON u.id=i.user_id JOIN registration_intake_revisions r ON r.intake_id=i.id AND r.revision=i.current_revision WHERE i.public_id=?');$s->execute([$id]);$row=$s->fetch(PDO::FETCH_ASSOC);
    $r['owned_intake_found']=$row!==false;$r['owned_account_pending']=$row!==false&&$row['verification_status']==='pending';$r['owned_revision_sealed']=$row!==false&&(int)$row['sealed']===1;
    $s=$db->prepare("SELECT response_schema_json FROM registration_intake_operations WHERE intake_id=(SELECT id FROM registration_intakes WHERE public_id=?) AND action='email_otp' AND status='succeeded' ORDER BY id DESC LIMIT 1");$s->execute([$id]);$op=json_decode($s->fetchColumn()?:'{}',true,8,JSON_THROW_ON_ERROR);
    $s=$db->prepare('SELECT consumed_at IS NOT NULL FROM registration_email_otps WHERE id=?');$s->execute([$op['challenge_id']??0]);$r['owned_otp_consumed']=(int)$s->fetchColumn()===1;
}
echo json_encode($r,JSON_THROW_ON_ERROR),PHP_EOL;
