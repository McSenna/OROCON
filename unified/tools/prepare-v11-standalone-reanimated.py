"""Remove Gradle's concurrent JVM cost from the captured failing C++ stage."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1];D=B.parents[2]/'.build-exact-v11-x86'
E=B/'docs/verification/android-runtime-crash-20261209'
prior=json.loads((E/'EXACT-V11-X86-LONG-PATH-NINJA-COMPILE-RESULT.json').read_bytes())
assert prior['exit_code']==1 and prior['application_started'] is False
assert 'LLVM ERROR: out of memory' in (E/'EXACT-V11-X86-LONG-PATH-NINJA-COMPILE.log').read_text(errors='replace')
native=B.parents[2]/'.native-diagnostic-cxx/83a8204/RelWithDebInfo/48141i2e/x86_64'
cache=(native/'CMakeCache.txt').read_text()
assert 'CMAKE_CXX_FLAGS_RELWITHDEBINFO:STRING=-O0 -g0 -DNDEBUG' in cache
assert 'ninja-1.12.1/ninja.exe' in cache
source=(B/'tools/run-v11-long-path-ninja.py').read_text()
source=source.replace('LONG-PATH-NINJA','STANDALONE-REANIMATED').replace('LONG_PATH_NINJA','STANDALONE_REANIMATED')
begin=source.index('command=');end=source.index('\nlog=',begin)
source=source[:begin]+"native=Path("+repr(str(native))+ ")\ncommand=[str(DEST/'tooling/ninja-1.12.1/ninja.exe'),'-C',str(native),'-j','1','reanimated']"+source[end:]
source=source.replace('memory.available>=256*1024**2','memory.available>=512*1024**2')
source=source.replace("apk=DEST/'android/app/build/outputs/apk/runtimeDiagnostic/app-runtimeDiagnostic.apk'", "library=DEST/'node_modules/react-native-reanimated/android/build/intermediates/cxx/RelWithDebInfo/48141i2e/obj/x86_64/libreanimated.so'")
source=source.replace('code==0 and apk.exists()', 'code==0 and library.exists()')
source=source.replace("'LOCAL_EXACT_JS_X86_COMPILE_PASS_RUNTIME_PENDING'", "'LOCAL_REANIMATED_NATIVE_STAGE_PASS_NO_APK_OR_RUNTIME_ACCEPTANCE'")
source=source.replace("if apk.exists():report.update(apk_sha256=hashlib.sha256(apk.read_bytes()).hexdigest(),apk_bytes=apk.stat().st_size)",
 "report['stage']='STANDALONE_REANIMATED_NO_GRADLE_JVM'\nif code==0 and library.exists():\n raw=library.read_bytes();assert raw[:4]==b'\\x7fELF' and int.from_bytes(raw[18:20],'little')==62\n report.update(native_library_sha256=hashlib.sha256(raw).hexdigest(),native_library_bytes=len(raw))")
target=B/'tools/run-v11-standalone-reanimated.py';assert not target.exists();target.write_text(source,encoding='utf-8')
print('STANDALONE_EXACT_SOURCE_NATIVE_STAGE_PREPARED_NO_NEW_DEPENDENCIES_OR_APPLICATION_LAUNCH')
