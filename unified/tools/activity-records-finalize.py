"""Reconcile original Feature04/08 records and seal source/evidence only."""
from pathlib import Path
import csv,difflib,hashlib,io,json,re,zipfile
r=Path(__file__).resolve().parents[1];d=r/'docs';out=d/'verification/activity-records-20261204-r1'
def sha(p):
 h=hashlib.sha256()
 with p.open('rb')as f:
  for b in iter(lambda:f.read(1048576),b''):h.update(b)
 return h.hexdigest()
pin='aa476511da34f0998224029d065f7d2d4b383faf6d11146bda7da02b08c42e4f'
assert sha(r/'SHA256SUMS.txt')==pin
assert not (d/'ACTIVITY-RECORDS-SOURCE.json').exists(),'PRESERVE_EXISTING_FINALIZATION'
for filename in ['php-r3.json','admin-r5.json']:
 results=json.loads((out/filename).read_text());assert results and all(v['exit_code']==0 for v in results),filename
 for entry in results:
  body=(out/entry['output']).read_text(encoding='utf-8');assert not re.search(r'Fatal error:|Warning: Undefined|Uncaught|[1-9] errors?\b',body),entry['output']
assert json.loads((out/'CUSTODY.json').read_text())['status']=='PASS'
def read(name):
 with (d/name).open(encoding='utf-8-sig',newline='')as f:
  reader=csv.DictReader(f);return reader.fieldnames,list(reader)
def write(name,fields,rows):
 with (d/name).open('w',encoding='utf-8',newline='')as f:
  w=csv.DictWriter(f,fieldnames=fields);w.writeheader();w.writerows(rows)
evidence='CURRENT: verification/activity-records-20261204-r1;59 new SQLite read-model checks (306 including247 inherited);49 mounted admin tests;9 PHP syntax checks and changed admin lint PASS. Native MariaDB/HTTP/real-browser/print NOT TESTED.'
fields,rows=read('MASTER-COMPLETION.csv')
for row in rows:
 if row['module'] not in ['05','08']:continue
 if row['module']=='05':row['completed_implementation']='Original Feature04: actual main Dashboard now uses consistent server aggregate snapshots, current stock/backlog versus Manila event cohorts, distinct linked verified-active accounts excluding disabled demo, documents/audit-only automatic approvals, physical cash versus expected/unpaid/free/refund/void, appointments/complaints, existing schedule API, charts/filters/refresh/print/errors. No capped-list statistics or external analytics.'
 else:row['completed_implementation']+=' Original Feature08: whitelisted consolidated resident profile/activity sources and paginated owned transaction/receipt/reversal history; account versus recorded activation distinction; masterlist purok and filtered official XLSX; privacy and existing corrections preserved.'
 row['actual_test_results']=evidence
 row['engineering_verdict']='FEATURE04/08 REQUESTED READ-MODEL ENGINEERING COMPLETE LOCALLY; CONSOLIDATED ACCEPTANCE OPEN; PRODUCTION NO-GO'
 row['exact_next_action']='Include ACTIVITY-RECORDS-RESULTS.txt and ACTIVITY-RECORDS-DEFINITIONS.csv in the existing separately approved consolidated acceptance campaign. Do not start a lab/build/provider/release automatically.'
 if row['module']=='05':
  row['remaining_coding_requirements']='No further independent coding identified for original Feature04 statistics or Feature08 administrative read models. Actual source-specific registration/service-policy engineering remains separately documented, not falsely completed.'
  row['external_dependencies']='Existing authorized administrator assignments, genuine data integrity/corrections and existing records/privacy policies. No new analytics account, provider or payment service required.'
 row['deferred_acceptance']='MariaDB SQL/read-only snapshot/concurrent updates/index EXPLAIN; admitted HTTP authorization/session; human Chrome chart/filter/search/export/print; existing Android-owned receipt/record integration. No live acceptance in this task.'
