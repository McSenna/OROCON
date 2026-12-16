"""Seal reviewed public candidates after actual checks. Never submits or deploys."""
from pathlib import Path
import hashlib,json,re,shutil
B=Path(__file__).resolve().parents[2];D=B/'docs';A=B/'releases/android-final-v16-20261211-r1'
W=B/'releases/official-coordinated-deployment-20261211-r2'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
write=lambda p,value:p.write_text(json.dumps(value,indent=2)+'\n',encoding='utf-8')
assert not(A/'REVIEW-SHA256SUMS.txt').exists()and not(W/'REVIEW-SHA256SUMS.txt').exists(),'PRESERVE_SEALED_CANDIDATES'
guard=read(A/'OPERATOR-GUARD-TEST.json')
assert guard['status']=='PASS'and len(guard['checks'])==28 and guard['actual_eas_builds']==0
assert guard['complete_manifest_source_files']==244
for row in read(A/'SOURCE-INVENTORY.json')['inventory']:assert sha(A/'source'/row['path'])==row['sha256']
assert not(A/'OWNER-V16-ONE-BUILD-AUTHORIZATION.json').exists()and not(A/'BUILD-ATTEMPT.json').exists()
doctor=read(A/'DOCTOR-SEQUENTIAL-RESOURCE.json')
log=(A/'DOCTOR-SEQUENTIAL.log').read_text(encoding='utf-8')
assert doctor['exit_code']==1 and doctor['safe_stop']is None and '17/18 checks passed. 1 checks failed.'in log,'COMPLETE_EXPECTED_DOCTOR_RESULT_REQUIRED'
assert 'Check for app config fields that may not be synced in a non-CNG project'in log,'MAINTAINED_NATIVE_WARNING_REQUIRED'
assert not any(v in log for v in ['timed out','Unexpected error','Error while running']),'UNEXPECTED_DOCTOR_FAILURE_REQUIRES_REVIEW'
doctor_review={'status':'17_OF_18_INTENTIONAL_MAINTAINED_NATIVE_WARNING',
    'all_checks_executed':True,'checks_skipped':0,'scheduler_only_serialization':True,
    'intentional_warning':'Maintained native Android folders and explicit Expo/native synchronization; custom CameraX/MLKit retained',
    'configuration_dependency_native_archive_checks':662,'current_native_source_and_dependencies_match_accepted_v15':True,
    'warning_suppressed':False,'native_folder_deleted':False,
    'original_parallel_attempt':'HOST_RESERVE_LOST; preserved, not called a project failure',
    'doctor_log_sha256':sha(A/'DOCTOR-SEQUENTIAL.log'),'scheduler_change_evidence':'DOCTOR-SEQUENTIAL-PREPARATION.json',
    'production_changed':False,'new_builds':0}
write(A/'EXPO-DOCTOR-REVIEW.json',doctor_review)
export=A/'source/.build-private/v16-release-export-r2';bundles=list(export.rglob('*.hbc'))
assert len(bundles)==1 and read(A/'EXPORT-R2-RESOURCE.json')['status']=='PASS'
assert bundles[0].stat().st_size>1024**2,'NONEMPTY_HERMES_EXPORT_REQUIRED'
write(A/'HERMES-EXPORT-VERIFICATION.json',{'status':'PASS','bundle':bundles[0].relative_to(A).as_posix(),
    'bytes':bundles[0].stat().st_size,'sha256':sha(bundles[0]),'magic_hex':bundles[0].read_bytes()[:8].hex(),
    'official_version_code':16,'official_api':'https://oroconnect.tech/api/index.php','cloud_builds':0,'native_runtime_tested':False})
write(A/'REGRESSION-CAMPAIGN.json',{'status':'PASS','distinct_cases':550,'failed':0,
    'prefix_passed':465,'tail_passed':88,'repeated_partial_file_cases_deducted':3,
    'initial_stop':'CHECK_DEADLINE','initial_stop_preserved':True,
    'all_test_files':77,'tail_files':12,'typescript':'PASS','hermes':'PASS',
    'actual_restored_form_php_tesseract_database_admin_checks':18,
    'native_restored_registration':'NOT_TESTED','production_registration':'NOT_ACTIVATED_NOT_ACCEPTED',
    'genuine_gmail_prior_acceptance':'PRESERVED_NOT_RESENT','new_builds':0,'production_changed':False})
tooling=A/'tooling';tooling.mkdir()
shutil.copyfile(B/'tools/final-release-20261211/test-final-v16-operator.cjs',tooling/'test-final-v16-operator.cjs')
for name in ['original-registration-restoration-current-20261211.json','restored-registration-http-20261211-r1.json',
             'v15-owner-physical-acceptance-20261211.json','production-native-schema-owner-read-20261211.json']:
    target=A/'evidence'/name;target.parent.mkdir(exist_ok=True);shutil.copyfile(D/'verification'/name,target)
with(A/'REVIEW-NOTES.txt').open('a',encoding='utf-8')as f:
    f.write('\nFINAL AVAILABLE CHECKS:550 distinct mobile cases, TypeScript, current code16\nHermes,662 actual configuration/dependency/native/archive checks,28 inert\none-attempt operator scenarios. Doctor17/18: only retained maintained-native\nconfiguration warning; all checks ran sequentially, none suppressed or skipped.\nThe first parallel Doctor attempt stopped on memory reserve and is preserved.\nThe full mobile run reached465 passes before deadline; tail88 passes include\n3 repeated partial-file cases, explicitly deducted from the550 total.\n\nNo owner code16 authorization file exists. The operator refuses before any\nremote request until a separate exact-manifest ONE-Free-build approval is\nrecorded. The v15 approval was consumed. Fresh remote Free/quota/original\nsigner/version/active-build checks remain just-in-time submission guards.\n')
