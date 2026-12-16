"""Record observed acceptance, preserve failed attempts and mark remaining holds."""
from pathlib import Path
from datetime import datetime,timezone
import hashlib,json
B=Path(__file__).resolve().parents[1];D=B/'docs';V=D/'verification/v15-integration-20261210-r1';R=B/'releases/android-v15-20261210-r1'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
def write(p,v):p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
now=datetime.now(timezone.utc).isoformat();gmail=read(V/'GMAIL-REGISTRATION-RESULT.json');assert gmail['status']=='GMAIL_REGISTRATION_END_TO_END_PASS'and len(gmail['checks'])==16 and all(x['pass']for x in gmail['checks'])
assert read(V/'GMAIL-RESERVATION-METADATA.json')['recorded_message_attempts']==1
checks=read(D/'verification/local-baseline-20261209/v15-mobile-followup-r2/RESULT.json');assert checks['status']=='PASS'and checks['pass']==19
web=read(D/'verification/local-baseline-20261209/v15-frontend-integration-r1/RESULT.json');assert web['status']=='PASS'and web['passed']==319
assert read(D/'verification/local-baseline-20261209/v15-mobile-types-integration-r1/RESULT.json')['status']=='PASS'
# The last isolated locking check was observed directly through exec_command.
write(V/'BACKEND-LOCKING-CORRECTION.json',{'status':'PASS','test':'backend/tests/DocumentCreateLockingTest.php','source_sha256':sha(B/'backend/tests/DocumentCreateLockingTest.php'),'command':'C:/xampp/php/php.exe -n backend/tests/DocumentCreateLockingTest.php','observed_exit_code':0,'observed_checks':79,'evidence_origin':'direct exec_command output after exact SQL fixture correction','database':'inert PDO; no connection','native_concurrency_tested':False})
first=read(V/'backend-regression/RESULT.json');second=read(V/'backend-regression-r2/RESULT.json');latest={x['name']:x for x in first['results']};latest.update({x['name']:x for x in second['results']});latest['DocumentCreateLockingTest']={'name':'DocumentCreateLockingTest','status':'PASS','exit_code':0,'evidence':'BACKEND-LOCKING-CORRECTION.json'};assert len(latest)==17 and all(x['exit_code']==0 for x in latest.values())
write(V/'BACKEND-REGRESSION-RECONCILED.json',{'status':'PASS','suites':list(latest.values()),'earlier_failures_preserved':True,'harness_corrections':['Memory SQLite versus no-PDO-driver suite isolation','Load required curl extension for offline PDF rendering; outbound functions stay disabled','Exact full authoritative locked request SELECT in inert finance fixture'],'production_changed':False,'database_scope':'SQLite memory and inert PDO only'})
report={'status':'V15_LOCAL_ACCEPTANCE_ADVANCED_BUILD_HELD','updated_at':now,'production':'R11_PRESERVED','official_download_changed':False,'v15_builds_started':0,'original_signer_preserved':True,
 'owner_v14_physical':{'startup_login_session':'PASS','navigation_orobot_calendar':'PASS','camera_gallery_capture':'PASS','photo_upload_and_admin_viewing':'PASS_OWNER_REPORTED','preview_removal_replacement':'NOT_SEPARATELY_CONFIRMED'},
 'genuine_registration_gmail':{'status':'PASS_LOCAL_FICTIONAL_IDENTITY','smtp_tls_auth_data':'PASS','owner_inbox_receipt':'PASS','bound_code_verification':'PASS','manual_pending_masterlist_evidence_approval_activation_login':'PASS','real_identity_processing':False,'email_messages':1,'automatic_retry':False},
 'regression':{'mobile_initial':{'tests':533,'passed':532,'failed':1,'cause':'Stale enhanced receipt test omitted required revision; strict runtime retained'},'mobile_affected_followup':{'tests':19,'passed':19},'admin_frontend':{'tests':319,'passed':319},'mobile_typescript':'PASS','backend_offline_suites':17,'hermes':'PASS_BASIC_SCOPE_VERSION15'},
 'v15_candidate':{'path':str(R.relative_to(B)),'source_files':240,'public_archive_sha256':sha(R/'PUBLIC-SOURCE.tar'),'source_uploaded':False,'build_authorized':False,'physical_runtime':'NOT_TESTED'},
 'remaining':[{'id':'BASIC-PRODUCTION-ADAPTER','classification':'IMPLEMENTATION_REQUIRED','detail':'Independent basic official server admission and reviewer/evidence runtime remain to be completed and tested;current router uses explicitly fictional BasicRegistrationLocalRuntime. Existing advanced runtime requires facial/provider approvals. Do not deploy the fictional adapter.'},
 {'id':'BASIC-INSTITUTIONAL','classification':'AUTHORIZATION_REQUIRED','detail':'Accepted document editions/sides,real notices,Masterlist policy,retention,key custody,reviewer assignments and manual activation authority.'},
 {'id':'DOCUMENT-POLICIES','classification':'CONFIGURATION_AND_APPROVAL_REQUIRED','detail':'Three actual document requirements,eligibility,policy references/versions,current fees or explicit approved free policy,automatic rules and authorized financial staff. Local fictional values are not production approval.'},
 {'id':'V15-PHYSICAL','classification':'NOT_TESTED','detail':'New basic registration native capture/upload/OCR/OTP/manual-status flow and core regression on signed v15 after a separately approved build.'},
 {'id':'FINAL-DEPLOYMENT','classification':'HELD','detail':'Reviewed complete backend/website package and separate production/public-registration/APK publication acceptance and authorization.'}],
 'textbee':{'status':'POSTPONED_BY_OWNER','blocks_v15':False,'messages_sent':0},
 'automatic_review':{'second_dispatch_guard_execution':'REJECTED_NOT_RUN','reason':'Real delivery method could send again if its guard failed','safer_metadata_check':'PASS_NO_DELIVERY_INVOCATION','new_approval_requested':False}}
