"""One-shot evidence-bound requirement reconciliation and checksum seal. No services."""
from pathlib import Path
import hashlib,json,csv,os,zipfile,difflib,ast
R=Path(__file__).resolve().parents[1];D=R/'docs';V=D/'verification/original-plan-20261204'
PIN='ae3ac09ea238a24b18718fe659fd87fc6d86ba9229d14f8d27cfaf54d6273f4f'
def sha(p):
    with p.open('rb')as f:return hashlib.file_digest(f,'sha256').hexdigest()
def dump(p,v):p.open('x',encoding='utf-8').write(json.dumps(v,indent=2)+'\n')
def table(p,rows):
    with p.open('w',encoding='utf-8',newline='')as f:
        w=csv.DictWriter(f,fieldnames=list(rows[0]));w.writeheader();w.writerows(rows)
def log(name):
    b=(V/name).read_bytes();return b.decode('utf-16'if b.startswith((b'\xff\xfe',b'\xfe\xff'))else'utf-8-sig')
assert sha(R/'SHA256SUMS.txt')==PIN
assert not(V/'SUMMARY.json').exists(),'ONE_SHOT_ALREADY_SEALED'
old={n:h for h,n in(x.split('  ',1)for x in(R/'SHA256SUMS.txt').read_text(encoding='utf-8').splitlines())};assert len(old)==2104
existing={};preserved={}
for name,pin in [('original-plan-before-20261204.zip','7af8f49dc2c72d971d330ab7c8379e80dcb64aabca346b50c440d92232229f31'),('original-plan-native-before-20261204.zip','c35954ae9799296615923e8d67f8c78b98e2762b943ecd7a924184e8b21c7068')]:
    p=D/'checkpoints'/name;assert sha(p)==pin
    with zipfile.ZipFile(p)as z:
        assert z.testzip()is None
        for n in z.namelist():
            b=z.read(n);preserved[n]=b
            if n in old:assert hashlib.sha256(b).hexdigest()==old[n],n
editable={'backend/services/UnifiedServerAuthority.php','docs/ENGINEERING-REQUIREMENT-CLOSURE.csv','docs/MASTER-COMPLETION.csv',
 'docs/OWNER-EXTERNAL-ACTIONS.txt','docs/REGISTRATION-CAPABILITIES.csv','docs/MOBILE-UPLOAD-SCOPE.json','mobile/.easignore',
 'mobile/modules/oroconnect-kyc/android/src/main/java/expo/modules/oroconnectkyc/OroConnectKycModule.kt',
 'mobile/modules/oroconnect-kyc/android/src/main/java/expo/modules/oroconnectkyc/KycCaptureActivity.kt'}
assert editable.issubset(preserved)
for name,pin in old.items():
    if name not in editable:assert sha(R/name)==pin,'UNRELATED_CHANGE:'+name
for name in editable:existing[name]=old[name]
assert '"checks":53' in log('cashier.txt').replace(' ','')
assert '"additional_checks":17' in log('cashier-workflow.txt').replace(' ','')
assert '"checks":28' in log('retention-guard.txt').replace(' ','')
assert '# pass 11' in log('native-source-final.txt')and'# fail 0'in log('native-source-final.txt')
assert '# pass 10' in log('native-flow.txt')and'# fail 0'in log('native-flow.txt')
assert '"total_checks":161' in log('existing-runtime.txt').replace(' ','')
assert '"checks":235'in log('upload-scope.txt').replace(' ','')
assert json.loads((V/'LINT.json').read_text())['exit_code']==0
syntax=json.loads((V/'SYNTAX.json').read_text());assert len(syntax)==7 and all(x['exit_code']==0 for x in syntax)
assert json.loads((V/'CUSTODY-authorized.json').read_text())['status']=='PASS'

