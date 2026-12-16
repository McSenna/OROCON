"""Exclusive root custodian. Separate --execute approval is mandatory."""
from pathlib import Path
import importlib.util,json,os,re,secrets,signal,socket,stat,subprocess,sys,time
spec=importlib.util.spec_from_file_location('oro_common',Path(__file__).with_name('common.py'))
c=importlib.util.module_from_spec(spec);spec.loader.exec_module(c)
EVIDENCE=Path('/root/oroconnect-unified-acceptance-20261207-r1')

def driver_receipt(lab):
    path=lab/'RESULT.json'
    if not path.exists():return None
    s=path.lstat()
    if path.resolve()!=path or not stat.S_ISREG(s.st_mode)or s.st_nlink!=1 or s.st_size>2097152:
        raise RuntimeError('DRIVER_RECEIPT_CUSTODY_STOP')
    return json.loads(path.read_text())

def members():
    found=[]
    for p in Path('/proc').iterdir():
        if not p.name.isdecimal():continue
        try:
            if(p/'cgroup').read_text().strip()=='0::/system.slice/'+c.UNIT:found.append(int(p.name))
        except FileNotFoundError:continue
    return found

def platform_metadata():
    probe=c.load('probe');available,swap=c.memory()
    if available<4*c.GIB:raise RuntimeError('FOUR_GIB_REQUIRED')
    for path in probe.BINS.values():probe.trusted(path)
    php=probe.php_probe()
    # Existing GD worker resolves PHP_BINDIR/php. Admit only the same ABI as the
    # selected php8.3; never change host alternatives to make the test pass.
    if probe.trusted('/usr/bin/php')!=probe.trusted('/usr/bin/php8.3'):
        raise RuntimeError('PRIVATE_IMAGE_DECODER_PHP_ABI_REVIEW_REQUIRED')
    directory=probe.bounded_command(['/usr/bin/php8.3','-n','-r',"echo ini_get('extension_dir');"])
    if not re.fullmatch('/usr/lib/php/[0-9]{8}',directory):raise RuntimeError('PHP_MODULE_DIRECTORY_REQUIRED')
    version=probe.bounded_command(['/usr/sbin/mariadbd','--no-defaults','--version'])
    if not re.search(r'\b10\.11\.14\b',version):raise RuntimeError('MARIADB_REVIEWED_VERSION_REQUIRED')
    tesseract=probe.bounded_command(['/usr/bin/tesseract','--version']).splitlines()[0]
    if not re.search(r'\b5\.3\.4\b',tesseract):raise RuntimeError('TESSERACT_REVIEWED_VERSION_REQUIRED')
    systemd=probe.bounded_command(['/usr/bin/systemd-run','--version']).splitlines()[0]
    if not re.search(r'\b255\b',systemd):raise RuntimeError('SYSTEMD_REVIEWED_VERSION_REQUIRED')
    font=next((probe.trusted(p)for p in probe.FONTS if Path(p).is_file()),None)
    if font is None:raise RuntimeError('SYNTHETIC_FONT_REQUIRED')
    disk=os.statvfs('/opt')
    if disk.f_bavail*disk.f_frsize<2*c.GIB:raise RuntimeError('DISPOSABLE_DISK_HEADROOM_REQUIRED')
    if not Path('/sys/fs/cgroup/cgroup.controllers').is_file():raise RuntimeError('CGROUP_V2_REQUIRED')
    return {'available_bytes':available,'host_swap':swap,'host_network_namespace':os.stat('/proc/self/ns/net').st_ino,
        'php':php,'php_directory':directory,'font':{'path':str(font),'sha256':c.sha(font)},
        'mariadb_version':version,'tesseract_version':tesseract,'systemd_version':systemd}

def signal_own(invocation,kind):
    state=c.unit_state()
    if not invocation or state.get('InvocationID')!=invocation:raise RuntimeError('UNIT_INVOCATION_CUSTODY_STOP')
    p=subprocess.run(['/usr/bin/systemctl','kill','--kill-whom=main','--signal='+kind,c.UNIT],capture_output=True,timeout=10)
    if p.returncode:raise RuntimeError('OWN_UNIT_SIGNAL_UNCONFIRMED')

def handoff(invocation,lab):
    current=c.unit_state();mainpid=int(current.get('MainPID','0'))
    if current.get('InvocationID')!=invocation or members()!=[mainpid]:raise RuntimeError('OWNED_CHILD_CLOSURE_UNCONFIRMED')
    identity=c.proc_identity(mainpid)
    if not identity or identity['uid']==0 or str(c.ROOT/'tools/linux-native/guard.py')not in identity['argv']:raise RuntimeError('GUARD_IDENTITY_STOP')
    ls=lab.lstat()
    if lab.resolve()!=lab or not stat.S_ISDIR(ls.st_mode)or ls.st_uid!=identity['uid']or ls.st_mode&0o077:
        raise RuntimeError('RETAINED_RUNTIME_CUSTODY_STOP')
    os.chown(lab,0,0);os.chmod(lab,0o700)
    c.exclusive(EVIDENCE/'CUSTODY.json',{'unit_invocation_id':invocation,'runtime':str(lab),'owner_uid':0,'mode':'0700'})
    signal_own(invocation,'SIGUSR1')

