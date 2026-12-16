"""Reconcile observed evidence; this never authorizes a cloud build or publication."""
from pathlib import Path
from datetime import datetime,timezone
import csv,hashlib,json,subprocess,sys
B=Path(__file__).resolve().parents[1];D=B/'docs';E=D/'verification/mobile-v14-20261210';R=B/'releases/android-v13-20261210-r2'
assert not(B/'releases/android-v14-20261210-r1/BUILD-ATTEMPT.json').exists(),'PREAPPROVAL_RECONCILER_RETIRED_USE_CURRENT_V14_PHYSICAL_CHECKPOINT'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
write=lambda p,v:p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
assert read(E/'OWNER-V13-WORKFLOW-BASELINE.json')['complaint']['reference_received']is True
appointment=read(E/'PRODUCTION-APT11-OWNER-RESULT.json');admin_appointment=read(E/'PRODUCTION-APT11-ADMIN-OWNER-ACCEPTANCE.json')
assert all(appointment['checks'].values())and admin_appointment['assigned_official_matches_android_confirmation']
assert read(E/'COMPLAINT-PHOTO-ACTUAL-LOCAL-HTTP.json')['status']=='ACTUAL_FICTIONAL_COMPLAINT_PHOTO_HTTP_PASS'
regression=D/'verification/local-baseline-20261209'
for name in ['mobile-v14-final-local-r6','mobile-types-v14-final-local-r6','frontend-v14-calendar-boundaries-r5','website-v14-consolidated-r2']:
 assert read(regression/name/'RESULT.json')['status']=='PASS'
hermes=read(E/'HERMES-EXPORT-CONSOLIDATED.json');assert hermes['status']=='V14_FROZEN_CANDIDATE_HERMES_EXPORT_PASS'
assert all(sha(B/'mobile'/name)==pin for name,pin in hermes['source_pins'].items())
browser=D/'verification/local-development-20261210/registration-otp-real-browser-r7/RESULT.json'
assert read(browser)['status']=='ACTUAL_LOCAL_REGISTRATION_ADMIN_OTP_BROWSER_PASS'
native_files=[]
for entry in read(R/'SOURCE-INVENTORY.json')['inventory']:
 name=entry['path'];p=R/'source'/name
 if name.startswith(('android/','modules/'))and name!='android/app/build.gradle':
  assert sha(B/'mobile'/name)==sha(p),'PRESERVED_NATIVE_SOURCE_CHANGED';native_files.append(name)
live=(B/'mobile/android/app/build.gradle').read_text(encoding='utf-8')
for old,new in {"applicationId oroOfficialRelease ? 'com.oroconnect.mobile' : 'com.oroconnect.mobile.kycdev'":"applicationId 'com.oroconnect.mobile'","versionCode oroOfficialRelease ? Integer.parseInt(System.getenv('OROCONNECT_RELEASE_VERSION_CODE') ?: '0') : 1":"versionCode 13"}.items():
 assert live.count(old)==1;live=live.replace(old,new)
assert live==(R/'source/android/app/build.gradle').read_text(encoding='utf-8'),'NATIVE_GRADLE_BASELINE_CHANGED'
for name in ['package.json','package-lock.json']:
 a=read(B/'mobile'/name);b=read(R/'source'/name)
 for key in (['dependencies','devDependencies','overrides']if name=='package.json'else['packages']):assert a[key]==b[key],'DEPENDENCY_BASELINE_CHANGED'
