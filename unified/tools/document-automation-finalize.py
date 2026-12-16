"""Verify scope, preserve source diff and seal this same unified candidate.
No services, database access, network, provider, build or upload.
"""
from pathlib import Path
import difflib, hashlib, json, re, sys, zipfile

r=Path(__file__).resolve().parents[1]
out=r/'docs/verification/document-automation-20261204-r1'
archive=r/'docs/checkpoints/document-automation-before-20261204.zip'
pin='1b76ad9fa6c68a23aca39b862d96d184904a55b61bca754ac467e0ee4f2c94da'
def sha(p):
    h=hashlib.sha256()
    with p.open('rb') as f:
        for b in iter(lambda:f.read(1048576),b''):h.update(b)
    return h.hexdigest()
allowed={
 'backend/controllers/DocumentController.php','backend/services/DocumentComplianceService.php','backend/services/DocumentEligibilityService.php',
 'backend/services/DocumentQueueService.php','backend/services/DocumentServiceCatalog.php','backend/services/DocumentServicePolicy.php',
 'backend/services/DocumentWorkflowService.php','backend/services/SMSService.php','backend/tests/DocumentComplianceTest.php',
 'frontend/src/admin/documents/DocumentQueue.jsx','frontend/src/admin/documents/DocumentDetailModal.jsx','frontend/src/pages/DocumentFinance.jsx',
 'mobile/src/screens/RequestDocumentScreen.tsx','mobile/src/types/document.ts','mobile/tests/documentNavigation.test.cjs',
 'docs/MASTER-COMPLETION.csv','docs/ENGINEERING-REQUIREMENT-CLOSURE.csv','docs/SERVICE-FISCAL-CONFIGURATION.csv',
 'docs/CONSOLIDATED-ACCEPTANCE.txt','docs/FUNCTIONAL-EXTERNAL-APPROVAL-PACKAGE.txt','docs/MOBILE-UPLOAD-SCOPE.json'}
new={
 'backend/services/DocumentResidentProfile.php','backend/services/DocumentPolicyEligibilitySource.php','backend/services/DocumentPickupNotification.php',
 'backend/tests/DocumentAutomationTest.php','frontend/src/admin/documents/DocumentAutomation.race.test.jsx',
 'backend/templates/barangay-business-clearance.pdf','backend/templates/certification.pdf','backend/templates/certificate-of-indigency.pdf',
 'tools/document-automation-checks.py','tools/document-template-assets.py','tools/document-automation-custody.py',
 'tools/document-automation-records.py','tools/document-automation-finalize.py','docs/DOCUMENT-AUTOMATION-RESULTS.txt',
 'docs/DOCUMENT-AUTOMATION-POLICY.txt','docs/checkpoints/document-automation-before-20261204.zip'}
with zipfile.ZipFile(archive) as z:
    before=z.read('SHA256SUMS.txt');assert hashlib.sha256(before).hexdigest()==pin
    entries=dict((name,digest) for digest,name in (line.split('  ',1) for line in before.decode().splitlines()))
    assert len(entries)==2556
    modified=[p for p,h in entries.items() if sha(r/p)!=h]
    assert set(modified)<=allowed, 'UNEXPECTED_CHANGED_PATHS: '+repr(set(modified)-allowed)
    for name in ['php-r6.json','admin-r2.json','mobile-r2.json']:
        results=json.loads((out/name).read_text());assert results and all(v['exit_code']==0 for v in results),name
        for item in results:
            body=(out/item['output']).read_text(encoding='utf-8')
            assert not re.search(r'Fatal error:|Warning: Undefined|Uncaught|not ok [0-9]',body),item['output']
    assert json.loads((out/'CUSTODY.json').read_text())['status']=='PASS'
    changes=[];diff=[]
    for name in sorted(set(modified)|new):
        path=r/name;assert path.is_file(),name
        old=z.read(name) if name in entries and name in z.namelist() else None
        changes.append({'path':name,'kind':'modified' if name in entries else 'created','before_sha256':entries.get(name),'after_sha256':sha(path)})
        if name.endswith(('.php','.jsx','.tsx','.ts','.cjs','.py','.csv','.txt','.json')):
            oldtext=old.decode('utf-8-sig') if old is not None else ''
            diff.extend(difflib.unified_diff(oldtext.splitlines(True),path.read_text(encoding='utf-8-sig').splitlines(True),fromfile='before/'+name,tofile='after/'+name))
    source=r/'docs/DOCUMENT-AUTOMATION-SOURCE.json';patch=r/'docs/DOCUMENT-AUTOMATION-SOURCE.diff'
    if source.exists() or patch.exists():raise SystemExit('PRESERVE_EXISTING_SOURCE_REPORT')
    source.open('x',encoding='utf-8').write(json.dumps(changes,indent=2)+'\n')
    patch.open('x',encoding='utf-8').write(''.join(diff))
    names=set(entries)|new|{'docs/DOCUMENT-AUTOMATION-SOURCE.json','docs/DOCUMENT-AUTOMATION-SOURCE.diff'}
    names.update(p.relative_to(r).as_posix() for p in out.rglob('*') if p.is_file())
    manifest=r/'SHA256SUMS.txt'
    assert sha(manifest)==pin,'Accepted manifest changed before final sealing'
    manifest.write_text(''.join(sha(r/name)+'  '+name+'\n' for name in sorted(names)),encoding='utf-8')
    for line in manifest.read_text().splitlines():
        digest,name=line.split('  ',1);assert sha(r/name)==digest,name
    print(json.dumps({'status':'PASS','baseline_entries':2556,'existing_files_modified':len(modified),'existing_files_unchanged':2556-len(modified),
        'manifest_entries':len(names),'manifest_sha256':sha(manifest),'unexpected_changes':0,'historical_evidence_unchanged':True,'production':'NO-GO'}))
