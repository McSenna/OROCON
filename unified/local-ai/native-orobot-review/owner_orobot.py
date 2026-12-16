"""Independent public-facts-only Qwen run using already installed native code."""
from pathlib import Path
import hashlib,json,math,os,re,socket,stat,subprocess,sys
PINS={'native_job_guard.py': 'd50b16678b14463186ed153f18e965230b665d7c7ea295a96c348b25228b452a', 'native_workload.py': 'f168dc743a1fc3fd7da742708bededa04fadb0bf8ba7259c5a038c117c5b68e8'}
COMMAND=['/usr/bin/systemd-run', '--quiet', '--wait', '--pipe', '--collect', '--unit=oroconnect-local-inference-test.service', '--property=Type=exec', '--property=CPUAccounting=yes', '--property=MemoryAccounting=yes', '--property=CPUQuota=100%', '--property=CPUAffinity=0', '--property=MemoryHigh=1536M', '--property=MemoryMax=2G', '--property=MemorySwapMax=0', '--property=RuntimeMaxSec=900', '--property=TimeoutStopSec=15', '--property=KillMode=control-group', '--property=Restart=no', '--property=Nice=10', '--property=IOWeight=10', '--property=TasksMax=64', '--property=DynamicUser=yes', '--property=NoNewPrivileges=yes', '--property=ProtectSystem=strict', '--property=ProtectHome=yes', '--property=ProtectKernelTunables=yes', '--property=ProtectKernelModules=yes', '--property=ProtectControlGroups=yes', '--property=PrivateTmp=yes', '--property=PrivateDevices=yes', '--property=PrivateNetwork=yes', '--property=RestrictSUIDSGID=yes', '--property=CapabilityBoundingSet=', '--property=RestrictAddressFamilies=AF_UNIX AF_INET AF_INET6', '--property=IPAddressDeny=any', '--property=IPAddressAllow=localhost', '--property=RuntimeDirectory=oroconnect-local-inference-test', '--property=RuntimeDirectoryMode=0700', '--property=UMask=0077', '--property=InaccessiblePaths=-/var/www -/var/lib/mysql -/run/mysqld -/etc/mysql -/etc/oroconnect -/etc/ssh -/opt/oroconnect-local-ai-benchmark-20261206-r1/state -/opt/oroconnect-local-ai-benchmark-20261206-r1/work/downloads -/opt/oroconnect-local-ai-benchmark-20261207-r2/state -/opt/oroconnect-local-ai-benchmark-20261207-r3/state', '--property=Environment=OMP_NUM_THREADS=1 OPENBLAS_NUM_THREADS=1 MKL_NUM_THREADS=1 HF_HUB_OFFLINE=1 DO_NOT_TRACK=1', '--', '/usr/bin/python3', '-I', '-S', '-B', '/opt/oroconnect-local-inference-code/native_job_guard.py', 'orobot']
FILES={}
UNIT='oroconnect-local-inference-test.service'
BUNDLE=Path('/opt/oroconnect-local-ai-benchmark-20261207-r3/bundle')
CODE=Path('/opt/oroconnect-local-inference-code')
SELFTEST=Path('/root/oroconnect-native-supervision-selftest-20261207')
VISION=Path('/root/oroconnect-native-model-vision-20261207')
STATE=Path('/root/oroconnect-native-model-orobot-20261207')
MANIFEST_PIN='97b3082a9c777821e32bf956d450c764e556239069e1f90264f2100e6cb3c13e'
MODEL_PIN='7f4030143c1c477224c5434f8272c662a8b042079a0a584f0a27a1684fe2e1fa'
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

def private_bytes(path,limit=1048576):
    s=path.lstat()
    if path.resolve()!=path or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or stat.S_IMODE(s.st_mode)!=0o600 or s.st_size>limit:
        raise RuntimeError('SAVED_EVIDENCE_CUSTODY_STOP')
    fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NOATIME)
    with os.fdopen(fd,'rb')as f:raw=f.read(limit+1)
    if len(raw)>limit:raise RuntimeError('SAVED_EVIDENCE_BOUND_STOP')
    return raw

