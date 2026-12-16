"""Read-only protected custody check, with a new exclusive local receipt."""
from pathlib import Path
import sys,json,hashlib,subprocess
r=Path(__file__).resolve().parents[1];work=r.parent;repo=work.parents[1]
name=sys.argv[1] if len(sys.argv)==2 else 'CUSTODY-gap-20261204.json'
assert name in ['CUSTODY-gap-20261204.json','CUSTODY-gap-authorized-20261204.json']
dest=r/'docs/verification'/name
assert not dest.exists(),'PRESERVE_EXISTING_RECEIPT'
def sha(p):
    h=hashlib.sha256()
    with p.open('rb') as f:
        for b in iter(lambda:f.read(1048576),b''): h.update(b)
    return h.hexdigest()
report={'status':'UNVERIFIED','packages':[],'services_started':0,'database_connections':0,'production_operations':False}
try:
    for folder,pin,count in [('automatic-approval-20261202-r1','a75bde48173fff862d4e586653e21165292c8e971f75b079236816f828148990',70),('registration-completion-20261202-r1','a6fee95cace4cbf29d1e8241b3abc4e5159ec24bcc8c7c3193a41a47d25c6e82',267),('eas-module01b-existing-project-20261202-r1','7d727d9800f39e60c54bb954eba9d84a2b6b1e8004e627134143bb5cef56a416',442)]:
        manifest=work/folder/'SHA256SUMS.txt';assert sha(manifest)==pin
        lines=manifest.read_text(encoding='utf-8').splitlines();assert len(lines)==count
        for line in lines:
            digest,name=line.split('  ',1);p=repo/name
            assert p.resolve().is_relative_to(repo.resolve()) and sha(p)==digest,name
        report['packages'].append({'name':folder,'entries':count,'status':'PASS'})
    sys.path.insert(0,str(work/'tools'))
    from NativeAcceptanceCheckpoint import protected
    report['protected']=protected()
    state=subprocess.run(['git','--no-optional-locks','-c','core.fsmonitor=false','status','--porcelain=v1','--untracked-files=no'],cwd=repo,capture_output=True,text=True,timeout=90,check=True)
    report['tracked_git_status_unchanged']=state.stdout==(work/'automatic-approval-20261202-r1/GIT-AFTER.txt').read_text()
    assert report['tracked_git_status_unchanged']
    assert sha(r/'mobile/package-lock.json')=='3a3a5800492c12fd13926b99e6575c77e1b63ca321ce66299e030b04f4aad15c'
    report['mobile_lock_unchanged']=True;report['status']='PASS'
except Exception as e:
    report['status']='BLOCKED';report['error_type']=type(e).__name__
    report['safe_condition']='Protected read or hash verification unavailable; no protected file modified.'
with dest.open('x',encoding='utf-8') as f: f.write(json.dumps(report,indent=2)+'\n')
print(json.dumps(report),flush=True)
raise SystemExit(0 if report['status']=='PASS' else 1)
