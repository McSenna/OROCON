"""Wait for the bounded native verdict, then serialize final JS verification."""
import json,subprocess,sys,time
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1];REPORT=ROOT/'reports/module01b-build-recovery'
if (REPORT/'HANDOFF-MOBILE-FULL.txt').exists():raise RuntimeError('HANDOFF_CHECK_LOG_ALREADY_EXISTS_NO_OVERWRITE')
deadline=time.monotonic()+600;result_file=REPORT/'NATIVE-COMPILE-SERIAL-R3.json'
while not result_file.exists() and time.monotonic()<deadline:time.sleep(5)
if not result_file.exists():raise RuntimeError('NATIVE_OUTCOME_UNCONFIRMED_NO_SYNC')
r=json.loads(result_file.read_text())
if not r.get('owned_launcher_exit_confirmed') or r.get('timed_out') and r.get('timeout_graceful_stop_exit_code')!=0:raise RuntimeError('NATIVE_CLOSURE_UNCONFIRMED_NO_SYNC')
for command in [[sys.executable,str(ROOT/'tools/SyncKycPrivateSource.py')],[sys.executable,str(ROOT/'tools/RunRecoveryMobile.py'),'--handoff']]:
    p=subprocess.run(command,cwd=ROOT)
    if p.returncode:raise SystemExit(p.returncode)
