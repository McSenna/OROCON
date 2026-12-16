"""Freeze held review source and sanitized acceptance; not an installer or build."""
from pathlib import Path,PurePosixPath
import hashlib,json,shutil
B=Path(__file__).resolve().parents[1];D=B/'docs'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
read=lambda p:json.loads(p.read_bytes())
assert sha(B/'releases/android-v15-20261210-r1/REVIEW-SHA256SUMS.txt')=='336c0f326fcf35547ebd8f6d769e3e38d6f84e62f3d9b7efa7a9aa7d55e2c13c'
assert sha(B/'releases/android-v15-20261210-r1/PUBLIC-SOURCE.tar')=='a38ac22a908a53e23715ad6f11cab36386f52902a90ea4b7ea5d3794a2b74dd8'
assert sha(B/'releases/android-v14-20261210-r1/OroConnect-1.0.0-v14-arm64.apk')=='35d5d4841ee65192fcf94f302b0fdda664c539faaba1ebcc6fef93b13f600c67'
browser='docs/verification/resident-service-history-links-20261211/compiled-browser-r2/RESULT.json'
live='docs/verification/textbee-integration-20261211/live-acceptance-r1/RESULT.json'
assert read(B/browser)['status']=='ACTUAL_COMPILED_RESIDENT_EXACT_LINKS_MARIADB_PASS'
assert read(B/live)['physical_recipient_confirmation']=='PASS_OWNER_CONFIRMED_IN_CHAT'
O=D/'verification/textbee-integration-20261211/followup-r2';assert not(O/'RESULT.json').exists()
sources=['backend/services/'+s for s in ['TextBeeCommittedDelivery.php','TextBeeServerTransport.php','TextBeeV1Contract.php','ServiceSmsOutbox.php','SMSService.php',
 'AppointmentConfirmation.php','ResidentNotificationService.php','DocumentPickupNotification.php','BasicRegistrationManualReview.php','DocumentWorkflowService.php',
 'DocumentQueueService.php','AdministrativeRecordService.php']]
sources+=['backend/tests/'+s for s in ['TextBeeCommittedDeliveryTest.php','TextBeeUsageClockTest.php','ServiceSmsOutboxTest.php','TextBeeOutboxHandoffTest.php','DocumentLinkedQueueTest.php','ResidentServiceUsageTest.php']]
sources+=['frontend/src/'+s for s in ['admin/residents/useLinkedTransaction.js','admin/residents/ResidentServiceHistory.jsx','admin/residents/ResidentServiceLinks.race.test.jsx','pages/Appointments.jsx','pages/Complaints.jsx','admin/documents/DocumentQueue.jsx']]
sources+=['tools/'+s for s in ['textbee-current-private.ps1','textbee-prepare-single-test.ps1','textbee-live-single-test.ps1','textbee-diagnose-attempt.ps1',
 'tests/textbee-single-test.tests.ps1','tests/textbee-gateway-health.tests.ps1','tests/textbee-diagnostic.tests.ps1',
 'build-resident-links-local.cjs','prepare-resident-links-browser.py','prepare-resident-links-auth.py','run-resident-links-http.py',
 'run-resident-links-browser.py','run-resident-links-browser-r2.py','visual-resident-service-links.cjs','visual-resident-service-links-r2.cjs',
 'local-development/launch.py','local-development/static-admin.py','local-development/refresh-resident-links.py','local-development/run-resident-links-compile.py',
 'record-textbee-physical-acceptance.py','seal-textbee-resident-followup.py']]
result={'status':'HELD_LOCAL_SMS_AND_RESIDENT_HISTORY_ACCEPTANCE_PASS_PRODUCTION_NOT_AUTHORIZED',
 'controlled_live_sms':live,'resident_exact_links_compiled_browser':browser,
 'confirmed_corrections':[
  'Quota GET crossing a native-clock second incorrectly rejected fresh usage; native evaluation time now refreshes after GET.',
  'Old document SMS could become eligible after a status cycle; current persisted history version must match the queued version.',
  'Resident history used CMP while established complaint workflow uses C; canonical reference aligned and CMP search retained.',
  'Local supervisor status publication was not atomic during shutdown; fsync and same-directory replace now publish complete state.'],
 'affected_checks':{'native_quota_clock':3,'durable_sms_ledger':33,'existing_committed_outbox_handoff':25,'supplemental_outbox_with_stale_version':16,
   'controlled_sms_in_memory_dotnet_guards':25,'resident_usage_domain':47,'existing_administrative_records_including_inherited_cases':306,
   'previous_mounted_affected_admin_ui_reused':42,'previous_exact_document_queue_checks_reused':7},
 'actual_browser':{'saved_detail_links':4,'services':['appointments','complaints','documents'],'widths':[1440,390],
   'screenshots':8,'visually_inspected_narrow_service_dialogs':3,'render_exceptions':0,'browser_writes':0,'external_requests_blocked':True},
 'actual_local_http':{'normal_admin_otp':'CAPTURED_LOCAL_ONLY','resident_role_denial':'PASS','missing_and_invalid_filter_denial':'PASS',
   'independent_mariadb_count_checks':14,'new_service_records':0},
 'evidence_limits':['Local service callbacks use inert transports; controlled physical delivery does not prove the native server factory or service workers.',
  'Full production basic registration routing/composition and authorized reviewer/evidence/mail runtime remain unaccepted.',
  'Actual approved document policies/fees/free rules/templates and staff grants remain required.',
  'Signed v15 build and physical basic registration are not performed or authorized by this review.'],
 'preserved_failures':['clock-r1/BEFORE-FIX.log','stale-version-r1/BEFORE-FIX.log',
  'docs/verification/local-development-20261210/RESIDENT-LINKS-LOCAL-REFRESH-r1.json',
  'docs/verification/resident-service-history-links-20261211/BROWSER-RESOURCE.json',
  'SANDBOX-SCRIPT-POLICY-STOP.json'],
 'source_sha256':{p:sha(B/p)for p in sources},'production_changed':False,'production_sms_enabled':False,
 'additional_sms_sent_after_physical_confirmation':0,'new_eas_builds':0,'v14_apk_and_frozen_v15_integrity':'PASS'}
