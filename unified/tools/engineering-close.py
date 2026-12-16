"""Finalize the authorized engineering-first checkpoint ONLY. No lab/build/network.
Preserves the accepted 1851 archive, every earlier path and all failed reports.
The pin sidecar is excluded from its own manifest to avoid recursive hashing.
"""
from pathlib import Path
import ast,csv,difflib,hashlib,json,os,zipfile
R=Path(__file__).resolve().parents[1];D=R/'docs';V=D/'verification'
def sha(p):
 h=hashlib.sha256()
 with p.open('rb')as f:
  for b in iter(lambda:f.read(1048576),b''):h.update(b)
 return h.hexdigest()
def dump(p,v):p.write_text(json.dumps(v,indent=2,ensure_ascii=False)+'\n',encoding='utf-8',newline='\n')
def table(p,fields,rows):
 with p.open('w',encoding='utf-8',newline='')as f:
  w=csv.DictWriter(f,fieldnames=fields);w.writeheader();w.writerows(rows)
accepted='e6decc4e9df1bf240eff428d0fd825712a0b078cc7b03d7123dae3c3da43c253'
archive=D/'checkpoints/unified-1851-20261203.zip'
assert sha(R/'SHA256SUMS.txt')==accepted,'Do not reconsume this finalization'
assert sha(archive)=='addc15fb00c86ea142b4cc899eef76543717c5aca13376600b5ce652411160e6'
assert not (V/'ENGINEERING-FIRST-SUMMARY.json').exists(),'Preserve prior engineering evidence'
assert json.loads((V/'CUSTODY-current.json').read_text())['status']=='PASS'
assert sha(R/'mobile/package-lock.json')=='3a3a5800492c12fd13926b99e6575c77e1b63ca321ce66299e030b04f4aad15c'
groups=['php-current','assistant','mobile','privacy-current','frontend','types','lint','a1','harness','upload-scope','syntax']
runs={}
for group in groups:
 folders=[p for p in V.glob('engineering-'+group+'-*')if(p/'RESULTS.json').is_file()]
 p=max(folders,key=lambda p:(p/'RESULTS.json').stat().st_mtime_ns)
 results=json.loads((p/'RESULTS.json').read_text());assert results and all(x['exit_code']==0 for x in results),(group,results)
 runs[group]={'path':p.relative_to(R).as_posix(),'results':results,'results_sha256':sha(p/'RESULTS.json')}
