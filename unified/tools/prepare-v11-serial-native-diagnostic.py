"""Constrain Ninja itself after confirmed overlapping Clang allocation failures."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1];D=B.parents[2]/'.build-exact-v11-x86'
E=B/'docs/verification/android-runtime-crash-20261209'
previous=json.loads((E/'EXACT-V11-X86-ONLINE-DIAGNOSTIC-COMPILE-RESULT.json').read_bytes())
assert previous['exit_code']==1 and not previous['application_started']
log=(E/'EXACT-V11-X86-ONLINE-DIAGNOSTIC-COMPILE.log').read_text(encoding='utf-8',errors='replace')
assert 'LLVM ERROR: out of memory' in log and 'Insufficient system resources' in log
init=D/'serialized-native-compilation.gradle';assert not init.exists()
init.write_text('''// Diagnostic build resource control, not an application dependency change.
// https://cmake.org/cmake/help/latest/prop_gbl/JOB_POOLS.html
gradle.beforeProject { p ->
  ["com.android.library", "com.android.application"].each { pluginName ->
    p.plugins.withId(pluginName) {
      p.android.defaultConfig.externalNativeBuild.cmake.arguments.addAll([
        "-DCMAKE_JOB_POOLS=oroconnect_compile=1",
        "-DCMAKE_JOB_POOL_COMPILE=oroconnect_compile",
        "-DCMAKE_JOB_POOL_LINK=oroconnect_compile"
      ])
    }
  }
}
''',encoding='utf-8')
source=(B/'tools/run-v11-online-diagnostic.py').read_text(encoding='utf-8')
source=source.replace('EXACT-V11-X86-ONLINE-DIAGNOSTIC','EXACT-V11-X86-SERIAL-NATIVE')
source=source.replace('EXACT_V11_X86_ONLINE_DIAGNOSTIC','EXACT_V11_X86_SERIAL_NATIVE')
source=source.replace("':app:assembleRuntimeDiagnostic',","':app:assembleRuntimeDiagnostic','-I','../serialized-native-compilation.gradle',")
source=source.replace("NODE_OPTIONS='--max-old-space-size=256')", "NODE_OPTIONS='--max-old-space-size=256',CMAKE_BUILD_PARALLEL_LEVEL='1')")
target=B/'tools/run-v11-serial-native-diagnostic.py';assert not target.exists()
target.write_text(source,encoding='utf-8')
print('NINJA_SERIAL_NATIVE_DIAGNOSTIC_PREPARED_MEMORY_CAP_UNCHANGED_NO_EAS')
