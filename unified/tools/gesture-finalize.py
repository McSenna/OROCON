"""Seal this source checkpoint once; verify preservation and actual offline evidence."""
from pathlib import Path
import hashlib,json,csv,os,zipfile,difflib,ast
R=Path(__file__).resolve().parents[1];D=R/'docs';PIN='99ab2278f82a53dca7e1d70dcffa7f52f37575a9287b480930618afaafe45a57'
def sha(p):
    with p.open('rb')as f:return hashlib.file_digest(f,'sha256').hexdigest()
def dump(p,v):
    with p.open('x',encoding='utf-8')as f:f.write(json.dumps(v,indent=2)+'\n')
def table(p,rows):
    with p.open('w',encoding='utf-8',newline='')as f:
        w=csv.DictWriter(f,fieldnames=list(rows[0]));w.writeheader();w.writerows(rows)
assert not(R/'CHECKPOINT-GESTURES-20261204.json').exists(),'ALREADY_SEALED'
assert sha(R/'SHA256SUMS.txt')==PIN
archive=D/'checkpoints/gestures-before-2138-20261204.zip'
assert sha(archive)=='f0dcead458400ad37e2fba9f33a1fc3d797a9a6e3dc83c473fa49426b281eba2'
with zipfile.ZipFile(archive)as z:
    assert z.testzip()is None
    before={n:z.read(n)for n in z.namelist()}
old={n:h for h,n in(x.split('  ',1)for x in before['SHA256SUMS.txt'].decode('utf-8').splitlines())};assert len(old)==2138
for n,h in old.items():assert (hashlib.sha256(before[n]).hexdigest()if n in before else sha(R/n))==h,n
allowed={
'backend/services/DocumentFinanceService.php','backend/services/DocumentImageQuality.php','backend/services/IdentityUploadService.php',
'backend/services/RegistrationRetention.php','backend/services/RegistrationRetentionWorker.php',
'backend/services/kyc/RegistrationAuthorityExchange.php','backend/services/kyc/RegistrationKycProvider.php',
'backend/services/kyc/RegistrationRuntimeConfiguration.php','backend/services/kyc/RegistrationTrustedIdentityFacts.php',
'backend/tests/DocumentCashierWorkflowTest.php','backend/tests/KycAwsSdkTest.php','backend/tests/RegistrationCompletionTest.php',
'backend/tests/RegistrationRetentionWorkerTest.php','docs/MOBILE-UPLOAD-SCOPE.json','mobile/.easignore',
'mobile/modules/oroconnect-kyc/android/build.gradle',
'mobile/modules/oroconnect-kyc/android/src/main/java/expo/modules/oroconnectkyc/KycCaptureActivity.kt',
'mobile/modules/oroconnect-kyc/android/src/main/java/expo/modules/oroconnectkyc/OroConnectKycModule.kt',
'mobile/src/features/registrationIntake/imageQualityFeedback.ts','tools/registration-retention-worker.php',
'docs/REGISTRATION-NATIVE-CHANGES.json','docs/ENGINEERING-REQUIREMENT-CLOSURE.csv','docs/MASTER-COMPLETION.csv',
'docs/REGISTRATION-CAPABILITIES.csv','docs/ORIGINAL-PLAN-DECISIONS.csv'}
for n,h in old.items():
    if n not in allowed:assert sha(R/n)==h,'UNRELATED_CHANGE:'+n
assert sha(R/'CHECKPOINT-ORIGINAL-PLAN-20261204.json')==hashlib.sha256(before['CHECKPOINT-ORIGINAL-PLAN-20261204.json']).hexdigest()
custody=json.loads((D/'verification/GESTURE-CUSTODY-authorized.json').read_text());assert custody['status']=='PASS'
reports={
'java':'gestures-20261204-120653-cbf9eb','php':'gestures-20261204-150141-8c7580',
'extras':'gestures-20261204-150416-d76c70','regression':'gestures-20261204-150546-d46454',
'syntax':'gestures-20261204-150549-97a500','native_js':'gestures-20261204-151409-a1a728',
'types':'gap-types-20261204-150253-3c164d','lint':'gap-lint-20261204-150417-1c34aa',
'upload':'gap-upload-scope-20261204-151413-4b5c59'}
for name,folder in reports.items():
    results=json.loads((D/'verification'/folder/'RESULTS.json').read_text());assert results and all(x['exit_code']==0 for x in results),(name,results)
