"""Reviewed production recovery preparation. Never runs by import.

Root administrator, dedicated transient service, hidden TTY input. No application
release, production restore, migration, model, mail or remote API operation.
"""
from pathlib import Path
import getpass,hashlib,hmac,json,os,re,signal,socket,stat,subprocess,sys,threading,time,warnings

GIB=1024**3
ROOT=Path('/root/oroconnect-backups/official-upgrade-20261208-r3-restore-s1')
BACKUP_ROOT=Path('/root/oroconnect-backups/official-upgrade-20261208-r3')
BACKUP_SOURCE_PIN='344d15ba078b8f1fb534549dc09cd5ac2d84dfb98e36077cc48ae9a2cab3f8b7'
BACKUP_SCHEMA_PIN='45f7c1c2e8693bff5607a797f477b4feca5e4f538bd91d3b690acb6c7a888a58'
BACKUP_ARTIFACT_PINS={'database.sql.gz.gpg':('e6ee1e9dd7a6a1f653a4041b1b83f71830e0636b9aac71af75f75a4b6eca2ae4',97985),'application.tar.gz.gpg':('eab1b09b6a2cac0b0052939ba7acacdd2dd5b7d922fb2787d101c3054370e3c8',34213860)}
DATABASE='oro_live_v2'
HOST='srv2145834'
GENERATIONS={'apache2.service':'e87ce5eebe58490480805501aba4456d','mariadb.service':'7c8c6540be9f48a3a8b59f347c1eceb6'}
PINS={'/etc/oroconnect/load-production.php':'c9636bcbf7b70c29927ab7cfc38a1b6a999d02a2840e5eb120ad807495899efc',
      '/etc/oroconnect/production.env':'b6608293f280ef8cad235fe49b900aad32e7021ab6dd8194fb2fc7c2b11906bd'}
TABLES=tuple('admin_action_audit_logs admin_alert_reads admin_login_otps announcements appointments appointment_announcements appointment_settings barangay_officials business_clearance_details complaints document_requests document_request_status_log document_types face_verification_logs notification_logs ocr_logs password_recovery_audit password_reset_otps rate_limit_events registration_email_otps registration_submissions residents resident_field_history scheduled_notifications users user_notifications verification_review_logs verification_timelines'.split())
ARCHIVE_PATHS=('etc/apache2','etc/php/8.3','etc/mysql','etc/oroconnect','etc/letsencrypt','etc/systemd/system','var/www/oroconnect')
REVIEWED_NULL_MASKS=('/etc/systemd/system/multipathd.service','/etc/systemd/system/ModemManager')
TOOLS=('/usr/bin/mariadb','/usr/bin/mariadb-dump','/usr/bin/mariadb-admin','/usr/bin/mariadb-install-db',
       '/usr/sbin/mariadbd','/usr/bin/tar','/usr/bin/gzip','/usr/bin/gpg','/usr/bin/gpgconf','/usr/bin/gpg-agent','/usr/bin/systemd-run')

class Stop(RuntimeError):pass

def sha(path):
    h=hashlib.sha256()
    with Path(path).open('rb') as stream:
        for b in iter(lambda:stream.read(1048576),b''):h.update(b)
    return h.hexdigest()

def custody(path,directory=False,private=False):
    p=Path(path);s=p.lstat()
    if p.resolve()!=p or s.st_uid!=0 or s.st_mode&0o022:raise Stop('ROOT_CANONICAL_CUSTODY_REQUIRED')
    if directory:
        if not stat.S_ISDIR(s.st_mode):raise Stop('DIRECTORY_REQUIRED')
    elif not stat.S_ISREG(s.st_mode) or s.st_nlink!=1:raise Stop('SINGLE_REGULAR_FILE_REQUIRED')
    if private and stat.S_IMODE(s.st_mode)!=(0o700 if directory else 0o600):raise Stop('PRIVATE_MODE_REQUIRED')
    return p

def saved(name,value):
    p=ROOT/name
    with p.open('x',encoding='utf-8') as f:
        os.chmod(p,0o600);json.dump(value,f,separators=(',',':'),allow_nan=False);f.write('\n');f.flush();os.fsync(f.fileno())

def command(args,timeout=5):
    p=subprocess.run(args,stdin=subprocess.DEVNULL,capture_output=True,timeout=timeout)
    if p.returncode:raise Stop('METADATA_COMMAND_EXIT_'+str(p.returncode))
    if len(p.stdout)>1048576:raise Stop('METADATA_OUTPUT_BOUND')
    return p.stdout

def services():
    result={}
    for service,pin in GENERATIONS.items():
        out=command(['/usr/bin/systemctl','show',service,'--property=InvocationID,ActiveState','--no-pager']).decode('ascii')
        v=dict(x.split('=',1)for x in out.splitlines()if '='in x)
        if v.get('ActiveState')!='active' or v.get('InvocationID')!=pin:raise Stop('PRODUCTION_GENERATION_CHANGED')
        result[service]=v
    return result

def unit_state(unit):
    p=subprocess.run(['/usr/bin/systemctl','show',unit,'--property=LoadState,ActiveState,SubState','--no-pager'],
        stdin=subprocess.DEVNULL,capture_output=True,text=True,timeout=5)
    v=dict(x.split('=',1)for x in p.stdout.splitlines()if '='in x)
    # A collected transient service is expected to be absent; do not turn that
    # normal terminal state into the old CGROUP_DISAPPEARED failure.
    if p.returncode not in(0,1,4)or'LoadState'not in v:raise Stop('RECOVERY_UNIT_METADATA_UNCONFIRMED')
    if p.returncode and v['LoadState']!='not-found':raise Stop('RECOVERY_UNIT_METADATA_UNCONFIRMED')
    return v

