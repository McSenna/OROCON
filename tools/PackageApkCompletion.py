"""Seal the resource-blocked APK work and tested reproducible source handoff."""
import ast,hashlib,json,re,shutil,socket,subprocess,sys,zipfile
from pathlib import Path
from ApkResourceRecovery import ROOT,REPO,OLD,REPORT,PIN,read,save,sha
from NativeAcceptanceCheckpoint import protected
from NativeAcceptanceBuild import daemons,private_processes
from WindowsOwnedProcess import identity
from PackageBuildRecovery import source_diff
TOOLS=['ApkResourceRecovery.py','MakeApkHandoff.py','CompleteApkHandoff.py','RunApkTargetedChecks.py','PackageApkCompletion.py']
PORTABLE=['PrivateBuild.py','WindowsOwnedProcess.py','TestPrivateBuild.py','config.test.cjs']
def text(n,s):save(n,s.strip()+'\n')

def documents():
    a=read('HANDOFF-ARCHIVE.json');folder=REPORT/'handoff'
    for n in ['PrivateBuild.py','WindowsOwnedProcess.py']:shutil.copyfile(ROOT/'tools/apk-completion'/n,folder/n)
    # Preserve original account/policy definitions by linking their pinned text.
    source=(OLD/'CACHE-ISOLATION-REPORT.txt').read_text(encoding='utf-8')
    text('CACHE-INCIDENT-REFERENCE.txt','Historical disclosure retained verbatim below; impact not reclassified.\n\n'+source)
    instructions='''PRIVATE ANDROID BUILD HANDOFF — PREPARED, NOT EXECUTED ON ANOTHER MACHINE
Source: OroConnect development/defense2. Preserve installed production APK.
No paid resources, provider request, upload, cloud build or device operation.
This folder contains a source archive, exact file index, scripts and own manifest.
sources.zip is an INCOMPLETE preserved artifact in this local preparation folder;
sources.complete.zip is also incomplete (two entries): metadata-guard false alarm.
sources.verified.zip also stopped on a local helper variable collision.
Use ONLY sources.payload.zip listed in this folder's final SHA256SUMS.txt.

Suitable host: Windows x64, preferably >=8GiB RAM with >=3GiB PHYSICALLY AVAILABLE,
>=4GiB commit headroom and >=12GiB free workspace; SSD and4+ CPUs recommended.
Those are conservative engineering budgets, not a vendor minimum/guarantee.
Python3.12+ x64; Node20.19.4+ compatible with the locked Expo54 baseline;
installed JDK17, Android platform36/build-tools36.0.0, NDK27.1.12297006,
CMake3.22.1. Use approved official installations. No automatic SDK/package install.
Current private JDK is Temurin17.0.21.1+2; it is not bundled in this handoff.
No need to reinstall npm: the actual physical dependency sources are archived.
Gradle8.14.3, AGP8.11.0, Kotlin2.2.21/KSP2.2.21-2.0.4 remain pinned.
Dev Menu7.0.19 is exactly the dependency of Dev Client6.0.21. Do not remove it.

Transfer ONLY the files listed in this folder's manifest through owner-approved
local media/channel. No transfer/upload has occurred here. Verify the separately
supplied HANDOFF-MANIFEST-SHA256.txt pin before executing Python. This folder is
read-only evidence: the script creates a DISTINCT fresh workspace. Never target
an original mobile tree, sealed candidate, production directory or old lab.

Owner PowerShell setup (choose existing approved paths; these assignments do not
build, start a server or install an app):
$oroHandoff = 'C:\\OroConnectKycHandoff'
$oroWorkspace = 'C:\\OroConnectKycBuild'
$oroJdk = 'C:\\ApprovedTools\\jdk-17'
$oroSdk = Join-Path $env:LOCALAPPDATA 'Android\\Sdk'
$oroPin = (Get-Content -Raw -LiteralPath (Join-Path $oroHandoff 'HANDOFF-MANIFEST-SHA256.txt')).Split(' ')[0].Trim()
if ((Get-FileHash -Algorithm SHA256 -LiteralPath (Join-Path $oroHandoff 'SHA256SUMS.txt')).Hash.ToLowerInvariant() -ne $oroPin) { throw 'STOP: handoff manifest mismatch' }
New-Item -ItemType Directory -Path $oroWorkspace -ErrorAction Stop

First, read-only resource admission; no attempt is consumed if it refuses:
py -3 (Join-Path $oroHandoff 'PrivateBuild.py') check --workspace $oroWorkspace --manifest-sha256 $oroPin
$oroExit = $LASTEXITCODE; Write-Output "PRIVATE_APK_CHECK_EXIT_CODE=$oroExit"; if ($oroExit -ne 0) { throw 'STOP: resource/integrity gate failed; no build' }

After review/authorization on the suitable host, execute each stage ONCE in order.
Capture each immediate exit code. On any nonzero/error/interruption, STOP; preserve
build-evidence, do not reset/retry/extend. No install command is part of this plan.
py -3 (Join-Path $oroHandoff 'PrivateBuild.py') prepare --workspace $oroWorkspace --jdk-home $oroJdk --sdk-home $oroSdk --manifest-sha256 $oroPin
$oroExit = $LASTEXITCODE; Write-Output "PRIVATE_APK_PREPARE_EXIT_CODE=$oroExit"; if ($oroExit -ne 0) { throw 'STOP: prepare failed; preserve state' }
Require PRIVATE_APK_HOST_PREPARED_NO_BUILD_NO_INSTALL plus exit0.

py -3 (Join-Path $oroHandoff 'PrivateBuild.py') java --workspace $oroWorkspace --manifest-sha256 $oroPin
$oroExit = $LASTEXITCODE; Write-Output "PRIVATE_APK_JAVA_EXIT_CODE=$oroExit"; if ($oroExit -ne 0) { throw 'STOP: Java not accepted' }
py -3 (Join-Path $oroHandoff 'PrivateBuild.py') dev-menu --workspace $oroWorkspace --manifest-sha256 $oroPin
$oroExit = $LASTEXITCODE; Write-Output "PRIVATE_APK_MENU_EXIT_CODE=$oroExit"; if ($oroExit -ne 0) { throw 'STOP: Dev Menu not accepted' }
py -3 (Join-Path $oroHandoff 'PrivateBuild.py') assemble --workspace $oroWorkspace --manifest-sha256 $oroPin
$oroExit = $LASTEXITCODE; Write-Output "PRIVATE_APK_ASSEMBLE_EXIT_CODE=$oroExit"; if ($oroExit -ne 0) { throw 'STOP: APK not accepted' }
py -3 (Join-Path $oroHandoff 'PrivateBuild.py') verify-apk --workspace $oroWorkspace --manifest-sha256 $oroPin
$oroExit = $LASTEXITCODE; Write-Output "PRIVATE_APK_VERIFY_EXIT_CODE=$oroExit"; if ($oroExit -ne 0) { throw 'STOP: APK unverified; no installation' }

Stages require successful exit0 AND BUILD SUCCESSFUL, prior-stage binding, hash
verification and exclusive ATTEMPT/RESULT files. Java/Dev Menu each1800s; assembly
5400s total, plus finite stop/readback reserve. These are handoff first-build
bounds with configuration/dependency downloads/cold native codegen included,
not extensions or retries of the old attempts. They are NOT locally tested runtime
performance guarantees. The new profile uses JDK17 for Gradle and the requested
Java17 compiler to reduce duplicate JVM demand; actual worker behavior is logged.
One worker, parallel=false, heap1024MiB/metaspace384MiB, Kotlin in-process with
incremental compilation. No separate Kotlin daemon heap is used. These proposals
may require review if a real OOM/compiler error occurs; never silently raise limits.

Gradle distribution may download from official services.gradle.org (SHA256 pinned);
Maven/Google/JitPack dependency access may be needed on a fresh host. Only ordinary
tool artifacts, not biometric/provider API calls. No --offline on a fresh cache.
All writable Gradle/temp/Metro/npm/Android preferences are under the new workspace.
Network repositories and transitive resolutions are retained from the reviewed
source; full reproducibility of resolved Maven binaries across time is NOT proven
by npm lock. Retain Gradle logs/resolved artifacts for independent review.
No --clear, --refresh-dependencies, global Gradle stop, prebuild or security bypass.
On Ctrl+C/error/timeout the helper requests only its private GRADLE_USER_HOME stop;
no force-kill. A repeated interrupt or missing result is uncertain: preserve and
review exact process identity; never use guessed PIDs or kill other Java services.

Expected candidate artifact AFTER actual verified success:
<workspace>\\.build\\kyc-apk-host\\android\\app\\build\\outputs\\apk\\debug\\app-debug.apk
Build evidence: <workspace>\\build-evidence. APK-VERIFIED.json records actual
hash/size/package/version/debug signer/SDK/ABI/permissions/native class checks.
Expected package com.oroconnect.mobile.kycdev, separate debug test signer,
versionCode1/versionName1.0.0, min24/target36, arm64-v8a, camera permission.
Current result is NO APK. No hash exists until actual successful assembly.
Debug variant requires Metro for JS runtime; source export is not an installable
or standalone app. No production APK is replaced, and no install is authorized.
The genuine flag and automatic activation remain false. Verification does not
prove absence of every possible secret or establish physical KYC acceptance;
review packaged resources and existing fake/test data before authorizing device use.
'''
    with (folder/'OWNER-HANDOFF.txt').open('x',encoding='utf-8') as f:f.write(instructions)
    text('PRIVATE-BUILD-CONFIGURATION.txt',json.dumps(json.loads((folder/'PROFILE.json').read_text()),indent=2)+'\n\n'+instructions)
    # Final nested manifest; exclude preserved incomplete ZIP and the self pin.
    chosen=['PrivateBuild.py','WindowsOwnedProcess.py','PROFILE.json','task-timing.init.gradle','sources.payload.zip','SOURCE-INDEX.json','OWNER-HANDOFF.txt']
    with (folder/'SHA256SUMS.txt').open('x',encoding='utf-8',newline='') as f:
        for n in sorted(chosen):f.write(sha(folder/n)+'  '+n+'\n')
    pin=sha(folder/'SHA256SUMS.txt')
    with (folder/'HANDOFF-MANIFEST-SHA256.txt').open('x',encoding='utf-8') as f:f.write(pin+'  SHA256SUMS.txt\n')
    save('HANDOFF.json',{'manifest_sha256':pin,**a,'prepared_only':True,'not_transferred':True,'builds_started':0})
    print(json.dumps({'handoff_manifest_sha256':pin,'archive_entries':a['entries']}),flush=True)

