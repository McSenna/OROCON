"""One bounded incremental continuation after completed core Kotlin outputs.
Waits for all final mobile jobs, keeping Java and Metro/type checking serialized.
"""
import hashlib,json,time
from PrivateKycBuild import HOST,REPORT,verify,run
deadline=time.monotonic()+1800;result_file=REPORT/'HANDOFF-MOBILE-RESULTS.json'
while time.monotonic()<deadline:
    if result_file.exists():
        checks=json.loads(result_file.read_text())
        if len(checks)==5:break
    time.sleep(5)
else:raise RuntimeError('MOBILE_CHECKS_INCOMPLETE_NO_NATIVE_START')
for check in checks:
    if check['exit_code']==0 and not check['timed_out']:continue
    if check['name']!='HANDOFF-MOBILE-LINT':raise RuntimeError('MOBILE_CHECKS_FAILED_NO_NATIVE_START')
    recovery=json.loads((REPORT/'HANDOFF-LINT-SERIAL.json').read_text())
    if recovery['exit_code']!=0 or recovery['timed_out']:raise RuntimeError('LINT_RECOVERY_FAILED_NO_NATIVE_START')
    for name,pin in recovery['source_sha256'].items():
        if hashlib.sha256((HOST/name).read_bytes()).hexdigest()!=pin:raise RuntimeError('LINT_SOURCE_CHANGED_NO_NATIVE_START')
previous=json.loads((REPORT/'NATIVE-COMPILE-SERIAL-R3.json').read_text())
if not previous['owned_launcher_exit_confirmed'] or previous['timed_out'] and previous['timeout_graceful_stop_exit_code']!=0:raise RuntimeError('PRIOR_NATIVE_CLOSURE_UNCONFIRMED')
(REPORT/'DEPENDENCY-CACHED-CONTINUATION-ISOLATION.json').write_text(json.dumps(verify(),indent=2)+'\n')
raise SystemExit(run('NATIVE-COMPILE-CACHED-R4',['cmd.exe','/c','gradlew.bat',':oroconnect-kyc-native:compileDebugKotlin','--no-daemon','--no-scan','--max-workers=1','--stacktrace'],HOST/'android'))