def memory():
    v={x.split(':',1)[0]:int(x.split()[1])*1024 for x in Path('/proc/meminfo').read_text().splitlines()if x.startswith(('MemAvailable:','SwapTotal:','SwapFree:'))}
    return v['MemAvailable'],v['SwapTotal']-v['SwapFree']

def preflight():
    if sys.platform!='linux' or os.geteuid()!=0 or os.uname().nodename.split('.')[0]!=HOST:raise Stop('EXPECTED_ADMINISTRATOR_HOST_REQUIRED')
    if not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):raise Stop('EXACT_ISOLATED_PYTHON_FLAGS_REQUIRED')
    custody(ROOT.parent,True,True)
    for name,pin in PINS.items():
        custody(name)
        if sha(name)!=pin:raise Stop('PRODUCTION_CONFIGURATION_GENERATION_CHANGED')
    for name in TOOLS:
        if not Path(name).is_file() or not os.access(name,os.X_OK):raise Stop('REQUIRED_EXECUTABLE_UNAVAILABLE_'+Path(name).name)
    if memory()[0]<4*GIB:raise Stop('FOUR_GIB_AVAILABLE_REQUIRED')
    if os.statvfs(ROOT.parent).f_bavail*os.statvfs(ROOT.parent).f_frsize<12*GIB:raise Stop('TWELVE_GIB_FREE_DISK_REQUIRED')
    # Existing ciphertext/closure only; no new production backup or archive walk.
    receipt()
    for old_mode in ('backup','restore'):
        old_unit=unit_state('oroconnect-official-recovery-'+old_mode+'-20261208-r3.service')
        if old_unit.get('LoadState')!='not-found' and old_unit.get('ActiveState')not in('inactive','failed'):raise Stop('ORIGINAL_SOURCE_UNIT_NOT_CLOSED')
    return services()

def resource_sample(mode):
    unit='oroconnect-official-recovery-'+mode+'-20261208-r3-restore-s1.service'
    rel=next(x.split(':',2)[2]for x in Path('/proc/self/cgroup').read_text().splitlines()if x.startswith('0::'))
    if rel!='/system.slice/'+unit:raise Stop('EXACT_RECOVERY_UNIT_REQUIRED')
    cg=Path('/sys/fs/cgroup')/rel.lstrip('/')
    quota,period=(int(v)for v in (cg/'cpu.max').read_text().split())
    maximum=int((cg/'memory.max').read_text());swap_max=int((cg/'memory.swap.max').read_text());swap=int((cg/'memory.swap.current').read_text())
    events={k:int(v)for k,v in (x.split()for x in (cg/'memory.events').read_text().splitlines())}
    if len(os.sched_getaffinity(0))!=1 or not 0<quota<=period:raise Stop('ONE_CPU_CAP_REQUIRED')
    if not 0<maximum<=2*GIB or swap_max!=0 or swap or any(events.get(k,-1)!=0 for k in ('max','oom','oom_kill')):raise Stop('MEMORY_OR_SWAP_LIMIT_STOP')
    available,host_swap=memory()
    return {'available':available,'host_swap':host_swap,'peak':int((cg/'memory.peak').read_text()),'swap':swap,'events':events,
            'memory_max':maximum,'swap_max':swap_max,'cpu_quota':quota,'cpu_period':period,'affinity_count':len(os.sched_getaffinity(0)),
            'available_disk':os.statvfs(ROOT.parent).f_bavail*os.statvfs(ROOT.parent).f_frsize,
            'cpu':[int(v)for v in Path('/proc/stat').read_text().splitlines()[0].split()[1:9]]}

def network_admission():
    # Socket creation only: no packet or connection is attempted.
    for family in(socket.AF_INET,socket.AF_INET6):
        try:probe=socket.socket(family,socket.SOCK_STREAM)
        except OSError:continue
        probe.close();raise Stop('NETWORK_FAMILY_RESTRICTION_NOT_ENFORCED')

def pressure(before,after):
    d=[b-a for a,b in zip(before,after)]
    if len(d)!=8 or any(x<0 for x in d):raise Stop('HOST_CPU_COUNTER_INVALID')
    total=sum(d)
    return bool(total and (sum(d[i]for i in (0,1,2,5,6))/total>=.8 or d[4]/total>=.1 or d[7]/total>=.1))

