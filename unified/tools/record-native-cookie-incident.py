"""Reconcile owner physical failure and demonstrated native fix, without production."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1];E=B/'docs/verification/android-cookie-crash-20261210';R=B/'releases/android-v12-20261210-r1'
read=lambda p:json.loads(p.read_bytes())
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
evidence=['APK-AND-METADATA-EVIDENCE-V10-V11-V12.json','before-configured-inspection-release-dependencies.json','after-network-review-release-dependencies.json','NATIVE-COOKIE-JVM-REGRESSION.json','NATIVE-PHP-SESSION-r3.json','CORRECTED-NETWORK-DEX.json']
for name in evidence:
 d=read(E/name)
 if name.endswith('release-dependencies.json')or name=='NATIVE-PHP-SESSION-r3.json':assert d['status']=='PASS'
owner=R/'OWNER-PHYSICAL-ACCEPTANCE.json'
if not owner.exists():
 owner.write_text(json.dumps({'status':'V12_INITIAL_LAUNCH_PASS_LOGIN_NATIVE_COOKIE_CRASH_CONFIRMED','source':'Owner physical-device report and four supplied screenshots in this session','date':'2026-12-10','build_id':'1d425e4d-2500-44ae-9b5d-7a38e3f43d48','apk_sha256':'162fad15687b118cad0b7d58868fce2e0a4bf6f72371a192424c00e20deb9894','installation':'PASS','initial_launch':'PASS','login_screen':'PASS','login_submission':'FAIL_NATIVE_CRASH','registration':'PRODUCTION_POLICY_RESTRICTION_DISPLAYED','exception':'java.lang.NoClassDefFoundError: okhttp3/internal/Util','path':['okhttp3.JavaNetCookieJar.decodeHeaderAsJavaNetCookies','okhttp3.JavaNetCookieJar.loadForRequest','com.facebook.react.modules.network.ReactCookieJarContainer.loadForRequest'],'remaining_resident_features':'NOT_PHYSICALLY_ACCEPTED','publication_accepted':False},indent=2)+'\n')
incident={'status':'CONFIRMED_NATIVE_COOKIE_ABI_DEFECT_CORRECTED_LOCALLY_ANDROID_DEVICE_ACCEPTANCE_PENDING','root_cause':'Amplify Liveness1.13.0 -> aws-predictions2.42.0 selects OkHttp5.4.0 core while ReactNative0.81.5 and Expo filesystem select URLConnection4.9.2. Old JavaNetCookieJar references removed internal.Util.','versions_compared':[10,11,12],'v10':'core4.12.0 and internal.Util definition present','v11_v12':'core5.4.0,legacy Util referenced but not defined','correction':'Application-scoped enforced OkHttp5.4.0 BOM plus matching URLConnection5.4.0;preBuild checks exact Android family and rejects unresolved/mixed/JVM core. Amplify,camera,MLKit and privacy controls retained.','proof':{name:{'path':(E/name).relative_to(B).as_posix(),'sha256':sha(E/name)}for name in evidence},'checks':{'exact_old_failure_reproduced':True,'corrected_actual_android_cookie_decoder_on_jvm':True,'real_loopback_jvm_http_checks':13,'actual_php_mariadb_auth_checks':10,'corrected_android_network_dex_linkage':True,'actual_release_dependency_graph_and_insight':True,'physical_android_corrected_login':False,'android_vm_http_transport':False,'process_restart_cookie_persistence':False},'existing_37_mobile_form_checks':'Preserved;candidate must recheck exact source pins before reuse. No form/backend source changed by this fix.','registration':'Production policy restriction retained;complete local implementation and prior synthetic/Tesseract evidence remain separate from real biometric activation.','new_eas_builds':0,'production_r11_changed':False,'official_website_download_changed':False,'remaining':['Prepare/freeze/review version13 source candidate and exact archive','Obtain separate authorization for ONE free-plan version13 build only after available checks','Verify actual signed version13 APK dependency bytecode,package,signer,API and checksum','Owner physical login,session/background-relaunch and available resident functions;no website publication until accepted','Local/full KYC lifecycle and genuine face engine/device capture still require appropriate test evidence and institutional authorization for real records']}
(E/'INCIDENT-AND-CORRECTION.json').write_text(json.dumps(incident,indent=2)+'\n')
state=read(B/'docs/ANDROID-V12-RELEASE-STATUS.json');before=E/'V12-STATUS-BEFORE-PHYSICAL-REPORT.json'
if not before.exists():before.write_text(json.dumps(state,indent=2)+'\n')
state.update(status='V12_PHYSICAL_LOGIN_NATIVE_COOKIE_CRASH_CONFIRMED',native_crash_cause=incident['root_cause'],runtime_startup='OWNER_PHYSICAL_INITIAL_LAUNCH_PASS',login_runtime='OWNER_PHYSICAL_LOGIN_NATIVE_CRASH_FAIL',owner_physical_report=owner.relative_to(B).as_posix(),cookie_incident='docs/verification/android-cookie-crash-20261210/INCIDENT-AND-CORRECTION.json',publication_authorized=False)
state['remaining']=incident['remaining']
for name in ['docs/ANDROID-V12-RELEASE-STATUS.json','AUTHORITATIVE-BASELINE.json','docs/PRODUCTION-DEPLOYMENT-STATUS.json','docs/PRODUCTION-ISSUE-TRACKER.json','docs/FINAL-MODULE-ACCEPTANCE.json']:
 p=B/name;d=state if name.endswith('ANDROID-V12-RELEASE-STATUS.json')else read(p)
 if d is not state:
  d['android_v12_candidate']=state;d['native_cookie_incident']=incident
  if name.endswith('FINAL-MODULE-ACCEPTANCE.json'):d['status']='V12_PHYSICAL_LOGIN_FAILED_CORRECTED_NATIVE_CANDIDATE_PENDING_FULL_SYSTEM_NOT_ACCEPTED'
  if name.endswith('PRODUCTION-ISSUE-TRACKER.json')and d.get('priorities'):d['priorities'][0]['next']=incident['remaining'][0]
 p.write_text(json.dumps(d,indent=2)+'\n')
report=B/'docs/FINAL-INTEGRATED-FEATURE-REPORT.txt';text=report.read_text()
if 'V12 PHYSICAL COOKIE CRASH CONFIRMED'not in text:
 report.write_text(text+'\nV12 PHYSICAL COOKIE CRASH CONFIRMED\nOwner installation/initial launch/login-screen PASS;login submission FAIL with JavaNetCookieJar -> missing okhttp3.internal.Util. Corrected local OkHttp5.4.0 family passes resolved graph,negative/positive native class tests,13 real loopback HTTP checks,10 actual isolated PHP session checks and D8network linkage. Android VM/device corrected transport and cold-process persistence remain untested. ProductionR11 and website unchanged;version13 build not authorized/submitted. See docs/verification/android-cookie-crash-20261210/INCIDENT-AND-CORRECTION.json.\n')
manifest=B/'docs/PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';entries={line.split('  ',1)[1]for line in manifest.read_text().splitlines()}
entries.add(owner.relative_to(B).as_posix());entries.update(p.relative_to(B).as_posix()for p in E.iterdir()if p.is_file())
entries.update(p.relative_to(B).as_posix()for p in (B/'tools').glob('*cookie*.py'));entries.update(['tools/test-native-php-session.py','tools/inspect-android-network-runtime.py','tools/tests/NativeCookieRegression.java','tools/tests/NativePhpSessionRegression.java','mobile/android/app/build.gradle'])
manifest.write_text(''.join(sha(B/n)+'  '+n+'\n'for n in sorted(entries)))
print(json.dumps({'status':incident['status'],'physical_initial_launch':'PASS','physical_login':'FAIL_CONFIRMED','new_eas_builds':0,'production_changed':False}))