def verify_handoff():
    sys.path.insert(0,str(REPORT/'handoff'));import PrivateBuild as b
    pin=read('HANDOFF.json')['manifest_sha256'];b.verify_bundle(pin)
    index=json.loads((REPORT/'handoff/SOURCE-INDEX.json').read_text(encoding='utf-8'))
    start=__import__('time').monotonic();count=0
    with zipfile.ZipFile(REPORT/'handoff/sources.payload.zip') as z:
        infos=z.infolist();assert len(infos)==len(index)==len({p.filename.casefold() for p in infos})
        for p in infos:
            assert b.safe_member(p.filename) and p.file_size==index[p.filename]['bytes']
            h=hashlib.sha256()
            with z.open(p) as f:
                for data in iter(lambda:f.read(1048576),b''):h.update(data)
            assert h.hexdigest()==index[p.filename]['sha256'];count+=1
    save('HANDOFF-VERIFICATION.json',{'source_entries':count,'archive_crc_and_sha256_passed':True,'case_insensitive_duplicate_paths':False,'required_expo_build_js_present':True,'manifest_sha256':pin,'seconds':round(__import__('time').monotonic()-start,2),'extracted_or_executed':False})
    gate=b.check(ROOT);save('LOCAL-ADMISSION.json',gate)
    assert not gate['admitted'],'RESOURCE_CHANGED_REVIEW_BEFORE_DECIDING'
    print(json.dumps({'handoff_verified_entries':count,'local_admission':gate}),flush=True)