# Keep the exact nine questions from the accepted owner record, not paraphrased definitions.
owner=R.parent/'registration-completion-20261202-r1/OWNER-DECISIONS.txt'
questions={line.split(' -- ',1)[0]:line.split(' -- ',1)[1]for line in owner.read_text(encoding='utf-8').splitlines()if line.startswith(('D02.','D04.'))and' -- 'in line}
assert len(questions)==9
choices=[
 ('D02.1','Validate individual physical editions; defer unsupported editions','Explicit three-category edition list; do not promise every issue','Candidate categories do not establish issued-layout support','Owner chooses intended scope; institution validates permitted variants','Issuer, edition, authoritative blank/reference, version, named reviewer','No subscription for scope choice; source validation fees unknown'),
 ('D02.2','Reference-backed sides/field/portrait maps; postpone unavailable layouts','Use issuer-backed per-side references; Postal remains unresolved','Current portrait engine is front-side/profile-specific; wrong geometry can select the wrong face','Institution layout/identity authority plus technical reviewer','Exact sides, literal labels, date/ID formats, portrait region, orientation and quality fixtures','Reviewer work; no verified service quote'),
 ('D02.3','Approved synthetic/blank fixtures and authorized sources; stay synthetic-only otherwise','Safe annotated fixtures plus actual institutional source admission','OCR/face matching and names/purok are not issuer authenticity/residency proof','Institution/controller authorizes processors; owner names technical reviewer','Fixture hashes, calibration criteria/report; actual issuer/source access and complete registry scope','Local fixtures need no paid service; eVerify/vendor access price not established'),
 ('D02.4','Run per-variant parser/camera/gallery/retake tests; remain unaccepted otherwise','Later genuine/device positive and negative tests','Approval words cannot substitute for observations; not a yes/no policy shortcut','Owner session approval and institutional participant authorization','Actual approved APK/device/results after consolidated build; no tests now','Device/reviewer time; genuine service calls separately budgeted'),
 ('D04.1','Reviewed purpose-specific notices; keep real data disabled','Actual versioned upload/OCR, submission, facial capture and facial processing notices','Development fixture notices are not approved legal text','Controller/DPO and applicable legal reviewer; student alone cannot approve','Actual text/languages, lawful basis, purposes, contacts, refusal/appeal, participants, providers/regions/transfers','Review/translation effort; no consent subscription required'),
 ('D04.2','Least privilege and named encrypted-key custody; avoid broad evidence access','Purpose-limited reviewer access, audited export, named key/ACL custodian','Source encryption exists but operational roles and Windows ACL custody are unapproved','Controller/DPO/security custodian','Role/read/display/export matrix, storage locations, key rotation/recovery, ACL verification','Existing storage may suffice; hosting/security operational cost not quoted'),
 ('D04.3','Justified category/case schedules; no invented indefinite retention','Approve triggers/durations/actions/grounds/holds separately per category','Code supports local expiry/erase but cannot choose lawful periods','Controller/DPO/records/legal authority','Approved durations and triggers for drafts/source/portraits/results/revisions/consents/audit/rejections/backups','Storage and review cost depends on selected schedule'),
 ('D04.4','Minimized encrypted copies with hold/restore controls; avoid uncontrolled raw backups','Inventory actual copies first, then object-specific erasure and restoration suppression','Deleting a local file does not establish provider/backup absence','Controller/DPO, backup owner and provider contract owner','Actual copy/object formats, provider terms, deletion/absence APIs if any, holds/restores and proof','Provider/backup costs unknown; do not add unused S3/face-collection services'),
 ('D04.5','Named authorized operation and proof; avoid ad-hoc deletion','Use guarded local worker only after approved scope; separately track provider/backups','New local operator composition exists, but native/destructive execution and external erasure are unaccepted','Controller/DPO/operations; separate exact execution approval','Authorized operator/capabilities, channel/cadence, evidence categories, holds, reconciliation and proof','Local operator code no external license; operations effort not quoted')]