class Monitor:
    def __init__(self,mode):
        self.mode=mode;self.first=resource_sample(mode);self.last=self.first;self.stop=threading.Event();self.reason=None
        if self.first['available']<4*GIB:raise Stop('FOUR_GIB_AVAILABLE_REQUIRED')
        self.thread=threading.Thread(target=self.watch,daemon=True)
    def watch(self):
        hot=0;started=time.monotonic()
        while not self.stop.wait(2):
            try:
                current=resource_sample(self.mode)
                if current['available']<2*GIB:raise Stop('TWO_GIB_RESERVE_LOST')
                if current['available_disk']<4*GIB:raise Stop('FOUR_GIB_DISK_RESERVE_LOST')
                if current['host_swap']>self.first['host_swap']:raise Stop('HOST_SWAP_INCREASED')
                hot=hot+1 if pressure(self.last['cpu'],current['cpu'])else 0
                if hot>=3:raise Stop('SUSTAINED_PRODUCTION_PRESSURE')
                if time.monotonic()-started>900:raise Stop('RECOVERY_DEADLINE')
                self.last=current
            except Exception as e:
                self.reason=str(e)if isinstance(e,Stop)else 'RESOURCE_SAMPLING_FAILED'
                # Signal this exact current worker so even hidden terminal input
                # is interrupted; never signal a searched PID, port or service.
                os.kill(os.getpid(),signal.SIGTERM);return
    def __enter__(self):self.thread.start();return self
    def __exit__(self,*_):self.stop.set();self.thread.join(3)

def phrase(confirm=False):
    if not sys.stdin.isatty():raise Stop('HIDDEN_TERMINAL_INPUT_REQUIRED')
    with warnings.catch_warnings():
        warnings.simplefilter('error',getpass.GetPassWarning)
        text=getpass.getpass('SAME original backup passphrase (20-256 UTF-8 bytes; hidden): ')
        if not text.isprintable():raise Stop('BACKUP_PASSPHRASE_CONTROL_CHARACTER')
        value=text.encode('utf-8')
        if not 20<=len(value)<=256 or b'\n'in value or b'\r'in value:raise Stop('BACKUP_PASSPHRASE_LENGTH_REQUIRED')
        if confirm and not hmac.compare_digest(value,getpass.getpass('Confirm backup passphrase (hidden): ').encode('utf-8')):raise Stop('BACKUP_PASSPHRASE_CONFIRMATION_MISMATCH')
    return bytearray(value)

def gpg(password,decrypt=False,source=None):
    args=['/usr/bin/gpg','--no-options','--homedir',str(ROOT/'gnupg'),'--batch','--pinentry-mode','loopback','--no-symkey-cache','--passphrase-fd','3']
    args+=['--decrypt',str(source)]if decrypt else['--symmetric','--cipher-algo','AES256','--compress-algo','none','--s2k-mode','3','--s2k-digest-algo','SHA512']
    return args,password

def pipeline(stages,output=None,input_bytes=None,deadline=600):
    """No shell; plaintext only travels through pipes/private RAM. No retries."""
    children=[];previous=None;dest=None;started=time.monotonic();diagnostics=[]
    try:
        dest=Path(output).open('xb')if output else open(os.devnull,'wb')
        if output:os.chmod(output,0o600)
        for index,stage in enumerate(stages):
            args,password=stage if isinstance(stage,tuple)else(stage,None)
            read_fd=None
            if password is not None:
                read_fd,write_fd=os.pipe();os.write(write_fd,password+b'\n');os.close(write_fd)
                args=list(args);args[args.index('--passphrase-fd')+1]=str(read_fd)
            try:
                child=subprocess.Popen(args,stdin=previous if previous else(subprocess.PIPE if input_bytes is not None else subprocess.DEVNULL),
                    stdout=dest if index==len(stages)-1 else subprocess.PIPE,stderr=subprocess.PIPE,
                    pass_fds=()if read_fd is None else(read_fd,),shell=False)
            finally:
                if read_fd is not None:os.close(read_fd)
            if previous:previous.close()
            children.append(child);previous=child.stdout if index<len(stages)-1 else None
            os.set_blocking(child.stderr.fileno(),False);diagnostics.append(bytearray())
            if index==0 and input_bytes is not None:child.stdin.write(input_bytes);child.stdin.close()
        while any(p.poll()is None for p in children):
            if time.monotonic()-started>deadline:raise Stop('PIPELINE_DEADLINE')
            for i,p in enumerate(children):
                chunk=p.stderr.read(65536)
                if chunk:
                    if len(diagnostics[i])+len(chunk)>1048576:raise Stop('DIAGNOSTIC_OUTPUT_BOUND')
                    diagnostics[i].extend(chunk)
            time.sleep(.05)
        for i,p in enumerate(children):
            tail=p.stderr.read()or b'';diagnostics[i].extend(tail)
        failed=[(i,p.returncode)for i,p in enumerate(children)if p.returncode]
        if failed:
            codes=[]
            for raw in diagnostics:
                codes.extend(x.decode('ascii')for x in re.findall(rb'ERROR\s+([0-9]{3,5})(?:\s|\()',raw))
            raise Stop('PIPELINE_EXIT_'+str(failed[0][0])+'_'+str(failed[0][1])+('_SQL_'+codes[0]if codes else''))
    finally:
        if previous:previous.close()
        for child in children:
            if child.poll()is None:child.terminate()
        for child in children:
            if child.poll()is None:
                try:child.wait(timeout=5)
                except subprocess.TimeoutExpired:pass # Exact transient unit owns remaining children. No force kill.
            child.stderr.close()
        if dest:
            if output:dest.flush();os.fsync(dest.fileno())
            dest.close()

def private_gpg_scope():
    agent=Path(command(['/usr/bin/gpgconf','--homedir',str(ROOT/'gnupg'),'--list-dirs','agent-socket']).decode('utf-8','strict').strip())
    if not agent.is_absolute()or not agent.resolve().is_relative_to((ROOT/'gnupg').resolve()):raise Stop('PRIVATE_GPG_SOCKET_SCOPE_REQUIRED')
    return True

