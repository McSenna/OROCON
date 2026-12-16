"""Update only current unified review documents; no services/network/DB."""
from pathlib import Path
import csv,json
root=Path(__file__).resolve().parents[1];docs=root/'docs'
def write_csv(name,header,rows):
    with(docs/name).open('w',encoding='utf-8',newline='')as f:
        w=csv.writer(f);w.writerow(header);w.writerows(rows)
decisions=[
['D02.1','Which exact versions of the three cards are accepted?','Validate individual physical National/Postal/Driver variants; defer any without references','Versioned accepted-variant list; no promise covering all editions/digital IDs','Wrong layouts can bind wrong fields or portrait','Owner selects scope; institution identity authority approves exact issuer/variant/reference/version','Review time; external source fees unknown','UNAPPROVED'],
['D02.2','Which sides, fields and portrait location are required for each variant?','Reference-backed mapping; postpone an unsupported variant','Approved exact sides/labels/portrait/orientation/quality map; never guess Postal','Missing or wrong side/portrait blocks processing; gallery is not live KYC','Named layout/technical reviewer plus institution approval and authoritative reference/hash','Review time; no service purchase assumed','UNAPPROVED'],
['D02.3','Which privacy-safe references/fixtures and evidence prove profile readiness?','Reviewed safe fixtures and trusted authenticity/eligibility sources; otherwise synthetic-only','Approve synthetic/blank references and hashes; name automated authoritative sources','OCR/face similarity alone cannot prove authenticity or residency; no real IDs in Git','Owner/reviewer approve fixture version; institution authorizes sources/processors/sharing','Synthetic fixtures local; external validation cost unknown','UNAPPROVED'],
['D02.4','Have the chosen profiles passed actual parsing and Android capture tests?','Execute per-variant acceptance; otherwise remain unaccepted','Authorized camera/gallery/retake/portrait/parser positive and negative tests','A choice or unit result cannot substitute for physical evidence','Owner authorizes session; qualified reviewer records actual results; institution authorizes real participants first','Device/reviewer time and separately approved provider usage','NOT TESTED -- NOT RESOLVED BY APPROVAL ALONE'],
['D04.1','What exactly will applicants read and authorize?','Approved versioned notices and separate purposes; otherwise real processing off','Controller/DPO-reviewed upload/OCR; submission; facial capture; facial processing text/languages','Explain purpose/refusal/rights/contact/provider/region/transfers/manual alternative; no prechecked consent','Barangay controller/DPO and applicable legal review; exact text/version/hash/approver','Review/translation time; no consent subscription assumed','UNAPPROVED'],
['D04.2','Who may see evidence, and who controls encrypted storage and keys?','Minimum role-based access; broad access not recommended','Named minimal access/display/export/audit matrix and key custodians','Support has no raw images/scores by default; encrypt originals and metadata','Controller/DPO/security approve roles/key custody/rotation/access logging','Secure storage/key operations cost depends on approved hosting','UNAPPROVED'],
['D04.3','How long is each category kept and when is it deleted?','Justified category-specific schedules; do not choose indefinite retention','Define triggers/durations/actions/grounds/holds for every case and evidence category','Draft TTL is not an evidence-retention law; no period invented','Controller/DPO/legal/records authority approves category schedule/version','Review and deletion operations; storage costs depend on schedule','UNAPPROVED'],
['D04.4','What happens in backups, preservation holds and restored copies?','Minimized controlled encrypted copies; do not copy everything automatically','Named expiry/hold/shared-reference/restore suppression/provider-copy rules','Live deletion is not backup/provider deletion; audit-images zero is not zero retention','Controller/DPO/records/security approve backup and restoration responsibilities/version','Operational backup/restore verification cost unknown','UNAPPROVED'],
['D04.5','Who handles withdrawal, corrections and deletion, and proves completion?','Named controlled procedure; no ad-hoc deletion','Authorized owner/cadence/holds/verification/proof/escalation/resident channel','Prevent unlogged destruction and false erasure claims','Controller/DPO/operations approve workflow/responsible persons/version','Operational/reviewer time; no purchase merely to choose policy','UNAPPROVED'],
]
write_csv('REGISTRATION-OWNER-DECISIONS.csv',['decision','exact_question','choices','recommendation_not_approval','security_privacy_reason','required_approval_or_evidence','cost','status'],decisions)
rows=[
['R01','Exactly three ID categories','IMPLEMENTED','PARTIAL','captureProfiles.ts; RegistrationIntakeFieldPolicy.php','Real variants/layouts not approved'],
['R02','ID before form/autofill','IMPLEMENTED','OFFLINE PASS','AuthorizedTrialCapture.tsx; CapturedRegistrationScreen.tsx','Physical Android NOT TESTED'],
['R03','Camera-first/front camera permissions','IMPLEMENTED','OFFLINE PASS','B1 capture screens; native KYC bridge','Device/camera NOT TESTED'],
['R04','Gallery fallback only for document evidence','IMPLEMENTED','OFFLINE PASS','IdCaptureScreen; capture state policy','Never treated as live face evidence'],
['R05','Approved multi-side profile and portrait mapping','IMPLEMENTED INFRASTRUCTURE','PARTIAL','RegistrationRuntimeConfiguration; ProfilePortrait; capture profiles','D02 sides/layout/quality artifacts absent'],
['R06','Real size/MIME/decoder/file constraints','IMPLEMENTED','OFFLINE PASS','IdentityUploadService; evidence service','Native filesystem/HTTP NOT TESTED'],
['R07','Automatic blur/glare/corner detection','NOT IMPLEMENTED','NOT CLAIMED','captureImagePolicy.ts accurately labels actual checks','Manual preview/recapture remains necessary'],
['R08','Owned encrypted source evidence','IMPLEMENTED','OFFLINE PASS','IdentityEvidenceCipher; verifiedEvidence','Windows ACL/custody and DB integration acceptance pending'],
['R09','Server OCR with Tesseract','REUSED + COMPOSED','PARTIAL','RegistrationIntakeOcr/Engine; GenuineIntakeAuthorization','Earlier real synthetic OCR evidence; current full HTTP/DB path NOT TESTED'],
['R10','Approved genuine field parsing','IMPLEMENTED INFRASTRUCTURE','PARTIAL','RegistrationApprovedDocumentParser','Actual issued layouts/accuracy unaccepted; Postal blocked by default'],
['R11','Missing/conflicting values never invented','IMPLEMENTED','OFFLINE PASS','RegistrationEvidenceMerge; OcrParser','Genuine profile acceptance pending'],
['R12','Unicode and eight-character/72-byte password','REUSED','OFFLINE PASS','RegistrationIntakeFieldPolicy; mobile review model','Legacy endpoint behavior preserved outside candidate'],
['R13','Resident correction with original OCR provenance','IMPLEMENTED','OFFLINE PASS','ReviewService; reviewModel; evidence_sources','Human/device/DB current path NOT TESTED'],
['R14','Distinct versioned consents/no preselection','IMPLEMENTED','OFFLINE PASS','Intake notices + KYC consents; AuthorizedTrialCapture','D04 actual notices absent'],
['R15','Existing email OTP lifecycle','REUSED + SMTP COMPOSED','PARTIAL','RegistrationEmailOtpService; RegistrationSmtpTransport','Real delivery NOT TESTED; fake injection only'],
['R16','Immutable one-account pending submission','REUSED','PARTIAL','RegistrationIntakeSubmissionService; A2 operations','New unified MariaDB/HTTP campaign missing'],
['R17','Pending restart can resume/reconcile KYC','IMPLEMENTED','OFFLINE PASS','RegistrationStatusController; RegistrationStatusScreen','Physical interruption/native flow NOT TESTED'],
['R18','Owned unsubmitted cancellation','IMPLEMENTED','PARTIAL','cancelDraft; client cancellation','Native transaction/lifecycle acceptance pending'],
['R19','ID portrait extraction','REUSED + ENCRYPTED SOURCE COMPOSED','PARTIAL','RegistrationOwnedDocument; ProfilePortrait','Real approved crop/quality/portrait acceptance pending'],
['R20','Native genuine liveness','REUSED BRIDGE + SERVER COMPOSED','NOT TESTED GENUINELY','AWS native module; NativeSessionBroker','APK assembly + authorized device/provider required'],
['R21','Left/right/blink gestures','PROVIDER FLOW REUSED','NOT TESTED PHYSICALLY','Existing AWS liveness Activity','Not standalone proof; no fake gesture result'],
['R22','Server result retrieval and face comparison','IMPLEMENTED/REUSED','OFFLINE WIRING PASS','AwsRekognitionKycProvider; RegistrationKycAssessment','Intercepted HTTP only; actual AWS NOT TESTED'],
['R23','Calibrated genuine thresholds','ENFORCED GATE','BLOCKED','RegistrationRuntimeConfiguration; VerificationPolicy','No approved calibration artifact; no arbitrary genuine thresholds'],
['R24','Document authenticity/eligibility/fraud','SIGNED VERIFIER ONLY','ENGINEERING PARTIAL','RegistrationTrustedIdentityFacts','Automated authoritative producer/source not integrated'],
['R25','Mandatory server automatic activation','REUSED + GENUINE COMPOSED','PARTIAL','AutomaticApproval; ApprovalAssessmentAdapter','Historical synthetic PASS; genuine/new unified DB path NOT TESTED'],
['R26','Capability retirement and fresh normal login','IMPLEMENTED','PARTIAL','Authentication; freshLoginOutcome; approval-outcome route','Native DB/browser/device end-to-end NOT TESTED'],
['R27','Failed/expired/uncertain stays pending/manual','REUSED + COMPOSED','OFFLINE POLICY PASS','Policy; assessment; store; status','Genuine negative/attack and native concurrency missing'],
['R28','Scoped authenticated admin review','IMPLEMENTED','OFFLINE UI TEST PASS','RegistrationKycAdminReview; RegistrationIntakeReview.jsx','No approve/activate button; actual admin browser NOT TESTED'],
['R29','D06 same-account correction/resubmission','INCOMPLETE','ENGINEERING BLOCKER','Repository appendRevision; current KYC unique index','Conflicting lock order; no complete resubmit orchestration'],
['R30','Retention/withdrawal/purge with immutable history','INCOMPLETE','ENGINEERING/POLICY BLOCKER','ri_evidence_immutable; RegistrationKycDeletion','Sealed/processed evidence trigger conflicts with tombstones; D04 absent'],
['R31','Genuine trusted runtime composition','IMPLEMENTED','OFFLINE PASS','RegistrationGenuineRuntime; UnifiedKycComposition','Private actual config/DB/HTTPS/custody not accepted'],
['R32','Mocked/genuine/production separation','IMPLEMENTED','OFFLINE PASS','SyntheticRuntime; private configuration; policy','All live/production gates remain off'],
['R33','Secure cookies/CSRF/fetch receiver','IMPLEMENTED','OFFLINE PASS','security/session; Integration client; HttpAdmission','Actual TLS/browser acceptance pending'],
['R34','Provider/mail quotas and scoped credentials','IMPLEMENTED','OFFLINE PASS','TrialQuota; NativeSessionBroker; SMTP','Actual IAM/account/rate/budget acceptance pending'],
['R35','Participant admission/ownership/integrity','IMPLEMENTED','OFFLINE PASS','TrialParticipant; source bindings','No real grant issued; not proof of identity'],
['R36','Exact EAS source scope and SDK54 lock','PREPARED','LOCAL PASS','MOBILE-UPLOAD-SCOPE.json; check-upload.cjs','No cloud archive/upload/build; privacy/auth/quota unresolved'],
['R37','Official one-app release mode','INCOMPLETE','ENGINEERING BLOCKER','__DEV__ entry; nonproduction backend','Temporary dev package is not final official release'],
['R38','Native MariaDB constraints/locking/rollback','NOT EXECUTED CURRENT','BLOCKED','Memory preflight; E1-E5 in completion report','468MiB available below512 guard; no DB started'],
['R39','Synthetic full registration acceptance','HISTORICAL INTERMEDIATE ONLY','PARTIAL','Accepted prior synthetic approval; failed/mismatched browser labs retained','Unit suites do not replace new evidence-bound HTTP/DB/UI run'],
['R40','Genuine end-to-end automatic approval','NOT EXECUTED','NOT TESTED','Future authorized calibration/device/DB/provider acceptance','No administrator intervention on successful genuine path is mandatory'],
['R41','Original source/APK/data custody','PRESERVED','PASS','verification/CUSTODY-current.json','No production/main DB/service changes'],
]
write_csv('REGISTRATION-CAPABILITIES.csv',['requirement','required_behavior','engineering','verification','actual_source_or_evidence','remaining_limit'],rows)
with(docs/'MASTER-COMPLETION.csv').open(encoding='utf-8',newline='')as f:
    reader=csv.DictReader(f);header=reader.fieldnames;master=list(reader)
