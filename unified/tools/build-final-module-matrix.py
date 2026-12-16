"""Evidence-scoped completion matrix; runtime and institutional gates stay explicit."""
from pathlib import Path
import datetime,hashlib,json
B=Path(__file__).resolve().parents[1];L='docs/verification/local-development-20261210/';E='docs/verification/local-baseline-20261209/';N='docs/verification/android-runtime-crash-20261209/';V='docs/verification/admin-complete-visual-20261209/'
evidence={
 'registration':L+'REGISTRATION-CLIENT-HTTP-r4.json','intake_admin':L+'REGISTRATION-ADMIN-SYNC-r1.json',
 'access_recovery':L+'PERSONAL-TEST-ACCESS-ACCEPTANCE-r2.json','appointments':L+'HTTP-ACCEPTANCE-r3.json',
 'documents_complaints':L+'WORKFLOW-HTTP-ACCEPTANCE-r1.json','admin_resident_sync':L+'ADMIN-RESIDENT-SYNC-r1.json',
 'old_document_contract':L+'OLDER-DOCUMENT-CONTRACT.json','scheduled_queue':L+'SCHEDULED-NATIVE-r1.json',
 'android_symbols':N+'V10-V11-ARM64-SYMBOL-COVERAGE.json','android_manifest':N+'V10-V11-MANIFEST-COMPONENT-COVERAGE-r2.json',
 'android_originals':N+'OWNER-V10-V11-COMPARISON.json','android_source_binding':N+'GIT-V10-PROVENANCE.json',
 'full_frontend':E+'frontend-operational-redesign-r1/RESULT.json','focused_frontend':E+'frontend-operational-redesign-followup/RESULT.json',
 'visual':V+'r18/REVIEWED-RESULT.json','current_colors':V+'r20/RESULT.json','empty_visual':V+'r14-BOUNDED-RESULT.json','print_visual':V+'r15-BOUNDED-RESULT.json',
 'admin_redesign_checkpoint':E+'ADMIN-REDESIGN-CHECKPOINT.json',
 'localhost_redesign':L+'LOCAL-ADMIN-REDESIGN-R2-READINESS.json',
 'mobile_screen_integration':L+'ACTUAL-MOBILE-SCREEN-INTEGRATION.json',
 'mobile_service_screens':L+'MOBILE-SCREEN-HTTP-r1.json','mobile_document_screen':L+'MOBILE-DOCUMENT-SCREEN-HTTP-r4.json',
 'compiled_local':E+'LOCALHOST-INSPECTION-R2-COMPILE.json',
}
present={k:{'path':p,'sha256':hashlib.sha256((B/p).read_bytes()).hexdigest()}for k,p in evidence.items()if(B/p).is_file()}
def row(module,ui,backend,database,integration,runtime,refs,remaining):
 return {'module':module,'ui':ui,'backend':backend,'database':database,'integration':integration,'production_runtime':runtime,'evidence':[present[k]for k in refs if k in present],'remaining':remaining}
