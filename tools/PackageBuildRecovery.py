"""Package this development delta; never rewrite historical reports/manifests."""
import ast,difflib,hashlib,json,re,shutil,subprocess,sys
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1];REPO=ROOT.parents[1];REPORT=ROOT/'reports/module01b-build-recovery'
EXISTING=['backend/config/security.local.php','backend/services/RegistrationIntakeJson.php','backend/services/kyc/RegistrationKycService.php','mobile/App.tsx','mobile/src/features/module01aIntegration/IntegrationScreen.tsx','mobile/modules/oroconnect-kyc/android/build.gradle','mobile/src/features/kycFoundation/nativeProvider.ts','mobile/tests/kycCaptureScreen.test.cjs','mobile/tests/kycFoundation.test.cjs','mobile/tests/kycNativeFlow.test.cjs','mobile/tests/module01aFetchReceiver.test.cjs']
NEW=['backend/services/kyc/RegistrationKycAuthentication.php','backend/services/kyc/RegistrationKycHttp.php','backend/tests/KycAwsSdkTest.php','backend/tests/KycHttpBoundaryTest.php','backend/tests/KycHttpConfigTest.php','backend/tests/SetupKycHttpFixture.php','backend/tests/KycHttpFinal.php','backend/tests/support/KycHttpFixture.php','backend/tests/support/KycHttpEntry.php','mobile/src/features/kycFoundation/client.ts','mobile/src/features/kycFoundation/KycScreen.tsx','mobile/tests/kycTransport.test.cjs','mobile/tests/kycIntegratedScreen.test.cjs','mobile/tests/kycRegistrationHandoff.test.cjs','provider-sdk-recovery/composer.json','provider-sdk-recovery/composer.lock']
NEW+=['mobile/modules/oroconnect-kyc/native-build-profile.json','.build/kyc-recovery-host/metro.config.js']
TOOLS=['BuildRecoveryPreflight.py','PrivateKycBuild.py','TestPrivateKycBuild.py','TestKycBuildBounds.py','TestKycGeneratedInventory.py','TestKycHandoff.py','FinishKycHandoffChecks.py','RecoverKycSdk.py','WindowsOwnedProcess.py','RunKycTransportTests.py','CloseKycHttpFixture.py','CloseLateStartupFixture.py','ProbeKycFixtureConfig.py','ProbeKycMaven.py','KycHttpE2E.cjs','SyncKycPrivateSource.py','CompileKycRecoveryR2.py','CompileKycOffline.py','CompileKycSerial.py','RunRecoveryPhpTests.py','RunRecoveryMobile.py','RunKycLintDiagnostic.py','HostResourceProbe.py','VerifyBuildRecoveryPreservation.py','StopRecoveryGradle.py','PackageBuildRecovery.py']
TOOLS+=['CompileKycCached.py','ProbeKotlinMetadata.py','PrepareKycNativeCompat.py','TestKycNativeCompat.py','CompileKycCompat.py','PrepareKycMetroCache.py','VerifyKycNativeClosure.py','ExportKycPrivate.py']
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def load(name):return json.loads((REPORT/name).read_text())
def text(name,value):(REPORT/name).write_text(value.rstrip()+'\n',encoding='utf-8',newline='')
def source_diff(before,after,key):
    old=before.splitlines(True);new=after.splitlines(True)
    patch=list(difflib.unified_diff(old,new,fromfile='a/'+key if before else '/dev/null',tofile='b/'+key))
    # Independently reconstruct every hunk, retaining UTF-8 and exact CR/LF.
    restored=[];cursor=0
    for line in patch[2:]:
        if line.startswith('@@ '):
            m=re.match(r'@@ -(\d+)(?:,(\d+))? ',line);start=int(m[1]);count=int(m[2]) if m[2] is not None else 1;index=start-1 if count else start
            restored.extend(old[cursor:index]);cursor=index
        elif line.startswith(' '):assert old[cursor]==line[1:];restored.append(line[1:]);cursor+=1
        elif line.startswith('-'):assert old[cursor]==line[1:];cursor+=1
        elif line.startswith('+'):restored.append(line[1:])
        else:raise RuntimeError('UNEXPECTED_DIFF_LINE')
    restored.extend(old[cursor:]);assert ''.join(restored)==after
    return patch
