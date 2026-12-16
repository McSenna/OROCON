"""Offline launcher-control tests; no Gradle/JVM/Node/database process starts."""
import json,secrets,subprocess
from pathlib import Path
from unittest.mock import patch
import PrivateKycBuild as m
actual_report=m.REPORT;m.REPORT=m.ROOT/'.build'/('compile-bound-tests-'+secrets.token_hex(6));m.REPORT.mkdir(exist_ok=False)
results=[]
class FakeProcess:
    pid=123
    def __init__(self,mode):self.mode=mode;self.calls=0
    def wait(self,timeout=None):
        self.calls+=1
        if self.mode=='ok':return 0
        if self.calls==1 or self.mode=='uncertain':raise subprocess.TimeoutExpired('offline-mock',timeout)
        return 1
def check(mode):
    process=FakeProcess(mode);stops=[]
    def stop(command,**kwargs):
        assert command==['cmd.exe','/c','gradlew.bat','--stop']
        assert kwargs['env']['GRADLE_USER_HOME']==str(m.ROOT/'.build/kyc-recovery-gradle')
        stops.append(command);return subprocess.CompletedProcess(command,0)
    name=('NATIVE-COMPILE-OFFLINE-TEST-' if mode=='offline_timeout' else 'NATIVE-COMPILE-CACHED-TEST-' if mode=='cached_timeout' else 'NATIVE-COMPILE-TEST-')+mode
    with patch.object(m.subprocess,'Popen',return_value=process),patch.object(m.subprocess,'run',side_effect=stop):code=m.run(name,['OFFLINE-NO-EXECUTION'],m.HOST/'android')
    r=json.loads((m.REPORT/(name+'.json')).read_text())
    assert r['native_timeout_seconds']==(300 if mode=='offline_timeout' else 600 if mode=='cached_timeout' else 1200) and r['force_kill'] is False
    assert code==(0 if mode=='ok' else 1)
    assert len(stops)==(0 if mode=='ok' else 1)
    assert r['owned_launcher_exit_confirmed']==(mode!='uncertain')
    results.append({'case':mode,'passed':True})
for mode in ['ok','timeout','uncertain','offline_timeout','cached_timeout']:check(mode)
(actual_report/'NATIVE-BOUND-TESTS.json').write_text(json.dumps({'checks':results,'failures':0,'processes_started':0},indent=2)+'\n');print('NATIVE_BUILD_BOUND_CHECKS_PASS',len(results))
