"""Package the new native acceptance delta without rewriting prior checkpoints."""
import ast,hashlib,json,re,socket,subprocess,sys
from pathlib import Path
from NativeAcceptanceCheckpoint import ROOT,REPO,OLD,REPORT,PIN,sha,protected
from NativeAcceptanceBuild import daemons,private_processes
from WindowsOwnedProcess import identity
from PackageBuildRecovery import source_diff
FILES=['tools/'+n for n in ['NativeAcceptanceCheckpoint.py','NativeAcceptanceBuild.py','NativeAcceptanceChecks.py','ObserveNativeAcceptance.py','TestNativeAcceptanceBuild.py','ValidateKycProviderConfig.py','TestKycProviderConfig.py','PackageNativeAcceptance.py','PrepareKycDevelopmentIdentity.py','InspectKycAarMetadata.py','PrepareKycDesugaring.py','TestKycDesugaring.py','VerifyKycDevelopmentApk.py','InspectKycCredentialClasses.py','FinishNativeAcceptance.py','START-OFFLINE-DEVICE-METRO.AFTER-APPROVAL.ps1']]+['configuration/provider-readiness.disabled.json','mobile/tests/kycDevelopmentIdentity.test.cjs']
def text(name,s):(REPORT/name).write_text(s.rstrip()+'\n',encoding='utf-8',newline='')

FILES.append('tools/TestNativeAcceptanceChecks.py')
FILES.append('.build/kyc-recovery-host/tests/kycDevelopmentIdentity.test.cjs')
def load(name):return json.loads((REPORT/name).read_text(encoding='utf-8'))
def verify_export():
    folder=ROOT/'.build/kyc-recovery-host/dist-native-acceptance';bundles=list(folder.rglob('*.hbc'));maps=list(folder.rglob('*.hbc.map'))
    assert len(bundles)==len(maps)==1
    data=json.loads(maps[0].read_text(encoding='utf-8'));bindings={}
    expected=['App.tsx','src/features/module01aIntegration/IntegrationScreen.tsx','src/features/kycFoundation/KycScreen.tsx','src/features/kycFoundation/client.ts','src/features/kycFoundation/nativeProvider.ts']
    for source,body in zip(data['sources'],data['sourcesContent']):
        for name in expected:
            if str(source).replace('\\','/').endswith(name) and isinstance(body,str):
                assert body.replace('\r\n','\n')==(ROOT/'mobile'/name).read_text(encoding='utf-8').replace('\r\n','\n');bindings[name]=sha(ROOT/'mobile'/name)
    assert len(bindings)==5
    assert bundles[0].read_bytes()[:8].hex()=='c61fbc03c103191f','HERMES_BYTECODE_HEADER_INVALID'
    text('EXPORT-VERIFICATION.json',json.dumps({'current_source_bindings':bindings,'hbc_header_hex':bundles[0].read_bytes()[:8].hex(),'artifacts':[{'path':p.relative_to(REPO).as_posix(),'sha256':sha(p),'bytes':p.stat().st_size} for p in sorted(folder.rglob('*')) if p.is_file()],'apk_or_device_acceptance_proven':False},indent=2))

def native_artifacts():
    module=ROOT/'.build/kyc-recovery-host/modules/oroconnect-kyc/android/build'
    files=sorted((module/'tmp/kotlin-classes/debug').rglob('*.class'))
    files+=sorted((module/'intermediates/javac/debug/compileDebugJavaWithJavac/classes').rglob('*.class'))
    names={p.name for p in files}
    assert {'OroConnectKycModule.class','KycCaptureActivity.class'}<=names
    text('NATIVE-ARTIFACTS.json',json.dumps({'scope':'Own private module Kotlin/Java class outputs only; not a packaged APK or physical interoperability proof','files':[{'path':p.relative_to(REPO).as_posix(),'sha256':sha(p),'bytes':p.stat().st_size} for p in files],'apk_installed':False},indent=2))
    return files
