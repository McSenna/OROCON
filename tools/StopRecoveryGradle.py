"""Graceful stop via ONLY the new private Gradle user-home registry."""
import json,subprocess
from PrivateKycBuild import ROOT,HOST,REPORT,env
cache=ROOT/'.build/kyc-recovery-gradle'
assert cache.is_dir() and not cache.is_junction() and cache.resolve().is_relative_to(ROOT)
assert HOST.is_dir() and not HOST.is_junction() and not (HOST/'node_modules').is_junction()
command=['cmd.exe','/c','gradlew.bat','--stop']
with (REPORT/'NATIVE-PRIVATE-STOP.txt').open('xb') as log:
    p=subprocess.run(command,cwd=HOST/'android',env=env(),stdout=log,stderr=log,timeout=90,creationflags=subprocess.CREATE_NO_WINDOW)
r={'command':command,'gradle_user_home':str(cache),'exit_code':p.returncode,'force_kill':False,'other_gradle_homes_touched':False,'reason':'bounded recovery compile did not return a module compilation verdict'}
(REPORT/'NATIVE-PRIVATE-STOP.json').write_text(json.dumps(r,indent=2)+'\n');print(json.dumps(r));raise SystemExit(p.returncode)