write(V/'ACCEPTANCE-STATUS.json',report)
text='''OROCONNECT V15 INTEGRATION ACCEPTANCE CHECKPOINT

Production R11 and the official APK download are unchanged. No v15 EAS build or
public registration activation has been performed. The original-signed physically
accepted v14 baseline remains preserved.

COMPLETED THIS CAMPAIGN
Genuine registration Gmail: one authorized mailbox, real SMTP TLS/authentication/
DATA acceptance, owner Inbox receipt and bound OTP verification. Genuine Tesseract
processed an authorized fictional image. The same registration was persisted as
pending manual review, visible to the administrator, matched to a fictional
Masterlist record, approved through the protected manual endpoint and activated.
Fresh normal resident login and session succeeded. No facial provider or automatic
identity approval was used. This is localhost acceptance, not production rollout
or physical registration camera acceptance. OTP values are excluded from reports.

Owner additionally confirms v14 photo upload and administrator viewing passed.
Camera/Gallery capture, startup/login/session, bottom tabs, OroBot positioning and
calendar remain accepted. Preview removal/replacement is not separately confirmed.
APT-00000011 mobile/database/live-admin acceptance and genuine Qwen evidence are
reused. No duplicate production transaction, model benchmark or integrity audit.

REGRESSION RESULTS
Mobile sweep: 532/533 initially; the sole failure was a stale enhanced-receipt test
missing its required revision. The corrected affected 19 cases pass; malformed
receipts remain rejected. Administrator frontend 319/319, mobile TypeScript and
v15 basic-scope Hermes export pass. Seventeen selected backend suites pass after
correct test-runtime isolation and exact SQL-fixture corrections. Earlier failed
receipts remain preserved. SQLite/inert tests do not replace native concurrency.

V15 PREPARATION
Frozen public source: releases/android-v15-20261210-r1 (240 files).
Existing project/package/API, original signer binding and accepted native stack
are retained. Basic registration requires new mobile JavaScript; v14 cannot be
enabled by backend configuration alone. No upload/build authorization is inferred.

REMAINING IMPLEMENTATION AND RELEASE HOLDS
1. Complete and test the independent production basic server adapter. The local
   fictional adapter cannot serve as production admission. Advanced runtime still
   combines facial/provider approval requirements; no such requirement was bypassed.
2. Bind approved real document profiles/notices/retention/key/reviewer/Masterlist
   rules using BASIC-REGISTRATION-ACTIVATION-CHECKLIST.txt. No invented approvals.
3. Obtain the approved requirements/fees/policy versions and financial assignments
   for all three document types. See REMAINING-PRODUCTION-CONFIGURATION-DECISIONS.txt.
4. Finish frozen-source preflight, fresh cloud allowance/signer/active-build guards,
   obtain one concrete v15 build approval, verify the signed APK and test the new
   registration path physically before publication.
5. Review the final website/backend package and guarded deployment procedure;
   production/public registration/download changes remain unauthorized.

TextBee is postponed by the owner and is not a v15 blocker. No SMS was sent.

AUTOMATIC REVIEW LIMIT
The proposed active second-dispatch guard test was rejected because it invoked
the real delivery method. It was not run and was retired. The safer read-only
reservation/result/temporary-file cleanup check passed without invoking delivery.
'''
(D/'V15-INTEGRATION-ACCEPTANCE-REPORT.txt').write_text(text,encoding='utf-8')
for name in ['ANDROID-V14-RELEASE-STATUS.json','PRODUCTION-DEPLOYMENT-STATUS.json','PRODUCTION-ISSUE-TRACKER.json','FINAL-MODULE-ACCEPTANCE.json']:
 p=D/name;v=read(p);v.update(updated_at=now,current_integration_report='docs/V15-INTEGRATION-ACCEPTANCE-REPORT.txt',current_v15_evidence='docs/verification/v15-integration-20261210-r1/ACCEPTANCE-STATUS.json',genuine_registration_gmail='PASS_LOCAL_FICTIONAL_IDENTITY',physical_v14_attachment_upload_admin_view='PASS_OWNER_REPORTED',textbee_status='POSTPONED_BY_OWNER_NOT_V15_BLOCKER',v15_cloud_builds_started=0)
 if name=='FINAL-MODULE-ACCEPTANCE.json':
  v['evidence_levels']=[x for x in v.get('evidence_levels',[])if x not in ['physical-attachment-upload-and-basic-registration-pending','real-registration-Gmail-and-production-authority-pending']]+['owner-v14-photo-upload-admin-view-pass','genuine-Gmail-registration-OTP-manual-activation-fresh-login-local-pass','production-basic-authority-and-native-v15-registration-pending']
  for row in v.get('rows',[]):
   if row.get('module')=='Complaints':row.update(current_scope='Owner v14 camera/gallery plus attachment upload/admin viewing PASS;local actual upload/retrieval PASS.',remaining='Preview removal/replacement and authorized staff-response synchronization not separately physically confirmed.')
 write(p,v)
