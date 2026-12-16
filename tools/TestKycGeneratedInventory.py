"""Synthetic source/generated isolation checks. No builds or services."""
import json,secrets,_winapi
from pathlib import Path
import PrivateKycBuild as m
from unittest.mock import patch
REPORT=m.REPORT;TEST=m.ROOT/'.build'/('generated-inventory-tests-'+secrets.token_hex(6));TEST.mkdir(exist_ok=False)
m.ROOT=TEST;m.HOST=TEST/'host';a=TEST/'mobile/node_modules';b=m.HOST/'node_modules';a.mkdir(parents=True);b.mkdir(parents=True)
for name,v in [('expo','54.0.37'),('react','19.1.0'),('react-native','0.81.5')]:
    for root in [a,b]:(root/name).mkdir();(root/name/'package.json').write_text(json.dumps({'version':v}))
for p in [TEST/'mobile/package-lock.json',m.HOST/'package-lock.json']:p.write_text('{}')
for root,value in [(a,'original-generated'),(b,'new-private-generated')]:
    folder=root/'@react-native/gradle-plugin/shared/build/classes';folder.mkdir(parents=True);(folder/'Mock.class').write_text(value)
checks=[]
assert m.verify()['physical_private_copy'];checks.append('nested Gradle outputs excluded from source comparison')
for root in [a,b]:(root/'expo/build').mkdir();(root/'expo/build/production.js').write_text('synthetic JS source')
assert 'expo/build/production.js' in m.inventory(a);checks.append('normal JavaScript build directory remains source')
with patch.object(m,'inside',side_effect=AssertionError('redundant per-file resolution')):assert m.verify()['physical_private_copy']
checks.append('root resolution and full link audit replace per-file resolution')
outside=TEST/'outside';outside.mkdir();_winapi.CreateJunction(str(outside),str(b/'@react-native/gradle-plugin/shared/build/escape'))
try:m.verify()
except RuntimeError as e:assert str(e)=='PRIVATE_DEPENDENCY_REPARSE_POINT_REFUSED';checks.append('link hidden in generated output rejected')
else:raise AssertionError('generated output link was ignored')
_winapi.CreateJunction(str(outside),str(TEST/'parent-alias'));m.HOST=TEST/'parent-alias/host'
try:m.verify()
except RuntimeError as e:assert str(e)=='HOST_NOT_PHYSICAL';checks.append('redirected host ancestor rejected')
else:raise AssertionError('redirected host ancestor accepted')
(REPORT/'GENERATED-INVENTORY-TESTS.json').write_text(json.dumps({'checks':checks,'failures':0,'real_dependencies_modified':False,'processes_started':0},indent=2)+'\n');print('GENERATED_INVENTORY_CHECKS_PASS',len(checks))
