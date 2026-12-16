"""Reconcile complaint engineering and seal the SAME candidate. No runtime operations."""
from pathlib import Path
import csv,difflib,hashlib,json,re,zipfile
r=Path(__file__).resolve().parents[1];d=r/'docs';out=d/'verification/complaint-automation-20261205-r1'
def sha(p):
 h=hashlib.sha256()
 with p.open('rb')as f:
  for b in iter(lambda:f.read(1048576),b''):h.update(b)
 return h.hexdigest()
pin='676e6b536a8c78d015186e65eb60c9178cbec2a618df58b71bca275f184cca7d'
assert sha(r/'SHA256SUMS.txt')==pin
assert not(d/'COMPLAINT-AUTOMATION-SOURCE.json').exists(),'PRESERVE_EXISTING_FINALIZATION'
for name in ['backend-r1.json','registration-r2.json','focused-r2.json','mobile-r1.json','admin-r3.json']:
 results=json.loads((out/name).read_text(encoding='utf-8'));assert results and all(v['exit_code']==0 for v in results),name
 for v in results:
  text=(out/v['output']).read_text(encoding='utf-8');assert not re.search(r'Fatal error:|Warning: Undefined|PHP Startup:|Uncaught',text),v['output']
assert '32 passed (32)'in(out/'admin-r3-mounted.txt').read_text(encoding='utf-8')
assert '# pass 477'in(out/'mobile-r1-tests.txt').read_text(encoding='utf-8')
for name in ['CUSTODY.json','UPLOAD-SCOPE.json']:assert json.loads((out/name).read_text(encoding='utf-8'))['status']=='PASS'
inventory=json.loads((d/'MOBILE-UPLOAD-SCOPE.json').read_text(encoding='utf-8'))
for f in inventory['inventory']:assert sha(r/'mobile'/f['path'])==f['sha256'],f['path']
def read(name):
 with(d/name).open(encoding='utf-8-sig',newline='')as f:
  reader=csv.DictReader(f);return reader.fieldnames,list(reader)
def write(name,fields,rows):
 with(d/name).open('w',encoding='utf-8',newline='')as f:
  w=csv.DictWriter(f,fieldnames=fields);w.writeheader();w.writerows(rows)
evidence='Complaint current: verification/complaint-automation-20261205-r1;145 focused memory SQL/security/actual image decoder checks;7 new reporting checks (313 including inherited306);6 related overlapping PHP suites;11 syntax;155 JSON+406 field-policy checks;28 selected mobile;477 full mobile;32 mounted admin+3 editor;TS/lint PASS. Native concurrency/HTTP/human browser/Android/SMS NOT TESTED.'
fields,rows=read('MASTER-COMPLETION.csv')
for row in rows:
 if row['module']!='08':continue
 row['completed_implementation']+=' CURRENT COMPLAINT AUTOMATION: same resident category/photo/retry flow now automatically received with reference/audit/atomic in-app notice; optional subject, verified owned profile; staff review/progress/reason/resolution/exception closure and owned response/history; legacy pending/rejected preserved. Existing audit-backed private SMS reservation pattern, default denied; actual status aggregates/resident receipt+response activity, current OroBot guidance; additive lifecycle migration prepared only.'
 row['actual_test_results']+=' '+evidence
 row['external_dependencies']+=' Complaints: authorized existing staff/case-handling/exception practices and approved emergency contacts; optional existing TextBee complaint-specific approval/expiry/config. No external complaint service required.'
 row['deferred_acceptance']+=' Complaints: additive native lifecycle migration, true same-key and staff races/commit faults, admitted HTTP auth/CSRF/multipart/evidence, human Chrome, physical Android privacy/lifecycle and actual SMS delivery remain NOT TESTED.'
 row['engineering_verdict']='REQUESTED COMPLAINT/F10/F11 LOCAL ENGINEERING AND OFFLINE CHECKS PASS; CONSOLIDATED GENUINE ACCEPTANCE OPEN; PRODUCTION NO-GO'
 row['exact_next_action']='Prepare final Feature13 consolidated integration using current complaint schema/scenarios and existing configuration gates. No lab/build/provider/deployment authorized by this checkpoint.'
