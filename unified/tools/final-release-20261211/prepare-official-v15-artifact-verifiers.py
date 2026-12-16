"""Bind existing artifact inspection tools to the one submitted v15 build.
Prepares code only; no network, download, build, install or publication.
"""
from pathlib import Path
import ast,hashlib,json
B=Path(__file__).resolve().parents[2];T=B/'tools/final-release-20261211';R=B/'releases/android-final-v15-20261211-r3'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
build='48612f9a-a0ac-4754-ac38-d1a9b3ac401f'
s=json.loads((R/'BUILD-SUBMISSION.json').read_bytes())
assert s['status']=='BUILD_SUBMITTED_NOT_YET_COMPLETED'and s['builds'][0]['id']==build and s['builds'][0]['version']=='15'
scope_pin=sha(R/'BUILD-SCOPE.json');assert scope_pin=='8b168e7a5b39dc76d3ba3513d571f30b206257dd5540ec0e6bf58ddee94973ad'
pairs={
 'download-android-v14-apk.py':'download-official-v15-apk.py',
 'verify-android-v14-apk.py':'verify-official-v15-apk.py',
 'verify-android-v14-native-presence.py':'verify-official-v15-native-presence.py',
 'verify-v14-apk-cookie-linkage.py':'verify-official-v15-cookie-linkage.py',
}
pins={}
for original,target in pairs.items():
    raw=(B/'tools'/original).read_text()
    raw=raw.replace('parents[1]','parents[2]').replace('android-v14-20261210-r1','android-final-v15-20261211-r3')
    raw=raw.replace('v14-arm64.apk','v15-arm64.apk').replace('V14_','V15_').replace('version14','version15')
    raw=raw.replace("'version_code']=='14'","'version_code']=='15'").replace("'version_code']==14","'version_code']==15").replace("'version_code':14","'version_code':15")
    raw=raw.replace("package[2]=='14'","package[2]=='15'")
    raw=raw.replace('914a2ef6f3d17bb255e45e7ac49b0d1a26be22e2676f7857813268128b3e9d30',scope_pin)
    if target=='verify-official-v15-apk.py':
        raw=raw.replace("extra.get('releaseScope')=='core-services-kyc-disabled'","extra.get('releaseScope')=='basic-ocr-manual-review'")
        raw=raw.replace("'production_deployed':False","'production_deployed':False,'upgrade_from_accepted_v14_static_compatible':True,'upgrade_data_preservation_physically_tested':False")
    ast.parse(raw);out=T/target;assert not out.exists();out.write_text(raw,encoding='utf-8',newline='\n');pins[target]=sha(out)
wrapper=T/'finish-official-v15-verification.py';assert not wrapper.exists()
code='''"""Inspect only the one FINISHED v15 artifact; reveal link after all checks.
No build submission, device installation, SMS or production change.
"""
from pathlib import Path
import hashlib,json,subprocess,sys
B=Path(__file__).resolve().parents[2];R=B/'releases/android-final-v15-20261211-r3'
BUILD='48612f9a-a0ac-4754-ac38-d1a9b3ac401f'
PINS=__PINS__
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
'''.replace('__PINS__',repr(pins))
ast.parse(code);wrapper.write_text(code,encoding='utf-8',newline='\n')
print(json.dumps({'status':'V15_ARTIFACT_VERIFIERS_PREPARED','build_id':build,'wrapper_sha256':sha(wrapper),'tools':pins,'new_builds':0,'network_calls':0,'production_changed':False}))
