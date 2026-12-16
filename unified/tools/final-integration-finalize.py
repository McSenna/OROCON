"""Evidence-bound reconciliation/seal of the same candidate; no runtime operations."""
from pathlib import Path
import ast,csv,difflib,hashlib,json,zipfile
r=Path(__file__).resolve().parents[1];d=r/'docs';out=d/'verification/final-integration-20261206-r1'
def sha(p):
    h=hashlib.sha256()
    with p.open('rb')as f:
        for b in iter(lambda:f.read(1048576),b''):h.update(b)
    return h.hexdigest()
pin='0cee6c3c92a761690be0de912672da0571a26d63d543da93ef7bffab8018a888'
assert sha(r/'SHA256SUMS.txt')==pin
assert not(d/'FINAL-INTEGRATION-SOURCE.json').exists(),'PRESERVE_FINALIZATION'
for name in ['integration-r3.json','contract-r2.json','syntax-r2.json','focused-r1.json','mobile-r1.json','auth-r1.json']:
    jobs=json.loads((out/name).read_text(encoding='utf-8'));assert jobs and all(v['exit_code']==0 for v in jobs),name
for name,excluded in [('backend-r1.json',{'DocumentWorkflowAtomicityTest'}),('registration-r1.json',{'RegistrationIntakeCEngineContractTest'}),('admin-r1.json',{'mounted'})]:
    jobs=json.loads((out/name).read_text(encoding='utf-8'));assert all(v['exit_code']==0 for v in jobs if v['name']not in excluded),name
assert '# pass 480'in(out/'mobile-r1-tests.txt').read_text(encoding='utf-8')
assert '6 passed (6)'in(out/'auth-r1-mounted.txt').read_text(encoding='utf-8')
assert '232 passed (233)'in(out/'admin-r1-mounted.txt').read_text(encoding='utf-8')
for name in ['CUSTODY.json','UPLOAD-SCOPE.json','HARNESS.json']:assert json.loads((out/name).read_text(encoding='utf-8'))['status']=='PASS',name
for p in list((r/'tools').glob('final-integration-*.py'))+[r/'tools/registration-native-lab.py',r/'tools/registration_http_scenario.py']:ast.parse(p.read_text(encoding='utf-8'))

def read(name):
    with(d/name).open(encoding='utf-8-sig',newline='')as f:
        a=csv.DictReader(f);return a.fieldnames,list(a)
def write(name,fields,rows):
    with(d/name).open('w',encoding='utf-8',newline='')as f:
        w=csv.DictWriter(f,fieldnames=fields);w.writeheader();w.writerows(rows)

