"""Record a prepared, separately unauthorized v13;never submit or publish."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v13-20261210-r1';E=B/'docs/verification/android-cookie-crash-20261210'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
verification=read(R/'FINAL-REVIEW-READBACK.json');assert verification['new_eas_builds']==0
state={'status':'VERSION13_COOKIE_FIX_REVIEW_READY_SEPARATE_ONE_BUILD_AUTHORIZATION_REQUIRED','date':'2026-12-10','candidate':R.relative_to(B).as_posix(),'version_code':13,'review_sha256':verification['review_sha256'],'start_script_sha256':sha(R/'start-build.cjs'),'source_files':232,'changed_uploaded_files':['.easignore','android/app/build.gradle','eas.json'],'original_project_package_signer_and_official_api_preserved':True,'root_cause':'CONFIRMED_MIXED_OKHTTP_COOKIE_ABI','checks':{'source_config_archive':636,'actual_android_cookie_decoder_on_jvm':'PASS','old_crash_negative_control':'PASS','jvm_loopback_http':13,'actual_php_mariadb_session':10,'actual_release_graph_and_insight':'PASS','network_d8_linkage':'PASS','typescript':'PASS','hermes_release_export':'PASS','operator_inert_guards':12,'previous_514_js_tests_and_37_form_checks':'EXACT_SOURCE_REUSED_NOT_NATIVE_PROOF'},'not_yet_tested':['Actual corrected Android VM HTTP transport','Full signed version13 compilation and APK verification','Physical device login and resident acceptance','Cold-process Android session persistence','Complete local genuine facial/manual-review activation lifecycle'],'institutional_restrictions':['Real public registration,identity capture and biometrics remain restricted','Missing document fee/requirements/staff policies remain restricted'],'new_eas_builds':0,'build_authorized':False,'production_r11_changed':False,'official_website_download_changed':False,'automatic_retry':False,'publication_authorized':False}
(B/'docs/ANDROID-V13-RELEASE-STATUS.json').write_text(json.dumps(state,indent=2)+'\n')
for name in ['AUTHORITATIVE-BASELINE.json','docs/PRODUCTION-DEPLOYMENT-STATUS.json','docs/PRODUCTION-ISSUE-TRACKER.json','docs/FINAL-MODULE-ACCEPTANCE.json']:
 p=B/name;d=read(p);d['android_v13_candidate']=state
 if name.endswith('FINAL-MODULE-ACCEPTANCE.json'):d['status']='V13_NATIVE_COOKIE_FIX_REVIEW_READY_SYSTEM_PHYSICAL_ACCEPTANCE_PENDING'
 if name.endswith('PRODUCTION-ISSUE-TRACKER.json')and d.get('priorities'):d['priorities'][0]['next']='Separate owner approval for ONE free-plan version13 build under '+verification['review_sha256']+'. Then verify signed APK and physical login/functions before any publication.'
 p.write_text(json.dumps(d,indent=2)+'\n')
report=B/'docs/FINAL-INTEGRATED-FEATURE-REPORT.txt';text=report.read_text()
if 'VERSION13 COOKIE CORRECTION REVIEW READY'not in text:report.write_text(text+'\nVERSION13 COOKIE CORRECTION REVIEW READY\n'+json.dumps(state,indent=2)+'\n')
manifest=B/'docs/PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';entries={line.split('  ',1)[1]for line in manifest.read_text().splitlines()}
entries.add('docs/ANDROID-V13-RELEASE-STATUS.json');entries.update(p.relative_to(B).as_posix()for p in R.iterdir()if p.is_file()and p.suffix in ['.json','.txt','.cjs'])
entries.update(p.relative_to(B).as_posix()for p in E.iterdir()if p.is_file())
entries.update(p.relative_to(B).as_posix()for p in (B/'tools').iterdir()if p.is_file()and any(k in p.name for k in ['cookie','v13']))
manifest.write_text(''.join(sha(B/name)+'  '+name+'\n'for name in sorted(entries)))
print(json.dumps({'status':state['status'],'review_sha256':state['review_sha256'],'new_eas_builds':0,'production_changed':False}))
