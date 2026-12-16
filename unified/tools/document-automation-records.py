"""Reconcile current document rows only; preserve original scope and decisions."""
from pathlib import Path
import csv, hashlib, json

r=Path(__file__).resolve().parents[1]
d=r/'docs'
receipt=d/'verification/document-automation-20261204-r1/TRACKER-UPDATE.json'
if receipt.exists(): raise SystemExit('PRESERVE_EXISTING_TRACKER_RECEIPT')
def read(name):
    with (d/name).open(encoding='utf-8-sig',newline='') as f:
        reader=csv.DictReader(f);return reader.fieldnames,list(reader)
def write(name,header,rows):
    with (d/name).open('w',encoding='utf-8',newline='') as f:
        writer=csv.DictWriter(f,fieldnames=header);writer.writeheader();writer.writerows(rows)
evidence='CURRENT: docs/verification/document-automation-20261204-r1; 82 additional document checks (247 inherited total); 37 mounted admin;35 selected mobile; syntax/TS/lint PASS. Other regressions overlap. Native/browser/device/provider/print acceptance NOT TESTED.'
source={
'D01':'Exactly three canonical services retained; authenticated owned profile catalogue and original template assets included.',
'D02':'Existing purpose/five-business-field contract validated in server workflow; no client identity edits; idempotent submission, current fee/policy pins and one transactional decision.',
'D03':'DocumentResidentProfile plus owned catalogue/read-only Android display; policy/template-minimized immutable request information; existing authorized correction route described, not recreated.',
'D04':'Existing current fee UI/saved quote/owned physical cash receipts retained; automatic approval and ready/print do not require advance payment.',
'D05':'Stale fee/policy rejects; saved identity/business/fee snapshots retained; changed current context prevents stale eligibility/preparation.',
'D06':'Existing pending->approved->ready_for_pickup->released states; automatic decision distinct from issuance; staff approval attribution not fabricated; default preparation queue includes approved.',
'D07':'DocumentWorkflowService.create invokes DocumentEligibilityService.onSubmission; approved private stored-fact predicates + every supporting requirement; safe pending/ineligible/manual outcomes; signed-source exceptional path preserved.',
'D08':'Original three templates copied with provenance; actual synthetic PDFs use saved fields and Manila date; runtime same-byte/signatory/status admission and legibility guards retained; print before pickup payment.',
'D09':'Actual pickup proof/payment remain release-only gates; explicit separate mandatory processing proof honored; zero saved fee needs no cash/receipt; historical snapshots never reconstructed.',
'D10':'Admin preparation/details/preview/print + saved applicant display; mobile actual decision messaging; atomic existing audit/in-app pickup outbox, reserved once post-commit TextBee dispatch and truthful unconfirmed/unknown status.'}
header,rows=read('ENGINEERING-REQUIREMENT-CLOSURE.csv')
original=[(v['module'],v['requirement'],v['original_requirement']) for v in rows]
for row in rows:
    if row['module']=='02' and row['requirement'] in source:
        row['implementation_and_changes']=source[row['requirement']]
        row['test_evidence']=evidence
        row['remaining_coding']='Actual source-specific eligibility connector/rule extensions only if required by the institution\'s supplied specification; no real producer assumed. Remaining configuration/acceptance listed in DOCUMENT-AUTOMATION-POLICY.txt.'
        row['external_dependency']='Approved actual service requirements/eligibility evidence, prices, processing/pickup/representative rules, template/signatory/ref metadata; authorized existing TextBee config. No online payment or external payment ledger required.'
        row['deferred_acceptance']='Combined MariaDB/HTTP/concurrency; human Chrome/physical Android; actual document print; actual physical cash/receipt/release and genuine SMS.'
        row['verdict']='LOCAL IMPLEMENTATION AND SYNTHETIC TESTS PASS; REAL POLICY/CONFIGURATION AND CONSOLIDATED ACCEPTANCE OPEN'
        row['next_action']='Complete existing SERVICE-FISCAL-CONFIGURATION.csv using DOCUMENT-AUTOMATION-POLICY.txt; no release or new lab started.'
        row['owner_scope_clarification']='2026-12-04: ordinary eligible request automatically approved at submission; saved verified information reused; staff prepare/print/pickup verify/collect physical cash/release; exactly original3 services.'
        row['runtime_connection']='Submission/controller/domain/status/queue/PDF/mobile/admin composition implemented locally; actual admitted native HTTP/browser/device/provider path remains unaccepted.'
        row['operational_state']='SOURCE + IN-MEMORY SYNTHETIC FLOW PASS; NOT PRODUCTION-OPERATIONAL EVIDENCE'
        row['exact_completion_status']='IMPLEMENTED LOCALLY; APPROVED POLICY AND GENUINE ACCEPTANCE NOT COMPLETE'