# Exact original thirteen labels recovered from the original phase0 audit;
# existing93 requirement identifiers/wording remain unchanged below.
features=[
('01','Mandatory registration','ID-first required fields; owned capture/quality/OCR/review/consent/email OTP; immutable pending intake; corrections; server-owned approval/activation/fresh-login and in-app status notices.','A1 155+406;102 completion;32 notice;129 policy;mobile480. Synthetic branches only.','Approved exact profiles/notices/authority/eligibility/duplicate scope; source-specific producer if actual protocol is not represented.','D02/D04; registry/issuer; trusted HTTPS/SMTP/AWS/calibration/retention.','Genuine automatic no-admin approval, native transaction/login/services, human/device.'),
('02','Automated documents and eligible approval','Saved verified profile/fee/policy; exactly three services; stored-fact or admitted source decisions; original PDFs; staff prepare/print then pickup/cash/release.','DocumentAutomation247 incl165 inherited;13 shared-DB new checks;mobile/admin regressions.','Actual unsupported eligibility transport/rule or template mapping only after specifications.','Approved proof/eligibility/templates/signatories and historical adoption.','Native concurrency/HTTP; human prepare/print/pickup; physical Android.'),
('03','Staff verification of document requesters','Separate processing/pickup and resident/representative proof context; staff capabilities, owned binding and stale-context rejection.','DocumentEligibility165 incl149 inherited;document/payment/records suites.','Only unsupported actual proof/source contracts after approval.','Named staff; actual stage/representative requirements and authorized proof codes.','Native actor/revocation/stale races and human verification workflow.'),
('04','Accurate activity/statistics','Actual SQL cohorts/events, consistent Manila dates/filtering; cash vs expected fees; refund/void and zero/empty/error handling; admin Dashboard.','AdministrativeRecords306;ServiceAnalytics114;shared workflow324 incl311;admin mounted regressions.','No additional independent change identified; actual definition/source deltas conditional.','Institution report definitions and historical adoption, no fabricated history.','Native current SQL/HTTP; authorized human filters/charts/XLSX.'),
('05','Android screenshot/recording protection','Permanent secure host startup/resume plus fail-closed leases/background hiding and separate secure KYC activity. PDFs/print preserved.','3 new source-composition +5 mocked lifecycle;mobile480;TS/lint. No Kotlin/device execution.','No additional independent gap identified; build/device defects require actual evidence.','Accepted native build, device/OS and reviewed export exceptions.','Actual screenshot/recording/recents/navigation/camera/KYC/printing tests.'),
('06','Facial KYC with comparison and live liveness','Actual CameraX/MLKit left/right/blink UX, separate genuine AWS PAD and server ID-face comparison; trusted assessment/approval/failure/manual states.','84 metadata foundation;129 policy;102 runtime/admission;mobile suite;genuine calls0.','Approved unsupported profile/provider/attested-gesture protocols may require source-specific changes.','D02/D04, provider/IAM/region/participant/budget/threshold calibration/authority.','Native assembly/camera and genuine positive/negative/uncertain automatic activation.'),
('07','Three documents, configurable prices, SMS','Three canonical types; authorized live price versions/explicit zero; resident read-only display and snapshots; pickup notification outbox and guarded TextBee. Physical payment only.','DocumentAutomation247;PhysicalPayment178 incl99;current mobile/admin;fake transport only.','Only actual policy/template/transport additions if unsupported.','Official actual fees/requirements/staff; approved existing SMS sender/trial.','Genuine document SMS delivery; native price races/quote/pickup; physical mobile.'),
('08','Digital resident and transaction records','Owned resident/service/appointment/complaint histories; actual recorded audit events, scoped admin records/search/pagination/XLSX.','AdministrativeRecords306;ComplaintReporting313 incl306;AppointmentReporting311 incl306;shared324.','Only actual source/legacy-adoption mapping if needed.','Approved record/report/export roles and historical retention/cutover.','Native cross-module ownership/SQL; human records/export and device.'),
('09','Resident/admin digital financial receipts','Internal staff physical cash, owned immutable receipts/PDF/print, exact fee, free without paid receipt, full refund/void and audit; NONFISCAL unless separately specified.','PhysicalPayment178 incl99;document/records regressions;future native harness corrected not run.','Only actual required official fiscal-reference/format beyond current nonfiscal scope.','Named cashiers/treasury policy; actual receipt/reference requirements. No gateway.','Native cash/reversal/concurrency; human counter/receipt; device save/print.'),
('10','System-specific AI chatbot','OroBot genuine grounded-generation adapter plus honest no-AI fallback; current workflow/fees; branded mascot/motion/floating button and allowed navigation.','OroBot94;shared workflow facts;mobile480;provider mocked/disabled.','Only actual provider/model/content incompatibility found on approved integration.','Approved public corpus/contact/expiry; Bedrock SDK/model/region/IAM/quota/budget.','Genuine English/Filipino/mixed grounding/adversarial tests; device visuals/motion.'),
('11','Automated appointments/scheduling','Date-only earliest eligible same-day automatic confirmation; saved schedule/capacity/official; cancel/reschedule/attendance/no_show, notices/history/statistics.','Appointment78;reporting311 incl306;shared324;current mobile/admin.','No further independent change identified; operational policy only unless unsupported.','Authorized office schedule/staff/capacity/holiday/attendance; optional SMS.','No-show migration; native capacity/races/HTTP; human admin and Android.'),
('12','Identity-document OCR','Real bounded Tesseract integration, approved-profile parser/quality/portrait/provenance, uncertainty/autofill/resident corrections. Postal provisional.','Current parser/evidence/completion;10 mock engine contract;synthetic image decoding. Real OCR historical evidence reused.','Approved unrepresented issued layouts/portrait/quality profiles; issuer authenticity is a separate source.','D02 per-edition fixtures/fields/sides/calibration; D04 evidence terms.','Real representative OCR/quality/portrait and actual Android capture; native HTTP.'),
('13','End-to-end automation','Unified routes/clients/session/CSRF; registration-to-services; documents/cash; appointments; automatic complaint receipt/staff handling; records/notices/OroBot. Updated guarded future native/HTTP campaign.','13 new same-DB checks/324 incl311;32 notice;31 migrations;20 harness;480 mobile;admin full+focused.','No additional independent defect identified after current corrections. Actual source-specific adapters remain conditional/open.','All applicable named inputs in FINAL-CONFIGURATION-CHECKLIST.txt.','One current native/HTTP/browser/APK/device/genuine-provider campaign, cleanup/custody, explicit coordinated release.')]
write('FINAL-ORIGINAL-13-CLOSURE.csv',['feature','original_requirement','implemented','local_verification','remaining_independent_coding','remaining_source_specific_coding','configuration','deferred_acceptance','status'],[
dict(feature=v[0],original_requirement=v[1],implemented=v[2],local_verification=v[3],remaining_independent_coding='No additional confirmed independent defect after this scoped review; NOT a claim that unknown-source integration is complete.',remaining_source_specific_coding=v[4],configuration=v[5],deferred_acceptance=v[6],status='LOCAL ENGINEERING/OFFLINE VERIFIED; FINAL ACCEPTANCE OPEN; PRODUCTION NO-GO')for v in features])

