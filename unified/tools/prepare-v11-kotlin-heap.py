"""Increase only the diagnosed Kotlin heap within the unchanged process-group cap."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1];E=B/'docs/verification/android-runtime-crash-20261209'
prior=json.loads((E/'EXACT-V11-X86-PREBUILT-NATIVE-SCOPED-ASSEMBLY-COMPILE-RESULT.json').read_bytes())
assert prior['exit_code']==1 and not prior['application_started']
log=(E/'EXACT-V11-X86-PREBUILT-NATIVE-SCOPED-ASSEMBLY-COMPILE.log').read_text(errors='replace')
assert ':react-native-gesture-handler:compileReleaseKotlin FAILED' in log and 'java.lang.OutOfMemoryError: Java heap space' in log
source=(B/'tools/run-v11-scoped-native-assembly.py').read_text()
source=source.replace('PREBUILT-NATIVE-SCOPED-ASSEMBLY','KOTLIN-HEAP-ASSEMBLY').replace('PREBUILT_NATIVE_SCOPED_ASSEMBLY','KOTLIN_HEAP_ASSEMBLY')
source=source.replace('-Xmx384m','-Xmx640m')
source=source.replace('memory.available>=256*1024**2','memory.available>=512*1024**2')
source=source.replace("'physical_crash_cause':'UNCONFIRMED'", "'physical_crash_cause':'UNCONFIRMED','java_heap_max_mib':640")
target=B/'tools/run-v11-kotlin-heap-assembly.py';assert not target.exists();target.write_text(source,encoding='utf-8')
print('DIAGNOSED_KOTLIN_HEAP_CORRECTION_PREPARED_PROCESS_GROUP_CAP_UNCHANGED')
