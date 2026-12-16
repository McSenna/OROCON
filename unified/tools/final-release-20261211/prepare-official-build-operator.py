"""Prepare a single official build operator; no EAS/network call on execution."""
from pathlib import Path
import hashlib,json,shutil,subprocess
B=Path(__file__).resolve().parents[2];OLD=B/'releases/android-v15-20261210-r1';R=B/'releases/android-final-v15-20261211-r2';V14=B/'releases/android-v14-20261210-r1'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
read=lambda p:json.loads(p.read_bytes())
assert not R.exists(),'PRESERVE_FINAL_OPERATOR_CANDIDATE'
assert sha(OLD/'REVIEW-SHA256SUMS.txt')=='336c0f326fcf35547ebd8f6d769e3e38d6f84e62f3d9b7efa7a9aa7d55e2c13c'
assert sha(OLD/'PUBLIC-SOURCE.tar')=='a38ac22a908a53e23715ad6f11cab36386f52902a90ea4b7ea5d3794a2b74dd8'
inv=read(OLD/'SOURCE-INVENTORY.json');assert inv['files']==len(inv['inventory'])==240
for row in inv['inventory']:assert sha(OLD/'source'/row['path'])==row['sha256']
pre=read(OLD/'PREBUILD-SOURCE-CHECKS.json');assert pre['status']=='PASS'and len(pre['checks'])==653
types=read(B/'docs/verification/local-baseline-20261209/v15-mobile-types-integration-r1/RESULT.json');assert types['status']=='PASS'
hermes=read(B/'docs/verification/v15-integration-20261210-r1/HERMES-EXPORT.json');assert hermes['status']=='V15_OFFLINE_HERMES_EXPORT_PASS'
for name,pin in hermes['source_pins'].items():
    assert sha(B/'mobile'/name)==pin,'HERMES_MOBILE_SOURCE_CHANGED'
follow=read(B/'docs/verification/local-baseline-20261209/v15-mobile-followup-r2/RESULT.json');assert follow['status']=='PASS'and follow['pass']==19
for name,pin in follow['source_pins'].items():assert sha(B/name)==pin,'FOLLOWUP_SOURCE_CHANGED'
R.mkdir()
for row in inv['inventory']:
    p=R/'source'/row['path'];p.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(OLD/'source'/row['path'],p)
for name in ['BUILD-SCOPE.json','SOURCE-INVENTORY.json','SOURCE-SHA256SUMS.txt','PUBLIC-SOURCE.tar','PREBUILD-SOURCE-CHECKS.json','PUBLIC-ARCHIVE-INTEGRITY.json','ARCHIVE-INSPECTION.json','EXPO-AUTOLINKING-PREFLIGHT.json','V14-TO-V15-DELTA.json']:
    shutil.copyfile(OLD/name,R/name)
dependency=(OLD/'source/node_modules').resolve();assert dependency.is_dir()
# Local dependency junction is excluded from the reviewed public archive. No
# dependency install/upgrade,credentials read or source mutation is performed.
cmd="New-Item -ItemType Junction -Path '"+str(R/'source/node_modules')+"' -Target '"+str(dependency)+"' | Out-Null"
subprocess.run(['powershell.exe','-NoProfile','-NonInteractive','-Command',cmd],capture_output=True,check=True,timeout=15)
accepted=read(V14/'AVAILABLE-PREBUILD-ACCEPTANCE.json')
accepted.update(status='AVAILABLE_V15_PREBUILD_CHECKS_PASS_PHYSICAL_ACCEPTANCE_PENDING',tested_candidate_inventory_sha256=sha(R/'SOURCE-INVENTORY.json'),
    mobile_tests=532,mobile_original_cases=533,mobile_original_stale_receipt_test_failures=1,mobile_affected_followup_pass=19,
    typescript='PASS',hermes='PASS_BASIC_SCOPE_VERSION15',source_config_archive_checks=653,
    physical_v14_upgrade_baseline=True,real_gmail_delivery_tested_locally=True,production_basic_runtime_accepted=False,
    public_registration_activation_authorized=False,production_deployment_authorized=False,
    reused_only_after_exact_source_and_native_dependency_pin_checks=True,
    evidence_limits='532 original mobile passes plus19 affected followup cases;do not count as a new complete533-case sweep. Native production registration is not accepted. Build includes basic forms;server still gates activation.')
