"""Private application runner, not a benchmark. Installation requires review.

Reuses the verified native sampler/validators unchanged. No heartbeat, resident
input, inference retry, download, shell command or production database access.
"""
from pathlib import Path
import errno,hashlib,json,os,re,signal,socket,stat,subprocess,sys,time

UNIT='oroconnect-orobot.service'
INSTALL=Path('/opt/oroconnect-local-ai-benchmark-20261206-r1/work')
GUARD=Path('/opt/oroconnect-local-inference-code/native_job_guard.py')
GUARD_PIN='d50b16678b14463186ed153f18e965230b665d7c7ea295a96c348b25228b452a'
MODEL=INSTALL/'models/qwen3-0.6b-Q4_K_M.gguf'
MODEL_PIN='7f4030143c1c477224c5434f8272c662a8b042079a0a584f0a27a1684fe2e1fa'
SERVER=INSTALL/'runtime/llama-b13017/llama-server'
RUNTIME=Path('/run/oroconnect-orobot-runtime')

class HostPressureGate:
    """Yield the owned server during CPU contention; never restart or retry it."""
    def __init__(self):
        self.hot=0;self.cool=0;self.paused=False

    def observe(self,hot,pause,resume):
        if hot:
            self.hot+=1;self.cool=0
            if self.hot>=3 and not self.paused:
                pause();self.paused=True
        else:
            self.hot=0
            if self.paused:
                self.cool+=1
                if self.cool>=6:
                    resume();self.paused=False;self.cool=0

def pressure_transition(child,paused):
    """Move only this guard's admission receipt; no client-controlled path."""
    if child.poll()is not None:raise RuntimeError('OWNED_OROBOT_SERVER_EXITED')
    ready=RUNTIME/'ADMISSION.json';held=RUNTIME/'ADMISSION.paused.json'
    source,target=(ready,held)if paused else(held,ready)
    s=source.lstat()
    if source.resolve()!=source or not stat.S_ISREG(s.st_mode)or s.st_uid!=os.getuid()or s.st_nlink!=1 or stat.S_IMODE(s.st_mode)!=0o444 or s.st_size>16384 or os.path.lexists(target):
        raise RuntimeError('PRESSURE_RECEIPT_CUSTODY_REQUIRED')
    receipt=json.loads(source.read_bytes())
    if receipt.get('guard_pid')!=os.getpid()or receipt.get('server_pid')!=child.pid:
        raise RuntimeError('PRESSURE_PROCESS_CUSTODY_REQUIRED')
    child.send_signal(signal.SIGSTOP if paused else signal.SIGCONT)
    os.replace(source,target)
    print(json.dumps({'status':'HOSTED_OROBOT_PRESSURE_PAUSED'if paused else'HOSTED_OROBOT_PRESSURE_RESUMED','inference_retry':False,'server_restarted':False}),flush=True)

def digest(path):
    h=hashlib.sha256()
    with path.open('rb')as f:
        for data in iter(lambda:f.read(1048576),b''):h.update(data)
    return h.hexdigest()

def root_file(path,limit):
    s=path.lstat()
    if path.resolve()!=path or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or s.st_mode&0o222 or not 0<s.st_size<=limit:
        raise RuntimeError('IMMUTABLE_INSTALLED_FILE_REQUIRED')
    return s

def arguments():
    return [SERVER.as_posix(),'--model',MODEL.as_posix(),'--alias','qwen3:0.6b','--host','127.0.0.1','--port','11434',
        '--parallel','1','--threads','1','--threads-batch','1','--threads-http','1','--ctx-size','2048',
        '--n-gpu-layers','0','--jinja','--log-disable','--no-webui','--no-context-shift']

def verified_native_guard():
    root_file(GUARD,65536)
    raw=GUARD.read_bytes()
    if hashlib.sha256(raw).hexdigest()!=GUARD_PIN:raise RuntimeError('VERIFIED_NATIVE_GUARD_PIN_REQUIRED')
    ns={'__name__':'verified_native_resource_library'}
    exec(compile(raw,'PINNED_VERIFIED_NATIVE_RESOURCE_LIBRARY','exec'),ns)
    ns['UNIT']=UNIT
    return ns

def verify_installation(pin):
    if not re.fullmatch('[a-f0-9]{64}',pin):raise RuntimeError('INSTALLATION_BINDING_REQUIRED')
    manifest=INSTALL/'INSTALLED.json';root_file(manifest,1048576)
    if digest(manifest)!=pin:raise RuntimeError('INSTALLATION_MANIFEST_CHANGED')
    installed=json.loads(manifest.read_bytes())
    if installed.get('schema')!='oroconnect.private-install.v1':raise RuntimeError('VERIFIED_INSTALLATION_SCHEMA_REQUIRED')
    selected={name:value for name,value in installed['files'].items()if name.startswith('runtime/llama-b13017/')or name=='models/'+MODEL.name}
    if 'runtime/llama-b13017/llama-server'not in selected or selected.get('models/'+MODEL.name)!=MODEL_PIN:
        raise RuntimeError('ORIGINAL_MODEL_AND_SERVER_REQUIRED')
    for name,pin in selected.items():
        path=INSTALL/name
        if not re.fullmatch(r'(?:runtime/llama-b13017/|models/)[A-Za-z0-9_./+-]+',name)or '..'in Path(name).parts:
            raise RuntimeError('INSTALLED_ARTIFACT_PATH_REQUIRED')
        root_file(path,1024**3)
        if digest(path)!=pin:raise RuntimeError('INSTALLED_ARTIFACT_HASH_REQUIRED')
    for name,target in installed['links'].items():
        if name.startswith('runtime/llama-b13017/'):
            path=INSTALL/name
            if not path.is_symlink()or os.readlink(path)!=target or Path(target).name!=target or not path.resolve().is_relative_to(SERVER.parent):
                raise RuntimeError('INSTALLED_LIBRARY_LINK_CHANGED')
    return selected['runtime/llama-b13017/llama-server']