assert '# pass 15' in(D/'verification'/reports['native_js']/'native-js.txt').read_text()
native=D/'REGISTRATION-NATIVE-CHANGES.json';review=json.loads(native.read_text())
paths=['mobile/modules/oroconnect-kyc/android/build.gradle']+[str(p.relative_to(R)).replace('\\','/')for p in(R/'mobile/modules/oroconnect-kyc/android/src/main/java/expo/modules/oroconnectkyc').glob('*')if p.name in ['GestureCamera.kt','GestureSequence.java','KycCaptureActivity.kt','OroConnectKycModule.kt']]
review['gesture_handoff']={'status':'SOURCE_REVIEWED_NOT_ANDROID_COMPILED','ml_kit':'16.1.7 bundled','camerax':'1.4.2',
 'amplify_liveness':'1.13.0','local_gestures_trusted_PAD':False,'physical_device':'NOT TESTED',
 'source_sha256':{n:sha(R/n)for n in paths},'upload_scope_files':218,'expo_project_unchanged':True}
native.write_text(json.dumps(review,indent=2)+'\n',encoding='utf-8')
rows=list(csv.DictReader((D/'ENGINEERING-REQUIREMENT-CLOSURE.csv').open(encoding='utf-8')));assert len(rows)==93
identity=[(x['module'],x['requirement'],x['original_requirement'])for x in rows]
updates={
'R07':('DocumentFrameQuality + document-quality.v2 add measured axis-boundary candidates/margins, clipped-highlight components and detail-density; fixed mobile feedback.',
 'OPEN: reliable perspective corners, text rotation/readability classification, glare discrimination and issued-layout profile/calibration; current generic measures are not complete card acceptance.'),
'R21':('Real CameraX front frames -> bundled ML Kit yaw/eye probabilities -> actual Java ordered temporal detector -> original AWS capture. No acknowledgment buttons simulate gestures.',
 'Android compilation/dependency resolution, physical left/right/blink/timing/handoff/accessibility acceptance OPEN. If trusted server-verifiable exact-gesture proof is mandatory, authorized attested/provider architecture remains OPEN; local gestures do not meet it.'),
'R24':('RegistrationRegistryProducer evaluates pinned institution/issuer snapshot and publishes nonce-bound, revision-scoped signed results through existing AuthorityExchange.',
 'Actual authorized issuer authenticity bindings, stable residency/fraud/eligibility rule mapping, complete account scope and refresh protocol REQUIRED. Source-specific connector follows actual institution/issuer specification. Names/purok never prove authenticity.'),
'R30':('Approved local backup inventory asset composes existing holds/reservation/operator worker; retained purged tombstones block restored-file reads. AWS inline/no-S3/no-collections result and policy enforced.',
 'OPEN: actual D04 inventory, backup/whole-DB restore with current independent tombstone journal, remote/archive/version adapters if such storage exists, approved provider retention/opt-out terms. No certified provider deletion or physical wipe claimed.')}
for row in rows:
    m=row['module'];k=row['requirement']
    if m=='01B'and k in updates:
        row['implementation_and_changes']=updates[k][0];row['remaining_coding']=updates[k][1]
        row['exact_completion_status']='PARTIALLY IMPLEMENTED';row['verdict']='PARTIALLY IMPLEMENTED; GENUINE ACCEPTANCE NOT COMPLETE'
        row['test_evidence']='Current targeted offline evidence: docs/GESTURE-IMPLEMENTATION-RESULTS.txt and verification/GESTURE-SUMMARY.json. No phone/Android compile/genuine biometric PASS.'
        row['independent_engineering_state']='ACTUAL SOURCE IMPLEMENTED WITH EXPLICIT REMAINING LIMITS; NO GLOBAL COMPLETE CLAIM'
        row['next_action']='GESTURES-AND-SOURCES-CONTRACT.txt: resolve exact institutional inputs and deferred consolidated native/device/genuine acceptance.'
    if m=='01B'and k=='R21':
        row['runtime_connection']='KycCaptureActivity -> GestureCamera -> GestureSequence -> original Amplify AWS FaceLivenessDetector; server approval unchanged.'
        row['operational_state']='CAMERA SOURCE CONNECTED; NOT COMPILED OR EXECUTED ON ANDROID'
        row['mock_dependency']='22 actual Java state-engine checks use synthetic landmark measurements; no camera/PAD/identity accuracy claim.'
    if m=='01B'and k=='R24':row['runtime_connection']='GenuineRuntime -> AuthorityExchange -> optional approved RegistryProducer -> existing signed consumer; disabled/unconfigured without real artifacts.'
    if m=='01B'and k=='R30':row['runtime_connection']='Explicit development retention worker supports source_images/review_metadata/backup; approvals and env gate default deny, no schedule or production execution.'
    if m=='01B'and k in ['R25','R40']:
        row['remaining_coding']='Existing server-owned approval retained. Local gesture integration now present; genuine document/authority/provider/threshold/policy and all-gates automatic approval acceptance OPEN. Trusted exact-gesture assurance needs separate authorized architecture if required.'
    if m=='03':
        row['implementation_and_changes']+='; release revalidates CURRENT payment/waiver source so source reversal blocks before local reconciliation.'
        row['test_evidence']='Current53 cashier export +66 base finance +19 additional cashier workflow assertions, overlapping suites not summed. No real treasury/native DB acceptance.'
    if m=='08'and k=='I01':row['implementation_and_changes']=row['implementation_and_changes'].replace('216 files','218 files')
