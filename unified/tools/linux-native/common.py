"""Linux lab primitives. No service, SQL or network action on import."""
from pathlib import Path,PurePosixPath
import hashlib,importlib.util,json,os,re,stat,subprocess,time

ROOT=Path(__file__).resolve().parents[2]
UNIT='oroconnect-unified-acceptance.service'
GIB=1024**3

def load(name):
    paths={'plan':ROOT/'tools/native_linux_plan.py','probe':ROOT/'tools/vps-native-preflight.py',
           'scenario':ROOT/'tools/registration_http_scenario.py','campaign':ROOT/'tools/linux-native/campaign.py'}
    path=paths[name];spec=importlib.util.spec_from_file_location('oro_linux_'+name,path)
    module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module);return module

def sha(path):
    h=hashlib.sha256()
    with Path(path).open('rb')as f:
        for part in iter(lambda:f.read(1048576),b''):h.update(part)
    return h.hexdigest()

def source_verified(pin):
    if not re.fullmatch('[a-f0-9]{64}',pin)or ROOT!=Path('/opt/oroconnect-unified-acceptance-source-'+pin):
        raise RuntimeError('SOURCE_LOCATION_PIN_REQUIRED')
    manifest=ROOT/'LINUX-SHA256SUMS.txt'
    if sha(manifest)!=pin:raise RuntimeError('SOURCE_MANIFEST_PIN_REQUIRED')
    seen=set()
    for line in manifest.read_text().splitlines():
        if not re.fullmatch('[a-f0-9]{64}  .+',line):raise RuntimeError('SOURCE_FORMAT_STOP')
        expected,name=line.split('  ',1);rel=PurePosixPath(name);path=ROOT/name
        if rel.is_absolute()or '..'in rel.parts or rel.as_posix()!=name or ':'in name or '\\'in name or name in seen:
            raise RuntimeError('SOURCE_PATH_STOP')
        seen.add(name);s=path.lstat()
        if path.resolve()!=path or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or s.st_mode&0o222 or sha(path)!=expected:
            raise RuntimeError('SOURCE_CUSTODY_STOP')
    return len(seen)

def exclusive(path,value):
    path=Path(path)
    fd=os.open(path,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600)
    with os.fdopen(fd,'w',encoding='utf-8')as f:
        f.write(json.dumps(value,indent=2,allow_nan=False)+'\n');f.flush();os.fsync(f.fileno())

def memory():
    rows={line.split(':',1)[0]:int(line.split()[1])*1024 for line in Path('/proc/meminfo').read_text().splitlines()if line.startswith(('MemAvailable:','SwapTotal:','SwapFree:'))}
    return rows['MemAvailable'],rows['SwapTotal']-rows['SwapFree']

def proc_identity(pid):
    p=Path('/proc')/str(pid)
    try:
        raw=(p/'stat').read_text();fields=raw[raw.rfind(')')+2:].split()
        return {'pid':pid,'start':int(fields[19]),'uid':p.stat().st_uid,'exe':str((p/'exe').resolve(strict=True)),
            'argv':(p/'cmdline').read_bytes().rstrip(b'\0').decode().split('\0'),
            'cgroup':(p/'cgroup').read_text().strip()}
    except FileNotFoundError:return None

def same_process(process,identity):
    return process.poll()is None and identity is not None and proc_identity(process.pid)==identity

def metadata():
    args=['/usr/bin/systemctl','show','--no-pager','--property=Id,LoadState,ActiveState,SubState,MainPID,InvocationID',
          'apache2.service','nginx.service','mariadb.service','php8.3-fpm.service']
    p=subprocess.run(args,capture_output=True,text=True,timeout=8)
    if p.returncode not in (0,1)or len(p.stdout)>16384:raise RuntimeError('SERVICE_METADATA_STOP')
    blocks=[dict(line.split('=',1)for line in block.splitlines()if '='in line)for block in p.stdout.strip().split('\n\n')]
    if len(blocks)!=4 or any('Id'not in b or 'InvocationID'not in b for b in blocks):raise RuntimeError('SERVICE_METADATA_STOP')
    return blocks

def unit_state():
    p=subprocess.run(['/usr/bin/systemctl','show','--no-pager','--property=LoadState,ActiveState,SubState,MainPID,InvocationID',UNIT],capture_output=True,text=True,timeout=8)
    if p.returncode not in (0,1)or len(p.stdout)>8192:raise RuntimeError('UNIT_METADATA_STOP')
    return dict(line.split('=',1)for line in p.stdout.splitlines()if '='in line)

def unit_closed(state):
    return state.get('LoadState')=='not-found' or (state.get('ActiveState')in ('inactive','failed')and state.get('SubState')in ('dead','failed')and state.get('MainPID')=='0')

def guarded_own_namespace(meta,lab):
    if os.getuid()==0 or os.stat('/proc/self/ns/net').st_ino==meta['host_network_namespace']:
        raise RuntimeError('PRIVATE_DYNAMIC_NAMESPACE_REQUIRED')
    if Path('/proc/self/cgroup').read_text().strip()!='0::/system.slice/'+UNIT:
        raise RuntimeError('OWN_CGROUP_REQUIRED')
    if not re.fullmatch('[a-f0-9]{32}',os.environ.get('INVOCATION_ID','')):
        raise RuntimeError('OWN_INVOCATION_REQUIRED')
    s=lab.lstat()
    if lab.resolve()!=lab or not stat.S_ISDIR(s.st_mode)or s.st_uid!=os.getuid()or s.st_mode&0o077:
        raise RuntimeError('PRIVATE_RUNTIME_CUSTODY_REQUIRED')
    for path in ['/var/lib/mysql','/run/mysqld','/etc/mysql','/var/www','/etc/oroconnect','/root']:
        if os.access(path,os.R_OK):raise RuntimeError('PRODUCTION_PATH_NOT_ISOLATED')

def resources(admission=False):
    cg=Path('/sys/fs/cgroup/system.slice')/UNIT
    quota,period=(int(v)for v in(cg/'cpu.max').read_text().split())
    events={k:int(v)for k,v in(line.split()for line in(cg/'memory.events').read_text().splitlines())}
    available,swap=memory();maximum=int((cg/'memory.max').read_text());used=int((cg/'memory.current').read_text())
    if not 0<quota<=period or len(os.sched_getaffinity(0))!=1:raise RuntimeError('CPU_CAP_STOP')
    if not 0<maximum<=2*GIB or int((cg/'memory.swap.max').read_text())!=0 or int((cg/'memory.swap.current').read_text())!=0:
        raise RuntimeError('MEMORY_CAP_STOP')
    if available<(4 if admission else 2)*GIB or used>maximum or any(events.get(k,-1)!=0 for k in ['max','oom','oom_kill']):
        raise RuntimeError('RESOURCE_RESERVE_STOP')
    return {'available':available,'host_swap':swap,'memory_peak':int((cg/'memory.peak').read_text()),
            'events':events,'cpu':[int(v)for v in Path('/proc/stat').read_text().splitlines()[0].split()[1:9]]}

def hot(before,after):
    diff=[b-a for a,b in zip(before,after,strict=True)];total=sum(diff)
    if any(v<0 for v in diff):raise RuntimeError('CPU_COUNTER_STOP')
    return bool(total and(sum(diff[i]for i in [0,1,2,5,6])/total>=.8 or diff[4]/total>=.1 or diff[7]/total>=.1))
