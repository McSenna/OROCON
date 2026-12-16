"""Reconcile Feature11 evidence and seal the same candidate; no runtime operations."""
from pathlib import Path
import csv,difflib,hashlib,io,json,re,zipfile
r=Path(__file__).resolve().parents[1];d=r/'docs';out=d/'verification/appointment-automation-20261204-r1'
def sha(p):
 h=hashlib.sha256()
 with p.open('rb')as f:
  for b in iter(lambda:f.read(1048576),b''):h.update(b)
 return h.hexdigest()
pin='573d2a193bb51c883a61f3e253690f12859ffd119613d3fd8fe0dc7b4ee1d1d3'
assert sha(r/'SHA256SUMS.txt')==pin
assert not (d/'APPOINTMENT-AUTOMATION-SOURCE.json').exists(),'PRESERVE_EXISTING_FINALIZATION'
for name in ['final-backend-r2.json','models-r4.json','admin-r2.json','mobile-r2.json','php-r1.json']:
 entries=json.loads((out/name).read_text(encoding='utf-8'));assert entries and all(e['exit_code']==0 for e in entries),name
 for entry in entries:
  text=(out/entry['output']).read_text(encoding='utf-8');assert not re.search(r'Fatal error:|Warning: Undefined|PHP Startup:|Uncaught',text),entry['output']
assert json.loads((out/'CUSTODY.json').read_text(encoding='utf-8'))['status']=='PASS'
inventory=json.loads((d/'MOBILE-UPLOAD-SCOPE.json').read_text(encoding='utf-8'))
for f in inventory['inventory']:assert sha(r/'mobile'/f['path'])==f['sha256'],f['path']
def read(name):
 with (d/name).open(encoding='utf-8-sig',newline='')as f:
  reader=csv.DictReader(f);return reader.fieldnames,list(reader)
def write(name,fields,rows):
 with (d/name).open('w',encoding='utf-8',newline='')as f:
  w=csv.DictWriter(f,fieldnames=fields);w.writeheader();w.writerows(rows)
evidence='Feature11 current: verification/appointment-automation-20261204-r1;78 memory SQL/policy/security checks +5 new cross-feature checks (311 including306 inherited);89 database-free models;56 mounted admin+5 editor;462 mobile;11 syntax;TS/lint PASS. Native/HTTP/human/device NOT TESTED.'
fields,rows=read('MASTER-COMPLETION.csv')
for row in rows:
 if row['module']!='08':continue
 row['completed_implementation']+=' CURRENT ORIGINAL FEATURE11: server-owned same-date earliest eligible time and automatic approved booking; configured weekly/date policy, office/daily/participant capacity, breaks/holidays, guarded cancellation/rescheduling/attendance/no_show, atomic in-app confirmation and default-denied existing SMS outbox; actual aggregate/history integration. Prior records/assistant/complaint work retained.'
 row['actual_test_results']=evidence
 row['remaining_coding_requirements']='No further independent Feature11 business-code gap identified by current local review. Other module-specific/source-dependent work and genuine acceptance remain as previously recorded; no global completion claim.'
 row['external_dependencies']+=' Feature11: authorized staff must save actual hours/working days/duration/capacities/breaks/holidays/instructions. Optional existing TextBee/SMTP requires reviewed configuration; no calendar service.'
 row['deferred_acceptance']+=' Feature11 additive no_show migration and real MariaDB concurrent SQL/HTTP/session/CSRF, human admin/resident UI, Android lifecycle/notification and real delivery acceptance remain NOT TESTED.'
 row['engineering_verdict']='FEATURE11 IMPLEMENTED AND OFFLINE VERIFIED; OTHER REQUIREMENTS/CONSOLIDATED ACCEPTANCE RETAINED; PRODUCTION NO-GO'
 row['exact_next_action']='Configure authorized operational schedule; include current Feature11 scenarios and additive migration in the separately approved consolidated campaign. No native/build/release operation now.'
