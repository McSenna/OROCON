"""Seal separately reviewed document changes; never deploy, migrate or build."""
from pathlib import Path
import hashlib,json,shutil,subprocess,tarfile
B=Path(__file__).resolve().parents[1];D=B/'docs';V=D/'verification/document-pdf-20261210-r1';P=B/'releases/document-pdf-review-20261210-r1';R=B/'releases/android-v15-20261210-r1'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
def write(p,v):p.parent.mkdir(parents=True,exist_ok=True);p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
assert not P.exists(),'PRESERVE_DOCUMENT_REVIEW'
assert sha(R/'REVIEW-SHA256SUMS.txt')=='336c0f326fcf35547ebd8f6d769e3e38d6f84e62f3d9b7efa7a9aa7d55e2c13c'
inventory=read(R/'SOURCE-INVENTORY.json')['inventory'];assert len(inventory)==240 and all(sha(R/'source'/r['path'])==r['sha256']for r in inventory)
assert read(V/'sqlite-r5/RESULT.json')['checks']==81
for name,pin in read(V/'sqlite-r5/RESULT.json')['source_sha256'].items():assert sha(B/name)==pin
assert read(D/'verification/local-baseline-20261209/document-pdf-frontend-regression-r1/RESULT.json')['passed']==40
browser=read(V/'compiled-browser-r10/RESULT.json');assert browser['status']=='ACTUAL_COMPILED_DOCUMENT_PDF_REVIEW_APPROVAL_OUTPUT_PASS' and len(browser['results'])==3
storage=read(V/'STORAGE-READONLY.json');assert storage['status']=='ACTUAL_ISOLATED_PDF_STORAGE_AUDIT_AND_NOTIFICATION_PASS'
assert read(V/'STATUS-NOTIFICATION-RECONCILED.json')['status'].endswith('PASS_RECONCILED')
assert read(D/'verification/local-development-20261210/REGISTRATION-ADMIN-OTP-BROWSER-BOUND-document-pdf-r10.json')['status']=='PASS'
assert read(D/'verification/local-development-20261210/DOCUMENT-PDF-OFFICIAL-COMPILE-RESOURCE-r1.json')['status']=='PASS'
for row in read(V/'TEMPLATE-INVENTORY.json')['templates']:assert sha(B/'backend/templates'/row['template'])==row['sha256']
for row in storage['cases']:
 assert all(row['checks'].values());other=next(x for x in browser['results']if x['request_id']==row['request_id']);assert other['approved_sha256']==row['pdf_sha256']
