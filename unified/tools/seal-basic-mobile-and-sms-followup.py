"""Independent follow-up review; no production adapter,build submission or SMS dispatch."""
from pathlib import Path,PurePosixPath
from datetime import datetime,timezone
import hashlib,json,shutil,subprocess
B=Path(__file__).resolve().parents[1];D=B/'docs';L=D/'verification/local-development-20261210';F=B/'releases/android-v14-20261210-r1';R=B/'releases/basic-manual-local-review-20261210-r2'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
def write(p,v):p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
assert not R.exists(),'PRESERVE_FOLLOWUP_REVIEW';now=datetime.now(timezone.utc).isoformat()
for name in ['BASIC-MOBILE-REGRESSION-RESOURCE-r3.json','BASIC-MOBILE-TYPES-RESOURCE-r3.json','REGISTRATION-ADMIN-OTP-BROWSER-BOUND-r9.json']:assert read(L/name)['status']=='PASS'
assert '# pass 48' in(L/'BASIC-MOBILE-REGRESSION-r3.log').read_text()
browser=read(L/'registration-otp-real-browser-r9/RESULT.json');assert browser['actual_staff_approval_commit']is True and browser['actual_fixture_evidence_rendered']is True and browser['browser_writes']==1
assert read(L/'REGISTRATION-ADMIN-OTP-BROWSER-BOUND-r9.json')['fresh_normal_resident_login_after_browser_approval']is True
assert sha(F/'REVIEW-SHA256SUMS.txt')=='36cc8ea7961b74e335ebafbaa3039e9f6331e6964966ebff633d2ee8b6affa97'
frozen_count=0;native=[];mobile_delta=[]
for line in(F/'SOURCE-SHA256SUMS.txt').read_text().splitlines():
 pin,name=line.split('  ',1);rel=PurePosixPath(name);assert not rel.is_absolute()and'..'not in rel.parts
 assert sha(F/'source'/name)==pin,'ACCEPTED_FROZEN_V14_SOURCE_CHANGED';frozen_count+=1
 if name.startswith(('android/','modules/'))and name!='android/app/build.gradle':
  assert sha(B/'mobile'/name)==pin,'ACCEPTED_NATIVE_V14_BASELINE_CHANGED';native.append(name)
 elif name.startswith('src/')and sha(B/'mobile'/name)!=pin:mobile_delta.append('mobile/'+name)
gradle=(B/'mobile/android/app/build.gradle').read_text(encoding='utf-8')
for old,new in {"applicationId oroOfficialRelease ? 'com.oroconnect.mobile' : 'com.oroconnect.mobile.kycdev'":"applicationId 'com.oroconnect.mobile'","versionCode oroOfficialRelease ? Integer.parseInt(System.getenv('OROCONNECT_RELEASE_VERSION_CODE') ?: '0') : 1":"versionCode 14"}.items():
 assert gradle.count(old)==1;gradle=gradle.replace(old,new)
assert gradle==(F/'source/android/app/build.gradle').read_text(encoding='utf-8'),'NATIVE_GRADLE_OUTSIDE_REVIEWED_LITERAL_PACKAGE_VERSION_TRANSFORMS'
for name in ['package.json','package-lock.json']:
 a=read(B/'mobile'/name);b=read(F/'source'/name)
 for key in(['dependencies','devDependencies','overrides']if name=='package.json'else['packages']):assert a[key]==b[key],'ACCEPTED_DEPENDENCY_GRAPH_CHANGED'
previous=B/'releases/basic-manual-local-review-20261210-r1/review-source'
sources=[p.relative_to(previous).as_posix()for p in previous.rglob('*')if p.is_file()]
sources+=mobile_delta+['mobile/src/features/module01aIntegration/submissionOutcome.ts','mobile/src/features/module01aIntegration/basicCapabilities.ts','mobile/src/features/module01aIntegration/BasicRegistrationEntry.tsx','mobile/tests/basicManualRegistration.test.cjs','backend/services/TextBeeV1Contract.php','backend/tests/TextBeeV1ContractTest.php']
sources=sorted(set(sources));php=[]
for n in sources:
 if n.endswith('.php'):
  p=subprocess.run(['C:/xampp/php/php.exe','-n','-l',str(B/n)],capture_output=True,timeout=10,creationflags=subprocess.CREATE_NO_WINDOW);assert p.returncode==0,'SOURCE_PHP_SYNTAX_REQUIRED';php.append(n)