for r in master:
    if r['module']=='01B':
        r['implemented_or_reused']='Existing A1-E/KYC/approval reused; encrypted downstream readers; genuine/AWS/SMTP composition; owned multi-side capture; status/outcome/admin review'
        r['status']='ENGINEERING PARTIAL / PARTIAL -- ENGINEERING REMAINING'
        r['remaining_gates']='D06 lock/resubmit; automated authority-source producer; retention worker; official release admission; native HTTP/DB tests; nine policies; provider/calibration/build/device/genuine approval'
write_csv('MASTER-COMPLETION.csv',header,[[r[h]for h in header]for r in master])
p=docs/'MASTER-COMPLETION.txt';text=p.read_text(encoding='utf-8')
start=text.index('REGISTRATION FOLLOW-UP IN PROGRESS');end=text.index('\nOWNER STRATEGY APPLIED',start)
text=text[:start]+'''CURRENT REGISTRATION CHECKPOINT (2026-12-03): see REGISTRATION-COMPLETION.txt,
REGISTRATION-CAPABILITIES.csv, REGISTRATION-OWNER-DECISIONS.csv and verification/
REGISTRATION-SUMMARY.json. Active root manifest is refreshed by the registration
finalizer; historical pins/counts below apply ONLY to the preserved old checkpoint.
Original1170 manifest/archive retained; never use its pin to authorize new source.
Registration remains engineering PARTIAL; Modules02-08 work is preserved/deferred.
'''+text[end:]
start=text.index('01B -- genuine');end=text.index('\n02 --',start)
text=text[:start]+'''01B -- genuine facial KYC and mandatory server-owned automatic activation.
Concrete genuine-development factory/AWS/SMTP composition now implemented beside
accepted intake/approval services. Owned encrypted evidence, multi-side provenance,
approved parser infrastructure, private policy/quota/participant gates, pending KYC
recovery, fresh-login outcome and scoped admin review are connected in source.
No genuine policy, provider dispatch or production activation is enabled. D06
lock-order/resubmission, authoritative-source producer, retention execution and
official release admission remain engineering blockers; new unified native DB/
HTTP, provider/calibration/browser/device and genuine auto-approval NOT accepted.
Details/results in current registration report; older test totals are historical.
'''+text[end:]
p.write_text(text,encoding='utf-8',newline='\n')
print(json.dumps({'decisions':len(decisions),'capabilities':len(rows),'master_updated':True,'production_operations':False}))