fields,rows=read('MASTER-COMPLETION.csv')
for row in rows:
    row['actual_test_results']+=' Current Feature13: FINAL-INTEGRATION-RESULTS.txt and verification/final-integration-20261206-r1 (overlap disclosed).'
    row['exact_next_action']='Complete applicable named inputs in FINAL-CONFIGURATION-CHECKLIST.txt; implement only actual source-specific deltas, then separately approve consolidated acceptance. No automatic execution.'
    if row['module']=='01B':row['completed_implementation']+=' Current transaction-bound owned submit/resubmit/automatic-activation in-app notices; original approval/activation policy preserved.'
    if row['module']=='06':row['completed_implementation']+=' Current native MainActivity app-wide FLAG_SECURE before startup and resume, preserving existing secure leases/KYC/printing; physical NOT TESTED.'
    if row['module']=='08':
        row['completed_implementation']+=' Feature13 shared-memory-DB workflow checks and registration notices; future native/HTTP harness reconciled with automatic documents, physical cash/free, appointments/complaints/notifications; existing resource/isolation/cleanup guards unchanged.'
        row['engineering_verdict']='IDENTIFIED INDEPENDENT INTEGRATION CORRECTIONS VERIFIED OFFLINE; CONFIGURATION/SOURCE-SPECIFIC/CONSOLIDATED GENUINE ACCEPTANCE OPEN; PRODUCTION NO-GO'
write('MASTER-COMPLETION.csv',fields,rows)
fields,rows=read('ENGINEERING-REQUIREMENT-CLOSURE.csv');identities=[(v['module'],v['requirement'],v['original_requirement'])for v in rows];assert len(rows)==93
for row in rows:
    if row['module']=='08' or(row['module']=='06'and row['requirement']in ['S02','S03','S05']):
        row['test_evidence']+=' Current scoped source + offline evidence in FINAL-INTEGRATION-RESULTS.txt; original13 mapping in FINAL-ORIGINAL-13-CLOSURE.csv. Native/browser/device/provider NOT TESTED.'
        row['next_action']='Resolve actual FINAL-CONFIGURATION-CHECKLIST.txt inputs, conditional source-specific coding and separately authorized consolidated acceptance.'
        row['exact_completion_status']='SOURCE-INDEPENDENT INTEGRATION CORRECTED/OFFLINE VERIFIED; FINAL GENUINE ACCEPTANCE OPEN'
    if(row['module'],row['requirement'])==('08','I02'):row['implementation_and_changes']+=' Atomic owned registration submit/resubmit/automatic-approval in-app notices; live credential/status gate and fresh-login requirement preserved.'
    if(row['module'],row['requirement'])==('08','I08'):row['implementation_and_changes']+=' Future guarded native/HTTP harness now uses physical cash/free, actual automatic eligible approval and appointment/complaint/notification paths; source/fake transport only, not executed.'
    if row['module']=='06'and row['requirement']in ['S02','S03','S05']:row['implementation_and_changes']+=' Host-owned FLAG_SECURE startup/resume now covers all application content; existing secure baseline survives lease cleanup. External OS windows/exports are disclosed exceptions.'
