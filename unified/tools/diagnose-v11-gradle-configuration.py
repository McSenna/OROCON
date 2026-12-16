"""Run configuration only with a stack trace after the captured screens evaluation stop."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1]
E=B/'docs/verification/android-runtime-crash-20261209'
prior=json.loads((E/'EXACT-V11-X86-LOW-MEMORY-COMPILE-RESULT.json').read_bytes())
assert prior['exit_code']==1 and not prior['application_started']
log=(E/'EXACT-V11-X86-LOW-MEMORY-COMPILE.log').read_text(encoding='utf-8',errors='replace')
assert "evaluating project ':react-native-screens'" in log
original=B/'tools/continue-v11-x86-low-memory.py'
source=original.read_text(encoding='utf-8')
source=source.replace('EXACT-V11-X86-LOW-MEMORY','EXACT-V11-X86-CONFIGURATION-TRACE')
source=source.replace('EXACT_V11_X86_LOW_MEMORY','EXACT_V11_X86_CONFIGURATION_TRACE')
assert source.count("':app:assembleRuntimeDiagnostic'")==1
source=source.replace("':app:assembleRuntimeDiagnostic'","':app:tasks','--stacktrace'")
source=source.replace("'LOCAL_EXACT_JS_X86_COMPILE_PASS_RUNTIME_PENDING'if code==0 and apk.exists()else'LOCAL_EXACT_JS_X86_COMPILE_STOP_PRESERVE'",
 "'LOCAL_NATIVE_CONFIGURATION_PASS_NOT_COMPILED'if code==0 else'LOCAL_NATIVE_CONFIGURATION_STOP_PRESERVE'")
source=source.replace("raise SystemExit(0 if code==0 and apk.exists()else 1)","raise SystemExit(0 if code==0 else 1)")
source=source.replace("'application_started':False,","'application_started':False,'configuration_only':True,")
target=B/'tools/run-v11-gradle-configuration-trace.py'
assert not target.exists(),'PRESERVE_PREPARED_TRACE_TOOL'
target.write_text(source,encoding='utf-8')
print(json.dumps({'status':'CONFIGURATION_ONLY_TRACE_PREPARED','sha256':hashlib.sha256(target.read_bytes()).hexdigest(),
 'apk_build':False,'eas_builds':0,'production_changed':False}))
