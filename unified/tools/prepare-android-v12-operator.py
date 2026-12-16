"""Prepare a one-attempt build operator; does not invoke it or contact Expo."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v12-20261210-r1';OLD=B/'releases/android-20261209-r6'
assert not(R/'start-build.cjs').exists(),'PRESERVE_EXISTING_V12_OPERATOR'
text=(OLD/'start-build.cjs').read_text(encoding='utf-8')
text=text.replace('archive.actual_files===230&&inventory.files===230','archive.actual_files===inventory.files&&inventory.files===232')
text=text.replace('scope.version_code===11','scope.version_code===12').replace('cfg.android.versionCode===11','cfg.android.versionCode===12')
text=text.replace("String(gradle.resolveConfigValue(parsed,'versionCode',context.flavor))==='11'","String(gradle.resolveConfigValue(parsed,'versionCode',context.flavor))==='12'")
text=text.replace('version_code:11','version_code:12').replace("String(builds[0].appBuildVersion)==='11'","String(builds[0].appBuildVersion)==='12'")
start=text.index("  const nativeCompile=read('NATIVE-FOCUSED-ONLINE-COMPILE-RESULT.json');")
end=text.index("  const profile=JSON.parse",start)
text=text[:start]+'''  const preflight=read('PREBUILD-SOURCE-CHECKS.json');
  const acceptance=read('AVAILABLE-PREBUILD-ACCEPTANCE.json');
  check(preflight.status==='PASS'&&preflight.original_custom_module_compilation_reused===true,'FROZEN_NATIVE_SOURCE_AND_CONFIG_CHECKS_REQUIRED');
  check(acceptance.status==='AVAILABLE_V12_PREBUILD_CHECKS_PASS_PHYSICAL_ACCEPTANCE_PENDING'
    &&acceptance.tested_candidate_inventory_sha256===hash(fs.readFileSync(path.join(root,'SOURCE-INVENTORY.json')))
    &&acceptance.actual_mobile_screen_checks_reused===37,'CURRENT_CANDIDATE_ACCEPTANCE_REQUIRED');
'''+text[end:]
text=text.replace("&&metadata.latest_official_version?.buildVersion==='10'","&&Number(metadata.latest_official_version?.buildVersion)<=11")
text=text.replace("check(Array.isArray(metadata.recent_android_builds)&&metadata.recent_android_builds.every(x=>['FINISHED','ERRORED','CANCELED'].includes(x.status)),", "check(Array.isArray(metadata.recent_android_builds)&&metadata.recent_android_builds.length<50&&metadata.recent_android_builds.every(x=>['FINISHED','ERRORED','CANCELED'].includes(x.status)&&!(x.appIdentifier===scope.android_package&&/^\\d+$/.test(String(x.appBuildVersion))&&Number(x.appBuildVersion)>=12)),")
text=text.replace("'OROCONNECT_LOCAL_CAPTURE_BUILD']","'OROCONNECT_LOCAL_CAPTURE_BUILD','OROCONNECT_LOCAL_EXPO_GO','EXPO_PUBLIC_LOCAL_EXPO_GO']")
assert 'version_code:11'not in text and '===230'not in text
(R/'start-build.cjs').write_text(text,encoding='utf-8',newline='\n')
remote=R/'remote-metadata.cjs';s=remote.read_text(encoding='utf-8');assert s.count('builds(limit: 5,')==1
s=s.replace('builds(limit: 5,','builds(limit: 50,')
# Use the authenticated HTTP server date for current allowance, not a drifting PC clock.
s=s.replace("  async function query(text, variables) {","  let serverDate=null;\n  async function query(text, variables) {")
s=s.replace("    check(response.ok, 'EXPO_READ_ONLY_HTTP_FAILED');","    check(response.ok, 'EXPO_READ_ONLY_HTTP_FAILED');\n    const date=Date.parse(response.headers.get('date')||'');if(Number.isFinite(date))serverDate=new Date(date).toISOString();")
s=s.replace("date: new Date().toISOString()","date: serverDate||new Date().toISOString()")
remote.write_text(s,encoding='utf-8',newline='\n')
print(json.dumps({'status':'ONE_BUILD_OPERATOR_PREPARED_NOT_EXECUTED','version_code':12,'no_automatic_retry':True,'fresh_signer_quota_duplicate_guards':True,'publication_included':False}))