native={'status':'SIGNED_V13_NATIVE_AND_DEPENDENCY_BASELINE_PRESERVED','unchanged_native_files':len(native_files),'literal_official_package_and_version_transforms_accounted_for':True,'okhttp_bom_and_urlconnection_preserved':True,'exact_osgi_resource_exclusion_preserved':True,'native_gradle_or_dependency_changes':0,'signing_material_read':False,'v14_signed_apk_verified':False}
write(E/'NATIVE-BASELINE-CUSTODY.json',native)
now=datetime.now(timezone.utc).isoformat()
changes=[
 {'module':'Complaint camera','root_cause':'The official identity-policy wrapper also blocked ordinary complaint photography.','correction':'Separate authenticated current-owner complaint capture admission;identity evidence remains locked.','proof':'mobile-v14-boundary-adapters-r2','physical_v14':'NOT TESTED'},
 {'module':'Camera return','root_cause':'Actual installed v7 StackRouter.navigate creates a fresh MainTabs route after Camera and loses the mounted complaint draft.','correction':'popTo the existing MainTabs route with owner-bound image parameters;camera capture waits for onCameraReady.','proof':'mobile-v14-camera-return-r4','physical_v14':'NOT TESTED'},
 {'module':'Complaint gallery','root_cause':'Broad media-library permission was required before the supported system image picker.','correction':'Use selected-image picker consent for ordinary complaint photos;serialize picker launches;preserve cancellation.','proof':'mobile-v14-boundary-adapters-r2','physical_v14':'NOT TESTED'},
 {'module':'Bottom navigation','root_cause':'Three hidden service routes still participated in tab item layout.','correction':'Render only four operational routes in the bar while retaining all seven navigator routes and mounted stacks.','proof':'mobile-v14-boundary-adapters-r2','physical_v14':'NOT TESTED'},
 {'module':'OroBot position','root_cause':'Absolute overlay could cover content.','correction':'Dedicated branded in-flow Home entry;existing chatbot and keyboard/focus protections retained.','physical_v14':'NOT TESTED'},
 {'module':'Appointment presentation','root_cause':'Calendar forced a vertical date list below400dp;confirmation used raw date/time strings;monthly API omitted display status.','correction':'Compact server-driven grid and optional date list;48dp columns;read-only slots with automatic assignment;formatted Approved confirmation. Additive monthly status distinguishes blocked/closed/holiday/no-slots without changing booking or claiming every zero is fully booked. Legacy R11 remains accepted.','verification':'Actual local calendar API plus component checks at320/360/375/390/412dp and font scales1/1.5/2;physical layout pending.','physical_v14':'NOT TESTED'},
 {'module':'Document availability','root_cause':'Resident could complete review before discovering missing approved requirements or current fee.','correction':'Catalogue availability explanation,refresh action,and disabled progression until both prerequisites exist;server guards retained.','production_state':'CONFIGURATION REQUIRED'},
 {'module':'Restricted registration','root_cause':'Plain text restriction lacked a complete restricted-state layout.','correction':'Branded scrollable status card and Back to Login action;no activation.','production_state':'POLICY RESTRICTED'},
 {'module':'Administrator registration intake','root_cause':'Email proof DTO omitted;isolated KYC metadata route was unwired;revision fields were plain long lists.','correction':'Bound current-revision consumed OTP proof;separate metadata-only synthetic admin admission;responsive labeled field cards.','verification':'Actual PHP/MariaDB and compiled desktop/mobile browser pass;pending fixture stays pending;provider/approval remain disabled.'}
]
state={'status':'V14_CONSOLIDATED_CANDIDATE_AWAITING_SINGLE_BUILD_APPROVAL','updated_at':now,'expected_version_code':14,'build_authorized':False,'new_eas_builds':0,'apk_built':False,'production_r11_changed':False,'official_website_download_changed':False,'v13_signed_baseline_preserved':True,'native_baseline':native,'corrections':changes,
 'verification':{'initial_regression':'Initial adapter-import failures preserved;superseded by final complete sweep','final_mobile_regression':'525/525 pass across74files,no skipped cases or real network','actual_stack_router_and_camera_component':'Installed StackRouter and actual CameraScreen logic pass;native camera substituted','typescript':'PASS on final consolidated source','hermes_export':'PASS on frozen237-file candidate with official API and policy scope','actual_local_photo_multipart':'PASS;one fictional complaint,validated JPEG,owner/admin access,replay,corrupt rejection,notification','three_document_forms':'20 actual TypeScript/Axios/CSRF/PHP/MariaDB/admin checks pass under fictional policies;expiry failure preserved before renewal','calendar_api':'Actual authenticated monthly API status contract PASS;no new booking','admin_compiled_browser':'PASS at1440 and390px;development warning fully below header;no overflow/render exceptions/writes','production_appointment':'PASS for existing APT-00000011:phone,database,audit,notification,owner-confirmed admin display'},
 'unresolved':['Physical v14 camera/gallery/file-URI upload and final UI acceptance','Native responsive layout acceptance at narrow widths and increased font scale','One separately authorized free v14 build,signature/package verification and physical acceptance','Approved real document requirements/fees/policy references and applicable authorized staff configuration','Institutional registration/KYC activation and remaining genuine facial/manual review/evidence lifecycle testing','Consolidated administrator/backend release acceptance and authorized deployment','TextBee integration deferred until physical v14 acceptance'],
 'required_external_policy_input':{'documents':'For each of Business Clearance,Barangay Certification,Certificate of Indigency:approved requirements,eligibility rules,policy reference/version,current fee or explicit approved free policy,authorized staff/cashier scope,pickup/payment instructions. Synthetic policies are not production approval.','registration_kyc':'Approved registration/identity scope,accepted document profiles,consent/evidence access/retention/key custody,authorized reviewers and activation criteria. Ordinary complaint photos confer no KYC authorization.'}}
