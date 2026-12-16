"""Record the exact explicit approval; prepare one bounded owner-only invocation."""
from pathlib import Path
from datetime import datetime,timezone
import ast,hashlib,json
B=Path(__file__).resolve().parents[2];R=B/'releases/android-final-v17-20261211-r3'
REVIEW='c6bf36a69672b03db76552747deaec17897316a9a0c80c91f213dca0a2a6227e'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert sha(R/'REVIEW-SHA256SUMS.txt')==REVIEW
assert not any((R/n).exists()for n in['OWNER-V17-ONE-BUILD-AUTHORIZATION.json','BUILD-ATTEMPT.json','BUILD-SUBMISSION.json','SUBMISSION-RUNNER-ATTEMPT.json'])
proof=json.loads((B/'docs/verification/sealed-v17-operator-20261211-r2.json').read_bytes())
assert proof['status']=='SEALED_V17_OPERATOR_GUARDS_PASS'and proof['manifest_sha256']==REVIEW and proof['inert_scenarios']==28
for line in(R/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
 pin,name=line.split('  ',1);assert sha(R/name)==pin,'SEALED_MEMBER_CHANGED'
authorization=dict(status='OWNER_EXPLICIT_ONE_FREE_V17_BUILD_APPROVAL_RECORDED',one_build=True,version_code=17,
 approved_review_sha256=REVIEW,free_only=True,automatic_retry=False,production_changes=False,publication=False,new_key_or_project=False,
 authorization_source='Explicit user approval: Approve ONE Free-plan v17 EAS build of manifest '+REVIEW,
 authorization_question_id='call_059a673bab324ce198e74328223cccc2',recorded_at_utc=datetime.now(timezone.utc).isoformat())
runner=(B/'tools/final-release-20261211/submit-official-v16-once.py').read_text()
for old,new in[('android-final-v16-20261211-r2','android-final-v17-20261211-r3'),
 ('93a15842ea6bbf247e330f2a42008546aab48d520ae50c5c31e61a306c708b6a',REVIEW),
 ('72eac069bb48f29aa9e9ad0cf27caa467aa1f397606f17fec0d91615ee97f574',sha(R/'start-build.cjs')),
 ('V16','V17')]:
 assert old in runner;runner=runner.replace(old,new)
ast.parse(runner)
p=B/'tools/final-release-20261211/submit-official-v17-once.py';assert not p.exists();p.write_text(runner,encoding='utf-8',newline='\n')
with(R/'OWNER-V17-ONE-BUILD-AUTHORIZATION.json').open('x',encoding='utf-8',newline='\n')as f:json.dump(authorization,f,indent=2)
result=dict(status='EXACT_V17_AUTHORIZATION_RECORDED_ONE_ATTEMPT_READY',manifest_sha256=REVIEW,runner_sha256=sha(p),cloud_calls=0,production_changed=False,automatic_retry=False)
out=B/'docs/verification/official-v17-authorization-recorded-20261211.json';assert not out.exists();out.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8',newline='\n')
print(json.dumps(result))
