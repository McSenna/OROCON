"""One-shot preserve-verified source checkpoint,93-row review and approval package."""
from pathlib import Path
import hashlib,json,csv,os,zipfile,difflib,ast
R=Path(__file__).resolve().parents[1];D=R/'docs';PIN='1205937dea1fd25c086b3f37b862bcd4383b39dff92e9be7d88e60444c523ccc'
def sha(p):
    with p.open('rb')as f:return hashlib.file_digest(f,'sha256').hexdigest()
def dump(p,v):
    with p.open('x',encoding='utf-8')as f:f.write(json.dumps(v,indent=2)+'\n')
def table(p,rows):
    with p.open('w',encoding='utf-8',newline='')as f:
        w=csv.DictWriter(f,fieldnames=list(rows[0]));w.writeheader();w.writerows(rows)
assert not(R/'CHECKPOINT-FUNCTIONAL-20261204.json').exists(),'ALREADY_SEALED'
assert sha(R/'SHA256SUMS.txt')==PIN
archive=D/'checkpoints/functional-before-2249-20261204.zip'
assert sha(archive)=='4214c5a1724b0f32aec7524e8b523c1de848af2c964074c79fe76b634655c5c7'
with zipfile.ZipFile(archive)as z:
    assert z.testzip()is None;before={n:z.read(n)for n in z.namelist()}
old={n:h for h,n in(x.split('  ',1)for x in before['SHA256SUMS.txt'].decode().splitlines())};assert len(old)==2249
for n,h in old.items():assert(hashlib.sha256(before[n]).hexdigest()if n in before else sha(R/n))==h,n
allowed={'backend/services/'+s+'.php'for s in ['DocumentImageQuality','IdentityUploadService','RegistrationApprovedDocumentParser','RegistrationIntakeOcr','RegistrationIntakeOcrEngine','RegistrationRetention','RegistrationRetentionWorker','TesseractProcess']}
allowed|={'backend/services/kyc/'+s+'.php'for s in ['RegistrationAuthorityExchange','RegistrationGenuineRuntime','RegistrationRuntimeConfiguration']}
allowed|={'backend/tests/'+s+'.php'for s in ['DocumentFrameQualityTest','RegistrationCompletionTest','RegistrationRegistryProducerTest','TesseractProcessTest']}
allowed|={'docs/MOBILE-UPLOAD-SCOPE.json','mobile/src/features/registrationIntake/imageQualityFeedback.ts','docs/ENGINEERING-REQUIREMENT-CLOSURE.csv','docs/REGISTRATION-CAPABILITIES.csv','docs/MASTER-COMPLETION.csv'}
for n,h in old.items():
    if n not in allowed:assert sha(R/n)==h,'UNRELATED_CHANGE:'+n
assert sha(R/'CHECKPOINT-GESTURES-20261204.json')==hashlib.sha256(before['CHECKPOINT-GESTURES-20261204.json']).hexdigest()
reports={'quality_registry':'functional-20261204-155205-ee954c','registry':'functional-20261204-160338-522ff3','recovery':'functional-20261204-160155-4f1420',
 'regressions':'functional-20261204-155223-7fa6fd','syntax':'functional-20261204-160339-46374f',
 'mobile':'functional-20261204-154617-82abe7','types':'gap-types-20261204-154621-b4c2e9',
 'lint':'gap-lint-20261204-154642-817bb6','upload':'gap-upload-scope-20261204-155425-850529'}
for label,folder in reports.items():
    tests=json.loads((D/'verification'/folder/'RESULTS.json').read_text());assert tests and all(x['exit_code']==0 for x in tests),(label,tests)