for p in (R/'tools').glob('*.py'):ast.parse(p.read_text(encoding='utf-8'),filename=p.name)
module_fields=['module','original_requirements','completed_implementation','actual_test_results','remaining_coding_requirements','external_dependencies','deferred_acceptance','engineering_verdict','exact_next_action']
modules=[
 ['01B','ID-first intake/capture/upload/OCR/portrait; OTP/consent; genuine liveness/comparison; authenticity/residency; automatic approval/activation/fresh login; corrections/retention',
  'Accepted registration engine preserved, including shared transaction mutex, D06 same-account resubmission, signed authority exchange and local evidence retention. Shared strict JSON remains closed for intake. No registration rebuild.',
  '406 field-policy +155 strict-JSON checks PASS; protected 70/267/442-entry checkpoints PASS. Prior synthetic auto-approval is historical intermediate evidence, not new genuine acceptance.',
  'R07 automated blur/glare/corner detector remains unimplemented; accepted detector criteria/quality profiles and fixture corpus are absent. Actual institutional authority producer and provider/backup erasure adapters depend on unavailable source/location protocols.',
  'D02 exact variants/sides/portrait maps/quality criteria and accepted fixtures; D04 notices/access/retention/backup/rights; authenticity/residency/duplicate source specification and access; AWS/SMTP/calibration/IAM/participants/budget',
  'Current native MariaDB/HTTP, human UI, APK/device and genuine positive/negative automatic approval NOT TESTED',
  'ENGINEERING PARTIAL; external specifications and genuine acceptance pending',
  'Obtain the exact records in REGISTRATION-AUTHORITY-SOURCE-REQUEST.txt and existing nine D02/D04 decisions; do not invent sources or replace automatic approval with permanent manual-only approval.'],
 ['02','Exactly three new services; required information/purpose/business data; supporting requirements; versioned fees/quotes; status/history; eligible approval; approved templates/signatories and pickup',
  'Fixed undefined catalogue PDO; tested shared catalogue; bounded strict document JSON; private approved policy + immutable request snapshot; current-context requirements; mobile/admin policy and fee pins; source-owned eligibility engine; template byte/signatory admission; existing locked workflow/history/PDF retained.',
  'Document compliance149; eligibility165; catalogue/actual TCPDF155 checks PASS (overlapping shared fixtures). 49 mobile and11 mounted admin tests PASS.',
  'Actual source-specific eligibility producer/dispatch and historical fee/policy adoption remain blocked by their institutional protocol/cutover specification; no independent approval Boolean is substituted.',
  'Approved per-type fields/proofs/requirements/representatives, fee schedule/waiver, eligibility source, historical cutover and exact template/signatory hashes',
  'Additive MariaDB migration13 statements across finance/policy, locking/concurrency/HTTP, current web bundle/UI and physical request/print/pickup acceptance deferred',
  'ENGINEERING PARTIAL; source-dependent eligibility/cutover integration blocked',
  'Approve real service policy/source/cutover artifacts; use existing consolidated campaign after meaningful resource change and session approval.'],
 ['04','Designated staff; processing and pickup attendance; ownership; proof/reason/escalation; immutable correction/audit history; release guard',
  'Separate processing/pickup outcomes with attendee type, approved proof/requirement codes, explicit selections, per-stage compare-and-set predecessor, immutable context hashes and operation idempotency. Changed resident/request/fee/policy invalidates stale verification. No extra ID photo or biometric claim.',
  '149 compliance checks, eligibility/audit rollback coverage and mounted explicit pickup handoff PASS; foreign/pending/undesignated actors rejected.',
  'No additional independent code identified for the current contract; representative-specific rule changes must follow the actual approved policy rather than invented rights.',
  'Designated staff capabilities and approved per-type proof/representative policy',
  'MariaDB row-lock/concurrent corrections, real staff procedure and browser/Android release acceptance NOT TESTED',
  'ENGINEERING COMPLETE FOR CURRENT CONTRACT; EXTERNAL ACCEPTANCE PENDING',
  'Review policy/proof codes and staff grants, then accept both phases in the same integrated campaign.'],
 ['03','Owned payment evidence; approved immutable fee; trusted ledger; exactly-once receipt; download/print; refund/void/reversal/audit; release prerequisites',
  'Existing signed ledger adapter retained. Processing review gates runtime collection; exact owner/resident/fee/reversal binding; safe immutable reversal history in admin/mobile; PDF now uses installed TCPDF with private scratch and cURL guard, not absent Dompdf; existing Android print bridge retained.',
  '160 signed-ledger SQLite checks PASS; actual local TCPDF PDF generation PASS in155-check catalogue/PDF suite; owned native print-boundary tests PASS within49 mobile tests.',
  'Institution-specific ledger producer and any official fiscal receipt/renumbering/reissue format need their real specifications. Current payment records are explicitly nonfiscal; no unsupported partial refund or second receipt is invented.',
  'Approved cashier roles, settled-ledger producer/protocol, fee exemptions and fiscal numbering/refund/void/reissue policy',
  'MariaDB/HTTP/concurrency, actual ledger and browser/physical print-save acceptance NOT TESTED',
  'ENGINEERING PARTIAL; external ledger/fiscal integration blocked',
  'Obtain approved ledger/fiscal source contract; keep unknown payments unsettled and original reversal history intact.'],
 ['05','Actual registration/resident/document/payment/appointment/complaint/admin activity aggregates; dates/status definitions; accurate refund/void totals; authorization; empty/errors',
  'One owned read snapshot; true resident verification/masterlist/source and linked/unlinked cohorts, separate from accounts; Manila half-open dates; lifetime receipt-cohort totals kept distinct from event-period collections/reversals; no guessed zero/fee/population; stale browser responses retired.',
  '114 SQLite analytics checks PASS;3 mounted analytics cases PASS (part of11 admin tests). MariaDB READ ONLY/REPEATABLE READ syntax checked against primary documentation only.',
  'No additional independent code identified for the explicit cohort definitions. Index/performance changes await actual isolated MariaDB EXPLAIN and representative nonpersonal volume.',
  'Owner acceptance of reporting definitions and authoritative resident-data coverage; institutional revenue classification',
  'MariaDB consistent-snapshot/concurrent-write/EXPLAIN and human charts/date-boundary review NOT TESTED',
  'ENGINEERING COMPLETE FOR CURRENT DEFINITIONS; EXTERNAL ACCEPTANCE PENDING',
  'Accept the stated cohort versus event-period definitions in the consolidated native/browser campaign.'],
 ['06','Scoped Android FLAG_SECURE on registration/ID/biometric/resident screens; lifecycle/task switcher; preserve other flag owners and normal state',
  'Corrected detach/reattach baseline tracking with weak per-window ownership. Hide background content while retaining lease and mounted form/picker state; render gates on focus/readiness; late leases retired; guest capture/liveness/status/review wrappers added.',
  '4 mounted sensitive-lifecycle cases and6 lease/config/navigation checks PASS within49 mobile tests; latest10 privacy/payment/assistant checks PASS. Native Kotlin not compiled or physically executed.',
  'No additional independent source changes identified; actual native/device failures, if found, require targeted correction.',
  'Compatible reviewed APK build and authorized physical Android access',
  'Native compilation, screenshot/recording/task switcher/rotation/native activity recreation and overlapping lease acceptance NOT TESTED',
  'ENGINEERING COMPLETE AT SOURCE LEVEL; NATIVE ACCEPTANCE PENDING',
  'Build once from the revised unified source scope after separate build/access/quota approval; perform actual device checks.'],
 ['07','Approved-source service/document/registration guidance and fees; citations; conversation/errors; actual AI architecture where required; secure server provider and truthful fallback',
  'Bounded10-turn memory-only conversation; expiry/version/hash-approved private corpus artifact; registration/general topics; current server document fees; citations and explicit non-AI fallback. Candidate Bedrock Converse source-selector adapter has IAM-only server credentials, TLS/time/token/retry bounds and expiring per-actor/global before-dispatch budget.',
  '120 assistant checks PASS including fake SDK transport, canonical output, quota and pinned corpus;3 mounted conversation cases PASS within49 mobile tests. Genuine provider calls0.',
  'Institution must select/accept provider/model and approved answering/content requirements. Implement only any source-specific differences required by that choice. This is an optional AI source ranker with grounded guide output, not an accepted free-form generative chatbot.',
  'Approved corpus, provider/model/region/SDK artifact/IAM and explicit cost/dispatch authorization; registration biometric approval does not grant assistant AI budget',
  'Genuine AI output/availability/cost/attack testing and human guidance usefulness NOT TESTED',
  'ENGINEERING PARTIAL; genuine assistant specification/configuration and acceptance pending',
  'Review the candidate provider/content contract; keep dispatch disabled and label deterministic results truthfully.'],
 ['08','One mobile/admin/API/auth/CSRF/schema; activation-to-login; document/requester/payment/release; analytics/assistant; appointments/complaints; failure/cleanup/security',
  'One unified candidate retained; existing appointment/complaint workflow reused; closed request contracts and admin document-to-finance navigation integrated. Deferred native campaign now includes policy schema, processing/pickup, catalogue, owned PDF/401 and five receipt/refund/void lifecycles. PHP extension probe added before future startup. No service was launched.',
  '49 focused mobile +11 mounted admin PASS; TypeScript PASS; changed lint PASS with final0 warnings;164 PHP source syntax PASS;79 inert document-locking +33 history +4 transaction +6 finance guard checks PASS;6 offline harness guards;234 upload/dependency checks.',
  'Source-dependent integrations above remain blocked; no unrelated appointment/complaint rewrite or speculative capacity/holiday policy added. Fix only defects evidenced by consolidated acceptance.',
  'All preceding policy/source approvals, adequate hardware and approved existing Expo account/build access/quota; same official package/signing identity',
  'Native DB/HTTP, current bundle builds, full current regressions/browser, APK/device, genuine providers and final coordinated release all deferred',
  'ENGINEERING PARTIAL; CONSOLIDATED ACCEPTANCE DEFERRED; PRODUCTION NO-GO',
  'Follow the one updated CONSOLIDATED-ACCEPTANCE.txt after prerequisites and explicit session/build/provider approvals. No RAM polling or deployment now.'],
]
rows=[dict(zip(module_fields,m))for m in modules];table(D/'MASTER-COMPLETION.csv',module_fields,rows)

