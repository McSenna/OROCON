"""Reconcile the one explicitly approved R2 build and independent local fixes."""
from pathlib import Path
from datetime import datetime,timezone
import hashlib,json
B=Path(__file__).resolve().parents[1];D=B/'docs';R=B/'releases/android-v13-20261210-r2';read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
sub=read(R/'BUILD-SUBMISSION.json');build=sub['builds'][0];assert sub['exit_code']==0 and build['id']=='bc1ff2ce-1aff-4194-9fe3-70449a6fc263'and build['version']=='13'
auth=read(R/'OWNER-ONE-BUILD-AUTHORIZATION.json');assert auth['review_sha256']=='3ee0c19b7ff8ef88c476ed56f022c805a290f3782367695f1471e4340d955527';auth['consumed_by_build']=build['id'];(R/'OWNER-ONE-BUILD-AUTHORIZATION.json').write_text(json.dumps(auth,indent=2)+'\n')
cloud=read(max(R.glob('BUILD-STATUS-*.json'),key=lambda p:p.stat().st_mtime));assert cloud['build_id']==build['id']
state=read(D/'ANDROID-V13-RELEASE-STATUS.json');state.update(status='ONE_APPROVED_V13_R2_BUILD_'+cloud['build_status'],candidate=R.relative_to(B).as_posix(),review_sha256=auth['review_sha256'],build_id=build['id'],build_url='https://expo.dev/accounts/ianjames123/projects/oroconnect-mobile/builds/'+build['id'],build_status=cloud['build_status'],build_authorized=True,authorization_consumed=True,further_build_authorized=False,new_eas_builds=2,new_eas_builds_scope='One approved initialv13 plus one separately approved correctedv13;one submission in this R2 candidate',authorized_builds_in_current_r2_candidate=1,previous_build_id='a5682066-a23c-4352-8c9b-1a9090ba15a0',previous_build_status='ERRORED',updated_at=datetime.now(timezone.utc).isoformat(),next='Read the existing build status,verify signed APK and cookie linkage on success;then obtain owner physical login/session/function acceptance. No additional build or publication authorization.',artifact_available=cloud['artifact_available'],physical_device_tested=False,production_r11_changed=False,official_website_download_changed=False)
if cloud['build_status']=='FINISHED':state.update(status='V13_R2_CLOUD_FINISHED_SIGNED_APK_VERIFICATION_PENDING')
if cloud['build_status']=='ERRORED':state.update(status='V13_R2_BUILD_FAILED_PRESERVE_NO_RETRY',next='Preserve compiler failure evidence. No further build is authorized.')
if(R/'OWNER-PHONE-TEST-DOWNLOAD.json').exists():
 apk=read(R/'APK-VERIFICATION.json');cookie=read(R/'APK-COOKIE-LINKAGE.json');assert apk['preserved_signer_matches']and not cookie['legacy_missing_util_reference_dex']
 state.update(status='V13_R2_SIGNED_APK_AND_COOKIE_LINKAGE_VERIFIED_OWNER_PHYSICAL_ACCEPTANCE_PENDING',apk_sha256=apk['sha256'],apk_bytes=apk['bytes'],full_signed_apk_static_verification='PASS',full_signed_cookie_linkage='PASS',next='Owner installs verified update and tests physical launch,normal login,session persistence and available authorized features before website publication.')
physical=R/'OWNER-PHYSICAL-ACCEPTANCE.json'
if physical.exists():
 p=read(physical);assert p['build_id']==build['id']and p['verified_candidate_sha256']==state['apk_sha256']and all(v=='PASS'for v in p['checks'].values())
 state.update(status='V13_OWNER_PHYSICAL_LAUNCH_LOGIN_DASHBOARD_SESSION_PASS_WORKFLOWS_PENDING',physical_device_tested=True,owner_physical_acceptance=p,confirmed_login_crash_regression='PASS_ON_OWNER_PHONE',next='Continue remaining physical resident workflows and localhost admin/registration acceptance. Preserve production and website download until required functional acceptance and publication authorization are satisfied.')
 state['not_yet_tested']=p['not_yet_physically_tested']+['Complete local genuine facial/manual-review activation lifecycle']