osd=json.loads((D/'verification'/reports['quality_registry']/'DocumentOrientationNativeTest.txt').read_text());assert osd['status']=='PASS'and osd['actual_Tesseract_executions']==2
custody=json.loads((D/'verification/FUNCTIONAL-CUSTODY.json').read_text());assert custody['status']=='PASS'and custody['accepted_native_gesture_sources_unchanged']
rows=list(csv.DictReader((D/'ENGINEERING-REQUIREMENT-CLOSURE.csv').open(encoding='utf-8')));assert len(rows)==93
identity=[(x['module'],x['requirement'],x['original_requirement'])for x in rows]
source_ids={('01B','R24'),('02','D07'),('03','P04')}
policy_ids={('01B',k)for k in ['R01','R05','R07','R10','R14','R19','R30']}|{('02',k)for k in ['D01','D03','D04','D08','D09']}|{('04',k)for k in ['V01','V03','V04']}|{('03',k)for k in ['P01','P07','P08']}
config_ids={('01B',k)for k in ['R09','R15','R20','R22','R23','R31','R34','R35']}|{('05',k)for k in ['A01','A02','A03','A04','A05','A06']}|{('07','G0'+str(i))for i in range(1,8)}
changes={
 'R07':('DocumentPerspectiveQuality measures silhouette/hull quadrilateral/edge support, clipped edges, perspective/skew/card aspect. Existing blur/exposure/detail/glare hints retained. Tesseract OSD integrated in approved per-side OCR policy.',
 'Generic architecture implemented. D02 must supply issued-layout fixtures and calibrated framing/perspective/reflection/text criteria; uncertainty abstains. No claim that heuristic geometry/glare distinguishes genuine cards.'),
 'R24':('Existing RegistryProducer now has authorized immutable import, signed sanitized import receipts, revision/nonce-bound results and private consumption audit in the actual AuthorityExchange.',
 'No additional source-independent change identified. Actual authorized issuer/residency/eligibility/fraud/account-scope source and field/transport mapping required. A source-specific connector is conditional on that ACTUAL protocol.'),
 'R30':('Existing retention operator now composes external HMAC deletion/hold journal; backup/restore/reconcile CLI uses owned evidence/cipher/DB ledger. Central reads and genuine paid dispatcher enforce current journal. Restoration metadata/policy/partial-file reconciliation integrated.',
 'Source-independent private-evidence workflow implemented and fixture tested. D04 must select real backup/DB restore infrastructure, retention triggers, independent journal/checkpoint custody and operator roles. Actual SQL-dump/cloud/archive/version adapters and production scheduling require that specification; not claimed implemented or native-tested.')}
for row in rows:
    key=(row['module'],row['requirement'])
    category='Requires deferred acceptance testing'
    if key in source_ids:category='Requires an external source specification'
    elif key in policy_ids:category='Requires institutional policy approval'
    elif key in config_ids:category='Requires external configuration'
    row['remaining_classification']=category
    row['independent_scope_review']='Original requirement/source contracts reviewed; no additional independent code gap identified. Source-specific extensions are not called accepted.'
    if row['module']=='01B'and row['requirement']in changes:
        k=row['requirement'];row['implementation_and_changes']=changes[k][0];row['remaining_coding']=changes[k][1]
        row['test_evidence']='CURRENT: verification/FUNCTIONAL-SUMMARY.json; source/fictional filesystem/SQLite only; actual Tesseract OSD2. No native DB/phone/provider PASS.'
        row['independent_engineering_state']='GENERIC IMPLEMENTATION CONNECTED; POLICY/SOURCE-SPECIFIC COMPLETION CONDITIONAL'
        row['next_action']='FUNCTIONAL-EXTERNAL-APPROVAL-PACKAGE.txt and disabled configuration templates; no general implementation/test lab restart.'
        row['exact_completion_status']='PARTIALLY IMPLEMENTED'if k in ['R24','R30']else'IMPLEMENTED BUT AWAITING CONFIGURATION'
        row['verdict']=row['exact_completion_status']+'; GENUINE ACCEPTANCE NOT COMPLETE'
    if key==('01B','R07'):row['runtime_connection']='Upload fixed GD decoder -> v3 geometry/profile assessment; actual owned extraction -> approved side OSD -> existing OCR parser, same25s budget.'
    if key==('01B','R24'):row['runtime_connection']='Guarded import CLI -> pinned snapshot -> existing AuthorityExchange/RegistryProducer -> HMAC consumer -> immutable use audit -> unchanged server approval.'
    if key==('01B','R30'):row['runtime_connection']='Existing RetentionWorker/Retention -> external journal and owned assets; RecoveryRuntime CLI -> same DB/cipher; verifiedEvidence reads + GenuineRuntime dispatch consult journal.'
    if key in [('01B','R25'),('01B','R40')]:row['remaining_coding']='Existing server-owned all-gates decision/activation retained. No independent coding gap identified; actual issuer adapters follow source protocol. Genuine no-admin automatic approval still MANDATORY and NOT demonstrated.'
    if key==('01B','R21'):row['remaining_coding']='Accepted native sources preserved byte-for-byte. Native compile/phone gesture/handoff/UX calibration deferred. Additional independently trusted exact-gesture assurance is a conditional architecture decision, not local PAD.'
    if key==('03','P04'):row['remaining_coding']='Current unique NONFISCAL number/ownership workflow implemented. Official fiscal series/reissue/gaps/partial-refund extensions remain conditional coding AFTER actual treasury specification; not mislabeled as mere testing.'
    if row['module']=='07':row['remaining_coding']='Original bounded approved-source assistant framework implemented. Model/IAM/corpus/budget/genuine usefulness acceptance remain. Broader free-form generation is additional conditional engineering only if owner explicitly chooses that scope.'
    if row['module']=='03':row['test_evidence']='Current cashier finance66+19 additional; PDF155 total and analytics114 total overlap. Other existing source evidence reused. No genuine treasury/native acceptance.'