def crypto_preflight():
    """Real GPG, fictional bytes only, before any production dump or hidden input."""
    private_gpg_scope()
    payload=b'FICTIONAL RECOVERY CRYPTO CHECK; NO RESIDENT RECORDS OR CREDENTIALS.\n'
    key=bytearray(b'FICTIONAL-NONSECRET-PREFLIGHT-PASSPHRASE')
    path=ROOT/'crypto-synthetic.gpg'
    pipeline([gpg(key)],path,input_bytes=payload,deadline=30)
    verifier=['/usr/bin/python3','-I','-S','-B','-c',
        "import hashlib,sys; data=sys.stdin.buffer.read(4096);sys.exit(0 if hashlib.sha256(data).hexdigest()=='"+hashlib.sha256(payload).hexdigest()+"' else 1)"]
    pipeline([gpg(key,True,path),verifier],deadline=30)
    wrong=bytearray(b'FICTIONAL-INCORRECT-PREFLIGHT-PASSPHRASE')
    try:pipeline([gpg(wrong,True,path),verifier],deadline=30)
    except Stop as e:
        if not str(e).startswith('PIPELINE_EXIT_0_'):raise
    else:raise Stop('GPG_INCORRECT_PASSPHRASE_NOT_REJECTED')
    damaged=ROOT/'crypto-corrupted.gpg';raw=bytearray(path.read_bytes())
    if len(raw)<32:raise Stop('GPG_PREFLIGHT_CIPHERTEXT_INVALID')
    raw[-5]^=1
    with damaged.open('xb')as stream:os.chmod(damaged,0o600);stream.write(raw)
    try:pipeline([gpg(key,True,damaged),verifier],deadline=30)
    except Stop as e:
        if not str(e).startswith('PIPELINE_EXIT_0_'):raise
    else:raise Stop('GPG_CIPHERTEXT_INTEGRITY_NOT_ENFORCED')
    saved('CRYPTO-PREFLIGHT.json',{'status':'PASS','fictional_bytes_only':True,'real_GPG_round_trip':True,
        'wrong_fixture_passphrase_rejected':True,'corrupted_ciphertext_rejected':True,'production_records_read':0})
    print('RECOVERY_GPG_SYNTHETIC_PREFLIGHT_PASS_BEFORE_PRIVATE_INPUT_OR_DATABASE_DUMP',flush=True)

def client(socket=None):
    args=['/usr/bin/mariadb','--no-defaults','--protocol=socket','--user=root','--skip-password','--batch','--skip-column-names','--connect-timeout=3','--local-infile=0','--default-character-set=utf8mb4']
    return args+(['--socket='+str(socket)]if socket else['--host=localhost'])

def schema(socket=None):
    queries=["SELECT 'T',TABLE_NAME,ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA='oro_live_v2' ORDER BY TABLE_NAME",
        "SELECT 'C',TABLE_NAME,ORDINAL_POSITION,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COALESCE(HEX(COLUMN_DEFAULT),'-'),EXTRA,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='oro_live_v2' ORDER BY TABLE_NAME,ORDINAL_POSITION",
        "SELECT 'I',TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,COALESCE(SUB_PART,0) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='oro_live_v2' ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX",
        "SELECT 'F',TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,REFERENCED_TABLE_SCHEMA,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='oro_live_v2' AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION",
        "SELECT 'G',TRIGGER_NAME,EVENT_OBJECT_TABLE,EVENT_MANIPULATION,ACTION_TIMING,SHA2(ACTION_STATEMENT,256) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='oro_live_v2' ORDER BY TRIGGER_NAME",
        "SELECT 'R',TABLE_NAME,CONSTRAINT_NAME,UPDATE_RULE,DELETE_RULE,REFERENCED_TABLE_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA='oro_live_v2' ORDER BY TABLE_NAME,CONSTRAINT_NAME",
        "SELECT 'K',TABLE_NAME,CONSTRAINT_NAME,SHA2(CHECK_CLAUSE,256) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA='oro_live_v2' ORDER BY TABLE_NAME,CONSTRAINT_NAME",
        "SELECT 'P',ROUTINE_NAME,ROUTINE_TYPE,SHA2(ROUTINE_DEFINITION,256),SQL_MODE FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA='oro_live_v2' ORDER BY ROUTINE_NAME",
        "SELECT 'E',EVENT_NAME,SHA2(EVENT_DEFINITION,256),STATUS FROM information_schema.EVENTS WHERE EVENT_SCHEMA='oro_live_v2' ORDER BY EVENT_NAME"]
    raw=command(client(socket)+['--execute=START TRANSACTION READ ONLY; '+';'.join(queries)+';ROLLBACK;'],15)
    rows=[line.split('\t')for line in raw.decode('utf-8','strict').splitlines()]
    tables=[x[1]for x in rows if x[0]=='T']
    if set(tables)!=set(TABLES)or any(x[2]!='InnoDB'for x in rows if x[0]=='T'):raise Stop('EXPECTED_28_INNODB_TABLES_REQUIRED')
    return hashlib.sha256(raw).hexdigest()