# Requirement-level traceability, retaining all existing41 registration entries.
fields=['module','requirement','original_requirement','implementation_and_changes','test_evidence','remaining_coding','external_dependency','deferred_acceptance','verdict','next_action']
requirements=[]
with(D/'REGISTRATION-CAPABILITIES.csv').open(encoding='utf-8',newline='')as f:
 for x in csv.DictReader(f):
  requirements.append(dict(zip(fields,['01B',x['requirement'],x['required_behavior'],x['actual_source_or_evidence'],
   x['verification']+'; current focused tests are recorded separately in ENGINEERING-FIRST-SUMMARY.json',
   rows[0]['remaining_coding_requirements']if x['requirement']in{'R07','R24','R30'}else'Existing implementation retained; no independent change identified',
   x['remaining_limit'],rows[0]['deferred_acceptance'],x['engineering'],rows[0]['exact_next_action']])))
detail={
 '02':[
 ('D01','Exactly three canonical new services','DocumentRequestCatalog; DocumentServiceCatalog; DocumentCatalogPdfTest'),
 ('D02','Owned request creation, purpose and business fields','DocumentController strict input; DocumentWorkflowService; DocumentCreateLockingTest79'),
 ('D03','Required applicant information and supporting requirements','DocumentServicePolicy; DocumentComplianceService.bindCreatedRequest/context;149 compliance checks'),
 ('D04','Approved fee version and immutable fee snapshot','DocumentFinanceService; expected_fee_version + expected_policy_sha256 in mobile/admin;160 finance checks'),
 ('D05','Stale quote and changed requirements','DocumentWorkflowService before new creation; strict hash binding;79 locking checks'),
 ('D06','Status tracking, approved transitions and history','DocumentWorkflowService; DocumentStatusHistory;33 history checks'),
 ('D07','Machine-verifiable eligibility reasons and automatic eligible approval','DocumentEligibilityService; immutable decisions;165 SQLite checks; actual source absent'),
 ('D08','Document PDF/layout/signatory authorization','DocumentTemplateAdmission same-byte hash; DocumentComplianceService.authorizePrint; approved file hashes still required'),
 ('D09','Pickup/release and historical cutover','Independent processing/pickup stages + paid/unreversed gate; old snapshots never reconstructed'),
 ('D10','Resident/admin integration, notifications and history','RequestDocumentScreen; WalkInDocumentModal; DocumentDetailModal finance link; existing post-commit notifications retained; actual delivery untested')],
 '04':[
 ('V01','Designated authorized staff and verified session scope','DocumentFinanceAuthority requester.verify; verified actor + approved policy reference'),
 ('V02','Owner/resident/request context','DocumentComplianceService.context digest; cross-owner and changed data tests'),
 ('V03','Processing versus pickup attendance','recordRequester stage/attendee/proof/requirements contract; explicit UI selections'),
 ('V04','Mismatch/manual review and reason requirements','Existing closed reason/outcome map reused; incomplete proof cannot verify'),
 ('V05','Audited corrections without history rewrite','expected_check_id per-stage predecessor, operation payload/context binding; no update/delete path'),
 ('V06','Release and print guards','assertStage processing/pickup plus exact owner/payment; no image/biometric proof invented')],
 '03':[
 ('P01','Trusted payment evidence and ownership','DocumentLedgerInbox/UnifiedServerAuthority; exact request/owner/resident/amount/state binding'),
 ('P02','Immutable fee and zero/unknown distinction','DocumentFinanceService snapshots; zero waiver still needs trusted evidence'),
 ('P03','Exactly-once transactional payment/receipt','Unique request/payment/operation IDs; stable replay; actor/request/receipt lock order'),
 ('P04','Financial numbering and receipt ownership','Server random unique OC identifier; nonfiscal label; no unapproved fiscal numbering'),
 ('P05','Actual PDF/download and private storage','PaymentRecordPdf uses installed TCPDF/cURL; actual PDF bytes tested, private scratch guard'),
 ('P06','Native print/save dialog boundary','Existing PaymentPdfPrint + paymentPdfBase64; test dialog request is not printed-success claim'),
 ('P07','Trusted full refund','Signed reversal must match original receipt and full amount; retained original'),
 ('P08','Trusted void','Separate successful signed void, replay rejection and unreversed release gate'),
 ('P09','Reversal history and audit visibility','Safe id/kind/reason/time exposed; ledger references/evidence hashes withheld'),
 ('P10','Uncertain operations and document release','Admin mutation uncertainty blocks further mutation; current processing/pickup and unreversed payment gates')],
 '05':[
 ('A01','Registration cohorts','Actual registration_intakes.workflow_state and users.verification_status, not census population'),
 ('A02','Resident counts/provenance','Actual residents verification/masterlist/record_source and linked/unlinked counts'),
 ('A03','Document/appointment/complaint/admin activity statistics','Fixed server aggregate queries; no truncated-list-derived totals'),
 ('A04','Financial totals/refund/void','Lifetime issued-receipt cohort distinct from event-period settled reversals; unique event prevents double counting'),
 ('A05','Dates and snapshot consistency','Manila half-open UTC range; owned read transaction; MariaDB next-transaction READ ONLY/REPEATABLE READ'),
 ('A06','Admin authorization/empty/errors','Verified admin checked in snapshot; frontend rejects invalid snapshots and stale responses; no invented zeros')],
 '06':[
 ('S01','Registration/ID/biometric coverage','SensitiveScreen wrappers on canonical intake/KYC plus guest camera/liveness/status/capture/review'),
 ('S02','Sensitive resident/receipt coverage','Authenticated navigator plus PaymentRecordsScreen leases'),
 ('S03','Native screenshot/recording guard','SensitiveWindow FLAG_SECURE; actual device protection untested'),
 ('S04','Background/task-switcher and state preservation','Keep native lease, hide admitted content, retain mounted form/picker state'),
 ('S05','Restore owned flags and handle focus/late acquisition','Weak window baselines survive detach; preserve pre-existing flag;4 React lifecycle tests plus lease tests')],
 '07':[
 ('G01','Approved-source retrieval','Private pinned canonical JSON corpus with per-source expiry/version/hash'),
 ('G02','Requirements and current fees','Three document topics plus registration/general guidance; no invented fee for non-document topics'),
 ('G03','Grounding and citations','At most3 approved sources; provider can select indices only; arbitrary provider text rejected'),
 ('G04','Bounded conversation/loading/error','10 local turns, explicit clear, background retirement, sanitized errors; no conversation DB'),
 ('G05','Provider-independent adapter and genuine AI boundary','ServiceAssistant Closure port; candidate Bedrock Converse adapter; unconfigured SDK/provider cannot call genuine services'),
 ('G06','Server configuration/security/cost','No raw question/resident data sent; approved model/region/IAM only;10s timeout/no retry/64-token cap; policy budget reserved before dispatch'),
 ('G07','Honest fallback/unsupported questions','Non-AI mode shown, no unapproved-source answer, outage/invalid response falls back to approved guide')],
 '08':[
 ('I01','One app/project/candidate and API routing','One unified source tree; existingianjames123/oroconnect-mobile project; exact local upload allowlist215 files'),
 ('I02','Authentication/authorization/CSRF and activation/fresh login','Existing approved registration/session/API boundaries retained; normal account services never use pending-applicant capability'),
 ('I03','Schema compatibility and locked shared transactions','Existing four registration tables untouched; original9 finance statements plus4 policy statements are additive plans only'),
 ('I04','Documents/requester/payment/release/navigation','Shared existing requests and resident ownership; document-to-finance link and current proof/fee pins'),
 ('I05','Analytics/assistant wiring','Shared admitted controller/router/auth/client; no privileged mobile provider credentials'),
 ('I06','Appointments and complaints','Existing schedule/booking/cancellation/ownership/complaint/audit functionality retained, not rewritten from an invented feature list'),
 ('I07','Failure/uncertainty/isolation/cleanup','Checked transactions, strict audit rollback, no auto retries; native campaign resource512MiB/identity/loopback/cleanup guards unchanged'),
 ('I08','One consolidated acceptance/release','Current source handoff revised; prior build/export not claimed current; final coordinated deployment requires explicit approval')]
}
by={x['module']:x for x in rows}
for mod,items in detail.items():
 x=by[mod]
 for ident,requirement,source in items:
  requirements.append(dict(zip(fields,[mod,ident,requirement,source,x['actual_test_results'],x['remaining_coding_requirements'],x['external_dependencies'],x['deferred_acceptance'],x['engineering_verdict'],x['exact_next_action']])))
