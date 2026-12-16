"""Proposed Linux native-acceptance metadata probe. No launch/install/DB/network.

Run only after separate owner approval in the existing VPS root console, using
python3 -I -S -B. Never imports the application, old launchers or model packages.
"""
from pathlib import Path
import hashlib,json,os,platform,runpy,socket,stat,subprocess,sys,time

HOST='srv2145834'
GIB=1024**3
PHP_REQUIREMENTS=runpy.run_path(str(Path(__file__).with_name('php_runtime_requirements.py')))
REQUIRED=PHP_REQUIREMENTS['REQUIRED_EXTENSIONS']
LOAD_ORDER=PHP_REQUIREMENTS['LOAD_ORDER']
BINS={'php':'/usr/bin/php8.3','database':'/usr/sbin/mariadbd',
      'initialize':'/usr/bin/mariadb-install-db','client':'/usr/bin/mariadb',
      'shutdown':'/usr/bin/mariadb-admin',
      'systemd_run':'/usr/bin/systemd-run','systemctl':'/usr/bin/systemctl',
      'tesseract':'/usr/bin/tesseract'}
FONTS=('/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
       '/usr/share/fonts/truetype/liberation2/LiberationSans-Regular.ttf')

def memory_values(raw):
    values={}
    for line in raw.splitlines():
        key,_,rest=line.partition(':')
        if key in ('MemAvailable','SwapTotal','SwapFree'):
            parts=rest.split()
            if len(parts)!=2 or parts[1]!='kB' or not parts[0].isdigit():
                raise RuntimeError('MEMORY_METADATA_INVALID')
            values[key]=int(parts[0])*1024
    if set(values)!={'MemAvailable','SwapTotal','SwapFree'}:
        raise RuntimeError('MEMORY_METADATA_INVALID')
    return {'available_bytes':values['MemAvailable'],
            'host_swap_used_bytes':values['SwapTotal']-values['SwapFree']}

def admission(memory):
    # Preserve the laptop's 512MiB floor; VPS admission is deliberately stricter,
    # matching the previously approved 4GiB admission/2GiB reserve design.
    return memory['available_bytes']>=4*GIB

def cpu_values(raw):
    parts=raw.splitlines()[0].split()
    if len(parts)<9 or parts[0]!='cpu':raise RuntimeError('CPU_METADATA_INVALID')
    values=[int(n)for n in parts[1:9]]
    if any(n<0 for n in values):raise RuntimeError('CPU_METADATA_INVALID')
    return values

def pressure(a,b):
    diff=[y-x for x,y in zip(a,b,strict=True)]
    if any(v<0 for v in diff)or not sum(diff):raise RuntimeError('CPU_METADATA_INVALID')
    total=sum(diff)
    return {'busy_fraction':sum(diff[i]for i in (0,1,2,5,6))/total,
            'iowait_fraction':diff[4]/total,'steal_fraction':diff[7]/total}

def trusted(path):
    p=Path(path);resolved=p.resolve(strict=True);s=resolved.stat()
    if not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_mode&0o022:
        raise RuntimeError('SYSTEM_BINARY_CUSTODY_UNCONFIRMED')
    for parent in resolved.parents:
        ps=parent.stat()
        if ps.st_uid!=0 or ps.st_mode&0o022:
            raise RuntimeError('SYSTEM_BINARY_CUSTODY_UNCONFIRMED')
    return resolved

def bounded_command(args,allowed=(0,)):
    # Callers use fixed argv below. No URL, database client invocation without
    # --version, shell=True, environment credential forwarding or configuration.
    p=subprocess.run(args,stdin=subprocess.DEVNULL,capture_output=True,timeout=8,
        env={'PATH':'/usr/sbin:/usr/bin:/sbin:/bin','LC_ALL':'C','SYSTEMD_PAGER':''})
    if len(p.stdout)>16384 or len(p.stderr)>8192 or p.returncode not in allowed:
        raise RuntimeError('METADATA_COMMAND_UNCONFIRMED')
    return p.stdout.decode('utf-8','strict').strip()

