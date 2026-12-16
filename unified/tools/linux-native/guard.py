"""In-cgroup native SQL/HTTP guardian; no heartbeat files or model execution."""
from pathlib import Path
import importlib.util,json,os,re,signal,subprocess,sys,time
spec=importlib.util.spec_from_file_location('oro_common',Path(__file__).with_name('common.py'))
c=importlib.util.module_from_spec(spec);spec.loader.exec_module(c)

STARTUP_PHASE='ENTRY'
SAFE_CODES=frozenset({
    'ISOLATED_LINUX_REQUIRED','EXACT_ARGUMENTS_REQUIRED','PLATFORM_METADATA_BOUND',
    'SOURCE_LOCATION_PIN_REQUIRED','SOURCE_MANIFEST_PIN_REQUIRED','SOURCE_FORMAT_STOP',
    'SOURCE_PATH_STOP','SOURCE_CUSTODY_STOP','PRIVATE_DYNAMIC_NAMESPACE_REQUIRED',
    'OWN_CGROUP_REQUIRED','OWN_INVOCATION_REQUIRED','PRIVATE_RUNTIME_CUSTODY_REQUIRED',
    'PRODUCTION_PATH_NOT_ISOLATED','CPU_CAP_STOP','MEMORY_CAP_STOP','RESOURCE_RESERVE_STOP',
    'OWNED_UNIT_STOP_REQUESTED','NATIVE_JOB_DEADLINE','HOST_SWAP_INCREASED',
    'SUSTAINED_HOST_PRESSURE','NATIVE_DRIVER_FAILED','CPU_COUNTER_STOP',
    'CHILD_CUSTODY_STOP','GRACEFUL_CLOSURE_UNCONFIRMED',
})
SAFE_PHASES=frozenset({'ENTRY','ARGUMENTS','PLAN_AND_LAB','SOURCE_INTEGRITY',
    'PLATFORM_INPUT','NAMESPACE_AND_CUSTODY','RESOURCE_ADMISSION',
    'SIGNAL_HANDLERS','DRIVER_START','DRIVER_IDENTITY','WORKER_SUPERVISION'})


def safe_reason(error):
    # Literal codes only: secrets can match an uppercase-text pattern too.
    # Unknown exception messages and tracebacks are never serialized.
    if type(error)is RuntimeError and len(error.args)==1 and type(error.args[0])is str and error.args[0]in SAFE_CODES:
        return error.args[0]
    return 'UNRECOGNIZED_FAILURE_REDACTED'


def stop_record(error):
    identity=os.environ.get('INVOCATION_ID','')
    kind=type(error).__name__
    return {'error_class':kind if kind in {'RuntimeError','ValueError','TypeError',
        'KeyError','OSError','PermissionError','FileNotFoundError','JSONDecodeError'}else'OtherError',
        'safe_reason':safe_reason(error),
        'phase':STARTUP_PHASE if STARTUP_PHASE in SAFE_PHASES else'UNKNOWN_PHASE',
        'unit_invocation_id':identity if re.fullmatch('[a-f0-9]{32}',identity)else None,
        'automatic_retry':False,'models_executed':0}