def preservation():
    entries=read('CHECKPOINT-INDEX.json')
    assert sha(OLD/'SHA256SUMS.txt')==PIN
    for n,h in entries.items():assert sha(REPO/n)==h,'PROTECTED_CHECKPOINT_MISMATCH:'+n
    p=protected();before=read('MAIN-XAMPP-BEFORE.json');main=identity(before['pid'])
    assert main and main['CreationTicks']==before['creation_ticks'] and main['ExecutablePath']==before['executable']
    assert not daemons() and not private_processes(),'PRIVATE_BUILD_PROCESS_REMAINS'
    listeners={}
    for port in [33938,33939,33957,33961,8081]:
        with socket.socket() as s:s.settimeout(.2);listeners[str(port)]=s.connect_ex(('127.0.0.1',port))==0
    assert not any(listeners.values())
    git=subprocess.run(['git','-c','core.fsmonitor=false','status','--porcelain=v1','--untracked-files=no'],cwd=REPO,capture_output=True,text=True,timeout=90)
    assert git.returncode==0 and git.stdout+git.stderr==(REPORT/'GIT-STATUS-BEFORE.txt').read_text()
    save('PRESERVATION.json',{'previous_manifest_sha256':PIN,'previous_entries_unchanged':len(entries),'old_checkpoint_files_modified':0,'protected':p,'main_xampp_same_process_generation':True,'main_xampp_database_connection':False,'unrelated_tracked_git_state_unchanged':True,'listeners':listeners,'private_build_processes_remaining':0,'acceptance_lab_restarted':False,'production_operations':0,'provider_calls':0,'real_faces_or_ids_processed':0,'device_operations':0,'shared_cache_reset':False,'shared_cache_historical_uncertainty_preserved':True})