def php_probe():
    binary=str(trusted(BINS['php']))
    bare=json.loads(bounded_command([binary,'-n','-r',
        "echo json_encode(['version'=>PHP_VERSION_ID,'extensions'=>get_loaded_extensions(),'dir'=>ini_get('extension_dir')]);"]))
    if not 80200<=bare['version']<80400:
        raise RuntimeError('PHP_VERSION_REQUIRES_COMPATIBILITY_REVIEW')
    directory=Path(bare['dir'])
    if not directory.is_absolute()or not directory.is_dir():
        raise RuntimeError('PHP_EXTENSION_DIRECTORY_UNCONFIRMED')
    args=[binary,'-n'];loaded={s.lower()for s in bare['extensions']};modules=[];unavailable=[]
    for name in LOAD_ORDER:
        if name in loaded:continue
        candidate=directory/(name+'.so')
        if not candidate.is_file():unavailable.append(name);continue
        module=trusted(candidate)
        args+=['-d','extension='+str(module)];modules.append(name)
    args+=['-d','allow_url_fopen=0','-d','disable_functions='+','.join(PHP_REQUIREMENTS['DISABLED_FUNCTIONS']),
        '-d','memory_limit=128M','-d','max_execution_time=10']
    probe=PHP_REQUIREMENTS['probe_code']()
    ready=json.loads(bounded_command([*args,'-r',probe]))
    problems=PHP_REQUIREMENTS['missing'](ready)
    if problems:
        print(json.dumps({'status':'PHP_CAPABILITIES_BLOCKED_NO_DATABASE_NO_ATTEMPT',
            'missing':problems,'module_files_absent':unavailable,'services_started':False,'database_connections':0}))
        raise RuntimeError('PHP_NATIVE_EXTENSIONS_REQUIRED')
    return {'version_id':bare['version'],'explicit_modules':modules,'ready':ready,
        'capability_contract':PHP_REQUIREMENTS['VERSION'],'functions_checked':len(PHP_REQUIREMENTS['REQUIRED_FUNCTIONS']),
        'classes_checked':len(PHP_REQUIREMENTS['REQUIRED_CLASSES'])}

def main():
    if sys.argv[1:]or platform.system()!='Linux' or os.getuid()!=0 \
        or socket.gethostname().split('.')[0]!=HOST:
        raise RuntimeError('AUTHORIZED_HOST_ROOT_METADATA_ONLY')
    if not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):
        raise RuntimeError('EXACT_ISOLATED_FLAGS_REQUIRED')
    mem=memory_values(Path('/proc/meminfo').read_text(encoding='ascii'))
    result={'schema':'oroconnect.vps-native-preflight.v1','host':HOST,
        'memory':mem,'minimum_available_bytes':4*GIB,'runtime_reserve_bytes':2*GIB,
        'services_started':False,'files_written':0,'database_connections':0,
        'outbound_requests':0,'old_lab_reused':False,'attempt_consumed':False}
    if not admission(mem):
        result.update(status='BLOCKED_NOT_STARTED',blocker='FOUR_GIB_REQUIRED')
        print(json.dumps(result));return 78
    result['system_binaries']={key:str(trusted(path))for key,path in BINS.items()}
    result['cgroup_v2']=Path('/sys/fs/cgroup/cgroup.controllers').is_file()
    if not result['cgroup_v2']:raise RuntimeError('CGROUP_V2_REQUIRED')
    result['php']=php_probe()
    result['mariadb_version']=bounded_command([BINS['database'],'--no-defaults','--version'])
    result['tesseract_version']=bounded_command([BINS['tesseract'],'--version']).splitlines()[0]
    result['systemd_version']=bounded_command([BINS['systemd_run'],'--version']).splitlines()[0]
    fonts=[trusted(p)for p in FONTS if Path(p).is_file()]
    if not fonts:raise RuntimeError('SYNTHETIC_FONT_REQUIRED_NO_INSTALL')
    result['synthetic_font']={'path':str(fonts[0]),'sha256':hashlib.sha256(fonts[0].read_bytes()).hexdigest()}
    disk=os.statvfs('/opt');result['disk_available_bytes']=disk.f_bavail*disk.f_frsize
    if result['disk_available_bytes']<2*GIB:raise RuntimeError('DISPOSABLE_DISK_HEADROOM_REQUIRED')
    before=cpu_values(Path('/proc/stat').read_text());time.sleep(2)
    result['cpu']=pressure(before,cpu_values(Path('/proc/stat').read_text()))
    result['services_metadata']=bounded_command([BINS['systemctl'],'show','--no-pager',
        '--property=Id,LoadState,ActiveState,SubState,MainPID,InvocationID',
        'apache2.service','nginx.service','mariadb.service','php8.3-fpm.service'],allowed=(0,1))
    if sum(line.startswith('Id=')for line in result['services_metadata'].splitlines())!=4 \
        or sum(line.startswith('LoadState=')for line in result['services_metadata'].splitlines())!=4:
        raise RuntimeError('PRODUCTION_SERVICE_METADATA_UNCONFIRMED')
    hot=result['cpu']
    if hot['busy_fraction']>=.8 or hot['iowait_fraction']>=.1 or hot['steal_fraction']>=.1:
        result.update(status='BLOCKED_NOT_STARTED',blocker='HOST_PRESSURE')
        print(json.dumps(result));return 78
    result['status']='METADATA_READY_LINUX_CAMPAIGN_NOT_AUTHORIZED_OR_EXECUTED'
    result['namespace_enforcement']='NOT_TESTED_NO_UNIT_STARTED'
    print(json.dumps(result));return 0

if __name__=='__main__':
    try:code=main()
    except Exception as e:
        print(json.dumps({'status':'STOP_NO_CHANGES','safe_error':str(e)if type(e)is RuntimeError else type(e).__name__,
            'services_started':False,'files_written':0,'database_connections':0,'attempt_consumed':False}));code=1
    raise SystemExit(code)