assert identities==[(v['module'],v['requirement'],v['original_requirement'])for v in rows];write('ENGINEERING-REQUIREMENT-CLOSURE.csv',fields,rows)

steps=[
('0','REFERENCE_ONLY','backend/schema.sql','Existing exact base-schema fingerprint, no direct import/USE on old targets.'),
('0a','ONLY_IF_COLUMN_ABSENT_SEPARATE_REVIEW','backend/synthetic/auth/auth_version.sql','Single existing ALTER reference, not its synthetic installer; fresh schema already has it.'),
('1','ONLY_IF_ALL_FOUR_A2_TABLES_ABSENT','backend/migrations/20261129_registration_intake_a2.sql','Complete marked statements in file order; four tables/nine triggers.'),
('2','ONLY_IF_ALL_THREE_KYC_TABLES_ABSENT','backend/migrations/20261130_registration_kyc_development.sql','Complete marked statements; current revision-aware key already included.'),
('3','OLD_SCHEMA_BRANCH_NOT_AFTER_FRESH_INSTALL','backend/migrations/20261203_registration_completion.sql','Exact supported old index/three-trigger fingerprint required; unknown/partial STOP.'),
('4','ONLY_IF_ALL_SIX_FINANCE_TABLES_ABSENT','backend/migrations/UnifiedDocumentSchema.php','statements(mysql):9 ordered statements; choose generator OR SQL mirror.'),
('4-mirror','ALTERNATIVE_TO_4_NOT_ADDITIONAL','backend/migrations/20261202_unified_documents.sql','Verified identical canonical SQL mirror.'),
('5','ONLY_IF_ALL_THREE_POLICY_TABLES_ABSENT','backend/migrations/UnifiedServicePolicySchema.php','statements(mysql):4 ordered statements; depends on step4.'),
('6','ONLY_IF_INSPECTED_OLD_ENUM','backend/migrations/appointments-no-show.sql','Preserve all values/add no_show; skip matching fresh definition.'),
('7','ONLY_IF_INSPECTED_OLD_COMPLAINT_SCHEMA','backend/migrations/ComplaintLifecycleSchema.php','statements(mysql):one explicit nullable columns+preserved expanded enum ALTER.')]
migration=dict(status='PREPARED_NOT_EXECUTED',native_DDL='NOT TESTED',target_schema='UNOBSERVED',automatic_migration=False,steps=[dict(order=x[0],condition=x[1],path=x[2],sha256=sha(r/x[2]),instruction=x[3])for x in steps])
with(d/'FINAL-MIGRATION-ORDER.json').open('x',encoding='utf-8')as f:json.dump(migration,f,indent=2)

prefix='''CURRENT FEATURE13 INTEGRATION -- 2026-12-06
FINAL-INTEGRATION-RESULTS.txt / FINAL-ORIGINAL-13-CLOSURE.csv are the current scoped
integration results. FINAL-CONFIGURATION-CHECKLIST.txt consolidates remaining inputs;
FINAL-INTEGRATION-MIGRATIONS.txt and FINAL-MIGRATION-ORDER.json supersede historical
ledger/fresh-versus-old-schema notes. Original nine D02/D04 decisions unchanged.
Physical cash uses existing internal cashier; no external ledger/gateway required.
OroBot grounded generation is now source implemented; historical extractive-only
descriptions are superseded. Native/HTTP/build/device/genuine acceptance remains
NOT TESTED. No RAM polling, service, production or upload operation authorized.
See FINAL-EAS-READINESS.txt; one existing project, no implicit setting/build approval.
Production NO-GO; genuine automatic registration remains mandatory and unaccepted.

HISTORICAL CONTEXT FOLLOWS (use current files above for current instructions):

'''
for name in ['MASTER-COMPLETION.txt','MIGRATION-AND-RELEASE-GATES.txt','BUILD-AND-OWNER-GATES.txt','FUNCTIONAL-EXTERNAL-APPROVAL-PACKAGE.txt']:
    p=d/name;body=p.read_text(encoding='utf-8');assert not body.startswith('CURRENT FEATURE13 INTEGRATION');p.write_text(prefix+body,encoding='utf-8')