def prepare():
    previous=load('BEFORE-INDEX.json');baseline=json.loads((ROOT/'BASELINE.json').read_text());diff=[];rows=[]
    for name in EXISTING:
        file=ROOT/name;key=file.relative_to(REPO).as_posix();pin=previous.get(key)
        if pin:before=(REPORT/'before'/pin).read_bytes();provenance='pre-edit content-addressed checkpoint snapshot'
        else:
            pin=baseline['baseline_file_hashes'][name];matches=[REPO/x['source']/name for x in baseline['verified_sources'] if (REPO/x['source']/name).is_file() and sha(REPO/x['source']/name)==pin]
            if not matches:raise RuntimeError('VERIFIED_BEFORE_SOURCE_MISSING')
            before=matches[0].read_bytes();provenance='unchanged sealed baseline with matching recorded source hash'
            target=REPORT/'before'/pin
            if not target.exists():target.write_bytes(before)
        assert hashlib.sha256(before).hexdigest()==pin
        after=file.read_bytes();rows.append({'path':key,'kind':'modified','before_sha256':pin,'before_provenance':provenance,'sha256':sha(file)})
        diff.extend(source_diff(before.decode('utf-8'),after.decode('utf-8'),key))
    for name in NEW+['tools/'+x for x in TOOLS]:
        file=ROOT/name;key=file.relative_to(REPO).as_posix();rows.append({'path':key,'kind':'added','sha256':sha(file)})
        diff.extend(source_diff('',file.read_bytes().decode('utf-8'),key))
    native_profile=load('NATIVE-COMPAT-PROFILE.json')
    for field in native_profile['files']:
        file=Path(field['path']);before=REPORT/'native-toolchain-before'/(file.name+'.before');key=file.relative_to(REPO).as_posix()
        assert sha(before)==field['before_sha256'] and sha(file)==field['after_sha256']
        rows.append({'path':key,'kind':'modified_private_native_host','before_sha256':sha(before),'before_provenance':'pre-profile native host snapshot','sha256':sha(file)})
        diff.extend(source_diff(before.read_bytes().decode('utf-8'),file.read_bytes().decode('utf-8'),key))
    (REPORT/'IMPLEMENTATION.patch').write_text(''.join(diff),encoding='utf-8',newline='');text('CHANGED-FILES.json',json.dumps(rows,indent=2))
    text('PATCH-VERIFICATION.json',json.dumps({'file_deltas':len(rows),'hunk_roundtrip_verified':True,'encoding':'UTF-8','source_line_endings_preserved':True},indent=2))
    syntax=[]
    for name in TOOLS:
        if name.endswith('.py'):ast.parse((ROOT/'tools'/name).read_text());syntax.append(name)
    text('TOOL-SYNTAX.json',json.dumps({'python_files':len(syntax),'failures':0,'method':'ast.parse; no tool execution'},indent=2))
    print(json.dumps({'changed_or_added_files':len(rows),'python_syntax_files':len(syntax),'patch_written':True}))
def verify_export():
    folder=ROOT/'.build/kyc-recovery-host/dist-kyc-recovery-private';bundles=list(folder.rglob('*.hbc'));maps=list(folder.rglob('*.hbc.map'))
    assert len(bundles)==len(maps)==1
    data=json.loads(maps[0].read_text(encoding='utf-8'));bindings={}
    for source,body in zip(data.get('sources',[]),data.get('sourcesContent',[])):
        for relative in ['src/features/kycFoundation/KycScreen.tsx','src/features/kycFoundation/client.ts','src/features/kycFoundation/nativeProvider.ts','App.tsx','src/features/module01aIntegration/IntegrationScreen.tsx']:
            if str(source).replace('\\','/').endswith(relative) and isinstance(body,str):
                current=(ROOT/'mobile'/relative).read_text(encoding='utf-8')
                assert body.replace('\r\n','\n')==current.replace('\r\n','\n')
                bindings[relative]=sha(ROOT/'mobile'/relative)
    assert len(bindings)==5, 'CURRENT_SOURCE_BINDINGS_INCOMPLETE'
    result={'artifacts':[{'path':p.relative_to(REPO).as_posix(),'sha256':sha(p),'bytes':p.stat().st_size} for p in sorted(folder.rglob('*')) if p.is_file()],'hbc_header_hex':bundles[0].read_bytes()[:8].hex(),'mapped_current_source_bindings':bindings,'all_five_changed_entry_and_kyc_sources_mapped':len(bindings)==5,'native_module_compilation_proven':False,'installable_apk':False}
    text('EXPORT-VERIFICATION.json',json.dumps(result,indent=2));return folder
