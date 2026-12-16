"""Update living release status without changing historical acceptance or seals."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[2];D=B/'docs';V=D/'verification'
read=lambda p:json.loads(p.read_bytes())
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
sealed=read(V/'COORDINATED-CANDIDATES-SEALED-20261211-r2.json')
integrity=read(V/'SEALED-COORDINATED-CANDIDATES-INTEGRITY-20261211-r2.json')
assert integrity['status']=='PASS'and integrity['child_processes']==0
local=read(V/'local-registration-policy-after-bootstrap-fix-20261211.json');assert local['status']=='PASS'
report_path='docs/COORDINATED-RELEASE-READINESS-20261211-r2.txt'
json_path='docs/verification/coordinated-release-readiness-current-20261211.json'
android=sealed['android_review'];web=sealed['deployment_review']
rows=[
 {'feature':'Existing v14/v15 core app and signing identity','local':'PASS_PRESERVED','physical':'PASS_OWNER_CONFIRMED_SCOPE','production':'EXISTING_CORE_BASELINE_PRESERVED'},
 {'feature':'Restored Account/ID/optional Face/Review and OCR cleanup correction','local':'PASS_550_MOBILE_18_FORM_API_DATABASE_ADMIN','physical':'NOT_TESTED_IN_NEW_SIGNED_APK','production':'NOT_DEPLOYED'},
 {'feature':'Genuine Gmail OTP','local':'PRIOR_GENUINE_DELIVERY_PASS_NEW_ROUTE_REGRESSIONS_PASS','physical':'FULL_RESTORED_REGISTRATION_NOT_TESTED','production':'BASIC_SCOPE_ADMIN_ROUTE_CORRECTED_NOT_DEPLOYED'},
 {'feature':'OCR/Masterlist/manual decisions/account activation/login','local':'PASS_FICTIONAL_TESSERACT_AND_REAL_LOCAL_PERSISTENCE','physical':'FULL_NATIVE_BASIC_FLOW_NOT_TESTED','production':'POLICY_RESTRICTED_NATIVE_COMPOSITION_NOT_ACCEPTED'},
 {'feature':'Complaint camera/gallery/upload/admin viewing','local':'PASS_PRESERVED','physical':'PASS_OWNER_REPORTED_V14','production':'ACCEPTED_EXISTING_EVIDENCE_PRESERVED'},
 {'feature':'Appointment automatic approval/mobile-to-database-to-admin','local':'PASS_PRESERVED','physical':'PASS_APT_00000011','production':'PASS_OWNER_AND_READONLY_MATCH_PRESERVED'},
 {'feature':'Three document forms/PDF population/review/approval/output/history','local':'PASS_PRESERVED_FICTIONAL_POLICIES','physical':'FINAL_OFFICIAL_ISSUANCE_NOT_ACCEPTED','production':'POLICY_RESTRICTED_THREE_ADDITIVE_PDF_TABLES_NOT_APPLIED'},
 {'feature':'TextBee SMS','local':'OUTBOX_QUOTA_NORMALIZATION_INERT_ACCEPTANCE_PRESERVED','physical':'PASS_SINGLE_AUTHORIZED_SMS_RECEIVED','production':'PRIVATE_SERVICE_DISPATCH_AND_UNATTENDED_SCHEDULES_NOT_ACCEPTED_OR_ENABLED'},
 {'feature':'Scheduled email/basic-scope compatibility','local':'PASS_AFFECTED_POLICY_TRANSPORT_QUEUE_HTTP_SUITES','physical':'NOT_APPLICABLE','production':'PRIVATE_UNIT_SCHEMA_RUNTIME_ACTIVATION_HELD'},
 {'feature':'Resident service statistics/history','local':'PASS_ACTUAL_LOCAL_BROWSER_API_MARIADB_PRESERVED','physical':'PRIOR_RESIDENT_SCOPE_PRESERVED','production':'FINAL_NEW_RELEASE_ADMIN_ACCEPTANCE_PENDING'},
 {'feature':'Admin UI/reports/financial controls/notifications/logs','local':'PRIOR_COMPILED_UI_AND_PERMISSION_ACCEPTANCE_PRESERVED','physical':'NOT_APPLICABLE','production':'FINAL_CONSOLIDATED_UPDATE_NOT_DEPLOYED'},
 {'feature':'OroBot','local':'ACCEPTED_SOURCE_AND_RESOURCE_GUARDS_PRESERVED','physical':'PASS_OWNER_REPORTED','production':'EXISTING_GENUINE_INFERENCE_EVIDENCE_PRESERVED_NO_NEW_MODEL_REQUEST'},
]
remaining=[
 {'id':'BUILD-16','type':'OWNER_BUILD_AUTHORIZATION','detail':'Separate exact-manifest ONE Free-plan code16 authorization. The successful v15 consumed the prior authorization. No code16 attempt exists.'},
 {'id':'PHYSICAL-16','type':'PHYSICAL_ACCEPTANCE_AFTER_VERIFIED_BUILD','detail':'In-place upgrade, retained session, original registration/capture/OCR/Review and affected regression checks; real identity intake only under approved conditions.'},
 {'id':'POLICY','type':'INSTITUTIONAL_DECISIONS_ALREADY_CONSOLIDATED','detail':'Actual registration/ID/OCR/evidence/Masterlist/reviewer/retention and three-document requirements/fee or explicit FREE/template/signatory/control-number/issuance decisions. Owner reports unavailable; keep real capabilities disabled.'},
 {'id':'NATIVE-RUNTIME','type':'PRIVILEGED_APPROVED_RUNTIME_ACCEPTANCE','detail':'Actual Apache private registration composition and existing-key TextBee service dispatch/queue/schedule acceptance. CLI inventory, substituted providers and generic physical SMS do not prove these.'},
 {'id':'BACKUP-CUTOVER','type':'RELEASE_WINDOW_AND_PRODUCTION_AUTHORIZATION','detail':'Current consistent encrypted backup and isolated restore verification, approved additive migration, coherent Apache cutover/rollback, authorized workers, final physical APK and official download replacement.'},
]
report={'status':'LOCAL_CANDIDATES_REVIEW_READY_PRODUCTION_RELEASE_HELD','date_manila':'2026-12-11',
 'official_domain':'https://oroconnect.tech','official_api':'https://oroconnect.tech/api/index.php','database':'oro_live_v2',
 'package':'com.oroconnect.mobile','original_signer_sha256':'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b',
 'android_review':android,'android_manifest_sha256':sealed['android_manifest_sha256'],'android_version_code':16,
 'source_archive_sha256':sealed['android_source_archive_sha256'],'signed_code16_apk_available':False,
 'prebuild':{'mobile_distinct_cases':550,'failures':0,'typescript':'PASS','hermes':'PASS','config_native_dependency_archive_checks':662,
             'operator_inert_scenarios':28,'doctor':'17/18_INTENTIONAL_MAINTAINED_NATIVE_WARNING_ALL_CHECKS_EXECUTED',
             'completed_prefix':465,'completed_tail':88,'repeated_partial_file_cases_deducted':3,
             'resource_stops_preserved':True,'native_dependencies_changed':False},
 'website_backend_review':web,'website_backend_manifest_sha256':sealed['deployment_manifest_sha256'],
 'production_payload_sha256':sealed['deployment_payload_sha256'],'production_payload_files':666,
 'payload_verification':'PASS_INTEGRITY_STATIC_CLOSURE_PHP_BOOTSTRAP_LOCKED_DEPENDENCIES_NO_TEST_DIRECTORY_OR_PRIVATE_DATA',
 'confirmed_corrections':sealed['backend_confirmed_corrections']+['Successful OCR cleanup no longer unmounts mobile Review'],
 'native_schema':'PASS_OWNER_READONLY_COMPATIBLE_THREE_PDF_TABLE_PLAN_NO_DDL',
 'current_authorization':{'v15_builds_submitted':1,'v15_build_authorization_consumed':True,'new_code16_builds':0,
                          'code16_build_authorized':False,'production_deployment_authorized':False,'apk_publication_authorized':False},
 'matrix':rows,'remaining':remaining,'institutional_decisions':'docs/OFFICIAL-RELEASE-ACTIVATION-DECISIONS.txt',
 'cutover_runbook':'docs/OFFICIAL-COORDINATED-CUTOVER-RUNBOOK-20261211.txt',
 'historical_source_reviews_and_v15_apk_preserved':True,'production_r11_preserved':True,
 'production_changed':False,'new_messages_sent':0,'new_service_transactions':0,'separate_architecture':False,
 'report':report_path}
(B/json_path).write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
text='''OROCONNECT - CURRENT COORDINATED RELEASE READINESS - 2026-12-11
STATUS: LOCAL CANDIDATES REVIEW READY; PRODUCTION RELEASE HELD
One existing official website/API/database/package/signing identity. R11 unchanged.

COMPLETED THIS FOLLOW-UP
Restored original Account/ID/optional Face/Review registration presentation and
the confirmed OCR cleanup/controller lifetime correction are frozen in code16.
Gmail OTP remains in Review, bound to reviewed evidence, as explicitly selected.
Manual staff identity review remains required; facial comparison stays optional.
550 distinct mobile cases pass; TypeScript and current code16 Hermes pass;662
actual Expo/native parser/dependency/autolinking/archive checks pass;28 inert
operator cases pass. The initial full campaign reached465 passes before a memory-
bounded deadline. Tail88 passes include3 rechecked partial-file cases, deducted.
Doctor executed all18 checks sequentially:17 pass, one intentional maintained-
native warning. No warning suppressed, no camera/native folder/dependency removed.
The parallel Doctor memory stop and earlier local tooling failures are retained.

Corrected a real basic-scope administrator OTP routing defect: production selected
the localhost fictional inbox adapter. It now uses the existing protected Gmail
mail service with no capture fallback or 2FA bypass on failure. Five affected
backend suites pass. Real email was not sent again.
Production integration no longer requires a test fixture at class load. Fixture
access is lazy and restricted to isolated-development.12 isolation checks and two
actual anonymous local policy/capability GETs pass with no new account/transaction.
Scheduled email now recognizes the admitted basic-registration scope while keeping
all separate email/private policy/source/expiry/unit safeguards. Four affected
suites pass. No worker/timer activated. The deployment payload retains the SQL
metadata file that this validator hashes; that is not SQL execution permission.

CURRENT REVIEW ARTIFACTS
Android: __ANDROID__
Manifest SHA256: __ANDROID_PIN__
Public source archive SHA256: __SOURCE_PIN__
244 public source files. Original package/project/API/signing identity and v15
native cookie/resource/camera/dependency baseline remain. Source archive contains
no credential/private policy/real identity fixture. Code16 APK does not yet exist.

Website/backend: __WEB__
Manifest SHA256: __WEB_PIN__
Payload SHA256: __PAYLOAD_PIN__
666 runtime/static/dependency/template files, including exact accepted official
admin assets and three original PDF templates. Test directories, developer tools,
demo web pages and private data/config are outside the production payload.
Existing guarded runtime classes remain. Exact archive/closure/bootstrap checks pass.
Backend remains outside DocumentRoot; existing Apache API rewrite is preserved.
The coordinated current seal receipt binds these latest manifest revisions.
Copied historical component references inside the packets identify byte-identical
pre-canonicalization sources; use this current envelope for release authorization.

RELEASE TOOLING
Full-manifest verification caught Windows CRLF before any cloud action. Previous
seals are preserved; current manifests use canonical LF. Every application source,
source archive and production payload byte remains unchanged by this tooling-only
revision. The real operator validates the entire final manifest and stops at the
missing separate owner authorization with zero child/cloud calls. No authorization
file or build attempt was created. The successful v15 consumed its ONE approval.

ACCEPTANCE BOUNDARIES
Existing physical v14/v15 core operation, login/session, photo uploads/admin view,
APT-00000011 mobile/database/admin, OroBot and the one physically received TextBee
SMS remain accepted at their recorded scopes. Do not create duplicate production
bookings/messages or repeat genuine Gmail delivery unnecessarily.
The18 real restored-form/PHP/Tesseract/MariaDB/admin checks use fictional local
identity records, substituted native widgets and captured local OTP. Prior genuine
Gmail acceptance is retained; this is not a fresh physical registration acceptance.
The production PHP8.3/Tesseract/schema inventory passed. It is CLI/read-only
compatibility evidence, not actual private Apache registration/SMS dispatch proof.
Native code16 registration, private service dispatch and final new live admin
release acceptance remain pending. No current backup/restore/DDL/cutover completed.

ONE CONSOLIDATED PARTICIPATION LIST
1. Separate approval for ONE Free-plan code16 build of the exact manifest above.
   The operator rechecks original signer, project, Free quota, version and no
   active/duplicate build immediately before one recorded submission. No retry.
2. Physical acceptance after its APK is built and signer/checksum verified.
3. Actual institutional decisions in OFFICIAL-RELEASE-ACTIVATION-DECISIONS.txt.
   They were reported unavailable; no repeated policy question is being asked.
   Real registration/issuance stays disabled until approved. No fictional fee,
   template wording, accepted ID, reviewer or evidence retention is official.
4. Privileged approved private Apache registration/SMS runtime acceptance and
   bounded notification schedules; preserve Gmail/in-app channels and existing
   TextBee key/device. No extra SMS without distinct necessary authorization.
5. Current encrypted backup/isolated restore and ONE exact consolidated production
   authorization for website/backend/additive migrations/approved configuration/
   workers/final accepted APK download. See the coordinated cutover runbook.

Production SQL plan remains three additive PDF tables, compatible by the accepted
read-only inventory. Never repeat historical migrations or reset the database.
Scheduled-email schema metadata is included for hashing only; its activation still
needs compatible schema and actual private unit/timer acceptance.
Rollback restores R11 source/routing and retains new records/PDF tables/artifacts,
keys and SMS reservations. No automatic DROP, live restore or provider retry.
No production deployment, public capability activation, APK publication, new EAS
build, real email or SMS occurred in this follow-up.
'''
for key,value in {'__ANDROID__':android,'__ANDROID_PIN__':sealed['android_manifest_sha256'],
 '__SOURCE_PIN__':sealed['android_source_archive_sha256'],'__WEB__':web,
 '__WEB_PIN__':sealed['deployment_manifest_sha256'],'__PAYLOAD_PIN__':sealed['deployment_payload_sha256']}.items():text=text.replace(key,value)
(B/report_path).write_text(text,encoding='utf-8')
for name in ['FINAL-RELEASE-COMPOSITION.json','FINAL-MODULE-ACCEPTANCE.json','PRODUCTION-ISSUE-TRACKER.json']:
    p=D/name;value=read(p)
    value['current_coordinated_readiness']={'status':report['status'],'report':report_path,'evidence':json_path,
        'android_review':android,'android_manifest_sha256':sealed['android_manifest_sha256'],
        'website_backend_review':web,'website_backend_manifest_sha256':sealed['deployment_manifest_sha256'],
        'build_authorized':False,'production_deployable':False,'production_changed':False}
    value['current_authorization_ledger']=report['current_authorization']
    if 'unified_release_return'in value:
        value['unified_release_return']['historical_snapshot']=True
        value['unified_release_return']['superseded_by_current_report']=report_path
    p.write_text(json.dumps(value,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
p=V/'official-coordinated-release-current-20261211.json';value=read(p)
value.update(current_readiness_report=report_path,current_readiness_evidence=json_path,
    latest_mobile_candidate=android,latest_website_backend_candidate=web,new_build_authorized=False,
    production_deployment_authorized=False,production_changed=False)
p.write_text(json.dumps(value,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'status':report['status'],'report':report_path,'android_manifest_sha256':sealed['android_manifest_sha256'],
    'website_backend_manifest_sha256':sealed['deployment_manifest_sha256'],'production_changed':False,'new_builds':0}))
