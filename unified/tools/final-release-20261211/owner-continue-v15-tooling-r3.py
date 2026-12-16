"""Continue unused owner build authorization after corrected local manifest gate.
Reuses passed, pinned browser/asset evidence. No SMS or production operation.
"""
from pathlib import Path
import ctypes,hashlib,json,os,subprocess,sys
B=Path(__file__).resolve().parents[2]
R=B/'releases/android-final-v15-20261211-r3';P=B/'releases/android-final-v15-20261211-r2'
REVIEW='c9b7121e0557dd48eddf9cae3487a2d727889cca8e70d85d5ddaeacce3985150'
assert sys.argv[1:]==['--continue-existing-unused-one-build-authorization'],'EXISTING_AUTHORIZATION_SCOPE_REQUIRED'
assert os.name=='nt'and not ctypes.windll.shell32.IsUserAnAdmin(),'NORMAL_OWNER_SESSION_REQUIRED'
who=subprocess.run(['C:/Windows/System32/whoami.exe','/user','/fo','csv','/nh'],capture_output=True,check=True).stdout
assert b'S-1-5-21-525161491-3375695521-667585846-1001'in who,'EXPECTED_OWNER_REQUIRED'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
def pin(name,digest):
 p=B/name;assert p.is_file()and not p.is_symlink()and sha(p)==digest,'REVIEWED_COMPONENT_CHANGED'
pin('releases/android-final-v15-20261211-r3/REVIEW-SHA256SUMS.txt',REVIEW)
pin('tools/final-release-20261211/submit-official-v15-tooling-r3-once.py','08d14e401dea8cbdd2af9c1979e5a98c705eee11ad87ce7eb7536f0123635604')
pin('docs/verification/final-official-ui-20261211-r3/RESULT.json','e633bbda6229aaf7fc5c124296c63ede31b63e74f98a10e11763261b3ad583ed')
pin('docs/verification/final-official-basic-20261211-r2/COMPILE.json','36c1cb22dc69840731a675eff1ea70933b0b70ba3dcda1d644fd407c2a5c8b94')
assert not any((P/n).exists()for n in ('BUILD-ATTEMPT.json','BUILD-SUBMISSION.json','PREBUILD-REMOTE-METADATA.json','EAS-CLI-STDOUT.json','EAS-CLI-STDERR.log')),'PRESERVE_PRIOR_POSSIBLE_CLOUD_ATTEMPT'
previous=json.loads((P/'SUBMISSION-OPERATOR.log').read_bytes())
assert previous=={'status':'STOP_PRESERVE_NO_AUTOMATIC_RETRY','code':'REVIEW_MEMBER_PATH_REQUIRED'},'PRIOR_LOCAL_STOP_REQUIRED'
assert sha(R/'SOURCE-INVENTORY.json')==sha(P/'SOURCE-INVENTORY.json')and sha(R/'PUBLIC-SOURCE.tar')==sha(P/'PUBLIC-SOURCE.tar'),'UNCHANGED_APPROVED_MOBILE_SOURCE_REQUIRED'
ui=json.loads((B/'docs/verification/final-official-ui-20261211-r3/RESULT.json').read_bytes())
assert ui['status']=='OFFICIAL_COMPILED_BROWSER_PASS_FICTIONAL_RESPONSES_ONLY'and ui['real_network_requests']==0 and ui['write_requests']==0 and ui['render_exceptions']==0,'PASSED_BROWSER_ACCEPTANCE_REQUIRED'
c=json.loads((B/'docs/verification/final-official-basic-20261211-r2/COMPILE.json').read_bytes());a=B/c['output_directory']
assert sha(a/'index.html')==c['index_sha256']and all(sha(a/r['route'].lstrip('/'))==r['sha256']for r in c['assets']),'UNCHANGED_TESTED_OFFICIAL_ASSETS_REQUIRED'
assert not any((R/n).exists()for n in ('OWNER-CONTINUATION-ATTEMPT.json','SUBMISSION-RUNNER-ATTEMPT.json','BUILD-ATTEMPT.json','BUILD-SUBMISSION.json')),'PRESERVE_R3_ATTEMPT_NO_AUTOMATIC_RETRY'
with(R/'OWNER-CONTINUATION-ATTEMPT.json').open('x')as f:json.dump({'status':'CONTINUE_UNCONSUMED_ONE_BUILD_AUTHORIZATION_AFTER_LOCAL_TOOLING_FIX','review_sha256':REVIEW,'prior_stop':'REVIEW_MEMBER_PATH_REQUIRED','unchanged_public_source_files':240,'browser_acceptance_reused_exact_assets':True,'automatic_retry':False,'production_changed':False},f,indent=2)
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_','EXPO_PUBLIC_','EAS_','AWS_','VITE_'))and k!='NODE_OPTIONS'}
print('PASSED_BROWSER_EVIDENCE_REUSED_UNCHANGED_OFFICIAL_ASSETS_NO_RETEST',flush=True)
print('UNCONSUMED_ONE_BUILD_AUTHORIZATION_REMOTE_GUARDS_STILL_REQUIRED',flush=True)
r=subprocess.run(['C:/Users/USER/AppData/Local/Python/pythoncore-3.14-64/python.exe','-I','-S','-B',str(B/'tools/final-release-20261211/submit-official-v15-tooling-r3-once.py'),'--approved-review-sha256',REVIEW],cwd=B,env=env,timeout=470)
print('OFFICIAL_V15_TOOLING_R3_EXIT_CODE='+str(r.returncode),flush=True)
raise SystemExit(r.returncode)