otp=D/'verification/local-development-20261210/REGISTRATION-ADMIN-OTP-CONTRACT-r1.json'
if otp.exists():state['independent_registration_admin_fix']={'status':'LOCAL_OTP_STATUS_CONTRACT_CORRECTED_DATABASE_TESTS_PASS_HTTP_PENDING','evidence':otp.relative_to(B).as_posix(),'actual_http_tested':False,'production_changed':False,'frozen_apk_source_changed':False}
otp_http=D/'verification/local-development-20261210/REGISTRATION-ADMIN-OTP-VISIBILITY-after-host.json'
if otp_http.exists()and read(otp_http)['status']=='ACTUAL_LOCAL_ADMIN_OTP_STATUS_HTTP_PASS':
 state['independent_registration_admin_fix'].update(status='LOCAL_OTP_STATUS_DATABASE_AND_ACTUAL_HTTP_PASS_VISUAL_PENDING',actual_http_tested=True,http_evidence=otp_http.relative_to(B).as_posix())
(D/'ANDROID-V13-RELEASE-STATUS.json').write_text(json.dumps(state,indent=2)+'\n')
for name in ['AUTHORITATIVE-BASELINE.json','docs/PRODUCTION-DEPLOYMENT-STATUS.json','docs/PRODUCTION-ISSUE-TRACKER.json','docs/FINAL-MODULE-ACCEPTANCE.json']:
 p=B/name;d=read(p);d['android_v13_candidate']=state
 if'new_eas_builds'in d:d.update(new_eas_builds=3,new_eas_builds_scope='One approvedv12 and two separately approvedv13 attempts in current baseline;historicalv11 separate')
 if name.endswith('FINAL-MODULE-ACCEPTANCE.json'):
  d['status']=state['status']+'_FULL_SYSTEM_PHYSICAL_ACCEPTANCE_PENDING';d['updated_at']=state['updated_at']
  for row in d.get('rows',[]):
   if'Android'in row.get('module','')or'APK'in row.get('module',''):row['version13_current_status']=state['status']
 if name.endswith('PRODUCTION-ISSUE-TRACKER.json'):
  if d.get('priorities'):d['priorities'][0]['next']=state['next']
  for issue in d.get('issues',[]):
   if issue['id']=='ANDROID-STARTUP':issue.update(status=state['status'],next=state['next'],implementation_status='COOKIE_ABI_AND_RESOURCE_MERGE_CORRECTED_SIGNED_APK_VERIFIED',remaining_dependencies='Remaining physical workflow acceptance;launch/login/dashboard/background/cold-reopen session pass on owner phone.'if physical.exists()else'Signed APK verification and actual physical login/session/workflow acceptance.')
   if issue['id']=='ANDROID-PUBLICATION':issue.update(status='V13_BASIC_PHYSICAL_PASS_BROADER_WORKFLOWS_PENDING_NO_PUBLICATION'if physical.exists()else'V13_R2_OWNER_PHYSICAL_ACCEPTANCE_REQUIRED_NO_PUBLICATION',remaining_dependencies='Remaining authorized functional acceptance and website publication authorization;website download unchanged.')
   if issue['id']=='REGISTRATION-ADMIN-OTP-STATUS'and otp_http.exists()and read(otp_http)['status']=='ACTUAL_LOCAL_ADMIN_OTP_STATUS_HTTP_PASS':issue.update(status='LOCAL_DATABASE_AND_ACTUAL_HTTP_PASS_VISUAL_PENDING',verification='15 SQLite proof-binding cases,9 existing policy-denial/rendering checks,normal captured-OTP administrator actual PHP/MariaDB reads passed. No approval or biometric processing.',http_evidence=otp_http.relative_to(B).as_posix(),remaining_dependencies='Real compiled local UI acceptance;consolidated deployment and institutional activation remain separate.')
  if otp.exists()and not any(v['id']=='REGISTRATION-ADMIN-OTP-STATUS'for v in d['issues']):d['issues'].append({'id':'REGISTRATION-ADMIN-OTP-STATUS','severity':'medium','module':'Registration intake administrator detail','status':'LOCAL_READ_ONLY_PROOF_DTO_CORRECTED_DATABASE_TESTS_PASS_HTTP_PENDING','root_cause':'Frontend expects email_verified but backend omitted the field.','correction':'Read-only current-revision issued/verified OTP ledger and consumed challenge/email binding;boolean true only for consistent proof,otherwise unknown. No code/challenge/activation permission exposed.','verification':'15 SQLite database cases plus existing9 default-denial/rendering checks and PHPsyntax pass.','test_evidence':otp.relative_to(B).as_posix(),'remaining_dependencies':'Actual localhost HTTP/browser acceptance after memory-safe service recovery;consolidated review/deployment.','production_changed':False})
 p.write_text(json.dumps(d,indent=2)+'\n')
