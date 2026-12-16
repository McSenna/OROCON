"""Separately approved startup-only diagnostic. Never starts SQL/HTTP/models.

The pinned original common.py performs unchanged source, namespace and resource
checks. Only its in-memory expected UNIT is set to this fixed diagnostic unit;
the original campaign unit, staged files and receipts are never changed.
"""
from pathlib import Path
import hashlib,importlib.util,json,os,re,secrets,socket,stat,subprocess,sys,time

SOURCE_PIN='46fbabd9113904c18b258ba862b9009b63183b0f295a613f3b789767ecbff107'
SOURCE=Path('/opt/oroconnect-unified-acceptance-source-'+SOURCE_PIN)
UNIT='oroconnect-unified-startup-probe-20261207-r1.service'
EVIDENCE=Path('/root/oroconnect-unified-startup-probe-20261207-r1')
COMMON_PIN='7c28b47d11ac69bf4cf5739df3bc7216ee2488b411967f224e7184d78af56ba5'
STARTUP_CODES=frozenset({'ISOLATED_LINUX_REQUIRED','EXACT_ARGUMENTS_REQUIRED',
    'PLATFORM_METADATA_BOUND','SOURCE_LOCATION_PIN_REQUIRED','SOURCE_MANIFEST_PIN_REQUIRED',
    'SOURCE_FORMAT_STOP','SOURCE_PATH_STOP','SOURCE_CUSTODY_STOP',
    'PRIVATE_DYNAMIC_NAMESPACE_REQUIRED','OWN_CGROUP_REQUIRED','OWN_INVOCATION_REQUIRED',
    'PRIVATE_RUNTIME_CUSTODY_REQUIRED','PRODUCTION_PATH_NOT_ISOLATED',
    'CPU_CAP_STOP','MEMORY_CAP_STOP','RESOURCE_RESERVE_STOP'})
CONTROLLER_CODES=frozenset({'AUTHORIZED_ROOT_HOST_REQUIRED','EXACT_ISOLATED_FLAGS_REQUIRED',
    'READ_ONLY_COMMON_CUSTODY_STOP','COMMON_HASH_STOP','FOUR_GIB_REQUIRED',
    'EXISTING_DIAGNOSTIC_STATE_NO_RETRY','DIAGNOSTIC_UNIT_EXISTS','RUNTIME_ALREADY_EXISTS',
    'DIAGNOSTIC_OUTPUT_BOUND','DIAGNOSTIC_WAIT_STOP','PHASE_REQUIRED'})


def reason(error):
    if type(error)is RuntimeError and len(error.args)==1 and type(error.args[0])is str and error.args[0]in STARTUP_CODES|CONTROLLER_CODES:
        return error.args[0]
    return 'UNRECOGNIZED_FAILURE_REDACTED'


def common():
    path=SOURCE/'tools/linux-native/common.py';s=path.lstat()
    if path.resolve()!=path or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or s.st_mode&0o222:
        raise RuntimeError('READ_ONLY_COMMON_CUSTODY_STOP')
    if hashlib.sha256(path.read_bytes()).hexdigest()!=COMMON_PIN:raise RuntimeError('COMMON_HASH_STOP')
    spec=importlib.util.spec_from_file_location('startup_original_common',path)
    c=importlib.util.module_from_spec(spec);spec.loader.exec_module(c)
    c.UNIT=UNIT
    return c


def worker():
    phase='ENTRY';readability=None
    try:
        if sys.platform!='linux'or not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):
            raise RuntimeError('ISOLATED_LINUX_REQUIRED')
        phase='ARGUMENTS'
        if len(sys.argv)!=5 or sys.argv[1]!='--worker'or sys.argv[2]!='--lab-id'or not re.fullmatch('[a-f0-9]{16}',sys.argv[3])or sys.argv[4]!=SOURCE_PIN:
            raise RuntimeError('EXACT_ARGUMENTS_REQUIRED')
        phase='PLAN_AND_LAB';c=common();plan=c.load('plan');lab=Path(plan.runtime(sys.argv[3]))
        phase='SOURCE_INTEGRITY';c.source_verified(SOURCE_PIN)
        phase='PLATFORM_INPUT';raw=sys.stdin.buffer.read(16385)
        if len(raw)>16384:raise RuntimeError('PLATFORM_METADATA_BOUND')
        meta=json.loads(raw)
        phase='NAMESPACE_AND_CUSTODY'
        # Metadata booleans for fixed protected paths, never their contents.
        readability={p:os.access(p,os.R_OK)for p in ('/var/lib/mysql','/run/mysqld','/etc/mysql','/var/www','/etc/oroconnect','/root')}
        c.guarded_own_namespace(meta,lab)
        phase='RESOURCE_ADMISSION';first=c.resources(True)
        final=c.resources(False)
        print(json.dumps({'status':'STARTUP_ADMISSION_PASS_NO_DATABASE_NO_HTTP',
            'unit_invocation_id':os.environ.get('INVOCATION_ID'),'first_resources':first,
            'final_resources':final,'protected_path_readability':readability,
            'database_started':False,'http_started':False,'models_executed':0}),flush=True)
        return 0
    except Exception as error:
        identity=os.environ.get('INVOCATION_ID','')
        print(json.dumps({'status':'STARTUP_DIAGNOSTIC_STOP_NO_RETRY','phase':phase,
            'safe_reason':reason(error),'error_class':type(error).__name__ if type(error).__name__ in
                {'RuntimeError','ValueError','KeyError','TypeError','PermissionError','FileNotFoundError','JSONDecodeError'}else'OtherError',
            'unit_invocation_id':identity if re.fullmatch('[a-f0-9]{32}',identity)else None,
            'protected_path_readability':readability,'database_started':False,
            'http_started':False,'models_executed':0}),flush=True)
        return 1


