'use strict';
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const base=path.resolve(__dirname,'..'),stamp=Date.now(),dir='docs/verification/admin-complete-visual-20261209/';
const read=p=>JSON.parse(fs.readFileSync(path.join(base,p),'utf8'));
const write=(p,v)=>fs.writeFileSync(path.join(base,p),JSON.stringify(v,null,2)+'\n');
const backup=p=>fs.copyFileSync(path.join(base,p),path.join(base,dir+'BEFORE-RELEASE-REPAIR-'+stamp+'-'+path.basename(p)),fs.constants.COPYFILE_EXCL);
for(const p of ['docs/PRODUCTION-DEPLOYMENT-STATUS.json','docs/PRODUCTION-ISSUE-TRACKER.json','docs/FINAL-INTEGRATED-FEATURE-REPORT.txt','docs/PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt'])backup(p);
const acceptance=dir+'R10-AUTHENTICATED-OWNER-ACCEPTANCE.json';
if(!fs.existsSync(path.join(base,acceptance)))write(acceptance,{
 status:'OFFICIAL_ADMIN_COMPLETE_UI_ACCEPTANCE',current_frontend:true,
 pages:[
 {path:'/documents',heading_present:false,horizontal_page_overflow:false,fee_management_button_styled:true},
 {path:'/residents',heading_present:false,horizontal_page_overflow:false,transaction_refresh_styled_if_visible:true},
 {path:'/appointment-settings',heading_present:false,horizontal_page_overflow:false,recovered_schedule_notice_present:true,incorrect_closed_fallback_notice_absent:true},
 {path:'/barangay-officials',heading_present:true,horizontal_page_overflow:false,primary_button_styled:true,checkbox_labels_aligned:true},
 {path:'/verification-queue',heading_present:true,horizontal_page_overflow:false,policy_lock_present:true,enabled_processing_controls:0,unknown_pending_count_label_present:true},
 {path:'/registration-intake',heading_present:true,horizontal_page_overflow:false,policy_lock_present:true,enabled_processing_controls:0}],
 clicks_performed:0,write_requests_by_script:0,model_requests:0,credentials_printed:false,resident_values_printed:false,demo_navigation_absent:true,identity_records_requested:false,
 assessment:{heading_false_results:'AUDIT_SELECTOR_DEFECT_H1_ONLY; three existing page titles use H2, confirmed in source and prior actual rendered screenshots. No implementation defect inferred.',
 transaction_refresh:'Conditional style check does not prove the detail control was opened or tested.',full_functional_write_acceptance:false},
 source:'Sanitized owner browser reply; raw output retained accurately, assessment separate.'
});
const local='docs/verification/android-availability-20261209-r1/LOCAL-REGRESSION-RESULTS.json';
if(!fs.existsSync(path.join(base,local)))write(local,{status:'LOCAL_SOURCE_AND_BUILT_UI_CORRECTIONS_PASS_NOT_DEPLOYED',
 public_frontend_cases:30,strict_manila_time_checks:18,controller_containment_checks:42,built_page_views:4,
 image_check_limitation:'Mobile-home all-image flag is false; it includes a below-fold loading=lazy image. Existing image paths/CSS unchanged. Visible viewport artwork reviewed; no all-image-load claim.',
 backend_native_drivers_used:0,database_connections:0,provider_requests:0,eas_builds:0,production_changed:false});
const prep=read('releases/production-release-repairs-20261209-r1/PREPARATION.json');
const status=read('docs/PRODUCTION-DEPLOYMENT-STATUS.json');
status.last_reconciled_at=new Date().toISOString();
status.admin_complete_ui_r10.authenticated_acceptance={evidence:acceptance,corrected_controls_and_policy_locks:'PASS',page_overflow:false,heading_check_defect:'H1_ONLY_SELECTOR_MISCLASSIFIED_THREE_EXISTING_H2_TITLES',all_feature_writes_verified:false};
status.pending_release_repairs={...prep,status:'TESTED_REVIEWED_PACKET_PENDING_UPLOAD_AND_ROOT_APPLY',target_source_root:'/opt/oroconnect-official-release-20261209-r11',
 publication_notice:'Prepared: exact failed v11 no longer advertised for ordinary installation. Existing artifact/alias preserved. Not yet live.',
 scheduled_record_time:'Prepared: strict future Manila datetime-local parsing; no existing rows rewritten and no dispatch enabled.',
 visual_permission_timeout:'Tool approval review timed out twice before launch. Owner then ran the exact local script; four views passed.',
 local_regression_evidence:local};
