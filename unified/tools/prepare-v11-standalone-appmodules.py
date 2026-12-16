"""Compile app/codegen C++ separately so Gradle is not resident concurrently."""
from pathlib import Path
import json
B=Path(__file__).resolve().parents[1];W=B.parents[2];E=B/'docs/verification/android-runtime-crash-20261209'
prior=json.loads((E/'EXACT-V11-X86-STANDALONE-REANIMATED-ADMITTED-COMPILE-RESULT.json').read_bytes())
assert prior['exit_code']==0 and not prior['application_started']
old=W/'.native-diagnostic-cxx/83a8204/RelWithDebInfo/48141i2e/x86_64'
native=W/'.native-diagnostic-cxx/1bd7a7/RelWithDebInfo/5b2lb4q2/x86_64'
cache=(native/'CMakeCache.txt').read_text();assert 'ninja-1.12.1/ninja.exe' in cache
source=(B/'tools/run-v11-admitted-native-stage.py').read_text()
needle='native=Path('+repr(str(old))+')';assert source.count(needle)==1
source=source.replace(needle,'native=Path('+repr(str(native))+')')
source=source.replace("'-j','1','reanimated'","'-j','1','appmodules'")
source=source.replace('STANDALONE-REANIMATED-ADMITTED','STANDALONE-APPMODULES').replace('STANDALONE_REANIMATED_ADMITTED','STANDALONE_APPMODULES')
source=source.replace("DEST/'node_modules/react-native-reanimated/android/build/intermediates/cxx/RelWithDebInfo/48141i2e/obj/x86_64/libreanimated.so'",
 "DEST/'android/app/build/intermediates/cxx/RelWithDebInfo/5b2lb4q2/obj/x86_64/libappmodules.so'")
source=source.replace('LOCAL_REANIMATED_NATIVE_STAGE_PASS','LOCAL_APPMODULES_NATIVE_STAGE_PASS')
target=B/'tools/run-v11-standalone-appmodules.py';assert not target.exists();target.write_text(source,encoding='utf-8')
print('EXACT_SOURCE_APP_NATIVE_STAGE_PREPARED_NO_RELEASE_OR_APPLICATION_LAUNCH')
