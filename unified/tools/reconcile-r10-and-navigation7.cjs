'use strict';
// Reconcile current evidence only; never rewrite sealed release manifests.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const base=path.resolve(__dirname,'..'),stamp=Date.now();
const evidence='docs/verification/android-runtime-crash-20261209/';
const read=p=>JSON.parse(fs.readFileSync(path.join(base,p),'utf8'));
const write=(p,v)=>fs.writeFileSync(path.join(base,p),JSON.stringify(v,null,2)+'\n');
const backup=p=>fs.copyFileSync(path.join(base,p),path.join(base,evidence+'BEFORE-R10-'+stamp+'-'+path.basename(p)),fs.constants.COPYFILE_EXCL);
const publicReceipt='docs/verification/admin-complete-visual-20261209/PUBLIC-R10-EXACT-READBACK.json';
const pub=read(publicReceipt),js=read(evidence+'NAVIGATION7-RELEASE-JS-NESTED-DEPENDENCY-CHECK-RESULT.json');
if(pub.status!=='PUBLIC_COHERENT_UI_EXACT_READBACK_PASS'||!pub.files.every(f=>f.matches)||js.exit_code!==0)throw Error('EXACT_NEW_ACCEPTANCE_EVIDENCE_REQUIRED');
for(const p of ['docs/PRODUCTION-DEPLOYMENT-STATUS.json','docs/PRODUCTION-ISSUE-TRACKER.json','docs/FINAL-INTEGRATED-FEATURE-REPORT.txt','docs/PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt'])backup(p);
const owner='docs/verification/admin-complete-visual-20261209/OWNER-R10-DEPLOYMENT-RECEIPT.json';
if(!fs.existsSync(path.join(base,owner)))write(owner,{
 status:'OWNER_REPORTED_DEPLOYED_EXIT_ZERO_AUTHENTICATED_ACCEPTANCE_PENDING',
 review_sha256:'37a82d028dfc8ec4dd95ce32777b24ef70e8419afc676707efd0185bbd3f01e1',
 markers:['ADMIN_COMPLETE_UI_SOURCE_VERIFIED_STAGED_NO_DATABASE','ADMIN_COMPLETE_UI_CORRECTIONES_DEPLOYED_PRESERVED_DATABASE_AUTHENTICATED_RECHECK_PENDING'],
 OFFICIAL_ADMIN_COMPLETE_UI_EXIT_CODE:0,source_root:'/opt/oroconnect-official-release-20261209-r10',
 database_writes:0,backend_changed:false,apk_changed:false,model_changed:false,source:'Owner administrator console reply; public exact readback recorded separately'
});
const state=read('docs/PRODUCTION-DEPLOYMENT-STATUS.json');
state.status='OFFICIAL_WEB_R10_PUBLIC_EXACT_PASS_ANDROID_V11_RUNTIME_FAIL';
state.last_reconciled_at=new Date().toISOString();
state.post_deployment_audit.active_source_root='/opt/oroconnect-official-release-20261209-r10';
state.next_administrator_action='Refresh signed-in R10 and perform the six-page read/DOM visual acceptance. No root command or EAS build is requested. Physical Android access remains unavailable.';
state.admin_complete_ui_r10={status:'OWNER_DEPLOYED_PUBLIC_EXACT_MATCH_AUTHENTICATED_VISUAL_PENDING',
 source_root:state.post_deployment_audit.active_source_root,review_sha256:'37a82d028dfc8ec4dd95ce32777b24ef70e8419afc676707efd0185bbd3f01e1',
 public_evidence:publicReceipt,local_real_component_views:19,desktop_mobile_screenshots:38,correction_recheck_screenshots:12,
 render_exceptions:0,page_overflow:0,backend_changed:false,database_writes:0,model_requests:0,apk_changed:false};
state.android_runtime_investigation.navigation='Pinned navigation v7 applied locally; React/RN/screens/safe-area native versions unchanged. Strict dependency graph, 46 peer edges, TypeScript and 21 targeted cases passed. Compatibility correction is not established as the physical crash cause.';
state.android_runtime_investigation.local_release_js_export={status:js.status,seconds:js.seconds,job_memory_max_bytes:js.job_memory_max_bytes,
 evidence:evidence+'NAVIGATION7-RELEASE-JS-NESTED-DEPENDENCY-CHECK-RESULT.json',native_startup_verified:false};
