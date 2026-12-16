"""Authorized read-only custody; fresh exclusive local receipt, no live operations."""
from pathlib import Path
import sys,json,hashlib,subprocess
r=Path(__file__).resolve().parents[1];work=r.parent;repo=work.parents[1];out=r/'docs/verification/FUNCTIONAL-CUSTODY.json';assert not out.exists()
def sha(p):
    with p.open('rb')as f:return hashlib.file_digest(f,'sha256').hexdigest()
v={'status':'UNVERIFIED','services_started':0,'production_operations':0,'packages':[]}
try:
    for name,pin,count in [('automatic-approval-20261202-r1','a75bde48173fff862d4e586653e21165292c8e971f75b079236816f828148990',70),('registration-completion-20261202-r1','a6fee95cace4cbf29d1e8241b3abc4e5159ec24bcc8c7c3193a41a47d25c6e82',267),('eas-module01b-existing-project-20261202-r1','7d727d9800f39e60c54bb954eba9d84a2b6b1e8004e627134143bb5cef56a416',442)]:
        m=work/name/'SHA256SUMS.txt';assert sha(m)==pin;rows=[x.split('  ',1)for x in m.read_text().splitlines()];assert len(rows)==count
        for h,p in rows:assert(repo/p).resolve().is_relative_to(repo.resolve())and sha(repo/p)==h,p
        v['packages'].append(dict(name=name,entries=count,status='PASS'))
    sys.path.insert(0,str(work/'tools'));from NativeAcceptanceCheckpoint import protected
    v['protected']=protected()
    state=subprocess.run(['git','--no-optional-locks','-c','core.fsmonitor=false','status','--porcelain=v1','--untracked-files=no'],cwd=repo,capture_output=True,text=True,timeout=90,check=True)
    assert state.stdout==(work/'automatic-approval-20261202-r1/GIT-AFTER.txt').read_text();v['tracked_git_status_unchanged']=True
    assert sha(r/'mobile/package-lock.json')=='3a3a5800492c12fd13926b99e6575c77e1b63ca321ce66299e030b04f4aad15c';v['sdk54_lock_unchanged']=True
    handoff=json.loads((r/'docs/REGISTRATION-NATIVE-CHANGES.json').read_text())['gesture_handoff']['source_sha256']
    for n,h in handoff.items():assert sha(r/n)==h,n
    v['accepted_native_gesture_sources_unchanged']=True;v['status']='PASS'
except Exception as e:v['status']='BLOCKED';v['safe_error']=type(e).__name__
with out.open('x')as f:f.write(json.dumps(v,indent=2)+'\n')
print(json.dumps(v));raise SystemExit(v['status']!='PASS')