assert identity==[(x['module'],x['requirement'],x['original_requirement'])for x in rows]
table(D/'ENGINEERING-REQUIREMENT-CLOSURE.csv',rows)
caps=list(csv.DictReader((D/'REGISTRATION-CAPABILITIES.csv').open(encoding='utf-8')));byid={x['requirement']:x for x in rows if x['module']=='01B'}
for c in caps:
    if c['requirement']in changes or c['requirement']in ['R21','R25','R40']:
        v=byid[c['requirement']];c['engineering']=v['exact_completion_status'];c['remaining_limit']=v['remaining_coding']+' '+v['external_dependency'];c['actual_source_or_evidence']=v['implementation_and_changes'];c['verification']=v['test_evidence']
table(D/'REGISTRATION-CAPABILITIES.csv',caps)
masters=list(csv.DictReader((D/'MASTER-COMPLETION.csv').open(encoding='utf-8')))
for v in masters:
    subset=[x for x in rows if x['module']==v['module']]
    v['remaining_coding_requirements']='No additional independent gap identified in this source review. Conditional source-specific coding: '+(' | '.join(x['remaining_coding']for x in subset if(x['module'],x['requirement'])in source_ids or x['requirement']=='R30')or'actual institutional/provider differences, if approved; no invented features.')
    v['engineering_verdict']='SOURCE-INDEPENDENT FRAMEWORK REVIEWED; INSTITUTIONAL/SOURCE-SPECIFIC COMPLETION AND CONSOLIDATED ACCEPTANCE OPEN; PRODUCTION NO-GO'
    v['actual_test_results']='Current focused results: verification/FUNCTIONAL-SUMMARY.json. Unchanged suites historical/reused; native MariaDB/HTTP/build/device/provider deferred.'
    v['exact_next_action']='Complete FUNCTIONAL-EXTERNAL-APPROVAL-PACKAGE.txt; bind approved private inputs, then separately authorized consolidated acceptance. No repeated general engineering prompt.'
    if v['module']=='01B':v['completed_implementation']+='; v3 perspective/edge assessment and actual Tesseract OSD; integrated external-journal backup/restore/reconciliation; authorized registry import/use audit.'
table(D/'MASTER-COMPLETION.csv',masters)
decisions=list(csv.DictReader((D/'ORIGINAL-PLAN-DECISIONS.csv').open(encoding='utf-8')));nine=[x for x in decisions if x['identifier'].startswith(('D02.','D04.'))];assert len(nine)==9
cfg=D/'configuration';cfg.mkdir(exist_ok=True)
dump(cfg/'RECOVERY.disabled.json',{'template_only':True,'approval_status':'UNAPPROVED_NOT_EXECUTABLE','server_fragment':{'registration_recovery':{'execution_authorized':False,
 'journal':{'execution_authorized':False,'dataset_id':None,'directory':None,'key_file':None,'minimum_sequence':None,'checkpoint_sha256':None,'expires_at':None,'approval_reference':None},
 'backup_directory':None,'manifest_key_file':None},'registration_backup_inventory':{'execution_authorized':False,'inventory_file':None,'inventory_sha256':None}},
 'required_capabilities':['registration.recovery.initialize','registration.recovery.backup','registration.recovery.restore','registration.recovery.reconcile'],
 'warning':'Fill only with approved private canonical paths/checkpoints/policy; no secret values in repository/chat. Do not initialize an old/lost journal.'})
