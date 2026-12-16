"""Prepare inactive, secret-free registration policy drafts; no deployment."""
from pathlib import Path
import hashlib,json,re
B=Path(__file__).resolve().parents[2];R=B/'releases/registration-activation-v16-20261211-r1'
assert not R.exists(),'PRESERVE_EXISTING_ACTIVATION_PACKET'
W=B/'releases/official-coordinated-deployment-20261211-r3';A=B/'releases/android-final-v16-20261211-r2'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert sha(W/'REVIEW-SHA256SUMS.txt')=='14ddbe0eea116e160556722204db127e0be1eab6bd944a44a707ab8bca328c18'
assert sha(A/'REVIEW-SHA256SUMS.txt')=='93a15842ea6bbf247e330f2a42008546aab48d520ae50c5c31e61a306c708b6a'
apk=json.loads((A/'OWNER-PHONE-TEST-DOWNLOAD.json').read_bytes());assert apk['version_code']==16
policy=(B/'backend/services/BasicRegistrationProductionPolicy.php').read_text()
institutional=re.search(r'public const INSTITUTIONAL=\[(.*?)\];',policy,re.S).group(1)
institutional=re.findall(r"'([^']+)'",institutional)
accepted=re.search(r"foreach\(\[(.*?)\]as \$key\)self::require\(\(\$release\['accepted'\]",policy,re.S)
# Use the exact documented release acceptance list; checked against PHP below.
acceptance=['genuine_ocr','genuine_gmail_otp','manual_approval_rejection','masterlist_duplicate_safety','encrypted_evidence','physical_basic_registration','native_database_acceptance','security_review','retention_acceptance','rollback_prepared']
assert all("'"+k+"'"in policy for k in acceptance)
R.mkdir();(R/'drafts').mkdir()
def write(name,value):
 p=R/name
 if isinstance(value,str):p.write_text(value,encoding='utf-8',newline='\n')
 else:p.write_text(json.dumps(value,indent=2,ensure_ascii=False)+'\n',encoding='utf-8',newline='\n')
meta={'version':None,'approved_by':None,'approval_reference':None}
basic=meta|{'schema':'oroconnect.basic-registration.v1','mode':'ocr-assisted-manual','synthetic_only':False,'approved':False,'expires_at':0,'approval_sha256':None,'reviewer_ids':[],
 'accepted_id_types':[],'capabilities':{k:False for k in ['registration','email_otp','masterlist_matching','identity_document_capture','tesseract_ocr','manual_review','enhanced_facial_comparison']},
 'otp_delivery_limits':{k:None for k in ['per_hour','per_utc_day','per_recipient_per_hour','total_per_release']}}
write('drafts/basic.DRAFT.json',basic)
write('drafts/notices.DRAFT.json',meta|{'purposes':{k:{'version':None,'body':None,'sha256':None}for k in ['upload_ocr','registration_submission']}})
write('drafts/profiles.DRAFT.json',meta|{'variants':{}})
write('drafts/retention.DRAFT.json',meta|{'categories':{k:{'trigger':None,'duration_seconds':None,'deletion_authority':None}for k in ['drafts','identity_documents','ocr_results','revisions','decisions','consents','audit','backups']},'key_custody_reference':None,'private_storage_reference':None})
write('drafts/masterlist.DRAFT.json',meta|{'source':'existing-official-resident-masterlist','automatic_record_creation':False,'manual_unique_match_required':True,'ambiguous_or_missing_match':'manual-reconciliation-no-activation','custodian_reference':None,'matching_policy_reference':None,'duplicate_policy_reference':None})
release=meta|{'release_scope':'basic-ocr-manual-registration','application_id':'com.oroconnect.mobile','api_origin':'https://oroconnect.tech',
 'signer_sha256':apk['signer_sha256'],'issued_at':None,'expires_at':None,'acceptance_sha256':None,'source_manifest_sha256':None,'database_binding_sha256':None,
 'public_registration_authorized':False,'real_id_processing_authorized':False,'biometric_processing_authorized':False,'automatic_account_activation_authorized':False,
 'institutional':{k:{'approved':False,'reference':None,'sha256':None}for k in institutional},'accepted':{k:False for k in acceptance},
 'artifact_sha256':{k:None for k in ['basic','notices','profiles','retention','masterlist']}}