(O/'RESULT.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8')
for name in ['FINAL-RELEASE-COMPOSITION.json','FINAL-MODULE-ACCEPTANCE.json','PRODUCTION-ISSUE-TRACKER.json']:
 p=D/name;v=read(p)
 if name=='FINAL-RELEASE-COMPOSITION.json':
  v['resident_service_detail_links']='ACTUAL_COMPILED_LOCAL_BROWSER_HTTP_MARIADB_PASS'
  v['current_textbee_resident_followup']='docs/verification/textbee-integration-20261211/followup-r2/RESULT.json'
 elif name=='FINAL-MODULE-ACCEPTANCE.json':
  v['resident_usage_followup']['transaction_detail_scope']='Exact saved appointment/complaint/document links open full workflows; actual compiled browser and local MariaDB PASS at1440/390.'
  v['resident_usage_followup']['exact_link_browser_evidence']=browser
  v['current_textbee_followup']['latest_local_source_evidence']='docs/verification/textbee-integration-20261211/followup-r2/RESULT.json'
 else:
  def update(node):
   if isinstance(node,dict):
    if node.get('id')=='RESIDENT-SERVICE-USAGE':node.update(status='LOCAL_EXACT_LINK_COMPILED_BROWSER_HTTP_DATABASE_PASS',
      remaining='Official-origin frontend build,production review and deployment authorization remain.',evidence=browser)
    for child in node.values():update(child)
   elif isinstance(node,list):
    for child in node:update(child)
  update(v)
 p.write_text(json.dumps(v,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
p=D/'CURRENT-INTEGRATION-ACCEPTANCE-20261211.txt';s=p.read_text(encoding='utf-8')
s=s.replace('Exact-ID full service detail links are now implemented with42 mounted React and\n7 exact document-query checks. Their consolidated compile/browser check remains\npending;the earlier compiled summary/count acceptance is preserved.',
 'Exact-ID full service detail links pass actual compiled browser and local\nMariaDB at1440/390:four saved links across all three services,eight screenshots,\nzero render exceptions or browser writes.47 updated domain and306 existing\nrecord checks pass. Complaint references now match the established C- format;\nlegacy CMP- search remains supported. Previous42 mounted/7 bound-query checks\nare preserved. Evidence:verification/resident-service-history-links-20261211/\ncompiled-browser-r2/RESULT.json.')
s=s.replace('and12 outbox checks pass with','and16 outbox checks pass with')
s=s.replace('TextBee saved-attempt diagnosis and controlled live delivery/physical receipt.','TextBee controlled physical delivery PASS. No additional generic SMS is needed.\nNative server/private dispatcher composition and service-scope acceptance remain.')
p.write_text(s,encoding='utf-8')
p=D/'TEXTBEE-CURRENT-REDMI-READINESS.txt';s=p.read_text(encoding='utf-8').replace('supplemental outbox12','supplemental outbox16')
s=s.replace('Missing IDs never open another record. Document queue supports a validated bound\nrequest_id predicate. Seven actual SQLite exact-query checks and42 mounted React\nchecks across five affected files pass. Updated links still need the consolidated\nfrontend compile/browser acceptance;production remains unchanged.',
 'Missing IDs never open another record. Document queue supports a validated bound\nrequest_id predicate. Seven actual SQLite exact-query checks and42 mounted React\nchecks across five affected files pass. New actual compiled local browser and\nMariaDB acceptance opens four full records across all three services at1440/390\nwith zero render exceptions or browser writes. Eight fictional-only screenshots\nare saved;three narrow service dialogs were visually inspected. Complaint C-\nreferences now match the established workflow;legacy CMP- searches still work.\n47 updated resident domain and306 existing record checks pass. Production is\nunchanged. The localhost handoff failure is preserved;atomic supervisor status\npublication fixed it before compilation and the same database/accounts resumed.')
s=s.replace('Service-specific server\ncomposition is still held;', 'Old document SMS entries are also refused when a later status-history version\nexists,even if status text matches again. The stale-version reproduction and\n16-check corrected outbox test are preserved under stale-version-r1.\nService-specific server composition is still held;')
p.write_text(s,encoding='utf-8')
release=B/'releases/textbee-resident-followup-20261211-r1';release.mkdir(exist_ok=False)
notes='''OROCONNECT - HELD TEXTBEE AND RESIDENT HISTORY SOURCE REVIEW

This is a reviewed local source delta, not a production installer or a signed APK.
Controlled SMS provider/carrier delivery and physical recipient acceptance PASS.
Exactly one SMS POST was sent. Do not rerun the controlled test or clear latches.
No additional generic SMS test is required. Production dispatch remains disabled.

Corrected quota-read clock handling and stale document notification versioning.
Resident usage links open exact saved full workflows in actual compiled localhost
at desktop and narrow widths. Complaint reference consistency is corrected.
Original failed evidence is preserved separately; scope limits remain explicit.

Native server/private dispatch composition and service-scope acceptance remain.
Basic production registration adapter is held and not routed. Its HTTP/security,
reviewer/evidence,approved parser/mail and status/login composition still needs
completion and acceptance. Do not deploy fictional local registration adapters.
Approved registration privacy/reviewer/key/retention decisions and actual document
fees/free policies,requirements,eligibility/templates/staff grants remain required.

Accepted signed physical v14 and frozen v15 source/archive are unchanged.
No new EAS build,production configuration/migration/deployment,public registration,
SMS worker,website APK replacement or credential/device change is included.
The final release still requires official-origin compilation,complete native
runtime/security acceptance,reviewed configuration/rollback and separate release
authorization. This packet must not be treated as those missing approvals.

Private key,full phone,OTP,cookie,credential plan,identity evidence,database,signing
key and APK are deliberately excluded. Fictional screenshots are local evidence.
'''
(release/'REVIEW-NOTES.txt').write_text(notes,encoding='utf-8')
evidence=[live,browser,'docs/verification/textbee-integration-20261211/followup-r2/RESULT.json',
 'docs/verification/textbee-integration-20261211/clock-r1/RESULT.json',
 'docs/verification/resident-service-history-links-20261211/BROWSER-RESOURCE-r2.json',
 'docs/verification/resident-service-history-links-20261211/HTTP-RESULT.json',
 'docs/verification/local-development-20261210/RESIDENT-LINKS-LOCAL-REFRESH-r2.json',
 'docs/verification/local-development-20261210/RESIDENT-LINKS-COMPILE-RESOURCE-r1.json',
 'docs/TEXTBEE-CURRENT-REDMI-READINESS.txt','docs/CURRENT-INTEGRATION-ACCEPTANCE-20261211.txt']
for path in sources+evidence:
 rel=PurePosixPath(path);assert not rel.is_absolute()and '..'not in rel.parts
 src=B/path;assert src.resolve().is_relative_to(B)and src.is_file()and not src.is_symlink()
 dst=release/'reviewed'/path;dst.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(src,dst)
files=sorted(p for p in release.rglob('*')if p.is_file());manifest=release/'REVIEW-SHA256SUMS.txt'
manifest.write_text(''.join(sha(p)+'  '+p.relative_to(release).as_posix()+'\n'for p in files),encoding='ascii')
# Refresh the editable deployment inventory only; frozen release manifests above
# and their source archives are preserved. Never enumerate private temp folders.
inventory=D/'PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';paths=[]
for line in inventory.read_text(encoding='utf-8').splitlines():
 if line.strip():paths.append(line.split('  ',1)[1])
paths+=sources+evidence+['tools/seal-textbee-resident-followup.py']
paths+=['docs/'+name for name in ['FINAL-RELEASE-COMPOSITION.json','FINAL-MODULE-ACCEPTANCE.json','PRODUCTION-ISSUE-TRACKER.json']]
paths+=['docs/verification/textbee-integration-20261211/stale-version-r1/BEFORE-FIX.log','docs/verification/textbee-integration-20261211/stale-version-r1/AFTER-FIX.log']
checked=[]
for path in sorted(set(paths)):
 rel=PurePosixPath(path);assert not rel.is_absolute()and '..'not in rel.parts
 src=B/path;assert src.resolve().is_relative_to(B)and src.is_file(),path
 checked.append(sha(src)+'  '+path+'\n')
inventory.write_text(''.join(checked),encoding='utf-8')
print(json.dumps({'status':'HELD_SOURCE_REVIEW_SEALED_NOT_DEPLOYABLE','review_directory':release.relative_to(B).as_posix(),
 'review_manifest_sha256':sha(manifest),'review_files':len(files),'editable_inventory_files':len(checked),
 'controlled_physical_sms':'PASS','resident_exact_links_actual_compiled_browser':'PASS','production_changed':False,'new_builds':0}))
