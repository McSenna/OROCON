"""Prepare read-only helpers for the submitted R2 build; no network/build action."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v13-20261210-r2'
sub=json.loads((R/'BUILD-SUBMISSION.json').read_bytes());assert sub['exit_code']==0 and sub['builds'][0]['id']=='bc1ff2ce-1aff-4194-9fe3-70449a6fc263'
pin=json.loads((R/'SOURCE-INVENTORY.json').read_bytes())['public_build_binding_sha256']
names=['read-android-v13-status-light.py','download-android-v13-apk.py','verify-android-v13-apk.py','verify-android-v13-native-presence.py','verify-v13-apk-cookie-linkage.py','finish-android-v13-verification.py','read-v13-build-milestones-light.py','read-v13-gradle-failure.py']
for name in names:
 dest=B/'tools'/name.replace('v13','v13-r2');assert not dest.exists()
 raw=(B/'tools'/name).read_text(encoding='utf-8').replace('android-v13-20261210-r1','android-v13-20261210-r2').replace('a5682066-a23c-4352-8c9b-1a9090ba15a0','bc1ff2ce-1aff-4194-9fe3-70449a6fc263').replace('93e1f52a0c5b7e062468e8050c4c3686feb8dd95c3eaf918cf8bc56a724d18f7',pin)
 for referenced in names:raw=raw.replace(referenced,referenced.replace('v13','v13-r2'))
 compile(raw,str(dest),'exec');dest.write_text(raw,encoding='utf-8')
print(json.dumps({'status':'EXISTING_R2_BUILD_MONITOR_AND_FINISHED_APK_HELPERS_PREPARED','build_id':sub['builds'][0]['id'],'new_builds':0,'production_changed':False}))