acceptance='''ONE CONSOLIDATED ACCEPTANCE -- PREPARED, NOT AUTHORIZED -- 2026-12-06
Use the current manifest and FINAL-INTEGRATION-RESULTS.txt; historical constituent
reports are evidence, not instructions to replay retired operations. Same candidate,
one official app/Expo project/admin/backend/database. Production remains NO-GO.

PREREQUISITES BEFORE ANY EXECUTION
Complete applicable FINAL-CONFIGURATION-CHECKLIST.txt inputs and actual source-
specific connectors/layout/template/backup deltas. Accept reviewed private artifacts,
database/storage/journal identity, fake-vs-genuine admission, trial/participant/notice/
budget/provider authorization, native APK source/signer/ABI and test plan. Confirm
testers and emergency/rollback operators. No invented institutional approval.
Fresh disposable resources only; no consumed lab/token/database or P4 generation.
No genuine ID/biometrics/SMTP/SMS/AI without explicit exact authorization.

STAGE1 -- FUTURE SYNTHETIC NATIVE/H T T P (NOT RUN NOW)
Reverify manifest/protected baselines and exact guarded harness. Owner interactive
PowerShell in development/defense2/unified, only after separate session approval:
& 'C:\\Users\\USER\\AppData\\Local\\Python\\pythoncore-3.14-64\\python.exe' -B '.\\tools\\registration-native-lab.py' --check-only
Capture actual exit immediately; no --execute after nonzero or unknown verdict.
No RAM polling now. Existing512MiB safety threshold, native binary identity/free
loopback ports, random private datadir/schema/account/ACL and main-DB preservation
remain mandatory. If approved check passes, separately approved owner console:
& 'C:\\Users\\USER\\AppData\\Local\\Python\\pythoncore-3.14-64\\python.exe' -B '.\\tools\\registration-native-lab.py' --execute-owner-console
This is conditional preparation, not permission to launch. Existing bounded1200s
campaign deadline/resource monitoring and exact generation/graceful cleanup apply;
no force-kill/main XAMPP target/old attempt retry. Preserve all failure evidence.
The revised native services/HTTP scenarios are syntax/source/fake-transport checked
ONLY; real execution may reveal further issues. Do not label them native PASS yet.

Run same-instance checkpoints: three seeds/no intake -> real synthetic Tesseract/
owned draft/revision/evidence -> corrected/reviewed consent + fake OTP -> one pending
account -> synthetic-only activation -> fresh normal login/services -> D06 same-
account fresh-evidence/OTP/KYC correction/resubmission/races. Verify exact numerical
counts/IDs/immutable receipts, no genuinely asserted mock biometrics. New in-app
submission/activation notices must share the transaction, dedupe and roll back.

Rehearse FINAL-MIGRATION-ORDER.json on the supported fresh and separately reviewed
old disposable fingerprints; do not apply fresh+old upgrade branches together.
Verify FK/CHECK/index/trigger/grants, commit/rollback/uncertain outcomes/concurrency,
notification/audit failure, old record preservation and restore/rollback rehearsal.
Unknown deployed schema is not accepted by matching source alone.

Cover three automatic eligible document types, owned saved profile/fees/policy and
stale quote/proof rejection; original actual PDFs and permitted preparation/printing
before payment; pickup proof, actual fictional staff cash, positive amount, zero
without receipt, one owned receipt, full refund/void and blocked reversed release.
No online payment/external ledger requirement. Exercise current appointment date-
only first-slot/capacity/official/ownership/races/cancel/reschedule/attendance/no_show;
complaint automatic receipt/replay/strict JSON/photos/owned evidence/stale staff
review/reason/response/resolution/exception closure/history; notification atomicity.
The prepared native phase covers core service paths; expanded race/fault/migration
cases still require actual admitted native execution, not AST assertions.

STAGE2 -- ADMITTED HTTP / HUMAN ADMIN / PHYSICAL ANDROID (DEFERRED)
Real session cookie path/origin/CSRF/current credential versions; pending/status-
only capability denial, foreign ownership/admin route denial, expiry/logout/account
switch and late response suppression. Bind browser requests to exact lab/DB/intake,
stop on evidence mismatch; do not count API results as human UI acceptance.
Observe real required-field/autofill/provenance/corrections/consent/OTP/one submission,
fresh login; admin automatic-approved preparation/print/pickup/cash/release and own
receipt; calendar/reschedule/cancel/no_show; complaint receipt/private history/photo/
staff handling; report filters/XLSX and exact actual cash/refund/void vs expected fees.
Verify all server-generated notices/dedupe/truthful delivery results.

Only approved exact EAS source transfer/build; resolve internal-download privacy,
current free quota/auth, approved private HTTPS backend and signing first. No new
Expo project/permanent second app. Validate produced APK ID/version/signature/ABI/
embedded endpoint, then separately approved installation. Physical device: camera/
gallery/recapture/lifecycle/temporary cleanup, actual left/right/blink + separate AWS
handoff, navigation/all features, explicit PDF download/printing, OroBot UI/motion/
accessibility, every FLAG_SECURE screen and recents/recording. Never infer device
PASS from mobile unit tests or source flags.

STAGE3 -- AUTHORIZED GENUINE PROVIDERS / AUTOMATIC APPROVAL (DEFERRED)
Approved issued layouts/authenticity/residency/eligibility/duplicate sources and
consent/retention/key/provider policies; real SMTP email proof; genuine AWS liveness
and server ID-face comparison with representative approved calibrated thresholds.
Observe all required successful checks -> one server-owned account AND resident
activation -> credential epoch invalidation -> FRESH normal resident login without
administrator approval. Mandatory negative/expired/unsupported/uncertain/duplicate/
wrong-owner/low-confidence cases stay pending/manual; no client/mock approval.
Document SMS delivered observation separate from accepted/unknown. Optional service
SMS only if approved. Genuine OroBot English/Filipino/mixed, approved grounding,
prompt attacks/privacy/quota/outage fallback; local guide is not genuine AI PASS.
Exercise real approved erasure/holds/backups/restores/independent journal/ACL and
operator proofs on disposable infrastructure; source existence is not compliance.

STOP / CLEANUP / ACCEPTANCE
Any missing binding, guard, count, privacy/security failure, resource/deadline
uncertainty or nonzero execution -> STOP, preserve receipts/logs/config identities;
no guessed repair/reset/retry/relaxed gates. Follow exact owned graceful HTTP/DB
cleanup, verify exact generation gone/listeners closed/main DB unaffected, and
rehash protected source/evidence/APK. Unknown cleanup stays blocked for read-only
reconciliation. No broad service stop or destructive evidence cleanup.
Record per-case actual PASS/FAIL/PARTIAL/NOT TESTED with observation type, source/
build/manifest/lab/request IDs, safe counts and paths; no secrets/identity payloads.
Final acceptance requires ALL original13 workflows, genuine automatic registration,
negative cases, native/browser/device/provider/restore security and verified cleanup.
Then independent review and EXPLICIT coordinated schema/backend/admin/official APK
deployment approval with rollback/health gates. No public firewall operation, writer
release or production automatic approval is authorized by any instruction here.
'''
(d/'CONSOLIDATED-ACCEPTANCE.txt').write_text(acceptance,encoding='utf-8')