def code_verified():
    private_directory(CODE,0o555)
    if set(p.name for p in CODE.iterdir())!=set(PINS):raise RuntimeError('CODE_SCOPE_STOP')
    loaded={}
    for name,pin in PINS.items():
        p=CODE/name;s=p.lstat()
        if p.resolve()!=p or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or stat.S_IMODE(s.st_mode)!=0o444 or s.st_size>1048576:raise RuntimeError('CODE_CUSTODY_STOP')
        raw=p.read_bytes()
        if hashlib.sha256(raw).hexdigest()!=pin:raise RuntimeError('CODE_HASH_STOP')
        loaded[name]=raw.decode('utf-8',errors='strict')
    return loaded

def vision_verified(common,before,selftest_id):
    private_directory(VISION,0o700)
    attempt=common.private_json(VISION/'ATTEMPT.json')
    result=common.private_json(VISION/'RESULT.json')
    raw=private_bytes(VISION/'OUTPUT.txt');record=guard_record(raw)
    if (attempt.get('kind')!='NATIVE_SYNTHETIC_VISION_ONLY' or attempt.get('unit')!=UNIT
        or attempt.get('sources')!=PINS or attempt.get('selftest_invocation_id')!=selftest_id
        or attempt.get('no_retry')is not True or attempt.get('production_before')!=before
        or result.get('status')!='PASS_SYNTHETIC_ENGINES_ONLY_NOT_KYC_ACCEPTANCE'
        or result.get('safe_reason')is not None or result.get('systemd_run_exit_code')!=0
        or result.get('native_guard')!=record or result.get('production_unchanged')is not True
        or result.get('unit_closed')is not True or result.get('automatic_retry')is not False
        or result.get('orobot_started')is not False or result.get('biometric_verified')is not False
        or result.get('automatic_activation')is not False or record.get('status')!='PASS'
        or record.get('worker_exit_code')!=0 or record.get('phase')!='vision'
        or record.get('workload_kind')!='ISOLATED_MODEL_JOB'
        or not re.fullmatch('[a-f0-9]{32}',result.get('invocation_id',''))
        or result['invocation_id']!=record.get('invocation_id')
        or b'NATIVE_JOB_GUARD_COMPLETE'not in raw.splitlines()
        or result.get('vision')!=vision_record(raw)):raise RuntimeError('VISION_SAVED_PASS_BINDING_STOP')
    namespace={'__name__':'resource_validator_only'}
    exec(compile(FILES['native_job_guard.py'],'pinned_guard','exec'),namespace)
    namespace['require_sample'](record['final_resources'],'vision')
    return result['invocation_id']

def orobot_record(raw):
    values=[];outage=[]
    for line in raw.decode('utf-8',errors='strict').splitlines():
        if line.startswith('{'):
            v=json.loads(line)
            if v.get('engine')=='llama.cpp-b13017':values.append(v)
            if 'stopped_runtime_fallback'in v:outage.append(v)
    if len(values)!=1 or outage!=[{'stopped_runtime_fallback':'PASS','provider_used':False}]:raise RuntimeError('OROBOT_ENGINE_RECEIPT_MISSING')
    value=values[0]
    if (value.get('model_sha256')!=MODEL_PIN or value.get('shared_lock')!='PASS'
        or value.get('no_provider_fallback')!='PASS' or value.get('automatic_activation')is not False
        or [v.get('language')for v in value.get('results',[])]!=['english','filipino','bicolano']):raise RuntimeError('OROBOT_ENGINE_RESULT_STOP')
    for v in value['results']:
        elapsed=v.get('wall_seconds');tokens=v.get('usage',{}).get('completion_tokens')
        if (v.get('reply',{}).get('provider_used')is not True
            or v.get('validation')!={'accepted':True,'safe_reason':None}
            or not isinstance(elapsed,(int,float))or not math.isfinite(elapsed)or elapsed<=0
            or type(tokens)is not int or tokens<=0
            or v.get('language_fluency')!='HUMAN REVIEW REQUIRED'):raise RuntimeError('OROBOT_GENERATION_NOT_CONFIRMED')
    return value