dump(cfg/'REGISTRY.disabled.json',{'template_only':True,'approval_status':'UNAPPROVED_NOT_EXECUTABLE','sources_fragment':{'transport':'private-inbox-v1','automated_processor_authorized':False,
 'local_registry':{'contract':'registration-registry-snapshot.v1','execution_authorized':False,'synthetic_only':False,'issuer':None,'snapshot_file':None,'snapshot_sha256':None,'jurisdiction':None,
 'account_scope_sha256':None,'eligibility_rule_sha256':None,'max_age_seconds':None,'expires_at':None}},
 'server_fragment':{'registration_registry_import':{'execution_authorized':False,'incoming_file':None,'target_directory':None,'receipt_key_file':None}},
 'document_fields':['intake_id','user_id','revision','evidence_sha256','id_type','profile_id','identity_key','authenticity_state','eligibility_state','eligibility_rule_sha256','valid_until','source_reference'],
 'person_fields':['identity_key','resident_id','jurisdiction','residency_state','valid_from','valid_until','fraud_state'],'account_fields':['identity_key','user_id','state'],
 'warning':'No records/issuer proof fabricated. Owner-approved complete/current scope required; names/purok alone cannot grant identity verification.'})
dump(cfg/'QUALITY.disabled.json',{'template_only':True,'approval_status':'UNAPPROVED_NOT_EXECUTABLE','detector':'document-quality.v3',
 'frame_rules':{'require_boundary':True,'min_margin_fraction':None,'min_area_fraction':None,'max_clipped_component_fraction':None,'min_edge_density':None,'orientation':None},
 'perspective_rules':{'require_four_corners':True,'reject_clipped_edges':True,'max_perspective_ratio':None,'min_corner_angle':None,'max_skew_degrees':None},
 'optional_approved_side_text_orientation':{'min_confidence':None,'required_rotate_degrees':None},
 'warning':'D02 representative fixtures/calibration and D04 approval required; test thresholds are not recommended genuine settings. Old v1/v2 receipts not rewritten.'})