report=D/'FINAL-INTEGRATED-FEATURE-REPORT.txt';text=report.read_text(encoding='utf-8')
if build['id']not in text:report.write_text(text+'\nSEPARATELY AUTHORIZED V13 RESOURCE CORRECTION BUILD\n'+build['id']+' submitted once under approved manifest'+auth['review_sha256']+'. No paid fallback,automatic retry,production change or publication. Follow ANDROID-V13-RELEASE-STATUS.json. Registration administrator OTP-status contract corrected locally with15database and9existing policy checks;HTTP/browser acceptance remains pending after localhost memory-safety shutdown.\n',encoding='utf-8')
if physical.exists()and'OWNER PHYSICAL V13 BASIC ACCEPTANCE PASS'not in text:
 report.write_text(report.read_text(encoding='utf-8')+'\nOWNER PHYSICAL V13 BASIC ACCEPTANCE PASS\nOwner reports install,launch,login screen,authorized resident login,dashboard,background resume and close/reopen session persistence allPASS. Signed artifact and cookie bytecode independently verified. This resolves the reported login crash on the tested phone;other device/workflow acceptance remains pending. Website publication and production unchanged.\n',encoding='utf-8')
manifest=D/'PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';entries={line.split('  ',1)[1]for line in manifest.read_text().splitlines()}
entries.update(p.relative_to(B).as_posix()for p in R.iterdir()if p.is_file()and p.suffix in ['.json','.cjs','.txt'])
entries.update(p.relative_to(B).as_posix()for p in(B/'tools').iterdir()if p.is_file()and('v13'in p.name or'registration-otp-contract'in p.name))
entries.update(['tools/build-consolidated-local-website.cjs','tools/run-local-fictional-web-compile.py','tools/visual-local-registration-otp.cjs','tools/run-local-registration-otp-visual.py','tools/local-development/static-admin.py','tools/local-development/switch-admin-local-r3.py','tools/local-development/resume-after-v13-r2-submission.py'])
entries.update(['backend/services/RegistrationIntakeAdminQueue.php','backend/services/RegistrationIntakeEmailVerification.php','backend/tests/RegistrationIntakeEmailVerificationTest.php','tools/local-development/check-registration-otp-visibility.py'])
entries.update(p.relative_to(B).as_posix()for p in(D/'verification/local-development-20261210').glob('REGISTRATION-ADMIN-OTP-*.json'))
entries.update(p.relative_to(B).as_posix()for p in(D/'verification/local-development-20261210').glob('LOCAL*R3*.json'))
entries.update(p.relative_to(B).as_posix()for p in(D/'verification/local-development-20261210').glob('LOCAL*V13*.json'))
entries.update(p.relative_to(B).as_posix()for p in(D/'verification/local-baseline-20261209').glob('LOCALHOST-INSPECTION-R3-*.json'))
manifest.write_text(''.join(sha(B/n)+'  '+n+'\n'for n in sorted(entries)))
print(json.dumps({'status':state['status'],'build_id':build['id'],'r2_submissions':1,'production_changed':False,'official_download_changed':False}))
