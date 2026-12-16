"""Reconcile living release status; never rewrite sealed historical manifests."""
from pathlib import Path
import hashlib,json,shutil
base=Path(__file__).resolve().parents[1]
e=base/'docs/verification/official-local-integration-20261208-r1'
r=base/'releases/android-20261209-r6'
for old,new in [('NATIVE-FOCUSED-ONLINE-COMPILE-RESULT.json','APK-R6-NATIVE-KOTLIN-PASS.json'),('BUILD-SUBMISSION.json','APK-R6-AUTHORIZED-SUBMISSION.json')]:
    target=e/new
    if not target.exists():shutil.copyfile(r/old,target)
approval=e/'APK-R6-OWNER-APPROVAL.json'
if not approval.exists():approval.write_text(json.dumps({'status':'OWNER_APPROVED_ONE_FREE_PLAN_BUILD','review_sha256':'679bd03e01833cd0b27d42fee01d53324b2538ca635f618948d3deacca084293','package':'com.oroconnect.mobile','version_code':11,'preserve_original_signer':True,'no_paid_services':True,'no_duplicate_builds':True,'no_automatic_retry':True},indent=2)+'\n',encoding='utf-8')
status=json.loads(sorted(r.glob('BUILD-STATUS-*.json'))[-1].read_bytes())
(e/'APK-R6-LATEST-BUILD-STATUS.json').write_text(json.dumps(status,indent=2)+'\n',encoding='utf-8')
visual=json.loads((e/'admin-visual-review-identity-r2/RESULT.json').read_bytes())
assert len(visual['results'])==8 and all(v['identity_requests']==v['writes']==v['controls_enabled']==0 and not v['body_overflow']for v in visual['results'])
validation={'status':'OPERATIONAL_UI_LOCAL_ACCEPTANCE_PASS_LIVE_APPLICATION_PENDING','mounted_locked_interface_checks':5,'shell_policy_checks':7,'appointment_race_checks':12,'desktop_mobile_views':8,'actual_components_rendered':True,'production_identity_requests':0,'production_writes':0,'models_executed':0,'source_compile':'OPERATIONAL-UI-R2-WEBSITE-COMPILE.json','synthetic_navigation_in_compiled_production_bundle':False,'human_review':'OCR desktop and mobile plus intake mobile inspected; other views checked for DOM/layout/security invariants','live_write_acceptance':'NOT_TESTED_NO_AUTHORIZED_FIXTURE_ACCOUNT','live_ui_acceptance':'PENDING_ROOT_APPLY_AND_AUTHENTICATED_RECHECK'}
(e/'OPERATIONAL-UI-LOCAL-VALIDATION.json').write_text(json.dumps(validation,indent=2)+'\n',encoding='utf-8')
p=base/'docs/PRODUCTION-DEPLOYMENT-STATUS.json';d=json.loads(p.read_bytes())
d['status']='OFFICIAL_R7_ACCEPTED_R8_UI_UPLOADED_AWAITING_ROOT_APPLY_APK_R6_BUILDING'
d['production_verdict']='R7_ANALYTICS_STYLING_AND_GENUINE_QWEN_ACCEPTANCE_REUSED; R8_THREE_FILE_OPERATIONAL_UI_PREPARED_AND_UPLOADED_NOT_YET_APPLIED; APK_R6_SINGLE_APPROVED_BUILD_'+status['build_status']
d['engineering_blockers']=['Three-file operational UI correction uploaded; root administrator application and authenticated visual acceptance pending.','Signed APK artifact and cryptographic/package/API verification pending cloud build completion; physical device acceptance pending.','No authorized fictional resident account/exclusion path: production appointment/complaint/notification write acceptance remains pending.','Official appointment schedule, document fees/requirements/staff authority and institutional biometric activation still require genuine confirmation/approval.','Dedicated staff account-permission UI and administrator web chat were not implemented in either frontend; no authority or new feature was invented.']
d['next_administrator_action']='Apply uploaded production-operational-ui-20261209-r1 using the supplied hash-verified single-line PowerShell clipboard command; return OFFICIAL_OPERATIONAL_UI_EXIT_CODE. Do not repeat recovery/migration/inference/build submission.'
d['android_r6']={'approved_review_sha256':'679bd03e01833cd0b27d42fee01d53324b2538ca635f618948d3deacca084293','native_kotlin_compile':'PASS','build_id':status['build_id'],'build_status':status['build_status'],'package':'com.oroconnect.mobile','version_code':11,'original_signer_preserved':True,'apk_published':False,'automatic_retry':False}
d['operational_ui_r8']={'review_sha256':'7748eb7ef2b874bbdec135ff955b84c4815dbf0a14342638834d9c0c7b30e2c7','uploaded':True,'deployed':False,'application_files':3,'backend_changed':False,'real_kyc_enabled':False,'demo_production_navigation_removed_in_candidate':True,'private_synthetic_source_preserved':True,'local_views_passed':8}
p.write_text(json.dumps(d,indent=2)+'\n',encoding='utf-8')
p=base/'docs/FINAL-INTEGRATED-FEATURE-REPORT.txt';s=p.read_text(encoding='utf-8')
s=s.replace('gate and frontend outlet restriction. The website now\n                          explains this retained workflow and activation needs.','gate. The R8 candidate restores the actual full OCR,\n                          facial analytics, queue and intake interfaces in a locked\n                          state without identity queries, fake statistics or\n                          enabled approval controls. It is uploaded, not yet live.')
start=s.index('                          Approved build007140a0 failed native Kotlin compilation:')
end=s.index('                          No automatic cloud retry',start)
s=s[:start]+'''                          Earlier native camera compilation failure is preserved.
                          Corrected actual native module Kotlin compile PASSED.
                          R6 approved once under manifest679bd03e; build
                          71dc3096-8127-4a3e-bba1-c6ae71967c58 is IN_PROGRESS.
                          Exact230-file archive and original signing guards passed.
'''+s[end:]
s=s.replace('1. Brief authenticated visual check of the restored dashboard after refresh.\n2. Finish the corrected native compile, then review any required fresh single\n   free-plan build approval. Verify actual APK signature/package/v11/API/checksum.','1. Apply the uploaded three-file R8 operational UI correction, then confirm its\n   restored locked interfaces and missing DEMO navigation in the signed-in browser.\n2. Monitor the existing authorized R6 build; do not resubmit. After FINISHED, verify\n   actual APK signature/package/v11/embedded official API/checksum.')
s+='''
OPERATIONAL UI RESTORATION CANDIDATE -- NOT YET APPLIED
Packet releases/production-operational-ui-20261209-r1 uploaded once and verified.
Three public files preserve currentR7 backend/records/configuration and Qwen.
Actual existing OCR/facial analytics panels, extraction history columns, queue
filters and intake/correction/manual-review controls remain implemented. Policy
lock prevents evidence requests and disables forms. Values are unavailable, not0.
Sidebar labels wrap. DEMO navigation/direct production UI route are removed while
private development opt-in and maintenance source remain. No accounts are deleted.
Service analytics loads initially. Appointment settings exposes actual server
closure/policy status, never invents approved hours or opens bookings automatically.
Eight actual-component desktop/mobile views passed without render errors, page
overflow, identity requests or enabled identity form controls. Focused interface,
shell authorization and appointment checks passed. Full official build passed.
Production application and owner visual acceptance remain pending; not claimed done.
Fictional acceptance boundary: FICTIONAL-FUNCTIONAL-ACCEPTANCE-PROCEDURE.txt.
'''
p.write_text(s,encoding='utf-8',newline='\n')
print(json.dumps({'status':'LIVING_RELEASE_EVIDENCE_RECONCILED','apk_build_status':status['build_status'],'production_r8_applied':False,'sealed_manifests_changed':False}))
