<?php
declare(strict_types=1);
// Synthetic, in-memory only. No production configuration, database or network.
require_once __DIR__.'/../services/HybridRegistrationAutoApproval.php';
$checks=0;$failures=[];
function check(bool $ok,string $name):void{global $checks,$failures;$checks++;if(!$ok)$failures[]=$name;}
$intl=class_exists('Normalizer');

// ---- 1. Case-insensitive, whitespace- and Unicode-aware strict names ----
$base=['first_name'=>'Juan','middle_name'=>'Santos','last_name'=>'Dela Cruz','suffix'=>'Jr.'];
$same=fn(array $a,array $b)=>ResidentMatchingService::strictIdentityNames($a)!==null&&ResidentMatchingService::strictIdentityNames($a)===ResidentMatchingService::strictIdentityNames($b);
check($same($base,['first_name'=>'JUAN','middle_name'=>'SANTOS','last_name'=>'DELA CRUZ','suffix'=>'JR.']),'uppercase equals');
check($same($base,['first_name'=>'juan','middle_name'=>'santos','last_name'=>'dela cruz','suffix'=>'jr']),'lowercase equals');
check($same($base,['first_name'=>'jUaN','middle_name'=>'SaNtOs','last_name'=>'dElA cRuZ','suffix'=>'Jr']),'mixed case equals');
check($same($base,['first_name'=>"  Juan ",'middle_name'=>"Santos\t",'last_name'=>"Dela    Cruz",'suffix'=>' Jr. ']),'leading/trailing/repeated whitespace equals');
if($intl)check($same($base,['first_name'=>'Juan','middle_name'=>'Santos','last_name'=>"Dela\u{00A0}Cruz",'suffix'=>'Jr.']),'Unicode no-break space equals');
check($same($base,['first_name'=>'Juan','middle_name'=>'Santos','last_name'=>'Dela-Cruz','suffix'=>'Jr.']),'hyphen formatting equals');
check(!$same($base,['first_name'=>'Juan','middle_name'=>'Santos','last_name'=>'DelaCruz','suffix'=>'Jr.']),'joined surname is a spelling difference');
// Suffixes
check($same($base,['first_name'=>'Juan','middle_name'=>'Santos','last_name'=>'Dela Cruz','suffix'=>'JUNIOR']),'Jr. equals Junior');
check(!$same($base,['first_name'=>'Juan','middle_name'=>'Santos','last_name'=>'Dela Cruz','suffix'=>'Sr.']),'Jr. differs from Sr.');
check(!$same($base,['first_name'=>'Juan','middle_name'=>'Santos','last_name'=>'Dela Cruz','suffix'=>null]),'missing suffix differs');
check($same(['first_name'=>'Pedro','last_name'=>'Reyes','suffix'=>'III'],['first_name'=>'PEDRO','last_name'=>'REYES','suffix'=>'iii']),'III suffix case-insensitive');
check(!$same(['first_name'=>'Pedro','last_name'=>'Reyes','suffix'=>'III'],['first_name'=>'Pedro','last_name'=>'Reyes','suffix'=>'II']),'III differs from II');
// Middle names are compared in full: never reduced to an initial.
check(!$same($base,['first_name'=>'Juan','middle_name'=>'Sison','last_name'=>'Dela Cruz','suffix'=>'Jr.']),'different middle name with same initial differs');
check(!$same($base,['first_name'=>'Juan','middle_name'=>'S.','last_name'=>'Dela Cruz','suffix'=>'Jr.']),'middle initial is uncertain, not equal');
check(!$same(['first_name'=>'Maria','last_name'=>'Lopez'],['first_name'=>'Maria','middle_name'=>'Reyes','last_name'=>'Lopez']),'blank middle name is not a wildcard');
check(ResidentMatchingService::strictIdentityNames(['first_name'=>'  ','last_name'=>'Cruz'])===null,'blank first name refused');
// Filipino names
if($intl){
 check($same(['first_name'=>'Niño','last_name'=>'Peña'],['first_name'=>'NIÑO','last_name'=>'PEÑA']),'Ñ uppercase/lowercase equal');
 check($same(['first_name'=>"Nin\u{0303}o",'last_name'=>"Pen\u{0303}a"],['first_name'=>'Niño','last_name'=>'Peña']),'decomposed and composed Ñ equal');
 check(!$same(['first_name'=>'Niño','last_name'=>'Peña'],['first_name'=>'Nino','last_name'=>'Pena']),'Ñ versus N is a spelling difference (no accent folding)');
 check($same(['first_name'=>'Ｍａｒｉａ','last_name'=>'Santos'],['first_name'=>'Maria','last_name'=>'Santos']),'full-width compatibility form equals');
}else{
 check(ResidentMatchingService::strictIdentityNames(['first_name'=>'Niño','last_name'=>'Peña'])===null,'without intl, non-ASCII names are uncertain (manual review)');
}
check($same(['first_name'=>'Ma. Luisa','last_name'=>'Sto. Domingo'],['first_name'=>'MA LUISA','last_name'=>'STO DOMINGO']),'Ma./Sto. abbreviations: period is formatting');
check(!$same(['first_name'=>'Ma. Luisa','last_name'=>'Santos'],['first_name'=>'Maria Luisa','last_name'=>'Santos']),'Ma. is not expanded to Maria (no guessing)');
check($same(['first_name'=>'Jose Rizal','last_name'=>'De Los Santos'],['first_name'=>'JOSE  RIZAL','last_name'=>'de los santos']),'multi-word Filipino names');

