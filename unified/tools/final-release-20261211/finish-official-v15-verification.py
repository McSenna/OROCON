"""Inspect only the one FINISHED v15 artifact; reveal link after all checks.
No build submission, device installation, SMS or production change.
"""
from pathlib import Path
import hashlib,json,subprocess,sys
B=Path(__file__).resolve().parents[2];R=B/'releases/android-final-v15-20261211-r3'
BUILD='48612f9a-a0ac-4754-ac38-d1a9b3ac401f'
PINS={'download-official-v15-apk.py': '6d16343b531370652df0ee81efffe583b1fae382de7e611fa14ce7c13159705a', 'verify-official-v15-apk.py': '11ecd318c7c495fcb0049299e5b87ff2dfcacb5824e984ac81eb87c0e0b4d1c7', 'verify-official-v15-native-presence.py': '4f0877210434624f1fc24a3e069dd54f02bc4080d6992e6f71c415dda6c19371', 'verify-official-v15-cookie-linkage.py': 'c960d35bf80335a205b102b4c28f2197ee1e4f2be4f786ac7d3c9a2b5fcb5345'}
assert not sys.argv[1:],'NO_BUILD_ARGUMENTS_ACCEPTED'
assert not(R/'ARTIFACT-VERIFICATION-ATTEMPT.json').exists(),'PRESERVE_ARTIFACT_VERIFICATION_ATTEMPT'
s=json.loads((R/'BUILD-SUBMISSION.json').read_bytes());assert s['exit_code']==0 and s['builds'][0]['id']==BUILD
assert any(v['build_status']=='FINISHED'and v['build_id']==BUILD and v['version_code']=='15'for v in [json.loads(p.read_bytes())for p in R.glob('BUILD-STATUS-*.json')]),'FINISHED_AUTHORIZED_BUILD_REQUIRED'
for name,digest in PINS.items():assert hashlib.sha256((B/'tools/final-release-20261211'/name).read_bytes()).hexdigest()==digest,'ARTIFACT_TOOL_PIN_CHANGED'
with(R/'ARTIFACT-VERIFICATION-ATTEMPT.json').open('x')as f:json.dump({'status':'ONE_FINISHED_V15_ARTIFACT_VERIFICATION','build_id':BUILD,'tool_sha256':PINS,'new_builds':0,'production_changed':False},f,indent=2)
for name in PINS:
 p=subprocess.run([sys.executable,'-I','-S','-B',str(B/'tools/final-release-20261211'/name)],capture_output=True,text=True,timeout=240,creationflags=subprocess.CREATE_NO_WINDOW)
 with(R/(name+'.result.log')).open('x',encoding='utf-8')as f:f.write(p.stdout+p.stderr)
 if p.returncode:
  print(json.dumps({'status':'V15_ARTIFACT_VERIFICATION_STOP_PRESERVE','stage':name,'exit_code':p.returncode,'new_builds':0,'production_changed':False}));raise SystemExit(1)
v=json.loads((R/'APK-VERIFICATION.json').read_bytes());n=json.loads((R/'APK-NATIVE-PRESENCE.json').read_bytes());c=json.loads((R/'APK-COOKIE-LINKAGE.json').read_bytes());link=json.loads((R/'APK-TEST-LINK.PRIVATE.json').read_bytes())
assert v['version_code']==15 and v['preserved_signer_matches']is True and v['sha256']==n['sha256']==c['sha256']
assert not c['legacy_missing_util_reference_dex']and link['anonymous_download_verified']is True
result={'status':'V15_SIGNED_APK_VERIFIED_PHYSICAL_ACCEPTANCE_PENDING','build_id':BUILD,'package':v['package'],'version_code':15,'signer_sha256':v['signer_sha256'],'sha256':v['sha256'],'bytes':v['bytes'],'api':v['api_base_url'],'release_scope':'basic-ocr-manual-review','upgrade_from_v14_static_compatible':True,'corrected_cookie_classes_present':True,'legacy_missing_util_reference_absent':True,'test_download_url':link['url'],'anonymous_download_verified':True,'physical_device_tested':False,'production_registration_enabled':False,'official_website_changed':False,'new_eas_builds':0,'automatic_retry':False}
with(R/'OWNER-PHONE-TEST-DOWNLOAD.json').open('x')as f:json.dump(result,f,indent=2)
print(json.dumps(result))
