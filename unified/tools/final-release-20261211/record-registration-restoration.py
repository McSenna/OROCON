"""Record exact changed-source acceptance; no build, provider or production action."""
from pathlib import Path
import hashlib,json,re,sys
B=Path(__file__).resolve().parents[2];M=B/'mobile';D=B/'docs';R=B/'releases/android-final-v15-20261211-r3'
followup=sys.argv[1:]==['--complete-allowlist-followup'];assert sys.argv[1:]in([],['--complete-allowlist-followup'])
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert sha(R/'REVIEW-SHA256SUMS.txt')=='c9b7121e0557dd48eddf9cae3487a2d727889cca8e70d85d5ddaeacce3985150','PRESERVE_FROZEN_V15'
baseline=json.loads((R/'SOURCE-INVENTORY.json').read_bytes())['inventory']
changed=[];missing=[]
for row in baseline:
 p=M/row['path']
 if not p.is_file():missing.append(row['path'])
 elif sha(p)!=row['sha256']:changed.append(row['path'])
assert not missing,'NO_BASELINE_FEATURE_REMOVAL'
new=[p.relative_to(M).as_posix()for p in (M/'src/features/registrationIntake/original').iterdir()if p.is_file()]
native=[r['path']for r in baseline if r['path'].startswith(('android/','modules/','plugins/'))or r['path']in ['app.json','app.config.js','package.json','package-lock.json','eas.json','metro.config.js','babel.config.js']]
native_changes=[name for name in native if name in changed]
# The successful sealed build freezes these values. Maintained source retains
# its unapproved release placeholders; no authorization is copied into it.
assert set(native_changes).issubset({'android/app/build.gradle','eas.json','package.json'}),'REVIEW_UNEXPECTED_NATIVE_OR_CONFIGURATION_CHANGE'
assert json.loads((M/'package.json').read_bytes())==json.loads((R/'source/package.json').read_bytes()),'PRESERVE_EXACT_SUCCESSFUL_PACKAGE_AND_BUILD_HOOK'
gradle=(M/'android/app/build.gradle').read_text(encoding='utf-8')
frozen_gradle=(R/'source/android/app/build.gradle').read_text(encoding='utf-8')
normalized_gradle=gradle.replace("versionCode oroOfficialRelease ? Integer.parseInt(System.getenv('OROCONNECT_RELEASE_VERSION_CODE') ?: '0') : 1",'versionCode 15').replace("applicationId oroOfficialRelease ? 'com.oroconnect.mobile' : 'com.oroconnect.mobile.kycdev'","applicationId 'com.oroconnect.mobile'")
assert normalized_gradle==frozen_gradle,'ONLY_KNOWN_PACKAGE_AND_VERSION_FREEZE_DIFFERENCE'
eas=json.loads((M/'eas.json').read_bytes());frozen_eas=json.loads((R/'source/eas.json').read_bytes());env=eas['build']['consolidated-release']['env']
assert env['EXPO_PUBLIC_RELEASE_APPROVAL_SHA256']=='UNAPPROVED_REQUIRED_BEFORE_BUILD','PRESERVE_UNAPPROVED_WORKING_RELEASE_GATE'
metadata_keys=['OROCONNECT_RELEASE_VERSION_CODE','EXPO_PUBLIC_RELEASE_APPROVAL_SHA256','EXPO_PUBLIC_RELEASE_SCOPE']
for key in metadata_keys:env[key]=frozen_eas['build']['consolidated-release']['env'][key]
assert eas==frozen_eas,'ONLY_KNOWN_SEALED_RELEASE_METADATA_DIFFERENCE'
assert sha(M/'eas-ensure-android-sdk.cjs')=='7e653af85c907e69df85d325c1cc125d7254953c8171e1a6be2f1cb2a5dbdf53','PRESERVE_SUCCESSFUL_SDK_HOOK'
hermes=json.loads((D/'verification/restored-registration-export-20261211-r2/HERMES-EXPORT.json').read_bytes())
assert hermes['status']=='RESTORED_REGISTRATION_OFFLINE_HERMES_EXPORT_PASS'
export_delta=[name for name,pin in hermes['source_pins'].items()if sha(M/name)!=pin]
assert export_delta==['package.json'],'ONLY_TESTED_POST_EXPORT_BUILD_HOOK_CORRECTION'
prior_package=json.loads((M/'package.json').read_bytes());prior_package['scripts'].pop('eas-build-post-install')
expected_package=(R/'source/package.json').read_text(encoding='utf-8');expected_package=json.loads(expected_package);expected_package['scripts'].pop('eas-build-post-install')
assert prior_package==expected_package,'NO_PACKAGE_DEPENDENCY_CHANGE'
allow=json.loads((D/('verification/restored-registration-source-allowlist-complete-20261211.json'if followup else'verification/restored-registration-source-allowlist-final-20261211.json')).read_bytes())
assert allow['status']=='RESTORED_REGISTRATION_SOURCE_ALLOWLIST_PASS'and allow['easignore_sha256']==sha(M/'.easignore')
http=json.loads((D/'verification/restored-registration-http-20261211-r1.json').read_bytes())
assert http['status']=='RESTORED_REGISTRATION_FORM_HTTP_ADMIN_ACCEPTANCE_PASS'and all(r['pass']for r in http['checks'])and http['production_changed']is False
native_schema=json.loads((D/'verification/production-native-schema-owner-read-20261211.json').read_bytes())
assert native_schema['schema']['status']=='COMPATIBLE_ADDITIVE_PLAN_REQUIRES_DEPLOYMENT_APPROVAL'and native_schema['exit_code']==0
regression_bytes=(D/'verification/original-registration-affected-regression-20261211-r2.log').read_bytes()
regression=regression_bytes.decode('utf-16'if regression_bytes.startswith((b'\xff\xfe',b'\xfe\xff'))else'utf-8-sig')
passed=re.search(r'^# pass (\d+)\s*$',regression,re.M);failed=re.search(r'^# fail (\d+)\s*$',regression,re.M)
assert passed and failed and int(passed[1])==95 and int(failed[1])==0
types=D/'verification/original-registration-typecheck-20261211-r3.log'
assert types.is_file()and types.stat().st_size==0,'CLEAN_TYPESCRIPT_DIAGNOSTICS_REQUIRED'
inputs=sorted(set(changed+new));pins={name:sha(M/name)for name in inputs}
report={'status':'ORIGINAL_REGISTRATION_RESTORED_LOCAL_ACCEPTANCE_PASSED_NATIVE_ACCEPTANCE_PENDING',
 'installed_v15_preserved':True,'frozen_v15_manifest_sha256':sha(R/'REVIEW-SHA256SUMS.txt'),
 'baseline_files_preserved':len(baseline),'modified_baseline_files':changed,'recovered_source_files':sorted(new),
 'source_sha256':pins,'native_runtime_code_and_dependencies_unchanged':True,
 'known_maintained_vs_sealed_build_metadata_differences':native_changes,
 'future_candidate_must_freeze_reviewed_release_metadata':metadata_keys,
 'verified_v15_sdk_hook_preserved':True,'unapproved_working_release_gate_preserved':True,
 'gmail_otp_timing':'Review after evidence-bound confirmation; selected by user',
 'basic_selfie_or_facial_comparison_required':False,'legacy_register_handler_restored':False,
 'confirmed_defects':[{'issue':'Successful OCR temporary-image cleanup unmounted the evidence-bound review controller','reproduction':'verification/registration-cleanup-reproduction-20261211.log','correction':'verification/registration-cleanup-correction-20261211.log'},
 {'issue':'Existing strict EAS allowlist excluded the four recovered source files','reproduction':'verification/restored-registration-source-allowlist-before-20261211.json','correction':'verification/restored-registration-source-allowlist-corrected-20261211.json'}],
 'regression_tests':95,'regression_failed':0,'typescript':'PASS','android_hermes':'PASS_BUNDLE_INPUTS_UNCHANGED_AFTER_EXPORT',
 'post_export_non_bundle_change':export_delta,'post_export_source_allowlist_checked':True,'actual_form_client_php_tesseract_mariadb_admin_checks':len(http['checks']),
 'captured_local_otp':True,'new_genuine_gmail_delivery_claimed':False,'prior_genuine_gmail_acceptance_preserved':True,
 'browser_preview_widths':[320,360,390,412],'browser_preview_native_widgets_substituted':True,
 'native_android_restored_flow':'NOT_TESTED','production_registration_runtime':'NOT_ACTIVATED_NOT_ACCEPTED',
 'production_pdf_schema_compatibility':'PASS_READ_ONLY_OWNER_RETURN','native_web_sapi_dispatch':'NOT_TESTED',
 'production_sms_dispatch':'NOT_ACTIVATED_NOT_ACCEPTED','prior_physical_sms_acceptance_preserved':True,
 'additional_apk_needed_for_restored_ui':True,'reason':'Installed v15 compiles Register to a different capture-first intake screen; server flags cannot replace compiled navigation/JS. OCR cleanup defect also requires a mobile JS correction.',
 'further_cloud_build_authorized':False,'cloud_builds_started':0,'sms_sent':0,'production_changed':False}
