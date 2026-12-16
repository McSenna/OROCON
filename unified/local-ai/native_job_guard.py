"""Reusable in-unit guard. No file heartbeat or root cgroup-teardown polling.

CLI admission is Linux/systemd-only. Offline tests inject synthetic samplers;
they are not a switch available to an HTTP client or the command line.
"""
from pathlib import Path
import json,os,re,signal,subprocess,sys,time

GIB=1024**3
UNIT='oroconnect-local-inference-test.service'
LIMITS={'vision':768*1024**2,'orobot':2*GIB}
MAX_OUTPUT=1048576

class SafetyStop(RuntimeError):pass

def require_sample(value,phase,admission=False):
    required={'available','host_swap','cpu_quota','cpu_period','affinity_count','memory_max',
        'swap_max','swap_current','memory_current','memory_peak','events','cpu_times'}
    if not isinstance(value,dict) or set(value)!=required or phase not in LIMITS:raise SafetyStop('RESOURCE_SAMPLE_INVALID')
    for name in required-{'events','cpu_times'}:
        if type(value[name])is not int or value[name]<0:raise SafetyStop('RESOURCE_SAMPLE_INVALID')
    if value['cpu_period']<=0 or value['cpu_quota']<=0 or value['cpu_quota']>value['cpu_period'] or value['affinity_count']!=1:
        raise SafetyStop('CPU_CAP_NOT_ENFORCED')
    if not 0<value['memory_max']<=LIMITS[phase] or value['swap_max']!=0:raise SafetyStop('MEMORY_CAP_NOT_ENFORCED')
    if value['swap_current'] or value['memory_current']>value['memory_max']:raise SafetyStop('BENCHMARK_MEMORY_LIMIT_STOP')
    events=value['events']
    if not isinstance(events,dict) or any(type(v)is not int or v<0 for v in events.values()):raise SafetyStop('RESOURCE_SAMPLE_INVALID')
    if any(k not in events for k in ('max','oom','oom_kill')):raise SafetyStop('RESOURCE_SAMPLE_INVALID')
    if any(events[k]>0 for k in ('max','oom','oom_kill')):raise SafetyStop('BENCHMARK_MEMORY_LIMIT_STOP')
    if value['available']<(4 if admission else 2)*GIB:raise SafetyStop('FOUR_GIB_REQUIRED' if admission else 'TWO_GIB_RESERVE_LOST')
    if not isinstance(value['cpu_times'],list) or len(value['cpu_times'])!=8 or any(type(v)is not int or v<0 for v in value['cpu_times']):raise SafetyStop('RESOURCE_SAMPLE_INVALID')
    return value

def pressure(previous,current):
    delta=[b-a for a,b in zip(previous,current)]
    if any(v<0 for v in delta):raise SafetyStop('HOST_CPU_COUNTER_RESET')
    total=sum(delta)
    return bool(total and (sum(delta[i]for i in (0,1,2,5,6))/total>=.8 or delta[4]/total>=.1 or delta[7]/total>=.1))

def linux_sampler():
    if sys.platform!='linux' or os.getuid()==0:raise SafetyStop('DYNAMIC_USER_LINUX_REQUIRED')
    relative=next(v.split(':',2)[2]for v in Path('/proc/self/cgroup').read_text().splitlines()if v.startswith('0::'))
    if relative!='/system.slice/'+UNIT:raise SafetyStop('OWN_UNIT_CGROUP_REQUIRED')
    cg=Path('/sys/fs/cgroup')/relative.lstrip('/')
    def sample():
        # This process keeps its own cgroup alive until its final sample is saved.
        mem={line.split(':',1)[0]:int(line.split()[1])*1024 for line in Path('/proc/meminfo').read_text().splitlines()if line.startswith(('MemAvailable:','SwapTotal:','SwapFree:'))}
        quota,period=(int(v)for v in (cg/'cpu.max').read_text().split())
        return {'available':mem['MemAvailable'],'host_swap':mem['SwapTotal']-mem['SwapFree'],
            'cpu_quota':quota,'cpu_period':period,'affinity_count':len(os.sched_getaffinity(0)),
            'memory_max':int((cg/'memory.max').read_text()),'swap_max':int((cg/'memory.swap.max').read_text()),
            'swap_current':int((cg/'memory.swap.current').read_text()),'memory_current':int((cg/'memory.current').read_text()),
            'memory_peak':int((cg/'memory.peak').read_text()),
            'events':{k:int(v)for k,v in (line.split()for line in (cg/'memory.events').read_text().splitlines())},
            'cpu_times':[int(v)for v in Path('/proc/stat').read_text().splitlines()[0].split()[1:9]]}
    return sample