approval='''ONE CONFIGURATION / APPROVAL PACKAGE -- 2026-12-04
No production/build/provider/real evidence processing authorized. No extra Expo
project. Keep one unified candidate and ianjames123/oroconnect-mobile.

NEXT OWNER ACTION (no production operation): obtain the institution/controller/
treasurer decisions below and complete the existing service/fiscal sheet. Return
nonsecret approved references/versions or approved local document paths only.
Never paste credentials, real IDs, biometrics, private ledger/registry rows or keys.
Recommendations in ORIGINAL-PLAN-DECISIONS.csv are NOT approvals.

EXACT NINE EXISTING D02/D04 QUESTIONS (preserved, NOT APPROVED)
'''
for x in nine:approval+=f"\n{x['identifier']}: {x['original_question']}\nChoices: {x['options']}\nRecommendation: {x['recommendation']}\nRequired input: {x['exact_input']}\nApproval authority: {x['approval_authority']}\nStatus: NOT APPROVED\n"
approval+='''
OTHER REQUIRED INPUTS
A. Registry/issuer data owner: authorized custodian/export protocol, stable
pseudonymous identity keys, jurisdiction/status dates, complete current account
scope, duplicate/fraud rules, actual evidence-bound issuer determination and
eligibility rule/version. Approve source identity, key custody, refresh/expiry,
correction/race rules. A resident-name or purok match is not authenticity.
Manual per-case preapproval is manual review, not demonstrated unattended KYC.
Use FUNCTIONAL-CONTRACTS.txt and configuration/REGISTRY.disabled.json.
B. Backup/security custodian: actual source/backup/cloud/version/archive inventory,
DB restore tooling and approved isolated/official operating boundaries; independent
journal location excluded from restore, current external checkpoint, encryption/
key rotation/recovery, DACL/permissions, legal holds, deletion/restore policy and
authorized operators. Development journal10000-event bound needs an approved
archive/rotation design before scale; no silent reset. No provider/archive adapter
claimed for infrastructure not yet specified. See RECOVERY.disabled.json.
C. Treasury/service authorities: complete SERVICE-FISCAL-CONFIGURATION.csv for
three services; actual fees/waivers/effective dates, cashier source/mapping/current
settlement/reversal references, refresh and release reconciliation. Decide current
NONFISCAL payment record plus treasury official reference versus an authorized
official fiscal system. If official series/reissues/partial refunds are required,
provide those exact rules before conditional implementation. No paid gateway needed
solely for an internal cashier requirement. Existing refund/void are FULL amount.
D. Trusted development hosting/provider: approved private isolated DB and HTTPS
backend, pinned artifacts/SDK/IAM/short-lived native role, actual region/account,
participant admission, genuine consent, quotas/budget and D04 processing/retention/
AWS AI-use opt-out decisions. Current architecture uses inline bytes, no S3 output
or face collections; unavailable session data is not certified provider erasure.
E. Calibration: actual approved per-edition/per-side OCR/portrait/quality policy
and representative authorized data; Face Liveness/comparison thresholds and
positive/negative/uncertain cases. No genuine calls or data collection in this step.
F. Assistant/content authority: approve public corpus/requirements/current fees,
model/IAM/region/budget and existing bounded grounded FAQ scope. Broader free-form
generation is conditional additional scope, not silently considered implemented.

ORDER AFTER APPROVALS (separate exact execution approval still required)
1. Complete/review private artifacts from the disabled templates; never enable
   false/null placeholders. Keep keys/credentials out of source and chat.
2. Review actual host-specific backup/DB restore plan; initialize a genuinely
   new journal only if no prior journal/deletions exist. For restored systems use
   the existing CURRENT external journal/checkpoint; missing history is STOP.
3. Admit trusted isolated development backend; separately approve guarded registry
   import/recovery operations and verify artifacts/current scope. No automatic
   production mutations, destructive erasure, generic SQL dump import or scheduler.
4. One separately approved integrated EAS build using existing project and strict
   upload scope; preserve production APK/signing and project privacy requirements.
5. One consolidated native MariaDB/HTTP, browser/physical Android, positive/negative
   document/gesture/provider/automatic-registration acceptance campaign. Verify
   genuine no-admin automatic approval and failed/uncertain pending/manual review.
6. Native backup/restore/retention/ACL and official fiscal operational acceptance
   on approved disposable infrastructure. Then explicit coordinated release gate.

No further blanket engineering prompt is needed. Conditional adapters/rules still
require the actual approved source/policy specification. Genuine automatic approval
is mandatory and UNACCEPTED. Production remains NO-GO.
'''
(D/'FUNCTIONAL-EXTERNAL-APPROVAL-PACKAGE.txt').open('x',encoding='utf-8').write(approval)
summary={'status':'SOURCE_INDEPENDENT_REVIEW_COMPLETE_NOT_SYSTEM_ACCEPTANCE','accepted_entries_verified':2249,'accepted_manifest_sha256':PIN,'reports':reports,
 'tests':{'geometry_OSD_parsing':30,'actual_Tesseract_OSD_executions':2,'encrypted_recovery_workflow':27,'recovery_boundary_and_failed_erasure':14,
 'registry_import_and_signed_exchange':46,'prior_frame_quality':19,'image_quality_GD':31,'retention_admission':28,
 'registration_boundary':173,'runtime_configuration':102,'definitive_guards':47,'provider_storage':16,'backup_assets':18,'Tesseract_bounded_runner':30,
 'attestation_sqlite':15,'finance_inherited':66,'finance_additional':19,'PDF_total_overlapping':155,'analytics_total_overlapping':114,'authority_exchange_total_overlapping':194,
 'mobile_tests':15,'PHP_syntax_files':27,'TypeScript':'PASS','targeted_lint':'PASS','upload_scope_checks':237,'upload_leaves':218},
 'counts_per_suite_not_summed':True,'requirements':93,'classification_counts':{s:sum(x['remaining_classification']==s for x in rows)for s in sorted({x['remaining_classification']for x in rows})},
 'additional_independently_implementable_gap_identified':False,
 'conditional_coding':'Actual issuer/service/fiscal/storage adapters and additional assistant/assurance scope depend on specifications; not called mere acceptance.',
 'retained_test_setup_issue':'Initial bounded-runner test exit2 because real proc functions were enabled; corrected test-only CLI disables native process functions as required,30 checks PASS. Initial fixture audit-file cleanup warning preserved; corrected ownership list, latest fixtures clean.',
 'custody':'FUNCTIONAL-CUSTODY.json PASS; gesture/native baseline byte-for-byte unchanged','services_started':0,'genuine_provider_calls':0,'production_operations':0,
 'native_DB_HTTP':'DEFERRED','Gradle_APK_device':'DEFERRED','real_backup_erasure':'NOT RUN','genuine_automatic_approval':'MANDATORY, NOT ACCEPTED','production':'NO-GO'}