candidate=B/'releases/android-v14-20261210-r1';candidate_review=read(candidate/'FINAL-REVIEW-READBACK.json')
assert candidate_review['status']=='V14_CONSOLIDATED_REVIEW_SEALED_BUILD_APPROVAL_PENDING'and sha(candidate/'REVIEW-SHA256SUMS.txt')==candidate_review['review_sha256']
state['candidate']={'path':candidate.relative_to(B).as_posix(),'review_sha256':candidate_review['review_sha256'],'source_files':237,'preflight_checks':647,'operator_guard_tests':15,'build_submitted':False,'physical_tested':False}
state['website_backend_packet']={'path':'releases/consolidated-web-backend-v14-20261210-r1','status':read(B/'releases/consolidated-web-backend-v14-20261210-r1/REVIEW.json')['status'],'deployment_authorized':False}
write(D/'ANDROID-V14-RELEASE-STATUS.json',state)
subprocess.run([sys.executable,'-I','-S','-B',str(B/'tools/record-v13-r2-build-progress.py')],check=True,capture_output=True)
v13=read(D/'ANDROID-V13-RELEASE-STATUS.json');v13.update(status='V13_PHYSICAL_CORE_WORKFLOWS_PASS_V14_LOCAL_REPAIRS_IN_PROGRESS',updated_at=now,owner_workflow_evidence=(E/'OWNER-V13-WORKFLOW-BASELINE.json').relative_to(B).as_posix(),appointment_end_to_end='PASS_EXISTING_APT00000011',complaint_receipt_and_history='OWNER_PHYSICAL_PASS',orobot='OWNER_REPORTS_WORKING_PRIOR_GENUINE_WEB_EVIDENCE_PRESERVED',next='Complete consolidatedv14 review and remaining acceptance;preserve production and obtain separate build authorization only when ready.',not_yet_tested=state['unresolved'])
v13['independent_registration_admin_fix'].update(status='LOCAL_DATABASE_HTTP_AND_COMPILED_BROWSER_PASS',visual_evidence=browser.relative_to(B).as_posix(),metadata_only_synthetic_review=True,real_biometric_or_activation_authority_granted=False)
write(D/'ANDROID-V13-RELEASE-STATUS.json',v13)
for name in ['AUTHORITATIVE-BASELINE.json','docs/PRODUCTION-DEPLOYMENT-STATUS.json','docs/PRODUCTION-ISSUE-TRACKER.json','docs/FINAL-MODULE-ACCEPTANCE.json']:
 p=B/name;value=read(p);value['android_v13_candidate']=v13;value['android_v14_work_in_progress']=state
 if name.endswith('PRODUCTION-ISSUE-TRACKER.json'):
  value['overall']=state['status'];value['updated_date_manila']='2026-12-10'
  for issue in value.get('issues',[]):
   if issue['id']=='ANDROID-STARTUP':issue.update(status='V13_OWNER_PHYSICAL_STARTUP_LOGIN_SESSION_PASS',remaining_dependencies='V14 regression acceptance;earlier native cookie ABI defect is fixed on owner phone.')
   if issue['id']=='REGISTRATION-ADMIN-OTP-STATUS':issue.update(status='LOCAL_DATABASE_HTTP_COMPILED_BROWSER_PASS',remaining_dependencies='Consolidated deployment;real KYC activation remains restricted.',verification='Consumed proof binding plus normal administrator HTTP and compiled1440/390browser checks passed.')
  for change in changes:
   identifier='V14-'+change['module'].upper().replace(' ','-')
   entry={'id':identifier,'status':'LOCAL_CORRECTION_TESTED_RELEASE_PENDING','module':change['module'],'details':change}
   existing=next((r for r in value['issues']if r['id']==identifier),None)
   if existing:existing.update(entry)
   else:value['issues'].append(entry)
 if name.endswith('FINAL-MODULE-ACCEPTANCE.json'):
  value['status']=state['status'];value['updated_at']=now;value['current_acceptance_matrix']='docs/CURRENT-V14-ACCEPTANCE-MATRIX.csv'
  value['evidence_levels']=['v13-owner-physical-startup-login-session-pass','v13-apt11-production-database-and-owner-admin-visual-pass','actual-isolated-mobile-HTTP-and-database','actual-local-compiled-admin-browser','v14-source-and-frozen-prebuild-pass','v14-native-and-physical-acceptance-pending']
  for row in value.get('rows',[]):
   module=row['module']
   if module in ['Android installation','Android startup']:row.update(production_runtime='PASS',integration='PASS',current_scope='Owner physically accepted v13;v14 is not built or physically tested.',remaining='Verify signed v14 APK and physical startup after one separately approved build.')
   if module in ['Appointments','Automatic appointment processing']:row.update(backend='PASS',database='PASS',integration='PASS',production_runtime='PASS',current_scope='APT-00000011 owner phone,production read-only record/audit/notification and private admin visual comparison;v14 presentation still pending physical acceptance.')
   if module=='Complaints':row.update(current_scope='V13 owner reference/history PASS;local actual JPEG/owner/admin retrieval PASS;Android photo capture and upload NOT TESTED.',remaining='Physical v14 Camera/Gallery/file-URI transport acceptance.')
   if module=='OroBot':row.update(production_runtime='PASS',current_scope='Owner v13 reports working;prior genuine Qwen web inference proof reused;v14 in-flow placement not physically tested.')
   if module in ['Document requests','Automatic document processing']:row.update(backend='PASS',database='PASS',integration='PASS',production_runtime='BLOCKED',current_scope='Three current mobile form/Axios/PHP/MariaDB/admin scenarios under fictional local policies;real approved requirements/current fees still absent.')
 write(p,value)
