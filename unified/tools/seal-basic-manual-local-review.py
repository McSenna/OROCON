"""Seal independently reviewed local changes; never a deployable identity activation."""
from pathlib import Path,PurePosixPath
import hashlib,json,shutil,subprocess
from datetime import datetime,timezone
B=Path(__file__).resolve().parents[1];D=B/'docs';L=D/'verification/local-development-20261210';R=B/'releases/basic-manual-local-review-20261210-r1'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert not R.exists(),'PRESERVE_BASIC_LOCAL_REVIEW'
assert read(L/'BASIC-REGISTRATION-ACTUAL-HTTP-r4.json')['status']=='ACTUAL_BASIC_MANUAL_REGISTRATION_HTTP_PASS'
assert read(L/'BASIC-REGISTRATION-UI-r2.json')['numPassedTests']==9
assert read(L/'registration-otp-real-browser-r8/RESULT.json')['render_exceptions']==0
assert read(L/'LOCAL-FICTIONAL-IDENTITY-R7-READINESS.json')['assets_and_index_exact_match']is True
frozen=B/'releases/android-v14-20261210-r1';checked=0
for line in(frozen/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
 pin,name=line.split('  ',1);rel=PurePosixPath(name);assert not rel.is_absolute()and'..'not in rel.parts
 assert sha(frozen.joinpath(*rel.parts))==pin,'FROZEN_V14_REVIEW_CHANGED';checked+=1
sources=['backend/services/BasicRegistrationCapabilities.php','backend/services/BasicRegistrationManualReview.php','backend/services/BasicRegistrationLocalRuntime.php','backend/services/RegistrationIntakeJson.php','backend/services/RegistrationIntakeSubmissionAuthorization.php','backend/services/RegistrationIntakeSubmissionService.php','backend/services/ResidentNotificationService.php','backend/integration/Authorization.php','backend/integration/router.php','backend/tests/BasicRegistrationPolicyTest.php','backend/tests/RegistrationNoticeIntegrationTest.php','frontend/src/pages/BasicRegistrationReview.jsx','frontend/src/pages/BasicRegistrationReview.race.test.jsx','frontend/src/pages/RegistrationIntakeReview.jsx']
php=[]
for name in sources:
 if name.endswith('.php'):
  p=subprocess.run(['C:/xampp/php/php.exe','-n','-l',str(B/name)],capture_output=True,timeout=10,creationflags=subprocess.CREATE_NO_WINDOW);assert p.returncode==0,'BASIC_SOURCE_PHP_SYNTAX_REQUIRED';php.append(name)
R.mkdir()
for name in sources:
 target=R/'review-source'/name;target.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(B/name,target)
receipts=['BASIC-REGISTRATION-ACTUAL-HTTP-r1.json','BASIC-REGISTRATION-ACTUAL-HTTP-r2.json','BASIC-REGISTRATION-ACTUAL-HTTP-r3.json','BASIC-REGISTRATION-ACTUAL-HTTP-r4.json','BASIC-REGISTRATION-UI-r1.json','BASIC-REGISTRATION-UI-r2.json','BASIC-REGISTRATION-HTTP-RESOURCE-r4.json','BASIC-REGISTRATION-COMPILE-RESOURCE-r6.json','BASIC-REGISTRATION-COMPILE-RESOURCE-r7.json','LOCAL-FICTIONAL-IDENTITY-R7-READINESS.json','registration-otp-real-browser-r8/RESULT.json']
for name in receipts:
 target=R/'evidence'/name;target.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(L/name,target)
for name in ['BASIC-REGISTRATION-ACTIVATION-CHECKLIST.txt','REMAINING-PRODUCTION-CONFIGURATION-DECISIONS.txt']:
 shutil.copyfile(D/name,R/name)
summary={'status':'BASIC_MANUAL_LOCAL_REVIEW_SEALED_NOT_PRODUCTION_ADMISSION','recorded_at':datetime.now(timezone.utc).isoformat(),'source_files':len(sources),'php_syntax_files':len(php),'frozen_v14_review_files_unchanged':checked,
 'owner_v14_physical_core_and_capture':'PASS','local_http_checks':52,'staff_component_checks':9,'compiled_browser_widths':[1440,390],
 'observed_unit_checks':{'BasicRegistrationPolicyTest':31,'RegistrationNoticeIntegrationTest':35},
 'corrected_actual_defect':'Pending registration notification rejected admin_review and rolled back submission;submitted/resubmitted notices now allow that state;automatic approval remains strict.',
 'real_gmail_delivery_tested':False,'native_basic_registration_tested':False,'production_adapter_included':False,'synthetic_runtime_and_integration_files':'LOCAL_REVIEW_ONLY_DO_NOT_DEPLOY','migration_required_for_tested_local_flow':False,
 'additional_mobile_javascript_release_required':True,'additional_native_change_established':False,'new_cloud_builds':0,'production_changed':False,'cutover_operator_included':False,'apk_or_credentials_or_database_rows_included':False}
(R/'REVIEW.json').write_text(json.dumps(summary,indent=2)+'\n')
(R/'READ-ME.txt').write_text('LOCAL ENGINEERING REVIEW ONLY\n\nDo not deploy this folder as a production identity service. Integration and local-runtime files admit only the existing fictional localhost environment. No production adapter,real notices,SMTP binding,private policy,key or account data is included.\n\nThe approved original-signed v14 candidate remains byte-preserved and physically accepted for core/capture/layout. Basic registration requires separately reviewed mobile JavaScript and authorized server admission. No new build or production activation is authorized.\n\nThe existing held consolidated web/backend packet predates this delta. Compose and independently verify the final production payload only after the remaining basic/mobile/policy/Gmail/SMS acceptance requirements are satisfied. Never copy the local fixture adapter or synthetic notices to production.\n')
files=sorted(p for p in R.rglob('*')if p.is_file());(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p)+'  '+p.relative_to(R).as_posix()+'\n'for p in files))
composition={'status':'FINAL_CONSOLIDATED_RELEASE_HELD_BASIC_AND_POLICY_COMPLETION_PENDING','production_base':'R11_PRESERVED','owner_v14_core_and_capture':'PASS','signed_apk_verified':True,'android_review':'releases/android-v14-20261210-r1','web_backend_base_review':'releases/consolidated-web-backend-v14-20261210-r1','basic_local_delta_review':R.relative_to(B).as_posix(),'basic_delta_manifest_sha256':sha(R/'REVIEW-SHA256SUMS.txt'),'basic_delta_is_deployable':False,
 'remaining':['Basic mobile JavaScript and authorized production admission','Controlled genuine registration Gmail delivery','Approved document requirements/fees/automatic policies','Institutional basic identity/evidence/reviewer authority','Physical attachment upload plus admin response acceptance','TextBee private gateway readiness and separately authorized live acceptance','Final guarded routing/rollback and publication authorization'],
 'additional_build_started':False,'production_changed':False,'website_download_changed':False}
