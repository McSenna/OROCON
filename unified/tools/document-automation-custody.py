"""Read-only protected evidence and original-source verification; new local report."""
from pathlib import Path
import csv, hashlib, io, json, subprocess, sys, zipfile

r=Path(__file__).resolve().parents[1]
out=r/'docs/verification/document-automation-20261204-r1/CUSTODY.json'
if out.exists(): raise SystemExit('PRESERVE_EXISTING_CUSTODY')
def sha(p):
    h=hashlib.sha256()
    with p.open('rb') as f:
        for b in iter(lambda:f.read(1048576),b''): h.update(b)
    return h.hexdigest()
repo=r.parents[2]
packages=[]
for name,pin,count in [
    ('automatic-approval-20261202-r1','a75bde48173fff862d4e586653e21165292c8e971f75b079236816f828148990',70),
    ('registration-completion-20261202-r1','a6fee95cace4cbf29d1e8241b3abc4e5159ec24bcc8c7c3193a41a47d25c6e82',267),
    ('eas-module01b-existing-project-20261202-r1','7d727d9800f39e60c54bb954eba9d84a2b6b1e8004e627134143bb5cef56a416',442)]:
    manifest=r.parent/name/'SHA256SUMS.txt';assert sha(manifest)==pin
    rows=manifest.read_text().splitlines();assert len(rows)==count
    for line in rows:
        digest,path=line.split('  ',1);assert (repo/path).resolve().is_relative_to(repo) and sha(repo/path)==digest,path
    packages.append({'name':name,'entries':count,'status':'PASS'})
sys.path.insert(0,str(r.parent/'tools'))
from NativeAcceptanceCheckpoint import protected
safety=protected()  # hashes only, never execute the native harness main()
status=subprocess.run(['git','--no-optional-locks','-c','core.fsmonitor=false','status','--porcelain=v1','--untracked-files=no'],cwd=repo,capture_output=True,text=True,timeout=90,check=True)
assert status.stdout==(r.parent/'automatic-approval-20261202-r1/GIT-AFTER.txt').read_text(),'Original tracked tree changed'
with zipfile.ZipFile(r/'docs/checkpoints/document-automation-before-20261204.zip') as z:
    before=list(csv.DictReader(io.StringIO(z.read('docs/ORIGINAL-PLAN-DECISIONS.csv').decode('utf-8-sig'))))
after=list(csv.DictReader((r/'docs/ORIGINAL-PLAN-DECISIONS.csv').open(encoding='utf-8')))
assert [v for v in before if v['identifier'].startswith(('D02','D04'))]==[v for v in after if v['identifier'].startswith(('D02','D04'))]
assert sha(r/'mobile/package-lock.json')=='3a3a5800492c12fd13926b99e6575c77e1b63ca321ce66299e030b04f4aad15c'
templates=json.loads((out.parent/'TEMPLATE-PROVENANCE.json').read_text())
for t in templates: assert sha(Path(t['source']))==t['sha256']==sha(r/t['candidate'])
report={'status':'PASS','packages':packages,'protected':safety,'original_tracked_tree_unchanged':True,'D02_D04_unchanged':True,'SDK54_lock_unchanged':True,'original_template_bytes_unchanged':True,'services_started':0,'main_XAMPP_database_connections':0,'production_operations':0}
out.open('x',encoding='utf-8').write(json.dumps(report,indent=2)+'\n')
print(json.dumps(report))
