"""Seal a concrete one-build review only after available checks; never submits."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v13-20261210-r1';S=R/'source';OLD=B/'releases/android-v12-20261210-r1';E=B/'docs/verification/android-cookie-crash-20261210';L=B/'docs/verification/local-development-20261210'
read=lambda p:json.loads(p.read_bytes())
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert not(R/'REVIEW-SHA256SUMS.txt').exists(),'PRESERVE_SEALED_VERSION13_REVIEW'
for name in ['PREFLIGHT-RESOURCE.json','TYPES-R2-RESOURCE.json','EXPORT-R2-RESOURCE.json']:assert read(R/name)['status']=='PASS',name
inventory=read(R/'SOURCE-INVENTORY.json');scope=read(R/'BUILD-SCOPE.json')
assert scope['version_code']==13 and inventory['files']==232
for row in inventory['inventory']:assert sha(S/row['path'])==row['sha256'],row['path']
current=(B/'mobile/android/app/build.gradle').read_text();frozen=(S/'android/app/build.gradle').read_text()
for a,z in {"applicationId oroOfficialRelease ? 'com.oroconnect.mobile' : 'com.oroconnect.mobile.kycdev'":"applicationId 'com.oroconnect.mobile'","versionCode oroOfficialRelease ? Integer.parseInt(System.getenv('OROCONNECT_RELEASE_VERSION_CODE') ?: '0') : 1":"versionCode 13"}.items():current=current.replace(a,z)
assert current==frozen,'ACTUAL_RELEASE_GRAPH_SOURCE_BINDING_REQUIRED'
for name in ['after-network-review-release-dependencies.json','NATIVE-PHP-SESSION-r3.json']:assert read(E/name)['status']=='PASS'
assert read(E/'NATIVE-COOKIE-JVM-REGRESSION.json')['status']=='NATIVE_COOKIE_JVM_NEGATIVE_AND_CORRECTED_REGRESSION_PASS'
assert read(E/'CORRECTED-NETWORK-DEX.json')['legacy_missing_util_reference_absent']is True
assert len(read(R/'OPERATOR-GUARD-TEST-r2.json')['checks'])==12 and read(R/'OPERATOR-GUARD-TEST-r2.json')['actual_eas_builds']==0
metadata=read(R/'ACCOUNT-SIGNER-ALLOWANCE.json');assert metadata['status']=='EXPO_PROJECT_AND_SIGNER_METADATA_PASS_NO_BUILD'and metadata['signer_matches_preserved_apk']is True
assert metadata['build_allowance']['subscription']=='Free'
allowance=next(m['platformBreakdown']['android']for m in metadata['build_allowance']['plan_metrics']if m['serviceMetric']=='BUILDS'and m.get('platformBreakdown',{}).get('android'))
assert allowance['value']<allowance['limit']
assert metadata['recent_android_builds']and len(metadata['recent_android_builds'])<50
assert all(r['status']in ['FINISHED','ERRORED','CANCELED']and not(r.get('appIdentifier')=='com.oroconnect.mobile'and str(r.get('appBuildVersion','')).isdigit()and int(r['appBuildVersion'])>=13)for r in metadata['recent_android_builds'])
sourcepins={row['path']:row['sha256']for row in inventory['inventory']};evidence={};total=0
for name in ['MOBILE-SCREEN-HTTP-r1.json','MOBILE-DOCUMENT-SCREEN-HTTP-r4.json']:
 p=L/name;r=read(p);assert r['status']=='ACTUAL_MOBILE_SCREENS_AXIOS_PHP_DATABASE_ACCEPTANCE_PASS'and all(v['pass']for v in r['checks'])
 for n,pin in r['source_pins'].items():
  assert sha(B/n)==pin
  if n.startswith('mobile/'):assert sourcepins[n[7:]]==pin
 total+=len(r['checks']);evidence[p.relative_to(B).as_posix()]=sha(p)
assert total==37
export=S/'.build-private/v13-release-export-r2';files=[{'path':p.relative_to(export).as_posix(),'bytes':p.stat().st_size,'sha256':sha(p)}for p in sorted(export.rglob('*'))if p.is_file()]
bundles=[r for r in files if r['path'].endswith('.hbc')];assert len(bundles)==1
body=(export/bundles[0]['path']).read_bytes();assert body[:8].hex()=='c61fbc03c103191f'and b'https://oroconnect.tech/api/index.php'in body and inventory['public_build_binding_sha256'].encode()in body
def put(name,value):
 p=R/name;raw=value if isinstance(value,bytes)else(json.dumps(value,indent=2)+'\n').encode()
 with p.open('xb')as f:f.write(raw)
put('RELEASE-EXPORT-INTEGRITY.json',{'status':'PASS','files':files,'hermes_header_verified':True,'official_api_and_binding_embedded':True,'runtime_execution':False})
put('NATIVE-NETWORK-ACCEPTANCE.json',{'status':'AVAILABLE_NATIVE_COOKIE_CORRECTION_CHECKS_PASS_ANDROID_RUNTIME_PENDING','root_cause':scope['root_cause'],'proof':scope['evidence'],'actual_release_graph_matches_frozen_native_dependency_configuration':True,'negative_control_exact_missing_util_reproduced':True,'actual_android_cookie_decoder_jvm_pass':True,'loopback_jvm_http_checks':13,'real_php_session_checks':10,'corrected_network_dex_missing_util_reference_absent':True,'actual_android_vm_http_tested':False,'physical_device_login_tested':False,'cold_process_cookie_persistence_tested':False,'production_changed':False})
put('AVAILABLE-PREBUILD-ACCEPTANCE.json',{'status':'AVAILABLE_V13_PREBUILD_CHECKS_PASS_PHYSICAL_ACCEPTANCE_PENDING','tested_candidate_inventory_sha256':sha(R/'SOURCE-INVENTORY.json'),'upload_files':232,'source_config_archive_checks':len(read(R/'PREBUILD-SOURCE-CHECKS.json')['checks']),'actual_mobile_screen_checks_reused':37,'mobile_distinct_regression_checks_reused':514,'js_and_custom_camera_source_unchanged_from_v12':True,'evidence_pins':evidence,'native_cookie_negative_control':True,'resolved_release_graph_checked':True,'actual_php_session_checks':10,'network_dex_no_legacy_util':True,'typecheck':'PASS','release_metro_hermes_export':'PASS','native_custom_module_compile':'Existing real Kotlin compile and successful v12 cloud compile reused for unchanged custom source;new full signed v13 compile pending','expo_doctor':'Prior17/18 evidence reused for unchanged JS/assets/native configuration fields;intentional maintained-native warning remains unsuppressed','android_vm_http_transport':'NOT_TESTED','cold_process_cookie_persistence':'NOT_TESTED','physical_device_acceptance':'REQUIRED_AFTER_VERIFIED_BUILD','full_signed_v13_apk':'NOT_BUILT','production_r11_changed':False,'official_download_replaced':False,'build_submitted':False})
put('PHYSICAL-ACCEPTANCE.txt',b'''VERSION13 PHYSICAL ACCEPTANCE - AFTER SIGNER/APK VERIFICATION ONLY
Install as an update;preserve application data. Check welcome/login,relaunch,
normal private resident login,invalid credentials,authenticated reads,background
and cold relaunch,expiry and logout. Do not send credentials,cookies or OTPs.
Local @fixture.invalid accounts do not log in to the production backend.
No invented production bookings,complaints,payments or identity submissions.
Use authorized real operational actions only,or the isolated fictional backend
through its separate development profile. Do not bypass verification policies.
Validate available appointments,documents,complaint tracking,notifications,
announcements,profile,history and genuine OroBot through normal authorized UI.
Real registration and biometrics remain locked pending institutional approval.
Record exact failures. No automatic retry/build/publication.
Do not replace the official website download until physical login and required
functional acceptance pass and publication is authorized.
''')
put('REGISTRATION-AND-RESIDENT-ACCEPTANCE.txt',b'''REGISTRATION AND RESIDENT ACCEPTANCE BOUNDARIES
All existing mobile forms/screens and custom camera/security sources are retained.
37 prior actual form/Axios/CSRF/PHP/MariaDB checks are reused only after exact
candidate source-pin readback. They cover appointment automatic booking,
complaint multipart submission and all3 document forms with synthetic approved
policies/fee acknowledgements,duplicate guards and administrator visibility.
Those are not proof of Android widgets,camera,attachments or production approval.
The native cookie correction now separately passes real Java/RN cookie decoding,
real JVM HTTP protocol checks,10actual isolated PHP authentication checks and
Android network DEX type linkage. Physical Android transport remains required.
Local registration evidence:REGISTRATION-CLIENT-HTTP-r4 and
REGISTRATION-ADMIN-SYNC-r1 verify fictional multipart capture fixture,genuine
Tesseract extraction,field confirmation,captured OTP,intake/admin queue sync,
status-only pending login and denial of incomplete-biometric activation.
That does not prove native selfie capture,complete genuine YuNet/SFace decision,
encrypted evidence lifecycle,manual final approval and activated applicant login.
Those remain explicit local/device acceptance items;no biometric score fabricated.
Production CoreReleasePolicy scope core-services-kyc-disabled requires
public_registration_authorized,real_id_processing_authorized,
biometric_processing_authorized and automatic_account_activation_authorized
all false in runtime and signed release record. Ordinary registration cannot be
enabled merely by changing the mobile notice. A separately authorized policy
and signed release scope are required for any non-biometric registration route.
Keep OTP,manual review,consent,evidence access/retention and account safeguards.
No institutional approval,fee,reviewer/cashier assignment or reference is invented.
Prior accepted web Qwen and database relationship evidence remain preserved.
Current corrected local admin UI is not declared deployed by this Android packet.
''')
notes=f'''VERSION13 ONE FREE-PLAN BUILD REVIEW - NOT SUBMITTED
Confirmed physical v12 login crash:old JavaNetCookieJar references absent
okhttp3.internal.Util. Actual release graph identifies Amplify Liveness1.13.0 ->
aws-predictions2.42.0 -> core5.4.0,while RN0.81.5/Expo choose URLConnection4.9.2.
v10 contains core4.12.0+Util;v11/v12 contain core5.4.0 without the Util definition.
Fix:application-scoped enforced OkHttp5.4.0 BOM and matching URLConnection,
including JavaNetCookieJar and coroutines;preBuild rejects incomplete/mixed/JVM
core graphs. No dummy Util,cookie disabling,HTTPS bypass or feature removal.
232public source files;only3 uploaded files differ from v12. Existing project,
package com.oroconnect.mobile,original signer,official API and camera retained.
636config/archive checks,TypeScript,Hermes release export,actual release graph,
dependencyInsight,new native guard,negative-control crash reproduction,actual
Android cookie decoder on JVM,13real JVM HTTP checks,10actual isolated PHP auth
checks and D8network linkage pass. 514JS assertions and37form/database checks
are reused with unchanged source;they are not Android runtime evidence.
12inert operator guards pass;no actual build/network submission occurred in them.
Free Android allowance observed:{allowance['value']}/{allowance['limit']};original
signer matches;no active or existing version13 build. Operator rechecks all
conditions,freezes credentials and records one attempt before submission.
No paid fallback,new project/key,automatic retry or production change.
IMPORTANT TEST LIMIT:corrected Android VM HTTP,full signed v13 compilation,
cold-process Android CookieManager persistence and physical login remain
unverified. JVM/DEX tests do not replace these. This is a candidate for one
separately authorized cloud build and subsequent owner physical acceptance.
Production registration/biometrics and missing-document-policy actions remain
restricted. Complete local registration/native KYC acceptance remains separate.
Keep productionR11 and the official website download unchanged. Publish only
after verified signer/package/code13/API/checksum and required physical success.
'''
put('APPROVAL-NOTES.txt',notes.encode())
names=['APPROVAL-NOTES.txt','PHYSICAL-ACCEPTANCE.txt','REGISTRATION-AND-RESIDENT-ACCEPTANCE.txt','BUILD-SCOPE.json','SOURCE-INVENTORY.json','SOURCE-SHA256SUMS.txt','V12-TO-V13-DELTA.json','PUBLIC-ARCHIVE-INTEGRITY.json','ARCHIVE-INSPECTION.json','PREBUILD-SOURCE-CHECKS.json','NATIVE-NETWORK-ACCEPTANCE.json','AVAILABLE-PREBUILD-ACCEPTANCE.json','RELEASE-EXPORT-INTEGRITY.json','ACCOUNT-SIGNER-ALLOWANCE.json','PREFLIGHT-RESOURCE.json','TYPES-R2-RESOURCE.json','EXPORT-R2-RESOURCE.json','OPERATOR-GUARD-TEST-r2.json','start-build.cjs','remote-metadata.cjs']
manifest=''.join(sha(R/name)+'  '+name+'\n'for name in sorted(names));put('REVIEW-SHA256SUMS.txt',manifest.encode())
print(json.dumps({'status':'V13_NATIVE_COOKIE_CORRECTION_ONE_BUILD_REVIEW_SEALED_NOT_SUBMITTED','review_sha256':hashlib.sha256(manifest.encode()).hexdigest(),'source_files':232,'official_download_changed':False,'new_eas_builds':0,'physical_acceptance_pending':True}))
