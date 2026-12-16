"""Update existing unified reports; historical versions are in verified1526 archive."""
from pathlib import Path
import csv,hashlib,json
r=Path(__file__).resolve().parents[1];d=r/'docs'
report='''OROCONNECT -- DEFINITIVE REGISTRATION IMPLEMENTATION -- 2026-12-03
ACTIVE CANDIDATE: development/defense2/unified. No new architecture/candidate.
A: ENGINEERING PARTIAL
B: PARTIAL -- ENGINEERING REMAINING
C: Synthetic approval: historical native PASS preserved; current policy tests
PASS; NEW unified HTTP/MariaDB activation is NOT TESTED. Genuine automatic approval:
NOT TESTED. Production automatic approval: DISABLED, no admitted live configuration.
D: PRODUCTION NO-GO. Modules02-08 preserved and not developed during this task.

CURRENT TEST COUNTS/PINS: verification/REGISTRATION-SUMMARY.json is generated from
actual retained logs, including failed runs. SHA256SUMS.txt pins current artifacts.
Historical434 mobile/9 admin/78 syntax results are historical, not current claims.
Independent implementation/security review of these changes: NOT PERFORMED.

CUSTODY
Verified1526-entry baseline manifest48dc87aeb63c8a3437f5995cdc3c9ad958ad9ff1a726696c2244664693481c3f
archived BEFORE edits: checkpoints/unified-1526-20261203.zip
archive SHA256 f89ef093bd653d2e0764fc779e9641d24467664b0228f06019d2d59a4bef013e.
Old1170 archive and all retained failures remain. Current CUSTODY-current.json
verifies70/267/442 manifests,2388 sealed files,24 Checkpoint B files,178 original
mobile files,135 prior snapshots, unchanged tracked Git state and original APK.
No production/main XAMPP connection, VPS/DNS/firewall/service/writer operation,
genuine biometric call, SMTP delivery, cloud upload/build, APK install or OTA.

ORIGINAL REQUIREMENTS
Original Module01A Revision2 DESIGN/FIELD-SPEC/API contracts/OWNER-DECISIONS and
D06 scoped pending corrections remain authoritative. Accepted password rule is
8 Unicode code points minimum and72 UTF-8 bytes maximum; old endpoint unmodified.
Only National ID, Postal ID and Driver's License categories; actual variants,
sides/labels/portrait/quality need approved D02 artifacts. No invented Postal
support, genuine OCR accuracy, authenticity, residency or calibrated thresholds.
REGISTRATION-CAPABILITIES.csv preserves the original41-item requirements matrix.
REGISTRATION-OWNER-DECISIONS.csv preserves the exact nine D02/D04 decisions.
This work adds no legal policy/period/owner approval and no fake PAD/identity score.

IMPLEMENTED D06 / TRANSACTION SAFETY
RegistrationTransaction owns a DB-name-scoped GET_LOCK BEFORE SQL transactions
and masterlist/OTP named locks. Contention fails closed with no auto-retry. PHP
reentrancy avoids repeated named-lock acquisition. Repository, encrypted KYC
store, approval, corrections, resubmission, disposition and deletion use it.
Existing row locks/CAS/ownership remain. Uncertain commit/rollback poisons the
connection; safe reconciliation errors survive cleanup failure. No write replay.
The legacy activation guard reads immutable intake membership without taking an
intake row lock after old user locks; it still rejects legacy activation.

Assigned verified staff can request scoped corrections on an existing pending
case, not reopen rejected accounts. Same applicant begins a fresh revision,
uploads/re-extracts owned evidence, reviews, confirms, verifies fresh email OTP
and resubmits using the SAME account/resident/password/snapshot/log identities.
New resubmit_verified transport extends the old password-free resubmit contract
with fresh challenge/attempt proof. Strict JSON rejects privileged fields.
All new evidence and KYC are bound to current revision; old attempts remain for
audit and cannot activate replaced evidence. Revision-specific unique index.
Activation applies permitted corrected names/details only AFTER policy passes,
in the same transaction as user/resident activation and one immutable receipt.
Pending/manual failures never apply corrections to an existing active identity.

Interrupted same-cookie draft or authenticated pending correction can read saved
OCR/review without upload replay; corrections and original provenance remain,
consent/review boxes reset false. Explicit retake creates a fresh revision only
after current upload consent. Same-key retake/resubmit receipts support readback
reconciliation. Lost anonymous cookie cannot identify an old draft: no invented
cross-session capability. Existing TTL/revision bounds remain.
Native row-lock/DDL/resubmission/race correctness is NOT accepted from inert PDO
tests. Execute the prepared fresh native campaign when resources/console permit.

AUTHENTICITY / RESIDENCY / DUPLICATES
RegistrationAuthorityExchange implements registration-authority.v1 for an
institution-approved AUTOMATED processor through a private request/result inbox.
Exclusive request, fresh nonce, policy digest, owned intake/user/revision/profile/
evidence hash, bounded expiry, approved issuer HMAC and exact result correlation.
Negative/missing/expired/uncertain results never approve. Genuine approval now
requires trusted duplicate_account_clear; optional resident_link_id can link only
an explicitly attested unowned resident row under locks, never guess a namesake.
Format recognition/OCR/portrait/face ownership do NOT prove authenticity/residency.
NO approved authoritative source/API specification or processor authorization is
available. The generic adapter contract is implemented; the ACTUAL producer is
missing engineering dependent on that specification, not merely a pending test.
Institution must supply source/protocol, authorized lookup fields, permitted
evidence retrieval, exact residency/duplicate/link rules, issuer/key custody,
freshness/error semantics and an approved positive/negative acceptance set.

RETENTION EXECUTION
RegistrationRetention + CLI registration-retention.php implement explicit approved
category schedules, holds/releases, withdrawal, durable reservations, same-request
uncertain-completion reconciliation, digest-bound file removal, verified absence,
append-only deletion receipts and guarded source tombstones. The SAME mutex spans
reservation/file IO/completion; ordinary cleanup cannot race a preservation hold.
Source originals and existing biometric-derivative deletion remain separate.
RegistrationIntakeMetadataAsset minimizes new intake/OCR/review JSON and encrypted
KYC assessment/capture/nonce with proof-bound triggers and matching audit events.
Original IDs/digests/consents/activation receipts/accounts/legacy snapshots remain.
Restoration must honor deletion tombstones BEFORE restored storage is admitted.
Provider copies, backups, audit/consent and legally retained legacy snapshots are
NOT claimed erased. Their exact approved D04 scope, periods, legal holds, provider
capabilities and backup/restore process are absent. Their concrete adapters need
those specifications; no invented retention promise or unrestricted purge.
CLI defaults deny; no populated policy/operator list or scheduler enabled.
Actual encrypted file absence/idempotence has offline tests; native worker/trigger
and partial-commit acceptance awaits the disposable MariaDB campaign.

OFFICIAL RELEASE / GENUINE COMPOSITION
One official application/server path reuses existing integration services.
Trusted private official-release configuration, process dispatch flag and pinned
acceptance manifest normalize into the existing genuine composition. Exact
institution/privacy/acceptance/source/signer/database/six-policy bindings, lease,
HTTPS/SAPI/server marker and reviewed quotas remain mandatory. Missing inputs deny.
Mobile release metadata selects UI/transport only; it grants no server authority.
Actual ordinary release enrollment does not need a DEVELOPMENT participant grant;
CSRF, ownership, notices, OTP, genuine provider/authority facts still apply.
No release configuration/flag is enabled by this package.
New consolidated-release profile uses EXISTING ianjames123/oroconnect-mobile,
official application ID, versionCode>10, APK output, no OTA/debug-signing fallback.
Placeholder approval pin intentionally blocks builds. EAS-restored remote signing
credentials or separately mounted private properties must match the ORIGINAL
certificate; source upload excludes credentials/keys. No keystore generation.
Official guide checked: https://docs.expo.dev/build-reference/android-builds/
Native Kotlin release admission requires non-debug official package, reviewed pin
and original signer. Kotlin/Gradle/signing have NOT been compiled/exercised here.
Actual EAS auth/free allowance/distribution access remain unverified; internal
unauthenticated build access remains ON and unchanged. No upload is approved.

END-TO-END CONNECTIONS
AppNavigator -> actual B1 capture -> IntegrationClient -> strict intake routes ->
owned encrypted B2 evidence -> real Tesseract/approved parser + multi-side merge ->
review/corrections/provenance -> distinct notice receipts -> existing OTP lifecycle
with genuine PHPMailer TLS adapter -> immutable pending submission -> restricted
fresh applicant login -> KYC dispatcher -> server-created AWS session + scoped
STS native-start credentials -> Kotlin native liveness -> server result/face
comparison -> durable encrypted assessment -> authority exchange -> calibrated
server approval -> transactional resident/user activation -> auth_version retirement
-> fresh normal login -> resident /me and existing authorized service navigation.
Scoped admin review/correction has no activation button. No client score/result
or consent boolean substitutes for a trusted server proof. External endpoints,
IAM/provider access, real SMTP, approved layouts/rules and genuine outcomes remain
NOT TESTED. No fixture can become genuine identity evidence.

NATIVE DATABASE / HTTP CAMPAIGN
tools/registration-native-lab.py --check-only starts nothing, checks RAM first.
--execute-owner-console needs a fresh interactive Windows console, >=512MiB free,
verified manifest/binaries, fresh private OS-temp directory, dedicated random DB/
user and free loopback33965/33939. It never uses main XAMPP or retired launchers.
Verified CLI-only empty-schema setup explicitly enables fictional automatic-
approval tests; old01A-only labs retain their absolute activation fences.
Three seeds/zero intakes -> real owned multipart/Tesseract/provenance/replay/CSRF/
fake OTP -> pending submit -> two-process approval race -> fresh normal login.
Second case: scoped correction, replacement, fresh review/OTP, same-account
resubmit/idempotency, old KYC rejection, new revision attempt, correction-v-approval
race. Also FK/unique/immutable guards, rollback, retention hold/release/verified
file absence/replay. Each race uses an exclusive barrier. Actual safe numerical
counts, IDs and worker exit codes are persisted in private lab and summary.
Testing budget1200s; no automatic retry. Generation/INI/digest-bound graceful
mysqladmin shutdown only; owned PHP process-group cleanup. Unknown cleanup stops
with evidence preserved. Existing database generations are observed, not queried
or stopped. Check-only/memory result in REGISTRATION-SUMMARY.json is authoritative.
NOT RUN is not PASS; source/parser/protocol tests are not native DB acceptance.

MIGRATIONS / ROLLBACK
Fresh schemas use updated A2 proof-bound retention triggers and KYC unique
(intake_id,revision). Old-schema upgrade20261203_registration_completion.sql is
PREPARED ONLY and must not run on fresh schema or be globbed with proposal files.
Before future deployment: independently inspect SHOW CREATE/FK/unique/trigger
fingerprints and migration ledger on the target clone. MariaDB DDL may commit
implicitly: partial state means preserve/STOP, no guessed down migration.
No old evidence/account is deleted for rollback. Disable future admitted release
dispatch and preserve receipts under separately authorized operational procedure;
this package includes NO production shutdown/firewall/deployment commands.

REMAINING BLOCKERS -- exact owner actions
1 Institution + technical reviewer: approve D02 variants/sides/labels/portrait and
  privacy-safe reference hashes, document acceptance and authentic authoritative
  sources/rules. Source-specific producer coding remains after a spec is supplied.
2 Controller/privacy/legal authority: resolve the five D04 decisions in existing
  nine-item sheet; approve notices/purposes/roles/periods/holds/provider/backup and
  restoration behavior. Provider/backup/legal-record adapters may require coding.
3 Owner on suitable resources: execute current checksum-verified native campaign
  in an interactive console, >=512MiB actually free; preserve exact report. Do not
  lower guard, use main DB, restart an old lab or close protected services.
4 Owner/institution: approve AWS region/account/IAM/participant consent/budget and
  SMTP/HTTPS development host. Configure private secrets outside Git/chat/source.
  No paid/provider/mail call until that approval. Approve measured calibration.
5 Owner/release reviewer: approve authenticated existing-project distribution,
  verify current EAS auth/free allowance and original remote signer, review source
  inventory and explicitly authorize ONE consolidated cloud build when ready.
  Compile native bridge/signing; no production APK replacement during testing.
6 Authorized participants + QA: physical Android capture/lifecycle/TLS/permissions,
  real OTP/liveness/comparison/authority/calibrated negative and positive cases;
  demonstrate GENUINE automatic activation with no admin intervention and fresh
  normal login. Current human/device/genuine acceptance is NOT TESTED.
7 Independent security/release review and explicit final production authorization
  after consolidated acceptance. No unrelated module implementation in this task.

GATE R1-R12 source/evidence/deficiency/responsible/closure:
verification/REGISTRATION-GATES.csv. No final genuine acceptance or production GO.
'''
(d/'REGISTRATION-COMPLETION.txt').write_text(report,encoding='utf-8')
gates=[
('R1','PARTIAL','AppNavigator; AuthorizedTrialCapture; IntegrationScreen; client','mobile full suite/TypeScript/Metro','Real Android navigation/network/lifecycle not executed','QA/owner','Physical capture -> review -> OTP -> KYC -> fresh login in admitted runtime'),
('R2','PARTIAL','EvidenceService; ApprovedDocumentParser; DocumentImage; ProfilePortrait','PHP image/parser/provenance tests','Actual approved issued layouts absent; no universal corner/glare detector claimed','Institution + ID reviewer','Approve reference-backed profile artifacts and actual per-variant capture/OCR/portrait tests'),
('R3','PARTIAL','RegistrationEmailOtpService; RegistrationSmtpTransport; SubmissionService','OTP boundary and mocked TLS transport regressions','Actual SMTP delivery untested','Owner + institution','Authorized SMTP configuration and received/verified code, expiry/replay/abuse tests'),
('R4','PARTIAL','RegistrationGenuineRuntime; NativeSessionBroker; Kotlin module','AWS intercepted-client wiring and offline native protocol tests','Native APK assembly/provider/device/calibration not performed','Owner + QA','Compile then authorized genuine liveness/comparison/negative trials'),
('R5','PARTIAL -- SOURCE-SPECIFIC ENGINEERING BLOCKED','RegistrationAuthorityExchange; RegistrationTrustedIdentityFacts','Signed nonce/context/expiry/negative-result tests','No approved actual authority producer/spec/rules','Institution + source integrator','Supply authorized source protocol/rules; implement real producer and validate signed outcomes'),
('R6','PARTIAL','AutomaticApproval; ApprovalPolicy; SyntheticRuntime','Historical synthetic native PASS; current policy tests PASS','New unified native activation not executed; genuine acceptance absent','QA + owner','Current native campaign then genuine automatic account activation and fresh login'),
('R7','PARTIAL','RegistrationTransaction; Corrections; SubmissionService; PdoStore','Inert mutex/reconciliation tests; prepared real race campaign','SQL triggers/current native races/resubmission unexecuted','Owner + database QA','Fresh disposable MariaDB >=512MiB; actual races/rollback/old proof rejection'),
('R8','PARTIAL -- POLICY/ADAPTER DEPENDENT','RegistrationRetention; MetadataAsset; KycDeletion; guarded DDL','Actual synthetic encrypted-file deletion + pure schedule tests','Native worker not executed; D04/provider/backups/legal audit/consent scope absent','Privacy authority + retention integrator','Approve exact schedules/systems; implement required external adapters; verify purge/holds/restore'),
('R9','PARTIAL','RegistrationReleaseAdmission; app.config; eas.json; native signing guard','Release configuration positive/negative unit tests; source scope','Native signing/assembly and genuine release composition not accepted','Release reviewer + owner','Approved private admission artifacts, original signer, consolidated build and runtime tests'),
('R10','PARTIAL','verification/REGISTRATION-SUMMARY.json; registration-native-lab.py','Actual current PHP/mobile/admin/TS/lint/build logs','Native HTTP/MariaDB not yet run; no author tests count as independent review','Owner + QA','Run guarded native campaign on sufficient resources and retain exact report'),
('R11','PARTIAL','REGISTRATION-CONFIGURATION.txt; OWNER decisions; BUILD gates','Pinned source guard and custody/inventory verification','Policies/provider account/calibration/distribution/resources not supplied','Owner + institution','Resolve exact existing nine decisions and named external prerequisites'),
('R12','NOT TESTED','Existing genuine dispatcher -> authority -> AutomaticApproval -> freshLoginOutcome','No genuine outcome claimed','All genuine/document/OTP/provider/eligibility/device acceptance absent','Authorized participants + independent QA','Observe genuine automatic approval without administrator intervention and fresh normal login')]
with(d/'verification/REGISTRATION-GATES.csv').open('w',newline='',encoding='utf-8')as f:
 w=csv.writer(f);w.writerow(['gate','status','source','actual_evidence','remaining_deficiency','responsible_party','exact_closure']);w.writerows(gates)