rows=[
 row('Admin dashboard','PARTIAL','PASS','PASS','PARTIAL','PARTIAL',['full_frontend','focused_frontend','visual','current_colors','print_visual','localhost_redesign'],'Actual r2 compiled assets served on localhost. Shared KPI/filter redesign and printing visually verified with fictional adapters;remaining dialogs/actions and production redesign acceptance pending. Prior live real aggregates accepted.'),
 row('Resident registration','PARTIAL','PARTIAL','PASS','PARTIAL','POLICY RESTRICTED',['registration','intake_admin','access_recovery'],'Actual TypeScript→PHP→MariaDB upload/Tesseract/captured OTP/pending/admin visibility passed. Native capture,face and complete staff approval→resident login not accepted.'),
 row('Gmail OTP','PARTIAL','PASS','PASS','PARTIAL','PARTIAL',['access_recovery','registration'],'Prior owner real web-admin Gmail OTP passed. Local codes are private captured email,not real Gmail/mobile delivery. Expiry/resend/device scenarios remain separate.'),
 row('KYC and OCR','PARTIAL','PARTIAL','PASS','PARTIAL','POLICY RESTRICTED',['registration','intake_admin','visual'],'Real Tesseract executed only on fictional image. Protected evidence/manual review retained. Native capture,staff approval and institutional real-data/key-custody activation pending.'),
 row('Facial comparison','PARTIAL','PARTIAL','PASS','NOT TESTED','POLICY RESTRICTED',['visual'],'YuNet/SFace source retained;no genuine comparison/score or validated anti-spoofing acceptance. Authorized fixture/native runtime and institutional approval required.'),
 row('Document requests','PARTIAL','PASS','PASS','PARTIAL','POLICY RESTRICTED',['documents_complaints','old_document_contract'],'Fictional approved-policy submission/replay/admin visibility passed;v10 missing-policy-acknowledgement409 reproduced. Real official fees,requirements,eligibility references,issuance and physical-device workflow pending.'),
 row('Automatic document processing','PARTIAL','PASS','PASS','PARTIAL','POLICY RESTRICTED',['documents_complaints'],'Deterministic fictional-policy auto-approval accepted locally. No unconditional real approvals;official policy/reviewer configuration required.'),
 row('Fees and payment records','PARTIAL','PARTIAL','PASS','PARTIAL','POLICY RESTRICTED',['focused_frontend','visual'],'Pricing distinctions/search and cashier boundaries tested with fictional adapters. Physical cash,refund/PDF/report end-to-end and named cashier/real fee approvals pending.'),
 row('Appointments','PARTIAL','PASS','PASS','PARTIAL','PARTIAL',['appointments','admin_resident_sync','visual'],'Production preserved Mon–Sat08–17/30minute single-capacity and dated override. Actual local create/reschedule/cancel/admin sync passed;Android form execution and unapproved break/holiday policy remain untested.'),
 row('Automatic appointment processing','PARTIAL','PASS','PASS','PARTIAL','PARTIAL',['appointments','admin_resident_sync'],'Local eligible auto-approval,capacity/replay/cancellation accepted;prior native concurrency evidence reused. Physical mobile booking still required.'),
 row('Complaints','PARTIAL','PASS','PASS','PARTIAL','PARTIAL',['documents_complaints','admin_resident_sync'],'Owner confirms v10 complaint submission works. Local JSON/multipart→admin review→resident status/one notification accepted. Android attachment UI and staff resolution/closure not fully accepted.'),
 row('OroBot','PARTIAL','PASS','NOT TESTED','PARTIAL','PARTIAL',[],'Prior owner R9 genuine production Qwen response reused;CPU/RAM/swap/pressure caps retained. No benchmark repeated. Android rendering/session/timeout acceptance pending;no local fake response claimed genuine.'),
 row('Notifications','PARTIAL','PARTIAL','PASS','PARTIAL','PARTIAL',['admin_resident_sync','scheduled_queue'],'Local in-app status update notification passed. Scheduled queue races use inert transport;production dispatcher/table/unit activation and real authorized-recipient delivery remain unapproved. SMS postponed.'),
 row('Reports and analytics','PARTIAL','PASS','PASS','PARTIAL','PARTIAL',['full_frontend','focused_frontend','visual','current_colors','empty_visual','print_visual','admin_redesign_checkpoint'],'Prior live database snapshot accepted.38 populated route views,8 tone rechecks,3 empty views and4 selected-print views verified locally. One remaining empty mobile report view memory-blocked;combined operational/live redesign acceptance pending.'),
 row('Android installation','NOT TESTED','NOT TESTED','NOT TESTED','NOT TESTED','PASS',['android_originals'],'Owner v11 download/install PASS only. No v12 signed candidate or update acceptance;not evidence of launch.'),
 row('Android startup','FAIL','NOT TESTED','NOT TESTED','BLOCKED','FAIL',['android_originals','android_symbols','android_manifest'],'Owner physical v11 keeps stopping;exact cause unconfirmed. Offline coverage is not execution. Compatible native crash trace and demonstrated correction required before authorizing version12.'),
 row('Official APK download','PARTIAL','NOT TESTED','NOT TESTED','PARTIAL','PARTIAL',[],'Known-failed v11 artifact/alias preserved;normal download withheld by truthful notice. Restore existing button only after signed corrected artifact/startup/device acceptance.'),
 row('Mobile-to-admin integration','PARTIAL','PASS','PASS','PARTIAL','BLOCKED',['registration','intake_admin','appointments','documents_complaints','admin_resident_sync'],'Actual local mobile registration TypeScript transport and service HTTP→admin synchronization passed. Those are not native Android screen execution;complete on-device workflows remain blocked by startup.'),
]
updates={
 'Document requests':('mobile_document_screen','Actual current mobile form logic for all three types→Axios/CSRF→PHP/MariaDB→admin queue passed;20 checks include approved fictional policy/fee acknowledgements,auto-approval and the intentional24-hour duplicate409. Native controls,issuance and real policies remain separate.'),
 'Automatic document processing':('mobile_document_screen','Actual three mobile document forms automatically approved under explicitly fictional deterministic policies;duplicate409 remains enforced. No real policy activation or issuance.'),
 'Appointments':('mobile_service_screens','Actual current mobile form logic loaded server officials/capacity,reviewed and submitted one automatically approved booking,then reflected cancellation in history. Admin API visibility passed;native widgets/date picker/device networking not accepted.'),
 'Automatic appointment processing':('mobile_service_screens','Actual current screen submission automatically approved;rapid duplicate button events produced one mutation. Existing native capacity/concurrency evidence retained. Physical-device booking remains pending.'),
 'Complaints':('mobile_service_screens','Owner v10 complaint success preserved. Actual current mobile form→multipart Axios/CSRF→PHP/MariaDB receipt and admin API visibility passed;double-click sent one mutation. Native image attachment/admin browser handling remain separate.'),
 'Mobile-to-admin integration':('mobile_screen_integration','37 actual-screen integration checks passed across appointment/complaint and three-document runs,including normal authentication/captured admin OTP and shared database visibility. Native widgets substituted;actual standalone Android startup and on-device end-to-end acceptance still blocked.'),
}
for r in rows:
 if r['module']in updates:
  key,text=updates[r['module']];r['evidence'].append(present[key]);r['latest_local_evidence']=text