table(D/'ENGINEERING-REQUIREMENT-CLOSURE.csv',fields,requirements)

(D/'CONSOLIDATED-ACCEPTANCE.txt').write_text(r'''ONE CONSOLIDATED ACCEPTANCE CAMPAIGN -- PREPARED, NOT AUTHORIZED TO LAUNCH
2026-12-04. Replaces the older plan preserved in the accepted1851 archive.
One unified candidate, existing ianjames123/oroconnect-mobile project and official
OroConnect application. No new reopening generation, duplicate Expo project or
automatic test/build/provider/deployment execution is authorized by this document.

CURRENT STOP: Engineering-first; native MariaDB/HTTP, repeated RAM checks,
comprehensive browser/device, Gradle/EAS/APK and genuine provider/SMTP acceptance
remain DEFERRED. Historical RAM below512MiB stopped before startup; do not lower
that guard or poll without a meaningful environment change and session approval.
Genuine automatic registration approval is mandatory. Production remains NO-GO.

GATE0: REQUIRED SPECIFICATIONS / AUTHORIZATION
Read MASTER-COMPLETION.csv, ENGINEERING-REQUIREMENT-CLOSURE.csv and existing nine
D02/D04 decisions in registration-completion-20261202-r1/OWNER-DECISIONS.txt.
Use REGISTRATION-AUTHORITY-SOURCE-REQUEST.txt for exact authenticity/residency/
duplicate source and producer/protocol/access requirements. Require actual card
variants/sides/portrait/field/quality maps, accepted fixtures and privacy/access/
encryption/retention/backup/rights approval. R07 automatic blur/glare/corner
detection is NOT implemented; approve criteria/detector/fixtures before that
remaining implementation. Do not label manual preview as automatic detection.
Implement only source-specific authority/erasure adapter differences supported by
those real specifications; never invent a genuine registry or deletion location.
Approve the three document services' required fields/supporting proofs/stages/
representatives, fee/waiver schedule, eligibility source, historical cutover and
exact template/signatory hashes. Old requests never gain invented past snapshots.
Approve cashier/staff grants and settled-ledger producer/protocol. Current payment
records are nonfiscal; official numbering/reissue/partial refund needs its own
specification. Accept analytics cohort/event-period definitions and data coverage.
Approve assistant corpus/provider/model/region/SDK/IAM and expiring call budget
separately; candidate Bedrock source ranking is not an accepted free-form chatbot.
Genuine development HTTPS/backend/SMTP/AWS/IAM/trial/participants/consent/budget/
calibration requires explicit institutional authorization. Never send secrets in
chat or use biometric consent as unrelated assistant-provider approval.

GATE1: FUTURE SOURCE AND DISPOSABLE NATIVE CAMPAIGN
Only after a meaningful resource change and explicit owner session approval,
verify current source manifest/protected baselines and isolated runtime inputs.
No old lab, database/token, main-XAMPP credentials or production endpoint.
Future PowerShell sequence, cwd development/defense2/unified; DO NOT EXECUTE NOW:
1 & 'C:\Users\USER\AppData\Local\Python\pythoncore-3.14-64\python.exe' -B .\tools\registration-native-lab.py --check-only
  Immediately: $oroUnifiedCheckExit = $LASTEXITCODE; Write-Output "NATIVE_CHECK_EXIT_CODE=$oroUnifiedCheckExit"
2 Only after actual PASS, >=512 MiB and all guards, in owner interactive console:
  & 'C:\Users\USER\AppData\Local\Python\pythoncore-3.14-64\python.exe' -B .\tools\registration-native-lab.py --execute-owner-console
  Immediately: $oroUnifiedCampaignExit = $LASTEXITCODE; Write-Output "NATIVE_CAMPAIGN_EXIT_CODE=$oroUnifiedCampaignExit"
Existing harness owns a fresh private OS-temp datadir/random nonroot schema,
loopback33965 database/33939 HTTP, fake OTP and synthetic data only. Extensions
PDO/fileinfo/GD/mbstring/OpenSSL/cURL are probed before future startup. Original
runtime/resource/deadline/identity/isolation guards and owned-only graceful cleanup
are retained. Never use a historical coarse timestamp to signal a process; the
official harness takes fresh exact generation snapshots. No force kill/retry.
Required actual native evidence: registration intake/encrypted upload/real
Tesseract/provenance/correction/consent/fake OTP/one immutable pending submission;
D06 same-account correction/resubmission/concurrent approval, fresh revision/
evidence/OTP/KYC and capability retirement; synthetic automatic activation/resident
link/fresh login, negative/pending/manual handling; retention holds/triggers/proof.
Then exclusive finance9+policy4 additive migration, foreign keys/constraints/
rollback and partial migration STOP; three service workflows/current fee+policy
catalogue, stale quote rejection, separate processing/pickup/correction/history;
trusted synthetic ledger, exactly-once receipt, successful refund/void and retained
original/reversal history, print/release gates. HTTP actual owned%PDF- download,
private cache/MIME, anonymous/foreign rejection. Analytics exact same-DB counts,
dates, both financial definitions, true MariaDB consistent snapshots and EXPLAIN
before any speculative index. Existing authentication/CSRF/roles, appointments/
cancellation/official schedules, complaints/response/audit/notifications included.

GATE2: CURRENT WEB BUILD AND SUPERVISED HUMAN BROWSER
Build current web assets once using the existing unified build configuration.
Do not reuse the older export/bundle as current evidence. Bind each actual browser
requestID to the same server labID/draft/DB. Stop on missing checkpoint evidence.
Human flow: synthetic capture/OCR/correction/required fields/consent/fake OTP/one
pending submission/Admin Review/activation guard; documents/purpose/business/
fee+policy change, processing/pickup/correction/history, payment/refund/void/PDF/
print/release, notifications, analytics filters/errors/counts, assistant sources/
modes/unsupported/provider errors, appointments and complaints. Use reviewed bounded
session/cutoff/cleanup; no old launcher reuse. API checks are not human acceptance.

GATE3: ONE REVISED APK HANDOFF
Current MOBILE-UPLOAD-SCOPE.json/.easignore admits215 exact files;234 local
dependency/scope checks PASS, no upload. Lock remains SDK54.0.37,React19.1.0,
RN0.81.5,file-system19.0.24. Native privacy source changed; prior build/export is
historical. Owner separately approves exact source upload/build/access/free quota;
inspect existing account authentication/signing custody then. No new project.
Unauthenticated internal links were historicallyON and remain unchanged; resolve
private download access before a sensitive build without silently changing
existing users' links or incurring charges. Preserve installed production APK.
Existing internal development identitycom.oroconnect.mobile.kycdev prevents its
replacement; eventual official coordinated release remainscom.oroconnect.mobile
with the original signer and reviewed release-approval pin. No uninstall/data clear.

GATE4: PHYSICAL ANDROID, THEN SPECIFICALLY AUTHORIZED GENUINE TRIAL
Synthetic device tests first: camera/gallery/permissions/cancel/rotation/background/
process restart/owned temp cleanup/ID review. Postal stays blocked without approved
layout/sides/parsing fixtures. Verify actual trusted API TLS/cookies/CSRF, document/
finance/status/history/print-save/assistant/appointment/complaint flows. Actually
attempt screenshots/recording/task-switcher on ID/biometric/resident/receipt screens;
test overlapping leases/new windows/pre-existing flags and restoration. No claim
against external cameras/rooted-device capture. Native source tests are insufficient.
Only after explicit institution/provider/participant authorization: genuine ID
evidence/authenticity/residency/duplicate source, actual SMTP OTP, biometric consent,
actual AWS liveness/PAD/server face comparison and approved calibrated thresholds,
freshness/ownership/integrity/replay/eligibility must all pass. Successful genuine
registration MUST automatically approve+activate/link the resident and permit fresh
normal login WITHOUT administrator intervention. Missing/failed/expired/unsupported/
suspicious/uncertain facts remain pending/manual. Record genuine positive/negative
trials, actual quota and policy/source versions; never log IDs/biometrics/secrets.
Synthetic or mocked results cannot accept genuine accounts or production approval.

GATE5: CONSOLIDATED ACCEPTANCE AND A SEPARATE RELEASE DECISION
Keep unit/SQLite, native MariaDB/HTTP, mounted components, human browser, physical
device and genuine external results distinct, with actual IDs/counts/pins and
PASS/FAIL/PARTIAL/NOT TESTED. Do not sum overlapping suites. Stop on failures and
preserve receipts/partial state. Gracefully clean only proven owned services and
verify original generations/hashes; no bare-PID/port termination. All independent
engineering and mandatory genuine acceptance must pass before owner review of one
coordinated official backend/admin/additive migrations/APK release. Require exact
backup/restore/rollback, old account/data/signer compatibility and true external
laptop/mobile-data end-to-end verification. Deployment/ingress/writer operations
need explicit separate approval; no release operation is authorized here.
''',encoding='utf-8',newline='\n')