p=d/'REGISTRATION-CAPABILITIES.csv';rows=list(csv.DictReader(p.open(encoding='utf-8')));fields=list(rows[0])
updates={
'R16':('IMPLEMENTED','PARTIAL','SubmissionService; current native HTTP harness','Unified MariaDB/HTTP NOT TESTED'),
'R17':('IMPLEMENTED','OFFLINE PASS','owned draft resume; status; saved review; KYC reconciliation','Same-cookie guest recovery only; physical restart NOT TESTED'),
'R24':('SOURCE-INDEPENDENT CONTRACT IMPLEMENTED','ENGINEERING PARTIAL','AuthorityExchange; signed identity facts; automatic duplicate check','Actual authoritative producer/protocol/rules/authorization unavailable'),
'R29':('IMPLEMENTED; NATIVE VERIFICATION PENDING','PARTIAL','RegistrationTransaction; Corrections; resubmit_verified; current-revision KYC','Actual MariaDB lock/concurrency/resubmission campaign NOT TESTED'),
'R30':('LOCAL EXECUTION IMPLEMENTED; POLICY/EXTERNAL ADAPTERS PENDING','PARTIAL','RegistrationRetention; MetadataAsset; KycDeletion; proof-bound triggers','D04 and native DB/trigger execution; provider/backup/legal-record adapters need exact policy/spec'),
'R37':('TRUSTED RELEASE ADMISSION IMPLEMENTED','PARTIAL','ReleaseAdmission; official mobile/backend/native/Gradle profile','No enabled release artifact; native compile/signing/provider/device/genuine acceptance missing'),
'R38':('FRESH NATIVE HARNESS PREPARED','NOT TESTED','registration-native-lab.py; registration-native.php','Actual memory/check-only observation in current summary; no lowered guard'),
'R36':('UPDATED LOCAL SCOPE','LOCAL VERIFICATION','MOBILE-UPLOAD-SCOPE.json; check-upload.cjs; native host pins','No archive/upload/build or account/settings change; current EAS auth/quota unknown')}
for row in rows:
 if row['requirement']in updates:
  row.update(dict(zip(['engineering','verification','actual_source_or_evidence','remaining_limit'],updates[row['requirement']])))
