"""Continue only the unfinished tests after the preserved resource deadline."""
from pathlib import Path
import hashlib,json,re
B=Path(__file__).resolve().parents[2];R=B/'releases/android-final-v16-20261211-r1'
prior=json.loads((R/'MOBILE-TESTS-RESOURCE.json').read_bytes())
assert prior['safe_stop']=='CHECK_DEADLINE'and prior['exit_code']is None,'KNOWN_DEADLINE_REQUIRED'
raw=(R/'MOBILE-TESTS.log').read_text(encoding='utf-8')
assert not re.search(r'^not ok ',raw,re.M),'FAILURE_REQUIRES_DIAGNOSIS'
passed=re.findall(r'^ok [0-9]+ - (.*)$',raw,re.M)
assert len(passed)==465 and passed[-1]=='an old-email success cannot leak OTP proof to the next resident email'
last=passed[-3:]
assert last[0].startswith('registration keeps entered fields and OTP binding')
assert last[1].startswith('twenty taps in one frame issue one request')
tests=sorted((B/'mobile/tests').glob('*.test.cjs'))
tail=[p for p in tests if p.name>='registrationUploadInteraction.test.cjs']
assert len(tail)==12 and tail[0].name=='registrationUploadInteraction.test.cjs'
pattern='^(?!(?:'+'|'.join(re.escape(n)for n in last)+')$)'
runner=(B/'tools/run-android-v16-check.py').read_text()
anchor="stage=sys.argv[1];label=stage.upper()+"
assert runner.count(anchor)==1
runner=runner.replace(anchor,"stage=sys.argv[1];assert sys.argv[1:]==['mobile-tests'];label=stage.upper()+'-TAIL'+")
anchor="tests=sorted((cwd/'tests').glob('*.test.cjs'))if stage=='mobile-tests'else"
assert runner.count(anchor)==1
runner=runner.replace(anchor,"tests=[p for p in sorted((cwd/'tests').glob('*.test.cjs'))if p.name>='registrationUploadInteraction.test.cjs']if stage=='mobile-tests'else")
anchor="command+=['--test','--test-concurrency=1','--test-reporter=tap',*[str(p)for p in tests]]"
assert runner.count(anchor)==1
runner=runner.replace(anchor,"command+=['--test','--test-concurrency=1','--test-reporter=tap',"+repr('--test-name-pattern='+pattern)+",*[str(p)for p in tests]]")
runner=runner.replace("str(R/'MOBILE-TEST-NETWORK.jsonl')","str(R/'MOBILE-TEST-TAIL-NETWORK.jsonl')")
p=B/'tools/run-android-v16-tail-check.py';assert not p.exists();p.write_text(runner,encoding='utf-8')
receipt={'status':'PRESERVED_DEADLINE_PREFIX_TAIL_PREPARED','prefix_passed':465,'prefix_failed':0,
         'partial_file':tail[0].name,'partial_file_completed_cases_excluded':last,
         'remaining_test_files':[p.name for p in tail],
         'test_sha256':{p.relative_to(B).as_posix():hashlib.sha256(p.read_bytes()).hexdigest()for p in tests},
         'source_inventory_sha256':hashlib.sha256((R/'SOURCE-INVENTORY.json').read_bytes()).hexdigest(),
         'reason':'Continue incomplete work after ten-minute deadline; do not rerun465 completed cases',
         'production_changed':False,'cloud_builds':0}
out=R/'MOBILE-TAIL-PLAN.json';assert not out.exists();out.write_text(json.dumps(receipt,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'status':receipt['status'],'prefix_passed':465,'remaining_files':len(tail),'new_builds':0}))