assert identity==[(x['module'],x['requirement'],x['original_requirement'])for x in rows]
table(D/'ENGINEERING-REQUIREMENT-CLOSURE.csv',rows)
caps=list(csv.DictReader((D/'REGISTRATION-CAPABILITIES.csv').open(encoding='utf-8')));byid={x['requirement']:x for x in rows if x['module']=='01B'}
for c in caps:
    if c['requirement']in updates or c['requirement']in ['R25','R40']:
        v=byid[c['requirement']];c['engineering']=v['exact_completion_status'];c['remaining_limit']=v['remaining_coding']+' '+v['external_dependency']
        c['actual_source_or_evidence']=v['implementation_and_changes'];c['verification']=v['test_evidence']
table(D/'REGISTRATION-CAPABILITIES.csv',caps)
decisions=list(csv.DictReader((D/'ORIGINAL-PLAN-DECISIONS.csv').open(encoding='utf-8')))
for v in decisions:
    if v['identifier']=='GESTURES':
        v['status']='OWNER APPROVED actual local camera left/right/blink implementation; trusted assurance architecture NOT approved/accepted'
        v['recommendation']='Bundled ML Kit16.1.7 + CameraX1.4.2 before genuine AWS capture; no local PAD or approval claim.'
        v['work_available_now']='Camera and actual ordered temporal detector implemented; Java synthetic tests PASS; native compile/device tests deferred.'
        v['exact_input']='Physical orientation/blink/handoff/accessibility tests; approved D04 terms and calibrated UX criteria. If exact gestures must be independently server-trusted, approve an actual attested/provider verification architecture.'
        v['why_current_is_insufficient']='Source now uses actual camera detections; still not device-accepted and client measurements are not independently trusted biometric evidence.'
        v['cost']='ML Kit on-device SDK no per-call fee; existing AWS provider usage separate. No paid calls/build/upload performed.'
table(D/'ORIGINAL-PLAN-DECISIONS.csv',decisions)
masters=list(csv.DictReader((D/'MASTER-COMPLETION.csv').open(encoding='utf-8')))
for v in masters:
    v['actual_test_results']='Current lightweight evidence in verification/GESTURE-SUMMARY.json; historical unchanged suites reused. No native DB/HTTP/Android build/physical acceptance.'
    subset=[x for x in rows if x['module']==v['module']]
    v['remaining_coding_requirements']=' | '.join(dict.fromkeys(x['remaining_coding']for x in subset if 'OPEN'in x['remaining_coding']or'NOT IMPLEMENTED'in x['remaining_coding']))or'No new code gap identified for these individual source requirements; actual consolidated acceptance remains deferred.'
    if v['module']=='01B':v['completed_implementation']+='; actual ML Kit camera gesture source; registry snapshot evaluator/publisher; provider storage enforcement and local backup erasure adapter; restored-file tombstone read guard.'
    if v['module']=='03':v['completed_implementation']+='; release requires current cashier settlement/waiver even before local reversal reconciliation.'
    v['engineering_verdict']='PARTIAL SYSTEM IMPLEMENTATION; EXTERNAL SPECIFICATIONS/CALIBRATION/GENUINE ACCEPTANCE OPEN; PRODUCTION NO-GO'