out=D/'verification/original-registration-restoration-current-20261211.json'
if followup:
    previous=json.loads(out.read_bytes());assert previous['status']==report['status']
    assert [name for name,pin in previous['source_sha256'].items()if sha(M/name)!=pin]==['.easignore'],'ONLY_COMPLETE_ALLOWLIST_FOLLOWUP'
    saved=D/'verification/original-registration-restoration-before-complete-allowlist-20261211.json';assert not saved.exists();saved.write_bytes(out.read_bytes())
    report['complete_public_source_allowlist_members']=244
    report['earlier_source_review_packet']='releases/registration-restoration-review-20261211-r1: source hashes valid; upload allowlist incomplete; not a build candidate'
else:assert not out.exists(),'PRESERVE_RESTORATION_RECEIPT'
out.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
for name in ['FINAL-RELEASE-COMPOSITION.json','FINAL-MODULE-ACCEPTANCE.json','PRODUCTION-ISSUE-TRACKER.json']:
 p=D/name;v=json.loads(p.read_bytes())
 v['current_registration_restoration']={'status':report['status'],'evidence':'docs/verification/original-registration-restoration-current-20261211.json','report':'docs/ORIGINAL-REGISTRATION-RESTORATION-20261211.txt','signed_v15_preserved':True,'new_build_started':False}
 v['current_native_schema_acceptance']={'status':native_schema['schema']['status'],'evidence':'docs/verification/production-native-schema-owner-read-20261211.json','ddl_executed':False,'native_web_runtime_tested':False}
 p.write_text(json.dumps(v,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
current=D/'verification/official-coordinated-release-current-20261211.json';v=json.loads(current.read_bytes());v['registration_restoration']=report['status'];v['registration_restoration_evidence']='docs/verification/original-registration-restoration-current-20261211.json';v['native_pdf_schema_compatibility']=native_schema['schema']['status'];current.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'status':report['status'],'modified_baseline_files':changed,'recovered_source_files':len(new),'regression_tests':95,'actual_local_http_checks':len(http['checks']),'native_changes':native_changes,'new_builds':0,'production_changed':False}))