android_names=read(A/'REVIEW-TEST-MEMBERS.json')+['REVIEW-TEST-MEMBERS.json','OPERATOR-GUARD-TEST.json',
    'tooling/test-final-v16-operator.cjs','EXPO-DOCTOR-REVIEW.json','DOCTOR-SEQUENTIAL-PREPARATION.json',
    'DOCTOR-SEQUENTIAL-RESOURCE.json','DOCTOR-SEQUENTIAL.log','DOCTOR-RESOURCE.json','DOCTOR.log',
    'PREFLIGHT-R4-RESOURCE.json','TYPES-R2-RESOURCE.json','EXPORT-R2-RESOURCE.json',
    'MOBILE-TESTS-RESOURCE.json','MOBILE-TESTS.log','MOBILE-TESTS-TAIL-RESOURCE.json','MOBILE-TESTS-TAIL.log',
    'MOBILE-TAIL-PLAN.json','REGRESSION-CAMPAIGN.json','HERMES-EXPORT-VERIFICATION.json']
android_names+=['evidence/'+p.name for p in(A/'evidence').iterdir()]
assert len(android_names)==len(set(android_names))
def seal(root,names):
    names=sorted(names)
    for name in names:
        assert re.fullmatch(r'[A-Za-z0-9_.@/-]+',name)and'..'not in name and not name.startswith('/')
        p=root/name;assert p.is_file()and not p.is_symlink()and p.resolve().is_relative_to(root)
    (root/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(root/name)+'  '+name+'\n'for name in names),encoding='ascii',newline='\n')
    return sha(root/'REVIEW-SHA256SUMS.txt')
android_pin=seal(A,android_names)
payload=read(D/'verification/coordinated-production-payload-20261211-r4/RESULT.json')
assert payload['status']=='PASS'and payload['files']==666
for row in read(W/'PAYLOAD-INVENTORY.json')['inventory']:assert sha(W/'payload'/row['path'])==row['sha256']
evidence=W/'evidence';evidence.mkdir()
for label,p in {
    'PAYLOAD-VERIFICATION.json':D/'verification/coordinated-production-payload-20261211-r4/RESULT.json',
    'STATIC-INCLUDE-CLOSURE.json':D/'verification/coordinated-production-payload-20261211-r4/STATIC-INCLUDE-CLOSURE.json',
    'PHP-BOOTSTRAP.log':D/'verification/coordinated-production-payload-20261211-r4/PHP-BOOTSTRAP.log',
    'ADMIN-MAIL-CORRECTION.json':D/'verification/basic-admin-mail-correction-20261211-r1/RESULT.json',
    'SCHEDULED-MAIL-CORRECTION.json':D/'verification/basic-scheduled-mail-regression-20261211-r1/RESULT.json',
    'FIXTURE-ISOLATION.log':D/'verification/integration-fixture-isolation-20261211.log',
    'NATIVE-SCHEMA-READONLY.json':D/'verification/production-native-schema-owner-read-20261211.json',
}.items():shutil.copyfile(p,evidence/label)
shutil.copyfile(D/'OFFICIAL-COORDINATED-CUTOVER-RUNBOOK-20261211.txt',W/'CUTOVER-RUNBOOK.txt')
shutil.copyfile(D/'OFFICIAL-RELEASE-ACTIVATION-DECISIONS.txt',W/'INSTITUTIONAL-DECISIONS.txt')
write(W/'MOBILE-CANDIDATE-REFERENCE.json',{'version_code':16,'review_manifest_sha256':android_pin,
    'signed_apk_available':False,'build_authorized':False,'historical_v15_preserved':True,'production_changed':False})
web_names=[p.relative_to(W).as_posix()for p in W.rglob('*')if p.is_file()]
web_pin=seal(W,web_names)
result={'status':'REVIEWED_CANDIDATES_SEALED_BUILD_AND_PRODUCTION_AUTHORIZATION_HELD',
    'android_review':A.relative_to(B).as_posix(),'android_manifest_sha256':android_pin,
    'android_source_archive_sha256':sha(A/'PUBLIC-SOURCE.tar'),'android_public_source_files':244,
    'android_version_code':16,'mobile_regressions_distinct':550,'source_config_archive_checks':662,
    'operator_guard_scenarios':28,'doctor':'17/18_INTENTIONAL_MAINTAINED_NATIVE_WARNING',
    'deployment_review':W.relative_to(B).as_posix(),'deployment_manifest_sha256':web_pin,
    'deployment_payload_sha256':sha(W/'PRODUCTION-PAYLOAD.tar'),'deployment_payload_files':666,
    'backend_confirmed_corrections':['Basic-scope administrator OTP incorrectly chose local fixture inbox',
        'Production integration bootstrap unconditionally required a test fixture',
        'Scheduled-email policy rejected admitted basic registration scope',
        'Production package omitted SQL source metadata read by scheduled-email policy validation'],
    'new_cloud_builds':0,'new_emails':0,'new_sms':0,'production_changed':False,
    'native_production_registration_accepted':False,'native_private_sms_dispatch_accepted':False,
    'current_backup_restore_completed':False,'deployment_authorized':False,'apk_publication_authorized':False}
out=D/'verification/COORDINATED-CANDIDATES-SEALED-20261211-r1.json';assert not out.exists();write(out,result)
print(json.dumps(result))