(R/'AVAILABLE-PREBUILD-ACCEPTANCE.json').write_text(json.dumps(accepted,indent=2)+'\n')
shutil.copyfile(V14/'remote-metadata.cjs',R/'remote-metadata.cjs')
s=(V14/'start-build.cjs').read_text()
s=s.replace('inventory.files===237','inventory.files===240').replace('scope.version_code===14','scope.version_code===15')
s=s.replace("scope.release_scope==='core-services-kyc-disabled'","scope.release_scope==='basic-ocr-manual-review'")
s=s.replace('AVAILABLE_V14_PREBUILD_CHECKS_PASS_PHYSICAL_ACCEPTANCE_PENDING','AVAILABLE_V15_PREBUILD_CHECKS_PASS_PHYSICAL_ACCEPTANCE_PENDING')
s=s.replace('acceptance.mobile_tests===525','acceptance.mobile_tests===532&&acceptance.mobile_affected_followup_pass===19&&acceptance.typescript===\'PASS\'&&acceptance.hermes===\'PASS_BASIC_SCOPE_VERSION15\'&&acceptance.public_registration_activation_authorized===false')
s=s.replace('cfg.android.versionCode===14','cfg.android.versionCode===15').replace("==='14','EXACT_EAS_NATIVE_IDENTITY_REQUIRED", "==='15','EXACT_EAS_NATIVE_IDENTITY_REQUIRED")
s=s.replace('buildVersion)<=13','buildVersion)<=14').replace('Number(x.appBuildVersion)>=14','Number(x.appBuildVersion)>=15')
s=s.replace('version_code:14','version_code:15').replace("appBuildVersion)==='14'","appBuildVersion)==='15'")
s=s.replace('Owner separate explicit approval of this version14 review SHA256','Owner authorization of ONE official signed release build after applicable prebuild checks;recorded2026-12-11;no new production authority')
s=s.replace("  check(!fs.existsSync(path.join(root,'BUILD-ATTEMPT.json')),'PRESERVE_EXISTING_BUILD_ATTEMPT_NO_RETRY');", "  check(!fs.existsSync(path.join(root,'BUILD-ATTEMPT.json')),'PRESERVE_EXISTING_BUILD_ATTEMPT_NO_RETRY');\n  check(read('OWNER-ONE-BUILD-AUTHORIZATION.json').one_build===true&&read('OWNER-ONE-BUILD-AUTHORIZATION.json').production_changes===false,'EXISTING_OWNER_ONE_BUILD_AUTHORIZATION_REQUIRED');")
(R/'start-build.cjs').write_text(s,encoding='utf-8')
authorization={'status':'OWNER_EXISTING_ONE_OFFICIAL_BUILD_AUTHORIZATION_RECORDED','one_build':True,'authorization_source':'User final release completion and subsequent confirmed unified plan in this conversation',
    'version_code':15,'package':'com.oroconnect.mobile','original_signer_required':True,'free_only':True,'automatic_retry':False,'production_changes':False,'publication':False,'physical_acceptance_required':True}
(R/'OWNER-ONE-BUILD-AUTHORIZATION.json').write_text(json.dumps(authorization,indent=2)+'\n')
(R/'REVIEW-NOTES.txt').write_text('''ONE OFFICIAL V15 BUILD - EXISTING OWNER AUTHORIZATION
240 unchanged reviewed public source files;653 source/config/native/archive checks;
TypeScript and Hermes PASS. Original v14 native networking/camera/resource fixes
and original package/project/signer preserved. No defense routing or source mode.
Real local Gmail/OCR/Masterlist/manual activation/login evidence is preserved.
Full native production registration/private SMS dispatch acceptance is NOT claimed.
Basic registration forms remain included;backend public activation and document
issuance still require approved server policy. Missing policy is not a reason to
delete forms or invent fees;it remains a deployment/activation gate.

The existing owner authorization covers ONE free signed official release build.
No further approval is needed for this unchanged scope. The operator rechecks
actual Expo/Gradle identity,remote original signer,Free quota,version and no active
or priorcode15 build,freezes credentials and records an exclusive attempt BEFORE
one EAS invocation. No paid fallback or automatic retry. On uncertainty,preserve
output and reconcile read-only. No credential/project recreation or publication.

Expected result is a signed APK for physical acceptance,not production deployment
or registration approval. Website download and production R11 remain unchanged.
Historical android-v15-20261210-r1 and both earlier review snapshots are preserved.
node_modules is an excluded local dependency junction,not public archive content.
''',encoding='utf-8')
# The real operator is exercised with inert child/metadata/filesystem boundaries.
t=(B/'tools/test-android-v14-operator.cjs').read_text()
t=t.replace("releases/android-v14-20261210-r1","releases/android-final-v15-20261211-r2").replace("path.resolve(__dirname,'..')","path.resolve(__dirname,'../..')")
t=t.replace("const accepted={status:","const oldAccepted={status:")
t=t.replace('const checks=[];',"const accepted=JSON.parse(fs.readFileSync(path.join(R,'AVAILABLE-PREBUILD-ACCEPTANCE.json')));\nconst checks=[];")
t=t.replace("versionCode:14","versionCode:15").replace("appBuildVersion:'14'","appBuildVersion:'15'")
t=t.replace("='14'","='15'").replace("buildVersion='13'","buildVersion='14'").replace("appBuildVersion='13'","appBuildVersion='14'")
t=t.replace('v14','v15').replace('V14','V15')
(B/'tools/final-release-20261211/test-final-v15-operator.cjs').write_text(t,encoding='utf-8')
print(json.dumps({'status':'OFFICIAL_V15_ONE_BUILD_OPERATOR_PREPARED_NOT_EXECUTED','public_source_files':240,'preflight_checks_reused_unchanged_source':653,'one_build_authorization_recorded':True,'cloud_requests':0,'production_changed':False}))