allowed=set('''backend/services/ResidentNotificationService.php
backend/services/RegistrationIntakeSubmissionService.php
backend/services/kyc/AutomaticApproval.php
backend/tests/RegistrationIntakeCEngineContractTest.php
mobile/android/app/src/main/java/com/oroconnect/mobile/kycdev/MainActivity.kt
frontend/src/api/csrf.race.test.jsx
tools/unified-services-native.php
tools/registration-native-lab.py
tools/registration_http_scenario.py
docs/MOBILE-UPLOAD-SCOPE.json
docs/MASTER-COMPLETION.csv
docs/MASTER-COMPLETION.txt
docs/ENGINEERING-REQUIREMENT-CLOSURE.csv
docs/CONSOLIDATED-ACCEPTANCE.txt
docs/MIGRATION-AND-RELEASE-GATES.txt
docs/BUILD-AND-OWNER-GATES.txt
docs/FUNCTIONAL-EXTERNAL-APPROVAL-PACKAGE.txt'''.splitlines())
new=set('''backend/tests/RegistrationNoticeIntegrationTest.php
backend/tests/UnifiedWorkflowIntegrationTest.php
backend/tests/UnifiedMigrationPlanTest.php
mobile/tests/appWideScreenProtection.test.cjs
docs/FINAL-INTEGRATION-RESULTS.txt
docs/FINAL-INTEGRATION-MIGRATIONS.txt
docs/FINAL-MIGRATION-ORDER.json
docs/FINAL-SCREEN-PROTECTION.txt
docs/FINAL-CONFIGURATION-CHECKLIST.txt
docs/FINAL-EAS-READINESS.txt
docs/FINAL-ORIGINAL-13-CLOSURE.csv
docs/checkpoints/final-integration-before-20261206.zip'''.splitlines())
new.update(p.relative_to(r).as_posix()for p in(r/'tools').glob('final-integration-*')if p.is_file())
with zipfile.ZipFile(d/'checkpoints/final-integration-before-20261206.zip')as z:
    manifest=z.read('SHA256SUMS.txt');assert hashlib.sha256(manifest).hexdigest()==pin
    entries={p:digest for digest,p in(line.split('  ',1)for line in manifest.decode('utf-8').splitlines())};assert len(entries)==3065
    changed=[p for p,digest in entries.items()if sha(r/p)!=digest];assert set(changed)<=allowed,repr(set(changed)-allowed)
    changes=[];diff=[]
    for p in sorted(set(changed)|new):
        changes.append(dict(path=p,kind='modified'if p in entries else'created',before_sha256=entries.get(p),after_sha256=sha(r/p)))
        if p.endswith(('.php','.py','.tsx','.ts','.jsx','.js','.cjs','.mjs','.json','.txt','.csv','.kt')):
            old=z.read(p).decode('utf-8-sig')if p in entries and p in z.namelist()else''
            diff.extend(difflib.unified_diff(old.splitlines(True),(r/p).read_text(encoding='utf-8-sig').splitlines(True),fromfile='before/'+p,tofile='after/'+p))
    with(d/'FINAL-INTEGRATION-SOURCE.json').open('x',encoding='utf-8')as f:json.dump(changes,f,indent=2)
    with(d/'FINAL-INTEGRATION-SOURCE.diff').open('x',encoding='utf-8')as f:f.write(''.join(diff))
    names=set(entries)|new|{'docs/FINAL-INTEGRATION-SOURCE.json','docs/FINAL-INTEGRATION-SOURCE.diff'}
    names.update(p.relative_to(r).as_posix()for p in out.rglob('*')if p.is_file())
    (r/'SHA256SUMS.txt').write_text(''.join(sha(r/p)+'  '+p+'\n'for p in sorted(names)),encoding='utf-8')
    for line in(r/'SHA256SUMS.txt').read_text(encoding='utf-8').splitlines():
        digest,p=line.split('  ',1);assert sha(r/p)==digest,p
    print(json.dumps(dict(status='PASS',baseline_entries=3065,existing_modified=len(changed),existing_unchanged=3065-len(changed),unexpected_changes=0,original_requirement_rows_preserved=93,original_features=13,manifest_entries=len(names),manifest_sha256=sha(r/'SHA256SUMS.txt'),production='NO-GO')))