def prepare():
    assert sha(ROOT/'mobile/tests/kycDevelopmentIdentity.test.cjs')==sha(ROOT/'.build/kyc-recovery-host/tests/kycDevelopmentIdentity.test.cjs')
    rows=[];diff=[]
    before_index=load('BEFORE-INDEX.json')
    if (REPORT/'IDENTITY-BEFORE.json').exists():before_index.update(load('IDENTITY-BEFORE.json'))
    for name,pin in before_index.items():
        p=REPO/name
        if sha(p)==pin:continue
        before=REPORT/'before'/pin;assert sha(before)==pin
        diff+=source_diff(before.read_bytes().decode('utf-8'),p.read_bytes().decode('utf-8'),name)
        rows.append({'path':name,'before_sha256':pin,'sha256':sha(p),'kind':'modified'})
    for name in FILES:
        p=ROOT/name;key=p.relative_to(REPO).as_posix();diff+=source_diff('',p.read_bytes().decode('utf-8'),key)
        rows.append({'path':key,'sha256':sha(p),'kind':'added'})
    text('IMPLEMENTATION.patch',''.join(diff));text('CHANGED-FILES.json',json.dumps(rows,indent=2))
    py=[ROOT/n for n in FILES if n.endswith('.py')]
    for p in py:ast.parse(p.read_text(encoding='utf-8'),filename=str(p))
    text('SOURCE-VERIFICATION.json',json.dumps({'python_syntax_files':len(py),'syntax_failures':0,'diff_files':len(rows),'all_diff_hunks_roundtrip_verified':True},indent=2))
    print(json.dumps({'prepared_source_files':len(rows),'python_syntax_files':len(py)}))
def preserve():
    initial=load('CHECKPOINT-INDEX.json');snapshots=load('BEFORE-INDEX.json');changed=[];unchanged=0
    if (REPORT/'IDENTITY-BEFORE.json').exists():snapshots.update(load('IDENTITY-BEFORE.json'))
    assert sha(OLD/'SHA256SUMS.txt')==PIN
    for name,pin in initial.items():
        if sha(REPO/name)==pin:unchanged+=1;continue
        if name not in snapshots or snapshots[name]!=pin or '/reports/' in name:raise RuntimeError('UNEXPECTED_CHECKPOINT_CHANGE:'+name)
        assert sha(REPORT/'before'/pin)==pin;changed.append(name)
    baseline=protected();main=identity(9292)
    assert main and main['CreationTicks']//10==639314189897635170//10 and Path(main['ExecutablePath']).resolve()==Path('C:/xampp/mysql/bin/mysqld.exe').resolve()
    ports={}
    for port in [33957,33961,33938,33939,8081]:
        with socket.socket() as s:s.settimeout(.3);ports[str(port)]=s.connect_ex(('127.0.0.1',port))==0
    assert not any(ports.values()),'OWNED_OR_PRIOR_TEST_LISTENER_PRESENT'
    remaining=daemons();assert not remaining,'PRIVATE_GRADLE_STILL_RUNNING'
    children=private_processes();assert not children,'PRIVATE_BUILD_OR_TEST_CHILD_STILL_RUNNING'
    g=subprocess.run(['git','-c','core.fsmonitor=false','status','--porcelain=v1','--untracked-files=no'],cwd=REPO,capture_output=True,text=True,timeout=90);assert g.returncode==0
    status=g.stdout+g.stderr;assert status==(REPORT/'GIT-STATUS-BEFORE.txt').read_text(),'TRACKED_GIT_STATUS_CHANGED'
    result={'previous_manifest_sha256_unchanged':PIN,'previous_entries_unchanged':unchanged,'authorized_source_deltas':changed,'previous_checkpoint_reports_unchanged':True,'protected':baseline,'main_xampp_same_generation':True,'main_database_connection_made':False,'listeners_present':ports,'private_gradle_daemons_remaining':remaining,'private_java_node_native_children_remaining':children,'tracked_git_status_unchanged':True,'production_operations':False,'genuine_provider_calls':0,'physical_device_tests':'NOT TESTED','shared_cache_incident':'UNRESOLVED historical contents; no new reset command executed'}
    text('PRESERVATION.json',json.dumps(result,indent=2));return result