def reviewed_systemd_mask(item,target):
    # Preserve only these two inspected root-owned masks as symlink metadata.
    # Never archive /dev/null or broaden the external-file backup scope.
    if item.as_posix()not in REVIEWED_NULL_MASKS or target!=Path('/dev/null'):return False
    s=item.lstat()
    if not stat.S_ISLNK(s.st_mode)or s.st_uid!=0 or s.st_gid!=0 or s.st_nlink!=1 or os.readlink(item)!='/dev/null':
        raise Stop('REVIEWED_SYSTEMD_MASK_CUSTODY_REQUIRED')
    for parent in (Path('/'),Path('/etc'),Path('/etc/systemd'),Path('/etc/systemd/system'),Path('/dev')):
        custody(parent,True)
    null=Path('/dev/null');s=null.lstat()
    if null.resolve()!=null or not stat.S_ISCHR(s.st_mode)or s.st_uid!=0 or s.st_gid!=0 or stat.S_IMODE(s.st_mode)!=0o666 or os.major(s.st_rdev)!=1 or os.minor(s.st_rdev)!=3:
        raise Stop('EXPECTED_NULL_DEVICE_CUSTODY_REQUIRED')
    return True

def archive_scope():
    roots=[Path('/')/p for p in ARCHIVE_PATHS]
    for root in roots:
        if not root.is_dir()or root.resolve()!=root:raise Stop('CANONICAL_BACKUP_SOURCE_DIRECTORY_REQUIRED')
        for folder,dirs,files in os.walk(root,followlinks=False):
            for name in dirs+files:
                item=Path(folder)/name
                if item.is_symlink():
                    target=item.resolve()
                    if not any(target==p or target.is_relative_to(p)for p in roots):
                        if reviewed_systemd_mask(item,target):continue
                        # Standard service-enable links retain their link metadata;
                        # distro unit files remain existing OS package dependencies.
                        packaged_unit=any(target.is_relative_to(p)for p in(Path('/usr/lib/systemd/system'),Path('/lib/systemd/system')))
                        if packaged_unit:
                            s=target.stat()
                            if stat.S_ISREG(s.st_mode)and s.st_uid==0 and not s.st_mode&0o022:continue
                        raise Stop('EXTERNAL_BACKUP_SYMLINK_REVIEW_REQUIRED')

def backup(password):
    archive_scope();before=schema()
    database=ROOT/'database.sql.gz.gpg';application=ROOT/'application.tar.gz.gpg'
    dump=['/usr/bin/mariadb-dump','--no-defaults','--protocol=socket','--host=localhost','--user=root','--skip-password',
        '--single-transaction','--quick','--skip-lock-tables','--skip-add-locks','--hex-blob','--routines','--events','--triggers',
        '--default-character-set=utf8mb4','--tz-utc','--skip-dump-date',DATABASE]
    pipeline([dump,['/usr/bin/gzip','-1'],gpg(password)],database)
    pipeline([['/usr/bin/tar','--acls','--xattrs','--numeric-owner','--one-file-system','-C','/','-czf','-',*ARCHIVE_PATHS],gpg(password)],application)
    # Authenticated decryption + gzip/tar integrity, without plaintext disk copies.
    pipeline([gpg(password,True,database),['/usr/bin/gzip','-t']])
    pipeline([gpg(password,True,application),['/usr/bin/tar','-tzf','-']])
    if before!=schema():raise Stop('PRODUCTION_SCHEMA_CHANGED_DURING_BACKUP')
    return {'schema_sha256':before,'artifacts':{p.name:{'sha256':sha(p),'bytes':p.stat().st_size}for p in(database,application)},
        'encryption_integrity_verified':True,'restoration_verified':False,'live_writes_paused':False,
        'cross_database_file_snapshot_atomicity':'NOT_ESTABLISHED; FINAL_SWITCH_REQUIRES_WRITE_WINDOW_AND_FINAL_BACKUP'}

def receipt():
    custody(BACKUP_ROOT,True,True)
    original=custody(BACKUP_ROOT/'worker.py')
    if stat.S_IMODE(original.stat().st_mode)!=0o400 or sha(original)!=BACKUP_SOURCE_PIN:raise Stop('ORIGINAL_BACKUP_SOURCE_PIN_REQUIRED')
    p=custody(BACKUP_ROOT/'BACKUP-RESULT.json',private=True);v=json.loads(p.read_text())
    if v.get('status')!='PASS' or v.get('mode')!='backup' or v.get('database')!=DATABASE or v.get('details',{}).get('schema_sha256')!=BACKUP_SCHEMA_PIN:raise Stop('SUCCESSFUL_PINNED_BACKUP_RECEIPT_REQUIRED')
    closure=json.loads(custody(BACKUP_ROOT/'BACKUP-CLOSURE.json',private=True).read_text())
    if closure.get('status')!='PASS' or closure.get('mode')!='backup' or closure.get('unit_closed')is not True or closure.get('production_generations_unchanged')is not True:raise Stop('BACKUP_CLOSURE_REQUIRED')
    failed=json.loads(custody(BACKUP_ROOT/'RESTORE-RESULT.json',private=True).read_text())
    closed=json.loads(custody(BACKUP_ROOT/'RESTORE-CLOSURE.json',private=True).read_text())
    if failed.get('database')!=DATABASE or failed.get('mode')!='restore' or failed.get('status')!='FAIL_PRESERVE_NO_RETRY' or failed.get('phase')!='HIDDEN_INPUT' or failed.get('safe_reason')!='BACKUP_PASSPHRASE_LENGTH_REQUIRED':raise Stop('ORIGINAL_PRE_DECRYPTION_FAILURE_REQUIRED')
    if closed.get('status')!='FAIL_PRESERVE_NO_RETRY' or closed.get('mode')!='restore' or closed.get('unit_closed')is not True or closed.get('production_generations_unchanged')is not True or closed.get('private_restore_runtime_empty_after_unit')is not True:raise Stop('ORIGINAL_RESTORE_CLOSURE_REQUIRED')
    runtime=custody(BACKUP_ROOT/'restore-runtime',True,True)
    if any(runtime.iterdir()):raise Stop('ORIGINAL_PRIVATE_RUNTIME_NOT_EMPTY')
    for name,(pin,size)in BACKUP_ARTIFACT_PINS.items():
        p=custody(BACKUP_ROOT/name,private=True)
        recorded=v['details']['artifacts'].get(name,{})
        if recorded.get('sha256')!=pin or recorded.get('bytes')!=size or p.stat().st_size!=size or sha(p)!=pin:raise Stop('PINNED_ENCRYPTED_BACKUP_MISMATCH')
    return v

