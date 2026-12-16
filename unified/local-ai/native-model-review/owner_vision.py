"""One synthetic vision workload through the verified native guardian. No retry."""
from pathlib import Path
import hashlib,json,os,re,signal,socket,stat,subprocess,sys
FILES={
'native_job_guard.py': r'''"""Reusable in-unit guard. No file heartbeat or root cgroup-teardown polling.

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
''',
'native_workload.py': r'''"""Reuse r3 inference functions, not its heartbeat-based main/supervisor.
No CLI phase is authorized until a new root launcher is reviewed and approved.
"""
from pathlib import Path
import hashlib,json,os,sys,time
BUNDLE=Path('/opt/oroconnect-local-ai-benchmark-20261207-r3/bundle')
PIN='97b3082a9c777821e32bf956d450c764e556239069e1f90264f2100e6cb3c13e'

def main():
    if sys.argv[1:]not in (['vision'],['orobot'])or not sys.flags.isolated or not sys.flags.dont_write_bytecode:raise RuntimeError('WORKLOAD_ARGUMENTS_OR_FLAGS_STOP')
    manifest=(BUNDLE/'SHA256SUMS.txt').read_bytes()
    if hashlib.sha256(manifest).hexdigest()!=PIN:raise RuntimeError('ORIGINAL_BUNDLE_MANIFEST_CHANGED')
    for line in manifest.decode().splitlines():
        pin,name=line.split('  ',1);p=BUNDLE/name
        if p.is_symlink()or not p.is_file()or hashlib.sha256(p.read_bytes()).hexdigest()!=pin:raise RuntimeError('ORIGINAL_BUNDLE_CHANGED')
    sys.path.insert(0,str(BUNDLE))
    import benchmark,common
    # Actual native limits remain mandatory. Never invoke old watchdog/main.
    common.cgroup_self();benchmark.gate()
    if set(os.listdir('/sys/class/net'))!={'lo'}:raise RuntimeError('PRIVATE_NETWORK_REQUIRED')
    if os.getuid()==0:raise RuntimeError('UNPRIVILEGED_WORKER_REQUIRED')
    runtime=Path('/run/oroconnect-local-inference-test')
    if runtime.resolve()!=runtime or runtime.stat().st_uid!=os.getuid():raise RuntimeError('PRIVATE_RUNTIME_CUSTODY')
    start=time.monotonic()
    if sys.argv[1]=='vision':benchmark.vision()
    else:benchmark.orobot(runtime)
    print(json.dumps({'phase':sys.argv[1],'inference_seconds':round(time.monotonic()-start,4),
        'biometric_verified':False,'automatic_activation':False}),flush=True)
    print('ISOLATED_WORKLOAD_COMPLETE',flush=True)
if __name__=='__main__':
    try:main()
    except Exception as e:
        print(json.dumps({'status':'WORKLOAD_FAILED_NO_RETRY','safe_reason':str(e)if isinstance(e,RuntimeError)else type(e).__name__}),flush=True);raise SystemExit(1)
'''
}
PINS={'native_job_guard.py': 'd50b16678b14463186ed153f18e965230b665d7c7ea295a96c348b25228b452a', 'native_workload.py': 'f168dc743a1fc3fd7da742708bededa04fadb0bf8ba7259c5a038c117c5b68e8'}
COMMAND=['/usr/bin/systemd-run', '--quiet', '--wait', '--pipe', '--collect', '--unit=oroconnect-local-inference-test.service', '--property=Type=exec', '--property=CPUAccounting=yes', '--property=MemoryAccounting=yes', '--property=CPUQuota=100%', '--property=CPUAffinity=0', '--property=MemoryHigh=512M', '--property=MemoryMax=768M', '--property=MemorySwapMax=0', '--property=RuntimeMaxSec=900', '--property=TimeoutStopSec=15', '--property=KillMode=control-group', '--property=Restart=no', '--property=Nice=10', '--property=IOWeight=10', '--property=TasksMax=64', '--property=DynamicUser=yes', '--property=NoNewPrivileges=yes', '--property=ProtectSystem=strict', '--property=ProtectHome=yes', '--property=ProtectKernelTunables=yes', '--property=ProtectKernelModules=yes', '--property=ProtectControlGroups=yes', '--property=PrivateTmp=yes', '--property=PrivateDevices=yes', '--property=PrivateNetwork=yes', '--property=RestrictSUIDSGID=yes', '--property=CapabilityBoundingSet=', '--property=RestrictAddressFamilies=AF_UNIX AF_INET AF_INET6', '--property=IPAddressDeny=any', '--property=IPAddressAllow=localhost', '--property=RuntimeDirectory=oroconnect-local-inference-test', '--property=RuntimeDirectoryMode=0700', '--property=UMask=0077', '--property=InaccessiblePaths=-/var/www -/var/lib/mysql -/run/mysqld -/etc/mysql -/etc/oroconnect -/etc/ssh -/opt/oroconnect-local-ai-benchmark-20261206-r1/state -/opt/oroconnect-local-ai-benchmark-20261206-r1/work/downloads -/opt/oroconnect-local-ai-benchmark-20261207-r2/state -/opt/oroconnect-local-ai-benchmark-20261207-r3/state', '--property=Environment=OMP_NUM_THREADS=1 OPENBLAS_NUM_THREADS=1 MKL_NUM_THREADS=1 HF_HUB_OFFLINE=1 DO_NOT_TRACK=1', '--', '/usr/bin/python3', '-I', '-S', '-B', '/opt/oroconnect-local-inference-code/native_job_guard.py', 'vision']
UNIT='oroconnect-local-inference-test.service'
BUNDLE=Path('/opt/oroconnect-local-ai-benchmark-20261207-r3/bundle')
CODE=Path('/opt/oroconnect-local-inference-code')
STATE=Path('/root/oroconnect-native-model-vision-20261207')
SELFTEST=Path('/root/oroconnect-native-supervision-selftest-20261207')
MANIFEST_PIN='97b3082a9c777821e32bf956d450c764e556239069e1f90264f2100e6cb3c13e'
def exclusive(path,body):
    fd=os.open(path,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
    with os.fdopen(fd,'wb')as f:
        s=os.fstat(f.fileno())
        if s.st_uid!=0 or s.st_nlink!=1 or stat.S_IMODE(s.st_mode)!=0o600:raise RuntimeError('PRIVATE_OUTPUT_CUSTODY_STOP')
        f.write(body);f.flush();os.fsync(f.fileno())

def unit():
    r=subprocess.run(['/usr/bin/systemctl','show','--no-pager',*[f'--property={k}'for k in ('Id','LoadState','ActiveState','MainPID','InvocationID','ControlGroup')],UNIT],capture_output=True,timeout=5)
    if r.returncode not in (0,1)or len(r.stdout)>8192:raise RuntimeError('UNIT_METADATA_STOP')
    v=dict(line.split('=',1)for line in r.stdout.decode().splitlines()if'='in line)
    if v.get('Id')!=UNIT:raise RuntimeError('UNIT_IDENTITY_STOP')
    return v

def closed(v):
    if v.get('LoadState')=='not-found':return True
    if v.get('ActiveState')not in ('inactive','failed')or v.get('MainPID')!='0':return False
    group=v.get('ControlGroup','')
    if group not in ('','/system.slice/'+UNIT):raise RuntimeError('CLOSURE_CGROUP_IDENTITY_STOP')
    procs=Path('/sys/fs/cgroup/system.slice')/UNIT/'cgroup.procs'
    return not procs.exists()or not procs.read_text().strip()

def guard_record(raw):
    records=[]
    for line in raw.decode('utf-8',errors='strict').splitlines():
        if line.startswith('{'):
            v=json.loads(line)
            if v.get('schema')=='oroconnect.native-job.v1':records.append(v)
    if len(records)!=1:raise RuntimeError('NATIVE_GUARD_RECEIPT_MISSING')
    return records[0]

def private_directory(path,exact_mode):
    s=path.lstat()
    if path.resolve()!=path or not stat.S_ISDIR(s.st_mode)or s.st_uid!=0 or stat.S_IMODE(s.st_mode)!=exact_mode:
        raise RuntimeError('PRIVATE_DIRECTORY_CUSTODY_STOP')

def sources_verified():
    if set(FILES)!=set(PINS)or set(FILES)!={'native_job_guard.py','native_workload.py'}:raise RuntimeError('SOURCE_SCOPE_STOP')
    for name,body in FILES.items():
        if hashlib.sha256(body.encode()).hexdigest()!=PINS[name]:raise RuntimeError('SOURCE_HASH_STOP')

def selftest_verified(common,before):
    private_directory(SELFTEST,0o700)
    attempt=common.private_json(SELFTEST/'ATTEMPT.json')
    result=common.private_json(SELFTEST/'RESULT.json')
    # Retain the original raw output and require its real completion marker too.
    p=SELFTEST/'OUTPUT.txt';s=p.lstat()
    if p.resolve()!=p or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or stat.S_IMODE(s.st_mode)!=0o600 or s.st_size>1048576:
        raise RuntimeError('SELFTEST_OUTPUT_CUSTODY_STOP')
    fd=os.open(p,os.O_RDONLY|os.O_NOFOLLOW|os.O_NOATIME)
    with os.fdopen(fd,'rb')as f:raw=f.read(1048577)
    recorded=guard_record(raw);guard=result.get('native_guard',{})
    if (attempt.get('kind')!='NATIVE_GUARD_ONLY_NO_MODELS' or attempt.get('unit')!=UNIT
        or attempt.get('guard_sha256')!=PINS['native_job_guard.py'] or attempt.get('production_before')!=before
        or result.get('status')!='PASS_NATIVE_SUPERVISION_ONLY' or result.get('safe_reason')is not None
        or result.get('systemd_run_exit_code')!=0 or result.get('production_unchanged')is not True
        or result.get('unit_closed')is not True or result.get('automatic_retry')is not False
        or result.get('models_executed')!=0 or result.get('orobot_attempt_consumed')is not False
        or guard!=recorded or guard.get('status')!='PASS' or guard.get('worker_exit_code')!=0
        or guard.get('workload_kind')!='NATIVE_RESOURCE_SELFTEST_NO_MODELS'
        or not re.fullmatch('[a-f0-9]{32}',result.get('invocation_id',''))
        or guard.get('invocation_id')!=result['invocation_id']
        or b'NATIVE_JOB_GUARD_COMPLETE'not in raw.splitlines()):raise RuntimeError('SELFTEST_BINDING_STOP')
    # Reuse exactly the reviewed pure resource validator; no main/model execution.
    namespace={'__name__':'resource_validator_only'}
    exec(compile(FILES['native_job_guard.py'],'pinned_guard','exec'),namespace)
    namespace['require_sample'](guard['final_resources'],'vision')
    return result['invocation_id']

def vision_record(raw):
    found=[]
    for line in raw.decode('utf-8',errors='strict').splitlines():
        if line.startswith('{'):
            value=json.loads(line)
            if value.get('engine')=='opencv-yunet-sface':found.append(value)
    if len(found)!=1:raise RuntimeError('VISION_ENGINE_RECEIPT_MISSING')
    value=found[0];numeric=value['sface_tensor_path']['result']
    if (value.get('biometric_verified')is not False or value.get('pad')!='not_performed'
        or value.get('approval')!='disabled' or value['tesseract'].get('synthetic_expected_words_found')is not True
        or numeric['feature_a']['elements']!=128 or numeric['feature_b']['elements']!=128
        or numeric.get('calibrated')is not False or numeric.get('biometric_verified')is not False
        or numeric.get('automatic_activation')is not False
        or len(value['negative_images'])!=2
        or any(v['result'].get('expected_no_face')is not True for v in value['negative_images'])):
        raise RuntimeError('VISION_ENGINE_RESULT_STOP')
    return value

def stop_owned(output):
    v=unit()
    if closed(v):return
    ready=[json.loads(line)for line in output.decode(errors='strict').splitlines()if line.startswith('{')and 'NATIVE_GUARD_READY'in line]
    identity=ready[0].get('invocation_id','')if len(ready)==1 else''
    if not re.fullmatch('[a-f0-9]{32}',identity)or v.get('InvocationID')!=identity:raise RuntimeError('OWNED_CLOSURE_UNCONFIRMED')
    r=subprocess.run(['/usr/bin/systemctl','stop',UNIT],capture_output=True,timeout=25)
    if r.returncode or not closed(unit()):raise RuntimeError('OWNED_NATIVE_STOP_UNCONFIRMED')

def main():
    if sys.platform!='linux'or os.getuid()!=0 or socket.gethostname().split('.')[0]!='srv2145834':raise RuntimeError('ROOT_HOST_LINUX_REQUIRED')
    if not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):raise RuntimeError('EXACT_FLAGS_REQUIRED')
    sources_verified()
    for p in (BUNDLE.parent.parent,BUNDLE.parent,BUNDLE):
        s=p.lstat()
        if p.resolve()!=p or not stat.S_ISDIR(s.st_mode)or s.st_uid!=0 or s.st_mode&0o022:raise RuntimeError('BUNDLE_CUSTODY_STOP')
    manifest=BUNDLE/'SHA256SUMS.txt';s=manifest.lstat()
    if manifest.resolve()!=manifest or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or s.st_mode&0o022 or hashlib.sha256(manifest.read_bytes()).hexdigest()!=MANIFEST_PIN:raise RuntimeError('R3_MANIFEST_CHANGED')
    for line in manifest.read_text().splitlines():
        pin,name=line.split('  ',1);p=BUNDLE/name;s=p.lstat()
        if p.resolve()!=p or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or s.st_mode&0o022 or hashlib.sha256(p.read_bytes()).hexdigest()!=pin:raise RuntimeError('R3_BUNDLE_CHANGED')
    sys.path.insert(0,str(BUNDLE));import common
    before=common.preflight()
    selftest_id=selftest_verified(common,before)
    saved=common.private_json(BUNDLE.parent/'state/VISION-RESULT.json')
    closure=common.private_json(BUNDLE.parent/'state/VISION-CLEANUP-RESULT.json')
    if saved.get('unit_invocation_id')!='14d105e3bd304cc08a3c799b62264c57'or saved.get('status')!='FAIL_PRESERVE_NO_RETRY'or saved.get('production_unchanged')is not True or closure!={'phase':'vision','benchmark_closed':True,'files_deleted':0,'production_unchanged':True}:raise RuntimeError('R3_VISION_CLOSURE_BINDING_STOP')
    for suffix in ('ATTEMPT.json','UNIT.json','RESULT.json','OUTPUT.txt','CLEANUP-ATTEMPT.json','CLEANUP-RESULT.json'):
        if os.path.lexists(BUNDLE.parent/'state'/('OROBOT-'+suffix)):raise RuntimeError('OROBOT_ALREADY_RESERVED_STOP')
    if unit().get('LoadState')!='not-found':raise RuntimeError('NATIVE_UNIT_ALREADY_EXISTS_STOP')
    private_directory(STATE.parent,0o700)
    opt=CODE.parent;s=opt.lstat()
    if opt.resolve()!=opt or not stat.S_ISDIR(s.st_mode)or s.st_uid!=0 or s.st_mode&0o022:raise RuntimeError('CODE_PARENT_CUSTODY_STOP')
    if os.path.lexists(STATE)or os.path.lexists(CODE):raise RuntimeError('ATTEMPT_OR_CODE_ALREADY_EXISTS_NO_RETRY')
    STATE.mkdir(mode=0o700)
    exclusive(STATE/'ATTEMPT.json',json.dumps({'kind':'NATIVE_SYNTHETIC_VISION_ONLY','unit':UNIT,
        'sources':PINS,'selftest_invocation_id':selftest_id,'no_retry':True,'production_before':before}).encode())
    output=b'';process=None;reason=None;identity='';record=None;vision=None;status='FAIL_PRESERVE_NO_RETRY'
    try:
        CODE.mkdir(mode=0o700)
        for name,body in FILES.items():
            p=CODE/name;exclusive(p,body.encode());p.chmod(0o444)
            if hashlib.sha256(p.read_bytes()).hexdigest()!=PINS[name]:raise RuntimeError('INSTALLED_SOURCE_HASH_STOP')
        CODE.chmod(0o555)
        process=subprocess.Popen(COMMAND,stdin=subprocess.DEVNULL,stdout=subprocess.PIPE,stderr=subprocess.STDOUT)
        try:output=process.communicate(timeout=940)[0]
        except subprocess.TimeoutExpired as e:
            output=e.output or b'';stop_owned(output)
            try:output=process.communicate(timeout=5)[0]
            except subprocess.TimeoutExpired:raise RuntimeError('WRAPPER_CLOSURE_UNCONFIRMED')
            raise RuntimeError('MODEL_TIMEOUT_NO_RETRY')
        if len(output)>1048576:raise RuntimeError('OUTPUT_BOUND')
        record=guard_record(output);identity=record.get('invocation_id','')
        if process.returncode!=0 or record.get('status')!='PASS'or record.get('worker_exit_code')!=0 or record.get('phase')!='vision'or record.get('workload_kind')!='ISOLATED_MODEL_JOB'or not re.fullmatch('[a-f0-9]{32}',identity):raise RuntimeError('NATIVE_VISION_NOT_SUCCESSFUL')
        if b'NATIVE_JOB_GUARD_COMPLETE'not in output.splitlines():raise RuntimeError('GUARD_SUCCESS_MARKER_MISSING')
        vision=vision_record(output)
        if not closed(unit()):raise RuntimeError('NATIVE_UNIT_CLOSURE_UNCONFIRMED')
        if common.production()!=before:raise RuntimeError('PRODUCTION_LIFECYCLE_CHANGED')
        status='PASS_SYNTHETIC_ENGINES_ONLY_NOT_KYC_ACCEPTANCE'
    except (Exception,KeyboardInterrupt)as e:
        reason=str(e)if re.fullmatch('[A-Z0-9_]{1,96}',str(e))else type(e).__name__
        # On interruption preserve whatever pipe data is available; never guess
        # the native invocation. RuntimeMaxSec still contains the exact unit.
        if process is not None and process.poll()is None:
            try:output=process.communicate(timeout=.1)[0]
            except subprocess.TimeoutExpired as partial:output=partial.output or output
            try:stop_owned(output)
            except Exception:reason='OWNED_CLOSURE_UNCONFIRMED'
            try:output=process.communicate(timeout=5)[0]
            except Exception:pass
    finally:
        same=False;is_closed=False
        try:same=common.production()==before;is_closed=closed(unit())
        except Exception:pass
        exclusive(STATE/'OUTPUT.txt',output[:1048576])
        result={'status':status if same and is_closed else'FAIL_PRESERVE_NO_RETRY','safe_reason':reason,
            'systemd_run_exit_code':process.returncode if process else None,'invocation_id':identity,
            'native_guard':record,'vision':vision,'production_unchanged':same,'unit_closed':is_closed,
            'automatic_retry':False,'orobot_started':False,'dependencies_installed':False,
            'biometric_verified':False,'automatic_activation':False,'positive_face_accuracy':'NOT TESTED',
            'validated_pad':'NOT TESTED','files_deleted':0,'historical_receipts_rewritten':False}
        exclusive(STATE/'RESULT.json',json.dumps(result,indent=2,allow_nan=False).encode())
        print(json.dumps(result,allow_nan=False),flush=True)
    if result['status']=='PASS_SYNTHETIC_ENGINES_ONLY_NOT_KYC_ACCEPTANCE':
        print('NATIVE_VISION_ENGINES_PASS_UNIT_CLOSED_OROBOT_NOT_STARTED',flush=True);return 0
    return 1

if __name__=='__main__':
    try:code=main()
    except Exception as e:
        print(json.dumps({'status':'NATIVE_VISION_STOP_PRESERVE_NO_RETRY','safe_reason':str(e)if re.fullmatch('[A-Z0-9_]{1,96}',str(e))else type(e).__name__}));code=1
    raise SystemExit(code)