process=json.loads((V/'ENGINEERING-PROCESS-IDENTITY.json').read_text())
process_review={'source_receipt_sha256':sha(V/'ENGINEERING-PROCESS-IDENTITY.json'),
 'current_main_process_running':process.get('process_id')==9292 and process.get('main_defaults_configuration_present')is True and not process.get('disposable_configuration_present'),
 'raw_minus_recorded_creation_ticks':process.get('creation_ticks',0)-process.get('expected_creation_ticks',0),
 'matches_recorded_microsecond_bucket':process.get('creation_ticks',-1)//10==process.get('expected_creation_ticks',-20)//10,
 'exact_historical_100ns_generation_match':'UNVERIFIED; prior timestamp comparison differs by8 ticks (0.8 microseconds); no repeat observation or guard weakening',
 'conclusion':'Expected executable/configuration and present main process observed. This is not database-content verification or proof of an intervening restart. No service action or database connection occurred.',
 'future_cleanup':'Official native harness must continue taking its own fresh exact process-generation snapshot. No stop/cleanup is authorized or needed from this historical comparison.'}
dump(V/'ENGINEERING-PROCESS-RECONCILIATION.json',process_review)

summary={'status':'ENGINEERING_CHECKPOINT_NOT_RELEASE_ACCEPTANCE','date':'2026-12-04 Asia/Manila','accepted_checkpoint_entries':1851,'accepted_manifest_sha256':accepted,
 'accepted_archive_sha256':sha(archive),'runs':runs,'module_tracker':'docs/MASTER-COMPLETION.csv','requirement_tracker':'docs/ENGINEERING-REQUIREMENT-CLOSURE.csv','requirements':len(requirements),
 'test_count_note':'Do not add overlapping SQLite suites or the10 privacy cases to the49-test mobile suite. Historical full437-mobile/19-admin and712-A1 reports are not current full acceptance.',
 'current_php_checks':{'document_eligibility':165,'document_catalogue_actual_tcpdf':155,'analytics':114,'assistant':120,'signed_ledger_regression':160},
 'field_policy_checks':406,'strict_json_checks':155,'mobile_focused':49,'mobile_latest_subset':10,'admin_mounted':11,'php_syntax_files':164,
 'remaining_registration_coding':['R07 automated blur/glare/corner detector and accepted criteria/fixtures','Actual institutional authority producer and approved source-specific privacy/erasure adapters'],
 'genuine_automatic_registration_approval':'MANDATORY; source architecture retained; genuine end-to-end NOT TESTED',
 'native_mariadb_http':'DEFERRED: historical RAM gate blocked; no RAM check, DB startup, HTTP server or acceptance attempt executed this engineering pass',
 'current_bundles':'NOT REBUILT; rebuild once for consolidated browser/APK acceptance, never reuse an older export as current source evidence',
 'main_process':process_review,'custody':json.loads((V/'CUSTODY-current.json').read_text()),
 'protected_runtime':'No database connection or service operation. Database contents were not inspected and no claim is made about unrelated external writers.',
 'source_build_scope':'Updated local215-file allowlist and234 checks PASS; no upload/archive generation/EAS login/build/account-setting change',
 'services_started':0,'services_stopped':0,'production_operations':0,'main_xampp_database_connections':0,'ram_polls':0,'gradle_cloud_builds':0,'genuine_provider_calls':0,'genuine_identity_data':False,'apk_changes':False,
 'production':'NO-GO','next_action':'Institution/owner review of exact external policy/source inputs, then one consolidated acceptance after resources and separate session/build/provider approvals. No automatic execution.'}
