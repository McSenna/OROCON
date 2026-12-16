"""Verify the finished authorized v13 artifact before exposing a phone test link."""
from pathlib import Path
import hashlib,json,subprocess,sys
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v13-20261210-r2'
assert not sys.argv[1:],'NO_BUILD_ARGUMENTS_ACCEPTED'
assert not(R/'ARTIFACT-VERIFICATION-ATTEMPT.json').exists(),'PRESERVE_ARTIFACT_VERIFICATION_ATTEMPT'
sub=json.loads((R/'BUILD-SUBMISSION.json').read_bytes());assert sub['exit_code']==0 and sub['builds'][0]['id']=='bc1ff2ce-1aff-4194-9fe3-70449a6fc263'
statuses=[json.loads(p.read_bytes())for p in R.glob('BUILD-STATUS-*.json')]
assert any(v['build_status']=='FINISHED'and v['build_id']==sub['builds'][0]['id']for v in statuses),'FINISHED_AUTHORIZED_BUILD_REQUIRED'
tools=['download-android-v13-r2-apk.py','verify-android-v13-r2-apk.py','verify-android-v13-r2-native-presence.py','verify-v13-r2-apk-cookie-linkage.py']
pins={name:hashlib.sha256((B/'tools'/name).read_bytes()).hexdigest()for name in tools}
with(R/'ARTIFACT-VERIFICATION-ATTEMPT.json').open('x')as f:json.dump({'status':'ONE_FINISHED_ARTIFACT_VERIFICATION','build_id':sub['builds'][0]['id'],'tool_sha256':pins,'cloud_builds_started':0,'production_changes':0},f,indent=2)
for name in tools:
 p=subprocess.run([sys.executable,'-I','-S','-B',str(B/'tools'/name)],capture_output=True,text=True,timeout=240,creationflags=subprocess.CREATE_NO_WINDOW)
 with(R/(name+'.result.log')).open('x',encoding='utf-8')as f:f.write(p.stdout+p.stderr)
 if p.returncode!=0:
  print(json.dumps({'status':'V13_ARTIFACT_VERIFICATION_STOP_PRESERVE','stage':name,'exit_code':p.returncode,'new_builds':0,'production_changed':False}));raise SystemExit(1)
v=json.loads((R/'APK-VERIFICATION.json').read_bytes());native=json.loads((R/'APK-NATIVE-PRESENCE.json').read_bytes());cookie=json.loads((R/'APK-COOKIE-LINKAGE.json').read_bytes());link=json.loads((R/'APK-TEST-LINK.PRIVATE.json').read_bytes())
assert v['version_code']==13 and v['preserved_signer_matches']is True and v['sha256']==native['sha256']==cookie['sha256']
assert not cookie['legacy_missing_util_reference_dex'] and link['anonymous_download_verified']is True
result={'status':'V13_SIGNED_APK_COOKIE_FIX_VERIFIED_OWNER_PHYSICAL_ACCEPTANCE_PENDING','build_id':v['build_id'],'package':v['package'],'version_code':13,'signer_sha256':v['signer_sha256'],'sha256':v['sha256'],'bytes':v['bytes'],'api':v['api_base_url'],'corrected_cookie_classes_present':True,'legacy_missing_util_reference_absent':True,'test_download_url':link['url'],'anonymous_download_verified':True,'physical_device_tested':False,'official_website_changed':False,'new_eas_builds':0,'automatic_retry':False}
with(R/'OWNER-PHONE-TEST-DOWNLOAD.json').open('x')as f:json.dump(result,f,indent=2)
print(json.dumps(result))
