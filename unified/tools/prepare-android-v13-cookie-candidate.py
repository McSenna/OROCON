"""Freeze a narrow version13 correction. No cloud build or production access."""
from pathlib import Path
import hashlib,io,json,shutil,subprocess,tarfile
B=Path(__file__).resolve().parents[1];M=B/'mobile';OLD=B/'releases/android-v12-20261210-r1';R=B/'releases/android-v13-20261210-r1'
sha=lambda raw:hashlib.sha256(raw).hexdigest()
encode=lambda value:(json.dumps(value,indent=2)+'\n').encode()
assert not R.exists(),'PRESERVE_VERSION13_CANDIDATE'
E=B/'docs/verification/android-cookie-crash-20261210'
proofs=['after-network-review-release-dependencies.json','NATIVE-COOKIE-JVM-REGRESSION.json','NATIVE-PHP-SESSION-r3.json','CORRECTED-NETWORK-DEX.json']
for name in proofs:
 value=json.loads((E/name).read_bytes());assert value['status']in ['PASS','NATIVE_COOKIE_JVM_NEGATIVE_AND_CORRECTED_REGRESSION_PASS','CORRECTED_ANDROID_NETWORK_DEX_LINKAGE_PASS']
old=json.loads((OLD/'SOURCE-INVENTORY.json').read_bytes())
leaves=[v['path']for v in old['inventory']];assert len(leaves)==232
inputs={}
for name in leaves:
 if name in ['eas-ensure-android-sdk.cjs','.easignore']:raw=(OLD/'source'/name).read_bytes()
 else:
  p=M/name;assert p.is_file()and not p.is_symlink();raw=p.read_bytes()
 inputs[name]=raw
# No loss of any implemented runtime screen, form, camera or security source.
oldpins={v['path']:v['sha256']for v in old['inventory']}
changed=[n for n,v in inputs.items()if sha(v)!=oldpins[n]]
assert set(changed)=={'android/app/build.gradle','eas.json','package.json'},changed
scope={'schema':'oroconnect.android-build-scope.v3','date':'2026-12-10','status':'CANDIDATE_PREPARED_BUILD_NOT_AUTHORIZED',
 'project_id':'611892ec-c705-455a-99dd-8983f07c95ae','project':'@ianjames123/oroconnect-mobile','android_package':'com.oroconnect.mobile','version_code':13,'version_name':'1.0.0',
 'signer_sha256':'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b','api':'https://oroconnect.tech/api/index.php','subscription':'Free','resource_class':'medium','release_scope':'core-services-kyc-disabled',
 'root_cause':'Physical v12 login crash:Amplify aws-predictions2.42.0 upgrades core to5.4.0 while RN/Expo retain URLConnection4.9.2;legacy JavaNetCookieJar references absent okhttp3.internal.Util.',
 'correction':'App-scoped enforced OkHttp5.4.0 BOM and matching URLConnection;preBuild rejects incomplete/mixed/JVM core release graph. No Amplify,camera,MLKit,local KYC or existing feature removed.',
 'evidence':{name:{'path':(E/name).relative_to(B).as_posix(),'sha256':sha((E/name).read_bytes())}for name in proofs},
 'native_android_vm_login_tested':False,'owner_physical_corrected_login_tested':False,'cold_process_cookie_persistence_tested':False,
 'test_boundaries':'Actual Android/RN cookie bytecode runs on JVM;real HTTP uses Square JVM variant;actual isolated PHP session test passes. D8network linkage and actual app release graph pass. Full signed Android/phone acceptance still required.',
 'paid_services_authorized':False,'new_eas_build_authorized':False,'automatic_retry':False,'publication_authorized':False,'production_r11_changed':False,
 'real_id_processing_authorized':False,'biometric_processing_authorized':False,'document_policy_restrictions_preserved':True,
 'current_source_inputs':[{'path':n,'sha256':sha(v)}for n,v in sorted(inputs.items())],
 'transforms':['Official version code13 and new public source binding','Native literal package/code13 for EAS parser','Existing post-install SDK hook and deny-by-default exact upload allowlist']}
R.mkdir();(R/'BUILD-SCOPE.json').write_bytes(encode(scope));pin=sha((R/'BUILD-SCOPE.json').read_bytes())
for name,raw in inputs.items():
 p=R/'source'/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)
S=R/'source';profile=json.loads((S/'eas.json').read_bytes());profile['build']['consolidated-release']['env'].update(OROCONNECT_RELEASE_VERSION_CODE='13',EXPO_PUBLIC_RELEASE_APPROVAL_SHA256=pin);(S/'eas.json').write_bytes(encode(profile))
g=S/'android/app/build.gradle';raw=g.read_text()
for oldtext,newtext in {"applicationId oroOfficialRelease ? 'com.oroconnect.mobile' : 'com.oroconnect.mobile.kycdev'":"applicationId 'com.oroconnect.mobile'","versionCode oroOfficialRelease ? Integer.parseInt(System.getenv('OROCONNECT_RELEASE_VERSION_CODE') ?: '0') : 1":"versionCode 13"}.items():
 assert raw.count(oldtext)==1;raw=raw.replace(oldtext,newtext)