fields=['feature','source','ui','native_runtime','backend','database','admin_integration','physical_test','production_readiness','scope']
rows=[
 ['Android startup/login/session','PASS','PASS','PASS','PASS','PARTIAL','NOT TESTED','PASS','PARTIAL','Owner physicalv13 basic checks;v14 not yet built'],
 ['Automatic appointments','PASS','PARTIAL','PASS','PASS','PASS','PASS','PASS','PASS','Existing APT-00000011 only;v14 presentation awaits phone acceptance'],
 ['Complaint receipt/history','PASS','PASS','PASS','PASS','PASS','PARTIAL','PASS','PARTIAL','Owner physicalv13 reference/history;photo scenario local API/admin only'],
 ['Complaint camera/gallery','PASS','PARTIAL','NOT TESTED','PASS','PASS','PARTIAL','NOT TESTED','PARTIAL','Policy gate and v7 return fixed;actual native capture/upload still pending'],
 ['Complaint JPEG upload','PASS','PARTIAL','NOT TESTED','PASS','PASS','PARTIAL','NOT TESTED','PARTIAL','Actual isolated Python multipart and protected admin/owner API retrieval'],
 ['Bottom navigation/OroBot placement','PASS','PARTIAL','NOT TESTED','PASS','NOT TESTED','NOT TESTED','NOT TESTED','PARTIAL','Local source/component checks;phonev14 required'],
 ['OroBot answers','PASS','PASS','PASS','PASS','NOT TESTED','NOT TESTED','PASS','PARTIAL','Owner phone working report plus prior genuine web provider proof;no new inference'],
 ['Document requests','PASS','PASS','NOT TESTED','PASS','PASS','PASS','BLOCKED','BLOCKED','All three actual local mobile form/API/database/admin scenarios pass under fictional rules;real approved requirements/current fees missing'],
 ['Registration OTP intake','PASS','PASS','PARTIAL','PASS','PASS','PASS','NOT TESTED','POLICY RESTRICTED','Local captured email and actual compiled admin UI;not real delivery acceptance'],
 ['Genuine facial/manual KYC lifecycle','PARTIAL','PARTIAL','NOT TESTED','PARTIAL','PARTIAL','PARTIAL','NOT TESTED','POLICY RESTRICTED','Metadata-only review is not biometric/provider/activation acceptance'],
 ['Official APK publication','PASS','PARTIAL','NOT TESTED','NOT TESTED','NOT TESTED','NOT TESTED','NOT TESTED','BLOCKED','No v14 APK/build authorization or publication;production download unchanged']]