assert [(v['module'],v['requirement'],v['original_requirement']) for v in rows]==original
assert len(rows)==93
write('ENGINEERING-REQUIREMENT-CLOSURE.csv',header,rows)
header,rows=read('MASTER-COMPLETION.csv')
for row in rows:
    if row['module'] in ['02','03','04','08']:
        if row['module']=='02': row['completed_implementation']=' '.join(source.values())
        else: row['completed_implementation']+=' Document automation: approved request preparation no longer requires advance cash; existing requester, owned physical receipt and release checks retained. Same server/client document flow, no parallel system.'
        row['actual_test_results']=evidence
        row['exact_next_action']='Obtain DOCUMENT-AUTOMATION-POLICY.txt inputs through existing SERVICE-FISCAL-CONFIGURATION.csv; preserve all other deferred consolidated acceptance gates.'
        row['engineering_verdict']='DOCUMENT FLOW OFFLINE PASS; SOURCE-SPECIFIC CONFIGURATION/GENUINE ACCEPTANCE OPEN; PRODUCTION NO-GO'
        if row['module']=='02':
            row['remaining_coding_requirements']='No further independent document gap identified in this change. Actual non-stored eligibility source/unsupported rule connector requires an approved source specification; no generic adapter is called a genuine producer.'
            row['external_dependencies']='Actual approved service rules/evidence, processing/pickup policy, prices, signatory/template/required-reference rules, TextBee private authorization/config. No new payment provider or external ledger.'
write('MASTER-COMPLETION.csv',header,rows)
header,rows=read('SERVICE-FISCAL-CONFIGURATION.csv')
for row in rows:
    row['automatic_eligibility_source_rules']='Approved private automatic_rules stored-facts.v1 with every supporting requirement mapped to authoritative existing facts, or actual institution source/protocol and any needed connector. No KYC-only business/indigency assumption.'
    row['processing_attendance_and_proof_codes']='Explicit processing_required flag. False permits ordinary server-approved preparation; true still requires separate approved processing proof. Automatic eligibility never silently waives a required proof.'
    row['status_print_release_rules']='Eligible auto approval at submission; existing approved/ready/released status model. Preparation/print before physical pickup payment; actual requester/payment guards at release. No official issuance authority inferred.'
write('SERVICE-FISCAL-CONFIGURATION.csv',header,rows)
for name in ['CONSOLIDATED-ACCEPTANCE.txt','FUNCTIONAL-EXTERNAL-APPROVAL-PACKAGE.txt']:
    path=d/name;prefix='CURRENT DOCUMENT AUTOMATION: DOCUMENT-AUTOMATION-RESULTS.txt and DOCUMENT-AUTOMATION-POLICY.txt.\nOrdinary eligible approval runs at submission; physical payment stays at pickup.\nApproved service rules/signatories/SMS and combined genuine acceptance remain open.\nNo extra online-payment provider, release, RAM check or lab is authorized here.\n\n'
    body=path.read_text(encoding='utf-8');assert not body.startswith('CURRENT DOCUMENT AUTOMATION:');path.write_text(prefix+body,encoding='utf-8')
scope=json.loads((d/'MOBILE-UPLOAD-SCOPE.json').read_text())
assert scope['files']==len(scope['inventory'])==218
for item in scope['inventory']:
    p=r/'mobile'/item['path'];item['bytes']=p.stat().st_size;item['sha256']=hashlib.sha256(p.read_bytes()).hexdigest()
scope['bytes']=sum(v['bytes'] for v in scope['inventory'])
(d/'MOBILE-UPLOAD-SCOPE.json').write_text(json.dumps(scope,indent=2)+'\n',encoding='utf-8')
receipt.open('x',encoding='utf-8').write(json.dumps({'status':'PASS','original_requirement_rows_preserved':93,'modules_updated':['02','03','04','08'],'existing_scope_only':True,'D02_D04_decisions_changed':False,'upload_inventory_files':218,'uploaded':False},indent=2)+'\n')
print('DOCUMENT_AUTOMATION_TRACKERS_UPDATED_NO_UPLOAD_NO_DEPLOYMENT')