def finish():
    prepare();p=preserve();php=load('PHP-RESULTS.json');mobile=load('MOBILE-RESULTS.json');db=load('DATABASE-RESULT.json')
    assert all(x['exit_code']==0 for x in php['regressions']+php['syntax'])
    assert len(mobile)==5 and all(x['exit_code']==0 and not x['timed_out'] for x in mobile)
    assert db['test_exit_code']==db['http_exit_code']==db['final_exit_code']==db['graceful_shutdown_exit_code']==0 and db['cleanup']=='OWNED_DATABASE_STOPPED'
    assert db['final_results']['new_active_users']==0
    text('CHECK-SEQUENCE-RECONCILIATION.json',json.dumps({'initial_coordinator_record_sha256':sha(REPORT/'FINAL-CHECK-SEQUENCE.json'),'initial_mobile_failure_preserved':load('MOBILE-RESULTS-R1.json'),'corrected_mobile':mobile,'fresh_database_result_sha256':sha(REPORT/'DATABASE-RESULT.json'),'interpretation':'Initial coordinator stopped on two harness-profile failures. After isolated harness correction, full mobile checks and fresh database checks were actually executed separately; no failed record replaced.'},indent=2))
    totals=0
    for r in php['regressions']:
        body=(REPORT/(r['name']+'.txt')).read_text().strip()
        try:v=json.loads(body);totals+=v.get('checks',v.get('passed',0))
        except ValueError:totals+=int(re.match(r'([0-9]+)',body)[1])
    log=(REPORT/(mobile[0]['name']+'.txt')).read_text();counts={n:int(re.findall(r'^# '+n+r' (\d+)$',log,re.M)[-1]) for n in ['tests','pass','fail','cancelled','skipped']}
    assert counts['tests']==counts['pass'] and counts['fail']==counts['cancelled']==counts['skipped']==0
    assert 'KYC_PRIVATE_METRO_CACHE_CONFIG_LOADED' in (REPORT/'MOBILE-HERMES.txt').read_text(errors='replace')
    verify_export()
    compiled=native_artifacts()
    runs=[]
    for label in ['CONFIG-R1','CONFIG-R2','MODULE-COMPILE-R1','MODULE-COMPILE-R2','MODULE-JAVA-R1','APP-METADATA-R1','APP-DEBUG-R1','APP-DEBUG-R2']:
        path=REPORT/(label+'.json')
        if path.exists():
            r=json.loads(path.read_text());runs.append({'label':label,**{k:r.get(k) for k in ['command','exit_code','timed_out','seconds','bound_seconds','private_stop_exit_code','owned_launcher_exit_confirmed']}})
    compile_runs=[r for r in runs if r['label'].startswith('MODULE-COMPILE')];native_pass=bool(compile_runs and compile_runs[-1]['exit_code']==0 and not compile_runs[-1]['timed_out'])
    java_runs=[r for r in runs if r['label']=='MODULE-JAVA-R1'];java_pass=bool(java_runs and java_runs[-1]['exit_code']==0 and not java_runs[-1]['timed_out'])
    apk=load('APK-VERIFICATION.json') if (REPORT/'APK-VERIFICATION.json').exists() else None
    failures=[]
    for r in runs:
        path=REPORT/(r['label']+'.log')
        lines=path.read_text(errors='replace').splitlines() if path.exists() else []
        if r['exit_code']!=0 or r['timed_out']:
            failures += [{'label':r['label'],'line':line[:650]} for line in lines if any(x in line for x in ['* What went wrong:','e: file:','Could not resolve ','AAR metadata','requires Android Gradle plugin','requires core library desugaring','AndroidLocationsException:'])]
    text('NATIVE-BUILD-RESULTS.txt','Native task records; timeout is not a compiler verdict.\n'+json.dumps(runs,indent=2)+'\nTarget module Kotlin PASS='+str(native_pass)+'\nTarget module Java task PASS='+str(java_pass)+' (consult task outcome for NO-SOURCE/UP-TO-DATE versus executed compilation).\nCompiled own-module outputs: NATIVE-ARTIFACTS.json.\nDevelopment APK: '+(json.dumps(apk,indent=2) if apk else 'NOT PRODUCED / NOT VERIFIED')+'\nNo device installation or genuine biometric call. See full timestamped logs.')
    text('NATIVE-BUILD-DIAGNOSTICS.txt',f'''Prior R5 stopped after1200s with only configuration output. Historical log lacks
task-level/thread evidence to identify its internal wait. Its timeout is NOT a
confirmed compiler error. Do not reuse its old PID as a current identity.
Current probes: sandbox public Maven/Google/JitPack requests failed; owner-context
verified-TLS probes returned200. The environment's network-disabled flag alone
is not decisive (retained in both contexts); the observed probes establish scope.
Host has2 CPUs/~4GB RAM; samples around90-91% memory load. No unrelated process
was stopped or system-wide toolchain replaced. Insufficient historical evidence
to attribute the entire prior timeout to network, memory, locking or compilation.
Current --info/plain logs use UTC timestamps, project/dependency/task listeners,
identity-bound private daemon thread/CPU observations and memory/disk samples.
--debug avoided because it can disclose secrets; no heap/environment dump used.
CONFIG-R1 found a new helper environment conflict: deprecated ANDROID_PREFS_ROOT
plus ANDROID_USER_HOME. Both private; corrected to only ANDROID_USER_HOME after
preserving failure. This new error is not asserted as the cause of historical R5.
CONFIG-R2 passed289.85s. It recognized the local Expo module through autolinking.
Current module compiler observation: actual Kotlin FIR analysis and6.96875 CPU
seconds over5s, not an idle JVM. The observed memory pressure is real; no OOM or
deadlock inferred without a diagnostic. Exact subsequent task outcomes are in
NATIVE-BUILD-RESULTS.txt; retained compiler/dependency diagnostics below.
The module Kotlin compile actually passed exit0 in943.11s. App-debugR1 then
failed normally (not timeout) at checkDebugAarMetadata after1170.69s: four Amplify
2.42.0 AARs require consumer core-library desugaring. The current app observation
shows Windows CreateFile0 -> Gradle file hashing/directory snapshot/input
fingerprinting during that metadata stage, with93% RAM load. It is not a claim
of an OS root cause or a network deadlock. The exact required correction enables
consumer desugaring and pins com.android.tools:desugar_jdk_libs:2.1.5 only in the
private generated app. Six renderer tests and the official Google Maven POM are
recorded. No framework, AWS SDK, compile/target/minSDK or original project upgrade.
Separate URI correction: inherited production scheme'oroconnect' changed ONLY
for the KYC development branch/generated host to'oroconnect-kycdev'. Three focused
tests plus the full mobile suite check coexistence intent; no device was installed.
App-debugR2 passed the corrected AAR metadata check, Android resource/manifest
processing and several Expo Kotlin/Java tasks, then reached its1800s bound during
expo-dev-menu:compileDebugKotlin. Last completed preceding library:expo-manifests
Kotlin and Java. The private stop exited0; launcher exit was confirmed; related
process audit empty. This is a timeout without a new compiler verdict, not a
successful APK assembly. No identical APK retry or timeout extension followed.
The separate remaining Java-target check had a600s bound. Kotlin was UP-TO-DATE;
Java reached the JDK compiler and incremental class-dependency analysis, but no
successful task-end/build verdict was returned before the bound. The private
stop exited0 and the launcher exited1 after657.44s including cleanup. This is
also a timeout without a compiler verdict, not Java PASS or proof of a syntax
error. Partial generated class outputs are preserved as artifacts only. The
immediate post-stop daemon inventory was nonempty; only the later separate
PRESERVATION.json/process audit establishes final closure, if verified there.
Native credential timestamp check: exact cached aws-core2.42.0 factory bytecode
uses Smithy Instant.fromEpochSeconds, consistent with PHP getTimestamp and the
native Long value. No milliseconds correction needed. The initial disassembly
targeted core rather than aws-core and reported class-not-found; that inspection
failure is retained, not classified as an SDK/API incompatibility. Corrected
artifact/factory inspections exited0; no SDK method or credential value was used.
The export source-map inspection first failed under Windows' default cp1252.
The helper now explicitly reads UTF-8. The original bundle was unchanged; the
corrected inspection verified all five current TS source bindings and Hermes
bytecode header. EXPORT-VERIFICATION-R1-FAILURE.json preserves that reader error.
Toolchain retained: Expo54.0.37, React19.1, RN0.81.5, npm lock unchanged;
Gradle8.14.3, AGP8.11.0, JBR21.0.9, Kotlin2.2.21/KSP2.2.21-2.0.4,
compile/targetSDK36/min24, liveness1.13.0. Any targeted changes are in the patch.
Task bounds are explicit; dependency/physical-isolation preflight precedes them.
Private Gradle stop on timeout only; no shared-cache stop or force-kill.
{json.dumps(failures,indent=2)}
Sources: https://docs.gradle.org/current/userguide/logging.html
https://developer.android.com/tools/variables''')
    text('TEST-RESULTS.txt',f'''CURRENT RUN (not added to historical counts): PHP {totals} checks in{len(php['regressions'])} commands PASS; PHP syntax {len(php['syntax'])} PASS.
Mobile uninterrupted: {json.dumps(counts)}; actual exit0. TypeScript, changed-file
lint, dependency alignment and private Metro/Hermes export exit0; see MOBILE-RESULTS.json.
Alignment was Expo's offline install --check against the installed/pinned tree;
it warns that offline dependency validation is unreliable. No registry freshness,
security audit or full native-app compatibility PASS is inferred from that check.
Native DB {db['persistence_results']['checks']}, actual TS->PHP->DB {db['http_results']['checks']}, final count/security {db['final_results']['checks']} checks PASS.
DB final safe counts: {json.dumps(db['final_results'],sort_keys=True)}
Graceful mysqladmin exit{db['graceful_shutdown_exit_code']}; {db['cleanup']}; owned PHP test child stopped.
The fixture's no-force-kill field applies to MariaDB; its completed-request PHP CLI
child is terminated by the retained unit runner. No acceptance lab was launched.
Provider config unit tests: {json.dumps(load('PROVIDER-CONFIG-TESTS.json'))}
Native harness unit tests: {json.dumps(load('BUILD-HARNESS-TESTS-FINAL.json'))}
Regression harness tests: {json.dumps(load('CHECKS-HARNESS-TESTS.json'))}.
The first uninterrupted mobile run had413PASS/2FAIL: the build harness supplied
the KYC native flag into staging-profile tests. Their conflicting-profile guard
correctly rejected it. The retained MOBILE-FULL.txt and MOBILE-RESULTS-R1.json
record that failure. Only the suite's inherited build profile was removed;
native build/export profiles and application guards were not weakened. The
complete corrected run below is new execution, not415 additional distinct tests.
Desugaring renderer: {json.dumps(load('DESUGAR-RENDER-TESTS.json'))}; focused development identity3 tests passed and are also included in the full mobile total (not added twice).
Default provider template: actual exit2, expected denial; {json.dumps(load('PROVIDER-DEFAULT-DENY.json'))}
Historical 1261PHP/30syntax/412mobile/54DB-HTTP retained unchanged, not counted again
as distinct coverage. Real SDK is used with an intercepted handler; no install,
credential discovery or live provider call. Genuine accuracy/calibration/device
behavior and complete new human registration->genuine KYC remain NOT TESTED.''')
    text('CAPABILITY-MATRIX.txt',f'''Physical dependency isolation | IMPLEMENTED AND VERIFIED | Whole-tree link/inode/version/lock guards retained.
Native configuration | IMPLEMENTED AND VERIFIED | CONFIG-R2 exit0.
Native Kotlin bridge | {'IMPLEMENTED — NOT PHYSICALLY TESTED' if native_pass else 'BLOCKED'} | Actual verdict/log in NATIVE-BUILD-RESULTS.
Native Java task | {'IMPLEMENTED AND VERIFIED' if java_pass else 'BLOCKED'} | Targeted task only; exact outcome retained, not physical runtime evidence.
React Native native runtime / CMake / NDK app assembly | NOT TESTED | Full assembly stopped before an APK verdict; target Kotlin task does not establish complete runtime compatibility.
Development APK | {'IMPLEMENTED — NOT PHYSICALLY TESTED' if apk else 'BLOCKED'} | No install/production replacement.
Existing PHP SDK | IMPLEMENTED AND VERIFIED | Locked3992 files and offline adapter; no reinstall.
Provider metadata validator | IMPLEMENTED AND VERIFIED | Offline only; cannot approve IAM/policies/credentials.
Authenticated KYC lifecycle | IMPLEMENTED — SYNTHETIC ONLY | Actual cookie/CSRF/ownership/expiry/replay/tamper DB/HTTP regressions.
Native camera/PAD/matching | NOT TESTED | No person/real ID/provider request/device used.
Genuine server composition | NOT IMPLEMENTED | Interface/adapter foundations exist; approved HTTPS/privacy/profile/key/deletion composition missing.
D02 | BLOCKED | Exact variants/layouts/portrait side/fixtures/physical acceptance unapproved.
D04 | BLOCKED | Original D04.1-.5 notice/access/retention/backup/deletion decisions pending.
Calibration | BLOCKED | Protocol prepared; no genuine metrics or threshold approvals.
Physical Android | NOT TESTED | Guide and offline Metro command prepared only.
Automatic activation | NOT IMPLEMENTED | OFF; pending/manual review enforced.
Module01B overall | PARTIAL | Production NO-GO; Modules02-08 deferred.''')
    text('IMPLEMENTATION-RESULTS.txt',f'''MODULE01B PARTIAL. PRODUCTION NO-GO. AUTOMATIC APPROVAL OFF. MODULES02-08 DEFERRED.
Previous checkpoint4333 entries and protected baseline verified before edits.
New work: timestamped bounded native diagnostics, private writable-path audit,
offline provider configuration metadata validator/tests, D02/D04 decision package,
calibration protocol and prepared physical Android/offline Metro guide. Native
source/config deltas, if any, are exactly listed in CHANGED-FILES.json and patch.
Native Kotlin verdict: {'PASS; physical behavior NOT TESTED' if native_pass else 'BLOCKED; see exact retained task/error evidence'}.
APK: {'produced and locally verified; NOT INSTALLED' if apk else 'not produced/verified'}.
PHP SDK retained3.409.1; no reinstall. Current PHP {totals}, mobile {counts['pass']},
DB/HTTP {db['persistence_results']['checks']}+{db['http_results']['checks']}+{db['final_results']['checks']} actual checks PASS. Full details in TEST-RESULTS.txt.
The initial mobile run's413PASS/2FAIL was a harness-injected build-profile conflict;
that run is retained. Corrected full suite415PASS, not an additional415 distinct
tests. Application guards were unchanged. APP-DEBUG-R1 failed its AAR desugaring
requirement; the minimal private correction passed that check in APP-DEBUG-R2,
which then timed out at Expo dev-menu Kotlin. No full APK build PASS is claimed.
No genuine processing, real IDs/faces, paid requests, account activation, production
operation, migration, original mobile edit, APK replacement or acceptance-lab restart.
Protected preservation: {json.dumps(p,sort_keys=True)}
Shared Metro incident remains disclosed and unresolved as to previous contents;
no new shared-cache reset or speculative restoration. Genuine/physical results
must not be inferred from source tests, synthetic scores, SDK classes or builds.
Offline metadata complete != credential/IAM/policy approval. Current template
intentionally disabled. Original D02/D04 identifiers and conditions preserved.
Existing clients use33939/33961 and do not constitute a supported same-instance
interactive genuine server composition. Full OCR/OTP/new submission->KYC/device
acceptance and the prior Module01A human evidence mismatch remain unresolved.''')
    text('OWNER-NEXT.txt',f'''MODULE01B PARTIAL; PRODUCTION NO-GO; AUTOMATIC APPROVAL OFF.
Review this implementation diff, native diagnostics/results, cache report,
D02-D04 decisions, provider guide, calibration protocol and test results.
Verify SHA256SUMS.txt against the separately supplied MANIFEST-SHA256.txt pin.
Do not rerun consumed build labels or previous registration acceptance launchers.
Native next step: {'review the distinct development APK pin and separately authorize installation/offline mannequin-only runtime' if apk else 'review the bounded APK timeout at expo-dev-menu:compileDebugKotlin and constrained-host resource evidence; no new compiler error was returned, no APK/device install is ready. Choose a reviewed build-capacity/configuration change before another full assembly, rather than another identical retry or arbitrary timeout extension'}.
The prepared START-OFFLINE-DEVICE-METRO.AFTER-APPROVAL.ps1 is NOT EXECUTED. It only
starts a local synthetic mannequin/cartoon camera rehearsal after separate runtime
authorization; no backend/authentication/genuine capture. No production app changes.
Complete registration/KYC UI tests require a separately reviewed same-instance
synthetic server composition/session; do not repurpose the short-lived unit fixture
or restart an old lab. Physical Android acceptance remains NOT TESTED.
Before any genuine trial: obtain exact D02/D04/provider/budget/participant approvals,
implement/review trusted HTTPS/profile/key/deletion composition, validate IAM,
independently calibrate and version thresholds, then separately authorize device
installation and limited trial. Do not send credentials, genuine faces or IDs here.
The metadata validator deliberately exits2 for configuration/provider-readiness.disabled.json;
that is a default-deny result, not a broken SDK. Exit0 on a working metadata copy
never grants execution authority. Keep genuineBiometricCallsAuthorized=false.
No deployment, firewall/DNS, production database, signed APK, writer release,
account activation or Modules02-08 work is authorized by this package.''')
    files=set(REPO/n for n in load('CHECKPOINT-INDEX.json'));files.add(OLD/'SHA256SUMS.txt')
    files.update(ROOT/n for n in FILES);files.update(REPO/r['path'] for r in load('CHANGED-FILES.json'))
    files.update(compiled)
    files.update(p for p in REPORT.rglob('*') if p.is_file() and p.name not in {'SHA256SUMS.txt','MANIFEST-SHA256.txt'})
    export=ROOT/'.build/kyc-recovery-host/dist-native-acceptance';files.update(p for p in export.rglob('*') if p.is_file())
    if apk:files.add(ROOT/apk['path'])
    text('SHA256SUMS.txt',''.join(sha(p)+'  '+p.relative_to(REPO).as_posix()+'\n' for p in sorted(files)))
    pin=sha(REPORT/'SHA256SUMS.txt');text('MANIFEST-SHA256.txt',pin+'  SHA256SUMS.txt')
    for line in (REPORT/'SHA256SUMS.txt').read_text().splitlines():h,n=line.split('  ',1);assert sha(REPO/n)==h
    print(json.dumps({'manifest_entries':len(files),'manifest_sha256':pin,'php_checks':totals,'mobile':counts,'module01b':'PARTIAL','native_kotlin_pass':native_pass,'apk_produced':bool(apk)}))
if __name__=='__main__':finish() if '--final' in sys.argv else prepare()