status.next_administrator_action='Apply the reviewed R11 packet only after its private upload is verified. No production migration, model test or EAS build is requested.';
write('docs/PRODUCTION-DEPLOYMENT-STATUS.json',status);
const tracker=read('docs/PRODUCTION-ISSUE-TRACKER.json');
for(const issue of tracker.issues){
 if(issue.id==='ADMIN-COMPLETE-VISUAL'){issue.status='R10_PUBLIC_AND_OWNER_TARGETED_UI_ACCEPTANCE_PASS_FUNCTIONAL_ACCEPTANCE_PARTIAL';issue.verification='38 desktop/mobile screenshots and12 rechecks; owner six-page check confirmed controls, schedule notice, policy locks and DEMO absence with no overflow. Three h1-only heading failures are test-selector defects; no full workflow write acceptance.';}
}
for(const item of [
 {id:'PUBLIC-APK-AVAILABILITY',severity:'high',status:'SOURCE_CORRECTED_REVIEWED_R11_DEPLOYMENT_PENDING',root_cause:'Integrity-verified metadata still advertised the exact v11 artifact after owner-confirmed physical startup failure.',correction:'Known failed hash withdrawn from normal homepage/download installation links; accurate failure notice. Preserve artifact/alias. Later version metadata requires explicit PASSED runtime status.',verification:'30 frontend cases and4 actual built-page desktop/mobile views.',remaining:'Root application of reviewed R11; original Android crash unresolved.'},
 {id:'SCHEDULED-NOTIFICATION-TIME',severity:'medium',status:'SOURCE_CORRECTED_REVIEWED_R11_DEPLOYMENT_PENDING',root_cause:'Unqualified PHP DateTime depended on server timezone and accepted relative or normalized invalid calendar input.',correction:'Strict future Manila datetime-local parsing with explicit response timezone; no historical row rewrite or worker activation.',verification:'18 time checks across3 server zones plus42 controller containment/auth/persistence checks.',remaining:'Root application of R11. This does not resolve production scheduled dispatch.'}
]){const index=tracker.issues.findIndex(i=>i.id===item.id);if(index<0)tracker.issues.push(item);else tracker.issues[index]=item;}
for(const issue of tracker.issues){
 issue.module=issue.id;
 issue.confirmed_issue=issue.root_cause||issue.remaining||issue.evidence||issue.verification||issue.status;
 issue.required_correction=issue.correction||issue.next||issue.remaining||'Preserve accepted evidence; complete only outstanding functional acceptance.';
 issue.implementation_status=issue.status;
 issue.test_evidence=issue.verification||issue.evidence||issue.remaining||'See consolidated feature report for evidence limits.';
 issue.deployment_status=issue.id.startsWith('ANDROID-')||issue.id.startsWith('EXPO-')||issue.id==='NATIVE-CONFIG-SYNC'?'Published v11 unchanged; local corrections are not a corrected release.':issue.status.includes('R11')?'R11 pending; R10 remains live.':issue.status;
 issue.remaining_dependencies=issue.remaining||issue.next||'See module acceptance report; no inference from compilation or HTTP status alone.';
}
write('docs/PRODUCTION-ISSUE-TRACKER.json',tracker);
const reportPath=path.join(base,'docs/FINAL-INTEGRATED-FEATURE-REPORT.txt');let report=fs.readFileSync(reportPath,'utf8');
const marker='\nLATEST MASTER-PROMPT REPAIR UPDATE\n';report=report.split(marker)[0];
report+=marker+`R10 signed-in owner check confirmed corrected styles, schedule notice, identity
locks, unknown-count notice, DEMO absence and no overflow on six pages. Three false
heading flags came from the auditor checking only h1: these existing page titles
use h2. Source and prior rendered screenshots confirm them; no page fix inferred.
The conditional resident refresh check does not establish that its modal was tested.

Prepared R11 four-file repair: accurate failed-v11 availability notice and strict
future Manila schedule-record parsing. Tests:30 public UI cases,4 rendered desktop/
mobile views,18 time cases and42 controller containment checks. No provider calls,
database connection/write, APK build or production change by local validation.
Mobile-home all-image flag includes below-fold lazy artwork; visible artwork and
unchanged assets reviewed, but no blanket all-image-loading acceptance claimed.
R11 is not yet deployed. Existing v11 remains downloadable directly until the
reviewed routing update; the APK itself will be retained for diagnosis. The crash
cause remains unconfirmed and no v12 build approval has been requested.

Scheduled production dispatch is still a confirmed implementation gap. The time
parser fix does not enable delivery or migrate historical pending schedules.
No old worker, synthetic dispatcher or postponed SMS service was enabled.
Review: releases/production-release-repairs-20261209-r1/RUN-SHEET.txt
`;
fs.writeFileSync(reportPath,report);
const manifest='docs/PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';
const entries=new Set(fs.readFileSync(path.join(base,manifest),'utf8').trim().split(/\r?\n/).map(l=>l.slice(66)));
for(const p of [acceptance,local,'tools/reconcile-release-repair-progress.cjs','tools/prepare-release-repairs.py','tools/validate-release-repairs.py',
 'tools/build-official-android-availability-website.cjs','tools/read-r10-availability-admission.py','tools/visual-android-availability.cjs',
 'frontend/src/public/androidRelease.js','frontend/src/public/useAndroidRelease.js','frontend/src/public/AndroidRelease.race.test.jsx',
 'frontend/src/pages/LandingPage.jsx','frontend/src/pages/DownloadPage.jsx','backend/controllers/NotificationController.php','backend/services/ScheduledNotificationTime.php',
 'backend/tests/ScheduledNotificationTimeTest.php','backend/tests/ScheduledNotificationContainmentTest.php',
 'docs/verification/android-availability-20261209-r1/RESULT.json','docs/verification/official-local-integration-20261208-r1/R10-AVAILABILITY-ADMISSION.json',
 'releases/production-release-repairs-20261209-r1/REVIEW-SHA256SUMS.txt','releases/production-release-repairs-20261209-r1/PREPARATION.json','releases/production-release-repairs-20261209-r1/LOCAL-VALIDATION.json'])entries.add(p);
entries.delete(manifest);
fs.writeFileSync(path.join(base,manifest),[...entries].sort().map(p=>crypto.createHash('sha256').update(fs.readFileSync(path.join(base,p))).digest('hex')+'  '+p).join('\n')+'\n');
console.log(JSON.stringify({status:'MASTER_REPAIR_PROGRESS_RECONCILED',issues:tracker.issues.length,manifest_entries:entries.size,production_changed:false,eas_builds:0}));