write('MASTER-COMPLETION.csv',fields,rows)
fields,rows=read('ENGINEERING-REQUIREMENT-CLOSURE.csv');original=[(v['module'],v['requirement'],v['original_requirement'])for v in rows];assert len(rows)==93
for row in rows:
 if row['module']!='08' or row['requirement']!='I06':continue
 row['implementation_and_changes']='Original Feature11: authenticated date-only booking with selected official/profile; current server month/day availability, earliest same-date eligible time and atomic approved status/audit/in-app notice; no spill to later date. Existing settings/audit support weekly and date overrides, hours/days/duration/breaks/capacities/holidays; policy/date/row guards, retry binding, ownership, cancellation/reschedule, elapsed attendance/no_show; existing SMS deny gate and actual Feature04/08 reporting. Complaint workflow unchanged.'
 row['test_evidence']=evidence
 row['remaining_coding']='None further identified for the requested independent Feature11 business scope. Historical manual-approval native tests do not establish current acceptance; current consolidated scenarios require actual native execution.'
 row['external_dependency']='Saved authorized schedule and staff assignments; existing optional SMS/SMTP configuration. Existing complaint policy requirements unchanged.'
 row['deferred_acceptance']='Additive no_show migration (not executed), genuine concurrent MariaDB/HTTP/CSRF, human Chrome and physical Android, actual notification delivery. No live claim.'
 row['verdict']='FEATURE11 SOURCE AND OFFLINE CHECKS PASS; GENUINE CONSOLIDATED ACCEPTANCE NOT COMPLETE'
 row['next_action']='Use APPOINTMENT-AUTOMATION-ACCEPTANCE.csv and current consolidated addendum after operational configuration and separate execution approval.'
 row['runtime_connection']='Existing AppointmentScreen/MyAppointments -> authenticated appointment routes/controller -> same AppointmentWorkflowService and appointments/settings/officials/audit/user_notifications; new guarded reschedule route; existing Dashboard/records aggregates.'
 row['operational_state']='IMPLEMENTED; MEMORY SQL/MOUNTED/TYPE/LINT VERIFIED; NOT DEPLOYED'
 row['mock_dependency']='SQLite memory and inert lock/provider fixtures are not genuine MariaDB/HTTP/device/provider proof.'
 row['disabled_state']='No production admission or native execution. No unconfigured schedule bookings. SMS default denied. No schema applied.'
 row['exact_completion_status']='FEATURE11 IMPLEMENTED BUT AWAITING AUTHORIZED CONFIGURATION AND CONSOLIDATED ACCEPTANCE'
 row['configuration_requirements']='Approved operational hours/working days/duration/breaks/slot+daily capacity/holidays, existing staff eligibility, optional TextBee/SMTP. No external calendar or paid scheduling platform.'
 row['institutional_dependencies']='Authorized barangay scheduling/staff/holiday/attendance decisions; no official hours or holidays fabricated.'
 row['remaining_classification']='Operational configuration and deferred acceptance testing'
 row['independent_scope_review']='Original13-feature scope retained; Feature11 independent business implementation complete locally, not genuine operational acceptance.'
 row['owner_scope_clarification']='2026-12-04 explicit Feature11: resident chooses date, server chooses time and automatically confirms; no routine administrative approval. Preserve all other original features.'
