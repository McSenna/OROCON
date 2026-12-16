"""Seal tooling-only R3 and reuse passed browser evidence; never invokes EAS."""
from pathlib import Path
import hashlib,json,re,shutil
B=Path(__file__).resolve().parents[2]
R=B/'releases/android-final-v15-20261211-r3';P=B/'releases/android-final-v15-20261211-r2'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert not(R/'REVIEW-SHA256SUMS.txt').exists(),'PRESERVE_SEALED_PACKET'
guard=json.loads((R/'OPERATOR-GUARD-TEST.json').read_bytes())
assert guard['status']=='PASS'and len(guard['checks'])==24 and guard['complete_manifest_source_files']==240 and guard['real_scaled_asset_paths_checked']is True and guard['actual_eas_builds']==0
assert sha(R/'SOURCE-INVENTORY.json')==sha(P/'SOURCE-INVENTORY.json')
assert sha(R/'PUBLIC-SOURCE.tar')==sha(P/'PUBLIC-SOURCE.tar')
receipt=B/'docs/verification/final-official-ui-20261211-r3/RESULT.json'
ui=json.loads(receipt.read_bytes())
assert ui['status']=='OFFICIAL_COMPILED_BROWSER_PASS_FICTIONAL_RESPONSES_ONLY'and ui['real_network_requests']==0 and ui['write_requests']==0 and ui['render_exceptions']==0
assert len(ui['rows'])==6 and all(r['heading_present']and not r['horizontal_overflow']for r in ui['rows'])
compile_receipt=B/'docs/verification/final-official-basic-20261211-r2/COMPILE.json'
compiled=json.loads(compile_receipt.read_bytes());assets=B/compiled['output_directory']
assert sha(assets/'index.html')==compiled['index_sha256']
for row in compiled['assets']:assert sha(assets/row['route'].lstrip('/'))==row['sha256']
(R/'tooling').mkdir();shutil.copyfile(B/'tools/final-release-20261211/test-final-v15-operator-r3.cjs',R/'tooling/test-final-v15-operator-r3.cjs')
names=json.loads((R/'REVIEW-TEST-MEMBERS.json').read_bytes())+['REVIEW-TEST-MEMBERS.json','OPERATOR-GUARD-TEST.json','tooling/test-final-v15-operator-r3.cjs']
assert len(names)==len(set(names))
for name in names:
    assert re.fullmatch(r'[A-Za-z0-9_.@/-]+',name)and'..'not in name and not name.startswith('/')
    p=R/name;assert p.is_file()and not p.is_symlink()
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(R/n)+'  '+n+'\n'for n in sorted(names)),encoding='utf-8',newline='\n')
review=sha(R/'REVIEW-SHA256SUMS.txt');operator=sha(R/'start-build.cjs')
runner=B/'tools/final-release-20261211/submit-official-v15-tooling-r3-once.py'
s=(B/'tools/final-release-20261211/submit-official-v15-once.py').read_text()
s=s.replace('android-final-v15-20261211-r2','android-final-v15-20261211-r3').replace('FRESH_OWNER_EXPLICIT_R2_MANIFEST_APPROVAL_REQUIRED_NO_ACTION','EXISTING_AUTHORIZED_TOOLING_R3_SCOPE_REQUIRED')
s=s.replace('5b63fe8e38f372128f7932af3613c90f27acd409c91d69d26751e56dd39c2ae0',review).replace('47a50a4969f60aaedbe667eb8c2a99abcf5dbe42aad441daf64603f13f283faa',operator)
assert not runner.exists();runner.write_text(s,encoding='utf-8',newline='\n')
handoff=B/'tools/final-release-20261211/owner-continue-v15-tooling-r3.py'
assert not handoff.exists()
code='''"""Continue unused owner build authorization after corrected local manifest gate.
Reuses passed, pinned browser/asset evidence. No SMS or production operation.
"""
from pathlib import Path
import ctypes,hashlib,json,os,subprocess,sys
B=Path(__file__).resolve().parents[2]
R=B/'releases/android-final-v15-20261211-r3';P=B/'releases/android-final-v15-20261211-r2'
REVIEW=__REVIEW__
assert sys.argv[1:]==['--continue-existing-unused-one-build-authorization'],'EXISTING_AUTHORIZATION_SCOPE_REQUIRED'
assert os.name=='nt'and not ctypes.windll.shell32.IsUserAnAdmin(),'NORMAL_OWNER_SESSION_REQUIRED'
who=subprocess.run(['C:/Windows/System32/whoami.exe','/user','/fo','csv','/nh'],capture_output=True,check=True).stdout
assert b'S-1-5-21-525161491-3375695521-667585846-1001'in who,'EXPECTED_OWNER_REQUIRED'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
def pin(name,digest):
 p=B/name;assert p.is_file()and not p.is_symlink()and sha(p)==digest,'REVIEWED_COMPONENT_CHANGED'
pin('releases/android-final-v15-20261211-r3/REVIEW-SHA256SUMS.txt',REVIEW)
pin('tools/final-release-20261211/submit-official-v15-tooling-r3-once.py',__RUNNER__)
pin('docs/verification/final-official-ui-20261211-r3/RESULT.json',__UI__)
pin('docs/verification/final-official-basic-20261211-r2/COMPILE.json',__COMPILE__)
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
'''
for key,value in {'__REVIEW__':review,'__RUNNER__':sha(runner),'__UI__':sha(receipt),'__COMPILE__':sha(compile_receipt)}.items():code=code.replace(key,repr(value))
handoff.write_text(code,encoding='utf-8',newline='\n')
result={'status':'OFFICIAL_V15_TOOLING_ONLY_R3_SEALED_NO_BUILD_STARTED','review_manifest_sha256':review,'operator_sha256':operator,'runner_sha256':sha(runner),'owner_handoff_sha256':sha(handoff),'public_archive_sha256':sha(R/'PUBLIC-SOURCE.tar'),'unchanged_public_source_files':240,'review_members':len(names),'offline_full_manifest_guard_scenarios':24,'browser_receipt_reused_sha256':sha(receipt),'prior_local_attempt_preserved':True,'prior_cloud_submission_evidence':False,'one_cloud_build_authorization_consumed':False,'paid_fallback':False,'automatic_build_retry':False,'production_changed':False}
out=B/'docs/verification/final-official-build-tooling-r3-sealed-20261211.json';assert not out.exists();out.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