R.mkdir()
for n in sources:
 target=R/'review-source'/n;target.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(B/n,target)
for n in ['BASIC-MOBILE-REGRESSION-RESOURCE-r1.json','BASIC-MOBILE-REGRESSION-RESOURCE-r2.json','BASIC-MOBILE-REGRESSION-RESOURCE-r3.json','BASIC-MOBILE-TYPES-RESOURCE-r3.json','BASIC-MOBILE-REGRESSION-r2.log','BASIC-MOBILE-REGRESSION-r3.log','BASIC-PUBLIC-CAPABILITY-HTTP-r1.json','BASIC-BROWSER-PENDING-FIXTURE-r1.json','REGISTRATION-ADMIN-OTP-BROWSER-BOUND-r9.json','registration-otp-real-browser-r9/RESULT.json']:
 target=R/'evidence'/n;target.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(L/n,target)
contract={'status':'PASS_OBSERVED_OFFLINE_EXECUTION','checks':39,'source_sha256':sha(B/'backend/services/TextBeeV1Contract.php'),'test_sha256':sha(B/'backend/tests/TextBeeV1ContractTest.php'),'network_calls':0,'sms_sent':0,'keys_read':0,'dispatcher_wired':False,'production_changed':False}
write(L/'TEXTBEE-V1-OFFLINE-CONTRACT.json',contract);write(R/'evidence/TEXTBEE-V1-OFFLINE-CONTRACT.json',contract)
for n in ['BASIC-REGISTRATION-ACTIVATION-CHECKLIST.txt','REMAINING-PRODUCTION-CONFIGURATION-DECISIONS.txt','TEXTBEE-CURRENT-CONTRACT-REVIEW.txt']:shutil.copyfile(D/n,R/n)
summary={'status':'BASIC_MANUAL_MOBILE_AND_TEXTBEE_OFFLINE_FOLLOWUP_REVIEW_ONLY','recorded_at':now,'source_files':len(sources),'php_syntax_files':len(php),'accepted_v14_frozen_files_verified_unchanged':frozen_count,'accepted_v14_current_native_files_unchanged':len(native),
 'gradle_matches_accepted_release_with_existing_literal_package_version_transforms':True,'dependency_graph_unchanged':True,
 'mobile_changes':mobile_delta,'new_mobile_features':['Server capability entry gate before identity capture','Basic pending receipt -> status login instead of mandatory facial KYC','Separate future basic scope from enhanced facial routes','Lazy registration transport preserves normal startup import boundary'],
 'verification':{'actual_local_registration_http_checks':52,'staff_component_cases':9,'affected_mobile_cases':48,'typescript':'PASS','compiled_admin_1440_and_390':'PASS','actual_browser_encrypted_evidence_and_one_manual_approval':'PASS','normal_fresh_resident_login_after_browser_approval':'PASS','textbee_offline_contract_checks':39},
 'native_basic_mobile_tested':False,'genuine_registration_gmail_tested':False,'production_registration_adapter_implemented':False,'textbee_dispatcher_wired':False,'textbee_account_or_quota_verified':False,'sms_sent':0,'new_eas_builds':0,'production_changed':False,'public_download_changed':False,'local_adapter_files':'DO_NOT_DEPLOY_TO_PRODUCTION','schema_migration_required_for_tested_local_path':False}