def restore(password):
    record=receipt()
    # Confirm this privately entered phrase before starting the disposable DB.
    pipeline([gpg(password,True,BACKUP_ROOT/'database.sql.gz.gpg'),['/usr/bin/gzip','-t']])
    runtime=ROOT/'restore-runtime';custody(runtime,True,True)
    if any(runtime.iterdir()):raise Stop('EMPTY_PRIVATE_RESTORE_RUNTIME_REQUIRED')
    mount=[x.split()for x in Path('/proc/self/mountinfo').read_text().splitlines()]
    if not any(x[4]==str(runtime)and x[x.index('-')+1]=='tmpfs'for x in mount):raise Stop('RAM_ONLY_RESTORE_FILESYSTEM_REQUIRED')
    data=runtime/'data';data.mkdir(mode=0o700);tmp=runtime/'tmp';tmp.mkdir(mode=0o700)
    socket=runtime/'db.sock';pidfile=runtime/'db.pid'
    pipeline([['/usr/bin/mariadb-install-db','--no-defaults','--datadir='+str(data),'--auth-root-authentication-method=normal','--skip-test-db','--skip-name-resolve','--user=root']])
    args=['/usr/sbin/mariadbd','--no-defaults','--user=root','--datadir='+str(data),'--socket='+str(socket),'--pid-file='+str(pidfile),
        '--skip-networking','--skip-name-resolve','--skip-log-bin','--event-scheduler=OFF','--local-infile=0','--general-log=0','--slow-query-log=0',
        '--innodb-buffer-pool-size=64M','--innodb-log-file-size=16M','--default-time-zone=+00:00','--tmpdir='+str(tmp),'--secure-file-priv='+str(tmp),'--log-error='+str(runtime/'database-error.log')]
    server=None;closed=False;identity_verified=False
    try:
        with (runtime/'database-console.log').open('xb') as log:
            server=subprocess.Popen(args,stdin=subprocess.DEVNULL,stdout=log,stderr=log)
        due=time.monotonic()+45
        while not socket.exists():
            if server.poll()is not None:raise Stop('PRIVATE_RESTORE_DATABASE_START_EXIT_'+str(server.returncode))
            if time.monotonic()>due:raise Stop('PRIVATE_RESTORE_DATABASE_START_TIMEOUT')
            time.sleep(.2)
        # The private socket is mandatory in every restore client command. Never fallback.
        identity=command(client(socket)+['--execute=SELECT @@datadir,@@socket,@@skip_networking,@@event_scheduler;']).decode().strip().split('\t')
        if len(identity)!=4 or Path(identity[0]).resolve()!=data.resolve() or identity[1]!=str(socket) or identity[2]!='1' or identity[3]!='OFF':raise Stop('RESTORE_INSTANCE_IDENTITY_MISMATCH')
        identity_verified=True
        command(client(socket)+["--execute=CREATE DATABASE oro_live_v2 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"])
        pipeline([gpg(password,True,BACKUP_ROOT/'database.sql.gz.gpg'),['/usr/bin/gzip','-dc'],client(socket)+['--database='+DATABASE]])
        if schema(socket)!=record['details']['schema_sha256']:raise Stop('RESTORED_SCHEMA_FINGERPRINT_MISMATCH')
        counts={}
        for table in TABLES:
            raw=command(client(socket)+['--database='+DATABASE,'--execute=SELECT COUNT(*) FROM `'+table+'`;']).strip()
            if not re.fullmatch(rb'[0-9]+',raw):raise Stop('RESTORED_NUMERICAL_COUNT_REQUIRED')
            counts[table]=int(raw)
        checks=command(client(socket)+['--database='+DATABASE,'--execute=CHECK TABLE '+','.join('`'+t+'`'for t in TABLES)+' QUICK;'],60).decode().splitlines()
        if len(checks)!=len(TABLES)or any(not x.endswith('\tstatus\tOK')for x in checks):raise Stop('RESTORED_TABLE_CHECK_FAILED')
        command(['/usr/bin/mariadb-admin','--no-defaults','--protocol=socket','--socket='+str(socket),'--user=root','--skip-password','shutdown'],15)
        server.wait(timeout=20);closed=server.returncode==0
        if not closed or socket.exists():raise Stop('PRIVATE_RESTORE_DATABASE_CLOSURE_UNCONFIRMED')
        # File archive is checked as an archive; never extracted over production.
        pipeline([gpg(password,True,BACKUP_ROOT/'application.tar.gz.gpg'),['/usr/bin/tar','-tzf','-']])
        return {'database_restore_verified':True,'schema_fingerprint_matches':True,'restored_row_counts':counts,
            'counts_compared_to_current_live_writes':False,'table_integrity_checks':len(checks),'private_mysqladmin_exit_code':0,
            'private_database_stopped':True,'plaintext_restore_location':'PRIVATE_UNIT_TMPFS_ONLY',
            'application_archive_integrity_verified':True,'application_configuration_restore_rehearsal':'NOT_EXECUTED; NO_PRODUCTION_OVERWRITE'}
    finally:
        if server is not None and server.poll()is None:
            if identity_verified:
                try:
                    command(['/usr/bin/mariadb-admin','--no-defaults','--protocol=socket','--socket='+str(socket),'--user=root','--skip-password','shutdown'],15)
                    server.wait(timeout=15)
                except (Stop,subprocess.SubprocessError):pass
        if server is not None and server.poll()is None:
            # Only the exact Popen child; no PID/port search, force kill or main-service operation.
            server.terminate()
            try:server.wait(timeout=15)
            except subprocess.TimeoutExpired:pass