dump(V/'ENGINEERING-FIRST-SUMMARY.json',summary)
old_summary=json.loads((V/'MODULES-COMPLETION-SUMMARY.json').read_text());old_summary['current_engineering_summary']='docs/verification/ENGINEERING-FIRST-SUMMARY.json';old_summary['current_status']='SUPERSEDED by2026-12-04 engineering-first checkpoint; old test/native observations are historical';dump(V/'MODULES-COMPLETION-SUMMARY.json',old_summary)
prefix='''CURRENT ENGINEERING-FIRST CHECKPOINT -- 2026-12-04
Follow MASTER-COMPLETION.csv (nine columns) and ENGINEERING-REQUIREMENT-CLOSURE.csv.
ENGINEERING-FIRST-RESULTS.txt and verification/ENGINEERING-FIRST-SUMMARY.json are
current. Accepted1851-entry checkpoint was verified and preserved before editing.
All work stayed in this unified candidate. Resource polling, native MariaDB/HTTP,
web/APK builds, comprehensive browser/device and genuine provider/OTP acceptance
are deliberately DEFERRED; no512MiB threshold or generation guard was lowered.
Registration is NOT complete. Genuine automatic approval remains MANDATORY.
R07 automatic blur/glare/corner detection is NOT implemented; manual preview is
not automatic detection. Actual source/quality/retention/provider decisions remain.
Production NO-GO. No service, database connection, APK, upload or deployment action.

HISTORICAL NARRATIVE BELOW; superseded wherever it describes current priorities:
'''
p=D/'MASTER-COMPLETION.txt';p.write_text(prefix+p.read_text(encoding='utf-8'),encoding='utf-8')
p=D/'MODULES-02-08-ENGINEERING.txt';p.write_text('2026-12-04 CURRENT UPDATE: use ENGINEERING-FIRST-RESULTS.txt, MASTER-COMPLETION.csv\nand ENGINEERING-REQUIREMENT-CLOSURE.csv. The following older checkpoint is retained\nas history; it is not current source/build or acceptance approval.\n\n'+p.read_text(encoding='utf-8'),encoding='utf-8')

