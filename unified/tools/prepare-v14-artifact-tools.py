"""Prepare exact existing-build verification tools;no download or build."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v14-20261210-r1';scope=hashlib.sha256((R/'BUILD-SCOPE.json').read_bytes()).hexdigest()
names={'download-android-v13-r2-apk.py':'download-android-v14-apk.py','verify-android-v13-r2-apk.py':'verify-android-v14-apk.py','verify-android-v13-r2-native-presence.py':'verify-android-v14-native-presence.py','verify-v13-r2-apk-cookie-linkage.py':'verify-v14-apk-cookie-linkage.py','finish-android-v13-r2-verification.py':'finish-android-v14-verification.py'}
for old,new in names.items():
 out=B/'tools'/new;assert not out.exists();s=(B/'tools'/old).read_text(encoding='utf-8')
 for a,z in [('android-v13-20261210-r2','android-v14-20261210-r1'),('OroConnect-1.0.0-v13','OroConnect-1.0.0-v14'),('bc1ff2ce-1aff-4194-9fe3-70449a6fc263','bc20f6dc-4b9e-4ed9-b971-a19b4e1fd512'),('24eb5c2ec9093a54e3c4c25fadcf553a068fd86626e55aa62318beec01f91c13',scope),("package[2]=='13'","package[2]=='14'"),("v['version_code']==13","v['version_code']==14"),("v['version_code']=='13'","v['version_code']=='14'"),("'version_code':13","'version_code':14"),('VERSION13','VERSION14'),('V13','V14')]:s=s.replace(a,z)
 for a,z in names.items():s=s.replace(a,z)
 out.write_text(s,encoding='utf-8')
print(json.dumps({'status':'EXISTING_AUTHORIZED_V14_ARTIFACT_TOOLS_PREPARED','frozen_source_changed':False,'new_builds':0,'download_started':False}))