def properties(mode):
    if mode!='restore':raise Stop('SUPPLEMENTAL_RESTORE_ONLY_MODE_REQUIRED')
    cpu=min(os.sched_getaffinity(0))
    result=['Type=exec','User=root','Group=root','CPUQuota=100%','CPUAffinity='+str(cpu),'MemoryMax=2G','MemorySwapMax=0',
        'MemoryAccounting=yes','TasksMax=96','UMask=0077','Nice=10','IOWeight=10','RuntimeMaxSec=1000','TimeoutStopSec=30',
        'KillMode=control-group','SendSIGKILL=no','LimitCORE=0','NoNewPrivileges=yes','PrivateTmp=yes','PrivateDevices=yes',
        'ProtectSystem=strict','ProtectHome=read-only','ReadWritePaths='+str(ROOT),'ProtectKernelTunables=yes',
        'ProtectKernelModules=yes','ProtectKernelLogs=yes','ProtectControlGroups=yes','RestrictAddressFamilies=AF_UNIX',
        'IPAddressDeny=any','RestrictNamespaces=yes','InaccessiblePaths=-/run/user']
    if mode=='restore':
        result+=['TemporaryFileSystem='+str(ROOT/'restore-runtime')+':rw,size=1280M,mode=0700',
            'InaccessiblePaths=-/run/user -/var/lib/mysql -/run/mysqld -/var/run/mysqld /etc/oroconnect /var/www/oroconnect',
            'BindReadOnlyPaths='+' '.join([str(BACKUP_ROOT/n)for n in('database.sql.gz.gpg','application.tar.gz.gpg','BACKUP-RESULT.json','BACKUP-CLOSURE.json','RESTORE-RESULT.json','RESTORE-CLOSURE.json','worker.py')]+[str(ROOT/'worker.py')])]
    return result

def launch(mode):
    if mode!='restore':raise Stop('SUPPLEMENTAL_RESTORE_ONLY_MODE_REQUIRED')
    before=preflight();custody(ROOT,True,True)
    custody(ROOT/'gnupg',True,True)
    runtime=custody(ROOT/'restore-runtime',True,True)
    if any(runtime.iterdir()):raise Stop('PRESERVE_EXISTING_PRIVATE_RUNTIME_STATE')
    source=custody(ROOT/'worker.py')
    if stat.S_IMODE(source.stat().st_mode)!=0o400:raise Stop('IMMUTABLE_REVIEWED_SOURCE_REQUIRED')
    # Each phase has its own exclusive receipt. No consumed stage is reused.
    for name in(mode.upper()+'-LAUNCH.json',mode.upper()+'-ATTEMPT.json',mode.upper()+'-RESULT.json',mode.upper()+'-CLOSURE.json'):
        if os.path.lexists(ROOT/name):raise Stop('PREVIOUS_ATTEMPT_PRESENT_NO_RETRY')
    if mode=='restore':receipt()
    unit='oroconnect-official-recovery-'+mode+'-20261208-r3-restore-s1.service'
    if unit_state(unit).get('LoadState')!='not-found':raise Stop('EXCLUSIVE_RECOVERY_UNIT_REQUIRED')
    argv=['/usr/bin/systemd-run','--quiet','--pty','--wait','--collect','--expand-environment=no','--unit='+unit]
    for prop in properties(mode):argv+=['--property='+prop]
    argv+=['/usr/bin/python3','-I','-S','-B',str(source),mode]
    saved(mode.upper()+'-LAUNCH.json',{'unit':unit,'source_sha256':sha(source),'resource_limits':properties(mode),'automatic_retry':False})
    with open('/dev/tty','r+b',buffering=0)as tty:
        process=subprocess.run(argv,stdin=tty,stdout=tty,stderr=tty,timeout=1100)
    # Expected cgroup teardown is normal. Use saved worker outcome + service exit,
    # not a heartbeat or a disappearing cgroup as success/failure evidence.
    after_unit=unit_state(unit)
    closed=after_unit.get('LoadState')=='not-found' or after_unit.get('ActiveState')in('inactive','failed')
    outcome=None
    if (ROOT/(mode.upper()+'-RESULT.json')).is_file():outcome=json.loads(custody(ROOT/(mode.upper()+'-RESULT.json'),private=True).read_text())
    generations=services()==before
    runtime=custody(ROOT/'restore-runtime',True,True)
    runtime_empty=not any(runtime.iterdir())
    complete=process.returncode==0 and closed and generations and runtime_empty and outcome is not None and outcome.get('status')=='PASS'
    summary={'status':'PASS'if complete else'FAIL_PRESERVE_NO_RETRY','mode':mode,'systemd_run_exit_code':process.returncode,'unit_closed':closed,
        'production_generations_unchanged':generations,'private_restore_runtime_empty_after_unit':runtime_empty,
        'backup_artifacts_preserved':True,'production_restore_executed':False,'deployment_executed':False,'automatic_retry':False}
    saved(mode.upper()+'-CLOSURE.json',summary);print(json.dumps(summary),flush=True)
    if complete:print('SUPPLEMENTAL_'+mode.upper()+'_CLOSED_ORIGINAL_BACKUP_AND_PRODUCTION_PRESERVED',flush=True)
    return 0 if complete else 1

