"""Affected mobile checks only; no new cloud build and no production transport."""
from pathlib import Path
T=Path(__file__).parent
base=(T/'run-basic-registration.py').read_text()
for kind in ['regression','types']:
 s=base.replace('BASIC-REGISTRATION-HTTP-RESOURCE-r1.json','BASIC-MOBILE-'+kind.upper()+'-RESOURCE-r1.json').replace('BASIC-REGISTRATION-HTTP-r1.log','BASIC-MOBILE-'+kind.upper()+'-r1.log')
 old="'--max-old-space-size=192',str(Path(__file__).with_name('check-basic-registration.cjs'))"
 command="'--max-old-space-size=192','--test','--test-concurrency=1','tests/basicManualRegistration.test.cjs','tests/module01aIntegration.test.cjs','tests/module01aFetchReceiver.test.cjs','tests/registrationCompletionRecovery.test.cjs','tests/registrationGenuineRuntime.test.cjs','tests/registrationStatus.test.cjs','tests/registrationIntakeCaptureScreens.test.cjs'" if kind=='regression' else "'--max-old-space-size=384','node_modules/typescript/bin/tsc','--noEmit'"
 assert old in s;s=s.replace(old,command)
 s=s.replace("env.update(CI='1',EXPO_OFFLINE='1',EXPO_NO_DOTENV='1')", "env.update(CI='1',EXPO_OFFLINE='1',EXPO_NO_DOTENV='1',NODE_OPTIONS='--require '+str(B/'tools/tests/forbid-test-network.cjs'),ORO_TEST_NETWORK_AUDIT_FILE=str(D/'BASIC-MOBILE-"+kind.upper()+"-NETWORK-r1.jsonl'))")
 with(T/('run-basic-mobile-'+kind+'.py')).open('x',encoding='utf-8')as f:f.write(s)
print('BASIC_MOBILE_AFFECTED_CHECKS_READY_NO_BUILD')