decisions=[]
for id,options,rec,why,authority,needed,cost in choices:
    decisions.append(dict(identifier=id,original_question=questions[id],options=options,recommendation=rec,why_current_is_insufficient=why,
        security_privacy='Deny real processing/automatic approval until the applicable approved evidence and guards pass.',cost=cost,
        approval_authority=authority,work_available_now='Existing synthetic/local implementation retained; native/provider/device campaigns deferred.',
        exact_input=needed,status='NOT APPROVED'if id!='D02.4'else'NOT TESTED; AUTHORIZATION CANNOT SUBSTITUTE FOR OBSERVATION'))
extras=[
 ('GESTURES','How will actual left/right/blink detection meet the original requirement?','CameraX+MLKit supplemental detection with AWS PAD; or evaluated active-PAD provider with exact server-verifiable challenge protocol',
  'Evaluate the no-cost MLKit supplement first, but decide whether gestures are UX guidance or a mandatory server-verifiable gate before changing architecture.',
  'AWS native oval/light challenge does not implement the exact sequence. Client landmarks are not PAD or trusted identity proof.',
  'Owner decides functional assurance; institution/security approves biometric processing and any new provider.',
  'Required sequence/tolerance, whether trusted server gesture proof is mandatory, accepted same-session protocol, model/dependency and evaluation plan.',
  'MLKit SDK no-cost; added model about6.9MB. AWS published US East liveness example USD0.015/check, excludes other calls/tax. New vendor quote unknown.'),
 ('AUTHORITY','Which real sources can support automatic authenticity, residency and duplicate checks?','Authorized current internal masterlist plus issuer service; or licensed institutional KYC source',
  'Ask barangay records custodian to approve a complete current masterlist and identity binding; request PSA eVerify relying-party onboarding for National ID. Treat unsupported issuers as pending/manual.',
  'Existing names/purok matching is only candidate classification. Public QR viewer success is not a server API or complete residency/duplicate search.',
  'Barangay/institution data owner, issuer/relying-party authority, controller/DPO; not student alone.',
  'Custodian/export schema/as-of/jurisdiction/status/stable keys and DOB or approved disambiguation; issuer onboarding/sandbox/result protocol; complete duplicate scope and correction/race rules.',
  'Existing registry integration no external software license inherently required; actual access/review costs unknown. Public viewer does not establish free API pricing.'),
 ('LEDGER','Can the existing internal cashier book be the trusted settlement source?','Private approved cashier export (implemented); or existing signed external ledger inbox',
  'Use internal cashier export if treasurer can supply reconciled settlement/reversal records; do not buy a gateway solely for this requirement.',
  'The prior inbox had no actual producer. New read-only source works, but no real authorized export or refresh mapping is available.',
  'Treasurer/finance data owner authorizes records, namespace, refresh and reconciliation; developer can choose candidate adapter only.',
  'Actual exporter/book owner, field mapping to INTERNAL-CASHIER-CONTRACT.txt, immutable references, refund/void settlement links, refresh/release-reconciliation procedure and snapshot approval.',
  'No extra gateway/subscription for local adapter; operational export/review cost not quoted.'),
 ('FISCAL','Is OroConnect generating an official fiscal receipt or a payment acknowledgment referencing one?','Treasury fiscal system remains official plus nonfiscal OroConnect acknowledgment; or separately specified official receipt issuance',
  'Keep official treasury receipt authority and reference it unless treasurer explicitly authorizes OroConnect fiscal issuance.',
  'Current unique OC numbers/PDFs are NONFISCAL. They cannot be silently relabeled as official receipts.',
  'Treasurer/records/appropriate fiscal authority; not developer alone.',
  'Required receipt type, official reference/display, series/branches/allocation/gaps/reissues/duplicates/void/refund/partial refund rules, collector fields and approved layout.',
  'No software subscription for existing payment record. Official fiscal system costs/rules not established.'),
 ('ASSISTANT','Is grounded paragraph-based FAQ conversation sufficient, or is broader generated conversation required?','Existing genuine Bedrock extractive FAQ with current-fee grounding; or expanded grounded generation needing additional implementation',
  'Start with approved-source FAQ/fee/requirements scope and one low-cost Bedrock text model; explicitly confirm scope instead of silently narrowing the original assistant.',
  'Actual provider adapter and route exist, but they are disabled/unconfigured; no operational genuine AI has been demonstrated.',
  'Owner chooses scope/model/budget; institutional content/data-transfer/privacy owner approves corpus/region/terms.',
  'Approved content/version/hash/expiry/hosts, exact model and region/inference route, IAM/SDK, current price, call/token budget and genuine usefulness/attack tests.',
  'No cost for preparation. AWS dated Nova Micro example USD0.035/1M input and0.14/1M output; CURRENT selected-region rate UNVERIFIED, obtain quote before authorizing charges.'),
 ('SERVICE_POLICY','What approved document/financial values must the actual workflows enforce?','Existing configurable three-service policy; extend only for actual unsupported official rules',
  'Complete SERVICE-FISCAL-CONFIGURATION.csv with the actual service owner and treasurer.',
  'Runtime guards exist, but blank official requirements/fees/proof/staff/eligibility/templates cannot become default permissions.',
  'Service owner, designated processing/pickup staff, treasurer and records/signatory authority.',
  'One completed three-service sheet, explicit conditional rules and proof producer fields; no fabricated eligibility data.',
  'No inherent external service fee; actual fees and any source service cost require institutional values.')]
