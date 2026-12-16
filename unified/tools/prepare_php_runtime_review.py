"""Prepare a readable, read-only capability probe; no remote execution/upload."""
from pathlib import Path
import ast,hashlib,json,subprocess,sys

ROOT=Path(__file__).resolve().parents[1]
OUT=ROOT/'docs/verification/php-runtime-dependencies-20261207-r1'

def main():
    if OUT.exists():raise RuntimeError('REVIEW_EXISTS_NO_OVERWRITE')
    source=(ROOT/'tools/php_runtime_requirements.py').read_text()
    body=source+'''
from pathlib import Path
import os,re,socket,stat,subprocess,sys

def trusted(path):
    result=Path(path).resolve(strict=True);metadata=result.stat()
    if not stat.S_ISREG(metadata.st_mode)or metadata.st_uid!=0 or metadata.st_mode&0o022:
        raise RuntimeError('SYSTEM_FILE_CUSTODY_STOP')
    for parent in result.parents:
        m=parent.stat()
        if m.st_uid!=0 or m.st_mode&0o022:raise RuntimeError('SYSTEM_PARENT_CUSTODY_STOP')
    return result

def command(args):
    p=subprocess.run(args,stdin=subprocess.DEVNULL,capture_output=True,timeout=10,
        env={'PATH':'/usr/sbin:/usr/bin:/sbin:/bin','LC_ALL':'C'})
    if p.returncode or p.stderr or len(p.stdout)>16384:
        raise RuntimeError('PHP_CAPABILITY_PROCESS_STOP')
    return json.loads(p.stdout)

def audit():
    if sys.platform!='linux'or os.getuid()!=0 or socket.gethostname().split('.')[0]!='srv2145834':
        raise RuntimeError('AUTHORIZED_HOST_ROOT_REQUIRED')
    if not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):
        raise RuntimeError('EXACT_ISOLATED_FLAGS_REQUIRED')
    php=str(trusted('/usr/bin/php8.3'))
    bare=command([php,'-n','-r',"echo json_encode(['version'=>PHP_VERSION_ID,'extensions'=>get_loaded_extensions(),'dir'=>ini_get('extension_dir')]);"])
    if not 80200<=bare['version']<80400:raise RuntimeError('PHP_VERSION_STOP')
    directory=Path(bare['dir'])
    if not re.fullmatch('/usr/lib/php/[0-9]{8}',str(directory)):raise RuntimeError('PHP_MODULE_DIRECTORY_STOP')
    loaded={v.lower()for v in bare['extensions']};args=[php,'-n'];modules=[];absent=[]
    for name in LOAD_ORDER:
        if name in loaded:continue
        module=directory/(name+'.so')
        if not module.is_file():absent.append(name);continue
        args+=['-d','extension='+str(trusted(module))];modules.append(name)
    args+=['-d','allow_url_fopen=0','-d','disable_functions='+','.join(DISABLED_FUNCTIONS),
        '-d','memory_limit=128M','-d','max_execution_time=10','-r',probe_code()]
    ready=command(args);problems=missing(ready)
    result={'status':'PHP_RUNTIME_CAPABILITIES_BLOCKED'if problems else'PHP_RUNTIME_CAPABILITIES_PASS_NO_DATABASE_NO_ATTEMPT',
        'php_version_id':bare['version'],'explicit_modules':modules,'module_files_absent':absent,
        'functions_checked':len(REQUIRED_FUNCTIONS),'classes_checked':len(REQUIRED_CLASSES),
        'extensions_checked':len(REQUIRED_EXTENSIONS),'missing':problems,'capabilities':ready,
        'configuration_files_changed':0,'services_started':False,'database_connections':0,
        'network_requests':0,'attempt_consumed':False}
    print(json.dumps(result,indent=2));return 0 if not problems else 1

try:code=audit()
except Exception as error:
    print(json.dumps({'status':'PHP_CAPABILITY_READONLY_STOP','safe_error':str(error)if type(error)is RuntimeError else type(error).__name__,
        'files_changed':0,'services_started':False,'database_connections':0,'attempt_consumed':False}));code=1
raise SystemExit(code)
'''
    ast.parse(body)
    bash="(\nif /usr/bin/timeout 45s /usr/bin/python3 -I -S -B - <<'ORO_PHP_CAPABILITIES_READONLY'\n"+body+"\nORO_PHP_CAPABILITIES_READONLY\nthen oro_php_exit=0; else oro_php_exit=$?; fi\nprintf 'PHP_RUNTIME_CAPABILITIES_EXIT_CODE=%s\\n' \"$oro_php_exit\"\nexit \"$oro_php_exit\"\n)\n"
    OUT.mkdir(parents=True)
    (OUT/'PHP-RUNTIME-CAPABILITIES.READONLY.COMMAND.txt').write_text(bash,encoding='utf-8',newline='\n')
    (OUT/'CAPABILITY-PROBE.py.txt').write_text(body,encoding='utf-8',newline='\n')
    (OUT/'PHP-RUNTIME-SOURCE-AUDIT.json').write_bytes((ROOT/'docs/PHP-RUNTIME-SOURCE-AUDIT.json').read_bytes())
    for name in ('php_runtime_requirements.py','audit-php-runtime.php','test_php_runtime_requirements.py','vps-native-preflight.py','test_vps_native_preflight.py','native_linux_plan.py'):
        (OUT/(name+'.txt')).write_bytes((ROOT/'tools'/name).read_bytes())
    # Negative host admission uses the identical flags; no PHP or VPS invocation.
    code=subprocess.run([sys.executable,'-I','-S','-B','-c',body],capture_output=True,text=True,timeout=10)
    if code.returncode!=1 or json.loads(code.stdout)['safe_error']!='AUTHORIZED_HOST_ROOT_REQUIRED':
        raise RuntimeError('NEGATIVE_ADMISSION_TEST_FAILED')
    (OUT/'EXACT-FLAGS-NEGATIVE.json').write_text(json.dumps({'exit_code':code.returncode,'result':json.loads(code.stdout)},indent=2)+'\n')
    print(json.dumps({'directory':str(OUT),'command_sha256':hashlib.sha256(bash.encode()).hexdigest(),'vps_requests':0,'services_started':False}))

if __name__=='__main__':main()
