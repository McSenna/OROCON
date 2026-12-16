"""Reduce diagnostic compiler cost; never change the release candidate's flags."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1];D=B.parents[2]/'.build-exact-v11-x86'
E=B/'docs/verification/android-runtime-crash-20261209'
prior=json.loads((E/'EXACT-V11-X86-SERIAL-NATIVE-COMPILE-RESULT.json').read_bytes())
assert prior['exit_code']==1 and not prior['application_started']
log=(E/'EXACT-V11-X86-SERIAL-NATIVE-COMPILE.log').read_text(encoding='utf-8',errors='replace')
assert 'LLVM ERROR: out of memory' in log
pool=D/'serialized-native-compilation.gradle'
text=pool.read_text(encoding='utf-8')
assert 'CMAKE_JOB_POOL_COMPILE=oroconnect_compile' in text
text=text.replace('"-DCMAKE_JOB_POOL_LINK=oroconnect_compile"','''"-DCMAKE_JOB_POOL_LINK=oroconnect_compile",
        "-DCMAKE_CXX_FLAGS_RELWITHDEBINFO=-O0 -g0 -DNDEBUG",
        "-DCMAKE_C_FLAGS_RELWITHDEBINFO=-O0 -g0 -DNDEBUG"''')
init=D/'low-optimization-native-diagnostic.gradle';assert not init.exists()
init.write_text(text,encoding='utf-8')
source=(B/'tools/run-v11-serial-native-diagnostic.py').read_text(encoding='utf-8')
source=source.replace('EXACT-V11-X86-SERIAL-NATIVE','EXACT-V11-X86-LOW-OPTIMIZATION')
source=source.replace('EXACT_V11_X86_SERIAL_NATIVE','EXACT_V11_X86_LOW_OPTIMIZATION')
source=source.replace('../serialized-native-compilation.gradle','../low-optimization-native-diagnostic.gradle')
source=source.replace("'application_started':False,", "'application_started':False,'native_optimization':'O0_g0_DIAGNOSTIC_ONLY_NOT_RELEASE_ACCEPTANCE',")
target=B/'tools/run-v11-low-optimization-diagnostic.py';assert not target.exists()
target.write_text(source,encoding='utf-8')
print('LOCAL_O0_NO_DEBUG_INFO_DIAGNOSTIC_PREPARED_NOT_A_RELEASE_CANDIDATE')