for id,q,opts,rec,why,who,needed,cost in extras:
    decisions.append(dict(identifier=id,original_question=q,options=opts,recommendation=rec,why_current_is_insufficient=why,
        security_privacy='No real data, new native/provider architecture, paid dispatch or production permission granted by this recommendation.',cost=cost,
        approval_authority=who,work_available_now='Implemented local source/guards retained; source-specific code follows the stated real input/architecture decision.',exact_input=needed,status='NOT APPROVED'))
table(D/'ORIGINAL-PLAN-DECISIONS.csv',decisions)
services=[]
for name in ['Barangay Business Clearance','Barangay Certification','Certificate of Indigency']:
    services.append(dict(document_type=name,approval_reference='REQUIRED; NOT APPROVED',version_effective_expiry='REQUIRED',
        required_resident_fields='REQUIRED from DocumentServicePolicy.RESIDENT_FIELDS',supporting_requirements='REQUIRED ids/labels/conditional rules',
        business_or_purpose_rules='REQUIRED applicable fields and validation',fee_centavos_and_currency='REQUIRED integer PHP centavos; explicit zero/waiver not blank',
        fee_effective_dates_and_waiver_authority='REQUIRED',processing_staff_capabilities='REQUIRED exact designated users/rights',
        processing_attendance_and_proof_codes='REQUIRED',pickup_attendance_representative_proof='REQUIRED separate pickup/representative rules',
        automatic_eligibility_source_rules='REQUIRED actual approved source fields/matching/expiry/outcomes',
        payment_and_receipt_prerequisites='REQUIRED internal cashier/export or signed producer; reconciliation before release',
        fiscal_receipt_type_and_numbering='REQUIRED fiscal authority decision; existing PDF NONFISCAL',
        template_signatory_and_sha256='REQUIRED actual approved artifact/version/signatory',
        status_print_release_rules='REQUIRED approved allowed states and release authority',
        historical_adoption_rules='REQUIRED old requests without snapshots; never reconstruct',status='UNAPPROVED; NO DEFAULT OFFICIAL VALUES'))
table(D/'SERVICE-FISCAL-CONFIGURATION.csv',services)