def main():
    if sys.argv[1:]==['--check-only']:
        preflight();print('PRODUCTION_RECOVERY_PREFLIGHT_PASS_NO_BACKUP_NO_ATTEMPT');return 0
    if sys.argv[1:]==['--launch-restore']:return launch('restore')
    if sys.argv[1:]!=['restore']:raise Stop('SUPPLEMENTAL_RESTORE_ONLY_MODE_REQUIRED')
    mode=sys.argv[1];phase='ADMISSION';password=None;monitor=None;details={};status='FAIL_PRESERVE_NO_RETRY';reason=None;agent_allowed=False
    try:
        if sys.platform!='linux' or os.geteuid()!=0 or os.uname().nodename.split('.')[0]!=HOST:raise Stop('EXPECTED_ADMINISTRATOR_HOST_REQUIRED')
        if not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):raise Stop('EXACT_ISOLATED_PYTHON_FLAGS_REQUIRED')
        custody(ROOT,True,True)
        custody(ROOT/'gnupg',True,True)
        invocation=os.environ.get('INVOCATION_ID','')
        if not re.fullmatch('[a-f0-9]{32}',invocation):raise Stop('NATIVE_SERVICE_INVOCATION_REQUIRED')
        network_admission()
        agent_allowed=private_gpg_scope()
        def stopped(*_):raise Stop('OWNED_RECOVERY_UNIT_STOP_REQUESTED')
        signal.signal(signal.SIGTERM,stopped)
        saved(mode.upper()+'-ATTEMPT.json',{'mode':mode,'database':DATABASE,'invocation_id':invocation,'automatic_retry':False,'source_sha256':sha(__file__)})
        with Monitor(mode) as monitor:
            phase='SYNTHETIC_GPG_PREFLIGHT';crypto_preflight()
            phase='HIDDEN_INPUT';password=phrase(mode=='backup')
            phase='BACKUP'if mode=='backup'else'RAM_ONLY_RESTORATION'
            details=backup(password)if mode=='backup'else restore(password)
            phase='FINAL_RESOURCE_SAMPLE';monitor.last=resource_sample(mode)
            if monitor.reason:raise Stop(monitor.reason)
        status='PASS';phase='CLOSED_WORKER'
    except (Exception,KeyboardInterrupt)as error:
        reason=monitor.reason if monitor and monitor.reason else(str(error)if isinstance(error,Stop)else type(error).__name__)
    finally:
        if password is not None:
            for i in range(len(password)):password[i]=0
        # Only a dedicated private GPG home; never the administrator's normal agent.
        home=ROOT/'gnupg'
        if agent_allowed and home.is_dir()and home.resolve()==home:
            try:
                cleanup=subprocess.run(['/usr/bin/gpgconf','--homedir',str(home),'--kill','gpg-agent'],stdin=subprocess.DEVNULL,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,timeout=8)
                if cleanup.returncode:status='FAIL_PRESERVE_NO_RETRY';reason=reason or'PRIVATE_GPG_AGENT_CLOSURE_UNCONFIRMED'
            except subprocess.SubprocessError:status='FAIL_PRESERVE_NO_RETRY';reason=reason or'PRIVATE_GPG_AGENT_CLOSURE_UNCONFIRMED'
    result={'status':status,'mode':mode,'database':DATABASE,'phase':phase,'safe_reason':reason,'details':details,
        'resource_sample':None if monitor is None else monitor.last,'production_restore_executed':False,'application_release_executed':False,
        'credentials_printed':False,'automatic_retry':False}
    saved(mode.upper()+'-RESULT.json',result);print(json.dumps(result,allow_nan=False),flush=True)
    if status=='PASS':print('OFFICIAL_'+mode.upper()+'_WORKER_PASS_NOT_DEPLOYED',flush=True)
    return 0 if status=='PASS'else 1

if __name__=='__main__':
    try:raise SystemExit(main())
    except Exception as error:
        print(json.dumps({'status':'RECOVERY_STOP_PRESERVE_NO_RETRY','safe_reason':str(error)if isinstance(error,Stop)else type(error).__name__}),flush=True)
        raise SystemExit(1)