table(D/'MASTER-COMPLETION.csv',masters)
summary={'status':'PARTIAL_SOURCE_IMPLEMENTATION_NOT_GENUINE_ACCEPTANCE','accepted_entries_verified':2138,'accepted_manifest_sha256':PIN,
 'reports':reports,'tests':{'java_temporal_engine_synthetic_measurements':22,'document_frame_quality_generated_pixels':19,
 'document_quality_GD_child':31,'document_attestation_sqlite':15,'runtime_configuration_pure':102,
 'registry_evaluator_publisher_fictional':40,'provider_storage_and_tombstone':16,'local_backup_fixture':18,
 'retention_admission_pure':28,'real_AWS_SDK_intercepted_transport':10,'cashier_artifact':53,
 'cashier_finance_inherited':66,'cashier_finance_additional':19,'B2_boundary':173,'KYC_mock_capabilities':123,
 'trusted_exchange_total_overlapping':194,'mobile_JS_flow_feedback_source_tests':15,'php_syntax_files':22,
 'typescript':'PASS','targeted_lint':'PASS','upload_scope_checks':237,'upload_scope_leaves':218},
 'counts_are_per_suite_not_a_nonoverlapping_grand_total':True,
 'retained_failures':'Two AWS SDK harness path failures retained; corrected existing isolated SDK path then10 intercepted serialization checks PASS. Initial custody PermissionError retained; authorized read-only verification PASS.',
 'protected_custody':'verification/GESTURE-CUSTODY-authorized.json PASS','requirements':93,
 'native_Android_compilation':'NOT TESTED','physical_camera':'NOT TESTED','new_MariaDB_HTTP':'DEFERRED',
 'genuine_provider_calls':0,'production_operations':0,'services_started':0,'builds_uploads':0,
 'genuine_automatic_registration_approval':'MANDATORY; NOT ACCEPTED','independent_engineering_complete':False,'production':'NO-GO'}
dump(D/'verification/GESTURE-SUMMARY.json',summary)
report='''OROCONNECT UNIFIED GESTURE / REMAINING-FEATURE CHECKPOINT, 2026-12-04
STATUS: PARTIAL implementation; production and genuine automatic-approval acceptance NO-GO.
Accepted2138-entry checkpoint verified before changes; entire non-ZIP before-source
preserved in checkpoints/gestures-before-2138-20261204.zip. Old ZIPs pinned in place.

IMPLEMENTED
- Real front-camera ML Kit yaw/eye detections and actual ordered Java temporal
  progression, followed by original AWS liveness. No simulation/approval score.
- Position/face/track checks, fixed budget, natural recapture, cancel/background,
  permission/session guards, secure screen, owned camera release before handoff.
- Document-quality v2: boundary candidates/margins, clipped-region components,
  detail density and optional calibrated framing/orientation policy; safe feedback.
- Institution-approved snapshot evaluator/publisher bound to exact draft owner,
  revision and evidence, stable residency/duplicate/fraud scope, explicit actual
  issuer/eligibility determinations, nonce/policy HMAC, immutable revision results.
- Current cashier settlement is rechecked at release; fresh refund/void blocks it.
- Required AWS inline storage approval and response-shape enforcement; no invented
  S3/collection/deletion operation. Guarded local backup inventory erasure adapter
  reuses existing retention engine. Retained purged tombstones deny restored files.

ACTUAL OFFLINE CHECKS
Java temporal engine22; generated frame-quality19; GD child31; attestation15;
configuration102; registry40; provider storage/tombstone16; local backup fixture18;
retention admission28; official SDK offline serialization10; cashier artifact53;
base finance66 + additional19; upload boundary173; mocked KYC capabilities123;
trusted exchange194 total (overlap); focused JS15; PHP syntax22; TS/lint PASS;
upload inventory237 checks/218 leaves PASS. Per-suite counts; do not sum overlaps.
Two earlier SDK test harness import failures remain preserved. The isolated test
used a stale pre-unified relative import; corrected to existing pinned sibling
provider SDK, no dependency install/network. Final10 SDK assertions passed.
Initial custody read PermissionError preserved; separately authorized read-only
custody verified all original baselines. See verification/GESTURE-SUMMARY.json.

NOT TESTED / NOT APPROVED
No Android/Kotlin/Gradle compilation, real camera/phone, APK, Metro export, genuine
AWS/AI/mail dispatch, native MariaDB/HTTP or real erasure worker execution.
Only ephemeral fictional backup fixtures erased; no existing evidence touched.
No service startup/stop, memory polling, database or production connection.
Original APK/mobile/signing, main XAMPP, DNS/firewall and production unchanged.
Source custody:2388 sealed files,24 CheckpointB,178 mobile files,135 before snapshots
and original APK passed; SDK54 lock and tracked Git baseline unchanged.

REMAINING EXACT INPUTS / ENGINEERING
Read GESTURES-AND-SOURCES-CONTRACT.txt for implemented contracts and limitations.
Actual D02 layouts/sides/portrait regions, approved specimens and v2 calibration;
nine D02/D04 decisions remain unapproved. Privacy notice/purposes/roles/keys/ACLs,
retention/backup/restore/provider/opt-out approvals require controller/custodian.
Institution must supply evidence-bound issuer authenticity, stable resident keys,
jurisdiction/current status, complete duplicate scope, eligibility/fraud rules,
freshness/export protocol and authorization. A masterlist/name match cannot do it.
Treasurer must approve real cashier export/refresh and three-service fee/fiscal
sheet; no invented official fiscal numbering/reissues/partial-refund authority.
Assistant's broader generated-conversation scope remains an owner decision.
OPEN coding includes robust perspective/text-rotation quality classification;
whole-database restore/current-tombstone reconciliation; actual remote/archive
storage adapters and issuer/service/fiscal connectors after their specifications.
If exact gestures require trusted server assurance, local ML Kit is insufficient;
authorized attested/provider capture/evaluation architecture remains OPEN.
No blanket independent-engineering-complete claim. All93 original descriptions
preserved; updated exact row statuses in ENGINEERING-REQUIREMENT-CLOSURE.csv.

NEXT
Resolve the actual D02/D04/institutional/treasury inputs and gesture-assurance
scope; continue source-specific work from those contracts. Then one separately
approved consolidated build/device/native/genuine acceptance sequence using
ianjames123/oroconnect-mobile, not repeated local builds or old test labs.
Future source handoff revised: native ML Kit/CameraX requires a NEW consolidated
native build; existing signed APK is unchanged and does not contain this code.
Production automatic approval stays disabled; final genuine automatic approval
without administrator intervention remains mandatory and NOT demonstrated.
'''
(D/'GESTURE-IMPLEMENTATION-RESULTS.txt').open('x',encoding='utf-8').write(report)
skip={'node_modules','vendor','.git','.expo','.build','.build-private','dist','build','.gradle','.test-infrastructure','.codex-tmp','__pycache__','uploads','logs'}
def enumerate_files():
    files=[]
    for base,dirs,names in os.walk(R,followlinks=False):
        dirs[:]=[d for d in dirs if d not in skip and not(Path(base)/d).is_symlink()and not getattr(Path(base)/d,'is_junction',lambda:False)()]
        for name in names:
            p=Path(base)/name;n=p.relative_to(R).as_posix()
            if n in ['SHA256SUMS.txt','CHECKPOINT-GESTURES-20261204.json']or p.is_symlink():continue
            if name.startswith('.env')or p.suffix.lower()in{'.keystore','.jks','.hprof','.log'}or name=='credentials.json':continue
            files.append(n)
    return sorted(files)