write('MASTER-COMPLETION.csv',fields,rows)
fields,rows=read('ENGINEERING-REQUIREMENT-CLOSURE.csv');original=[(v['module'],v['requirement'],v['original_requirement'])for v in rows]
mapping={'A01':'AdministrativeAnalytics: current registration backlog and separate created-account/intake cohorts; recorded activation read model, never inferred from a verified flag.',
'A02':'Distinct linked-account counts, verified-active plus masterlist checks and disabled-demo exclusion; current purok stock, pending/unlinked current rows; whitelisted ResidentRecords view.',
'A03':'Actual main Dashboard server aggregates; document status/type/audit-only automatic approval, appointment/complaint cohorts and recorded history; existing day availability API; Recharts and exact values.',
'A04':'Saved quote versus unpaid/free/unknown/not-due; audited owned physical CASH receipts, independent event-date refund/void/net, receipt cohort retained and no duplicate counting.',
'A05':'Same consistent read snapshot; inclusive Manila dates/half-open UTC; all selected document/resident/purok/payment scopes; current-stock versus period labels; day/week/month trends and print filters.',
'A06':'Verified admin-only aggregates; current resident/transaction owner checks; parameterized bounded search/pages; empty versus failed/malformed snapshots; cancelled/late response retirement and native read rollback.'}
for row in rows:
 if row['module']=='05' and row['requirement'] in mapping:
  row['implementation_and_changes']=mapping[row['requirement']];row['test_evidence']=evidence
  row['remaining_coding']='None identified for the requested internal read-model scope; genuine/native/browser operational acceptance remains separate.'
  row['external_dependency']='Existing data quality/authorized staff and privacy access assignments; no new external analytics/payment service.'
  row['deferred_acceptance']='MariaDB SQL/index/read consistency/concurrency/HTTP and human Chrome/print acceptance NOT TESTED.'
  row['verdict']='IMPLEMENTED AND OFFLINE VERIFIED; GENUINE CONSOLIDATED ACCEPTANCE NOT COMPLETE'
  row['next_action']='Existing consolidated campaign after its prerequisites and separate approval.'
  row['runtime_connection']='Existing /dashboard and ServiceAnalytics -> authenticated /admin/services/analytics -> consistent UnifiedAnalytics + AdministrativeAnalytics; existing records table relations.'
  row['operational_state']='SOURCE + IN-MEMORY SQLITE + MOUNTED UI PASS; NOT A CLAIM OF NATIVE OR PRODUCTION ACCEPTANCE'
  row['exact_completion_status']='FEATURE04 INDEPENDENT CODING COMPLETE LOCALLY; ACCEPTANCE OPEN'
  row['configuration_requirements']='Existing authorized administrator accounts and actual preserved records. No additional external analytics configuration.'
  row['owner_scope_clarification']='2026-12-04 original Feature04 and Feature08 directive; no invasive tracking or new external services.'
 elif row['module']=='08' and row['requirement'] in ['I04','I05','I06']:
  row['implementation_and_changes']+=' Original Feature08: existing relation-backed resident/activity/owned transaction read views; original Feature04 consistent aggregate Dashboard; no appointment/complaint business rewrite.'
  row['test_evidence']=evidence
  row['owner_scope_clarification']='Original Feature04/08 local read-model completion; other module/source/provider requirements retained.'
