"""Verify only the one finished authorized v17 APK; never starts a build."""
from pathlib import Path
import hashlib,json,subprocess,sys
B=Path(__file__).resolve().parents[2];R=B/'releases/android-final-v17-20261211-r3';T=Path(__file__).resolve().parent
BUILD='b56d0aac-7c74-48d1-83e5-f84b018ed41c'
pins=json.loads((T/'v17-artifact-tool-pins.json').read_bytes())['tools']
assert not sys.argv[1:],'NO_BUILD_ARGUMENTS_ACCEPTED'
assert not(R/'ARTIFACT-VERIFICATION-ATTEMPT.json').exists(),'PRESERVE_ARTIFACT_VERIFICATION_ATTEMPT'
s=json.loads((R/'BUILD-SUBMISSION.json').read_bytes());assert s['status']=='BUILD_SUBMITTED_NOT_YET_COMPLETED'and s['exit_code']==0 and len(s['builds'])==1 and s['builds'][0]['id']==BUILD and s['builds'][0]['version']=='17'
assert any(v['build_status']=='FINISHED'and v['build_id']==BUILD and v['version_code']=='17'for v in[json.loads(p.read_bytes())for p in R.glob('BUILD-STATUS-*.json')]),'FINISHED_AUTHORIZED_BUILD_REQUIRED'
stages=['download-official-v17-apk.py','verify-official-v17-apk.py','verify-official-v17-native-presence.py','verify-official-v17-cookie-linkage.py']
for name in stages:assert hashlib.sha256((T/name).read_bytes()).hexdigest()==pins[name],'ARTIFACT_TOOL_PIN_CHANGED'
with(R/'ARTIFACT-VERIFICATION-ATTEMPT.json').open('x',encoding='utf-8',newline='\n')as f:json.dump(dict(status='ONE_FINISHED_V17_ARTIFACT_VERIFICATION',build_id=BUILD,tool_sha256={n:pins[n]for n in stages},new_builds=0,production_changed=False),f,indent=2)
for name in stages:
 p=subprocess.run([sys.executable,'-I','-S','-B',str(T/name)],capture_output=True,text=True,timeout=240,creationflags=subprocess.CREATE_NO_WINDOW)
 with(R/(name+'.result.log')).open('x',encoding='utf-8',newline='\n')as f:f.write(p.stdout+p.stderr)
 if p.returncode:
  print(json.dumps(dict(status='V17_ARTIFACT_VERIFICATION_STOP_PRESERVE',stage=name,exit_code=p.returncode,new_builds=0,production_changed=False)));raise SystemExit(1)
v=json.loads((R/'APK-VERIFICATION.json').read_bytes());n=json.loads((R/'APK-NATIVE-PRESENCE.json').read_bytes());c=json.loads((R/'APK-COOKIE-LINKAGE.json').read_bytes());link=json.loads((R/'APK-TEST-LINK.PRIVATE.json').read_bytes())
assert v['version_code']==17 and v['preserved_signer_matches']is True and v['sha256']==n['sha256']==c['sha256']
assert not c['legacy_missing_util_reference_dex']and link['anonymous_download_verified']is True
result=dict(status='V17_SIGNED_APK_VERIFIED_PHYSICAL_ACCEPTANCE_PENDING',build_id=BUILD,package=v['package'],version_code=17,
 signer_sha256=v['signer_sha256'],sha256=v['sha256'],bytes=v['bytes'],api=v['api_base_url'],release_scope='basic-ocr-manual-review',
 upgrade_from_v16_static_compatible=True,corrected_cookie_classes_present=True,ordinary_camera_classes_and_controller_present=True,
 legacy_missing_util_reference_absent=True,test_download_url=link['url'],anonymous_download_verified=True,
 physical_device_tested=False,production_registration_enabled=False,official_website_changed=False,new_eas_builds=0,automatic_retry=False)
with(R/'OWNER-PHONE-TEST-DOWNLOAD.json').open('x',encoding='utf-8',newline='\n')as f:json.dump(result,f,indent=2)
print(json.dumps(result))