p=D/'FINAL-RELEASE-COMPOSITION.json';v=read(p);v.update(status='V15_PREPARED_HELD_BASIC_PRODUCTION_ADAPTER_AND_APPROVALS',current_report='docs/V15-INTEGRATION-ACCEPTANCE-REPORT.txt',genuine_registration_gmail='PASS_LOCAL_FICTIONAL_IDENTITY',physical_attachment_upload_admin_view='PASS_OWNER_REPORTED',textbee='POSTPONED_NOT_V15_BLOCKER',v15_candidate=str(R.relative_to(B)),v15_build_started=False)
v['remaining']=[x['detail']for x in report['remaining']];write(p,v)
# Update only current wording; retain immutable historical review packets.
p=D/'BASIC-REGISTRATION-ACTIVATION-CHECKLIST.txt';s=p.read_text(encoding='utf-8');s='CURRENT ACCEPTANCE UPDATE '+now+'\nOne real Gmail registration message and owner-received bound code passed through fictional local OCR/manual review/Masterlist link/activation/fresh login. Physical basic registration and production admission remain pending. See V15-INTEGRATION-ACCEPTANCE-REPORT.txt. TextBee is postponed and not a v15 blocker. Historical captured-only descriptions below predate this acceptance.\n\n'+s;p.write_text(s,encoding='utf-8')
print(json.dumps({'status':report['status'],'genuine_registration_gmail':'PASS','admin_tests':319,'affected_mobile_tests':19,'backend_suites':17,'v15_source_files':240,'new_cloud_builds':0,'production_changed':False}))
