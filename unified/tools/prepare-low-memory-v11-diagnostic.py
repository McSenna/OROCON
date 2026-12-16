"""Prepare one diagnostic-only continuation after the documented JVM native OOM."""
from pathlib import Path
import hashlib, json

B = Path(__file__).resolve().parents[1]
D = B.parents[2] / '.build-exact-v11-x86'
E = B / 'docs/verification/android-runtime-crash-20261209'
old = json.loads((E / 'EXACT-V11-X86-CACHED-AUTOLINK-COMPILE-RESULT.json').read_bytes())
assert old['exit_code'] == 1 and not old['application_started'] and old['eas_builds'] == 0
fatal = D / 'android/hs_err_pid3572.log'
assert 'Native memory allocation (malloc) failed' in fatal.read_text(encoding='utf-8', errors='replace')
source = (B / 'tools/continue-v11-x86-cached-autolink.py').read_text(encoding='utf-8')
tail = source[source.index('env=dict(os.environ)'):]
tail = tail.replace('EXACT-V11-X86-CACHED-AUTOLINK', 'EXACT-V11-X86-LOW-MEMORY')
tail = tail.replace('EXACT_V11_X86_CACHED_AUTOLINK', 'EXACT_V11_X86_LOW_MEMORY')
old_command = "'-PreactNativeArchitectures=x86_64','-Dorg.gradle.jvmargs=-Xmx384m -XX:MaxMetaspaceSize=256m'"
new_command = "'-PreactNativeArchitectures=x86_64','-Pkotlin.compiler.execution.strategy=in-process','-Pkotlin.daemon.useFallbackStrategy=false','-Dorg.gradle.jvmargs=-Xmx384m -XX:MaxMetaspaceSize=256m -XX:+UseSerialGC -XX:TieredStopAtLevel=1 -XX:ReservedCodeCacheSize=64m -XX:ActiveProcessorCount=1'"
assert tail.count(old_command) == 1
tail = tail.replace(old_command, new_command)
admission = """
# Build settings only: no change to native app dependencies, exact JS, package or signer.
memory=Memory();memory.length=ctypes.sizeof(memory);assert k.GlobalMemoryStatusEx(ctypes.byref(memory))
assert memory.available>=256*1024**2 and memory.page_available>=1024*1024**2,'LOCAL_MEMORY_ADMISSION_REQUIRED_NO_COMPILE'
"""
tail = tail.replace('job=k.CreateJobObjectW(None,None);', admission + '\njob=k.CreateJobObjectW(None,None);')
head = '''"""Owned x86 diagnostic, in-process Kotlin, no C2 JIT; not a release build.
Kotlin configuration reference: https://kotlinlang.org/docs/compiler-execution-strategy.html
"""
from pathlib import Path
import ctypes,hashlib,json,os,subprocess,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[1];DEST=B.parents[2]/'.build-exact-v11-x86'
E=B/'docs/verification/android-runtime-crash-20261209'
assert not (E/'EXACT-V11-X86-LOW-MEMORY-COMPILE-RESULT.json').exists(),'PRESERVE_EXISTING_DIAGNOSTIC'
source=json.loads((DEST/'DIAGNOSTIC-SOURCE.json').read_bytes())
admitted=json.loads((DEST/'CACHED-AUTOLINK-CONTINUATION.json').read_bytes())
assert hashlib.sha256((DEST/'android/settings.gradle').read_bytes()).hexdigest()==admitted['settings_sha256']
assert hashlib.sha256((DEST/'direct_node-react-native-config.json').read_bytes()).hexdigest()==admitted['actual_autolinking_sha256']
assert hashlib.sha256((DEST/'android/app/build.gradle').read_bytes()).hexdigest()==source['diagnostic_gradle_sha256']
bundle=(DEST/'android/app/src/runtimeDiagnostic/assets/index.android.bundle').read_bytes()
assert hashlib.sha256(bundle).hexdigest()==source['published_bundle_sha256']
'''
target = B / 'tools/continue-v11-x86-low-memory.py'
assert not target.exists(), 'PRESERVE_PREPARED_TOOL'
target.write_text(head + tail, encoding='utf-8')
report = {'status': 'DIAGNOSTIC_BUILD_HOST_NATIVE_MEMORY_FAILURE_CONFIRMED',
    'failed_operation': 'Gradle JVM compilation; Android application never started',
    'fatal_log_sha256': hashlib.sha256(fatal.read_bytes()).hexdigest(),
    'fatal_reason': 'Native memory allocation malloc failed',
    'physical_android_crash_cause': 'UNCONFIRMED',
    'continuation': str(target.relative_to(B)),
    'changes': ['In-process Kotlin', 'Serial GC', 'C1-only JIT and bounded code cache', 'One active processor'],
    'job_memory_limit_unchanged_bytes': 1280*1024**2,
    'original_source_or_signer_changed': False, 'eas_builds': 0, 'production_changed': False}
(E / 'NATIVE-COMPILE-MEMORY-ASSESSMENT.json').write_text(json.dumps(report, indent=2) + '\n', encoding='utf-8')
print(json.dumps(report))