def main():
    global STARTUP_PHASE
    STARTUP_PHASE='ENTRY'
    if sys.platform!='linux' or not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):
        raise RuntimeError('ISOLATED_LINUX_REQUIRED')
    STARTUP_PHASE='ARGUMENTS'
    if len(sys.argv)!=5 or sys.argv[1]!='--lab-id'or sys.argv[3]!='--source-pin':raise RuntimeError('EXACT_ARGUMENTS_REQUIRED')
    STARTUP_PHASE='PLAN_AND_LAB'
    plan=c.load('plan');lab=Path(plan.runtime(sys.argv[2]))
    STARTUP_PHASE='SOURCE_INTEGRITY'
    c.source_verified(sys.argv[4])
    STARTUP_PHASE='PLATFORM_INPUT'
    raw=sys.stdin.buffer.read(16385)
    if len(raw)>16384:raise RuntimeError('PLATFORM_METADATA_BOUND')
    meta=json.loads(raw)
    STARTUP_PHASE='NAMESPACE_AND_CUSTODY'
    c.guarded_own_namespace(meta,lab)
    STARTUP_PHASE='RESOURCE_ADMISSION'
    first=c.resources(True);last=first;started=time.monotonic();due=started;pressure=0;peak=first['memory_peak']
    stopped=False;released=False
    def stop(*_):
        nonlocal stopped
        stopped=True
    STARTUP_PHASE='SIGNAL_HANDLERS'
    signal.signal(signal.SIGTERM,stop);signal.signal(signal.SIGINT,stop)
    def release(*_):
        nonlocal released
        released=True
    signal.signal(signal.SIGUSR1,release)
    STARTUP_PHASE='DRIVER_START'
    child=subprocess.Popen(['/usr/bin/python3','-I','-S','-B',str(c.ROOT/'tools/linux-native/driver.py'),*sys.argv[1:]],stdin=subprocess.PIPE)
    STARTUP_PHASE='DRIVER_IDENTITY'
    identity=c.proc_identity(child.pid);reason=None
    STARTUP_PHASE='WORKER_SUPERVISION'
    try:
        child.stdin.write(raw);child.stdin.close()
        while child.poll()is None:
            if stopped:raise RuntimeError('OWNED_UNIT_STOP_REQUESTED')
            if time.monotonic()-started>=1500:raise RuntimeError('NATIVE_JOB_DEADLINE')
            if time.monotonic()>=due:
                value=c.resources();peak=max(peak,value['memory_peak'])
                if value['host_swap']>first['host_swap']:raise RuntimeError('HOST_SWAP_INCREASED')
                pressure=pressure+1 if c.hot(last['cpu'],value['cpu'])else 0
                if pressure>=3:raise RuntimeError('SUSTAINED_HOST_PRESSURE')
                last=value;due=time.monotonic()+2
            time.sleep(.1)
        last=c.resources();peak=max(peak,last['memory_peak'])
        if last['host_swap']>first['host_swap']:raise RuntimeError('HOST_SWAP_INCREASED')
        if child.returncode:raise RuntimeError('NATIVE_DRIVER_FAILED')
    except Exception as e:
        reason=safe_reason(e)
    finally:
        if child.poll()is None:
            if not c.same_process(child,identity):reason='CHILD_CUSTODY_STOP'
            else:
                child.terminate()
                try:child.wait(timeout=300)
                except subprocess.TimeoutExpired:reason='GRACEFUL_CLOSURE_UNCONFIRMED'
        result={'status':'PASS'if reason is None and child.poll()==0 else 'STOP_PRESERVE_STATE',
            'safe_reason':reason,'worker_exit_code':child.poll(),'peak_memory_bytes':peak,'final_resources':last,
            'unit_invocation_id':os.environ['INVOCATION_ID'],'automatic_retry':False,'models_executed':0}
        print('NATIVE_LINUX_GUARD_RESULT '+json.dumps(result),flush=True)
        # Stay alive if the child could not close; systemd retains caps/isolation.
        # No SIGKILL, main database target or fake closure marker.
        if child.poll()is None:
            while child.poll()is None:time.sleep(1)
        # Hold this DynamicUser allocation until the root custodian has checked
        # that no children remain, secured the retained directory and sent USR1.
        # No file heartbeat/mtime predicate and no UID-reuse exposure on success.
        print('NATIVE_LINUX_READY_FOR_CUSTODY_HANDOFF',flush=True)
        while not released:time.sleep(.2)
    return 0 if result['status']=='PASS'else 1

def entrypoint():
    try:code=main()
    except Exception as e:
        print('NATIVE_LINUX_GUARD_STOP '+json.dumps(stop_record(e)),flush=True);code=1
    return code


if __name__=='__main__':raise SystemExit(entrypoint())
