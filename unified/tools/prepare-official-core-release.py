"""Local-only release documents and exact migration packet; no network or DB."""
from pathlib import Path
import hashlib,json,re,subprocess

BASE=Path(__file__).resolve().parents[1]
POLICY=BASE/'docs/institutional-review-20261208'
PACKET=BASE/'tools/production-migration-rehearsal-r1'

def write(path,text):
    if path.exists():
        if path.read_bytes()!=(text.rstrip()+'\n').encode('utf-8'):raise RuntimeError('PRESERVE_EXISTING_GENERATED_FILE')
        return
    with path.open('x',encoding='utf-8',newline='\n')as f:f.write(text.rstrip()+'\n')

def dump(path,value):write(path,json.dumps(value,indent=2,ensure_ascii=False))

def main():
    POLICY.mkdir(exist_ok=True);PACKET.mkdir(exist_ok=True)
    common='DRAFT FOR INSTITUTIONAL REVIEW — NOT APPROVED — DOES NOT ENABLE PROCESSING\nVersion: review-draft-20261208-r1\n'
    documents={
    '00-REVIEW-AND-ACTIVATION.txt':common+'''
Current authorization: release existing core barangay services at the official
OroConnect origin using oro_live_v2. New registration, real ID upload/OCR, facial
capture/comparison, KYC evidence access and verification approval remain disabled.
Existing approved accounts retain normal authentication and role checks. No
automatic approval or fabricated policy record is permitted.

Required sign-offs before a later KYC activation:
1. Barangay institutional controller: identify legal entity, authorized signatory,
   office address, purpose and service authority; approval reference and date.
2. Data protection officer/privacy reviewer: document lawful basis separately for
   each purpose and data category, privacy impact assessment, notices, rights,
   processors, cross-border hosting and retention. No legal basis is assumed here.
3. Records custodian: approve the retention schedule, legal holds, backup expiry,
   deletion verification and key custody/recovery roles.
4. Verification supervisor: approve National ID formats/sides/portrait coordinates,
   reviewer roster and identity/residency/duplicate-check procedure.
5. Technical/security reviewer: approve the actual model/calibration evidence,
   challenge/replay controls, failure handling, private storage and access audits.
6. Authorized release administrator: pin signed documents, source, runtime and
   release manifest after functional acceptance. Changing a build flag is not
   institutional authorization. Keep the original full KYC admission gates intact.

Record named reviewers, decisions and references in a private approval register.
Do not put specimen IDs, residents, signatures, credentials or keys in this folder.
All unresolved fields in the attached documents must be resolved or explicitly
declined with a reason. Do not import these drafts as approved runtime artifacts.
''',
    '01-PRIVACY-NOTICE-AND-CONSENT.txt':common+'''
Proposed notice text — complete and approve all bracketed fields before display.

Controller: [institution/legal entity and office address]. Privacy contact:
[DPO name/role, official contact and rights-request channel].

Purposes and proposed data flow:
- Registration: declared account/contact information, email OTP and eligibility
  checks; OTP delivery uses the authorized Gmail SMTP mailbox. OTP proves control
  of the mailbox, not identity or residency.
- Document OCR: only approved National ID images/fields needed for the declared
  verification purpose, extracted locally by Tesseract; applicants can correct
  transcription. OCR does not authenticate a government document.
- Facial comparison: an approved ID portrait and guided selfie are processed by
  local YuNet/SFace. The resulting similarity is an advisory comparison requiring
  authorized review. Gestures do not establish validated anti-spoofing.
- Review: authorized staff assess identity, residency and duplicate-account facts
  using the approved procedure. The account stays pending until a lawful,
  authorized decision is recorded. No automated activation is proposed here.

For each purpose the institution must fill in: lawful basis; exact required and
optional fields; why less intrusive data are insufficient; recipient/processor
roles; retention trigger and duration; consequences of declining; available
in-person alternative and review/appeal route. A privacy notice is not consent.

Hosting: existing Ubuntu VPS in Kuala Lumpur, Malaysia [confirm provider contract,
processor terms, location, safeguards and approved cross-border arrangements].
Local facial inference must not send ID images, embeddings or selfies to AWS,
OroBot, Gmail or TextBee. Gmail receives only the recipient and OTP message needed
for delivery. OroBot receives approved public service facts and constrained
requests, never resident records, IDs, images, raw private conversations or keys.
TextBee delivery is postponed and must not be represented as available.

Explain applicable access, correction, objection, erasure/blocking, complaint and
other rights through [approved DPO channel], including lawful limitations and
identity checks for requests. State the institution's approved response process.

If the institution determines consent is the appropriate basis, present separate,
unchecked choices for ID/OCR and facial capture/processing after their notices.
Record notice version/hash, purpose, affirmative decision, time and bound draft.
Explain withdrawal and alternatives without claiming withdrawal erases legally
required records. Never bundle an optional biometric purpose into unrelated
barangay services. [Approve accessible English/Filipino/Bicolano wording and the
procedure applicable to minors or persons requiring an authorized representative.]

Security summary for the final notice: authenticated scoped access, encrypted
private evidence, HTTPS, server-controlled challenges, audit trails and approved
deletion. Do not claim zero risk, document authenticity, validated liveness or
commercial face-recognition accuracy.
''',
    '02-NATIONAL-ID-CAPTURE-REQUIREMENTS.txt':common+'''
The institution must approve an explicit capture profile before enabling any ID.
Do not assume one National ID layout covers physical PhilID, ePhilID and Digital
National ID. PSA recognizes Digital National ID subject to authentication; this
prototype is not a PSA authentication service or an issuer-authority integration.

Profile approval worksheet (one completed record per accepted layout/version):
- Accepted format, issuing authority and approved reference/source.
- Required sides and necessity of each; fields permitted for extraction/storage;
  fields to mask or avoid, especially unnecessary identification numbers/QR data.
- Front/back orientation, portrait side, normalized portrait rectangle (x,y,w,h),
  coordinate convention and pixel-size requirements validated on authorized
  specimens. No invented portrait coordinates or real specimen in the repository.
- Crop/rotation/quality checks, face count and minimum readable text; thresholds
  must reflect measured fixtures rather than copying the model's benchmark score.
- Distinguish image quality, text transcription, portrait comparison, document
  authenticity, residency and duplicate checks; none implies the others passed.
- Correction/resubmission procedure, accessibility alternative and reviewer role.
- Profile version, authorized approver/reference/date and fixture license/consent.

Only synthetic or specifically authorized fixtures may be used before approval.
Bind original and normalized evidence digests separately. The server must resolve
the current owned draft/revision, consent and profile before processing evidence.
Do not reuse another applicant's image or accept a client-supplied match score.
The raw National ID must not be public, in an APK bundle or in generic debug logs.
''',
    '03-RETENTION-ACCESS-AND-KEY-CUSTODY.txt':common+'''
No retention period has been approved. This draft supplies no production duration
or deletion authorization. The institution/records custodian must fill in and
justify each period and trigger, including applicable legal/records obligations.

Required schedule: original ID images; normalized/cropped portraits; selfie and
guided-capture frames/video; embeddings and comparison results; OCR text;
registration drafts; email OTP hashes/metadata; reviewer decisions; access and
security audit records; deletion receipts; encrypted backups and restored copies.
For each: purpose/lawful basis, retention start event, maximum duration, approved
hold reasons and authority, disposal method, responsible role and verification.
Temporary challenge/frame lifetimes must be explicitly configured; no unlimited
retention. Do not create a biometric identification/search gallery.

Evidence access: named, trained staff roster with scoped duties and expiry;
authenticated server authorization for the current resident/draft; least privilege;
logged access/reason; prompt removal when role changes. No shared reviewer account,
public static evidence URL, developer convenience export or unrestricted panel
access. Reviewers may inspect only cases assigned/authorized under the procedure.

Encryption keys: private storage outside web roots, repository, APK and chat;
separate custodian and runtime access; restrictive native ownership/permissions;
approved recovery and rotation process; document which historical keys must remain
available until lawful evidence/backup expiry. Never log a key or passphrase.
Authorized administrator retains recovery passphrase offline. Preserve the verified
R5 encrypted backup; deletion/rotation requires its own records authorization.

Backups: specify encryption, authorized recovery operators, expiry and controlled
restore; restored data inherit source purpose and retention. A backup made while
live writes continue is not an atomic database/file recovery point. Final release
switch requires a controlled write window and final consistent backup.

Deletion: identify exact records and files, hold checks, approved authorization,
bounded job, sanitized audit receipt and failure reconciliation. Prove that an
image is no longer accessible; never infer deletion from an attempted command.
Define breach escalation, evidence preservation and notification review with DPO.
''',
    '04-AUTHORIZED-STAFF-REVIEW.txt':common+'''
The institution must nominate authorized reviewer user IDs/roles, supervisor,
approval reference, training, effective/expiry dates and separation of duties.
An application administrator role alone does not establish institutional authority
to make biometric or residency decisions.

Proposed case procedure for approval:
1. Authenticate staff, validate current role and account credential version.
2. Open the exact pending account, current intake revision, evidence and consent.
   Confirm case ownership, expiry, challenge binding and absence of replay.
3. Read the approved ID profile/issuer-authentication procedure. Compare OCR with
   permitted visible fields and corrections. A readable ID is not authenticated.
4. Inspect genuine face detection/comparison evidence and capture quality. A low
   quality, mismatch, non-finite result, model failure or missing evidence cannot
   be converted into a passing score; request correction or escalate.
5. Evaluate identity and residency separately using approved official records and
   authorized in-person checks. Record the source/reference; do not infer residency
   from facial similarity, email control or a name-only masterlist match.
6. Check duplicates without creating an unapproved facial-search database. Record
   ambiguity and resolve through the institution's approved procedure.
7. Approve, reject or request correction only with required facts and authority;
   use transaction/concurrency guards and an audit reason. Incomplete evidence
   remains pending. Do not bulk activate accounts or lower thresholds for defense.
8. Notify through approved channels without including ID images, biometric values
   or excessive personal details; provide correction/review/appeal contact.

Before KYC approval exists, the core-services release must reject these identity
review/activation operations. Existing masterlist management remains subject to its
own access controls; it must not become a shortcut to new account verification.
''',
    '05-FACIAL-LIMITATIONS-AND-RELEASE-DECISION.txt':common+'''
Verified evidence to retain:
- Genuine YuNet engine negative-image tests, SFace 128-element feature extraction
  and finite comparison, plus Tesseract synthetic expected-word extraction passed.
- Genuine Qwen3-0.6B inference executed. Filipino/Bicolano prompts returned English;
  those language capabilities remain incomplete and public KB fallback is retained.
- Synthetic unified workflow acceptance passed. This does not establish biometric
  accuracy, issuer authenticity, real-user registration completion or Android
  physical-device acceptance.

Limitations: synthetic tensors/features and negative-image tests do not measure
same-person/different-person error rates. SFace comparison is one-to-one advisory;
it does not establish legal identity or residency. Lighting, blur, pose, ID print,
age differences and device capture affect results. No calibrated local population
accuracy, demographic fairness, validated presentation-attack detection or attack
resistance is claimed. Blinking/head movement are guided-capture observations;
photos/video/deepfake/replay attacks may still defeat them. OCR is transcription.
No fabricated similarity, benchmark-derived identity claim or threshold reduction.

Server obligations: challenge expiry/nonce, draft/email/current revision and owned
evidence binding; bounded uploads; server-side inference; finite/norm checks;
transactional single use and audit; pending account and approved staff decision.
Clients cannot authorize themselves or submit a trusted similarity/liveness score.

Current decision: CORE SERVICES ONLY; KYC POLICY APPROVAL UNAVAILABLE. Preserve all
KYC/OCR/native capture source and historical evidence. Deny new real ID/biometric
collection, processing, evidence access and identity approval at the backend, and
disable corresponding capture UI. Existing core services can proceed through
their own migration, runtime, recovery and release checks at oroconnect.tech.

Future activation requires legitimate approved policies, actual accepted ID
profiles, authorized fixtures, measured face comparison/calibration and guided
capture tests, replay/failure tests, staff workflow and real-device acceptance.
Do not populate full-release gates with core-only acceptance or claim deployment
has passed until it actually executes and is read back.
''',
    '06-SOURCES.txt':'''Primary reference material for the institution/DPO to review (accessed 2026-12-08).
These sources are not approval of OroConnect or a legal opinion on its purposes.

NPC, Implementing Rules and Regulations of the Data Privacy Act of 2012:
https://privacy.gov.ph/implementing-rules-regulations-data-privacy-act-2012/
NPC, Data Subject Rights:
https://privacy.gov.ph/data-subject-rights/
NPC, Advisory Opinion 2019-034 (privacy notice versus consent):
https://privacy.gov.ph/wp-content/uploads/2022/01/AdOps_2019-034.pdf
PSA, Public Advisory on acceptance of Digital National ID, June 2024:
https://philsys.gov.ph/wp-content/uploads/2024/06/Public-Advisory-on-the-acceptance-of-digital-National-ID.pdf
'''}
    for name,body in documents.items():write(POLICY/name,body)
    dump(POLICY/'APPROVAL-REGISTER.DRAFT.json',{'status':'DRAFT_NOT_APPROVED','execution_authorized':False,
        'controller':None,'dpo':None,'lawful_basis_by_purpose':None,'accepted_id_profiles':[],
        'retention_schedule':None,'authorized_reviewers':[],'key_custodian':None,'approval_reference':None,
        'approved_at':None,'signed_document_sha256':{},'real_id_processing_authorized':False,
        'biometric_processing_authorized':False,'automatic_account_activation_authorized':False})
    plan=json.loads((BASE/'docs/PRODUCTION-MIGRATION-RECONCILIATION.json').read_text())
    statements=[]
    for step in plan['steps']:
        source=BASE/step['source'];raw=source.read_bytes()
        if hashlib.sha256(raw).hexdigest()!=step['sha256']:raise RuntimeError('MIGRATION_SOURCE_PIN_MISMATCH')
        if source.suffix=='.php':
            # Pure statement renderers only: no app bootstrap, PDO or configuration.
            cls=source.stem
            php='require $argv[1]; echo json_encode('+cls+'::statements("mysql"), JSON_THROW_ON_ERROR);'
            run=subprocess.run(['C:/xampp/php/php.exe','-n','-r',php,str(source)],capture_output=True,check=True,timeout=10)
            chunks=json.loads(run.stdout)
            if hashlib.sha256(('\n'.join(chunks)+'\n').encode()).hexdigest()!=step['generated_statements_sha256']:raise RuntimeError('GENERATED_STATEMENTS_PIN_MISMATCH')
        elif step['name']=='appointment_enum':
            chunks=["ALTER TABLE appointments MODIFY status ENUM('pending','approved','completed','cancelled','rejected','no_show') NOT NULL DEFAULT 'pending';"]
            if chunks[0] not in raw.decode():raise RuntimeError('APPOINTMENT_STATEMENT_MISMATCH')
        else:chunks=[s.strip() for s in raw.decode().split('-- @statement')[1:]]
        if len(chunks)!=step['candidate_statements']:raise RuntimeError('STATEMENT_COUNT_MISMATCH')
        for i,sql in enumerate(chunks,1):
            if not re.match(r'^(CREATE TABLE|CREATE TRIGGER|CREATE (?:UNIQUE )?INDEX|ALTER TABLE)\b',sql,re.I):raise RuntimeError('UNEXPECTED_MIGRATION_OPERATION')
            statements.append({'ordinal':len(statements)+1,'source':step['source'],'source_sha256':step['sha256'],
                'source_block':i,'sha256':hashlib.sha256(sql.encode()).hexdigest(),'sql':sql})
    if len(statements)!=34:raise RuntimeError('EXACT_34_STATEMENTS_REQUIRED')
    tables=[t for s in plan['steps']for t in s.get('new_tables',[])]
    dump(PACKET/'MIGRATIONS.json',{'status':'PREPARED_NOT_EXECUTED','database':'oro_live_v2','old_tables':28,
        'new_tables':tables,'ddl_implicitly_commits':True,'seed_operations':0,'historical_row_rewrites':0,'statements':statements})
    dump(PACKET/'R5-RECOVERY-EVIDENCE.json',{'provenance':'OWNER_RETURNED_CUSTODY_VERIFIED_SAVED_READBACK',
        'readback_exit_code':0,'worker_sha256':'e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36',
        'schema_sha256':'45f7c1c2e8693bff5607a797f477b4feca5e4f538bd91d3b690acb6c7a888a58',
        'database_artifact':{'sha256':'0665cf14ebf053f28ed14960c1a660956d8dc6999e15d756a0cffa8d016de850','bytes':97985},
        'application_artifact':{'sha256':'7ac9e9df5f77eec39b85236af6b80fb482221c59ee627801542b22015da7e36b','bytes':34213736},
        'backup_pass':True,'restoration_pass':True,'table_integrity_checks':28,'schema_fingerprint_matches':True,
        'application_archive_integrity_verified':True,'both_units_closed':True,'production_generations_unchanged':True,
        'live_writes_paused':False,'atomic_database_file_snapshot_established':False,'repeat_recovery_requested':False})
    print(json.dumps({'status':'DRAFT_POLICIES_AND_MIGRATION_PACKET_PREPARED_NO_VPS_NO_DATABASE',
        'policy_files':len(documents)+1,'statements':len(statements),'new_tables':len(tables)}))

if __name__=='__main__':main()
