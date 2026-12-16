"""Record the owner's exact new approval and prepare one bounded invocation.
This preparation performs no cloud call and cannot generate credentials.
"""
from pathlib import Path
import datetime,hashlib,json
B=Path(__file__).resolve().parents[2];R=B/'releases/android-final-v16-20261211-r2'
REVIEW='93a15842ea6bbf247e330f2a42008546aab48d520ae50c5c31e61a306c708b6a'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert sha(R/'REVIEW-SHA256SUMS.txt')==REVIEW
assert not any((R/name).exists()for name in ['OWNER-V16-ONE-BUILD-AUTHORIZATION.json','BUILD-ATTEMPT.json','BUILD-SUBMISSION.json','SUBMISSION-RUNNER-ATTEMPT.json'])
integrity=json.loads((B/'docs/verification/SEALED-COORDINATED-CANDIDATES-INTEGRITY-20261211-r2.json').read_bytes())
assert integrity['status']=='PASS'and integrity['missing_separate_owner_authorization_stops']is True
for line in(R/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
    pin,name=line.split('  ',1);assert sha(R/name)==pin,'SEALED_MEMBER_CHANGED'
authorization={'status':'OWNER_EXPLICIT_ONE_FREE_V16_BUILD_APPROVAL_RECORDED','one_build':True,
    'version_code':16,'approved_review_sha256':REVIEW,'free_only':True,'automatic_retry':False,
    'production_changes':False,'publication':False,'new_key_or_project':False,
    'authorization_source':'Explicit user reply: Approve one Free-plan v16 build',
    'authorization_question_id':'call_180b3a8aa0d047998ff23653f73a401e',
    'recorded_at_utc':datetime.datetime.now(datetime.timezone.utc).isoformat()}
with(R/'OWNER-V16-ONE-BUILD-AUTHORIZATION.json').open('x',encoding='utf-8')as f:json.dump(authorization,f,indent=2)
s=(B/'tools/final-release-20261211/submit-official-v15-tooling-r3-once.py').read_text()
for old,new in [('android-final-v15-20261211-r3','android-final-v16-20261211-r2'),
    ('c9b7121e0557dd48eddf9cae3487a2d727889cca8e70d85d5ddaeacce3985150',REVIEW),
    ('bbf5a31d014133e7c044fc9a3ccf2bd8b88c7506dd18ab45d318248b53dce7ce',sha(R/'start-build.cjs')),
    ('EXISTING_AUTHORIZED_TOOLING_R3_SCOPE_REQUIRED','EXACT_OWNER_AUTHORIZED_V16_SCOPE_REQUIRED'),
    ('OWNER-ONE-BUILD-AUTHORIZATION.json','OWNER-V16-ONE-BUILD-AUTHORIZATION.json'),
    ('AUTHORIZED_OFFICIAL_V15','AUTHORIZED_OFFICIAL_V16')]:
    assert old in s;s=s.replace(old,new)
anchor="sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()"
assert s.count(anchor)==1
s=s.replace(anchor,"""assert os.name=='nt'and not ctypes.windll.shell32.IsUserAnAdmin(),'NORMAL_OWNER_SESSION_REQUIRED'
identity=subprocess.run(['C:/Windows/System32/whoami.exe','/user','/fo','csv','/nh'],capture_output=True,check=True,timeout=5).stdout
assert b'S-1-5-21-525161491-3375695521-667585846-1001'in identity,'EXPECTED_WINDOWS_OWNER_REQUIRED'
"""+anchor)
runner=B/'tools/final-release-20261211/submit-official-v16-once.py'
assert not runner.exists();runner.write_text(s,encoding='utf-8',newline='\n')
out={'status':'EXACT_OWNER_V16_AUTHORIZATION_RECORDED_ONE_ATTEMPT_WRAPPER_READY',
    'review_manifest_sha256':REVIEW,'runner_sha256':sha(runner),'cloud_calls':0,
    'production_changed':False,'automatic_retry':False}
receipt=B/'docs/verification/official-v16-authorization-recorded-20261211.json'
assert not receipt.exists();receipt.write_text(json.dumps(out,indent=2)+'\n',encoding='utf-8')
print(json.dumps(out))
