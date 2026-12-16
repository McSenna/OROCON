<?php
declare(strict_types=1);
// Isolated synthetic MariaDB lab only (RunRegistrationIntakeELab.py --hybrid).
// Fictional @fixture.invalid identities and a fake mail transport. The automatic
// decision is the PRODUCTION HybridRegistrationAutoApproval evaluator; only the
// environment boundary/transport is the existing synthetic E gate.
require_once __DIR__.'/RegistrationIntakeEFixture.php';
require_once __DIR__.'/../services/HybridRegistrationAutoApproval.php';
require_once __DIR__.'/../services/BasicRegistrationManualReview.php';
require_once __DIR__.'/../services/LoginThrottleService.php';

final class HGate implements RegistrationIntakeSubmissionAuthorization,RegistrationIntakeAutomaticApproval,RegistrationIntakeManualMode,BasicRegistrationReviewAuthority
{
 public bool $hybrid=true;public array $artifact;public EGate $e;
 public function __construct(){$this->e=new EGate();$this->artifact=['schema'=>HybridRegistrationAutoApproval::SCHEMA,'approved'=>true,'synthetic_only'=>false,'version'=>'SYNTHETIC-LAB-v1',
  'approved_by'=>'SYNTHETIC LAB - NOT INSTITUTIONAL','approval_reference'=>'SYNTHETIC-LAB-ONLY','policy_sha256'=>str_repeat('a',64),'expires_at'=>time()+3600,
  'name_matching'=>'strict-normalized-four-field','fuzzy_matching'=>false,'required_corroboration'=>['birthdate'],'require_verified_email'=>true,
  'allowed_email_domains'=>['fixture.invalid'],'accepted_id_types'=>['national_id','postal_id','drivers_license'],'duplicate_checks'=>['email','masterlist_link','pending_claim','phone_number'],
  'corrected_identity_fields'=>'manual-review','biometric_verification'=>false,'liveness_detection'=>false];}
 public function assertBoundary(PDO $db):void{$this->e->assertBoundary($db);}
 public function authorize(PDO $db,array $scope,array $case,array $revision,string $operation):void{$this->e->authorize($db,$scope,$case,$revision,$operation);}
 public function authorizeContent(string $hash):void{$this->e->authorizeContent($hash);}
 public function notices():array{return $this->e->notices();}
 public function operationKey():string{return $this->e->operationKey();}
 public function rateKey():string{return $this->e->rateKey();}
 public function deliverSyntheticOtp(string $email,#[SensitiveParameter] string $code):bool{return $this->e->deliverSyntheticOtp($email,$code);}
 public function basicManualReviewEnabled(PDO $db):bool{$this->assertBoundary($db);return true;}
 public function automaticApprovalEnabled(PDO $db):bool{$this->assertBoundary($db);return $this->hybrid;}
 public function evaluateAutomaticApproval(PDO $db,array $match,array $details,array $evidence):array
 {$this->assertBoundary($db);return HybridRegistrationAutoApproval::evaluate($db,$this->artifact,$match,$details,$evidence);}
 public function capabilities():BasicRegistrationCapabilities
 {return new BasicRegistrationCapabilities(['schema'=>'oroconnect.basic-registration.v1','mode'=>'ocr-assisted-manual','synthetic_only'=>true,'approved'=>true,'expires_at'=>time()+3600,'version'=>'synthetic-lab',
  'approval_reference'=>'SYNTHETIC-LAB-ONLY','approval_sha256'=>str_repeat('b',64),'capabilities'=>array_fill_keys(BasicRegistrationCapabilities::KEYS,true)+['enhanced_facial_comparison'=>false],'reviewer_ids'=>[2],'accepted_id_types'=>['national_id']],true);}
 public function authorizeReviewer(PDO $db,int $actor):void{$this->assertBoundary($db);$this->capabilities()->assertReviewer($actor);}
 public function verifyEvidence(PDO $db,array $intake,array $revision):void{$this->assertBoundary($db);if($revision['sealed_at']===null)throw new RuntimeException('E_UNSEALED');}
}

$root=RegistrationIntakeEScope::root();$_SERVER['DOCUMENT_ROOT']=$root.'/http';$db=RegistrationIntakeEScope::connect();$codec=RegistrationIntakeDFixture::codec();
$gate=new HGate();$service=new RegistrationIntakeSubmissionService($db,$codec,$gate);$review=new BasicRegistrationManualReview($db,$codec,$gate);
$checks=0;$failures=[];function check(bool $ok,string $name):void{global $checks,$failures;$checks++;if(!$ok)$failures[]=$name;}
function refused(callable $f,string $code,string $name):void{try{$f();check(false,$name);}catch(RegistrationIntakePersistenceException $e){check($e->reason===$code,$name.' ['.$e->reason.']');}}
if((int)$db->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn()!==0)throw new RuntimeException('E_FRESH_DB_REQUIRED');
preg_match_all('/CREATE TABLE IF NOT EXISTS `\w+` \([\s\S]*?\) ENGINE=InnoDB[^;]*;/',file_get_contents(__DIR__.'/../schema.sql'),$tables);if(count($tables[0])<20)throw new RuntimeException('E_SCHEMA_REQUIRED');foreach($tables[0] as $sql)$db->exec($sql);
$db->exec("INSERT INTO users(name,email,phone_number,password,role,verification_status) VALUES('Synthetic prior','prior@fixture.invalid','09000000001','not-a-live-hash','resident','verified'),('Synthetic admin','admin@fixture.invalid','09000000002','not-a-live-hash','admin','verified')");
foreach(RegistrationIntakeA2Migration::statements() as $sql)$db->exec($sql);
$im=imagecreatetruecolor(800,500);imagefill($im,0,0,imagecolorallocate($im,255,255,255));imagestring($im,5,40,40,'SYNTHETIC TEST DATA - NOT AN ID',imagecolorallocate($im,0,0,0));ob_start();imagepng($im);$bytes=ob_get_clean();imagedestroy($im);$hash=hash('sha256',$bytes);file_put_contents($root.'/synthetic-hash.txt',$hash);
$owned=IdentityUploadService::store(['bytes'=>$bytes,'mime'=>'image/png','extension'=>'png','hash'=>$hash],'id_verify');$owned->retain();file_put_contents($root.'/image.json',json_encode(['side'=>'front','storage_reference'=>$owned->reference,'mime'=>'image/png','byte_count'=>strlen($bytes),'content_sha256'=>$hash,'declared_capture_source'=>'gallery'],JSON_THROW_ON_ERROR));

/** Step 1 (ID + OCR autofill + optional resident corrections) and the confirmed review. */
function hybridDraft(PDO $db,HGate $gate,int $n,string $email,string $phone,array $override=[],array $corrections=[]):array{
 $codec=RegistrationIntakeDFixture::codec();$repo=new RegistrationIntakeRepository($db,$codec);$scope=EFixture::scope(1000+$n);$dto=RegistrationIntakeA2Fixture::draft();$dto->upload_consent=RegistrationIntakeDFixture::ack('upload_ocr');
 $id=$repo->transaction(fn()=>$repo->createDraft($scope['session_hash'],$dto))['intake_id'];
 $image=json_decode(file_get_contents(RegistrationIntakeEScope::root().'/image.json'),true,16,JSON_THROW_ON_ERROR);
 $eid=$repo->transaction(fn()=>$repo->attachEvidence($scope,$id,1,$image));$lease=$repo->transaction(fn()=>$repo->reserveExtraction($scope,$id,1,$eid,bin2hex(random_bytes(16))));
 $p=RegistrationIntakeOcrParser::parse(RegistrationIntakeDFixture::text(),'synthetic-national-front','national_id',$eid,'front');$p['processing_ms']=1;
 $repo->transaction(fn()=>$repo->recordExtraction($scope,$id,1,$eid,$lease['operation_id'],$lease['reservation_token'],$p));
 $rs=new RegistrationIntakeReviewService($db,$codec,$gate);$view=$rs->view($scope,$id,1);$a=$view['autofill'];
 $details=(object)($override+(array)$a['suggested_values']+['email'=>$email,'phone_number'=>$phone]);
 $c=new stdClass();foreach($corrections as $field=>$reason)$c->$field=(object)['reason'=>$reason];
 return ['intake_id'=>$id,'scope'=>$scope,'details'=>$details,'corrections'=>$c,'suggested'=>(array)$a['suggested_values'],'autofill'=>$a,'eid'=>$eid,'review'=>null];
}
/** Step 2: Gmail OTP issued and verified for the draft BEFORE any review/consent/photo. */
function hybridOtp(RegistrationIntakeSubmissionService $service,HGate $gate,array $d,string $email):array{
 $gate->e->client=$d['intake_id'].$email;$r=$service->requestOtp($d['scope'],$d['intake_id'],1,bin2hex(random_bytes(16)),[],$email);if(!$r['ok'])throw new RuntimeException('E_REQUIRED_ISSUE_FAILED');
 $binding=['registration_challenge_id'=>$r['registration_challenge_id'],'registration_attempt_id'=>$r['registration_attempt_id']];
 $v=$service->verifyOtp($d['scope'],$d['intake_id'],1,bin2hex(random_bytes(16)),$binding,$gate->e->sent[$email],$email);if(!$v['ok'])throw new RuntimeException('E_REQUIRED_VERIFY_FAILED');
 return $binding;
}
/** Step 3: final review (details, corrections, consent) recorded, then submission. */
function hybridFinal(PDO $db,RegistrationIntakeSubmissionService $service,HGate $gate,array &$d,array $binding,string $password):array{
 $rs=new RegistrationIntakeReviewService($db,RegistrationIntakeDFixture::codec(),$gate);$a=$d['autofill'];
 $saved=$rs->save($d['scope'],(object)['intake_id'=>$d['intake_id'],'revision'=>1,'request_id'=>bin2hex(random_bytes(16)),'evidence_id'=>$d['eid'],'extraction_id'=>$a['extraction_id'],'result_sha256'=>$a['result_sha256'],'previous_review_id'=>$rs->view($d['scope'],$d['intake_id'],1)['previous_review_id'],'details'=>$d['details'],'corrections'=>$d['corrections'],'information_confirmed'=>true,'submission_consent'=>RegistrationIntakeDFixture::ack('registration_submission')]);
 $d['review']=$saved['review_id'];$prepared=$service->prepare($d['scope'],$d['intake_id'],1);
 $request=(object)['schema_version'=>'registration-intake.v1','intake_id'=>$d['intake_id'],'revision'=>1,'request_id'=>bin2hex(random_bytes(16)),'extraction_result_sha256'=>$prepared['extraction_result_sha256'],
  'details'=>$d['details'],'password'=>$password,...$binding,'information_confirmed'=>true,'submission_consent'=>RegistrationIntakeDFixture::ack('registration_submission'),'corrections'=>$d['corrections']];
 return $service->submit($d['scope'],json_encode($request,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function hybridSubmit(RegistrationIntakeSubmissionService $service,HGate $gate,array $d,string $password):array{
 global $db;$binding=hybridOtp($service,$gate,$d,$d['details']->email);return hybridFinal($db,$service,$gate,$d,$binding,$password);
}
function login(PDO $db,string $email,string $password):array{
 $r=LoginThrottleService::authenticate($db,LoginThrottleService::normalizeAccount($email),$password,fn($c,$h)=>password_verify($c,$h));
 if(!$r['ok'])return ['ok'=>false,'status'=>$r['status']];
 // Same rule as AuthController::login: only verified residents receive a session.
 return ['ok'=>$r['user']['role']==='resident'&&$r['user']['verification_status']==='verified','status'=>$r['user']['verification_status']];
}
function intakeRow(PDO $db,string $id):array{$q=$db->prepare('SELECT i.workflow_state,i.user_id,i.verification_log_id,u.verification_status,u.password,u.name FROM registration_intakes i JOIN users u ON u.id=i.user_id WHERE i.public_id=?');$q->execute([$id]);return $q->fetch(PDO::FETCH_ASSOC);}
function audit(PDO $db,string $action,int $target):array{$q=$db->prepare('SELECT metadata_json FROM admin_action_audit_logs WHERE action_type=? AND target_user_id=? ORDER BY id DESC LIMIT 1');$q->execute([$action,$target]);$v=$q->fetchColumn();return $v?json_decode($v,true):[];}
$masterlist=$db->prepare("INSERT INTO residents(first_name,middle_name,last_name,suffix,birthdate,address,record_source,masterlist_status,verification_status) VALUES(?,?,?,?,?,?,'admin_entry','active','pending')");
$ocr=null;

// A. AUTOMATIC: unique, case/space-different official record + OCR-read names + birthdate + verified OTP.
$masterlist->execute(['  ana ',null,'sample','','1990-01-23','Synthetic   street']);$recordA=(int)$db->lastInsertId();
$a=hybridDraft($db,$gate,1,'hybrid-a@fixture.invalid','09170000001');$ocr=$a['suggested'];
check(($ocr['first_name']??null)==='ANA'&&($ocr['last_name']??null)==='SAMPLE'&&($ocr['birthdate']??null)==='1990-01-23','Step 1: Tesseract-format OCR text auto-populated name and birthdate');
$ra=hybridSubmit($service,$gate,$a,'Resident-chosen password A1!');
$ia=intakeRow($db,$a['intake_id']);
check($ra['registration_status']==='verified'&&$ra['workflow_state']==='auto_approved'&&$ra['automatic_activation']===true&&$ra['biometric_status']==='not_required','A: automatically approved');
$q=$db->prepare('SELECT user_id,first_name,last_name,address,verification_status FROM residents WHERE id=?');$q->execute([$recordA]);$rowA=$q->fetch(PDO::FETCH_ASSOC);
check((int)$rowA['user_id']===(int)$ia['user_id']&&$rowA['verification_status']==='verified','A: Masterlist record linked to the new account');
check($rowA['first_name']==='  ana '&&$rowA['last_name']==='sample'&&$rowA['address']==='Synthetic   street','A: original Masterlist spelling/capitalization preserved');
check($ia['name']==='ANA SAMPLE','A: resident-entered spelling preserved on the account');
check(password_verify('Resident-chosen password A1!',$ia['password'])&&str_starts_with($ia['password'],'$2y$12$'),'Step 2: resident password stored only as bcrypt cost-12 hash');
$m=audit($db,'registration_intake_auto_approved',(int)$ia['user_id']);check(($m['policy_reference']??null)==='SYNTHETIC-LAB-ONLY'&&($m['biometric_verification_performed']??null)===false,'A: audit records policy and no biometrics');
$q=$db->prepare('SELECT selfie_path,liveness_passed,face_detected,match_confidence,verification_status FROM face_verification_logs WHERE id=?');$q->execute([$ia['verification_log_id']]);$la=$q->fetch(PDO::FETCH_ASSOC);
check($la['selfie_path']===null&&(int)$la['liveness_passed']===0&&(int)$la['face_detected']===0&&(int)$la['match_confidence']===0&&$la['verification_status']==='auto_approved','A: no simulated biometric values');
check(login($db,'hybrid-a@fixture.invalid','Resident-chosen password A1!')['ok'],'A: resident login with verified Gmail username and own password');
check(!login($db,'hybrid-a@fixture.invalid','wrong password')['ok'],'A: wrong password refused');

// B. DUPLICATE email: a second registration with the same Gmail is refused before any account is created.
$users=(int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
$b=hybridDraft($db,$gate,2,'hybrid-a@fixture.invalid','09170000002');$db->exec("UPDATE registration_email_otps SET created_at=NOW()-INTERVAL 61 SECOND WHERE email='hybrid-a@fixture.invalid'");
refused(fn()=>hybridSubmit($service,$gate,$b,'Another password B2!'),'INTAKE_ACCOUNT_CONFLICT','B: duplicate email account prevented');
check((int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn()===$users,'B: no second account created');

// C. ALREADY LINKED: same name again -> Pending Admin Review, no activation.
$c=hybridDraft($db,$gate,3,'hybrid-c@fixture.invalid','09170000003');$rc=hybridSubmit($service,$gate,$c,'Password C3 chosen!');$ic=intakeRow($db,$c['intake_id']);
check($rc['registration_status']==='pending'&&$rc['workflow_state']==='admin_review'&&!$rc['automatic_activation'],'C: linked Masterlist record routes to Pending Admin Review');
check(in_array('masterlist_record_already_linked',audit($db,'registration_automatic_approval_declined',(int)$ic['user_id'])['reasons']??[],true),'C: declined reason recorded for reviewers');
$l=login($db,'hybrid-c@fixture.invalid','Password C3 chosen!');check(!$l['ok']&&$l['status']==='pending','C: pending resident cannot open a session');

// D. OCR CORRECTION: resident corrects last name to match a record -> manual review; admin approves with audit.
$masterlist->execute(['Ana',null,'Sampler',null,'1990-01-23',null]);$recordD=(int)$db->lastInsertId();
$d=hybridDraft($db,$gate,4,'hybrid-d@fixture.invalid','09170000004',['last_name'=>'Sampler'],['last_name'=>'ocr_reading_error']);
$rd=hybridSubmit($service,$gate,$d,'Password D4 chosen!');$id4=intakeRow($db,$d['intake_id']);
check($rd['workflow_state']==='admin_review'&&$rd['registration_status']==='pending','D: corrected identity field forces manual review');
check(in_array('identity_field_corrected',audit($db,'registration_automatic_approval_declined',(int)$id4['user_id'])['reasons']??[],true),'D: correction reason recorded');
$q=$db->prepare("SELECT r.submitted_details_json FROM registration_intake_revisions r JOIN registration_intakes i ON i.id=r.intake_id WHERE i.public_id=?");$q->execute([$d['intake_id']]);
check(json_decode($q->fetchColumn(),true)['last_name']==='Sampler','D: corrected value sealed for review (original OCR evidence retained separately)');
$ctx=$review->context(2,$d['intake_id']);check($ctx['manual_review_available']&&$ctx['candidate']['id']===$recordD,'D: reviewer sees the candidate record');
refused(fn()=>$review->decide((int)$id4['user_id'],['intake_id'=>$d['intake_id'],'revision'=>1,'request_id'=>bin2hex(random_bytes(16)),'decision'=>'approve','reason'=>'self','resident_id'=>$recordD,'identity_document_reviewed'=>true,'residency_verified'=>true,'masterlist_match_confirmed'=>true]),'BASIC_REVIEW_FORBIDDEN','D: applicant cannot review themselves');
$dd=$review->decide(2,['intake_id'=>$d['intake_id'],'revision'=>1,'request_id'=>bin2hex(random_bytes(16)),'decision'=>'approve','reason'=>'ID reviewed; OCR misread confirmed.','resident_id'=>$recordD,'identity_document_reviewed'=>true,'residency_verified'=>true,'masterlist_match_confirmed'=>true]);
check($dd['registration_status']==='verified'&&$dd['manual_decision']===true,'D: authorized administrator manual approval');
check((audit($db,'basic_registration_manual_decision',(int)$id4['user_id'])['decision']??null)==='approve','D: manual approval audit record');
check(login($db,'hybrid-d@fixture.invalid','Password D4 chosen!')['ok'],'D: manually approved resident can log in');

// E. DUPLICATE MASTERLIST NAMES -> manual review; admin rejects with audit.
$masterlist->execute(['ANA',null,'SAMPLE',null,'1990-01-23',null]);$masterlist->execute(['Ana',null,'Sample',null,'1990-01-23',null]);
$e=hybridDraft($db,$gate,5,'hybrid-e@fixture.invalid','09170000005');$re=hybridSubmit($service,$gate,$e,'Password E5 chosen!');$ie=intakeRow($db,$e['intake_id']);
check($re['workflow_state']==='admin_review','E: multiple Masterlist matches route to manual review');
check(in_array('masterlist_multiple_matches',audit($db,'registration_automatic_approval_declined',(int)$ie['user_id'])['reasons']??[],true),'E: ambiguity reason recorded');
$de=$review->decide(2,['intake_id'=>$e['intake_id'],'revision'=>1,'request_id'=>bin2hex(random_bytes(16)),'decision'=>'reject','reason'=>'Identity could not be confirmed.','resident_id'=>null,'identity_document_reviewed'=>true,'residency_verified'=>false,'masterlist_match_confirmed'=>false]);
check($de['registration_status']==='rejected'&&(audit($db,'basic_registration_manual_decision',(int)$ie['user_id'])['decision']??null)==='reject','E: manual rejection with audit');
check(!login($db,'hybrid-e@fixture.invalid','Password E5 chosen!')['ok'],'E: rejected resident cannot log in');

// F. UNMATCHED resident -> manual review; pending resident profile, no Masterlist link.
$db->exec("UPDATE residents SET masterlist_status='inactive' WHERE record_source='admin_entry'");
$f=hybridDraft($db,$gate,6,'hybrid-f@fixture.invalid','09170000006');$rf=hybridSubmit($service,$gate,$f,'Password F6 chosen!');$if=intakeRow($db,$f['intake_id']);
check($rf['workflow_state']==='admin_review'&&in_array('masterlist_no_match',audit($db,'registration_automatic_approval_declined',(int)$if['user_id'])['reasons']??[],true),'F: unmatched resident routes to manual review');
$q=$db->prepare("SELECT record_source,verification_status FROM residents WHERE user_id=?");$q->execute([$if['user_id']]);$pf=$q->fetch(PDO::FETCH_ASSOC);
check($pf['record_source']==='online_registration'&&$pf['verification_status']==='pending','F: pending unofficial profile only');

// G. DUPLICATE PHONE (policy-enabled) -> manual review even with an eligible record.
$masterlist->execute(['Ana',null,'Sample',null,'1990-01-23',null]);
$g=hybridDraft($db,$gate,7,'hybrid-g@fixture.invalid','09170000001');$rg=hybridSubmit($service,$gate,$g,'Password G7 chosen!');$ig=intakeRow($db,$g['intake_id']);
check($rg['workflow_state']==='admin_review'&&in_array('duplicate_phone_account',audit($db,'registration_automatic_approval_declined',(int)$ig['user_id'])['reasons']??[],true),'G: duplicate phone routes to manual review');

// H. POLICY OFF: identical eligible facts never auto-approve without the approved policy.
$db->exec("UPDATE residents SET masterlist_status='inactive' WHERE record_source='admin_entry'");$masterlist->execute(['Ana',null,'Sample',null,'1990-01-23',null]);
$gate->hybrid=false;$h=hybridDraft($db,$gate,8,'hybrid-h@fixture.invalid','09170000008');$rh=hybridSubmit($service,$gate,$h,'Password H8 chosen!');
check($rh['workflow_state']==='admin_review'&&!$rh['automatic_activation'],'H: without the automatic-activation policy everything is manual');
$gate->hybrid=true;

// I. Masterlist uppercase vs mixed-case entry with surrounding spaces -> AUTO (fresh record).
$db->exec("UPDATE residents SET masterlist_status='inactive' WHERE record_source='admin_entry'");$masterlist->execute(['ANA',null,'  SAMPLE  ',null,'1990-01-23',null]);
$i=hybridDraft($db,$gate,9,'hybrid-i@fixture.invalid','09170000009',['first_name'=>'Ana','last_name'=>' Sample '],[]);
$ri=hybridSubmit($service,$gate,$i,'Password I9 chosen!');
check($ri['workflow_state']==='auto_approved','I: case/space-only differences from OCR need no correction and auto-approve');

// J. OTP SEQUENCE (Step 2 before review/consent/photo) security properties.
$db->exec("UPDATE residents SET masterlist_status='inactive' WHERE record_source='admin_entry'");
$codecJ=RegistrationIntakeDFixture::codec();$repoJ=new RegistrationIntakeRepository($db,$codecJ);$scopeJ=EFixture::scope(2000);$dto=RegistrationIntakeA2Fixture::draft();$dto->upload_consent=RegistrationIntakeDFixture::ack('upload_ocr');
$bare=$repoJ->transaction(fn()=>$repoJ->createDraft($scopeJ['session_hash'],$dto))['intake_id'];
refused(fn()=>$service->requestOtp($scopeJ,$bare,1,bin2hex(random_bytes(16)),[],'hybrid-j0@fixture.invalid'),'INTAKE_EXTRACTION_REQUIRED','J: no Gmail OTP before Step 1 ID extraction');
$j=hybridDraft($db,$gate,10,'hybrid-j@fixture.invalid','09170000010');
refused(fn()=>$service->requestOtp($j['scope'],$j['intake_id'],1,bin2hex(random_bytes(16)),[],'not-an-email'),'INTAKE_OTP_DESTINATION_INVALID','J: invalid Gmail address refused');
$foreignJ=hybridDraft($db,$gate,11,'hybrid-k@fixture.invalid','09170000011');
refused(fn()=>$service->requestOtp($foreignJ['scope'],$j['intake_id'],1,bin2hex(random_bytes(16)),[],'hybrid-j@fixture.invalid'),'INTAKE_NOT_FOUND','J: another draft owner cannot request OTP');
$bj=hybridOtp($service,$gate,$j,'hybrid-j@fixture.invalid');
check((int)$db->query("SELECT verified_at IS NOT NULL FROM registration_email_otps WHERE id=".(int)$bj['registration_challenge_id'])->fetchColumn()===1,'J: Step 2 verification recorded before any review exists');
refused(fn()=>$service->verifyOtp($foreignJ['scope'],$foreignJ['intake_id'],1,bin2hex(random_bytes(16)),$bj,'000000','hybrid-j@fixture.invalid'),'INTAKE_OTP_DRAFT_MISMATCH','J: proof cannot be replayed on another draft');
$j['details']->email='hybrid-j2@fixture.invalid';
refused(fn()=>hybridFinal($db,$service,$gate,$j,$bj,'Password J chosen!'),'INTAKE_OTP_DRAFT_MISMATCH','J: changing the email invalidates the earlier verification');
check((int)$db->query("SELECT COUNT(*) FROM users WHERE email IN ('hybrid-j@fixture.invalid','hybrid-j2@fixture.invalid')")->fetchColumn()===0,'J: no account created with stale proof');
$bj2=hybridOtp($service,$gate,$j,'hybrid-j2@fixture.invalid');
check((int)$db->query("SELECT consumed_at IS NOT NULL FROM registration_email_otps WHERE id=".(int)$bj['registration_challenge_id'])->fetchColumn()===1,'J: previous challenge retired after email change');
refused(fn()=>hybridFinal($db,$service,$gate,$j,$bj,'Password J chosen!'),'INTAKE_OTP_DRAFT_MISMATCH','J: retired old proof cannot be reused');
$db->exec("UPDATE registration_email_otps SET expires_at=NOW()-INTERVAL 1 SECOND,verified_at=NOW()-INTERVAL 20 MINUTE WHERE id=".(int)$bj2['registration_challenge_id']);
$rj=hybridFinal($db,$service,$gate,$j,$bj2,'Password J chosen!');
check($rj['submission_recorded']===true&&$rj['workflow_state']==='admin_review','J: verified proof usable within verified window after code expiry');
check(login($db,'hybrid-j2@fixture.invalid','Password J chosen!')['status']==='pending','J: verified Gmail is the login username');
check((int)$db->query("SELECT consumed_at IS NOT NULL FROM registration_email_otps WHERE id=".(int)$bj2['registration_challenge_id'])->fetchColumn()===1,'J: proof consumed once at submission');
$k=hybridDraft($db,$gate,12,'hybrid-l@fixture.invalid','09170000012');$bk=hybridOtp($service,$gate,$k,'hybrid-l@fixture.invalid');
$db->exec("UPDATE registration_email_otps SET verified_at=NOW()-INTERVAL 31 MINUTE WHERE id=".(int)$bk['registration_challenge_id']);
refused(fn()=>hybridFinal($db,$service,$gate,$k,$bk,'Password L chosen!'),'INTAKE_EMAIL_PROOF_REQUIRED','K: expired verified window requires re-verification');
$m=hybridDraft($db,$gate,13,'hybrid-m@fixture.invalid','09170000013');$gate->e->client=$m['intake_id'];
$im=$service->requestOtp($m['scope'],$m['intake_id'],1,bin2hex(random_bytes(16)),[],'hybrid-m@fixture.invalid');$bm=['registration_challenge_id'=>$im['registration_challenge_id'],'registration_attempt_id'=>$im['registration_attempt_id']];
refused(fn()=>hybridFinal($db,$service,$gate,$m,$bm,'Password M chosen!'),'INTAKE_EMAIL_PROOF_REQUIRED','M: unverified Step 2 cannot submit');
$bad=$m;$bad['details']->email='hybrid-m@fixture.invalid';


echo json_encode(['suite'=>'RegistrationIntakeHybridNativeTest','checks'=>$checks,'failures'=>$failures,'synthetic_only'=>true,'biometric_calls'=>0,'smtp_calls'=>0],JSON_PRETTY_PRINT),"\n";
exit($failures?1:0);