state.android_runtime_investigation.metro_local_dependency_resolution='Canonical junction roots indexed; corrected navigation graph selected explicitly; normal nested dependency resolution retained. Four cache/resolution checks and actual Hermes export pass. Clean physical node_modules retains Expo defaults.';
state.android_runtime_investigation.doctor='17/18 before navigation dependency correction. Icon and unsupported Metro key corrected; intentional maintained-native synchronization warning documented. This is not a new post-navigation Doctor result.';
state.scheduled_notifications={status:'SCHEDULE_RECORD_STORAGE_ONLY_PRODUCTION_DISPATCH_UNAVAILABLE',
 evidence:['backend/controllers/NotificationController.php','backend/cron/process_scheduled_notifications.php'],
 retired_worker_not_enabled:true,synthetic_ledger_not_activated_in_production:true,
 remaining:'Production dispatcher and provider acceptance/duplicate-delivery safeguards require implementation and controlled validation. Saving a schedule is not delivery.'};
write('docs/PRODUCTION-DEPLOYMENT-STATUS.json',state);
const tracker=read('docs/PRODUCTION-ISSUE-TRACKER.json');
tracker.production_source='R10_OWNER_DEPLOYED_PUBLIC_EXACT_MATCH';
for(const issue of tracker.issues){
 if(issue.id==='ANDROID-NAVIGATION'){issue.status='LOCAL_COMPATIBILITY_CORRECTION_BUNDLED_NATIVE_RUNTIME_PENDING';issue.correction=state.android_runtime_investigation.navigation;}
 if(issue.id==='ADMIN-COMPLETE-VISUAL'){issue.status='COHERENT_CORRECTION_DEPLOYED_AUTHENTICATED_RECHECK_PENDING';issue.correction='19 route components reviewed; document/resident buttons, officials/intake headers, checkboxes, schedule notice and unknown locked verification badge corrected.';issue.verification='38 desktop/mobile screenshots and 12 correction rechecks; no render exceptions/page overflow. Owner deployed R10, exact public HTML/JS/CSS pass. Functional writes are not accepted by screenshots.';}
}
if(!tracker.issues.some(i=>i.id==='SCHEDULED-NOTIFICATION-DELIVERY'))tracker.issues.push({id:'SCHEDULED-NOTIFICATION-DELIVERY',severity:'high',status:'CONFIRMED_UNAVAILABLE_PRODUCTION_DISPATCH',
 root_cause:'Only schedule record persistence is enabled. The legacy worker is retired; ledger dispatcher is synthetic-maintenance-only.',
 remaining:state.scheduled_notifications.remaining,production_worker_enabled:false});