def guarded_child(argv,phase,sampler,sink,*,deadline_seconds=900,interval=2,clock=time.monotonic,stop_requested=lambda:False):
    """Trusted internal argv only; no request URL, model path or shell evaluation."""
    if phase not in LIMITS or not 0<deadline_seconds<=900 or not 0<interval<=2:raise SafetyStop('GUARD_ARGUMENT_STOP')
    baseline=require_sample(sampler(),phase,True)
    started=clock();due=started;previous=baseline;hot=0;output=bytearray();count=0;peak=baseline['memory_peak'];last=baseline
    p=None;reason=None;complete=False
    try:
        p=subprocess.Popen(argv,stdin=subprocess.DEVNULL,stdout=subprocess.PIPE,stderr=subprocess.STDOUT,shell=False,bufsize=0)
        # Native nonblocking child pipe: Linux and Python>=3.12 Windows. No file,
        # mtime, cgroup lifetime or stdio reader thread is used as a heartbeat.
        os.set_blocking(p.stdout.fileno(),False)
        eof=False
        while True:
            if stop_requested():raise SafetyStop('OWNED_UNIT_STOP_REQUESTED')
            if clock()-started>=deadline_seconds:raise SafetyStop('NATIVE_JOB_DEADLINE')
            if clock()>=due:
                last=require_sample(sampler(),phase)
                if last['host_swap']>baseline['host_swap']:raise SafetyStop('HOST_SWAP_USE_INCREASED')
                hot=hot+1 if pressure(previous['cpu_times'],last['cpu_times'])else 0
                if hot>=3:raise SafetyStop('SUSTAINED_HOST_PRESSURE')
                previous=last;peak=max(peak,last['memory_peak']);count+=1;due=clock()+interval
            chunk=p.stdout.read(65536)
            if chunk:
                if len(output)+len(chunk)>MAX_OUTPUT:raise SafetyStop('WORKLOAD_OUTPUT_BOUND')
                output.extend(chunk);sink(chunk)
            elif chunk==b'':eof=True
            if p.poll()is not None and eof:break
            if not chunk:time.sleep(.05)
        last=require_sample(sampler(),phase)
        if last['host_swap']>baseline['host_swap']:raise SafetyStop('HOST_SWAP_USE_INCREASED')
        peak=max(peak,last['memory_peak'])
        if p.returncode!=0:raise SafetyStop('WORKLOAD_EXIT_NOT_SUCCESSFUL')
        if b'ISOLATED_WORKLOAD_COMPLETE' not in output.splitlines():raise SafetyStop('WORKLOAD_SUCCESS_MARKER_MISSING')
        complete=True
    except (SafetyStop,OSError,ValueError,subprocess.SubprocessError)as e:
        reason=str(e)if isinstance(e,SafetyStop)else type(e).__name__
    finally:
        if p is not None and p.poll()is None:
            p.terminate() # Only this exact owned child; never PID/port-wide operations.
            try:p.wait(timeout=5)
            except subprocess.TimeoutExpired:reason='OWNED_CHILD_CLOSURE_REQUIRES_NATIVE_UNIT_STOP'
            # On guardian exit, systemd KillMode=control-group closes descendants.
            # No Python force-kill of services, no restart and no retry.
        if p is not None and p.stdout is not None:p.stdout.close()
    return {'schema':'oroconnect.native-job.v1','status':'PASS'if complete and reason is None else 'FAIL_PRESERVE_NO_RETRY',
        'phase':phase,'safe_reason':reason,'worker_exit_code':None if p is None else p.returncode,
        'resource_samples':count,'peak_memory_bytes':peak,'final_resources':last,
        'captured_bytes':len(output),'elapsed_seconds':round(clock()-started,4),'automatic_retry':False}

def main():
    if sys.argv[1:]not in (['vision'],['orobot'],['--self-test']):raise SafetyStop('PHASE_REQUIRED')
    if not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):raise SafetyStop('EXACT_GUARD_FLAGS_REQUIRED')
    self_test=sys.argv[1]=='--self-test'
    phase='vision'if self_test else sys.argv[1];identity=os.environ.get('INVOCATION_ID','')
    if not re.fullmatch('[a-f0-9]{32}',identity):raise SafetyStop('NATIVE_INVOCATION_REQUIRED')
    sample=linux_sampler();require_sample(sample(),phase,True)
    stopping=False
    def stopped(*_):
        nonlocal stopping
        stopping=True
    signal.signal(signal.SIGTERM,stopped);signal.signal(signal.SIGINT,stopped)
    if self_test:
        # A real harmless child, not model output or a biometric test double.
        # Native resource sampling and all guards above remain genuine/mandatory.
        argv=['/usr/bin/python3','-I','-S','-B','-c',"print('NATIVE_SELFTEST_CHILD_ONLY\\nISOLATED_WORKLOAD_COMPLETE',flush=True)"]
    else:
        root=Path(__file__).resolve().parent
        python=Path('/opt/oroconnect-local-ai-benchmark-20261206-r1/work/venv/bin/python')
        # Pinned installation/source must be admitted by the root launcher.
        argv=[str(python),'-I','-B',str(root/'native_workload.py'),phase]
    print(json.dumps({'stage':'NATIVE_GUARD_READY','invocation_id':identity,'phase':phase}),flush=True)
    result=guarded_child(argv,phase,sample,lambda b:(sys.stdout.buffer.write(b),sys.stdout.buffer.flush()),
        deadline_seconds=15 if self_test else 900,stop_requested=lambda:stopping)
    result['workload_kind']='NATIVE_RESOURCE_SELFTEST_NO_MODELS'if self_test else'ISOLATED_MODEL_JOB'
    result['invocation_id']=identity;print(json.dumps(result,allow_nan=False),flush=True)
    if result['status']=='PASS':print('NATIVE_JOB_GUARD_COMPLETE',flush=True)
    return 0 if result['status']=='PASS'else 1

if __name__=='__main__':
    try:code=main()
    except Exception as e:
        print(json.dumps({'status':'NATIVE_GUARD_STOP_NO_RETRY','safe_reason':str(e)if isinstance(e,SafetyStop)else type(e).__name__}),flush=True);code=1
    raise SystemExit(code)