changes=[];diff=[]
for n in enumerate_files():
    if n.startswith(('backend/','mobile/','tools/'))and old.get(n)!=sha(R/n):
        changes.append({'path':n,'before_sha256':old.get(n),'after_sha256':sha(R/n)})
        if n in before:
            diff.extend(difflib.unified_diff(before[n].decode('utf-8-sig').splitlines(True),(R/n).read_text(encoding='utf-8-sig').splitlines(True),fromfile='accepted2138/'+n,tofile='unified/'+n))
dump(D/'GESTURE-SOURCE-CHANGES.json',changes)
(D/'GESTURE-SOURCE.diff').open('x',encoding='utf-8').write(''.join(diff))
for p in(R/'tools').glob('gesture-*.py'):ast.parse(p.read_text(encoding='utf-8'))
files=enumerate_files();assert len(files)==len(set(files))and all(n in files for n in old)
for n,h in old.items():
    if n not in allowed:assert sha(R/n)==h,n
(R/'SHA256SUMS.txt').write_text(''.join(sha(R/n)+'  '+n+'\n'for n in files),encoding='utf-8')
pin=sha(R/'SHA256SUMS.txt')
for line in(R/'SHA256SUMS.txt').read_text(encoding='utf-8').splitlines():
    h,n=line.split('  ',1);assert sha(R/n)==h,n
dump(R/'CHECKPOINT-GESTURES-20261204.json',{'status':'SOURCE_CHECKPOINT_NOT_RELEASE_APPROVAL','manifest_entries':len(files),
 'manifest_sha256':pin,'previous_manifest_sha256':PIN,'source_changes':len(changes),
 'report':'docs/GESTURE-IMPLEMENTATION-RESULTS.txt','production':'NO-GO'})
print(json.dumps({'status':'PASS','manifest_entries':len(files),'manifest_sha256':pin,'source_changes':len(changes),'original_requirements':93,'production':'NO-GO'}))
