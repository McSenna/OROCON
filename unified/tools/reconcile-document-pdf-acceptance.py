"""Reconcile current evidence without altering any frozen candidate or production."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1];D=B/'docs';V=D/'verification/document-pdf-20261210-r1';P=B/'releases/document-pdf-review-20261210-r1'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest();read=lambda p:json.loads(p.read_bytes())
def write(p,v):p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
matrix=read(V/'ACCEPTANCE-MATRIX.json');assert len(matrix['cases'])==3
p=D/'PRODUCTION-ISSUE-TRACKER.json';v=read(p);v['overall']='V15_PREFLIGHT_PRESERVED_DOCUMENT_LOCAL_ACCEPTANCE_PASS_PRODUCTION_HELD'
for issue in v['issues']:
 if issue['id']=='ANDROID-STARTUP':issue.update(status='V14_OWNER_PHYSICAL_STARTUP_LOGIN_SESSION_PASS_PRESERVED',remaining_dependencies='V15 basic registration physical acceptance after separately authorized build;startup/login/session on v14 are accepted.')
 if issue['id']=='DOCUMENT-POLICY':issue.update(status='LOCAL_THREE_TYPE_PDF_WORKFLOW_PASS_REAL_TEMPLATE_POLICY_BLOCKED',verification='docs/DOCUMENT-PDF-INTEGRATION-ACCEPTANCE-REPORT.txt',remaining_dependencies='Actual fees/requirements/eligibility/automatic processing/roles,template mission/year/control-number/signatory approvals,production admission/migration and physical document acceptance.')
v['issues']=[x for x in v['issues']if x.get('id')!='RETAINED-DOCUMENT-PDF']
v['issues'].append({'id':'RETAINED-DOCUMENT-PDF','severity':'high','status':'LOCAL_ACTUAL_MOBILE_API_DATABASE_COMPILED_ADMIN_OUTPUT_STATUS_PASS','root_cause':'Dynamic legacy GET generation changed issue date/age on reprint and retained no manually approved PDF bytes.','correction':'Automatic populated draft,protected manual content review,retained approved bytes,audited idempotent output,controlled source correction,release gate and legacy downgrade guard.','evidence':'docs/verification/document-pdf-20261210-r1/ACCEPTANCE-MATRIX.json','review':P.relative_to(B).as_posix(),'manifest_sha256':sha(P/'REVIEW-SHA256SUMS.txt'),'production_changed':False,'remaining_dependencies':'Approved template/control-number semantics and real service/retention/role configuration;reviewed production composition/migration and authorization;physical Android documents and paper printing.'})
write(p,v)
p=D/'FINAL-RELEASE-COMPOSITION.json';v=read(p);v.update(document_pdf_delta_review=P.relative_to(B).as_posix(),document_pdf_delta_manifest_sha256=sha(P/'REVIEW-SHA256SUMS.txt'),document_pdf_delta_is_deployable=False,document_pdf_local_workflow='PASS_THREE_TYPES_ACTUAL_COMPILED_ADMIN',physical_document_printing='NOT_TESTED',textbee='POSTPONED_NOT_V15_BLOCKER');v['remaining'].append('Document PDF delta: approved scanned wording/year/control-number/signatory/paper,real policy/fees/retention/operator binding,reviewed additive production migration and physical paper/device acceptance.');write(p,v)
p=D/'FINAL-MODULE-ACCEPTANCE.json';v=read(p);v['status']='V15_HELD_DOCUMENT_LOCAL_ACCEPTANCE_UPDATED';v['document_pdf_report']='docs/DOCUMENT-PDF-INTEGRATION-ACCEPTANCE-REPORT.txt'
for row in v['rows']:
 name=row['module'].lower()
 if name in ['document requests','automatic document processing']:
  row.update(ui='PASS',backend='PASS',database='PASS',integration='PASS',production_runtime='BLOCKED',current_scope='Three actual mounted mobile forms/Axios/CSRF/PHP/MariaDB plus actual compiled administrator manual PDF review/approval/download/print-window,status and owned notification checks under fictional policies.',remaining='Real document policies/templates/fees/operator/retention approval and reviewed production migration/admission. Physical Android document submission and paper printing not tested.');row['document_pdf_acceptance']=matrix['cases']
 if name=='resident registration':row.update(backend='PASS',database='PASS',integration='PASS',production_runtime='POLICY RESTRICTED',remaining='Genuine one-email Gmail/Tesseract/fictional Masterlist/manual approval/account activation/fresh resident login accepted locally. Production basic runtime/admission and institutional policies remain;v15 physical native registration not tested.')
 if name=='mobile-to-admin integration':row.update(remaining='APT-00000011 physical mobile/database/live-admin PASS and v14 complaint photo upload/admin viewing PASS. Three document workflows and genuine registration/manual activation PASS locally. v15 native registration and production policy-gated flows remain separate.',latest_local_evidence='Document PDFs: three mobile forms -> actual database -> compiled admin -> manually approved bytes -> matching output -> resident/admin prepared status and owned notices. No new production transaction.')
v['rows']=[r for r in v['rows']if r['module']!='Retained document PDFs']
v['rows'].append({'module':'Retained document PDFs','ui':'PASS','backend':'PASS','database':'PASS','integration':'PASS','production_runtime':'BLOCKED','scope':'ACTUAL_LOCAL_FICTIONAL_ONLY','physical_android':'NOT TESTED','physical_printing':'NOT TESTED','evidence':[{'path':(V/'ACCEPTANCE-MATRIX.json').relative_to(B).as_posix(),'sha256':sha(V/'ACCEPTANCE-MATRIX.json')}],'remaining':'Real template/policy/retention/role approval,production composition/migration authorization and physical document acceptance.'})
write(p,v)
p=D/'REMAINING-PRODUCTION-CONFIGURATION-DECISIONS.txt';s=p.read_text(encoding='utf-8');a=s.index('ACCEPTANCE STILL OPEN');s=s[:a]+'''CURRENT ACCEPTANCE AND DOCUMENT TEMPLATE DECISIONS
Owner-confirmed v14 Camera/Gallery upload and administrator viewing PASS. Genuine
registration Gmail/Tesseract/manual activation/login PASS locally. Those checks
are not repeated. The frozen v15 candidate and its653 checks remain unchanged.
The three document types passed actual local mobile forms/PHP/MariaDB/compiled
admin PDF review/manual approval/output/status/owned pickup notifications.
Physical Android document submission and paper printing remain NOT TESTED.
All scans contain fixed2026 text. Certification prints Control No.2026-0420 and
Indigency2026-1030. Confirm form-code versus unique issuance-number semantics;
internal unique DOC references are not printed into these scans. The mission
panel contains footwear-business wording: supply/confirm the authorized corrected
template,real signatory/seal,year/paper and any approved unique-number field map.
Barangay Clearance template assets are missing;no separate Certificate of
Residency template/catalogue is implemented. No aliases or wording are invented.
Approve PDF retention/storage/operator authority and the additive reviewed
migration/rollback before production admission. See the detailed per-type report:
DOCUMENT-PDF-INTEGRATION-ACCEPTANCE-REPORT.txt.
Public registration,real-data institutional authority,final production cutover,
physical v15 registration and APK publication remain held. TextBee is postponed
by the owner and is not a blocker for the other accepted local features.
''';p.write_text(s,encoding='utf-8')
p=D/'V15-INTEGRATION-ACCEPTANCE-REPORT.txt';s=p.read_text(encoding='utf-8');s+='''
DOCUMENT PDF FOLLOW-UP - LOCAL PASS, SEPARATE HELD REVIEW
All three actual mobile document forms -> PHP/MariaDB automatic populated draft
-> actual compiled admin manual content review/approval -> identical retained
preview/download/print-window bytes -> prepared status and owned notifications
passed.81 PDF checks,40 affected frontend cases and8 backend suites reconciled
PASS. Actual downloaded PDFs rendered/inspected in Windows native reader. No
physical printing or physical Android document submission acceptance is claimed.
See DOCUMENT-PDF-INTEGRATION-ACCEPTANCE-REPORT.txt and
releases/document-pdf-review-20261210-r1. The frozen v15 archive/240 sources/653
preflight checks remain unchanged. Production R11 and download are untouched.
''';p.write_text(s,encoding='utf-8')
manifest=D/'PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';names={line.split('  ',1)[1]for line in manifest.read_text(encoding='utf-8').splitlines()}
names.update(p.relative_to(B).as_posix()for p in V.rglob('*')if p.is_file())
names.update(p.relative_to(B).as_posix()for p in P.rglob('*')if p.is_file())
for folder in ['tools','tools/local-development','backend/services','backend/controllers','backend/migrations','backend/tests','frontend/src/admin/documents']:
 names.update(p.relative_to(B).as_posix()for p in (B/folder).glob('*')if p.is_file()and('document-pdf'in p.name.lower()or'DocumentPdf'in p.name))
names.update(['backend/services/DocumentWorkflowService.php','backend/services/DocumentQueueService.php','backend/services/TemplatePreviewService.php','backend/services/RegistrationIntakeJson.php','backend/controllers/DocumentController.php','backend/routes/api.php','frontend/src/admin/documents/DocumentQueue.jsx','frontend/src/admin/documents/DocumentDetailModal.jsx','docs/DOCUMENT-PDF-INTEGRATION-ACCEPTANCE-REPORT.txt','tools/local-development/static-admin.py'])
for name in ['DOCUMENT-PDF-LOCAL-R2-COMPILE.json','DOCUMENT-PDF-LOCAL-R2-SOURCE-INVENTORY.json','DOCUMENT-PDF-OFFICIAL-R1-COMPILE.json','DOCUMENT-PDF-OFFICIAL-R1-SOURCE-INVENTORY.json']:names.add('docs/verification/local-baseline-20261209/'+name)
for folder in ['document-pdf-frontend-regression-r1']:
 names.update(p.relative_to(B).as_posix()for p in (D/'verification/local-baseline-20261209'/folder).rglob('*')if p.is_file())
for p in (D/'verification/local-development-20261210').glob('*DOCUMENT-PDF*'):
 if p.is_file():names.add(p.relative_to(B).as_posix())
manifest.write_text(''.join(sha(B/name)+'  '+name+'\n'for name in sorted(names)),encoding='utf-8')
assert all(sha(B/name)==pin for pin,name in (line.split('  ',1)for line in manifest.read_text().splitlines()))
print(json.dumps({'status':'DOCUMENT_ACCEPTANCE_AND_CONSOLIDATED_REVIEW_RECONCILED','manifest_entries':len(names),'document_review_manifest_sha256':sha(P/'REVIEW-SHA256SUMS.txt'),'production_changed':False,'new_eas_builds':0}))