rows=list(csv.DictReader((D/'ENGINEERING-REQUIREMENT-CLOSURE.csv').open(encoding='utf-8')));assert len(rows)==93
original=[(x['module'],x['requirement'],x['original_requirement'])for x in rows]
blocked={('01B','R24'),('02','D07')}
partial={('01B',k)for k in ['R05','R07','R10','R19','R25','R30','R39','R40']}|{('03','P04'),('08','I08')}
genuine={('01B',k)for k in ['R02','R03','R04','R06','R08','R13','R16','R17','R18','R26','R27','R28','R29','R36','R37','R38']}|{('03','P06')}|{('06','S0'+str(i))for i in range(1,6)}
local={('01B',k)for k in ['R11','R12','R32','R33','R41']}|{('03',k)for k in ['P02','P03','P09']}
for row in rows:
    m=row['module'];k=row['requirement'];key=(m,k)
    row['source_basis']='Original phase0 AUDIT.txt + IMPLEMENTATION-GAPS.csv + owner later explicit requirements; original_requirement text retained.'
    row['remaining_coding']=row['remaining_coding'].removeprefix('NONE independent. ')
    if row['remaining_coding']=='No source-specific coding identified; resolve configuration/approval/acceptance only.':row['remaining_coding']='No additional source change identified for this individual requirement; configuration/acceptance are not completion.'
    row['independent_engineering_state']='RECONCILED AGAINST ORIGINAL FEATURE; NO GLOBAL ENGINEERING-CLOSED CLAIM'
    row['runtime_connection']='Candidate route/controller/service and mobile/admin composition present; no live execution in this review.'
    row['operational_state']='SOURCE PRESENT; NOT DEMONSTRATED AS OPERATIONAL IN ADMITTED FULL RUNTIME'
    row['mock_dependency']='Unit/SQLite/transport fixtures are synthetic; no claim that genuine functionality passed. Runtime must use approved real sources.'
    row['disabled_state']='No production admission; actual private configuration and relevant deployment gates absent/unaccepted.'
    status='IMPLEMENTED BUT AWAITING CONFIGURATION'
    if key in local:status='FULLY IMPLEMENTED LOCALLY'
    if key in genuine:status='IMPLEMENTED BUT AWAITING GENUINE ACCEPTANCE'
    if key in partial:status='PARTIALLY IMPLEMENTED'
    if key in blocked:status='BLOCKED BY UNAVAILABLE EXTERNAL SPECIFICATION'
    if key==('01B','R21'):status='NOT IMPLEMENTED'
    row['exact_completion_status']=status
    row['configuration_requirements']=row['external_dependency']
    row['institutional_dependencies']='Applicable named authority and exact input in ORIGINAL-PLAN-DECISIONS.csv; no decision approved by this review.'
    row['next_action']='ORIGINAL-PLAN-DECISIONS.csv; SERVICE-FISCAL-CONFIGURATION.csv; deferred consolidated acceptance after separate authorization.'
    row['verdict']=status+'; FINAL ACCEPTANCE NOT COMPLETE'
    # Keep previous actual test evidence, explicitly historic unless changed this turn.
    row['test_evidence']='REUSED/HISTORICAL, not rerun: '+row['test_evidence']
    if m=='01B'and k=='R21':
        row['implementation_and_changes']='Foundation look_left/look_right/blink acknowledgment rehearsal ONLY. Actual native Activity invokes AWS oval/light challenge; exact gesture detection/server proof absent.'
        row['runtime_connection']='AWS native SDK capture connected; required exact gesture sequence NOT connected.'
        row['remaining_coding']='OPEN: approved genuine gesture detection/camera integration; trusted server-bound proof if mandatory assurance gate. Explain compatible alternative/cost before provider architecture change.'
        row['operational_state']='REQUIRED GESTURE FEATURE ABSENT; SDK challenge is not a substitute.'
        row['remaining_category']='B C D E'
    if m=='01B'and k=='R07':
        row['remaining_coding']='OPEN: reliable document-boundary/cropped-corner, glare and text-orientation recognition plus issued-variant profile rules/calibration. Existing focus/exposure is not the complete original feature.'
        row['independent_engineering_state']='PARTIAL IMPLEMENTATION; detector choice/criteria and actual profile evidence still required.'
    if m=='01B'and k=='R24':
        row['remaining_coding']='OPEN: actual authorized issuer/masterlist/complete duplicate producer integration; names/purok candidate matching must not grant authenticity/residency.'
        row['runtime_connection']='GenuineRuntime -> AuthorityExchange -> private signed consumer; actual producer absent.'
    if m=='01B'and k=='R30':
        row['implementation_and_changes']+='; new RegistrationRetentionWorker + explicit development operator CLI compose existing local image/metadata engines; approved config/actor/category rechecked at each asset boundary.'
        row['runtime_connection']='Explicit guarded tools/registration-retention-worker.php; no public route/scheduler and no production admission.'
        row['remaining_coding']='OPEN: actual provider/backup/object/restore adapters after inventory. Local operator composition now implemented; native/destructive execution not tested, D04 disabled.'
        row['test_evidence']='Current28 pure plan/revocation wrapper checks PASS; no DB/no erasure. docs/verification/original-plan-20261204/retention-guard.txt'
    if m=='01B'and k in ['R20','R37']:
        row['implementation_and_changes']+='; bridge/Activity now share same official signer/pin/non-debug versus debug-development admission; former Activity dev-only rejection corrected.'
        row['test_evidence']='Current11 source/build-config/recovery and10 JS KYC-flow checks PASS; Kotlin not compiled. Current original-plan verification folder.'
    if m=='01B'and k in ['R25','R40']:
        row['remaining_coding']='Preserve existing server-owned approval/activation. OPEN original mandatory gesture and real authority producer integrations; actual all-gates genuine demonstration absent. Never accept mocks as genuine.'
    if m=='02'and k=='D07':
        row['runtime_connection']='Admin/CSRF eligibility endpoint -> existing decision transaction -> signed inbox; no actual institutional rule producer.'
        row['remaining_coding']='OPEN: approved authoritative eligibility producer and real field/rule mapping. Transport/signatures alone do not decide real eligibility.'
    if m=='03':
        row['implementation_and_changes']+='; DocumentCashierExport now supplies read-only approved internal cashier facts through the existing UnifiedServerAuthority; online payment service not mandatory.'
        row['test_evidence']='Current53 artifact checks +17 new cashier/finance checks PASS; inherited66 and existing161 overlap. Original-plan verification folder; SQLite only.'
        row['runtime_connection']='Existing receipt/reconcile/PDF/read routes -> UnifiedServerAuthority -> approved private cashier export OR existing signed ledger inbox -> finance transactions.'
        row['configuration_requirements']='Actual treasurer-authorized export/source namespace/mapping/pin/refresh/reversal-reconciliation, approved fee/fiscal policy; no real export admitted.'
        if k in ['P01','P07','P08']:
            row['remaining_coding']='Internal bounded export consumer is implemented. Exporter/source-specific mapping needed only if actual cashier cannot produce this contract; official fiscal/partial-reversal extensions remain separately policy-dependent.'
        if k=='P04':row['remaining_coding']='Official fiscal numbering/series/reissue/partial-refund coding NOT IMPLEMENTED if required. Existing unique NONFISCAL payment numbers/ownership must not be relabeled.'
    if m=='07':
        row['runtime_connection']='services/assistant -> ServiceAssistantRuntime -> optional Bedrock Converse -> exact source validation; Android UnifiedServiceScreens. Private config+env gate default off.'
        row['operational_state']='REAL AI DISABLED/UNCONFIGURED; deterministic fallback is operational code only and is labeled NON-AI.'
        row['remaining_coding']='Grounded extractive FAQ runtime implemented. If broader generated conversation is required, additional grounded generation/conversation code remains OPEN; owner must confirm actual scope, not silently narrow it.'
    if m=='08'and k=='I01':row['implementation_and_changes']=row['implementation_and_changes'].replace('215 files','216 files')
    if m=='08':row['operational_state']='CROSS-MODULE SOURCE WIRED; CONSOLIDATED EXECUTION/GENUINE ACCEPTANCE DEFERRED'