assert len(rows)==93 and original==[(v['module'],v['requirement'],v['original_requirement'])for v in rows]
write('ENGINEERING-REQUIREMENT-CLOSURE.csv',fields,rows)
definitions=[
 ['Total resident records','Current filtered stock','residents','Count actual masterlist rows, not census people or app usage.'],
 ['Registered residents','Current filtered stock','residents + users','Distinct linked resident account IDs; repeated masterlist links do not inflate people.'],
 ['Verified active residents','Current filtered stock','residents + users','Distinct verified resident accounts plus verified active masterlist; existing disabled @demo.invalid namespace excluded.'],
 ['Pending/correction/manual review backlog','Current filtered stock','users + registration_intakes','Pending submitted resident accounts and exact correction_requested/admin_review intake states; not period-created drafts or historical activation.'],
 ['New accounts/intakes/masterlist','Created in selected inclusive Manila dates','users/registration_intakes/residents.created_at','Current states of records created within half-open converted UTC range. Resident accounts exclude staff.'],
 ['Document total/status/types','Requests created in selected period','document_requests','One request once, grouped by current existing status/type; supported types explicitly zero if absent; historical types not invented as new services.'],
 ['Automatic approval','Requests created in selected period','document_requests + admin_action_audit_logs','Distinct requests with retained server_owned_eligibility approval audit, independent of later release. Approved status alone is insufficient.'],
 ['Preparation','Requests created in selected period','document_requests.status','approved + in_progress; no assertion of issuance/release.'],
 ['Ready/released','Requests created in selected period','document_requests.status','Current ready_for_pickup/released; no cancelled document enum exists.'],
 ['Quoted expected fees','Requests created in selected period','document_request_fees','Original saved quote sum including rejected history, not collected revenue or a receivable total; null fee stays unknown.'],
 ['Unpaid due/free/not due','Requests created in selected period, current settlement','saved fee + owned receipts/events','Free zero fees and rejected uncollected requests excluded from unpaid due. Paid/refunded/voided current receipt states remain distinct.'],
 ['Physical cash recorded','Collection recorded in selected period','owned CASH document_receipts + physical_cash_received audit','Positive/zero stored values only from matching owned receipt and actual collection audit; imported/other recorded receipts not falsely physical cash.'],
 ['Refund/void/net','Reversal recorded in selected period','document_receipt_events joined original audited CASH receipt','Independent of original receipt date; subtract full original amount once per unique reversal. Net can be negative. Not an official treasury/fiscal statement.'],
 ['Digital receipts','Receipt created in selected period','owned document_receipts','All existing recorded receipt methods, separate from current actual physical cash and not fabricated fiscal series.'],
 ['Appointments/complaints','Created in selected period','appointments/complaints','Current exact stored status groups. Rejected/cancelled use existing domain values; no new lifecycle state.'],
 ['Upcoming appointments','Scheduled date within selected range relative to today Manila','appointments.appointment_date','Pending/approved scheduled today or later; separate from creation-period counts.'],
 ['Available/occupied slots','Explicit single scheduled date','existing /appointment/availability','Actual existing scheduling rules. Available count and occupied bookings are separate; elapsed/closed slots not inferred occupied. No booking logic changed.'],
 ['Trends','Selected Manila dates','grouped aggregate queries','Daily authoritative rows, zero-fill only after successful complete query, Monday weeks/monthly buckets; gross physical collection chart excludes reversal bars and is labelled gross.'],
 ['Resident activity','Source recorded/created timestamp in selected period','existing record tables, verification timeline, operations, status/finance/admin audit','record_snapshot versus recorded_event explicit; missing/deleted histories never reconstructed; no OTP/biometric/complaint content/raw audit export.'],
 ['Transaction history','Request created in selected period','existing request/fee/owned receipt/reversal/staff','Original fee/version plus current payment/receipt/reversal/release. Authenticated owner restriction always applies to resident access. Limit100/page.'],
 ['Purok/resident filters','All sections where a linked masterlist supports scope','resident relation','Current stock and cohorts distinct. Unlinked intakes cannot be assigned a guessed purok. Document/payment filters apply to document/financial sections only.'],
 ['Official XLSX','Current eligible official rows','existing MasterlistExportService','Original active + approved source restrictions preserved. Name/contact/address/status/purok filters; account-association screen filter does not widen official export.'],
 ['Deleted/unsupported/missing data','All read models','actual retained sources','No reconstructed historical record or fake cancellation. Missing required table/contract is an error, never a successful zero report.'],
]
write('ACTIVITY-RECORDS-DEFINITIONS.csv',['statistic','scope','source','exact_definition'],[dict(zip(['statistic','scope','source','exact_definition'],v))for v in definitions])
path=d/'CONSOLIDATED-ACCEPTANCE.txt';body=path.read_text(encoding='utf-8');prefix='CURRENT FEATURE04/08: ACTIVITY-RECORDS-RESULTS.txt and ACTIVITY-RECORDS-DEFINITIONS.csv.\nServer Dashboard/record views are offline verified. Native SQL, actual HTTP/Chrome/print\nand coordinated acceptance remain separately gated; no new session authorized.\n\n';assert not body.startswith('CURRENT FEATURE04/08:');path.write_text(prefix+body,encoding='utf-8')
allowed={'backend/services/UnifiedAnalytics.php','backend/controllers/UnifiedServicesController.php','backend/controllers/ResidentController.php','backend/controllers/MasterlistExportController.php','backend/services/MasterlistExportService.php','backend/routes/api.php','frontend/src/pages/Dashboard.jsx','frontend/src/pages/ServiceAnalytics.jsx','frontend/src/pages/Residents.jsx','frontend/src/pages/ServiceAnalytics.race.test.jsx','frontend/src/pages/DefenseDashboard.race.test.jsx','docs/MASTER-COMPLETION.csv','docs/ENGINEERING-REQUIREMENT-CLOSURE.csv','docs/CONSOLIDATED-ACCEPTANCE.txt'}
new={'backend/services/AdministrativeAnalytics.php','backend/services/AdministrativeRecordService.php','backend/tests/AdministrativeRecordsTest.php','frontend/src/pages/DashboardNotices.jsx','frontend/src/pages/reportingPeriod.js','frontend/src/admin/residents/ResidentRecords.jsx','frontend/src/admin/residents/ResidentRecords.race.test.jsx','frontend/src/test/analyticsFixture.js','tools/activity-records-checkpoint.py','tools/activity-records-checks.py','tools/activity-records-custody.py','tools/activity-records-finalize.py','docs/ACTIVITY-RECORDS-RESULTS.txt','docs/ACTIVITY-RECORDS-DEFINITIONS.csv','docs/checkpoints/activity-records-before-20261204.zip'}
with zipfile.ZipFile(d/'checkpoints/activity-records-before-20261204.zip')as z:
 manifest=z.read('SHA256SUMS.txt');assert hashlib.sha256(manifest).hexdigest()==pin
 entries={path:digest for digest,path in(line.split('  ',1)for line in manifest.decode().splitlines())};assert len(entries)==2738
 changed=[p for p,digest in entries.items()if sha(r/p)!=digest];assert set(changed)<=allowed,repr(set(changed)-allowed)
 changes=[];diff=[]
 for p in sorted(set(changed)|new):
  changes.append({'path':p,'kind':'modified'if p in entries else'created','before_sha256':entries.get(p),'after_sha256':sha(r/p)})
  if p.endswith(('.php','.py','.jsx','.js','.json','.txt','.csv')):
   old=z.read(p).decode('utf-8-sig')if p in entries else''
   diff.extend(difflib.unified_diff(old.splitlines(True),(r/p).read_text(encoding='utf-8-sig').splitlines(True),fromfile='before/'+p,tofile='after/'+p))
 (d/'ACTIVITY-RECORDS-SOURCE.json').open('x',encoding='utf-8').write(json.dumps(changes,indent=2)+'\n')
 (d/'ACTIVITY-RECORDS-SOURCE.diff').open('x',encoding='utf-8').write(''.join(diff))
 names=set(entries)|new|{'docs/ACTIVITY-RECORDS-SOURCE.json','docs/ACTIVITY-RECORDS-SOURCE.diff'}
 names.update(p.relative_to(r).as_posix()for p in out.rglob('*')if p.is_file())
 (r/'SHA256SUMS.txt').write_text(''.join(sha(r/p)+'  '+p+'\n'for p in sorted(names)),encoding='utf-8')
 for line in (r/'SHA256SUMS.txt').read_text().splitlines():
  digest,p=line.split('  ',1);assert sha(r/p)==digest,p
 print(json.dumps({'status':'PASS','baseline_entries':2738,'existing_modified':len(changed),'existing_unchanged':2738-len(changed),'unexpected_changes':0,'original_requirement_rows_preserved':93,'manifest_entries':len(names),'manifest_sha256':sha(r/'SHA256SUMS.txt'),'production':'NO-GO'}))