assert original==[(v['module'],v['requirement'],v['original_requirement'])for v in rows];write('ENGINEERING-REQUIREMENT-CLOSURE.csv',fields,rows)
prefix='''CURRENT ORIGINAL FEATURE11 -- 2026-12-05
See APPOINTMENT-AUTOMATION-RESULTS.txt and APPOINTMENT-AUTOMATION-ACCEPTANCE.csv.
Same-date automatic scheduling/approval and configuration/records integration are
offline verified. Unconfigured schedules cannot book. Actual operational policy,
additive no_show migration and consolidated native/HTTP/browser/Android/provider
acceptance remain outstanding. No execution/build/deployment is authorized here.
Original13-feature/93-requirement identities and other feature evidence retained.

'''
p=d/'MASTER-COMPLETION.txt';body=p.read_text(encoding='utf-8');assert not body.startswith('CURRENT ORIGINAL FEATURE11');p.write_text(prefix+body,encoding='utf-8')
addendum='''CURRENT FEATURE11 CONSOLIDATED ADDENDUM -- 2026-12-05
Current source/test results: APPOINTMENT-AUTOMATION-RESULTS.txt and acceptance CSV.
No native campaign, RAM check, build, provider call or service launch authorized.
Before future execution, prepare a fresh disposable schema with reviewed additive
no_show enum and explicitly configure synthetic schedules/eligible officials and
verified active linked resident profiles. Unconfigured schedules must reject.
Current Feature11 scenarios supersede historical native expectations that a new
booking stays pending, silently spills into a later date, or allows a closure over
existing bookings. Do not count those historical assertions as current acceptance.
Run true separate-connection simultaneous same-key, different-owner/date, shared
official and shared-resident races; assert exact office/daily capacities and one
booking/in-app notice. Verify policy/date lock ordering and lifetime across commit,
rollback/unknown rollback, native JSON queries and ownership/CSRF over admitted HTTP.
Test same-date earliest slot, weekly/date override precedence, configured Sunday,
breaks/holidays/full dates, stale settings, cancellations restoring capacity, atomic
reschedule failure/success, elapsed completion/no_show, exact analytics/history and
safe replay. Rehearse migration repeat/read/rollback guards in disposable DB only.
Human admin/physical Android must verify calendar, official eligibility, date-only
review, approved confirmation/reference/location, permission/ownership, own history,
reschedule/cancel, blur/sign-out/lifecycle/network uncertainty and actual notices.
Real SMS/SMTP only after separate approved configuration; queued/accepted is not
delivery. Verify deduplication/uncertainty without retrying an unknown delivery.
Preserve original account/registration/document/cash/receipt/complaint behavior.
Use existing consolidated safety/cleanup gates; no older consumed lab is restarted.

'''
p=d/'CONSOLIDATED-ACCEPTANCE.txt';body=p.read_text(encoding='utf-8');assert not body.startswith('CURRENT FEATURE11');p.write_text(addendum+body,encoding='utf-8')
p=d/'APPOINTMENT-AUTOMATION-RESULTS.txt';body=p.read_text(encoding='utf-8').replace('2026-12-04\nSTATUS','2026-12-04/05\nSTATUS').replace('final-backend-r1','final-backend-r2');p.write_text(body,encoding='utf-8')
allowed=set('''backend/services/AppointmentWorkflowService.php
backend/controllers/AppointmentController.php
backend/services/SMSService.php
backend/routes/api.php
backend/schema.sql
backend/tests/AppointmentOfficialServiceTest.php
backend/tests/AppointmentCancellationAtomicityTest.php
backend/tests/AppointmentRejectionAtomicityTest.php
frontend/src/utils/appointmentWorkflow.js
frontend/src/pages/AppointmentSettings.jsx
frontend/src/pages/Appointments.jsx
frontend/src/pages/appointmentPolicy.js
frontend/src/pages/ServiceAnalytics.jsx
mobile/src/utils/appointmentWorkflow.ts
mobile/src/types/appointment.ts
mobile/src/screens/AppointmentScreen.tsx
mobile/src/screens/MyAppointmentsScreen.tsx
mobile/src/components/services/DatePickerModal.tsx
mobile/tests/appointmentWorkflow.test.cjs
mobile/tests/formsPhase4.test.cjs
mobile/tests/appointmentCancellationScreen.test.cjs
docs/MOBILE-UPLOAD-SCOPE.json
docs/MASTER-COMPLETION.csv
docs/ENGINEERING-REQUIREMENT-CLOSURE.csv
docs/MASTER-COMPLETION.txt
docs/CONSOLIDATED-ACCEPTANCE.txt'''.splitlines())
new=set('''backend/services/AppointmentSchedulePolicy.php
backend/services/AppointmentConfirmation.php
backend/tests/AppointmentAutomationTest.php
backend/tests/AppointmentReportingIntegrationTest.php
backend/migrations/appointments-no-show.sql
frontend/src/pages/AppointmentScheduleControls.jsx
frontend/src/pages/AppointmentReschedule.jsx
frontend/src/pages/AppointmentAutomation.race.test.jsx
mobile/src/components/services/AppointmentReschedule.tsx
mobile/tests/appointmentAutomation.test.cjs
tools/appointment-automation-checkpoint.py
tools/appointment-automation-checks.py
tools/appointment-automation-custody.py
tools/appointment-automation-finalize.py
docs/APPOINTMENT-AUTOMATION-RESULTS.txt
docs/APPOINTMENT-AUTOMATION-ACCEPTANCE.csv
docs/checkpoints/appointment-automation-before-20261204.zip'''.splitlines())
with zipfile.ZipFile(d/'checkpoints/appointment-automation-before-20261204.zip')as z:
 manifest=z.read('SHA256SUMS.txt');assert hashlib.sha256(manifest).hexdigest()==pin
 entries={p:digest for digest,p in(line.split('  ',1)for line in manifest.decode().splitlines())};assert len(entries)==2821
 changed=[p for p,digest in entries.items()if sha(r/p)!=digest];assert set(changed)<=allowed,repr(set(changed)-allowed)
 changes=[];diff=[]
 for p in sorted(set(changed)|new):
  changes.append({'path':p,'kind':'modified'if p in entries else'created','before_sha256':entries.get(p),'after_sha256':sha(r/p)})
  if p.endswith(('.php','.py','.jsx','.js','.ts','.tsx','.sql','.json','.txt','.csv')):
   old=z.read(p).decode('utf-8-sig')if p in entries else''
   diff.extend(difflib.unified_diff(old.splitlines(True),(r/p).read_text(encoding='utf-8-sig').splitlines(True),fromfile='before/'+p,tofile='after/'+p))
 (d/'APPOINTMENT-AUTOMATION-SOURCE.json').open('x',encoding='utf-8').write(json.dumps(changes,indent=2)+'\n')
 (d/'APPOINTMENT-AUTOMATION-SOURCE.diff').open('x',encoding='utf-8').write(''.join(diff))
 names=set(entries)|new|{'docs/APPOINTMENT-AUTOMATION-SOURCE.json','docs/APPOINTMENT-AUTOMATION-SOURCE.diff'}
 names.update(p.relative_to(r).as_posix()for p in out.rglob('*')if p.is_file())
 (r/'SHA256SUMS.txt').write_text(''.join(sha(r/p)+'  '+p+'\n'for p in sorted(names)),encoding='utf-8')
 for line in (r/'SHA256SUMS.txt').read_text().splitlines():
  digest,p=line.split('  ',1);assert sha(r/p)==digest,p
 print(json.dumps({'status':'PASS','baseline_entries':2821,'existing_modified':len(changed),'existing_unchanged':2821-len(changed),'unexpected_changes':0,'original_requirement_rows_preserved':93,'manifest_entries':len(names),'manifest_sha256':sha(r/'SHA256SUMS.txt'),'production':'NO-GO'}))