def cleanup(plan):
    # Separate, single-use compensation after an interrupted/failed owner run.
    attempt=json.loads((EVIDENCE/'ATTEMPT.json').read_text());saved=json.loads((EVIDENCE/'UNIT.json').read_text())
    invocation=saved['InvocationID'];lab=Path(plan.runtime(attempt['lab_id']))
    c.exclusive(EVIDENCE/'CLEANUP-ATTEMPT.json',{'unit_invocation_id':invocation,'automatic_retry':False})
    result={'status':'STOP_PRESERVE_STATE','unit_invocation_id':invocation}
    try:
        state=c.unit_state()
        if not c.unit_closed(state):
            if state.get('InvocationID')!=invocation:raise RuntimeError('UNIT_GENERATION_CHANGED')
            text=(EVIDENCE/'UNIT-OUTPUT.txt').read_text()
            if 'NATIVE_LINUX_READY_FOR_CUSTODY_HANDOFF\n'not in text:signal_own(invocation,'SIGTERM')
            end=time.monotonic()+330
            while 'NATIVE_LINUX_READY_FOR_CUSTODY_HANDOFF\n'not in(EVIDENCE/'UNIT-OUTPUT.txt').read_text():
                if time.monotonic()>=end:raise RuntimeError('GRACEFUL_CLEANUP_UNCONFIRMED')
                time.sleep(.5)
            if lab.stat().st_uid==0:
                custody=json.loads((EVIDENCE/'CUSTODY.json').read_text())
                if custody.get('unit_invocation_id')!=invocation or custody.get('runtime')!=str(lab)or members()!=[int(c.unit_state().get('MainPID','0'))]:raise RuntimeError('CUSTODY_PROOF_REQUIRED')
                signal_own(invocation,'SIGUSR1')
            else:handoff(invocation,lab)
            end=time.monotonic()+15
            while not c.unit_closed(c.unit_state())or members():
                if time.monotonic()>=end:raise RuntimeError('UNIT_CLOSURE_UNCONFIRMED')
                time.sleep(.2)
        if members()or lab.stat().st_uid!=0 or lab.stat().st_mode&0o077:raise RuntimeError('PRIVATE_CLOSURE_UNCONFIRMED')
        before=json.loads((EVIDENCE/'PRODUCTION-BEFORE.json').read_text())
        if c.metadata()!=before:raise RuntimeError('PRODUCTION_GENERATION_CHANGED')
        result['status']='GRACEFUL_CLOSURE_VERIFIED_EVIDENCE_PRESERVED'
    except Exception as e:result['safe_error']=type(e).__name__
    c.exclusive(EVIDENCE/'CLEANUP-RESULT.json',result);print(json.dumps(result))
    return 0 if result['status']=='GRACEFUL_CLOSURE_VERIFIED_EVIDENCE_PRESERVED'else 1

