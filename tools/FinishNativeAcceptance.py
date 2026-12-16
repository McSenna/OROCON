"""Wait for the owned bounded native attempt, then serialize remaining checks."""
import json,subprocess,sys,time
from NativeAcceptanceBuild import ROOT,REPORT,daemons,private_processes
def main():
    assert not (REPORT/'FINAL-CHECK-SEQUENCE.json').exists(),'SEQUENCE_ALREADY_RECORDED'
    end=time.monotonic()+2100;file=REPORT/'APP-DEBUG-R2.json'
    while not file.exists() and time.monotonic()<end:time.sleep(5)
    if not file.exists():raise RuntimeError('NATIVE_OUTCOME_UNAVAILABLE_NO_CHECKS_STARTED')
    native=json.loads(file.read_text());assert native['owned_launcher_exit_confirmed']
    assert not native['timed_out'] or native['private_stop_exit_code']==0,'NATIVE_STOP_UNCONFIRMED'
    end=time.monotonic()+90
    while daemons() and time.monotonic()<end:time.sleep(2)
    assert not daemons(),'PRIVATE_GRADLE_NOT_CLOSED'
    before=private_processes()
    (REPORT/'POST-NATIVE-PROCESS-AUDIT.json').write_text(json.dumps({'private_processes':before,'scope':'Java/Node/Ninja/CMake/clang command lines referencing this workbench; no contents disclosed'},indent=2))
    assert not before,'PRIVATE_CHILD_PROCESSES_REMAIN_NO_REGRESSIONS'
    actions=[]
    if native['exit_code']==0 and not native['timed_out']:
        actions.append(('APK-VERIFY',[sys.executable,str(ROOT/'tools/VerifyKycDevelopmentApk.py')]))
    actions.extend([('MOBILE',[sys.executable,str(ROOT/'tools/NativeAcceptanceChecks.py'),'mobile']),('DATABASE-HTTP',[sys.executable,str(ROOT/'tools/NativeAcceptanceChecks.py'),'database'])])
    results=[]
    for label,command in actions:
        print('START',label,flush=True)
        # Each underlying action owns its process bounds/cleanup. Never kill a
        # database owner wrapper using an outer arbitrary subprocess timeout.
        r=subprocess.run(command,cwd=ROOT);results.append({'action':label,'command':command,'exit_code':r.returncode})
        (REPORT/'FINAL-CHECK-SEQUENCE.json').write_text(json.dumps({'native_exit_code':native['exit_code'],'native_timed_out':native['timed_out'],'actions':results},indent=2))
        if r.returncode:return r.returncode
    return 0
if __name__=='__main__':raise SystemExit(main())