// ---- 2. Classifier (routing) on duplicate and unmatched records ----
$official=fn(int $id,array $n,array $x=[])=>$x+$n+['id'=>$id,'user_id'=>null,'middle_name'=>null,'suffix'=>null,'birthdate'=>'1990-01-23','house_no'=>null,'address'=>'Purok 2 Oro Site','purok'=>null,'record_source'=>'admin_entry','masterlist_status'=>'active'];
$ana=['first_name'=>'Ana','last_name'=>'Sample'];
$r=ResidentMatchingService::classifyCandidates(['first_name'=>'ANA','last_name'=>'sample'],[$official(1,$ana)]);
check($r['classification']===ResidentMatchingService::POSSIBLE_MATCH&&$r['candidate_count']===1,'case-insensitive unique match');
$r=ResidentMatchingService::classifyCandidates(['first_name'=>'Ana','last_name'=>'Sample'],[$official(1,$ana),$official(2,['first_name'=>'ANA','last_name'=>'SAMPLE'])]);
check($r['classification']===ResidentMatchingService::AMBIGUOUS_MATCH&&$r['candidate_count']===2,'duplicate Masterlist names are ambiguous');
$r=ResidentMatchingService::classifyCandidates(['first_name'=>'Unlisted','last_name'=>'Resident'],[$official(1,$ana)]);
check($r['classification']===ResidentMatchingService::NO_MATCH,'unmatched resident');
check($ana===['first_name'=>'Ana','last_name'=>'Sample'],'classification never changes stored spelling');

