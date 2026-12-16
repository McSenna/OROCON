"""Hash/custody reads only; report stays in unified. Never import a launcher main()."""
from pathlib import Path
import hashlib,json,sys,subprocess
root=Path(__file__).resolve().parents[1];work=root.parent;repo=work.parents[1]
def sha(path):
    h=hashlib.sha256()
    with path.open('rb')as f:
        for block in iter(lambda:f.read(1048576),b''):h.update(block)
    return h.hexdigest()
reports=root/'docs/verification';report={'status':'UNVERIFIED','manifests':[]}
try:
    for package,pin,count in [
        ('automatic-approval-20261202-r1','a75bde48173fff862d4e586653e21165292c8e971f75b079236816f828148990',70),
        ('registration-completion-20261202-r1','a6fee95cace4cbf29d1e8241b3abc4e5159ec24bcc8c7c3193a41a47d25c6e82',267),
        ('eas-module01b-existing-project-20261202-r1','7d727d9800f39e60c54bb954eba9d84a2b6b1e8004e627134143bb5cef56a416',442),
    ]:
        manifest=work/package/'SHA256SUMS.txt';assert sha(manifest)==pin,package+' manifest'
        lines=[line for line in manifest.read_text(encoding='utf-8').splitlines()if line.strip()];assert len(lines)==count,package+' count'
        for line in lines:
            digest,name=line.split('  ',1);path=repo/name
            assert path.resolve().is_relative_to(repo), 'Manifest path escape'
            assert sha(path)==digest,name
        report['manifests'].append({'package':package,'sha256':pin,'entries':count,'status':'PASS'})
    sys.path.insert(0,str(work/'tools'))
    from NativeAcceptanceCheckpoint import protected
    report['protected']=protected()
    status=subprocess.run(['git','-c','core.fsmonitor=false','status','--porcelain=v1','--untracked-files=no'],cwd=repo,capture_output=True,text=True,timeout=90,check=True)
    report['tracked_git_status_unchanged']=status.stdout==(work/'automatic-approval-20261202-r1/GIT-AFTER.txt').read_text()
    assert report['tracked_git_status_unchanged'],'Tracked Git status changed'
    report['status']='PASS'
except Exception as exc:
    report['status']='BLOCKED';report['error_type']=type(exc).__name__
    report['condition']=str(exc) if isinstance(exc,AssertionError)else'Protected read unavailable; no protected file modified.'
finally:
    (reports/'CUSTODY-current.json').write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
print(json.dumps(report))
raise SystemExit(0 if report['status']=='PASS'else 1)