with(D/'CURRENT-V14-ACCEPTANCE-MATRIX.csv').open('w',newline='',encoding='utf-8')as f:w=csv.writer(f);w.writerow(fields);w.writerows(rows)
text='V14 LOCAL ENGINEERING CHECKPOINT — 2026-12-10\n\n'
text+='V13 baseline and production R11 preserved. No new EAS build or website publication.\n'
text+='APT-00000011: physical submission/automatic approval,production database linkage/audit/notification,and owner-confirmed live administrator display PASS. No duplicate booking.\n'
text+='Complaint submission/reference/history: owner physical PASS. Camera/gallery/attachment on Android remain unverified.\n\n'
for c in changes:text+=c['module']+': '+c['correction']+'\n'
text+='\nActual local JPEG upload: PASS;one fictional record,owner/admin protected retrieval,replay,corrupt-file rejection,receipt notification.\n'
text+='Final source525/525mobile cases,TypeScript,and frozen237-file candidate Hermes export PASS. Initial failures remain preserved. These are not native/device proofs.\n'
text+='Compiled local administrator intake1440/390views: OTP verified,pending account,no enabled manual decision,no overflow,warning fully below header. Field cards visually inspected.\n'
text+='All three document mobile forms passed20actual localHTTP/database/admin checks after renewing only the expired fictional policy window. Production fees/policies were not altered.\n\nRemaining:\n'+''.join('- '+r+'\n'for r in state['unresolved'])
(D/'V14-LOCAL-ENGINEERING-CHECKPOINT.txt').write_text(text,encoding='utf-8')
report=D/'FINAL-INTEGRATED-FEATURE-REPORT.txt';prior=report.read_text(encoding='utf-8');marker='CURRENT V14 LOCAL REPAIR CHECKPOINT'
if marker in prior:prior=prior.split(marker,1)[0].rstrip()+'\n'
report.write_text(prior+'\n'+marker+'\n'+text,encoding='utf-8')
manifest=D/'PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';entries={line.split('  ',1)[1]for line in manifest.read_text(encoding='utf-8').splitlines()}
entries.update(p.relative_to(B).as_posix()for p in E.rglob('*')if p.is_file())
entries.update(['docs/ANDROID-V14-RELEASE-STATUS.json','docs/CURRENT-V14-ACCEPTANCE-MATRIX.csv','docs/V14-LOCAL-ENGINEERING-CHECKPOINT.txt','tools/reconcile-v14-local-progress.py','tools/record-v14-owner-baseline.py','tools/run-v14-hermes-export.py','tools/run-full-client-regression.py','tools/PRODUCTION-APT11.READONLY.COMMAND.txt','tools/check-apt11-readonly-command.py','tools/LIVE-APT11-ADMIN-READONLY.browser.js','tools/local-development/check-complaint-photo-http.py'])
entries.update('mobile/'+p for p in hermes['source_pins'])
entries.update(p.relative_to(B).as_posix()for p in(B/'mobile/tests').rglob('*')if p.is_file()and p.suffix=='.cjs')
entries.update(['backend/services/kyc/RegistrationSyntheticRuntime.php','backend/services/kyc/RegistrationKycAdminReview.php','backend/tests/SyntheticKycAdminAdmissionTest.php','backend/integration/router.php','tools/local-development/admit-fictional-kyc-admin-metadata.py','tools/local-development/check-registration-kyc-admin.py','frontend/src/pages/RegistrationIntakeReview.jsx'])
for folder in ['mobile-v14-operational-ui-r1','mobile-v14-boundary-adapters-r2','mobile-v14-camera-return-r3','mobile-v14-camera-return-r4','mobile-types-v14-camera-return-r3','frontend-v14-intake-layout-r1','mobile-v14-calendar-boundaries-r5','frontend-v14-calendar-boundaries-r5','mobile-v14-final-local-r6','mobile-types-v14-final-local-r6','website-v14-consolidated-r2']:
 entries.update(p.relative_to(B).as_posix()for p in(regression/folder).rglob('*')if p.is_file())