g.write_text(raw,newline='\n')
package=json.loads((S/'package.json').read_bytes());package['scripts']['eas-build-post-install']='node eas-ensure-android-sdk.cjs';(S/'package.json').write_bytes(encode(package))
assert sha((S/'eas-ensure-android-sdk.cjs').read_bytes())==sha((B/'tools/ensure-android-native-sdk.cjs').read_bytes())
(S/'.easignore').write_bytes(inputs['.easignore'].replace(b'v12',b'v13'))
inventory=[{'path':n,'bytes':(S/n).stat().st_size,'sha256':sha((S/n).read_bytes())}for n in sorted(leaves)]
(R/'SOURCE-INVENTORY.json').write_bytes(encode({'files':232,'inventory':inventory,'public_build_binding_sha256':pin,'source_uploaded':False,'build_started':False}))
(R/'SOURCE-SHA256SUMS.txt').write_text(''.join(v['sha256']+'  '+v['path']+'\n'for v in inventory))
delta=[v['path']for v in inventory if v['sha256']!=oldpins[v['path']]]
assert set(delta)=={'.easignore','android/app/build.gradle','eas.json'},delta
(R/'V12-TO-V13-DELTA.json').write_bytes(encode({'changed':delta,'added':[],'removed':[],'unchanged_application_files':229,'all_js_ts_camera_security_source_identical':True,'prior_514_js_tests_reused_not_native_runtime_proof':True,'prior_37_form_php_checks_reused_not_android_runtime_proof':True}))
with tarfile.open(R/'PUBLIC-SOURCE.tar','x',format=tarfile.USTAR_FORMAT)as tar:
 for v in inventory:
  info=tarfile.TarInfo(v['path']);info.size=v['bytes'];info.uid=info.gid=info.mtime=0;info.mode=0o755 if v['path']=='android/gradlew'else 0o644;tar.addfile(info,io.BytesIO((S/v['path']).read_bytes()))
with tarfile.open(R/'PUBLIC-SOURCE.tar')as tar:
 assert len(tar.getmembers())==232
 for member,row in zip(tar.getmembers(),inventory):assert member.isfile()and member.name==row['path']and sha(tar.extractfile(member).read())==row['sha256']
(R/'PUBLIC-ARCHIVE-INTEGRITY.json').write_bytes(encode({'status':'PASS','files':232,'bytes':(R/'PUBLIC-SOURCE.tar').stat().st_size,'sha256':sha((R/'PUBLIC-SOURCE.tar').read_bytes()),'credentials_included':False,'build_started':False}))
# Local dependency junction is outside the exact upload allowlist.
p=subprocess.run(['cmd.exe','/d','/c','mklink','/J',str(S/'node_modules'),str(M/'node_modules')],capture_output=True,text=True);assert p.returncode==0,'EXISTING_DEPENDENCY_JUNCTION_REQUIRED'
check=(B/'tools/check-android-v12-candidate.cjs').read_text();check=check.replace('android-v12-20261210-r1','android-v13-20261210-r1').replace('resolved.android.versionCode===12','resolved.android.versionCode===13').replace("context.flavor))==='12'","context.flavor))==='13'").replace('V12','V13')
check=check.replace("runtime_crash_cause:'UNCONFIRMED'","runtime_crash_cause:'CONFIRMED_OKHTTP_COOKIE_ABI_MISMATCH'")
needle="check('original_signer_and_no_debug_release',"
at=check.index(needle);check=check[:at]+"check('okhttp_aligned_bom',gradle.includes(\"implementation(enforcedPlatform('com.squareup.okhttp3:okhttp-bom:5.4.0'))\")&&gradle.includes(\"implementation('com.squareup.okhttp3:okhttp-urlconnection:5.4.0')\"));\n check('prebuild_native_cookie_guard',gradle.includes(\"tasks.named('preBuild').configure { dependsOn(oroNetworkRuntimeCheck) }\")&&gradle.includes(\"names.contains('okhttp-jvm')\"));\n "+check[at:]
tool=B/'tools/check-android-v13-candidate.cjs';assert not tool.exists();tool.write_text(check)
print(json.dumps({'status':'VERSION13_NATIVE_COOKIE_CORRECTION_FROZEN_NOT_SUBMITTED','source_files':232,'changed_uploaded_files':delta,'public_binding_sha256':pin,'production_changed':False,'new_eas_builds':0,'android_physical_login_pending':True}))