write('docs/PRODUCTION-ISSUE-TRACKER.json',tracker);
const report=`OROCONNECT OFFICIAL PRODUCTION -- CURRENT MODULE ACCEPTANCE, 9 DECEMBER 2026

Website: https://oroconnect.tech
API: https://oroconnect.tech/api/index.php
Database: existing oro_live_v2
Active source: /opt/oroconnect-official-release-20261209-r10

VERDICT
The restricted official website remains deployed. R10 was applied by the owner
with exit code 0; public HTML/JavaScript/CSS exactly match the reviewed packet.
Android is NOT ACCEPTED: signed v11 installs but the owner reports startup crashes.
Physical-phone crash cause remains unconfirmed. No replacement cloud build has
been submitted, and no version-12 candidate is sealed or approved. Source,
compilation, screenshots and HTTP 200 do not establish end-to-end acceptance.

MODULE-BY-MODULE RESULTS

Dashboard / service analytics: prior LIVE READ/RENDER PASS retained.
Actual consistent database aggregates, contract, seven charts per route, positive
chart dimensions and zero dimension warnings passed R9 owner acceptance. R10
retains them. Period/date filters, recent document requests/appointments, cards,
charts and print UI are present. Actual print/export output and all filter
combinations remain functionally unverified; no statistics were invented.

Residents: LIVE LIST READ PASS; CRUD, dialogs and export acceptance pending.
Actual masterlist/filter/detail/history/transaction interfaces retained. R10 fixes
the transaction refresh control styling. No genuine resident was changed for tests.

Appointments: LIVE RECOVERED AVAILABILITY PASS; transaction tests pending.
Preserved Monday-Saturday 08:00-17:00, 30-minute slots, single-overlap exclusion,
18 default slots, Sunday closure and the dated 09:30 override passed. R10 corrects
the misleading editor notice and checkbox layout without writing settings. Newer
explicit policies retain priority. Extra holiday/break/daily quota policies were
not found or invented. Booking, concurrency, rescheduling, cancellation and
device/admin synchronization require an authorized fictional transaction fixture.

Appointment announcements / officials / general announcements: live reads and
implemented UI retained; functional writes pending. R10 aligns officials headings,
buttons and checkboxes. Officials directory is not staff account authorization.

Document requests: LIVE QUEUE READ PASS; missing-policy actions RESTRICTED.
Queue/search/details/history/walk-in/PDF/status interfaces retained. R10 styles
the existing fee-management control. Business Clearance, Barangay Certification
and Certificate of Indigency are preserved. Eligibility, issuance, preview/PDF
and processing acceptance remain pending, subject to genuine approved policy.

Document types / fees / receipts: CONFIGURATION AND APPROVAL REQUIRED.
Existing types and fee-status reads passed. No actual fees/free declarations,
requirements, reviewer/cashier assignments or approval reference are available.
No financial permission or account verification state was changed. Type, fee,
receipt and reconciliation interfaces remain; restricted writes stay locked.

Complaints: LIVE LIST READ PASS; lifecycle/image/notification tests pending.
Filters, revision-bound responses/status, secure images and handling history
remain. No complaint or resident record was created merely to demonstrate success.

OCR / facial analytics / verification queue / registration intake:
IMPLEMENTED INTERFACES; INSTITUTIONAL POLICY LOCK RETAINED.
The four real interfaces, tables, filters, statuses, review/evidence controls and
history remain. R8 owner DOM checks passed: no enabled processing controls or
identity requests. R10 improves headers/disabled styling and replaces the unknown
locked Pending Review count with a dash, not a fabricated zero. Current signed-in
R10 appearance acceptance is pending. Real biometric evidence remains restricted.
Genuine Tesseract, YuNet, SFace, encrypted evidence and manual review are retained;
prior authorized fixture evidence reused. No random facial scores, automatic
approval, paid AWS dependency or validated anti-spoofing claim was introduced.

Registration / authentication / Gmail OTP: administrator web login and Gmail OTP
previously PASSED. Mobile resident registration, OTP, recovery and session flows
are implemented but not runtime accepted while Android startup fails. Real KYC
activation requires legitimate privacy/identity-review/staff approvals.

Notifications: live history/recent/analytics reads PASSED; provider delivery,
transaction notifications and retries require separate authorized acceptance.
Scheduled Notifications: ACTUAL REMAINING TECHNICAL GAP. Only schedule record
storage is available. Legacy production dispatch is retired; the ledger dispatcher
is synthetic-maintenance-only. A saved schedule is not a delivered notification.
Do not enable the old worker or run a synthetic installer on production.

Activity logs: LIVE LIST/SUMMARY READ PASS; filter/export and action-linked audit
acceptance pending. Existing security restrictions retained.

Staff management: existing permissions preserved. A dedicated staff-permission
management page is absent in both compared implementations. The officials page
must not be represented as an account-permission editor; no staff was invented.

OroBot: genuine deployed Qwen application response PASSED, provider_used=true,
mode=ai_grounded_conversation, answer and public sources present. Accepted evidence
reused; no benchmark repeated. Existing CPU/RAM/swap/pressure safeguards retained.
Android OroBot and device UX remain pending native application acceptance.

DEMO: removed from normal production navigation and direct operational access.
Private synthetic functionality retained; genuine/normal linked accounts untouched.

ANDROID CORRECTION STATUS
Original signed v11 SHA256:
a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925
Package com.oroconnect.mobile; original signer:
f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b
Stable download remains /downloads/OroConnect.apk. Public metadata and anonymous
HEAD still identify that exact 76,220,255-byte artifact. This proves publication,
not application stability. Owner download/install passed; launch failed.

Local square branded icon, Metro config and native scheme/theme corrections are
applied; 23 configuration checks passed. Expo Doctor was 17/18 before navigation
correction, with the maintained-native synchronization warning documented. Custom
CameraX/MLKit/Guava/native capture, security controls and signing identity retained.
Unsupported native-stack6/screens4 pairing corrected locally to pinned navigation7;
strict peer graph, 46 peer edges, TypeScript and 21 targeted cases passed. Actual
Hermes release JS export passed after fixing local junction/nested dependency
resolution (4 targeted cache/resolver checks). This is not native startup proof.
Exact ARM-only v11 emulator testing hit an x86 ARM-translator failure, not proven
phone cause. Local native diagnostic compile is constrained by 4 GiB host RAM.
No production VPS resources, production signing key or new EAS build were used.

VISUAL AND DATABASE EVIDENCE
19 actual admin route components mounted under read-only fictional fixtures.
38 desktop/mobile screenshots plus 12 correction rechecks: no render exception
or horizontal page overflow. These are local visual tests, not live write tests.
R10 public files match exactly; authenticated visual acceptance is pending.
Database evidence reused: 71 foreign keys / zero orphans; 77 unique indexes / zero
duplicate groups. Verified backups/restoration and completed migration preserved.

ESSENTIAL REMAINING ACCEPTANCE
1. Private signed-in R10 visual checks; actual print/export and authorized writes.
2. Actual native Android crash diagnosis and startup; then a tested version-12
   candidate, ONE approved free-plan build, original signer/hash and device tests.
3. Authorized fictional resident fixture with proven analytics exclusion/cleanup
   before production booking, complaint, notification or registration test writes.
4. Production scheduled-delivery implementation and controlled provider acceptance.
5. Genuine institutional identity/privacy/staff approvals and document policies.
No real records, DEMO login restrictions or permissions are to be altered to obtain
a passing test. The project is not declared fully operational.

CURRENT EVIDENCE
docs/PRODUCTION-ISSUE-TRACKER.json
docs/verification/admin-complete-visual-20261209/r6/RESULT.json
docs/verification/admin-complete-visual-20261209/r7/RESULT.json
docs/verification/admin-complete-visual-20261209/PUBLIC-R10-EXACT-READBACK.json
docs/verification/android-runtime-crash-20261209/NAVIGATION7-RELEASE-JS-NESTED-DEPENDENCY-CHECK-RESULT.json
Prior owner receipts remain in docs/verification/official-local-integration-20261208-r1.
`;
fs.writeFileSync(path.join(base,'docs/FINAL-INTEGRATED-FEATURE-REPORT.txt'),report);
const manifest='docs/PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';
const paths=new Set(fs.readFileSync(path.join(base,manifest),'utf8').split(/\r?\n/).filter(Boolean).map(line=>line.slice(66)));
for(const p of [owner,publicReceipt,'tools/reconcile-r10-and-navigation7.cjs','tools/LIVE-ADMIN-COMPLETE-UI-ACCEPTANCE.browser.js',
 'tools/check-mobile-release-js.py','tools/verify-mobile-dependency-peers.cjs','tools/apply-tested-navigation7-local.py','tools/prepare-navigation7-source-check.py',
 'mobile/metro.config.js','mobile/package.json','mobile/package-lock.json','mobile/tests/unifiedMetroCache.test.cjs',
 'frontend/src/test/CompleteAdminRoutes.race.test.jsx','tools/build-official-admin-complete-correction.cjs','tools/prepare-admin-complete-correction.py','tools/validate-admin-complete-correction.py',
 'docs/PRODUCTION-ISSUE-TRACKER.json','docs/verification/admin-complete-visual-20261209/r6/RESULT.json','docs/verification/admin-complete-visual-20261209/r7/RESULT.json',
 evidence+'LOCAL-NAVIGATION7-APPLY-RESULT.json',evidence+'NAVIGATION7-SOURCE-TYPECHECK-RESULT.json',evidence+'NAVIGATION7-RELEASE-JS-NESTED-DEPENDENCY-CHECK-RESULT.json',
 'releases/production-admin-complete-20261209-r1/REVIEW-SHA256SUMS.txt','releases/production-admin-complete-20261209-r1/LOCAL-VALIDATION.json'])paths.add(p);
paths.delete(manifest);
const lines=[...paths].sort().map(p=>{
 if(p.includes('..')||path.isAbsolute(p)||p.includes('.build-private'))throw Error('INVALID_LIVING_MANIFEST_ENTRY');
 return crypto.createHash('sha256').update(fs.readFileSync(path.join(base,p))).digest('hex')+'  '+p;
});
fs.writeFileSync(path.join(base,manifest),lines.join('\n')+'\n');
console.log(JSON.stringify({status:'R10_AND_LOCAL_NAVIGATION_PROGRESS_RECONCILED',issues:tracker.issues.length,manifest_files:lines.length,
 android_native_startup:'UNCONFIRMED',eas_builds:0,production_changes_by_this_script:0}));