def finish():
    prepare();export_folder=verify_export();php=load('PHP-REGRESSIONS.json');syntax=load('PHP-SYNTAX.json');db=load('DATABASE-RESULT.json');mobile=load('HANDOFF-MOBILE-RESULTS.json');preserve=load('PRESERVATION.json');sdk=load('SDK-INSTALL.json');lint=load('HANDOFF-LINT-SERIAL.json');native=load('NATIVE-COMPILE-KOTLIN-COMPAT-R5.json');private_export=load('PRIVATE-METRO-EXPORT.json')
    native_pass=native['exit_code']==0 and not native['timed_out'];native_label='IMPLEMENTED — NOT PHYSICALLY TESTED' if native_pass else 'BLOCKED'
    assert private_export['exit_code']==0 and private_export['private_cache_marker'] and not private_export['timed_out']
    if len(mobile)!=5:raise RuntimeError('FINAL_MOBILE_TASKS_INCOMPLETE')
    assert all(row['exit_code']==0 for row in php+syntax), 'PHP_RESULTS_NOT_PASS'
    assert mobile[0]['exit_code']==0 and not mobile[0]['timed_out'], 'FULL_MOBILE_RESULT_NOT_PASS'
    assert lint['exit_code']==0 and not lint['timed_out'], 'FINAL_SERIAL_LINT_NOT_PASS'
    assert all(mobile[i]['exit_code']==0 and not mobile[i]['timed_out'] for i in [1,3,4]), 'STATIC_OR_EXPORT_RESULT_NOT_PASS'
    assert db['test_exit_code']==db['http_exit_code']==db['final_exit_code']==db['graceful_shutdown_exit_code']==0, 'DATABASE_RESULT_NOT_PASS'
    assert db['final_results']['new_active_users']==0 and db['final_results']['mocked_identity_passes']==0, 'ACCOUNT_STATE_NOT_SAFE'
    assert sdk['exit_code']==0 and sdk['lockfile_unchanged'] and sdk['autoload_present'] and not sdk['tls_verification_disabled']
    closure=load('NATIVE-FINAL-CLOSURE.json')
    assert closure['owned_registered_daemons_active']==0 and closure['latest_launcher_exit_confirmed']
    assert preserve['sealed_files_verified']==2388 and preserve['retained_checkpoint_b_files_verified']==24
    assert preserve['historical_manifest_unchanged'] and preserve['local_signed_apk_unchanged'] and preserve['tracked_git_status_unchanged']
    assert preserve['main_xampp_process_same_generation'] and not any(preserve['unit_or_old_acceptance_listener_present'].values())
    outputs=[];total=0
    for row in php:
        out=row['stdout']
        try:
            value=json.loads(out);n=value.get('checks',value.get('passed',0))
        except ValueError:n=int(re.match(r'(\d+)',out).group(1))
        total+=n;outputs.append(f"{row['test']}: {n} checks, exit {row['exit_code']}")
    log=(REPORT/'HANDOFF-MOBILE-FULL.txt').read_text(errors='replace');counts={k:int(re.findall(r'^# '+k+r' (\d+)$',log,re.M)[-1]) for k in ['tests','pass','fail','cancelled','skipped'] if re.findall(r'^# '+k+r' (\d+)$',log,re.M)}
    assert counts['tests']==counts['pass'] and counts['fail']==counts['cancelled']==counts['skipped']==0, 'FULL_MOBILE_COUNTS_NOT_PASS'
    text('TEST-RESULTS.txt',f'''Module01B local development verification. No physical or genuine provider PASS.
PHP: {total} checks in {len(php)} commands; {sum(r['exit_code']!=0 for r in php)} failed commands.
{chr(10).join(outputs)}
PHP syntax: {len(syntax)} files, {sum(r['exit_code']!=0 for r in syntax)} failures.
Private dependency helper: 5 synthetic positive/negative checks, 0 failures.
Bounded native launcher:5 offline control-path checks,0 processes started.
Generated Gradle-output inventory:5 synthetic checks, including hidden-link and redirected-parent rejection.
Compiler profile renderer:7 pure checks; metadata compatibility probe:actual Kotlin2.2.21 compile exit0 against the exact stdlib2.3.20/serialization1.11.0 inputs; no application run.
Focused registration handoff/capture UI:11 mocked checks, exit0, no real requests.
Native MariaDB: {db['persistence_results']['checks']} checks, exit {db['test_exit_code']}.
Actual TypeScript client -> PHP -> disposable DB: {db['http_results']['checks']} checks, exit {db['http_exit_code']}; provider mocked only.
Final database counts: {json.dumps(db['final_results'],sort_keys=True)}
HTTP child stopped: {db['owned_http_test_child_stopped']}; mysqladmin exit {db['graceful_shutdown_exit_code']}; {db['cleanup']}.
Final uninterrupted mobile suite: {json.dumps(counts,sort_keys=True)}; exit {mobile[0]['exit_code']}; timeout {mobile[0]['timed_out']}.
{chr(10).join(r['name']+': exit '+str(r['exit_code'])+', timeout '+str(r['timed_out']) for r in mobile[1:])}
Serial lint diagnostic on final sources (after native/export stopped): exit {lint['exit_code']}, timeout {lint['timed_out']}, {lint['seconds']}s. Debug trace retained.
The earlier expanded lint timeout is retained; the serial recovery pins every input source hash. It is not silently rewritten as a successful run.
Final PRIVATE Metro/Hermes export: {json.dumps(private_export,sort_keys=True)}
Initial run retained: 405 checks, 404 PASS, 1 FAIL (test-only PHP fixture path in relocated build host). Assertions retained; final path uses explicit workbench reference.
Initial export timed out 600s; no export PASS inferred. Final task uses one Metro worker and a fresh output directory after private Gradle shutdown.
Previous 398-check chunk report remains historical; repeated checks are not added to unique totals. This task's fresh full result is reported separately.
The intermediate clean408-check run is retained separately; the latest handoff source is covered by the current full result above, not a sum of runs.
No old owner acceptance session was started or repaired by assertion.
NOT TESTED: genuine provider requests, PAD accuracy, genuine matching/calibration,
actual camera/phone lifecycle, real ID layouts, real-data privacy controls,
production account activation and complete human registration acceptance.''')
    text('BUILD-DIAGNOSTICS.txt',f'''Native prebuild passed in .build/kyc-recovery-host, physically copied dependencies.
SDK54/React19.1/RN0.81.5 and npm lock unchanged; no npm dependency upgrade.
Gradle8.14.3/AGP8.11.0; original host Kotlin2.1.20; Android compile/target36, min24; distinct kycdev identity.
First native compile exit1: local Expo library lacked android.defaultConfig.versionName.
Minimal fix: versionCode1/versionName0.1.0, matching existing library version.
Retry passed that configuration and listed the local module through Expo autolinking.
Retry did NOT reach a trustworthy module Kotlin compilation verdict. It was stopped
through ONLY the private Gradle registry after a long wait/resource contention;
exit1 explicitly says daemon stopped: stop command received. This is not evidence
of AWS/Kotlin incompatibility or successful compatibility. Logs retain both results.
Native bridge/SDK compile: {native_label}. No physical acceptance or installation inferred.
Private Gradle stop exit0, one daemon stopped, no force-kill or other cache changes.
Host capacity observation: {json.dumps(load('HOST-RESOURCES.json'),sort_keys=True)}
Wall-clock includes a prolonged approval/runner wait; it is not all compiler CPU time.
Launcher now bounds native compile to1200s/debug to1800s/offline diagnostic300s,
with up to90s graceful-stop plus60s launcher-exit reserve on timeout. It preserves
uncertainty and never force-kills Gradle by PID. Five offline control-path tests pass.
The bounded offline check exited1 without timeout: required coroutines1.10.2 and
AWS Smithy1.5.27 components were not cached. This is not a Kotlin verdict.
Both exact public Maven POM probes returned200 over verified TLS; this does not
prove every Java/Gradle repository connection succeeds.
R3 completed Expo core Kotlin but hit its20-minute bound in Java compilation; private stop exit0, wrapper exit confirmed.
R4 completed core Java and reached our module: actual Kotlin metadata2.3 vs compiler2.1.20 incompatibility, exit1 without timeout.
The standalone Kotlin2.2.21 probe consumed those exact2.3 metadata artifacts successfully.
Controlled native-only correction: Kotlin/Compose compiler2.2.21 plus official KSP2.2.21-2.0.4. npm/runtime library versions were not downgraded; metadata checks remain enabled.
Before snapshots and exact property/root-classpath changes are recorded in NATIVE-COMPAT-PROFILE.json and native-toolchain-before/.
Latest bounded native outcome: {json.dumps(native,sort_keys=True)}
R5 selected the intended Kotlin/KSP versions, but reached the1200-second bound
after configuration output without a new task/compiler/API verdict. The retained
output does not identify the internal operation responsible. Private graceful stop
exit0 and owned launcher exit were verified. Native compatibility remains
unverified; no debug APK assembly was attempted after this inconclusive result.
The SDK XML schema warning is retained and is not identified as the cause of
the timeout. No further blind native retry was performed.
Post-build source comparison excludes generated Gradle subproject outputs while
auditing all target paths for reparse links;5 focused synthetic checks pass.
Root resolution is performed once, rather than redundantly resolving every source file. Inode/size and whole-tree link checks remain enforced.
Do not infer the precise cause of every earlier timeout from this capacity sample.
No Kotlin metadata-check bypass, signing change, npm upgrade or production build. The native compiler/KSP adjustment is explicit and isolated.
Cache scope exception: initial export invoked --clear against Metro's default temporary cache. Prior contents are unknown. CACHE-ISOLATION-FINDING.txt records this mistake; do not claim all shared caches were preserved. Final export uses dedicated transform/file-map/TEMP/EXPO_HOME paths and no clear.
Next native work must run serially in the physical private host with an explicit
wall-time/graceful-stop bound; diagnose first actual compiler/classpath failure.
PHP SDK: pinned official aws/aws-sdk-php3.409.1 installed with unchanged lock,
Composer --no-scripts/--no-plugins, TLS verification retained, exit {sdk['exit_code']}.
Actual SDK autoload and 4 intercepted AWS command serializations: 10 offline checks.
No AWS credentials or live provider calls were used; partial old SDK tree preserved.
Full command arguments/exit codes are in the accompanying JSON and text logs.''')
    text('CAPABILITY-MATRIX.txt',f'''Capability | Classification | Evidence / limitation
Private dependency isolation | IMPLEMENTED AND VERIFIED | 38590 copied files; path/inode/version/lock guards and five helper tests; no claim of npm registry verification of every copied byte.
Server owned intake/evidence binding | IMPLEMENTED — SYNTHETIC ONLY | Actual PDO/HTTP ownership, consent, digest, replay and account-state tests.
ID portrait extraction | IMPLEMENTED — SYNTHETIC ONLY | GD synthetic profile crops/quality; genuine profile registry empty pending D02.
Front camera / native provider bridge | {native_label} | Latest native outcome in BUILD-DIAGNOSTICS; physical/genuine behavior remains NOT TESTED.
Private Metro cache configuration | IMPLEMENTED AND VERIFIED | Final export marker plus dedicated paths; initial default-cache reset is separately disclosed.
Guided genuine challenge | PARTIAL | Provider component owns its challenge; synthetic blink/head checklist is never genuine PAD.
Genuine PAD | NOT TESTED | No live provider or real face processed.
Face comparison / server assessment | IMPLEMENTED — SYNTHETIC ONLY | Real SDK serialization and mocked responses; genuine calibration/accuracy NOT TESTED.
PHP SDK installation / autoload | IMPLEMENTED AND VERIFIED | Official pinned install and offline adapter checks.
Cookie/CSRF mobile-to-PHP transport | IMPLEMENTED — SYNTHETIC ONLY | Actual mobile TypeScript client -> loopback PHP -> disposable DB; no public route mounted.
KYC development screen | IMPLEMENTED — NOT PHYSICALLY TESTED | Separate unchecked purpose consents, owned evidence, pending state, cancellation/status/logout and build deny flag.
Native Activity lifecycle | IMPLEMENTED — NOT PHYSICALLY TESTED | Capture-only pause ownership and fail-closed interruption source/unit checks; task switch/process death still device gate.
Private encrypted metadata / append-only audit | IMPLEMENTED AND VERIFIED | Synthetic codec/DB tests; production key/storage/backup/deletion composition PARTIAL.
Pending / manual-review fallback | IMPLEMENTED — SYNTHETIC ONLY | Mock successes/failures/tamper/expiry stay pending; no active accounts.
Conditional automatic account activation | NOT IMPLEMENTED | Pure eligibility policy exists but activation remains disabled; no account-update route added.
Native debug APK | NOT TESTED | No successful module compile, build or installation.
Full new registration -> genuine KYC -> eligibility | BLOCKED | Current HTTP fixture seeds owned pending intakes; does not rerun OCR/OTP/submission/browser/phone chain.
D02/D04 approved integration | BLOCKED | Profiles, policies, notices, retention and provider authorization not approved.
Production release | BLOCKED | No deployment authorization or end-to-end genuine/physical acceptance.''')
    text('IMPLEMENTATION-RESULTS.txt',f'''MODULE 01B REMAINS PARTIAL. PRODUCTION NO-GO. AUTOMATIC APPROVAL OFF.
Work is restricted to development/defense2; Modules02–08 remain deferred.
The new authenticated dispatcher is unmounted in public routes and disabled by
default without explicit trusted server composition. It reuses login throttling,
password verification, credential epochs, strict JSON, cookie/CSRF session rotation
and a separately scoped pending-intake KYC capability. Client owners/scores/status
are rejected. Existing readonly applicant-status capabilities are not upgraded.
No production/default DB connection target or new migration was added.
The isolated test security.local branch validates the private fixture before
providing loopback settings; the original guarded acceptance-lab branch remains.
Mobile dev entry adds explicit opt-in KYC UI and a guarded pending-submission
handoff/fresh login/back path. It reuses current owned A2/B2 evidence, separate server notice
versions, no unchecked provenance/ownership claims, no automatic retry or activation.
Genuine UI honors the existing false build authorization flag and requires camera
permission. No public/genuine fallback, credentials in evidence or fake PAD pass.
Native flow only treats its capture promise as owning Activity pause behavior;
setup/assessment backgrounding remains interrupted. Physical behavior NOT TESTED.
The genuine server result is bound to current policy, consent, evidence, attempt
and expiry; status remains pending and mocked results cannot be displayed verified.
Read-only current-attempt reconciliation never creates/resumes native sessions.
Timeouts are bounded (ordinary request/body25s, assessment60s); no automatic replay.
Client response length is checked after text decoding; React Native streaming/body
allocation bounds still need device/runtime verification before genuine rollout.
PHP: {total} checks, mobile: {json.dumps(counts)}, DB/HTTP:27+22+5 checks.
See TEST-RESULTS.txt for actual exits, retained failures and physical limitations.
SDK recovery passed; native compilation: {native_label}. No signed production APK was built or installed; see build diagnostics for any development build outcome.
End-to-end coverage here starts at seeded pending synthetic intakes. It does not
prove a fresh human OCR/OTP/submission -> KYC -> eligibility workflow or real PAD.
Preservation:2388 sealed files,24 retained CheckpointB files,178 original mobile
files and signed APK unchanged. All135 checkpoint before snapshots retained;
127 live entries unchanged,8 authorized source deltas, historical reports intact.
Main XAMPP process generation matches at recorded CIM precision; no connection
opened. Disposable ports closed; owned MariaDB stopped via mysqladmin. The completed-request PHP CLI test child was terminated during fixture cleanup; the no-force-kill database field applies to MariaDB, not all CLI children.
Old fixture setup/startup failures and private receipts remain preserved.
No real ID/biometric data, production operation, paid provider call, account
activation, npm dependency upgrade, APK installation or old acceptance restart.
The targeted native compiler/KSP adjustment is recorded; the initial temporary
Metro cache reset is disclosed in CACHE-ISOLATION-FINDING.txt.''')
    text('OWNER-NEXT.txt','''MODULE01B PARTIAL. PRODUCTION NO-GO. DO NOT ADVANCE MODULES02–08.
Read IMPLEMENTATION-RESULTS.txt, TEST-RESULTS.txt, BUILD-DIAGNOSTICS.txt,
CAPABILITY-MATRIX.txt, OWNER-DECISIONS.txt and IMPLEMENTATION.patch.
Verify this new SHA256SUMS.txt against MANIFEST-SHA256.txt. Preserve prior reports.

Next local development action: review the latest native outcome, exact compiler
profile and source diff. R5 has no new compiler verdict after configuration
output; investigate dependency-resolution/build latency before another compile.
The earlier R4 metadata incompatibility has a proposed, separately recorded
compiler/KSP correction but no successful full module compile proves it yet.
Do not repeat consumed build labels blindly.
Do not use the retired junction build host, suppress Kotlin metadata checks,
upgrade Expo/RN or treat an export as an APK. See BUILD-DIAGNOSTICS for the actual verdict.
PrivateKycBuild.py bounds native compile1200s/cached600s/debug1800s/offline300s and uses
only private-cache graceful stop with90s+60s cleanup reserve on timeout. Review
its source, five control-path and five generated-output inventory tests. The
Kotlin2.2.21/KSP2.2.21-2.0.4 profile is an explicit native-only compatibility
adjustment; Expo/React/RN/npm pins remain unchanged. Do not force runtime
dependency downgrades or disable metadata checks.
The consumed R2/offline/R3/R4/R5 and cleanup helpers must not be rerun or overwrite
their logs. Never stop the main XAMPP database or shared Gradle cache.

Before genuine/physical testing: resolve the applicable OWNER-DECISIONS.txt gates,
secure genuine HTTPS/consent/key/portrait/provider composition, native compilation
and separate distinct-package build/install/trial approval. Do not supply real
faces/IDs, keys or passwords in chat or source control. Genuine build flag stays
false until separately authorized. No installed production APK changes.

For further synthetic regressions, use only fresh disposable unit fixtures and
their exact ownership/configuration guards and graceful cleanup. The new HTTP
fixture is not an owner demo launcher or production route; do not restart the
old Module01A acceptance lab or reuse its request IDs/receipts.
No public API mounting, real OTP, automatic approval, migration/deployment,
VPS/DNS/firewall operation or writer release is authorized by this package.
Read CACHE-ISOLATION-FINDING.txt: the initial default temporary Metro reset is
disclosed, not claimed preserved. Final export uses dedicated private caches;
never use --clear with an unreviewed/default shared cache.
Physical camera, lifecycle, TLS/cookie behavior and complete registration handoff
remain unverified; all live results must be recorded separately from mocks.''')
    manifest_files=set(ROOT/x for x in EXISTING+NEW+['tools/'+x for x in TOOLS])
    manifest_files.update(REPO/x['path'] for x in load('CHANGED-FILES.json'))
    for folder in ['backend/services/kyc','mobile/src/features/kycFoundation','mobile/modules/oroconnect-kyc']:
        manifest_files.update(p for p in (ROOT/folder).rglob('*') if p.is_file() and 'build' not in p.parts and '__pycache__' not in p.parts)
    manifest_files.add(ROOT/'reports/module01b-genuine-integration/SHA256SUMS.txt')
    vendor=ROOT/'provider-sdk-recovery/vendor';vendor_files=[p for p in vendor.rglob('*') if p.is_file()]
    for p in vendor_files:assert not p.is_symlink() and not p.is_junction() and p.resolve().is_relative_to(vendor.resolve())
    manifest_files.update(vendor_files);manifest_files.update(p for p in export_folder.rglob('*') if p.is_file())
    text('SDK-VENDOR-INTEGRITY.json',json.dumps({'actual_installed_vendor_files':len(vendor_files),'all_in_parent_manifest':True,'live_provider_calls':0,'official_sdk_version':'3.409.1'},indent=2))
    manifest_files.update(p for p in REPORT.rglob('*') if p.is_file() and p.name not in {'SHA256SUMS.txt','MANIFEST-SHA256.txt'})
    text('SHA256SUMS.txt',''.join(sha(p)+'  '+p.relative_to(REPO).as_posix()+'\n' for p in sorted(manifest_files)))
    pin=sha(REPORT/'SHA256SUMS.txt');text('MANIFEST-SHA256.txt',pin+'  SHA256SUMS.txt')
    for line in (REPORT/'SHA256SUMS.txt').read_text().splitlines():h,n=line.split('  ',1);assert sha(REPO/n)==h
    print(json.dumps({'manifest_entries':len(manifest_files),'manifest_sha256':pin,'module01b':'PARTIAL','production':'NO-GO','automatic_approval':False,'php_checks':total,'mobile':counts}))
if __name__=='__main__':finish() if '--final' in sys.argv else prepare()