def properties(plan,lab_id):
    return [{'RuntimeDirectoryPreserve=yes':'RuntimeDirectoryPreserve=no',
        'RuntimeMaxSec=1800':'RuntimeMaxSec=30','TimeoutStopSec=120':'TimeoutStopSec=10'}.get(p,p)for p in plan.properties(lab_id)]


def controller():
    if sys.platform!='linux'or os.getuid()!=0 or socket.gethostname().split('.')[0]!='srv2145834':
        raise RuntimeError('AUTHORIZED_ROOT_HOST_REQUIRED')
    if not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):
        raise RuntimeError('EXACT_ISOLATED_FLAGS_REQUIRED')
    if sys.argv[1:]!=['--execute-startup-only']:raise RuntimeError('PHASE_REQUIRED')
    c=common();c.source_verified(SOURCE_PIN);plan=c.load('plan')
    if c.memory()[0]<4*c.GIB:raise RuntimeError('FOUR_GIB_REQUIRED')
    if EVIDENCE.exists()or EVIDENCE.is_symlink():raise RuntimeError('EXISTING_DIAGNOSTIC_STATE_NO_RETRY')
    if c.unit_state().get('LoadState')!='not-found':raise RuntimeError('DIAGNOSTIC_UNIT_EXISTS')
    lab_id=secrets.token_hex(8);lab=Path(plan.runtime(lab_id))
    if lab.exists()or lab.is_symlink():raise RuntimeError('RUNTIME_ALREADY_EXISTS')
    before=c.metadata();meta={'host_network_namespace':os.stat('/proc/self/ns/net').st_ino}
    # All original resource/security properties retained. This diagnostic has no
    # application children or runtime files to retain; only its new empty runtime
    # directory is removed by systemd when this one-shot unit closes normally.
    props=properties(plan,lab_id)
    argv=['/usr/bin/systemd-run','--quiet','--wait','--pipe','--collect','--unit='+UNIT,
        *['--property='+p for p in props],'--','/usr/bin/python3','-I','-S','-B','-c',
        EXECUTION_SOURCE,'--worker','--lab-id',lab_id,SOURCE_PIN]
    EVIDENCE.mkdir(mode=0o700)
    c.exclusive(EVIDENCE/'ATTEMPT.json',{'lab_id':lab_id,'source_pin':SOURCE_PIN,
        'diagnostic_source_sha256':hashlib.sha256(EXECUTION_SOURCE.encode()).hexdigest(),
        'unit':UNIT,'automatic_retry':False,'database_started':False,'http_started':False})
    c.exclusive(EVIDENCE/'PRODUCTION-BEFORE.json',before)
    result={'status':'STOP_PRESERVE_NO_RETRY','lab_id':lab_id,'automatic_retry':False}
    try:
        with (EVIDENCE/'UNIT-OUTPUT.txt').open('xb')as out:
            os.chmod(EVIDENCE/'UNIT-OUTPUT.txt',0o600)
            process=subprocess.Popen(argv,stdin=subprocess.PIPE,stdout=out,stderr=subprocess.STDOUT,
                env={'PATH':'/usr/sbin:/usr/bin:/sbin:/bin','LC_ALL':'C','SYSTEMD_PAGER':''})
            process.stdin.write(json.dumps(meta).encode());process.stdin.close()
            due=time.monotonic()+45
            while process.poll()is None:
                if (EVIDENCE/'UNIT-OUTPUT.txt').stat().st_size>65536:raise RuntimeError('DIAGNOSTIC_OUTPUT_BOUND')
                if time.monotonic()>=due:raise RuntimeError('DIAGNOSTIC_WAIT_STOP')
                time.sleep(.1)
        output=(EVIDENCE/'UNIT-OUTPUT.txt').read_bytes()
        if len(output)>65536:raise RuntimeError('DIAGNOSTIC_OUTPUT_BOUND')
        state=c.unit_state();after=c.metadata();closed=c.unit_closed(state)
        c.exclusive(EVIDENCE/'PRODUCTION-AFTER.json',after)
        events=[json.loads(line)for line in output.decode().splitlines()if line.startswith('{')]
        okay=(process.returncode==0 and closed and before==after and not lab.exists()and
            len(events)==1 and events[0].get('status')=='STARTUP_ADMISSION_PASS_NO_DATABASE_NO_HTTP')
        result.update(status='PASS'if okay else'STOP_PRESERVE_NO_RETRY',worker=events,
            supervisor_exit_code=process.returncode)
        result.update(unit_closed=closed,production_service_generations_unchanged=before==after,
            runtime_absent=not lab.exists(),launcher_output=output.decode())
    except Exception as error:result['safe_reason']=reason(error)
    c.exclusive(EVIDENCE/'RESULT.json',result)
    print(json.dumps(result),flush=True)
    print('STARTUP_PROBE_CLOSED_NO_DATABASE_NO_HTTP'if result['status']=='PASS'else'STARTUP_PROBE_STOP_PRESERVE_NO_RETRY')
    return 0 if result['status']=='PASS'else 1


EXECUTION_SOURCE=globals().get('EXECUTION_SOURCE','') # Set by the pinned wrapper.
if __name__=='__main__':
    try:code=worker()if len(sys.argv)>1 and sys.argv[1]=='--worker'else controller()
    except Exception as error:
        print(json.dumps({'status':'STARTUP_PROBE_STOP_NO_RETRY','safe_reason':reason(error)}));code=1
    raise SystemExit(code)