allowed={'PASS','FAIL','PARTIAL','NOT TESTED','POLICY RESTRICTED','BLOCKED'}
assert len(rows)==18 and all(r[k]in allowed for r in rows for k in ['ui','backend','database','integration','production_runtime'])
report={'status':'NOT_COMPLETE_ANDROID_STARTUP_FAIL_LOCAL_CORRECTIONS_IN_PROGRESS','updated_at':datetime.datetime.now(datetime.timezone.utc).isoformat(),
 'production':'R11_PRESERVED','new_eas_builds':0,'new_production_deployments':0,
 'classification':'Owner confirms deployed version is correct;newer admin design deficiencies are UI/UX work,not inferred deployment failures.',
 'status_scope':'PASS applies only to the explicitly cited layer/scenario. Database PASS preserves accepted71FK/77unique audit and named local scenarios,not every business rule. PARTIAL never means release accepted.',
 'evidence_levels':['source-inspected','unit-tested','actual-isolated-HTTP-and-database','actual-TypeScript-client-transport','fictional-component-visual','native-runtime-not-accepted','physical-v11-launch-failed','prior-owner-production-acceptance-reused'],
 'owner_clarification':'Version10 opens and successfully submits complaints;the older document contract409 is a separate specific defect.',
 'rows':rows,'evidence_index':present,
 'gates':['Exact native startup cause and demonstrated correction','Reviewed separately authorized free-plan version12 build only after corrections/test','Supported physical Android startup and available end-to-end flows','Institutional real identity/biometric/key-custody/reviewer approval','Approved actual document fees/requirements/eligibility/cashier assignments','Consolidated deployment review and live acceptance'],
 'no_new_backups_migrations_or_model_benchmarks':True}
(B/'docs/FINAL-MODULE-ACCEPTANCE.json').write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'status':report['status'],'modules':len(rows),'evidence_receipts':len(present),'production_changed':False,'new_eas_builds':0}))