dump(D/'verification/FUNCTIONAL-SUMMARY.json',summary)
report='''FUNCTIONAL IMPLEMENTATION CLOSURE -- 2026-12-04
Source-independent framework review completed; actual system acceptance PARTIAL.
Production NO-GO. Genuine automatic registration approval mandatory, NOT accepted.

Accepted2249-entry manifest verified and preserved before edits. Gesture CameraX/
ML Kit/AWS sources and native dependency pins remain byte-for-byte unchanged.

NEW ACTUAL FUNCTIONALITY
- document-quality.v3: bounded candidate quadrilateral/edge support, perspective,
  clipping, skew/card orientation connected to upload policy and safe feedback;
  existing decoder/blur/exposure/detail/reflection measurements retained.
- Actual bounded Tesseract OSD integrated with approved per-side extraction policy;
  same25s processing budget. Real synthetic-text upright/90deg tests passed.
  Generic geometry/reflection heuristics are not calibrated issued-ID accuracy.
- Existing retention workflow writes external signed-chain tombstones BEFORE
  erasure and preserves holds. Central reads and provider dispatch enforce current
  journal. Guarded backup/restore/reconcile uses owned DB rows, AEAD/hash proof,
  signed retention/journal-bound manifests, immutable audit, no overwrite, explicit
  interrupted complete/partial/no-file reconciliation and anti-resurrection.
  No general SQL-dump restore, production schedule or cloud deletion is claimed.
- Guarded real snapshot import and signed sanitized receipt reuse RegistryProducer;
  existing trusted approval consumption requires immutable use audit after nonce/
  policy/revision/ownership/expiry validation. No registry or issuer facts fabricated.
- Finance inspected and regression-tested: fees/unknown-vs-zero, exactly-once
  receipts, current cashier settlement, full refund/void, ownership/PDF and analytics
  preserved. No new official fiscal authority, fees, numbering or payment gateway.

FOCUSED VERIFICATION (per-suite, overlapping counts NOT summed)
Geometry/OSD parser30; actual Tesseract OSD2; encrypted recovery27; recovery boundary/
failed-erasure14; registry46; prior frame19; GD quality31; retention admission28;
registration boundary173; configuration102; definitive47; provider storage16;
backup18; bounded Tesseract runner30; attestation15; finance66+19 additional;
PDF155 total; analytics114 total; exchange194 total. Mobile15, PHP syntax27,
TypeScript/lint PASS,237 scope checks/218 leaves PASS. Existing unchanged evidence
reused; no new general campaign. All current selected checks exit0.
Initial runner setup exit2 and fixture-cleanup warning retained; test-only process
disabling/owned fixture cleanup corrected. No failing production operation occurred.
New PHP/TS source diff and exact source hashes: FUNCTIONAL-SOURCE.diff/.json.

93-ROW REVIEW
Every ORIGINAL requirement description preserved; remaining items individually
classified as external source specification, institutional policy approval,
external configuration or deferred acceptance. No additional source-independent
gap identified. This is NOT a blanket whole-system or operational PASS.
Conditional source-specific issuer, eligibility, fiscal, remote/archive/storage
adapters and optional broader assistant/gesture-assurance work remain dependent
on ACTUAL approved specifications; they are not reclassified as mere testing.

NEXT OWNER ACTION
Complete FUNCTIONAL-EXTERNAL-APPROVAL-PACKAGE.txt with actual institution/controller/
treasurer approvals and nonsecret references. Exact nine D02/D04 definitions remain
unchanged and NOT APPROVED. Three disabled configuration templates contain no
real data, secret or granted approval. No automatic launch/configuration/deployment.

DEFERRED
Native MariaDB/HTTP, full SQL/OS backup restoration, real-erasure/ACL/schedule,
Android compilation/build/device, human UI, actual calibrated document/biometric
positive/negative/uncertain and genuine no-admin automatic approval acceptance.
Current AWS inline/no-OutputConfig/no-collection architecture has no fictitious
session-deletion API; current external terms/opt-out/retention approval required.

PRESERVATION
Protected custody PASS:2388 sealed files,24 CheckpointB,178 original mobile files,
135 prior before snapshots, original signed APK; tracked Git and SDK54 lock unchanged.
Main XAMPP/production/VPS/DNS/firewall/writers not operated on. No genuine provider
calls, source upload, APK/Gradle, MariaDB/HTTP startup or repeated RAM checks.
Only fictional temporary files and SQLite memory fixtures used; Tesseract children
closed by existing runner. No temporary database/HTTP services required cleanup.
Future one integrated build remains in ianjames123/oroconnect-mobile.
'''
(D/'FUNCTIONAL-IMPLEMENTATION-RESULTS.txt').open('x',encoding='utf-8').write(report)
skip={'node_modules','vendor','.git','.expo','.build','.build-private','dist','build','.gradle','.test-infrastructure','.codex-tmp','__pycache__','uploads','logs'}
def files():
    out=[]
    for base,dirs,names in os.walk(R,followlinks=False):
        dirs[:]=[d for d in dirs if d not in skip and not(Path(base)/d).is_symlink()and not getattr(Path(base)/d,'is_junction',lambda:False)()]
        for name in names:
            p=Path(base)/name;n=p.relative_to(R).as_posix()
            if n in ['SHA256SUMS.txt','CHECKPOINT-FUNCTIONAL-20261204.json']or p.is_symlink():continue
            if name.startswith('.env')or p.suffix.lower()in{'.keystore','.jks','.hprof','.log'}or name=='credentials.json':continue
            out.append(n)
    return sorted(out)
