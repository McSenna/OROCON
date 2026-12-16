"""Prepare verification for the ONE approved build; no cloud calls/download."""
from pathlib import Path
import ast,hashlib,json
B=Path(__file__).resolve().parents[2];T=Path(__file__).resolve().parent;R=B/'releases/android-final-v17-20261211-r3'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert sha(R/'REVIEW-SHA256SUMS.txt')=='c6bf36a69672b03db76552747deaec17897316a9a0c80c91f213dca0a2a6227e'
pin=sha(R/'BUILD-SCOPE.json');old_pin='60c0a1aca08639b53298831d3cb8c1e93d17149b690c91285f5b8200069cc261'
tools={}
for name in['read-official-v16-status.py','download-official-v16-apk.py','verify-official-v16-apk.py','verify-official-v16-native-presence.py','verify-official-v16-cookie-linkage.py']:
 s=(T/name).read_text();s=s.replace('android-final-v16-20261211-r2','android-final-v17-20261211-r3').replace('v16','v17').replace('V16','V17').replace('VERSION16','VERSION17')
 s=s.replace("'version_code':'16'","'version_code':'17'").replace("['version_code']=='16'","['version_code']=='17'").replace("['version_code']==16","['version_code']==17").replace("'version_code':16","'version_code':17").replace("package[2]=='16'","package[2]=='17'").replace("b['appBuildVersion']=='16'","b['appBuildVersion']=='17'")
 if name.startswith('read-'):
  old="require(build=='49fb0b64-597b-469f-b6ca-e5d67d39f6c2','EXACT_AUTHORIZED_V17_BUILD_REQUIRED')"
  assert old in s;s=s.replace(old,"require(submitted['status']=='BUILD_SUBMITTED_NOT_YET_COMPLETED'and len(submitted['builds'])==1 and submitted['builds'][0]['version']=='17'and submitted['source_inventory_sha256']=='"+sha(R/'SOURCE-INVENTORY.json')+"','EXACT_AUTHORIZED_V17_BUILD_REQUIRED')")
 if name=='verify-official-v16-apk.py':
  assert old_pin in s;s=s.replace(old_pin,pin).replace('upgrade_from_accepted_v15_static_compatible','upgrade_from_accepted_v16_static_compatible')
 if name=='verify-official-v16-native-presence.py':
  anchor="assert all(native.values()),'NATIVE_REGISTRATION_CAMERA_SECURITY_REQUIRED'"
  assert anchor in s;s=s.replace(anchor,anchor+"\n assert any(b'Lexpo/modules/camera/CameraViewModule;'in b for b in dex)and any(b'Lexpo/modules/camera/ExpoCameraView;'in b for b in dex),'ORDINARY_EXPO_CAMERA_CLASSES_REQUIRED'\n ordinary_photo_markers=[b'Capture face photo',b'register/intake/manual-photo',b'MANUAL_PHOTO_RECEIPT_UNCONFIRMED']\n assert all(marker in z.read('assets/index.android.bundle')for marker in ordinary_photo_markers),'ORDINARY_PHOTO_CONTROLLER_REQUIRED'")
 out=T/name.replace('v16','v17');assert not out.exists();ast.parse(s);out.write_text(s,encoding='utf-8',newline='\n');tools[out.name]=sha(out)
out=T/'v17-artifact-tool-pins.json';assert not out.exists();out.write_text(json.dumps(dict(status='VERIFICATION_TOOLS_PREPARED_NO_NETWORK',approved_manifest_sha256=sha(R/'REVIEW-SHA256SUMS.txt'),tools=tools),indent=2)+'\n',encoding='utf-8',newline='\n')
print(json.dumps(dict(status='V17_STATUS_DOWNLOAD_SIGNATURE_NATIVE_COOKIE_TOOLS_READY',tools=len(tools),cloud_calls=0,downloads=0,production_changed=False)))