results_text='''OROCONNECT UNIFIED -- ENGINEERING-FIRST RESULTS, 2026-12-04
This is implementation and lightweight verification, not deployment approval.

Completed source changes
-02/04: approved private policy parser, three-service catalogue, supporting fields/
 requirements, immutable per-request policy pin, processing/pickup proof/attendance,
 per-stage correction CAS/history, current identity context, trusted eligibility
 port and transaction/audit-safe optional automatic DOCUMENT approval. No public
 source-result/approval-Boolean endpoint. The real institutional producer is absent.
-02: strict bounded document JSON; fixed undefined catalogue PDO; mobile/admin
 policy+fee quote handoff and required-information guidance; same-byte template/
 signatory hash authorization; unchanged locked transitions/history.
-03: exact owner/fee/ledger/refund/void retained; safe reversal reasons/times shown;
 payment PDF uses the installed TCPDF engine with explicit cURL and private cache
 guards. Actual PDF generation passed; no print/save completion is claimed.
-05: read snapshot, true resident/masterlist/provenance and linked/unlinked counts;
 receipt lifetime cohort versus event-period reversals; empty/error/date-race UI.
-06: native weak window baselines fix sticky FLAG_SECURE on reattach; background
 hides admitted content while preserving form/picker/navigation state and native
 lease; guest capture/liveness/status/review screens protected. Device NOT TESTED.
-07: private pinned expiring corpus; registration/general guidance; current fees;
 bounded memory-only conversation/citations/honest fallback; candidate genuine
 Bedrock source-ranker port with bounded TLS/timeout/token/retry/budget behavior.
 Actual provider/model/SDK/IAM/corpus approval is absent; genuine AI NOT TESTED.
-08: shared controller/client/navigation contracts and deferred native campaign
 extended. New policy DDL is additive; no migration or service was executed.
-01B: existing genuine automatic approval architecture preserved. Shared strict
 JSON/policy regressions pass. No fake biometrics or fabricated authority source.

Actual completed checks (overlapping suite totals must not be added)
165 document eligibility,155 catalogue/actual PDF,114 analytics,120 assistant,
160 signed-ledger SQLite checks PASS. SQLite is in-memory synthetic, not MariaDB.
406 field-policy and155 strict-JSON checks PASS.79 inert locking,33 history,
4 document transaction and6 finance transaction guard checks PASS.
49 focused mobile tests PASS; latest10 privacy/assistant/payment cases also PASS
as a subset.11 mounted admin tests PASS, not human Chrome acceptance.
TypeScript PASS. Changed lint PASS with final0 errors/0 warnings.164 PHP source
syntax checks PASS; latest assistant source was also actually parsed/executed by
its focused suite after adding the pinned-corpus loader.6 offline native-harness
guards PASS.234 dependency/exact215-file upload-scope checks PASS; no upload.
The source diff, hashes, report paths and raw nonsecret test output are retained.

Failures retained and resolved within this pass
-Early synthetic fixtures lacked purpose/explicit insert column lists; corrected
 test schema/inserts. An assertion incorrectly matched a field NAME instead of
 a resident VALUE; corrected. No production schema was involved.
-Initial catalogue/PDF harness lacked cURL; actual TCPDF requires its constants
 even for local text. Explicit extension guard/flags added, actual PDF now PASS.
-One mobile assertion compared objects across separate VM prototypes; compare
 serialized contract instead.49/49 final PASS.
-After adding a corpus fixture, a quota test counted every JSON file as quota
 state. It now selects only the64-hex policy-state filename.120 final PASS.
-Earlier lint warnings about cleanup refs were fixed with stable ref captures;
 warnings remain only in historical logs.
-Custody read initially hit sandbox PermissionError; preserved that receipt and
 the authorized read-only check subsequently passed. No auto-review rejected it.
-Main XAMPP is observed running with the expected executable/configuration; the
 auxiliary exact historical comparison remains UNVERIFIED at100ns because it
 differs by0.8 microseconds from the recorded timestamp. Read the separate process
 reconciliation. No service signal or DB connection was made; do not infer a restart.

Engineering closure and limits
Use the nine-column MASTER-COMPLETION.csv and requirement-level closure table.
Registration/02/03/07 remain ENGINEERING PARTIAL for named source-specific or
unapproved-policy requirements.04/05 are source-complete for the current contracts;
06 is source-complete but native compilation/device behavior unaccepted.08 remains
partial pending integrated acceptance and the preceding external inputs.
R07 automatic blur/glare/corner detection is explicitly NOT IMPLEMENTED. Need
accepted quality criteria/detector approach and representative approved fixtures;
do not label manual preview as this feature or invent genuine acceptance limits.
No mandatory genuine automatic registration approval or external policy gate was
removed. Exact existing nine D02/D04 decisions and institutional source request
remain the next inputs; student selection alone cannot authorize legal processing.
Official payment numbering/reissue, real settled ledger producer, document proof/
representative/eligibility/template/signatory/historical cutover and approved
assistant content/provider/model/budget remain additional external decisions.

Preservation and next action
Protected2388 sealed files,24 retained CheckpointB files,178 original mobile files,
135 prior snapshots, original APK hash and tracked Git status PASS. The accepted
1851 checkpoint is preserved in docs/checkpoints before source edits. Main DB
contents were NOT inspected; no connection/write, service operation, production
operation, RAM poll, genuine provider call, source upload, Gradle/cloud build,
APK replacement or new Expo project occurred. No temporary services need stopping.
Local scope remains the same existing Expo project and official application identity.
All earlier generated bundles are historical; the revised source requires one new
build handoff/build after approval, not reuse of a stale export.
Next owner action: review the exact external policy/source requirements in the
tracker and existing decision sheet. Then authorize the one consolidated campaign
only when resources, source inputs and provider/build/device approvals are ready.
Do not run the retired one-time editing helpers or any old release/lab commands.

Primary technical specifications consulted (not provider/institutional approval)
MariaDB next-transaction READ ONLY/REPEATABLE READ:
https://mariadb.com/docs/server/reference/sql-statements/administrative-sql-statements/set-commands/set-transaction
AWS PHP Bedrock Converse message/config/output contract:
https://docs.aws.amazon.com/sdk-for-php/v3/developer-guide/php_bedrock-runtime_code_examples.html
'''
(D/'ENGINEERING-FIRST-RESULTS.txt').write_text(results_text,encoding='utf-8',newline='\n')

