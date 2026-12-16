"""Normal-owner controlled browser acceptance,then ONE already-authorized build.
No production operation,paid fallback,registration activation or SMS is included.
"""
from pathlib import Path
import ctypes,hashlib,json,os,subprocess,sys
B=Path(__file__).resolve().parents[2];R=B/'releases/android-final-v15-20261211-r2'
REVIEW='5b63fe8e38f372128f7932af3613c90f27acd409c91d69d26751e56dd39c2ae0'
assert sys.argv[1:]==['--use-existing-one-build-authorization'],'EXISTING_AUTHORIZATION_SCOPE_REQUIRED'
assert os.name=='nt'and not ctypes.windll.shell32.IsUserAnAdmin(),'NORMAL_OWNER_SESSION_REQUIRED'
who=subprocess.run(['C:/Windows/System32/whoami.exe','/user','/fo','csv','/nh'],capture_output=True,check=True).stdout
assert b'S-1-5-21-525161491-3375695521-667585846-1001'in who,'EXPECTED_OWNER_REQUIRED'
def pin(name,expected):
 p=B/name;assert p.is_file()and not p.is_symlink()and hashlib.sha256(p.read_bytes()).hexdigest()==expected,'REVIEWED_COMPONENT_CHANGED'
pin('releases/android-final-v15-20261211-r2/REVIEW-SHA256SUMS.txt',REVIEW)
pin('tools/final-release-20261211/submit-official-v15-once.py','a1d653bf09d880de62cb7b135429e1dac94a65773d6b56cbff540b48a758f043')
pin('tools/final-release-20261211/run-official-compiled-browser-r3.py','98854989b1e7cfc2355e153f0e2405a30de961363d1c2b3584f17893c457853f')
pin('tools/final-release-20261211/check-official-compiled-ui-r3.cjs','fb69010cb9b0d094840979e4d65804be1e75ccddf49d5a989c5939752c1bef7a')
attempt=R/'OWNER-ACCEPT-BUILD-ATTEMPT.json';assert not attempt.exists(),'PRESERVE_OWNER_ATTEMPT_NO_AUTOMATIC_RETRY'
with attempt.open('x')as f:json.dump({'status':'ONE_OWNER_BROWSER_THEN_CONDITIONAL_BUILD_INVOCATION','review_sha256':REVIEW,'automatic_retry':False,'production_changed':False},f,indent=2)
python='C:/Users/USER/AppData/Local/Python/pythoncore-3.14-64/python.exe'
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_','EXPO_PUBLIC_','EAS_','AWS_','VITE_'))and k!='NODE_OPTIONS'}
print('OFFICIAL_COMPILED_ACCEPTANCE_BEFORE_AUTHORIZED_BUILD',flush=True)
r=subprocess.run([python,'-I','-S','-B',str(B/'tools/final-release-20261211/run-official-compiled-browser-r3.py')],cwd=B,env=env,timeout=260)
if r.returncode:print(json.dumps({'status':'OWNER_BROWSER_STOP_NO_BUILD_PRESERVE','build_started':False,'automatic_retry':False,'production_changed':False}));raise SystemExit(1)
receipt=json.loads((B/'docs/verification/final-official-ui-20261211-r3/RESULT.json').read_bytes())
assert receipt['status']=='OFFICIAL_COMPILED_BROWSER_PASS_FICTIONAL_RESPONSES_ONLY'and receipt['real_network_requests']==0 and receipt['write_requests']==0,'OFFICIAL_BROWSER_ACCEPTANCE_REQUIRED'
print('USING_EXISTING_ONE_BUILD_AUTHORIZATION_REMOTE_GUARDS_STILL_REQUIRED',flush=True)
r=subprocess.run([python,'-I','-S','-B',str(B/'tools/final-release-20261211/submit-official-v15-once.py'),'--approved-review-sha256',REVIEW],cwd=B,env=env,timeout=470)
print('OFFICIAL_V15_OWNER_ACCEPT_BUILD_EXIT_CODE='+str(r.returncode),flush=True)
raise SystemExit(r.returncode)