for pattern in ['LOCALHOST-INSPECTION-R4-*.json','LOCALHOST-INSPECTION-R5-*.json','CONSOLIDATED-V14-OFFICIAL-*.json']:
 entries.update(p.relative_to(B).as_posix()for p in regression.glob(pattern))
local=D/'verification/local-development-20261210'
for pattern in ['REGISTRATION-KYC-ADMIN-HTTP-*.json','FICTIONAL-KYC-ADMIN-METADATA-ADMISSION.json','LOCAL-FICTIONAL-IDENTITY-*r4*.json','LOCAL-FICTIONAL-IDENTITY-R4*.json','LOCAL-FICTIONAL-IDENTITY-*r5*.json','LOCAL-FICTIONAL-IDENTITY-R5*.json','REGISTRATION-ADMIN-OTP-BROWSER-BOUND-r6.json','REGISTRATION-ADMIN-OTP-BROWSER-BOUND-r7.json','MOBILE-DOCUMENT-SCREEN-HTTP-r[56]*','DOCUMENT-V14*.json']:
 entries.update(p.relative_to(B).as_posix()for p in local.glob(pattern))
entries.update(p.relative_to(B).as_posix()for p in(local/'registration-otp-real-browser-r6').rglob('*')if p.is_file())
entries.update(p.relative_to(B).as_posix()for p in(local/'registration-otp-real-browser-r7').rglob('*')if p.is_file())
entries.update(['docs/V14-CONFIGURATION-AND-DEVICE-GATES.txt','backend/services/AppointmentCalendarDay.php','backend/tests/AppointmentCalendarDayTest.php','backend/controllers/AppointmentController.php','tools/prepare-android-v14-consolidated-candidate.py','tools/prepare-v14-controlled-build-review.py','tools/seal-v14-consolidated-review.py','tools/prepare-v14-web-backend-review.py','tools/check-android-v14-candidate.cjs','tools/run-android-v14-check.py','tools/test-android-v14-operator.cjs'])
entries.add('tools/verify-consolidated-v14-review.py')
entries.update(p.relative_to(B).as_posix()for p in(B/'tools/local-development').iterdir()if p.is_file()and p.suffix in ['.py','.php','.cjs'])
for release in ['android-v14-20261210-r1','consolidated-web-backend-v14-20261210-r1']:
 entries.update('releases/'+release+'/'+n for n in ['REVIEW-SHA256SUMS.txt','APPROVAL-NOTES.txt'if release.startswith('android')else'REVIEW.json'])
manifest.write_text(''.join(sha(B/name)+'  '+name+'\n'for name in sorted(entries)),encoding='utf-8')
print(json.dumps({'status':state['status'],'native_files_preserved':len(native_files),'appointment_existing_production_integration':'PASS','complaint_photo_local_http':'PASS','new_eas_builds':0,'production_changed':False,'review_files':len(entries)}))