write(R/'REVIEW.json',summary)
(R/'READ-ME.txt').write_text('INDEPENDENT LOCAL SOURCE REVIEW — NOT A PRODUCTION ACTIVATION OR APK CANDIDATE\n\nThe approved237-file v14 source and original-signed APK remain unchanged. This folder contains separate follow-up source and sanitized evidence. No build submission,production cutover,credentials,private policy,mailbox,account database or SMS send operator is included. The fictional runtime/integration adapter must never be copied into production as an identity admission mechanism.\n\nActual compiled staff evidence view/approval and fresh login passed against the isolated fictional database. Mobile receipt/capability/nav logic passed affected tests and TypeScript;basic native registration and real Gmail delivery remain untested.\n\nTextBeeV1Contract is offline only and not connected to SMSService or the dispatcher. Existing source still uses the older route. Bind and review the committed delivery ID/provider batch ID transport before separately authorized live acceptance. Published Free limits are not observed account quota.\n\nFinal release requires the approved notices/profiles/retention/key/reviewer/Masterlist rules,reviewed production adapter,basic mobile capture/runtime acceptance,genuine registration Gmail delivery,document policy configuration,TextBee private readiness and separately approved live test,then final guarded cutover/publication. No new EAS build authorization is requested by this packet.\n')
files=sorted(p for p in R.rglob('*')if p.is_file());(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p)+'  '+p.relative_to(R).as_posix()+'\n'for p in files))
for rel in ['docs/ANDROID-V14-RELEASE-STATUS.json','AUTHORITATIVE-BASELINE.json','docs/PRODUCTION-DEPLOYMENT-STATUS.json','docs/PRODUCTION-ISSUE-TRACKER.json','docs/FINAL-MODULE-ACCEPTANCE.json']:
 p=B/rel;v=read(p);v.update(updated_at=now,basic_followup_review=R.relative_to(B).as_posix(),basic_actual_browser_approval_and_fresh_login='PASS',basic_mobile_affected_tests=48,basic_mobile_typescript='PASS',textbee_offline_contract='PASS_NOT_WIRED_NO_LIVE_ACCEPTANCE')
 if rel.endswith('ANDROID-V14-RELEASE-STATUS.json'):
  v['basic_registration'].update(actual_compiled_admin_decision='PASS',mobile_followup_javascript='IMPLEMENTED_TESTED_NOT_BUILT',mobile_followup_tests=48,typescript='PASS',native_basic_registration='NOT TESTED')
 write(p,v)
p=D/'FINAL-RELEASE-COMPOSITION.json';v=read(p);v.update(basic_followup_review=R.relative_to(B).as_posix(),basic_followup_manifest_sha256=sha(R/'REVIEW-SHA256SUMS.txt'),textbee_contract_review='docs/TEXTBEE-CURRENT-CONTRACT-REVIEW.txt',actual_compiled_admin_manual_activation='PASS_FICTIONAL_ONLY',basic_mobile_followup='AFFECTED_TESTS_AND_TYPES_PASS_NOT_BUILT');write(p,v)
for name in ['V14-LOCAL-ENGINEERING-CHECKPOINT.txt','FINAL-INTEGRATED-FEATURE-REPORT.txt']:
 p=D/name;s=p.read_text(encoding='utf-8');s+='\nFOLLOW-UP '+now+'\nActual compiled390/1440 admin evidence viewing/manual approval/fresh resident login PASS;48 affected mobile checks and final TypeScript PASS. Future basic mobile entry is server-capability controlled;enhanced facial routes remain separate. New mobile JavaScript is not in accepted v14 and has not been built.\nTextBee current contract reviewed against official API documentation;offline request/response/free-usage contract39checks PASS,no key or send. Active legacy sender is not rewired. Production adapter,real Gmail registration delivery,basic native acceptance and external policy/gateway decisions remain open.\n';p.write_text(s,encoding='utf-8')
manifest=D/'PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';names={line.split('  ',1)[1]for line in manifest.read_text().splitlines()};names.update(sources)
names.update(p.relative_to(B).as_posix()for p in(B/'tools/local-development').iterdir()if p.is_file()and p.suffix in ['.py','.php','.cjs'])
names.update(['tools/seal-basic-mobile-and-sms-followup.py','tools/prepare-basic-actual-browser-decision.py','tools/visual-basic-admin-decision-r9.cjs','tools/run-basic-admin-browser-decision-r9.py','docs/TEXTBEE-CURRENT-CONTRACT-REVIEW.txt',R.relative_to(B).as_posix()+'/REVIEW-SHA256SUMS.txt'])
names.update(p.relative_to(B).as_posix()for p in L.glob('BASIC-MOBILE-*')if p.is_file());names.update(p.relative_to(B).as_posix()for p in L.glob('BASIC-BROWSER-*.json'));names.add('docs/verification/local-development-20261210/TEXTBEE-V1-OFFLINE-CONTRACT.json');names.add('docs/verification/local-development-20261210/BASIC-PUBLIC-CAPABILITY-HTTP-r1.json');names.add('docs/verification/local-development-20261210/REGISTRATION-ADMIN-OTP-BROWSER-BOUND-r9.json')
names.update(p.relative_to(B).as_posix()for p in(L/'registration-otp-real-browser-r9').rglob('*')if p.is_file())
manifest.write_text(''.join(sha(B/n)+'  '+n+'\n'for n in sorted(names)),encoding='utf-8')
print(json.dumps(summary|{'review_manifest_sha256':sha(R/'REVIEW-SHA256SUMS.txt'),'living_review_files':len(names)}))
