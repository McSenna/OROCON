"""Index preserved visual/owner evidence per page; never promote it to write acceptance."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1];D=B/'docs/verification/admin-complete-visual-20261209'
load=lambda p:json.loads(p.read_text(encoding='utf-8'))
views={}
for phase in ['r6','r7']:
 for result in load(D/phase/'RESULT.json')['results']:
  views[(result['view'],result['width'])]={'phase':phase,'result':result}
routes=[
 ('Dashboard','/dashboard','dashboard','Actual database analytics and chart owner acceptance passed. Filter/print permutations remain partial.'),
 ('Residents','/residents','residents','Protected list GET passed. Create/edit, profile modals and transaction refresh write acceptance remain partial.'),
 ('Documents','/documents','documents','Queue GET passed after correction; missing-policy actions remain disabled. Real approved fees/requirements/staff assignments are unavailable.'),
 ('Document types','/document-types','document-types','Protected type-list GET passed; original three types preserved. Type mutations have not been accepted live.'),
 ('Fees and payment records','/document-finance','finance','Fee status GET passed. Financial record denial for the unverified existing administrator is intentional; no financial permission was granted.'),
 ('Service analytics/reports','/service-analytics','analytics','Actual aggregate contract and seven chart dimensions passed owner checks. Printing and all report permutations remain partial.'),
 ('Appointments','/appointments','appointments','Protected list and shared availability passed. Actual mobile/admin booking, cancellation/rescheduling and native concurrent booking remain unverified.'),
 ('Appointment settings','/appointment-settings','settings','Recovered Mon-Sat08:00-17:00,30-minute slots, Sunday closure and dated09:30 override passed owner read acceptance. No new operational policy invented.'),
 ('Appointment announcements','/appointment-announcements','appointment-announcements','Implemented source/visual evidence retained; live create/edit and resulting resident behavior not accepted.'),
 ('Appointment officials','/barangay-officials','officials','Protected officials GET and owner styles/checkbox checks passed. This directory is not staff-permission management.'),
 ('General announcements','/announcements','announcements','Protected administrator list GET passed; live create/edit/status and resident display acceptance remain partial.'),
 ('Complaints','/complaints','complaints','Protected list GET passed;145 isolated service checks and shared integration passed. Mobile submission/admin lifecycle over HTTP not accepted.'),
 ('Activity logs','/activity-logs','activity','Protected list/summary GETs passed. End-to-end audit generation from every live write remains partial.'),
 ('OCR analytics','/ocr','ocr','Existing interface present under approved policy lock. No real identity records requested; no live processing activation.'),
 ('Verification analytics','/identity-verification','identity','Existing interface present under approved policy lock. Genuine engines retained; scores/accuracy and real processing not inferred.'),
 ('Verification queue','/verification-queue','queue','Owner interface/disabled controls passed; manual review actions await authorized identity activation and functional acceptance.'),
 ('Registration intake','/registration-intake','intake','Owner interface/disabled controls passed; full Gmail OTP/OCR/selfie/manual-review/device workflow remains gated and unaccepted.'),
 ('Notifications','/notifications','notifications','Protected analytics/log/recent/scheduled GETs passed. Selected mobile notification component tests passed; real mobile receipt remains unverified.'),
 ('Scheduled notifications','/scheduled-notifications','scheduled','Record history retained. Local protected HTTP/CLI composition and operator panel implemented with inert tests; reviewed policy/unit/table activation remains unapplied. No provider delivery acceptance inferred.'),
]
known=sorted({key[0]for key in views})
rows=[]
for module,route,view,assessment in routes:
 view={'document-types':'types','analytics':'reports','appointment-announcements':'appointmentAnnouncements','identity':'verification'}.get(view,view)
 matches=[entry for (name,_),entry in views.items()if name==view]
 rows.append({'module':module,'route':route,'local_visual_evidence':[{'evidence_phase':m['phase'],**m['result']}for m in matches],
  'view_key_matched':bool(matches),'assessment':assessment,'full_live_write_acceptance':False,
  'physical_android_acceptance':False})
report={'status':'PAGE_BY_PAGE_PARTIAL_ACCEPTANCE_INDEX','pages':rows,'available_visual_keys':known,
 'visual_limitations':['Local screenshots used clearly fictional fixtures and blocked production requests.',
  'A scanner flag on an icon-only hover button is not a confirmed visual defect; raw flags are preserved.',
  'Owner R10 h1-only title false flags misclassified three existing h2 page headings.',
  'No visual evidence is promoted to backend write or device acceptance.'],
 'private_testing':'DEMO navigation absent; synthetic tools retained privately.',
 'staff_management':'No dedicated staff-capability editor was implemented in either compared frontend. Official-directory functionality is separate; authorized staff assignments still require configuration.',
 'orobot':'Mobile interface implemented; genuine web API response accepted previously. No standalone admin chatbot page is claimed.',
 'production_changed':False}
appointment_evidence=B/'docs/verification/local-baseline-20261209/APPOINTMENT-PRESENTATION.json'
if appointment_evidence.exists():
 for row in rows:
  if row['route']=='/appointment-settings':
   row['local_unshipped_correction']='Saved dated hours,fail-closed weekly response and Manila calendar defaults;three calendar+three mounted tests passed.'
   visual=B/'docs/verification/admin-complete-visual-20261209/r8/RESULT.json'
   if visual.exists():
    result=load(visual)
    matches=[v for v in result['results'] if v['view']=='settings']
    assert len(matches)==2 and {v['width'] for v in matches}=={1440,390}
    assert all(not v['render_errors'] and not v['horizontal_page_overflow'] and not v['unstyled_controls'] and not v['writes'] for v in matches)
    row['new_correction_screenshot_acceptance']='PASS:two fictional desktop/mobile screenshots inspected;no render errors,unstyled controls or page overflow. No production request or write.'
    row['new_correction_screenshot_evidence']=visual.relative_to(B).as_posix()
   else:
    row['new_correction_screenshot_acceptance']='PENDING;prior screenshots do not verify this later source change.'
for row in rows:
 if row['route'] in ['/appointments','/complaints','/documents','/notifications']:
  row['actual_local_http_evidence']=['docs/verification/local-development-20261210/HTTP-ACCEPTANCE-r3.json',
   'docs/verification/local-development-20261210/WORKFLOW-HTTP-ACCEPTANCE-r1.json',
   'docs/verification/local-development-20261210/ADMIN-RESIDENT-SYNC-r1.json']
  row['local_http_scope']='Actual isolated PHP sessions/CSRF/controllers/services/MariaDB with fictional data;Python clients use mobile payload shapes. Not physical/mobile UI or production write acceptance.'
 row['current_local_frontend_compile']='docs/verification/local-baseline-20261209/LOCALHOST-INSPECTION-COMPILE.json'
 row['current_local_frontend_readiness']='docs/verification/local-development-20261210/LOCAL-READINESS.json'
 if row['route']=='/scheduled-notifications':
  row['additional_local_evidence']=[f'docs/verification/admin-complete-visual-20261209/{phase}/RESULT.json' for phase in ['r9','r11']]
  row['local_unshipped_correction']='Inert mounted enrollment/reconciliation/cancellation tests passed; inspected fictional disabled/enabled queue views at1440/390. Actual SMTP and production activation remain untested.'
 if row['route'] in ['/dashboard','/service-analytics']:
  row['additional_local_evidence']=['docs/verification/admin-complete-visual-20261209/r12/RESULT.json']
  row['local_unshipped_correction']='Selected report printing excludes unrelated dashboard/navigation, hides filters and expands report appendices;12 pure/mounted checks and4 actual print-media views passed. Fictional desktop PDFs are local artifacts only.'
out=B/'docs/verification/local-baseline-20261209/ADMIN-PAGE-ACCEPTANCE.json'
out.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'status':report['status'],'pages':len(rows),'unmatched_view_keys':[r['module']for r in rows if not r['view_key_matched']],
 'available_visual_keys':known,'new_production_requests':0}))