with p.open('w',newline='',encoding='utf-8')as f:w=csv.DictWriter(f,fieldnames=fields);w.writeheader();w.writerows(rows)
p=d/'MASTER-COMPLETION.csv';rows=list(csv.DictReader(p.open(encoding='utf-8')));fields=list(rows[0])
for row in rows:
 if row['module']=='01B':
  row['implemented_or_reused']='Existing intake/approval retained; shared mutex; same-account corrections/resubmit; authority exchange; retention execution; official release admission; native HTTP campaign'
  row['remaining_gates']='Actual authority-source spec/producer; D02/D04; external retention adapters; native SQL/HTTP; IAM/SMTP/calibration; native APK/signing/device; genuine automatic activation; independent release approval'
with p.open('w',newline='',encoding='utf-8')as f:w=csv.DictWriter(f,fieldnames=fields);w.writeheader();w.writerows(rows)
p=d/'MASTER-COMPLETION.txt';s=p.read_text(encoding='utf-8');marker='DEFINITIVE REGISTRATION DIRECTIVE -- 2026-12-03\nThe current verdict and gate table supersede older registration blocker descriptions\nbelow. See REGISTRATION-COMPLETION.txt and verification/REGISTRATION-GATES.csv.\nModules02-08 remain preserved/deferred; no unrelated feature work was performed.\n\n';p.write_text(marker+s,encoding='utf-8')
config='''
DEFINITIVE RUNTIME EXTENSIONS -- 2026-12-03 (NO OPERATION AUTHORIZATION)
Authority sources: transport=private-inbox-v1; automated_processor_authorized=true
only AFTER institution approval; approval_reference; request_ttl_seconds1..3600;
approved issuer HMAC key references. Request/result contract/source fields in
RegistrationAuthorityExchange/TrustedIdentityFacts. Request nonce/digest and bool
duplicate_account_clear required. Actual automated producer still not supplied.

Retention: execution_authorized remains false until approved. Each category has
explicit trigger(created/submitted/processed) and duration_seconds; source_images
or intake_metadata only in this CLI. Optional expire_active_cases requires explicit
approval; running/reserved/uncertain cases stop. worker_user_ids and separate
hold_release_user_ids must identify assigned verified staff. No automatic schedule
is installed. Operator command, after separate actual policy/operation review:
php tools/registration-retention.php <erase|purge-metadata|retention_hold|retention_release|consent_withdrawn> <actor_id> <intake_id> <evidence_id> <request_id> <policy_version> [hold_id]
No real identifiers/credentials are included. --check-only does not connect/erase.
Source file, metadata and derivative erasure are distinct; provider/backup copies
and legally retained consent/audit/legacy records require approved separate scope.

Official release: raw environment=official-release, production_enabled=true is
accepted ONLY with OROCONNECT_RELEASE_EXECUTION_ENABLED=1, private official_release
path/pin, OROCONNECT_RELEASE_APPROVAL_SHA256, reviewed config SHA and accepted lease
manifest. validate() requires eight named acceptance gates, existing signer,
source/acceptance/database identity and all six artifact hashes. It normalizes
internally into the SAME genuine composition; it does not bypass trial/provider/
consent/security controls. No populated official configuration is supplied.
Public build approval metadata selects UI; it is not provider or account authority.
Use an independent build-approval record before final source freeze; do not create
a self-referential manifest (a file cannot contain its own SHA). Server release
admission later pins the frozen reviewed source and real acceptance evidence.
'''
p=d/'REGISTRATION-CONFIGURATION.txt';p.write_text(p.read_text(encoding='utf-8')+config,encoding='utf-8')
for name,text in {
'BUILD-AND-OWNER-GATES.txt':'''CURRENT 2026-12-03 ADDENDUM: consolidated-release exists and fails closed on the
UNAPPROVED pin. Official package/version>10/real signer required; no debug-signing
fallback. EAS remote credentials are restored before Gradle per the official
Android build process; Gradle verifies the preserved certificate. No cloud call
or credentials export was performed. Current scope includes reviewed native host
changes and mobile changes; older scope is retained in the1526 archive. Do not
upload until authenticated distribution, auth/quota, exact source pin, credentials
and consolidated build operation receive approval. No production APK replacement.
''',
'MIGRATION-AND-RELEASE-GATES.txt':'''CURRENT 2026-12-03 ADDENDUM: old D06 proposal is historical, not an executable
plan. Fresh A2/KYC schema has current proof-bound retention guards and
uq_rka_intake_revision(intake_id,revision). Existing old schema uses the separately
reviewed20261203_registration_completion.sql ONLY after index/trigger fingerprint
inspection; NEVER apply it on fresh schema or glob proposal/upgrade files. Native
DDL/trigger/concurrency acceptance is NOT TESTED until the current guarded native
campaign runs. No production migration is authorized.
''',
'CONSOLIDATED-ACCEPTANCE.txt':'''CURRENT REGISTRATION GATES: verification/REGISTRATION-GATES.csv. R12 requires
genuine document/OTP/biometric/authority/eligibility/automatic activation/fresh login
and physical Android evidence; synthetic approval cannot satisfy it. The new native
HTTP campaign is source-prepared, not accepted from Python parsing or inert PDO.
Current isolated command sequence, on sufficient RAM and an interactive console:
1 Verify current SHA256SUMS.txt and exact source inventory; --check-only below.
2 & '<installed-python.exe>' tools/registration-native-lab.py --check-only
3 Only after static PASS and >=512MiB available, in the owner interactive console:
  & '<installed-python.exe>' tools/registration-native-lab.py --execute-owner-console
Use cwd development/defense2/unified. Fresh disposable resources only. Preserve any
failure/partial cleanup; no automatic retry, old lab/token, main XAMPP or force kill.
No genuine/provider/SMTP/build/production operation is included in this command.
'''
}.items():
 p=d/name;p.write_text(text+'\n'+p.read_text(encoding='utf-8'),encoding='utf-8')
native=['android/app/build.gradle','android/app/src/main/AndroidManifest.xml']
(d/'REGISTRATION-NATIVE-CHANGES.json').write_text(json.dumps({'status':'SOURCE_REVIEWED_NOT_COMPILED','reason':'Official release admission/signing; default development preserved','sha256':{n:hashlib.sha256((r/'mobile'/n).read_bytes()).hexdigest()for n in native}},indent=2)+'\n',encoding='utf-8')
print('DEFINITIVE_REPORTS_UPDATED_NO_SERVICES')