write('MASTER-COMPLETION.csv',fields,rows)
fields,rows=read('ENGINEERING-REQUIREMENT-CLOSURE.csv');original=[(v['module'],v['requirement'],v['original_requirement'])for v in rows];assert len(rows)==93
for row in rows:
 if(row['module'],row['requirement'])!=('08','I06'):continue
 row['implementation_and_changes']+=' COMPLAINT CURRENT: automatic received/ref/timestamp/owned profile; mandatory actor-bound payload retry key, same existing complaint/audit/notification stores; staff review/progress/reason/resolution/closure, explicit exceptions and immutable terminal details; private own history/response/resolution, actual aggregates/activity, OroBot guidance; legacy records preserved. Existing appointment engineering unchanged.'
 row['test_evidence']+=' '+evidence
 row['remaining_coding']='Requested independent complaint workflow implemented/offline verified. No invented institution classifier, staff role or withdrawal route. Native/provider/device discoveries may require focused correction; other module/source-specific obligations remain.'
 row['external_dependency']+=' Complaints: authorized existing staff handling/exception/contact practices; optional existing TextBee allowance/private policy. No new external complaint platform or routine approval policy.'
 row['deferred_acceptance']+=' Current complaint native additive schema, concurrent actor/key/status locks and unknown outcomes; actual HTTP session/CSRF/upload/evidence; human admin and physical Android/screen protection; genuine SMS delivery not accepted.'
 row['verdict']='APPOINTMENT AND COMPLAINT LOCAL SOURCE/OFFLINE PASS; CONSOLIDATED GENUINE ACCEPTANCE NOT COMPLETE'
 row['next_action']='Use COMPLAINT-AUTOMATION-POLICY.txt/.csv plus existing appointment scenarios during separately authorized Feature13 consolidated campaign after prerequisite configuration.'
 row['runtime_connection']+=' ComplaintScreen/MyComplaints -> same authenticated complaint routes/controller -> ComplaintWorkflowService; owned protected evidence; same user_notifications/audit outbox, existing optional SMS transport and actual administrative aggregate/activity joins.'
 row['operational_state']='IMPLEMENTED AND PURE/SQLITE/MOUNTED/TYPE/LINT VERIFIED; NOT DEPLOYED'
 row['mock_dependency']='SQLite and fake provider/native primitives are not genuine MariaDB locking/HTTP/browser/Android/SMS proof. Inherited suites overlap.'
 row['disabled_state']+=' Complaint migration not applied; optional SMS default denied. No runtime service/build/upload or production change.'
 row['exact_completion_status']='FEATURE11 AND COMPLAINT AUTOMATION IMPLEMENTED LOCALLY; AUTHORIZED CONFIGURATION / CONSOLIDATED ACCEPTANCE OPEN'
 row['configuration_requirements']+=' COMPLAINT-AUTOMATION-POLICY.txt: no ordinary approval; prepared additive schema; existing admin authorization, approved public emergency contacts and optional complaint-sms.v1 private scope/expiry/switch.'
 row['institutional_dependencies']+=' Complaints: authorized staff handling/jurisdiction practices and approved official contact information; no allegation decision or official number fabricated.'
 row['remaining_classification']='Operational configuration, additive migration and deferred consolidated acceptance'
 row['owner_scope_clarification']+=' 2026-12-05: valid complaints automatically recorded/acknowledged; staff investigate/respond/resolve; receipt never verifies allegations; preserve all other original features.'
