from pathlib import Path
import importlib.util,json,os,subprocess,sys
B=Path(__file__).resolve().parents[2];T=Path(__file__).resolve().parent
def load(n,p):
 s=importlib.util.spec_from_file_location(n,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
a=load('local_private',B/'tools/local-development/local-test-access.py');r,_,_=a.context();f=load('local_flags',B/'tools/local-development/launch.py')
marker=r/'manual-photo-local/REJECTION-FIXTURE-ATTEMPT.json'
with marker.open('x')as h:json.dump(dict(production_changed=False),h)
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EAS_','EXPO_'))};env.update(OROCONNECT_UNIFIED_CONFIG=str(r/'configuration.json'),OROCONNECT_PHOTO_REJECTION_FIXTURE='1')
p=subprocess.run([str(f.PHP),*f.phpflags(r),str(T/'prepare-photo-rejection-fixture.php')],env=env,capture_output=True,timeout=20)
(r/'manual-photo-local/REJECTION-FIXTURE.PRIVATE.log').write_bytes(p.stdout+p.stderr)
if p.returncode:print('LOCAL_PHOTO_REJECTION_FIXTURE_STOP_PRESERVE');raise SystemExit(1)
a.private_acl(r/'manual-photo-local/CASE-REJECT.PRIVATE.json')
p=subprocess.run([sys.executable,'-I','-S','-B',str(T/'test-manual-photo-http.py'),'--new-manual-rejection-for-browser'],capture_output=True,timeout=180)
(r/'manual-photo-local/REJECTION-PENDING.PRIVATE.log').write_bytes(p.stdout+p.stderr)
for name in ['BROWSER-AUTH.PRIVATE.json','REJECT-ACCOUNT.PRIVATE.json']:
 if(r/'manual-photo-local'/name).exists():a.private_acl(r/'manual-photo-local'/name)
print(p.stdout.decode());raise SystemExit(p.returncode)
