import importlib.util,json,os,secrets
from pathlib import Path
BASE=Path(__file__).resolve().parents[1];TEST=BASE/'.build'/('isolation-helper-tests-'+secrets.token_hex(6))
spec=importlib.util.spec_from_file_location('private_build',BASE/'tools/PrivateKycBuild.py');m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
TEST.mkdir(exist_ok=False);m.ROOT=TEST;m.HOST=TEST/'host';a=TEST/'mobile/node_modules';b=m.HOST/'node_modules';a.mkdir(parents=True);b.mkdir(parents=True)
for name,v in [('expo','54.0.37'),('react','19.1.0'),('react-native','0.81.5')]:
    for root in [a,b]:(root/name).mkdir();(root/name/'package.json').write_text(json.dumps({'version':v}))
for p in [TEST/'mobile/package-lock.json',m.HOST/'package-lock.json']:p.write_text('{}')
checks=[]
def deny(work,label):
    try:work()
    except RuntimeError:checks.append({'check':label,'passed':True});return
    raise AssertionError(label)
assert m.verify()['physical_private_copy'];checks.append({'check':'physical copy accepted','passed':True})
p=b/'expo/package.json';p.unlink();os.link(a/'expo/package.json',p);deny(m.verify,'hard-linked dependency rejected');p.unlink();p.write_text((a/'expo/package.json').read_text())
(b/'extra.txt').write_text('synthetic');deny(m.verify,'extra dependency file rejected');(b/'extra.txt').unlink()
(m.HOST/'package-lock.json').write_text('{"changed":true}');deny(m.verify,'changed lock rejected');(m.HOST/'package-lock.json').write_text('{}')
import _winapi
outside=TEST/'outside';outside.mkdir();_winapi.CreateJunction(str(outside),str(a/'escape'));deny(lambda:m.inventory(a),'escaping source junction rejected')
(BASE/'reports/module01b-build-recovery/ISOLATION-HELPER-TESTS.json').write_text(json.dumps({'checks':checks,'failures':0},indent=2)+'\n');print('ISOLATION_HELPER_CHECKS_PASS',len(checks))