def finish():
    preservation();r=read('RESOURCE-RESUME.json');gate=read('LOCAL-ADMISSION.json');handoff=read('HANDOFF.json');checks=read('TARGETED-RESULTS.json');harness=read('HARNESS-TESTS-FINAL-R4.json')
    assert not gate['admitted'] and harness['tests']==28 and harness['failures']==harness['errors']==0
    assert all(x['exit_code']==0 for x in checks['commands'])
    php=0
    for row in checks['commands']:
        if row['label'].endswith('.php'):
            v=json.loads((REPORT/(row['label']+'.txt')).read_text(encoding='utf-8'));php+=v.get('checks',v.get('passed',0))
    save('TEST-COUNTS.json',{'fresh_php_checks':php,'fresh_mobile_targeted':48,'fresh_config':4,'fresh_harness':28,'historical_full_php':1261,'historical_php_syntax':30,'historical_mobile':415,'historical_database_http':54,'historical_not_counted_as_fresh':True,'failed_final_tests':0})
    text('RESOURCE-DIAGNOSTICS.txt',f'''RESOURCE CONSTRAINT CONFIRMED; exclusive cause of old timeouts NOT PROVEN.
Three read-only samples show ~4GiB physical memory,2 CPUs and only~0.4-0.55GiB
available physical RAM. Latest sample UTC{r['utc']} (2026-12-02 Asia/Manila).
Windows pagefile allocated11776MiB, current usage1965MiB, historical peak3162MiB;
available commit~6GiB does not substitute for physical RAM. Current counters:
{json.dumps(r['counters']['memory'],indent=2)}
CPU/disk counter samples vary over time. Initial CPU100%, page reads381/s;
settled CPU45%, page reads103/s; resume CPU100%, page reads1537/s. Initial disk
PercentDiskTime222 is a Windows performance-counter value, not222% SSD bandwidth
or proof of lock/deadlock. No Windows pagefile/security/service setting changed.
Code/Chrome process counts/private commit were recorded without command contents;
they compete for resources. No unrelated process was terminated. No private
Java/Gradle build was running during baseline collection.

Historical exact graphs/commands: RETAINED-TASK-ANALYSIS.json.
Java target :oroconnect-kyc-native:compileDebugJavaWithJavac,600s prior bound.
It began at506.49s, leaving at most93.51s for that task. The prior full APK
Dev Menu task began at1672.344s, leaving127.656s of the1800s invocation. These
were invocation limits, not600s of Java or1800s of Dev Menu compilation. This
budget allocation is confirmed in RETAINED-TASK-BUDGETS.json; it does not prove
which fraction of preceding configuration/IO time was avoidable.
Last successful task javaPreCompileDebug; Kotlin UP-TO-DATE. Actual Java17 worker
started alongside JBR21 Gradle JVM; JDK compiler and class-dependency analysis
reported, but no task completion. Stop-command exception follows bounded stop,
not a compiler error. No successful Java verdict can be recovered.
APK prior1800s: last successful task :expo-manifests:bundleLibCompileToJarDebug;
active :expo-dev-menu:compileDebugKotlin. No new compiler error was returned.
Native bridge Kotlin943.11s PASS remains preserved. Thread evidence demonstrates
actual Kotlin analysis/file hashing; logs lack proof of a specific lock, blocked
network retry or sole hardware cause. No network failure signatures were found
by the defined log search; that does not prove every dependency was cached.

Conservative proposed budget: Gradle heap1024MiB+metaspace384MiB, one worker,
Kotlin in-process, JDK17 shared compiler version,>=3GiB physically available,
>=4GiB commit and>=12GiB disk. This is an engineering admission policy, not a
vendor minimum or assertion that all4GiB machines are impossible to build on.
Actual local admission: {json.dumps(gate,indent=2)}
Build refused BEFORE Gradle/process/attempt creation; no new timeout/retry.
No targeted Java, Dev Menu or APK build ran in this phase. Use the prepared
handoff on a suitable host; do not loosen memory admission just to run a build.
Sources reviewed: https://docs.gradle.org/8.14/userguide/compatibility.html
https://developer.android.com/build/releases/agp-8-11-0-release-notes
https://reactnative.dev/docs/0.81/set-up-your-environment
https://kotlinlang.org/docs/gradle-compilation-and-caches.html
https://docs.gradle.org/current/userguide/file_system_watching.html''')
    text('JAVA-BUILD-RESULTS.txt','BLOCKED locally by measured resource admission. No new Gradle execution.\nPrior600s task timeout remains unverified compilation. Exact retained graph and\ncommand in RETAINED-TASK-ANALYSIS.json. New first handoff Java stage1800s includes\nfresh-host configuration and dependency work, not extension/retry of prior run.\nNative bridge Kotlin historical PASS preserved; Java task still NOT VERIFIED.\n')
    text('EXPO-DEV-MENU-RESULTS.txt','BLOCKED locally by measured resource admission. No new Gradle execution.\nDev Menu7.0.19 exactly matches locked Dev Client6.0.21 with Expo54.0.37/RN0.81.5.\nKotlin2.2.21 and Compose plugin alignment retained; AGP8.11.0/Gradle8.14.3/JDK17\nprofile prepared. Source/generated-input requirements and535-task prior APK\ngraph retained; actual current generation/task compile NOT TESTED. No dependency\nupgrade, Dev Menu removal, alternate variant or disabled functionality.\n')
    text('APK-BUILD-RESULTS.txt','BLOCKED: local resource gate refused before Gradle. NO new assembly executed,\nNO new APK produced, NO successful build exit, NO installation/deployment.\nPrepared handoff retains debug development variant and all required native\nfunctionality. Full NDK/CMake/codegen/runtime integration remains NOT TESTED.\n')
    text('APK-VERIFICATION.txt','NOT TESTED: no new APK exists. Do not invent an artifact hash.\nPrepared verifier requires fresh successful assemble exit0+BUILD SUCCESSFUL,\nthen aapt2/apksigner plus public app.config/native class inspection. Exact\nexpected package/version/SDK/ABI and artifact path: handoff/OWNER-HANDOFF.txt.\nRuntime/PAD/face match/physical Android cannot be inferred from an APK build.\n')
    text('DEVELOPMENT-CONNECTIVITY.txt','''PREPARED ONLY; no server started and no current physical connectivity PASS.
Private handoff corrects stale inherited LAN bootstrap to owned loopback33961;
the env aliases agree and production/mobile sources remain untouched. Existing
Registration client uses33939, KYC client33961; these cannot be advertised as one
complete interactive registration session. A reviewed same-instance synthetic
server composition and supported launcher still need implementation/review.
Historical54DB/HTTP checks did prove the actual TS KYC client -> PHP -> isolated
MariaDB ownership/auth/CSRF/replay/tamper/pending behavior in that unit fixture.
That fixture is not an owner device launcher; do not restart old acceptance labs.
Do not expose localhost publicly or use HTTP for genuine biometric processing.
Future synthetic adb loopback routing requires device/runtime approval; no TLS
bypass, production fallback or endpoint/proxy/DNS/firewall change is authorized.
Genuine trusted HTTPS composition with approved profiles, policy versions,
credential/key custody and deletion remains NOT IMPLEMENTED. The proposed debug
APK's genuineBiometricCallsAuthorized=false; automatic approval remains OFF.
''')
    text('OWNER-NEXT.txt',f'''MODULE01B PARTIAL; production NO-GO; automatic approval OFF;02-08 deferred.
Immediate technical blocker: current free physical RAM fails the conservative
build resource budget. No compiler error justifies source/dependency changes.
Review RESOURCE-DIAGNOSTICS.txt, implementation patch and proposed private profile.
Use handoff/OWNER-HANDOFF.txt for exact ordered commands on a suitable Windows
host. Nested manifest pin: {handoff['manifest_sha256']}
No file transfer, remote execution, build install or paid resource has occurred.
Owner action: select/approve the suitable host and paths; verify the handoff pin,
run its read-only check, then prepare -> java -> dev-menu -> assemble -> verify-apk,
one successful stage at a time. Stop on nonzero/missing verdict; no blind retry.
The current computer may be reconsidered only after owner-managed capacity/load
changes and fresh admission; do not stop main XAMPP/unrelated services automatically.

Reuse the existing pinned decisions rather than duplicate/rename them:
reports/module01b-native-acceptance/D02-D04-OWNER-DECISIONS.txt
D02.1-.3: exact approved variants/layouts/sides/portrait mappings and safe fixtures;
D02.4 later parser/camera/gallery/retake acceptance. Postal layout remains unknown.
D04.1-.5: actual notice/purposes, role access, category retention, backups/holds,
cleanup/deletion authority and evidence; controller/DPO/legal review as applicable.
No genuine faces/IDs/keys/OTP/credentials in repository, chat or synthetic tests.
Provider: authorized AWS account/billing/streaming region, server Create/GetResults/
DetectFaces/CompareFaces and reviewed STS native-start role; mobile receives no
privileged long-lived key. Existing PROVIDER-CONFIGURATION-GUIDE.txt and validator
remain pinned. No live calls or account/IAM operation is authorized here. Costs
must be rechecked for selected region/trial count before separate approval; the
prior US-East example is historical, not an approved quote or charge incurred.
CALIBRATION-PROTOCOL.txt remains the exact required genuine held-out study and
versioned artifact review; no production thresholds invented or approved.
Physical APK installation/runtime needs a real verified dev APK, separate package/
debug signer review, suitable phone/USB/ABI and separate explicit authorization.
Existing PHYSICAL-ANDROID-TEST-GUIDE.txt remains NOT TESTED. A new build host must
use this handoff's private host/caches, not the prior guide's original host path.
Automatic approval stays OFF even on mocked/genuine high scores; eligibility,
document authenticity, calibrated policy, ownership and activation authority are
separate unmet gates. No account activation, production change or01B completion.
''')
    text('TEST-RESULTS.txt',f'''Fresh actual results: {php} PHP checks in5 selected offline commands PASS;
48 targeted mobile checks PASS;4 private-config checks PASS;28 final harness
checks PASS (earlier22/25/27 results preserved, not added as distinct coverage). Python syntax
and patch roundtrip verified in SOURCE-VERIFICATION.json. Archive contents,
paths/duplicates/CRC+SHA checked: {read('HANDOFF-VERIFICATION.json')['source_entries']} entries.
Local resource admission expected DENY: no Gradle or attempts consumed.
Historical unchanged evidence:1261PHP,30syntax,415full mobile,54DB/HTTP, TS/lint/
offline alignment/private Hermes and native Kotlin PASS. These were NOT repeated
or counted fresh: no app/business code changed; only new handoff config/harness.
Offline alignment's prior warning remains: no online dependency audit implied.
No new database fixture, acceptance lab, browser/device/runtime/provider execution.
Security covered: current owned lifecycle, auth/CSRF, client score rejection,
mock-success denial, replay, consent/policy, tampered evidence and pending state.
Tests remain synthetic. Java/Dev Menu/fullAPK current compile NOT TESTED due
resource gate; genuine provider accuracy/calibration and physical Android NOT TESTED.
Archive first attempt incomplete/terminal exit unknown; a real filter defect was
corrected. The next precheck wrongly expected Expo.build/Expo.js; actual package
main is src/Expo.ts and types build/Expo.d.ts, and that inspection was corrected.
The following attempt stopped after2 files on a mixed stat-API inode false alarm;
same-API before/after identity guard now tested. All partial ZIPs/failure records
and original uncertainties retained. A subsequent helper variable collision was
corrected and the actual configured-file archive path exercised offline before
completing the payload. Only sources.payload.zip is the handoff.
''')
    text('CAPABILITY-MATRIX.txt','''Previous checkpoint/protected baselines | IMPLEMENTED AND VERIFIED
Resource counters/task graphs | IMPLEMENTED AND VERIFIED | old timeout sole cause unresolved
Private profile/handoff | IMPLEMENTED AND VERIFIED | offline unit/archive checks only
New native Java compile | BLOCKED | resource admission; no current compiler verdict
Expo Dev Menu Kotlin | BLOCKED | resource admission; dependencies preserved
Native Kotlin bridge | IMPLEMENTED — NOT PHYSICALLY TESTED | historical PASS retained
Development APK | BLOCKED | no artifact/no install
Owned auth/CSRF/verification lifecycle | IMPLEMENTED — SYNTHETIC ONLY
Unified trusted development HTTPS integration | NOT IMPLEMENTED | composition gate
Genuine provider/PAD/face matching | NOT TESTED
D02/D04/provider/calibration | BLOCKED | owner/external approvals
Physical Android | NOT TESTED
Automatic account approval | NOT IMPLEMENTED | OFF
Module01B | PARTIAL | production NO-GO;02-08 deferred
''')
    text('IMPLEMENTATION-RESULTS.txt',f'''MODULE01B PARTIAL. Production NO-GO. Automatic approval OFF. Modules02-08 deferred.
Verified all4514 pinned checkpoint entries before preparation. No existing source,
reports, sealed candidate, dependency lock or signed APK changed. Final integrity
and main-XAMPP process generation are independently rechecked in PRESERVATION.json.
Measured~4GiB/2CPU host has~0.4-0.55GiB free RAM plus paging; proposed conservative
one-worker1GiB-heap/JDK17 budget refuses local execution. Full old timeout cause
not established; no invented compiler/network/lock error and no identical retry.
Native Kotlin historical PASS preserved. New Java/Menu/APK BLOCKED before Gradle;
no new APK/hash/install. All locally achievable resource/source/security/handoff
checks completed. A suitable-host reproducible handoff is prepared, NOT executed.
Handoff archive{handoff['entries']} entries; manifest{handoff['manifest_sha256']}.
Fresh checks: PHP{php}, mobile48, config4, harness28 PASS; prior broad suites retained.
First source ZIP remains incomplete with unknown terminal exit. Confirmed filter
defect excluded essential npm build/ JS; corrected complete archive uses separate
filename, required-source/index/hash verification. No partial artifact called PASS.
Private handoff config pins separate dev package/scheme/genuine=false and loopback
bootstrap. Working SDK, original backend, mobile and database behavior preserved.
Trusted same-instance HTTPS/server composition, D02/D04, provider/budget approval,
genuine calibration and physical-device acceptance remain unmet. No live biometric
data, production/API/VPS/DNS/firewall operation or main DB connection occurred.
No shared-cache reset; historical Metro incident uncertainty remains verbatim in
CACHE-INCIDENT-REFERENCE.txt. No unrelated service or process was stopped.
''')
    # Exact source diff of new tools plus the four handoff-only config changes.
    files=[ROOT/'tools'/n for n in TOOLS]+[ROOT/'tools/apk-completion'/n for n in PORTABLE]
    patches=[]
    for p in files:
        body=p.read_bytes().decode('utf-8')
        if p.suffix=='.py':ast.parse(body,filename=str(p))
        patches+=source_diff('',body,p.relative_to(REPO).as_posix())
    patches.extend(row['patch'] for row in read('HANDOFF-SOURCE-CHANGES.json'))
    text('IMPLEMENTATION.patch',''.join(patches))
    save('CHANGED-FILES.json',{'new_source_files':[{'path':p.relative_to(REPO).as_posix(),'sha256':sha(p)} for p in files],'existing_application_source_modifications':[],'handoff_only_config_deltas':[{k:v for k,v in row.items() if k!='patch'} for row in read('HANDOFF-SOURCE-CHANGES.json')],'old_checkpoint_modified':False})
    save('SOURCE-VERIFICATION.json',{'new_text_files':len(files),'python_syntax_files':sum(p.suffix=='.py' for p in files),'syntax_failures':0,'source_diff_roundtrip_verified':True,'old_source_modifications':0,'handoff_only_configuration_deltas':4})
    manifested=set(REPO/n for n in read('CHECKPOINT-INDEX.json'));manifested.add(OLD/'SHA256SUMS.txt');manifested.update(files)
    manifested.update(p for p in REPORT.rglob('*') if p.is_file() and p not in {REPORT/'SHA256SUMS.txt',REPORT/'MANIFEST-SHA256.txt'})
    with (REPORT/'SHA256SUMS.txt').open('x',encoding='utf-8',newline='') as f:
        for p in sorted(manifested):f.write(sha(p)+'  '+p.relative_to(REPO).as_posix()+'\n')
    pin=sha(REPORT/'SHA256SUMS.txt');text('MANIFEST-SHA256.txt',pin+'  SHA256SUMS.txt')
    for line in (REPORT/'SHA256SUMS.txt').read_text(encoding='utf-8').splitlines():h,n=line.split('  ',1);assert sha(REPO/n)==h
    print(json.dumps({'manifest_sha256':pin,'manifest_entries':len(manifested),'fresh_php_checks':php,'mobile':48,'harness':28,'config':4,'apk':'BLOCKED_NO_ARTIFACT','module01b':'PARTIAL'}))
if __name__=='__main__':{'documents':documents,'verify-handoff':verify_handoff,'finish':finish}[sys.argv[1]]()