def main():
    global FILES
    if sys.platform!='linux'or os.getuid()!=0 or socket.gethostname().split('.')[0]!='srv2145834':raise RuntimeError('ROOT_HOST_LINUX_REQUIRED')
    if not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):raise RuntimeError('EXACT_FLAGS_REQUIRED')
    for p in (BUNDLE.parent.parent,BUNDLE.parent,BUNDLE):
        s=p.lstat()
        if p.resolve()!=p or not stat.S_ISDIR(s.st_mode)or s.st_uid!=0 or s.st_mode&0o022:raise RuntimeError('BUNDLE_CUSTODY_STOP')
    manifest=BUNDLE/'SHA256SUMS.txt';s=manifest.lstat()
    if manifest.resolve()!=manifest or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or s.st_mode&0o022 or hashlib.sha256(manifest.read_bytes()).hexdigest()!=MANIFEST_PIN:raise RuntimeError('R3_MANIFEST_CHANGED')
    for line in manifest.read_text().splitlines():
        pin,name=line.split('  ',1);p=BUNDLE/name;s=p.lstat()
        if p.resolve()!=p or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or s.st_mode&0o022 or hashlib.sha256(p.read_bytes()).hexdigest()!=pin:raise RuntimeError('R3_BUNDLE_CHANGED')
    FILES=code_verified()
    sys.path.insert(0,str(BUNDLE));import common
    before=common.preflight()
    selftest_id=selftest_verified(common,before)
    vision_id=vision_verified(common,before,selftest_id)
    saved=common.private_json(BUNDLE.parent/'state/VISION-RESULT.json')
    closure=common.private_json(BUNDLE.parent/'state/VISION-CLEANUP-RESULT.json')
    if saved.get('unit_invocation_id')!='14d105e3bd304cc08a3c799b62264c57'or saved.get('status')!='FAIL_PRESERVE_NO_RETRY'or saved.get('production_unchanged')is not True or closure!={'phase':'vision','benchmark_closed':True,'files_deleted':0,'production_unchanged':True}:raise RuntimeError('R3_VISION_CLOSURE_BINDING_STOP')
    for suffix in ('ATTEMPT.json','UNIT.json','RESULT.json','OUTPUT.txt','CLEANUP-ATTEMPT.json','CLEANUP-RESULT.json'):
        if os.path.lexists(BUNDLE.parent/'state'/('OROBOT-'+suffix)):raise RuntimeError('ORIGINAL_OROBOT_ALREADY_RESERVED_STOP')
    if unit().get('LoadState')!='not-found':raise RuntimeError('NATIVE_UNIT_ALREADY_EXISTS_STOP')
    private_directory(STATE.parent,0o700)
    if os.path.lexists(STATE):raise RuntimeError('OROBOT_ATTEMPT_ALREADY_EXISTS_NO_RETRY')
    protected={str(directory/name):hashlib.sha256(private_bytes(directory/name)).hexdigest()
        for directory in (SELFTEST,VISION)for name in ('ATTEMPT.json','OUTPUT.txt','RESULT.json')}
    STATE.mkdir(mode=0o700)
    exclusive(STATE/'ATTEMPT.json',json.dumps({'kind':'NATIVE_PUBLIC_FACTS_OROBOT_ONLY','unit':UNIT,
        'sources':PINS,'selftest_invocation_id':selftest_id,'vision_invocation_id':vision_id,
        'no_retry':True,'production_before':before,'protected_evidence_sha256':protected}).encode())
    output=b'';process=None;reason=None;identity='';record=None;orobot=None;status='FAIL_PRESERVE_NO_RETRY'
    try:
        process=subprocess.Popen(COMMAND,stdin=subprocess.DEVNULL,stdout=subprocess.PIPE,stderr=subprocess.STDOUT)
        try:output=process.communicate(timeout=940)[0]
        except subprocess.TimeoutExpired as e:
            output=e.output or b'';stop_owned(output)
            try:output=process.communicate(timeout=5)[0]
            except subprocess.TimeoutExpired:raise RuntimeError('WRAPPER_CLOSURE_UNCONFIRMED')
            raise RuntimeError('MODEL_TIMEOUT_NO_RETRY')
        if len(output)>1048576:raise RuntimeError('OUTPUT_BOUND')
        record=guard_record(output);identity=record.get('invocation_id','')
        if process.returncode!=0 or record.get('status')!='PASS'or record.get('worker_exit_code')!=0 or record.get('phase')!='orobot'or record.get('workload_kind')!='ISOLATED_MODEL_JOB'or not re.fullmatch('[a-f0-9]{32}',identity):raise RuntimeError('NATIVE_OROBOT_NOT_SUCCESSFUL')
        if b'NATIVE_JOB_GUARD_COMPLETE'not in output.splitlines():raise RuntimeError('GUARD_SUCCESS_MARKER_MISSING')
        orobot=orobot_record(output)
        if not closed(unit()):raise RuntimeError('NATIVE_UNIT_CLOSURE_UNCONFIRMED')
        if common.production()!=before:raise RuntimeError('PRODUCTION_LIFECYCLE_CHANGED')
        status='PASS_GENUINE_PUBLIC_INFERENCE_LANGUAGE_REVIEW_REQUIRED'
    except (Exception,KeyboardInterrupt)as e:
        reason=str(e)if re.fullmatch('[A-Z0-9_]{1,96}',str(e))else type(e).__name__
        if process is not None and process.poll()is None:
            try:output=process.communicate(timeout=.1)[0]
            except subprocess.TimeoutExpired as partial:output=partial.output or output
            try:stop_owned(output)
            except Exception:reason='OWNED_CLOSURE_UNCONFIRMED'
            try:output=process.communicate(timeout=5)[0]
            except Exception:pass
    finally:
        same=False;is_closed=False;preserved=False
        try:
            same=common.production()==before;is_closed=closed(unit())
            preserved=all(hashlib.sha256(private_bytes(Path(p))).hexdigest()==pin for p,pin in protected.items())
            code_verified()
        except Exception:preserved=False
        exclusive(STATE/'OUTPUT.txt',output[:1048576])
        result={'status':status if same and is_closed and preserved else'FAIL_PRESERVE_NO_RETRY','safe_reason':reason,
            'systemd_run_exit_code':process.returncode if process else None,'invocation_id':identity,
            'native_guard':record,'orobot':orobot,'production_unchanged':same,'unit_closed':is_closed,
            'protected_evidence_unchanged':preserved,'automatic_retry':False,'vision_repeated':False,
            'dependencies_installed':False,'resident_data_used':False,'automatic_activation':False,
            'language_fluency':'HUMAN REVIEW REQUIRED','files_deleted':0,'historical_receipts_rewritten':False}
        exclusive(STATE/'RESULT.json',json.dumps(result,indent=2,allow_nan=False).encode())
        print(json.dumps(result,allow_nan=False),flush=True)
    if result['status']=='PASS_GENUINE_PUBLIC_INFERENCE_LANGUAGE_REVIEW_REQUIRED':
        print('NATIVE_OROBOT_INFERENCE_PASS_UNIT_CLOSED_EVIDENCE_PRESERVED',flush=True);return 0
    return 1

if __name__=='__main__':
    try:code=main()
    except Exception as e:
        print(json.dumps({'status':'NATIVE_OROBOT_STOP_PRESERVE_NO_RETRY','safe_reason':str(e)if re.fullmatch('[A-Z0-9_]{1,96}',str(e))else type(e).__name__}));code=1
    raise SystemExit(code)