def main():
    if sys.platform!='linux' or os.getuid()!=0 or socket.gethostname().split('.')[0]!='srv2145834':raise RuntimeError('AUTHORIZED_ROOT_HOST_REQUIRED')
    if not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):raise RuntimeError('EXACT_ISOLATED_FLAGS_REQUIRED')
    if len(sys.argv)!=4 or sys.argv[1]not in ('--check-only','--execute','--readback','--cleanup')or sys.argv[2]!='--source-pin':raise RuntimeError('EXACT_APPROVED_MODE_REQUIRED')
    pin=sys.argv[3];count=c.source_verified(pin);plan=c.load('plan')
    if sys.argv[1]=='--readback':
        values={}
        for name in ['ATTEMPT.json','PLATFORM.json','UNIT.json','RESULT.json','CAMPAIGN-RESULT.json','CUSTODY.json','CLEANUP-ATTEMPT.json','CLEANUP-RESULT.json']:
            path=EVIDENCE/name
            if not path.exists():values[name]={'present':False};continue
            s=path.lstat()
            if path.resolve()!=path or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or s.st_mode&0o077 or s.st_size>2097152:raise RuntimeError('RECEIPT_CUSTODY_STOP')
            values[name]=json.loads(path.read_text())
        print(json.dumps(values));print('LINUX_NATIVE_SAVED_EVIDENCE_READ_ONLY');return 0
    if sys.argv[1]=='--cleanup':return cleanup(plan)
    rootstat=c.ROOT.lstat()
    if rootstat.st_uid!=0 or rootstat.st_mode&0o222:raise RuntimeError('SOURCE_ROOT_CUSTODY_REQUIRED')
    if EVIDENCE.exists()or EVIDENCE.is_symlink():raise RuntimeError('ATTEMPT_ALREADY_RESERVED_NO_RETRY')
    if c.unit_state().get('LoadState')!='not-found'or members():raise RuntimeError('OWN_UNIT_ALREADY_EXISTS')
    meta=platform_metadata();before=c.metadata()
    if sys.argv[1]=='--check-only':
        print(json.dumps({'status':'LINUX_NATIVE_CHECK_PASS_NO_DATABASE_NO_ATTEMPT','source_entries':count,'available_memory_bytes':meta['available_bytes'],'services_started':False}));return 0
    if not sys.stdin.isatty():raise RuntimeError('OWNER_INTERACTIVE_ROOT_CONSOLE_REQUIRED')
    lab_id=secrets.token_hex(8);lab=Path(plan.runtime(lab_id))
    if lab.exists()or lab.is_symlink():raise RuntimeError('RUNTIME_TARGET_EXISTS')
    EVIDENCE.mkdir(mode=0o700)
    c.exclusive(EVIDENCE/'ATTEMPT.json',{'source_pin':pin,'lab_id':lab_id,'operation':'ONE_SYNTHETIC_NATIVE_CAMPAIGN','automatic_retry':False})
    c.exclusive(EVIDENCE/'PLATFORM.json',meta);c.exclusive(EVIDENCE/'PRODUCTION-BEFORE.json',before)
    argv=plan.unit_command(lab_id,pin)
    argv[argv.index(str(c.ROOT/'tools/registration-native-linux.py'))]=str(c.ROOT/'tools/linux-native/guard.py')
    result={'status':'STOP_PRESERVE_STATE','lab_id':lab_id,'source_pin':pin,'force_kill':False,'automatic_retry':False}
    invocation=None;handed=False;p=None;due=time.monotonic()+1900
    try:
        with(EVIDENCE/'UNIT-OUTPUT.txt').open('xb')as output:
            os.chmod(EVIDENCE/'UNIT-OUTPUT.txt',0o600)
            p=subprocess.Popen(argv,stdin=subprocess.PIPE,stdout=output,stderr=subprocess.STDOUT,
                env={'PATH':'/usr/sbin:/usr/bin:/sbin:/bin','LC_ALL':'C','SYSTEMD_PAGER':''})
            p.stdin.write(json.dumps(meta).encode());p.stdin.close()
            while p.poll()is None:
                state=c.unit_state()
                if invocation is None and re.fullmatch('[a-f0-9]{32}',state.get('InvocationID','')):
                    invocation=state['InvocationID'];c.exclusive(EVIDENCE/'UNIT.json',state)
                file=EVIDENCE/'UNIT-OUTPUT.txt'
                if file.stat().st_size>2097152:raise RuntimeError('UNIT_OUTPUT_BOUND')
                text=file.read_text(errors='strict')
                if not handed and 'NATIVE_LINUX_READY_FOR_CUSTODY_HANDOFF\n'in text:
                    handoff(invocation,lab);handed=True
                if time.monotonic()>=due:raise RuntimeError('OWNER_COMMAND_DEADLINE')
                time.sleep(.5)
        state=c.unit_state();after=c.metadata()
        c.exclusive(EVIDENCE/'PRODUCTION-AFTER.json',after)
        text=(EVIDENCE/'UNIT-OUTPUT.txt').read_text()
        guard=[json.loads(line.split(' ',1)[1])for line in text.splitlines()if line.startswith('NATIVE_LINUX_GUARD_RESULT ')]
        driver=driver_receipt(lab)if handed else None
        if driver:c.exclusive(EVIDENCE/'CAMPAIGN-RESULT.json',driver)
        passed=(p.returncode==0 and handed and c.unit_closed(state)and not members()and before==after
            and len(guard)==1 and guard[0]['status']=='PASS'and guard[0]['worker_exit_code']==0
            and driver is not None and driver['status']=='PASS'and driver['owned_processes_absent'])
        result.update(status='PASS'if passed else'STOP_PRESERVE_STATE',unit_closed=c.unit_closed(state)and not members(),
            custody_handoff_verified=handed,production_service_generations_unchanged=before==after,
            unit_invocation_id=invocation,supervisor_exit_code=p.returncode,guard=guard)
    except BaseException as e:
        result['safe_error']=type(e).__name__;result['unit_invocation_id']=invocation
        # An interrupted owner console cancels only the captured invocation's
        # guardian; it requests driver finally/mysqladmin, never force-kills SQL.
        if p is not None and p.poll()is None and invocation:
            try:signal_own(invocation,'SIGTERM')
            except Exception:result['cleanup']='OWNER_INVOCATION_REVIEW_REQUIRED'
        result['cleanup']='OWNER_READ_ONLY_CLOSURE_REVIEW_REQUIRED'
    finally:
        c.exclusive(EVIDENCE/'RESULT.json',result)
        print(json.dumps({'status':result['status'],'lab_id':lab_id,'evidence':str(EVIDENCE),
            'unit_closed':result.get('unit_closed',False),'automatic_retry':False}))
    if result['status']=='PASS':print('LINUX_NATIVE_CAMPAIGN_PASS_CLOSED_SYNTHETIC_ONLY')
    else:print('LINUX_NATIVE_STOP_PRESERVE_STATE_NO_RETRY')
    return 0 if result['status']=='PASS'else 1

if __name__=='__main__':
    try:code=main()
    except BaseException as e:
        print(json.dumps({'status':'LINUX_NATIVE_STOP_NO_RETRY','error_class':type(e).__name__}));code=1
    raise SystemExit(code)