// ---- 3. Hybrid decision against an isolated synthetic SQLite database ----
$artifact=['schema'=>HybridRegistrationAutoApproval::SCHEMA,'approved'=>true,'synthetic_only'=>false,'version'=>'SYNTHETIC-TEST-v1','approved_by'=>'synthetic-test',
 'approval_reference'=>'SYNTHETIC-TEST-REF','policy_sha256'=>str_repeat('a',64),'expires_at'=>time()+3600,'name_matching'=>'strict-normalized-four-field','fuzzy_matching'=>false,
 'required_corroboration'=>['birthdate'],'require_verified_email'=>true,'allowed_email_domains'=>['gmail.com'],'accepted_id_types'=>['national_id','postal_id','drivers_license'],
 'duplicate_checks'=>['email','masterlist_link','pending_claim'],'corrected_identity_fields'=>'manual-review','biometric_verification'=>false,'liveness_detection'=>false];
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,email TEXT,phone_number TEXT)');
$db->exec('CREATE TABLE residents(id INTEGER PRIMARY KEY,user_id INTEGER NULL,first_name TEXT,middle_name TEXT,last_name TEXT,suffix TEXT,birthdate TEXT,house_no TEXT,address TEXT,purok TEXT,record_source TEXT,masterlist_status TEXT)');
$db->exec('CREATE TABLE face_verification_logs(id INTEGER PRIMARY KEY,matched_resident_id INTEGER,verification_status TEXT)');
$reset=function(array $rows)use($db):void{
 foreach(['users','residents','face_verification_logs']as $t)$db->exec("DELETE FROM $t");
 $db->exec("INSERT INTO users(id,email,phone_number) VALUES(1,'existing@gmail.com','09170000001'),(50,'applicant@gmail.com','09170000050')");
 $db->exec("INSERT INTO face_verification_logs(id,matched_resident_id,verification_status) VALUES(500,NULL,'pending')");
 $q=$db->prepare('INSERT INTO residents(id,user_id,first_name,middle_name,last_name,suffix,birthdate,house_no,address,purok,record_source,masterlist_status) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
 foreach($rows as $r)$q->execute([$r['id'],$r['user_id'],$r['first_name'],$r['middle_name'],$r['last_name'],$r['suffix'],$r['birthdate'],$r['house_no'],$r['address'],$r['purok'],$r['record_source'],$r['masterlist_status']]);
};
$obs=fn(array $v)=>array_map(fn($x)=>['quality'=>$x===null?'not_found':'observed','value'=>$x],$v+['middle_name'=>null,'suffix'=>null,'address'=>null,'id_number'=>null,'gender'=>null]);
$details=['first_name'=>'ANA','middle_name'=>null,'last_name'=>'SAMPLE','suffix'=>null,'birthdate'=>'1990-01-23','email'=>'applicant@gmail.com','phone_number'=>'09170000050','address'=>null,'house_no'=>null,'purok'=>null];
$evidence=fn(array $x=[])=>$x+['user_id'=>50,'verification_log_id'=>500,'government_id_type'=>'national_id','government_id_path'=>'uploads/id_verify/synthetic.enc','email_ownership_verified'=>true,
 'observations'=>$obs(['first_name'=>'ANA','last_name'=>'SAMPLE','birthdate'=>'1990-01-23']),'corrections'=>[],'review_reason_codes'=>[]];
$decide=function(array $rows,array $d,array $e,array $a=[])use($db,$artifact,$reset):array{
 $reset($rows);$db->beginTransaction();
 try{$match=ResidentMatchingService::classifyCandidates($d,$db->query('SELECT * FROM residents')->fetchAll(PDO::FETCH_ASSOC));return HybridRegistrationAutoApproval::evaluate($db,$a+$artifact,$match,$d,$e);}
 finally{$db->rollBack();}
};
$has=fn(array $r,string $reason)=>!$r['eligible']&&in_array($reason,$r['reasons'],true);
$mixed=$official(10,['first_name'=>'  Ana ','last_name'=>'sAmPlE']);
$r=$decide([$mixed],$details,$evidence());check($r['eligible']&&$r['resident_id']===10&&$r['policy_reference']==='SYNTHETIC-TEST-REF','AUTO: unique case/space-different official record, OCR-read names, birthdate, verified Gmail');
check($db->query('SELECT COUNT(*) FROM residents WHERE user_id IS NOT NULL')->fetchColumn()==0,'evaluator never writes');
$r=$decide([$official(10,$ana)],['first_name'=>'ana','last_name'=>'sample']+$details,$evidence(['observations'=>$obs(['first_name'=>'ana','last_name'=>'sample','birthdate'=>'1990-01-23'])]));
check($r['eligible'],'AUTO: lowercase OCR and lowercase entry');
$r=$decide([$official(10,$ana),$official(11,['first_name'=>'ANA','last_name'=>'SAMPLE'])],$details,$evidence());check($has($r,'masterlist_multiple_matches'),'MANUAL: duplicate Masterlist names');
$r=$decide([$official(10,['first_name'=>'Other','last_name'=>'Person'])],$details,$evidence());check($has($r,'masterlist_no_match'),'MANUAL: unmatched resident');
$r=$decide([$official(10,$ana,['user_id'=>1])],$details,$evidence());check($has($r,'masterlist_record_already_linked'),'MANUAL: Masterlist record already linked');
$r=$decide([$official(10,$ana,['masterlist_status'=>'inactive'])],$details,$evidence());check($has($r,'masterlist_no_match'),'MANUAL: inactive record is not eligible');
$r=$decide([$official(10,$ana,['middle_name'=>'Reyes'])],$details,$evidence());check(!$r['eligible'],'MANUAL: Masterlist middle name missing from submission');
$r=$decide([$official(10,$ana,['birthdate'=>null])],$details,$evidence());check($has($r,'missing_required_birthdate'),'MANUAL: Masterlist lacks required birthdate');
$r=$decide([$official(10,$ana,['birthdate'=>'1991-01-23'])],$details,$evidence());check($has($r,'birthdate_conflict'),'MANUAL: conflicting birthdate');
$r=$decide([$official(10,$ana)],['address'=>'Elsewhere 9']+$details,$evidence());check($has($r,'address_conflict'),'MANUAL: conflicting address');
$r=$decide([$official(10,$ana)],$details,$evidence(['corrections'=>['last_name'=>['reason'=>'ocr_reading_error']]]));check($has($r,'identity_field_corrected'),'MANUAL: OCR name correction is allowed but reviewed');
$r=$decide([$official(10,$ana)],$details,$evidence(['corrections'=>['purok'=>['reason'=>'information_changed']]]));check($r['eligible'],'AUTO: non-identity correction (purok) does not block');
$r=$decide([$official(10,$ana)],$details,$evidence(['observations'=>$obs(['first_name'=>'ANA','last_name'=>'SAMPLE','birthdate'=>null])]));check($has($r,'identity_field_not_read_from_id'),'MANUAL: birthdate not read from ID');
$r=$decide([$official(10,$ana)],$details,$evidence(['observations'=>$obs(['first_name'=>'ANNA','last_name'=>'SAMPLE','birthdate'=>'1990-01-23'])]));check($has($r,'identity_field_differs_from_id'),'MANUAL: typed name differs from ID text');
$r=$decide([$official(10,$ana)],$details,$evidence(['review_reason_codes'=>['unreadable_id']]));check($has($r,'id_not_fully_readable'),'MANUAL: unreadable ID');
$r=$decide([$official(10,$ana)],$details,$evidence(['email_ownership_verified'=>false]));check($has($r,'email_ownership_unverified'),'MANUAL: Gmail OTP not verified');
$r=$decide([$official(10,$ana)],['email'=>'applicant@example.com']+$details,$evidence());check($has($r,'email_domain_not_approved'),'MANUAL: non-approved email domain');
$r=$decide([$official(10,$ana)],['email'=>'EXISTING@gmail.com']+$details,$evidence());check($has($r,'duplicate_email_account'),'MANUAL: duplicate email (case-insensitive)');
$reset([$official(10,$ana)]);
$r=$decide([$official(10,$ana)],['phone_number'=>'0917-000-0001']+$details,$evidence(),['duplicate_checks'=>['email','masterlist_link','pending_claim','phone_number']]);check($has($r,'duplicate_phone_account'),'MANUAL: duplicate phone when policy enables it');
$db->exec("INSERT INTO face_verification_logs(id,matched_resident_id,verification_status) VALUES(499,10,'pending')");
$rows=[$official(10,$ana)];$reset($rows);$db->exec("INSERT INTO face_verification_logs(id,matched_resident_id,verification_status) VALUES(499,10,'pending')");$db->beginTransaction();
$match=ResidentMatchingService::classifyCandidates($details,$db->query('SELECT * FROM residents')->fetchAll(PDO::FETCH_ASSOC));$r=HybridRegistrationAutoApproval::evaluate($db,$artifact,$match,$details,$evidence());$db->rollBack();
check($has($r,'competing_claim_for_masterlist_record'),'MANUAL: another pending claim for the same Masterlist record');
$r=$decide([$official(10,$ana)],$details,$evidence(['government_id_type'=>'passport']));check($has($r,'id_type_not_approved'),'MANUAL: unsupported ID type');
$r=$decide([$official(10,$ana)],$details,$evidence(['observations'=>null]));check($has($r,'ocr_evidence_unavailable'),'MANUAL: OCR provenance missing');
$r=$decide([$official(10,$ana)],$details,$evidence(),['expires_at'=>time()-1]);check($has($r,'automatic_policy_invalid'),'MANUAL: expired automatic-activation policy');
$r=$decide([$official(10,$ana)],$details,$evidence(),['fuzzy_matching'=>true]);check($has($r,'automatic_policy_invalid'),'policy cannot enable fuzzy matching');
$r=$decide([$official(10,$ana)],$details,$evidence(),['biometric_verification'=>true]);check($has($r,'automatic_policy_invalid'),'policy cannot enable biometrics');
$r=$decide([$official(10,$ana)],$details,$evidence(),['required_corroboration'=>['address']]);check($has($r,'automatic_policy_invalid'),'birthdate corroboration is mandatory');

// ---- 4. Policy artifact validator ----
foreach(['approved'=>false,'synthetic_only'=>true,'liveness_detection'=>true,'corrected_identity_fields'=>'automatic','duplicate_checks'=>['email'],'allowed_email_domains'=>['GMAIL..com'],'name_matching'=>'fuzzy'] as $k=>$v){
 try{HybridRegistrationAutoApproval::validateArtifact([$k=>$v]+$artifact,time());check(false,'artifact refuses '.$k);}catch(RuntimeException){check(true,'artifact refuses '.$k);}
}
try{$x=$artifact;$x['extra']=true;HybridRegistrationAutoApproval::validateArtifact($x,time());check(false,'artifact refuses unknown field');}catch(RuntimeException){check(true,'artifact refuses unknown field');}

echo json_encode(['suite'=>'HybridRegistrationMatchingTest','intl'=>$intl,'checks'=>$checks,'failures'=>$failures],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),"\n";
exit($failures?1:0);