assert original==[(x['module'],x['requirement'],x['original_requirement'])for x in rows]
table(D/'ENGINEERING-REQUIREMENT-CLOSURE.csv',rows)
caps=list(csv.DictReader((D/'REGISTRATION-CAPABILITIES.csv').open(encoding='utf-8')))
byid={x['requirement']:x for x in rows if x['module']=='01B'}
for c in caps:
    row=byid[c['requirement']];c['engineering']=row['exact_completion_status'];c['remaining_limit']=row['remaining_coding']+' '+row['external_dependency']
    if c['requirement']in ['R20','R21','R30','R37']:c['actual_source_or_evidence']=row['implementation_and_changes'];c['verification']=row['test_evidence']
table(D/'REGISTRATION-CAPABILITIES.csv',caps)
masters=list(csv.DictReader((D/'MASTER-COMPLETION.csv').open(encoding='utf-8')))
for row in masters:
    m=row['module'];subset=[x for x in rows if x['module']==m]
    row['remaining_coding_requirements']=' | '.join(dict.fromkeys(x['remaining_coding']for x in subset if 'OPEN' in x['remaining_coding']or'NOT IMPLEMENTED'in x['remaining_coding']))or'No new code gap identified for these particular source requirements; actual runtime acceptance is deferred, not PASS.'
    row['external_dependencies']='ORIGINAL-PLAN-DECISIONS.csv; SERVICE-FISCAL-CONFIGURATION.csv. Nine original D02/D04 items unapproved; source-specific coding still open.'
    row['engineering_verdict']='PARTIAL SYSTEM IMPLEMENTATION; CONFIGURATION/GENUINE ACCEPTANCE OPEN; PRODUCTION NO-GO'
    row['exact_next_action']='Resolve exact gesture/source/cashier/fiscal/privacy/service choices; preserve implementations; no repeated general implementation/acceptance campaign.'
    if m=='01B':row['completed_implementation']+='; official capture Activity admission corrected; explicit guarded local retention worker wired, disabled pending D04.'
    if m=='03':row['completed_implementation']+='; actual source-independent internal cashier export consumer connected; no external gateway required.'
    row['actual_test_results']='New lightweight evidence in verification/original-plan-20261204/SUMMARY.json; unchanged previous evidence reused, no consolidated campaign.'