changes_out=[];diff=[]
for n in files():
    if n.startswith(('backend/','mobile/','tools/'))and old.get(n)!=sha(R/n):
        changes_out.append(dict(path=n,before_sha256=old.get(n),after_sha256=sha(R/n)))
        if n in before:diff.extend(difflib.unified_diff(before[n].decode('utf-8-sig').splitlines(True),(R/n).read_text(encoding='utf-8-sig').splitlines(True),fromfile='accepted2249/'+n,tofile='unified/'+n))
dump(D/'FUNCTIONAL-SOURCE.json',changes_out);(D/'FUNCTIONAL-SOURCE.diff').open('x',encoding='utf-8').write(''.join(diff))
for p in(R/'tools').glob('functional-*.py'):ast.parse(p.read_text(encoding='utf-8'))
paths=files();assert len(paths)==len(set(paths))and all(n in paths for n in old)
for n,h in old.items():
    if n not in allowed:assert sha(R/n)==h,n
# Original nine definitions/decisions were NOT rewritten, along with every other
# historical document outside the explicit allowlist.
(R/'SHA256SUMS.txt').write_text(''.join(sha(R/n)+'  '+n+'\n'for n in paths),encoding='utf-8');pin=sha(R/'SHA256SUMS.txt')
for line in(R/'SHA256SUMS.txt').read_text().splitlines():
    h,n=line.split('  ',1);assert sha(R/n)==h,n
dump(R/'CHECKPOINT-FUNCTIONAL-20261204.json',{'status':'SOURCE_CHECKPOINT_NOT_RELEASE_APPROVAL','manifest_entries':len(paths),'manifest_sha256':pin,
 'previous_manifest_sha256':PIN,'source_files_changed_added':len(changes_out),'original_requirements':93,'additional_independent_gap_identified':False,
 'report':'docs/FUNCTIONAL-IMPLEMENTATION-RESULTS.txt','approval_package':'docs/FUNCTIONAL-EXTERNAL-APPROVAL-PACKAGE.txt','production':'NO-GO'})
print(json.dumps({'status':'PASS','manifest_entries':len(paths),'manifest_sha256':pin,'source_files_changed_added':len(changes_out),'original_requirements':93,'classification_counts':summary['classification_counts'],'production':'NO-GO'}))