write('drafts/release.DRAFT.json',release)
write('PRIVATE-CONFIGURATION-CHANGESET.DRAFT.json',{
 'status':'INACTIVE_DRAFT_NOT_A_LOADABLE_CONFIGURATION','operation':'REVIEW_EXISTING_PRIVATE_CONFIGURATION_PATCH_ONLY',
 'preserve_existing_values':['db_host','db_port','db_name','db_user','db_password','private_datadir','private_root','uploads_root','identity_key_file','identity_key_id','identity_key_sha256','review_key','smtp','notifications','session/cookie/security configuration','existing TextBee private references and ledgers'],
 'intended_after_approval':{'environment':'official-release','release_scope':'basic-ocr-manual-registration','production_enabled':True,'provider_dispatch_enabled':True,'mail_transport':'smtp','public_registration_authorized':True,'real_id_processing_authorized':True,'biometric_processing_authorized':False,'automatic_account_activation_authorized':False,'backend_sapi':'apache2handler','backend_port':443,
  'official_release':{'path':None,'sha256':None},'source_manifest':{'path':None,'sha256':None},'basic_registration_artifacts':{k:{'path':None,'sha256':None}for k in ['basic','notices','profiles','retention','masterlist']},'tesseract_binary':None,'tesseract_binary_sha256':'9f831cab7525c3dab04af41bda35182af7ea1df9dceeaaa2f3bf207ac45c06a5'},
 'provider_dispatch_explanation':'Needed for genuine Gmail OTP only in this plan; no SMS dispatch or worker activation.',
 'sms':{'work':'POSTPONED','activate':False,'send_tests':False,'preserve_keys_device_ledger':True},
 'source_and_config_pins':'Recompute only on the protected server after authorized custody/source/approval review; never copy credentials to this packet.',
 'gate':'NO_APPLY_OPERATOR_INCLUDED_NO_PRODUCTION_AUTHORIZATION'})
write('DECISIONS-TO-COMPLETE.json',{'status':'UNAPPROVED_INSTITUTIONAL_INPUT_REQUIRED','decision':None,'approver':None,'role_and_authority':None,'reference':None,'version':None,'effective_at':None,'expires_at':None,
 'groups':[
 {'owner':'Controller + Masterlist custodian','decisions':['eligible residents/jurisdiction/age/representatives','required fields and current authoritative Masterlist','unique match/duplicate/account linking and ambiguous/no-match/correction/appeal procedure'],'artifact':'masterlist'},
 {'owner':'Controller + identity reviewers','decisions':['accepted ID type/edition/sides/fields','approved OCR profile labels/markers/date format/image quality and validation evidence','camera/gallery ID capture and genuine OCR permission'],'artifact':'profiles'},
 {'owner':'Controller/privacy lead','decisions':['upload/OCR and registration-submission purpose/notices','applicant rights, contact/help route and affirmative confirmation'],'artifact':'notices'},
 {'owner':'Controller/evidence/key custodians','decisions':['retention trigger/duration/deletion authority for each category','encryption/key owner, storage access, backup/recovery and review audit'],'artifact':'retention'},
 {'owner':'Controller + assigned staff reviewers','decisions':['named existing reviewer accounts and least-privilege assignment','manual approve/reject/correct/resubmit/activate rules','OCR/email are supporting evidence; facial comparison optional'],'artifact':'basic'},
 {'owner':'Gmail operator + controller','decisions':['reuse authorized Gmail sender and secret-file custody','OTP limits and durable delivery quotas','Review-step OTP bound to current reviewed details/evidence'],'artifact':'basic + private Gmail configuration'}],
 'institutional_contract_keys':institutional,'no_credentials_or_identity_images_requested':True,
 'release_authorization_separate':True,'textbee':'POSTPONED'})