table(D/'MASTER-COMPLETION.csv',masters)
p=D/'OWNER-EXTERNAL-ACTIONS.txt';prior=p.read_text(encoding='utf-8')
p.write_text('CURRENT ORIGINAL-PLAN RECONCILIATION, 2026-12-04\nRead ORIGINAL-PLAN-RESULTS.txt and ORIGINAL-PLAN-DECISIONS.csv first.\nPrior global engineering-closed claims are superseded; exact missing coding remains OPEN.\nNew internal cashier source avoids requiring an external financial service. Local\nretention operator source now exists; D04 and destructive/native acceptance remain\nblocked. New SERVICE-FISCAL-CONFIGURATION.csv collects the actual three-service values.\nNo source/provider/fee/notice or execution approval is granted.\n\n--- PRESERVED PRIOR INPUT INVENTORY (new choices above qualify its generic requests) ---\n'+prior,encoding='utf-8')
source_changes=[];diff=[]
skip={'node_modules','vendor','.git','.expo','.build','.build-private','dist','build','.gradle','.test-infrastructure','.codex-tmp','__pycache__','uploads','logs'}
files=[]
for base,dirs,names in os.walk(R,followlinks=False):
    dirs[:]=[d for d in dirs if d not in skip and not(Path(base)/d).is_symlink()and not getattr(Path(base)/d,'is_junction',lambda:False)()]
    for name in names:
        p=Path(base)/name;n=p.relative_to(R).as_posix()
        if n in ['SHA256SUMS.txt','CHECKPOINT-ORIGINAL-PLAN-20261204.json']or p.is_symlink():continue
        if name.startswith('.env')or p.suffix.lower()in{'.keystore','.jks','.hprof','.log'}or name=='credentials.json':continue
        files.append(n)