def outbound_connect_denied():
    # Tests the seccomp rule locally. No DNS, internet or production DB target.
    with socket.socket(socket.AF_INET,socket.SOCK_STREAM)as s:
        s.settimeout(1)
        result=s.connect_ex(('127.0.0.1',1))
    if result not in (errno.EPERM,errno.EACCES):raise RuntimeError('OUTBOUND_CONNECT_FILTER_NOT_ENFORCED')

def main():
    if sys.argv[1:]or not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode)or sys.platform!='linux' or os.geteuid()==0:
        raise RuntimeError('ISOLATED_UNPRIVILEGED_LINUX_REQUIRED')
    identity=os.environ.get('INVOCATION_ID','')
    if not re.fullmatch('[a-f0-9]{32}',identity):raise RuntimeError('SYSTEMD_INVOCATION_REQUIRED')
    guard=verified_native_guard();sample=guard['linux_sampler']()
    baseline=guard['require_sample'](sample(),'orobot',True)
    server_pin=verify_installation(os.environ.get('OROCONNECT_INSTALLED_MANIFEST_SHA256',''))
    outbound_connect_denied()
    s=RUNTIME.lstat()
    if RUNTIME.resolve()!=RUNTIME or not stat.S_ISDIR(s.st_mode)or s.st_uid!=os.getuid()or stat.S_IMODE(s.st_mode)!=0o755:
        raise RuntimeError('PUBLIC_RUNTIME_METADATA_CUSTODY_REQUIRED')
    stopping=False
    def stop(*_):
        nonlocal stopping
        stopping=True
    signal.signal(signal.SIGTERM,stop);signal.signal(signal.SIGINT,stop)
    child=None;reason=None
    try:
        child=subprocess.Popen(arguments(),stdin=subprocess.DEVNULL,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,shell=False)
        receipt={'schema':'oroconnect.hosted-orobot-admission.v1','unit':UNIT,'invocation_id':identity,'guard_pid':os.getpid(),
            'server_pid':child.pid,'guard_sha256':digest(Path(__file__).resolve()),'native_guard_sha256':GUARD_PIN,
            'installed_manifest_sha256':os.environ['OROCONNECT_INSTALLED_MANIFEST_SHA256'],'model_sha256':MODEL_PIN,
            'server_sha256':server_pin,'outbound_connect_denied':True,'server_arguments':arguments()}
        fd=os.open(RUNTIME/'ADMISSION.json',os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o400)
        with os.fdopen(fd,'w')as f:
            json.dump(receipt,f,separators=(',',':'));f.flush();os.fsync(f.fileno())
            # Publish only completed nonsecret metadata. UMask=0077 otherwise
            # prevents the Apache identity from reading a mode0444 request.
            os.fchmod(f.fileno(),0o444)
        print(json.dumps({'status':'HOSTED_OROBOT_GUARD_STARTED_NO_INFERENCE_CLAIM','invocation_id':identity}),flush=True)
        previous=baseline;pressure=HostPressureGate()
        while not stopping:
            if child.poll()is not None:raise RuntimeError('OWNED_OROBOT_SERVER_EXITED')
            current=guard['require_sample'](sample(),'orobot')
            if current['host_swap']>baseline['host_swap']:raise RuntimeError('HOST_SWAP_USE_INCREASED')
            pressure.observe(guard['pressure'](previous['cpu_times'],current['cpu_times']),
                lambda:pressure_transition(child,True),lambda:pressure_transition(child,False))
            previous=current;time.sleep(2)
    finally:
        if child is not None and child.poll()is None:
            # A paused process must receive CONT before bounded graceful closure.
            child.send_signal(signal.SIGCONT)
            child.terminate()
            try:child.wait(timeout=5)
            except subprocess.TimeoutExpired:reason='OWNED_SERVER_CLOSURE_REQUIRES_NATIVE_UNIT_STOP'
        print(json.dumps({'status':'HOSTED_OROBOT_GUARD_STOPPED','safe_reason':reason,'automatic_retry':False}),flush=True)
        if reason:raise RuntimeError(reason)
    return 0

if __name__=='__main__':
    try:raise SystemExit(main())
    except Exception as error:
        code=str(error)if re.fullmatch('[A-Z0-9_]{1,100}',str(error))else type(error).__name__
        print(json.dumps({'status':'HOSTED_OROBOT_STOP_NO_RETRY','safe_reason':code}),flush=True)
        raise SystemExit(1)