(D/'FINAL-RELEASE-COMPOSITION.json').write_text(json.dumps(composition,indent=2)+'\n')
manifest=D/'PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';names={line.split('  ',1)[1]for line in manifest.read_text().splitlines()}
names.update(sources);names.add('tools/record-v14-physical-and-basic-progress.py');names.add('tools/seal-basic-manual-local-review.py');names.add('tools/prepare-basic-admin-browser.py')
names.update(p.relative_to(B).as_posix()for p in(B/'tools/local-development').iterdir()if p.is_file()and p.suffix in ['.py','.php','.cjs'])
names.update(p.relative_to(B).as_posix()for p in L.glob('BASIC-REGISTRATION-*.json'))
names.update(p.relative_to(B).as_posix()for p in(L/'registration-otp-real-browser-r8').rglob('*')if p.is_file())
names.update(['docs/FINAL-RELEASE-COMPOSITION.json','docs/BASIC-REGISTRATION-ACTIVATION-CHECKLIST.txt','docs/REMAINING-PRODUCTION-CONFIGURATION-DECISIONS.txt','docs/verification/mobile-v14-20261210/OWNER-V14-PHYSICAL-ACCEPTANCE.json',R.relative_to(B).as_posix()+'/REVIEW-SHA256SUMS.txt','tools/build-basic-manual-local-website.cjs','tools/build-basic-manual-local-website-r7.cjs','tools/visual-basic-admin-r8.cjs','tools/run-basic-admin-browser-r8.py'])
for suffix in ['COMPILE.json','SOURCE-INVENTORY.json']:names.add('docs/verification/local-baseline-20261209/LOCALHOST-INSPECTION-R7-'+suffix)
manifest.write_text(''.join(sha(B/name)+'  '+name+'\n'for name in sorted(names)),encoding='utf-8')
print(json.dumps(summary|{'review_manifest_sha256':sha(R/'REVIEW-SHA256SUMS.txt'),'living_review_files':len(names)}))
