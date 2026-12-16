<?php
declare(strict_types=1);
require_once __DIR__.'/BasicRegistrationCapabilities.php';
require_once __DIR__.'/RegistrationApprovedDocumentParser.php';
require_once __DIR__.'/RegistrationIntakePersistenceData.php';

/** Independent admission contract for OCR + email + manual staff verification.
 * Pure validation only: it cannot enable a route,create an account,send mail,
 * process evidence or replace the current core/enhanced runtime admission.
 * No facial/AWS/provider calibration prerequisite is borrowed from enhanced KYC.
 */
final class BasicRegistrationProductionPolicy
{
 public const SCOPE='basic-ocr-manual-registration';
 public const ARTIFACTS=['basic','notices','profiles','retention','masterlist'];
 public const INSTITUTIONAL=['public_registration','accepted_documents','national_id_capture','tesseract_ocr','masterlist_verification','privacy_consent','evidence_retention','evidence_access','encryption_key_custody','authorized_reviewers','manual_decisions'];
 /** Optional artifact admitted only in the separately approved hybrid mode. */
 public const HYBRID_ARTIFACTS=['automatic_approval'];
 public const HYBRID_INSTITUTIONAL=['automatic_activation','masterlist_automatic_matching','identity_evidence'];
 public const HYBRID_ACCEPTANCE=['hybrid_automatic_approval','hybrid_manual_fallback','hybrid_duplicate_safety','hybrid_strict_name_matching'];
 public static function hybridRequested(array $configuration,array $release):bool
 {return ($configuration['automatic_account_activation_authorized']??null)===true&&($release['automatic_account_activation_authorized']??null)===true;}
 /** @return list<string> */
 public static function artifactKeys(bool $hybrid):array{return $hybrid?[...self::ARTIFACTS,...self::HYBRID_ARTIFACTS]:self::ARTIFACTS;}
 public static function active(array $c):bool
 {return ($c['release_scope']??null)===self::SCOPE&&($c['_official_release']['release_scope']??null)===self::SCOPE;}
 private static function require(bool $ok,string $code):void{if(!$ok)throw new RuntimeException($code);}
 private static function reference(mixed $v):bool{return is_string($v)&&trim($v)!==''&&strlen($v)<=160&&preg_match('//u',$v)===1;}
 private static function digest(mixed $v):bool{return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
 /** Deterministic schema validation does not prove the approver's authority. */
 public static function validate(array $configuration,array $release,array $artifacts,int $now):BasicRegistrationCapabilities
 {
  self::require(($configuration['environment']??null)==='official-release'&&($configuration['release_scope']??null)===self::SCOPE&&($release['release_scope']??null)===self::SCOPE,'BASIC_OFFICIAL_SCOPE_REQUIRED');
  self::require(($configuration['production_enabled']??null)===true&&($configuration['provider_dispatch_enabled']??null)===true&&($configuration['mail_transport']??null)==='smtp','BASIC_OFFICIAL_TRANSPORT_REQUIRED');
  foreach(['public_registration_authorized','real_id_processing_authorized']as $key)self::require(($configuration[$key]??null)===true&&($release[$key]??null)===true,'BASIC_INSTITUTIONAL_ACTIVATION_REQUIRED');
  self::require(($configuration['biometric_processing_authorized']??null)===false&&($release['biometric_processing_authorized']??null)===false,'BASIC_ENHANCED_OR_AUTOMATIC_ACTIVATION_FORBIDDEN');
  // Hybrid automatic activation is a separately approved mode of this scope:
  // both pinned records must agree, and it adds (never replaces) controls.
  $hybrid=self::hybridRequested($configuration,$release);
  self::require($hybrid||(($configuration['automatic_account_activation_authorized']??null)===false&&($release['automatic_account_activation_authorized']??null)===false),'BASIC_ENHANCED_OR_AUTOMATIC_ACTIVATION_FORBIDDEN');
  self::require(!isset($configuration['preserved_admin_statuses'])||$configuration['preserved_admin_statuses']===[]||$configuration['preserved_admin_statuses']===[1=>'unverified'],'BASIC_PRESERVED_STAFF_BINDING_REQUIRED');
  self::require(($release['application_id']??null)==='com.oroconnect.mobile'&&($release['api_origin']??null)==='https://oroconnect.tech'&&($release['signer_sha256']??null)==='f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b','BASIC_EXISTING_APPLICATION_BINDING_REQUIRED');
  self::require(is_int($release['issued_at']??null)&&is_int($release['expires_at']??null)&&$release['issued_at']<=$now&&$release['expires_at']>$now,'BASIC_RELEASE_VALIDITY_REQUIRED');
  foreach(['approved_by','approval_reference','version']as $key)self::require(self::reference($release[$key]??null),'BASIC_RELEASE_APPROVAL_RECORD_REQUIRED');
  foreach(['acceptance_sha256','source_manifest_sha256','database_binding_sha256']as $key)self::require(self::digest($release[$key]??null),'BASIC_RELEASE_BINDING_REQUIRED');
  foreach(self::INSTITUTIONAL as $key){$r=$release['institutional'][$key]??null;self::require(is_array($r)&&($r['approved']??null)===true&&self::reference($r['reference']??null)&&self::digest($r['sha256']??null),'BASIC_INSTITUTIONAL_RECORD_REQUIRED');}
  foreach(['genuine_ocr','genuine_gmail_otp','manual_approval_rejection','masterlist_duplicate_safety','encrypted_evidence','physical_basic_registration','native_database_acceptance','security_review','retention_acceptance','rollback_prepared']as $key)self::require(($release['accepted'][$key]??null)===true,'BASIC_RELEASE_ACCEPTANCE_REQUIRED');
  self::require(($configuration['db_host']??null)==='127.0.0.1'&&($configuration['db_port']??null)===3306&&($configuration['db_name']??null)==='oro_live_v2'&&($configuration['db_user']??null)==='oro_live_svc'&&is_string($configuration['db_password']??null)&&strlen($configuration['db_password'])>=24,'BASIC_EXISTING_DATABASE_REQUIRED');
  $binding=[];foreach(['db_host','db_port','db_name','db_user','private_datadir','private_root']as $key){self::require(is_string($configuration[$key]??null)||is_int($configuration[$key]??null),'BASIC_DATABASE_BINDING_REQUIRED');$binding[$key]=$configuration[$key];}
  self::require(hash_equals($release['database_binding_sha256'],hash('sha256',RegistrationIntakePersistenceData::json($binding))),'BASIC_DATABASE_BINDING_CHANGED');
  self::require(in_array($configuration['backend_sapi']??null,['apache2handler','fpm-fcgi'],true)&&($configuration['backend_port']??null)===443,'BASIC_NATIVE_HTTPS_RUNTIME_REQUIRED');
  $expected=self::artifactKeys($hybrid);
  self::require(array_diff(array_keys($artifacts),$expected)===[]&&array_diff($expected,array_keys($artifacts))===[],'BASIC_EXACT_ARTIFACT_SET_REQUIRED');
  foreach($expected as $key){$a=$artifacts[$key];self::require(is_array($a)&&!array_is_list($a),'BASIC_ARTIFACT_INVALID');foreach(['version','approved_by','approval_reference']as $field)self::require(self::reference($a[$field]??null),'BASIC_ARTIFACT_APPROVAL_REQUIRED');self::require(($release['artifact_sha256'][$key]??null)===hash('sha256',RegistrationIntakePersistenceData::json($a)),'BASIC_ARTIFACT_BINDING_CHANGED');}
  $cap=new BasicRegistrationCapabilities($artifacts['basic'],false,$now);
  if(isset($artifacts['basic']['manual_photo'])){
   require_once __DIR__.'/RegistrationManualPhotoPolicy.php';
   $photoConfig=$configuration;$photoConfig['registration_manual_photo']=$artifacts['basic']['manual_photo'];
   RegistrationManualPhotoPolicy::inspect($photoConfig,$now);
   self::require(($release['manual_photo_processing_authorized']??null)===true,'BASIC_MANUAL_PHOTO_AUTHORITY_REQUIRED');
   foreach(['manual_photo_application_binding','manual_photo_staff_view','manual_photo_retention_recovery']as $key)
    self::require(($release['accepted'][$key]??null)===true,'BASIC_MANUAL_PHOTO_ACCEPTANCE_REQUIRED');
   $retained=$artifacts['retention']['categories']['manual_face_photos']??null;
   self::require(is_array($retained)&&self::reference($retained['trigger']??null)&&is_int($retained['duration_seconds']??null)
     &&$retained['duration_seconds']>0&&self::reference($retained['deletion_authority']??null),'BASIC_MANUAL_PHOTO_RETENTION_REQUIRED');
  }elseif(($configuration['manual_photo_processing_authorized']??false)!==false||($release['manual_photo_processing_authorized']??false)!==false){
   throw new RuntimeException('BASIC_MANUAL_PHOTO_ARTIFACT_REQUIRED');
  }
  self::require($cap->enabled('registration')&&!$cap->enabled('enhanced_facial_comparison'),'BASIC_MANUAL_CAPABILITY_REQUIRED');
  foreach(['upload_ocr','registration_submission']as $purpose){$n=$artifacts['notices']['purposes'][$purpose]??null;self::require(is_array($n)&&self::reference($n['version']??null)&&is_string($n['body']??null)&&trim($n['body'])!==''&&strlen($n['body'])<=16000&&self::digest($n['sha256']??null)&&hash_equals($n['sha256'],hash('sha256',$n['body'])),'BASIC_VERSIONED_CONSENT_REQUIRED');}
  $variants=$artifacts['profiles']['variants']??null;self::require(is_array($variants)&&!array_is_list($variants)&&count($variants)>=1&&count($variants)<=30,'BASIC_APPROVED_DOCUMENT_PROFILES_REQUIRED');$types=[];$parser=new RegistrationApprovedDocumentParser($variants);
  foreach($variants as $id=>$p){self::require(is_string($id)&&preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$id)===1&&!str_starts_with($id,'synthetic-')&&is_array($p)&&$cap->accepts($p['id_type']??'')&&($p['synthetic_only']??null)===false&&($p['layout_approved']??null)===true&&is_array($p['sides']??null)&&in_array($p['sides'],[['front'],['front','back']],true)&&self::digest($p['validation_sha256']??null),'BASIC_APPROVED_DOCUMENT_PROFILE_REQUIRED');foreach($p['sides']as $side)$parser->profile($id,$p['id_type'],$side);$types[]=$p['id_type'];}
  $wanted=$artifacts['basic']['accepted_id_types'];sort($wanted);$actual=$types;sort($actual);self::require($wanted===$actual,'BASIC_DOCUMENT_PROFILE_SELECTION_CHANGED');
  foreach(['drafts','identity_documents','ocr_results','revisions','decisions','consents','audit','backups']as $kind){$r=$artifacts['retention']['categories'][$kind]??null;self::require(is_array($r)&&self::reference($r['trigger']??null)&&is_int($r['duration_seconds']??null)&&$r['duration_seconds']>0&&self::reference($r['deletion_authority']??null),'BASIC_RETENTION_RULE_REQUIRED');}
  self::require(self::reference($artifacts['retention']['key_custody_reference']??null)&&self::reference($artifacts['retention']['private_storage_reference']??null),'BASIC_ENCRYPTION_CUSTODY_REQUIRED');
  $m=$artifacts['masterlist'];self::require(($m['source']??null)==='existing-official-resident-masterlist'&&($m['automatic_record_creation']??null)===false&&($m['manual_unique_match_required']??null)===true&&($m['ambiguous_or_missing_match']??null)==='manual-reconciliation-no-activation'&&self::reference($m['custodian_reference']??null)&&self::reference($m['matching_policy_reference']??null)&&self::reference($m['duplicate_policy_reference']??null),'BASIC_MASTERLIST_AUTHORITY_REQUIRED');
  if($hybrid){
   foreach(self::HYBRID_INSTITUTIONAL as $key){$r=$release['institutional'][$key]??null;self::require(is_array($r)&&($r['approved']??null)===true&&self::reference($r['reference']??null)&&self::digest($r['sha256']??null),'HYBRID_INSTITUTIONAL_RECORD_REQUIRED');}
   foreach(self::HYBRID_ACCEPTANCE as $key)self::require(($release['accepted'][$key]??null)===true,'HYBRID_RELEASE_ACCEPTANCE_REQUIRED');
   self::require(($m['automatic_unique_match_allowed']??null)===true,'HYBRID_MASTERLIST_AUTOMATIC_MATCH_REQUIRED');
   require_once __DIR__.'/HybridRegistrationAutoApproval.php';
   $auto=HybridRegistrationAutoApproval::validateArtifact($artifacts['automatic_approval'],$now);
   self::require(array_diff($auto['accepted_id_types'],$artifacts['basic']['accepted_id_types'])===[],'HYBRID_ID_TYPES_OUTSIDE_BASIC_POLICY');
  }else self::require(($m['automatic_unique_match_allowed']??false)===false,'BASIC_ENHANCED_OR_AUTOMATIC_ACTIVATION_FORBIDDEN');
  return $cap;
 }
 /** Closed basic identity route set. Core non-identity service routes are separate. */
 public static function identityRouteAllowed(string $method,string $route):bool
 {
  if(str_contains($route,'%')||str_contains($route,'?')||str_starts_with($route,'/')||str_ends_with($route,'/'))return false;
  $routes=['GET'=>['register/basic-capabilities','register/intake-policy','register/manual-photo-policy','register/intake/review','registration/status','admin/registration-intake/basic-capabilities','admin/registration-intake/basic-context','admin/registration-intake/basic-evidence','admin/registration-intake/basic-manual-photo','admin/registration-intake/queue','admin/registration-intake/detail','admin/registration-intake/preview'],
   'POST'=>['register/intake','register/intake/evidence','register/intake/manual-photo','register/intake/extract','register/intake/review','register/email-otp/request','register/email-otp/verify','register/intake/submit','register/intake/correction-begin','register/intake/retake','register/intake/resubmit','register/intake/cancel','admin/registration-intake/correction','admin/registration-intake/basic-decision']];
  return in_array($route,$routes[$method]??[],true);
 }
}