write('RELEASE-COMPONENTS.json',{'status':'REFERENCE_EXISTING_REVIEWED_COMPONENTS_NO_REBUILD',
 'android':{'directory':A.relative_to(B).as_posix(),'manifest_sha256':sha(A/'REVIEW-SHA256SUMS.txt'),'apk_sha256':apk['sha256'],'version_code':16,'package':apk['package'],'signer_sha256':apk['signer_sha256'],'physical_full_registration':'PENDING'},
 'backend_admin':{'directory':W.relative_to(B).as_posix(),'manifest_sha256':sha(W/'REVIEW-SHA256SUMS.txt'),'payload_sha256':sha(W/'PRODUCTION-PAYLOAD.tar'),'files':666,'deployed':False},
 'production_base':'R11','official_api':'https://oroconnect.tech/api/index.php','database':'oro_live_v2','apk_rebuild_required':False,'new_build_authorized':False,'production_changed':False,
 'schema':'Use bounded registration table/column compatibility checks before cutover. Prior native inventory covered PDF metadata; do not infer a complete registration schema acceptance from it.',
 'pdf_migration':'The coordinated payload has three separately reviewed additive PDF tables. Registration policy approval alone does not authorize PDF DDL or document issuance.'})
write('APACHE-PRIVATE-BINDING.DRAFT.txt','''INACTIVE REVIEW DRAFT - NOT AN APACHE CONFIGURATION TO PASTE
Use the existing Apache2 deployment and HTTPS API; do not install Nginx/FPM.
After reviewed source and actual approval/native acceptance, bind:
OROCONNECT_UNIFIED_CONFIG = protected existing-configuration replacement path
OROCONNECT_UNIFIED_CONFIG_SHA256 = SHA256 of exact approved private config bytes
OROCONNECT_BASIC_REGISTRATION_APPROVAL_SHA256 = exact approved release file SHA256
OROCONNECT_BASIC_REGISTRATION_EXECUTION_ENABLED = 1 ONLY AFTER AUTHORIZATION
OROCONNECT_BASIC_VHOST = SHA256("oroconnect-basic-registration:" + approval file
  SHA256 + ":oro_live_v2")
The marker is a trusted Apache server variable, never a client HTTP header.
Keep current HTTPS, origin, sessions/cookies, security, uploads and API rewrite.
Protect configuration/artifacts outside DocumentRoot. Observed current config
custody is Apache uid/gid33 mode0400 under root-owned0750 parents. Preserve valid
custody rather than changing owners simply to fit an incorrect root-only check.
Do not set local/staging/acceptance environment flags on the public vhost.
Never turn a production missing approval into synthetic/fake-mail fallback.
TextBee and any SMS unit/timer remain unchanged and inactive in this release plan.
''')
write('NATIVE-ACCEPTANCE-AND-CUTOVER.txt','''OROCONNECT V16 BASIC REGISTRATION - ORDERED RELEASE GATES
This packet does not activate a route, deploy source, alter data or authorize ID
processing. No native/physical acceptance receipt is claimed by preparing it.

1. Complete DECISIONS-TO-COMPLETE.json and the controller decision handoff. Existing
   authorized official can supply approved source locations instead of rewriting
   a policy. An authorized technical project owner alone cannot invent them.
2. Prepare final private artifacts/config on the protected server; preserve DB,
   session, uploads, encryption keys, Gmail and administrator identity. Recompute
   exact pins only after final content/approval. Draft null/false values must
   remain rejected. Never set accepted.physical_basic_registration true merely
   to permit a first test. The current policy requires that receipt before public
   basic admission. An approved native acceptance execution path and actual
   receipts must be agreed before final admission; this is an engineering gate,
   not another institutional policy to sign blindly or a reason to rebuild v16.
3. Review native schema/source/SAPI/Tesseract/storage/Gmail bindings. Reuse passed
   local checks. Stage only after privileged staging authorization, outside the
   live routes; keep R11 active. Use the exact reviewed666-file payload.
4. Obtain the exact consolidated production/staging/test authorization, current
   encrypted backup and isolated restore receipts, writer closure and rollback
   plan. No DDL, public route or notification worker changes are authorized here.
5. Perform approved closed native acceptance with designated test accounts/data;
   keep genuine and fictional records separated as specified by that approval.
   Do not seed fictional residents into oro_live_v2 or upload unapproved real IDs.
   If the existing admission cannot support the agreed acceptance scope, stop for
   a narrowly reviewed operator/admission change, never falsify a receipt or
   silently install a permanent parallel backend.
6. V16 physical checks: Account fields -> admitted camera/gallery ID capture,
   cancel/retake/preview -> genuine Tesseract -> correction reasons/provenance ->
   optional Face/manual path -> Review confirmation -> genuine Gmail OTP -> one
   pending submission -> encrypted storage/admin visibility -> manual reviewer
   decision -> Masterlist/account activation -> fresh login/session persistence.
   Check wrong/expired/reused OTP, duplicate applicant, unassigned staff, no-match,
   rejected/pending denial, correction/resubmission and revocation/ownership.
   Enter OTP privately; no identity evidence/secrets in reports or screenshots.
7. Open public registration only after all actual production acceptance/approval
   gates pass. Preserve automatic identity activation disabled. Keep facial
   optional; no validated anti-spoofing claim. Keep SMS postponed. Preserve Gmail
   authentication and in-app notifications independently.
8. Official APK download replacement is a separate publication action after the
   required physical acceptance and explicit consolidated release authorization.

Rollback: restore R11 source/routing and previous reviewed private configuration;
retain new accounts/records/evidence/keys/audit and delivery reservations. Never
DROP new tables or restore an old database over subsequent legitimate writes.
Follow docs/OFFICIAL-COORDINATED-CUTOVER-RUNBOOK-20261211.txt for full procedure.
''')
write('README.txt','''OROCONNECT - REGISTRATION ACTIVATION PACKET - V16 - 2026-12-11
REVIEW ONLY. NO DEPLOYMENT, INSTITUTIONAL APPROVAL OR ENABLEMENT INCLUDED.
Use existing website/API/database/admin accounts/package/signer and signed v16.
Original four-step layout exists in v16; OTP is in Review, Face is optional,
manual staff approval remains mandatory, TextBee is postponed.

WHAT THE OWNER MUST PROVIDE
Return a completed DECISIONS-TO-COMPLETE.json or the actual approved document
locations/references, with the authorized approver's role and validity dates.
No password, key, OTP, National ID image or resident export belongs in this packet.
REGISTRATION-V16-ACTIVATION-DECISION-20261211.txt is the human decision handoff.

WHAT IS PREPARED
Five inactive policy artifact drafts and an inactive release-record draft;
an explicit private-config CHANGESET (not a replacement credentials file);
the exact reviewed backend/admin and signed APK references; trusted Apache
binding requirements and native acceptance/cutover/rollback sequence.
Existing accepted tests are reused. Only this packet's missing-approval/disabled
behavior is checked anew; no broad test rerun or build is needed.

DO NOT LOAD DRAFTS
Null approval references, empty reviewer/profile lists, expired capability policy
and false activation/acceptance fields are intentional. They must fail the real
validator. Filling them requires actual approval/content/receipts, not arbitrary
values or copied fictional policy. Existing secrets stay solely in protected
server configuration. No apply script or worker activation is included.
''')
write('REGISTRATION-V16-ACTIVATION-DECISION-20261211.txt',(B/'docs/REGISTRATION-V16-ACTIVATION-DECISION-20261211.txt').read_text())
rows=[]
for p in sorted(R.rglob('*')):
 if p.is_file():rows.append(sha(p)+'  '+p.relative_to(R).as_posix()+'\n')
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(rows),encoding='utf-8',newline='\n')
print(json.dumps({'status':'INACTIVE_REGISTRATION_ACTIVATION_PACKET_PREPARED','directory':R.relative_to(B).as_posix(),'files':len(rows),'manifest_sha256':sha(R/'REVIEW-SHA256SUMS.txt'),'real_policy_approval':False,'production_changed':False,'new_builds':0,'sms_sent':0}))