report='''OROCONNECT DOCUMENT POPULATION / RETAINED PDF ACCEPTANCE - 2026-12-10

STATUS: Local technical workflow PASS for the three supported services. Official
issuance BLOCKED by approved policy/template configuration and release admission.
Production R11, public registration, the official APK download, accepted v14 and
the frozen 240-file v15 candidate are unchanged. No EAS build was submitted.

ACTUAL PATH TESTED
Mounted existing mobile document forms and actual Axios/CSRF -> isolated PHP and
MariaDB -> automatically generated draft -> actual compiled admin queue/modal ->
protected actual PDF -> explicit manual content approval -> saved download and
PDF print window -> same retained bytes -> prepared status -> resident history,
admin queue and exactly one owned in-app pickup notice per request.
Mobile native widgets were substituted in this local form run. This is not a
claim of physical Android document submission or physical printing.

PER DOCUMENT TYPE
Barangay Business Clearance: PASS. Existing saved business name, location,
owner/manager, postal address and application type populate the original template;
issue day/month are fixed once. Fourteen retained information fields appear in
admin review. One A4 page. Draft/PDF review/manual approval/download/print window,
stored integrity, activity events and resident/admin status/notice checks PASS.
Barangay Certification: PASS. Verified retained name, computed age at issue date,
house number, purok, resident purpose and issue day/month populate the template.
Eleven retained information fields appear in admin review. One A4 page. Same
actual review/approval/output/storage/status/notice checks PASS.
Certificate of Indigency: PASS. Verified retained name, computed age, house number,
purok, resident purpose and issue day/month populate the template. Eleven retained
fields in admin review. One A4 page. Same actual checks PASS. Eligibility for
indigency must come from the approved policy; the PDF does not establish it.
All three downloaded PDFs were rendered by Windows' native PDF reader and visually
inspected. Actual fictional fields and the longer mobile purpose fit the current
maps. Source scanned logos/header/footer/signatory text remain byte-for-byte intact.
Birthdate is used to calculate age; civil status or other fields are not added to
a template that has no approved slot. Business details originate in the saved
mobile submission; administrators do not retype them.

OTHER NAMES IN THE REQUEST
Certificate of Residency: no separately approved template/current catalogue entry.
Barangay Certification contains residency wording; no alias/new document invented.
Barangay Clearance: legacy handlers exist, but the referenced PDF/JPEG assets are
missing and it is outside the three-service approved policy map. Historical
records remain readable; issuance requires a real approved template/cutover.

CORRECTIONS IMPLEMENTED
- Legacy GETs regenerated today's date/age and had no immutable approved PDF.
  New revisions retain exact PDF bytes, issue date, source context and SHA-256.
- Automatic draft preparation uses retained verified request/profile/business
  data. Missing/invalid birthdate, missing fields, stale ownership/context, long
  text and unsupported font characters fail clearly; nothing is truncated/faked.
- Drafts are marked NOT FOR ISSUANCE. Service eligibility/automatic approval and
  final manual PDF content approval remain distinct. Actual PDF opening, explicit
  review and reason are required before approval. Preparation/release is gated.
- Approved previews require the same print authority/current policy as output.
  Residents and unassigned staff cannot read/administer these PDFs.
- Controlled authoritative profile refresh requires assigned correction authority
  and reason; it creates a new audited draft and preserves old revisions.
  Approved bytes cannot be overwritten by profile edits or regeneration.
- Print opens the retained PDF, never the dashboard. Preview/print/download hashes
  match. Generation/decision/output operations have stable idempotency keys.
- Retained history blocks dynamic legacy generation even after configuration
  rollback. Audit failure rolls back artifact/head/event changes together.
- Three additive tables were tested only in the existing isolated database, with
  existing records preserved. There is no HTTP/startup schema migration.

EVIDENCE AND REGRESSION
81 current PDF domain/security/rollback/layout/custody checks PASS. Forty affected
mounted frontend cases PASS. Eight selected backend suites reconciled PASS; one
read-policy harness initially omitted mbstring/SQLite and passed with its required
isolated extensions. Actual mobile form/API/database checks PASS for all three
types with fictional policies and the intentional 24-hour duplicate refusal.
Actual compiled browser at 1440/390: no render exception/page overflow; all three
approved preview/download/print bytes identical. Each existing request has exactly
one generation and one manual approval. First approval was reused after a harness
stop, not repeated. Read-only MariaDB audit proves draft review, approved bytes,
output events and exactly one pickup notice. Admin/resident readbacks agree.
The initial status assertion expected data.request.status; the existing documented
controller returns data.status. Independent database/history/notification checks
reconcile it without repeating transitions. Earlier receipts remain preserved.
Sandboxed browser GPU startup failed; the same bounded browser works outside the
shell sandbox with browser protections retained. OTP throttling stayed intact;
normal captured-OTP authentication/session reuse was used. No real Gmail was sent.
The genuine one-email Gmail/Tesseract/manual activation evidence is reused, not
repeated. Frozen v15 source/prebuild custody remains PASS (240 files/653 checks).

PRINT READINESS / EXACT PRODUCTION HOLDS
1. All scans contain fixed 2026 text. Certification prints Control No.2026-0420;
   Indigency prints Control No.2026-1030. An authorized official must confirm
   whether these are form codes or unique issuance numbers. The unique internal
   DOC-reference is in application metadata/filename, NOT overlaid on the scan.
   No unique printed issuance-number acceptance is claimed.
2. The scanned mission panel contains footwear-business wording. Supply/confirm
   an authorized corrected template and actual signatory/seal/year/paper/layout.
   No replacement official wording, signature or seal has been invented.
3. Bind real requirements, eligibility, policy refs/versions, approved fees or
   explicit free policy, staff/cashier roles, payment/pickup rules and PDF-retention
   authority. Local synthetic approval/form-code acknowledgments are not official.
   Amount-paid/OR/signature/seal blanks are not fabricated. Existing physical
   payment records remain distinct from an official tax receipt.
4. Review the additive production migration, protected configuration/admission,
   API compatibility and guarded rollout/rollback. This packet is held and is not
   a direct production deployment. No private policies/credentials/records/keys.
5. Physical Android document flow and actual paper printing/paper margins remain
   NOT TESTED. Platform print intent is logged; paper output is not asserted.
6. Independent production basic registration adapter and institutional activation
   remain open. Local genuine Gmail/OCR/manual approval/login acceptance is PASS;
   v15 native registration and separately approved EAS build remain pending.
TextBee is postponed and is not a blocker for these local document workflows.
'''
(D/'DOCUMENT-PDF-INTEGRATION-ACCEPTANCE-REPORT.txt').write_text(report,encoding='utf-8')
cases=[]
for row in storage['cases']:
 cases.append({'document_type':row['document_type'],'automatic_population':'PASS_LOCAL','actual_compiled_pdf_review':'PASS_LOCAL','manual_content_approval':'PASS_LOCAL','stored_preview_download_print_bytes':'PASS_LOCAL','native_pdf_reader_visual':'PASS_LOCAL','resident_admin_status_notifications':'PASS_LOCAL','physical_android_document_submission':'NOT TESTED','physical_printing':'NOT TESTED','production_readiness':'BLOCKED_APPROVED_TEMPLATE_AND_POLICY','approved_pdf_sha256':row['pdf_sha256']})
