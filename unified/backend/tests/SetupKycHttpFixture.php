<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
set_exception_handler(static function(Throwable $e):void{echo json_encode(['safe_error'=>get_class($e),'sqlstate'=>$e instanceof PDOException?($e->errorInfo[0]??null):null,'driver_code'=>$e instanceof PDOException?($e->errorInfo[1]??null):null,'source_line'=>$e->getLine()]).PHP_EOL;exit(1);});
require_once __DIR__.'/support/KycHttpFixture.php';
$c=kycFixtureConfig();$db=kycFixtureDb($c);$image=imagecreatetruecolor(800,500);imagefill($image,0,0,imagecolorallocate($image,240,240,240));imagestring($image,5,80,80,'SYNTHETIC FICTIONAL CANVAS - NO REAL ID OR FACE',imagecolorallocate($image,0,0,0));
ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);file_put_contents($c['fixture'].'/synthetic-reference.png',$bytes);$hash=hash('sha256',$bytes);$accounts=[];
for($id=5;$id<=10;$id++){
    $password=bin2hex(random_bytes(20));$email='kyc-'.$id.'@fixture.invalid';$accounts[$id]=['email'=>$email,'password'=>$password];
    $q=$db->prepare("INSERT INTO users(id,name,email,phone_number,password,role,verification_status) VALUES(?,?,?,'09000000000',?,'resident','pending')");$q->execute([$id,'Synthetic KYC '.$id,$email,password_hash($password,PASSWORD_DEFAULT)]);
    $q=$db->prepare("INSERT INTO face_verification_logs(user_id,verification_status) VALUES(?,'pending')");$q->execute([$id]);$log=(int)$db->lastInsertId();$public=str_pad(dechex($id),32,'0',STR_PAD_LEFT);$ev=str_pad(dechex($id+100),32,'0',STR_PAD_LEFT);$now='2026-11-30 00:00:00.000000';
    $q=$db->prepare("INSERT INTO registration_intakes(public_id,user_id,verification_log_id,workflow_state,current_revision,created_at,updated_at,initial_draft_expires_at,field_policy_version,profile_policy_version,create_request_key_hash,create_payload_hash) VALUES(?,?,?,'awaiting_biometrics',1,?,?,?,'synthetic-field','synthetic-profile',UNHEX(?),UNHEX(?))");$q->execute([$public,$id,$log,$now,$now,$now,hash('sha256','request'.$id),hash('sha256','payload'.$id)]);$case=(int)$db->lastInsertId();
    $q=$db->prepare("INSERT INTO registration_intake_revisions(intake_id,revision,profile_id,id_type,draft_expires_at,created_at,upload_consent_json,parser_version,field_policy_version) VALUES(?,1,'synthetic-national-front','national_id',?,?,'{}','synthetic-parser','synthetic-field')");$q->execute([$case,$now,$now]);$rev=(int)$db->lastInsertId();
    $q=$db->prepare("INSERT INTO registration_intake_evidence(public_id,revision_id,side,storage_reference,mime,byte_count,content_sha256,declared_capture_source,created_at) VALUES(?,?,'front',?,'image/png',?,UNHEX(?),'gallery',?)");$q->execute([$ev,$rev,'uploads/id_verify/'.hash('sha256','file'.$id).'.png',strlen($bytes),$hash,$now]);
    file_put_contents($c['fixture'].'/synthetic-evidence-'.$id.'.png',$id===9?$bytes.'TAMPERED-SYNTHETIC':$bytes);
}
file_put_contents($c['fixture'].'/synthetic-accounts.json',json_encode($accounts,JSON_THROW_ON_ERROR));
echo json_encode(['synthetic_accounts_seeded'=>6,'registration_workflow_executed'=>false,'real_personal_data'=>false]).PHP_EOL;