assert original==[(v['module'],v['requirement'],v['original_requirement'])for v in rows];write('ENGINEERING-REQUIREMENT-CLOSURE.csv',fields,rows)
prefix='''CURRENT COMPLAINT AUTOMATION -- 2026-12-05
Read COMPLAINT-AUTOMATION-RESULTS.txt, COMPLAINT-AUTOMATION-POLICY.txt and acceptance
CSV. Valid complaints are automatically received; staff handle/review/resolve and
close with reasons. Receipt does not verify allegations. Existing stores/roles,
private history/evidence, in-app events, aggregates and OroBot reused. Native
schema/concurrency/HTTP/human browser/Android/SMS NOT TESTED; production NO-GO.
Complaint engineering completed locally; next is separately scoped Feature13
consolidated integration/acceptance, not an automatic build/lab/deployment.
Original13 features/93 requirement identities and all other gates retained.

'''
p=d/'MASTER-COMPLETION.txt';body=p.read_text(encoding='utf-8');assert not body.startswith('CURRENT COMPLAINT AUTOMATION');p.write_text(prefix+body,encoding='utf-8')
p=d/'CONSOLIDATED-ACCEPTANCE.txt';body=p.read_text(encoding='utf-8');p.write_text('''CURRENT COMPLAINT / FEATURE13 CONSOLIDATED ADDENDUM -- 2026-12-05
Use COMPLAINT-AUTOMATION-POLICY.txt/.csv and current source. Include prepared
ComplaintLifecycleSchema explicit migration in the ONE disposable consolidated
schema rehearsal; preserve legacy pending/rejected. No migration/lab/build/provider
or production execution authorized by this addendum. Existing safety gates apply.
Test automatically received tracking reference/owned profile, same-key concurrency,
changed-payload409, commit/rollback/evidence faults, review/progress/reason/actual
resolution/exception closure, immutable terminal details and stale staff races.
Verify real HTTP auth/CSRF/strict JSON/multipart/private evidence ownership; human
admin/physical Android feedback/history/Manila dates/keyboard/photo/lifecycle and
existing sensitive-window protection; actual status SQL/cohort trends and private
resident receipt/response/status activity. In-app notice must commit atomically;
SMS reservation precedes transport and accepted != delivered. Real TextBee only
after separately authorized private complaint scope and spend allowance.
Historical pending->reject complaint-native expectations are not current tests.
Preserve current appointment/document/physical-cash/receipt/registration/OroBot flows,
originalAPK/one Expo project and genuine automatic registration acceptance gates.

'''+body,encoding='utf-8')
allowed=set('''backend/services/ComplaintWorkflowService.php
backend/services/ComplaintEvidenceService.php
backend/services/ResidentNotificationService.php
backend/services/SMSService.php
backend/services/RegistrationIntakeJson.php
backend/services/AdministrativeRecordService.php
backend/services/OroBotConversation.php
backend/controllers/ComplaintController.php
backend/schema.sql
frontend/src/utils/complaintWorkflow.js
frontend/src/utils/complaintWorkflow.test.mjs
frontend/src/pages/Complaints.jsx
frontend/src/pages/ServiceAnalytics.jsx
frontend/src/components/StatusBadge.jsx
mobile/src/screens/ComplaintScreen.tsx
mobile/src/screens/MyComplaintsScreen.tsx
mobile/src/utils/complaintWorkflow.ts
mobile/src/types/complaint.ts
mobile/src/utils/residentBadges.ts
mobile/src/theme/styles.ts
mobile/tests/formsPhase4.test.cjs
docs/MOBILE-UPLOAD-SCOPE.json
docs/MASTER-COMPLETION.csv
docs/ENGINEERING-REQUIREMENT-CLOSURE.csv
docs/MASTER-COMPLETION.txt
docs/CONSOLIDATED-ACCEPTANCE.txt'''.splitlines())
new=set('''backend/migrations/ComplaintLifecycleSchema.php
backend/tests/ComplaintAutomationTest.php
backend/tests/ComplaintReportingIntegrationTest.php
frontend/src/pages/Complaints.race.test.jsx
mobile/tests/complaintAutomation.test.cjs
docs/COMPLAINT-AUTOMATION-RESULTS.txt
docs/COMPLAINT-AUTOMATION-POLICY.txt
docs/COMPLAINT-AUTOMATION-ACCEPTANCE.csv
docs/checkpoints/complaint-automation-before-20261205.zip'''.splitlines())
new.update(p.relative_to(r).as_posix()for p in(r/'tools').glob('complaint-automation-*')if p.is_file())
with zipfile.ZipFile(d/'checkpoints/complaint-automation-before-20261205.zip')as z:
 manifest=z.read('SHA256SUMS.txt');assert hashlib.sha256(manifest).hexdigest()==pin
 entries={p:digest for digest,p in(line.split('  ',1)for line in manifest.decode('utf-8').splitlines())};assert len(entries)==3000
 changed=[p for p,digest in entries.items()if sha(r/p)!=digest];assert set(changed)<=allowed,repr(set(changed)-allowed)
 changes=[];diff=[]
 for p in sorted(set(changed)|new):
  changes.append({'path':p,'kind':'modified'if p in entries else'created','before_sha256':entries.get(p),'after_sha256':sha(r/p)})
  if p.endswith(('.php','.py','.tsx','.ts','.jsx','.js','.cjs','.mjs','.json','.txt','.csv')):
   old=z.read(p).decode('utf-8-sig')if p in entries and p in z.namelist()else''
   diff.extend(difflib.unified_diff(old.splitlines(True),(r/p).read_text(encoding='utf-8-sig').splitlines(True),fromfile='before/'+p,tofile='after/'+p))
 (d/'COMPLAINT-AUTOMATION-SOURCE.json').open('x',encoding='utf-8').write(json.dumps(changes,indent=2)+'\n')
 (d/'COMPLAINT-AUTOMATION-SOURCE.diff').open('x',encoding='utf-8').write(''.join(diff))
 names=set(entries)|new|{'docs/COMPLAINT-AUTOMATION-SOURCE.json','docs/COMPLAINT-AUTOMATION-SOURCE.diff'}
 names.update(p.relative_to(r).as_posix()for p in out.rglob('*')if p.is_file())
 (r/'SHA256SUMS.txt').write_text(''.join(sha(r/p)+'  '+p+'\n'for p in sorted(names)),encoding='utf-8')
 for line in(r/'SHA256SUMS.txt').read_text(encoding='utf-8').splitlines():
  digest,p=line.split('  ',1);assert sha(r/p)==digest,p
 print(json.dumps({'status':'PASS','baseline_entries':3000,'existing_modified':len(changed),'existing_unchanged':3000-len(changed),'unexpected_changes':0,'original_requirement_rows_preserved':93,'manifest_entries':len(names),'manifest_sha256':sha(r/'SHA256SUMS.txt'),'production':'NO-GO'}))