write(V/'ACCEPTANCE-MATRIX.json',{'status':'LOCAL_DOCUMENT_PDF_WORKFLOW_PASS_PRODUCTION_HELD','cases':cases,'physical_printed':False,'new_eas_builds':0,'production_changed':False})
P.mkdir();sources=['backend/controllers/DocumentPdfController.php','backend/controllers/DocumentController.php','backend/services/DocumentPdfWorkflow.php','backend/services/DocumentWorkflowService.php','backend/services/DocumentQueueService.php','backend/services/TemplatePreviewService.php','backend/services/RegistrationIntakeJson.php','backend/routes/api.php','backend/migrations/DocumentPdfSchema.php']
ui=['frontend/src/admin/documents/DocumentPdfReview.jsx','frontend/src/admin/documents/DocumentDetailModal.jsx','frontend/src/admin/documents/DocumentQueue.jsx','frontend/src/admin/documents/DocumentPdfReview.race.test.jsx','backend/tests/DocumentPdfWorkflowTest.php']
for name in sources:
 p=P/'payload'/name;p.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(B/name,p)
for name in ui:
 p=P/'review-source'/name;p.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(B/name,p)
compiled=read(D/'verification/local-baseline-20261209/DOCUMENT-PDF-OFFICIAL-R1-COMPILE.json');assert compiled['api']=='https://oroconnect.tech/api/index.php' and not compiled['local_only_fictional_identity_interfaces']
output=B/compiled['output_directory'];assert sha(output/'index.html')==compiled['index_sha256']
for name in ['index.html']+[a['route'].lstrip('/')for a in compiled['assets']]:
 p=P/'payload/public'/name;p.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(output/name,p)
for asset in compiled['assets']:assert sha(output/asset['route'].lstrip('/'))==asset['sha256']
for row in read(V/'TEMPLATE-INVENTORY.json')['templates']:
 p=P/'review-unchanged-templates'/row['template'];p.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(B/'backend/templates'/row['template'],p)
evidence=['ACCEPTANCE-MATRIX.json','STORAGE-READONLY.json','STATUS-NOTIFICATION-RECONCILED.json','FROZEN-V15-CUSTODY.json','TEMPLATE-INVENTORY.json','BROWSER-HARNESS-RECONCILIATION.json','sqlite-r5/RESULT.json','compiled-browser-r10/RESULT.json','native-stored-pdf-render-r1/RESULT.json']
for name in evidence:
 p=P/'sanitized-evidence'/name;p.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(V/name,p)
for name in ['compiled-browser-r10','native-stored-pdf-render-r1']:
 for source in (V/name).iterdir():
  if source.is_file()and source.suffix in ['.png','.pdf']:
   p=P/'fictional-only-evidence'/name/source.name;p.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(source,p)
shutil.copyfile(D/'DOCUMENT-PDF-INTEGRATION-ACCEPTANCE-REPORT.txt',P/'ACCEPTANCE-REPORT.txt')
(P/'DO-NOT-DEPLOY.txt').write_text('HELD DOCUMENT DELTA REVIEW. Not a direct R11 deployment. Compose with the reviewed website/backend base and completed production admission; bind actual approved template/policy/retention/operator values; review additive migration and rollback; obtain production authorization. No executable deployment/build operator is included. Do not drop retained tables or re-enable mutable legacy printing when rolling back. Preserve original-signed v14, frozen v15 and all production data. Evidence PDFs contain fictional test data only; no official issuance or physical printing is claimed.\n',encoding='utf-8')
dependencies=['backend/services/DocumentComplianceService.php','backend/services/DocumentResidentProfile.php','backend/services/DocumentServicePolicy.php','backend/services/DocumentFinanceService.php','backend/services/DocumentTemplateAdmission.php','backend/services/UnifiedServerAuthority.php','backend/config/UnifiedDevelopment.php','backend/services/DocumentPickupNotification.php']
write(P/'DEPENDENCY-PINS.json',{n:sha(B/n)for n in dependencies})
write(P/'REVIEW.json',{'status':'LOCAL_VERIFIED_DOCUMENT_DELTA_HELD_NOT_AUTHORIZED_FOR_DEPLOYMENT','source_files':len(sources),'public_files':3,'new_tables':3,'production_migration_executed':False,'frozen_v15_manifest_sha256':sha(R/'REVIEW-SHA256SUMS.txt'),'compiled_api':compiled['api'],'public_registration':'DISABLED','new_eas_builds':0,'production_changed':False,'textbee':'POSTPONED_NOT_BLOCKER'})
with tarfile.open(P/'DOCUMENT-DELTA.tar','w',format=tarfile.USTAR_FORMAT)as tar:
 for p in sorted((P/'payload').rglob('*')):
  if p.is_file():tar.add(p,arcname=p.relative_to(P).as_posix(),recursive=False)
files=sorted(p for p in P.rglob('*')if p.is_file());(P/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p)+'  '+p.relative_to(P).as_posix()+'\n'for p in files),encoding='ascii')
print(json.dumps({'status':'SEPARATE_DOCUMENT_REVIEW_SEALED_PRODUCTION_HELD','review_directory':P.relative_to(B).as_posix(),'manifest_sha256':sha(P/'REVIEW-SHA256SUMS.txt'),'cases':len(cases),'production_changed':False,'new_eas_builds':0}))
