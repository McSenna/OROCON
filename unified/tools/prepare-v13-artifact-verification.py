"""Prepare version13 read-only monitoring and APK verification. No remote calls."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v13-20261210-r1'
pin=json.loads((R/'SOURCE-INVENTORY.json').read_bytes())['public_build_binding_sha256']
for oldname,newname in [('read-android-v12-status-light.py','read-android-v13-status-light.py'),('download-android-v12-apk.py','download-android-v13-apk.py'),('verify-android-v12-apk.py','verify-android-v13-apk.py'),('verify-android-v12-native-presence.py','verify-android-v13-native-presence.py')]:
 p=B/'tools'/newname;assert not p.exists(),'PRESERVE_ARTIFACT_TOOLS'
 s=(B/'tools'/oldname).read_text().replace('android-v12-20261210-r1','android-v13-20261210-r1').replace('v12-arm64.apk','v13-arm64.apk').replace('VERSION12','VERSION13').replace('V12','V13')
 s=s.replace("build=='1d425e4d-2500-44ae-9b5d-7a38e3f43d48'","bool(re.fullmatch('[a-f0-9-]{36}',build))")
 s=s.replace("BUILD='1d425e4d-2500-44ae-9b5d-7a38e3f43d48'","BUILD=json.loads((R/'BUILD-SUBMISSION.json').read_bytes())['builds'][0]['id']")
 s=s.replace("'1f1582c9ada4e063be9956b7e6093c1270a703fe284aab959a8bebe2a023ebe9'",repr(pin))
 for a,z in [("b['appBuildVersion']=='12'","b['appBuildVersion']=='13'"),("'version_code':'12'","'version_code':'13'"),("v['version_code']=='12'","v['version_code']=='13'"),("package[2]=='12'","package[2]=='13'"),("'version_code':12","'version_code':13"),("v['version_code']==12","v['version_code']==13")]:s=s.replace(a,z)
 compile(s,str(p),'exec');p.write_text(s)
print('V13_FINISHED_BUILD_MONITOR_AND_APK_VERIFIERS_PREPARED_NO_REMOTE_CALLS')