# Diff against the accepted checkpoint; retain binary changes as hashes, not data.
skip={'node_modules','vendor','.git','.expo','.build','.build-private','dist','build','.gradle','.test-infrastructure','.codex-tmp','__pycache__','uploads','logs'}
sidecar=R/'CHECKPOINT-ENGINEERING-20261204.json'
def files():
 for directory,dirs,names in os.walk(R,followlinks=False):
  dirs[:]=sorted(n for n in dirs if n not in skip and not os.path.islink(Path(directory)/n)and not os.path.isjunction(Path(directory)/n))
  for name in sorted(names):
   p=Path(directory)/name
   if name=='SHA256SUMS.txt'or p==sidecar or name.startswith('.env')or name.lower()in{'credentials.json','local.properties','debug.keystore'}:continue
   if p.suffix.lower()in{'.jks','.keystore','.pem','.key','.p12','.pyc','.log'}or p.is_symlink():continue
   yield p
changes=[];patch=[]
with zipfile.ZipFile(archive)as z:
 old={name:pin for pin,name in(line.split('  ',1)for line in z.read('SHA256SUMS.txt').decode().splitlines())}
 assert len(old)==1851
 current={p.relative_to(R).as_posix():p for p in files()};assert not set(old)-set(current),'Accepted path removed'
 for name,pin in old.items():
  if name.startswith('docs/checkpoints/'):assert sha(current[name])==pin,'Historical archive changed'
 for name,p in sorted(current.items()):
  digest=sha(p)
  if digest==old.get(name)or name.startswith('docs/'):continue
  changes.append({'path':name,'before_sha256':old.get(name),'after_sha256':digest,'change':'modified'if name in old else'added'})
  if p.stat().st_size>1048576:continue
  try:before=z.read(name).decode('utf-8').splitlines(keepends=True)if name in old else[];after=p.read_text(encoding='utf-8').splitlines(keepends=True)
  except UnicodeError:continue
  patch.extend(difflib.unified_diff(before,after,fromfile='accepted1851/'+name,tofile='unified/'+name))
dump(D/'ENGINEERING-SOURCE-CHANGES.json',{'baseline_manifest_sha256':accepted,'changes':changes,'source_files_changed':len(changes)})
(D/'ENGINEERING.diff').write_text(''.join(patch),encoding='utf-8',newline='\n')
body=''.join(sha(p)+'  '+p.relative_to(R).as_posix()+'\n'for p in sorted(files()))
(R/'SHA256SUMS.txt').write_text(body,encoding='utf-8',newline='\n')
for line in body.splitlines():pin,name=line.split('  ',1);assert sha(R/name)==pin,name
pin={'status':'CHECKSUM_PINNED_ENGINEERING_NOT_RELEASE_APPROVAL','entries':len(body.splitlines()),'manifest_sha256':sha(R/'SHA256SUMS.txt'),
 'source_files_changed':len(changes),'report':'docs/ENGINEERING-FIRST-RESULTS.txt','module_table':'docs/MASTER-COMPLETION.csv','requirement_table':'docs/ENGINEERING-REQUIREMENT-CLOSURE.csv',
 'sidecar_note':'This pin sidecar and manifest itself are excluded from their own manifest. No secret/build/cache/junction scope is admitted.',
 'production':'NO-GO','services_started':0,'provider_calls':0,'uploads':0}
with sidecar.open('x',encoding='utf-8')as f:json.dump(pin,f,indent=2);f.write('\n')
print(json.dumps(pin),flush=True)
