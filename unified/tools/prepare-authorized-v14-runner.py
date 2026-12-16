"""Adapt the bounded runner to the exact newly approved sealed operator only."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v14-20261210-r1';review='36cc8ea7961b74e335ebafbaa3039e9f6331e6964966ebff633d2ee8b6affa97'
assert hashlib.sha256((R/'REVIEW-SHA256SUMS.txt').read_bytes()).hexdigest()==review
pins={n:h for h,n in (line.split('  ',1)for line in(R/'REVIEW-SHA256SUMS.txt').read_text().splitlines())}
assert hashlib.sha256((R/'start-build.cjs').read_bytes()).hexdigest()==pins['start-build.cjs']
assert not any((R/n).exists()for n in ['BUILD-ATTEMPT.json','BUILD-SUBMISSION.json','SUBMISSION-RUNNER-ATTEMPT.json'])
out=B/'tools/submit-authorized-android-v14.py';assert not out.exists()
text=(B/'tools/submit-authorized-android-v13-r2.py').read_text(encoding='utf-8')
for old,new in [('android-v13-20261210-r2','android-v14-20261210-r1'),('3ee0c19b7ff8ef88c476ed56f022c805a290f3782367695f1471e4340d955527',review),('d9b2f788393470c3af2f34c98d42279a4eb78d9ac2d284018c0d16dc753f7f46',pins['start-build.cjs']),('VERSION13','VERSION14'),('V13','V14'),("'version_code':13","'version_code':14")]:
 assert old in text,old;text=text.replace(old,new)
out.write_text(text,encoding='utf-8');print(json.dumps({'status':'EXACT_APPROVED_V14_BOUNDED_RUNNER_PREPARED','frozen_candidate_changed':False,'operator_sha256':pins['start-build.cjs'],'build_started':False}))