for n in sorted(files):
    if n.startswith(('backend/','mobile/','tools/'))and (n not in old or sha(R/n)!=old[n]):
        source_changes.append({'path':n,'before_sha256':old.get(n),'after_sha256':sha(R/n)})
        if n in preserved:diff.extend(difflib.unified_diff(preserved[n].decode('utf-8-sig').splitlines(True),(R/n).read_text(encoding='utf-8-sig').splitlines(True),fromfile='accepted2104/'+n,tofile='unified/'+n))
dump(D/'ORIGINAL-PLAN-SOURCE-CHANGES.json',source_changes)
(D/'ORIGINAL-PLAN.diff').open('x',encoding='utf-8').write(''.join(diff))
summary={'status':'PARTIAL_ORIGINAL_FEATURE_IMPLEMENTATION_NOT_RELEASE_ACCEPTANCE','accepted_entries_verified':2104,'accepted_manifest_sha256':PIN,
 'source_changes':source_changes,'cashier_artifact_checks':53,'new_cashier_finance_checks':17,'inherited_cashier_checks':66,
 'existing_runtime_total_checks':161,'overlapping_counts_not_summed':True,'retention_admission_wrapper_checks':28,
 'native_source_release_recovery_checks':11,'js_kyc_flow_checks':10,'php_syntax_files':7,'lint':'PASS after retained initial new-test lint failure',
 'upload_scope_checks':235,'upload_scope_leaves':216,'upload_scope_bytes':7528547,'requirements':93,
 'status_counts':{s:sum(x['exact_completion_status']==s for x in rows)for s in sorted({x['exact_completion_status']for x in rows})},
 'native_kotlin_compilation':'NOT TESTED','native_mariadb_http':'DEFERRED','retention_db_or_destructive_execution':'NOT TESTED',
 'custody':'CUSTODY-authorized.json PASS; initial PermissionError receipt preserved',
 'new_runtime_services_started':0,'main_xampp_connections':0,'production_operations':0,'genuine_provider_calls':0,
 'genuine_automatic_approval':'MANDATORY; NOT ACCEPTED','global_engineering_complete':False,'production':'NO-GO'}
dump(V/'SUMMARY.json',summary)
# Re-enumerate after final evidence creation; keep EVERY accepted entry and old sidecar.
files.extend(['docs/ORIGINAL-PLAN-SOURCE-CHANGES.json','docs/ORIGINAL-PLAN.diff','docs/verification/original-plan-20261204/SUMMARY.json'])
assert len(files)==len(set(files))and all(n in files for n in old)
assert all(sha(R/n)==pin for n,pin in old.items()if n not in editable),'Unrelated accepted path changed'
for p in [R/'tools/original-plan-preserve.py',Path(__file__)]:ast.parse(p.read_text(encoding='utf-8'))
(R/'SHA256SUMS.txt').write_text(''.join(sha(R/n)+'  '+n+'\n'for n in sorted(files)),encoding='utf-8')
pin=sha(R/'SHA256SUMS.txt')
for line in(R/'SHA256SUMS.txt').read_text(encoding='utf-8').splitlines():
    h,n=line.split('  ',1);assert sha(R/n)==h,n
dump(R/'CHECKPOINT-ORIGINAL-PLAN-20261204.json',{'status':'CHECKSUM_PINNED_PARTIAL_IMPLEMENTATION_NOT_RELEASE_APPROVAL',
 'manifest_entries':len(files),'manifest_sha256':pin,'previous_manifest_sha256':PIN,'report':'docs/ORIGINAL-PLAN-RESULTS.txt','production':'NO-GO'})
print(json.dumps({'status':'PASS','manifest_entries':len(files),'manifest_sha256':pin,'changed_new_source_tool_test_files':len(source_changes),'requirements':93,'production':'NO-GO'}))
