"""Disposable Linux MariaDB/PHP driver. Requires its admitted private systemd unit."""
from pathlib import Path
import importlib.util,json,os,secrets,signal,socket,subprocess,sys,time
spec=importlib.util.spec_from_file_location('oro_common',Path(__file__).with_name('common.py'))
c=importlib.util.module_from_spec(spec);spec.loader.exec_module(c)

class Cancelled(BaseException):pass

def main():
    if sys.platform!='linux' or not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):raise RuntimeError('ISOLATED_LINUX_REQUIRED')
    import pwd
    if len(sys.argv)!=5 or sys.argv[1]!='--lab-id'or sys.argv[3]!='--source-pin':raise RuntimeError('EXACT_ARGUMENTS_REQUIRED')
    plan=c.load('plan');lab=Path(plan.runtime(sys.argv[2]));c.source_verified(sys.argv[4])
    raw=sys.stdin.buffer.read(16385)
    if len(raw)>16384:raise RuntimeError('PLATFORM_METADATA_BOUND')
    meta=json.loads(raw);c.guarded_own_namespace(meta,lab)
    if list(lab.iterdir()):raise RuntimeError('EXCLUSIVE_EMPTY_RUNTIME_REQUIRED')
    os.umask(0o077);cleaning=False
    def cancel(*_):
        if not cleaning:raise Cancelled()
    signal.signal(signal.SIGTERM,cancel);signal.signal(signal.SIGINT,cancel)
    for name in ['fixtures','scratch','raw','inbox','private-images','sessions','dispatch-quota','pdf-scratch']:(lab/name).mkdir(mode=0o700)
    c.exclusive(lab/'ATTEMPT.json',{'lab_id':sys.argv[2],'unit_invocation_id':os.environ['INVOCATION_ID'],'source_pin':sys.argv[4],'synthetic_only':True})
    password=secrets.token_hex(32);stop_password=secrets.token_hex(32);setup=secrets.token_hex(32)
    config=plan.configuration(sys.argv[2],password,secrets.token_hex(32),setup,meta['font']['path'],meta['font']['sha256'])
    c.exclusive(lab/'configuration.json',config)
    for name in ['identity.key','metadata.key']:
        fd=os.open(lab/name,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600)
        with os.fdopen(fd,'wb')as f:f.write(secrets.token_bytes(32))
    env=plan.application_environment(sys.argv[2],setup);base=['/usr/bin/php8.3',*plan.php_flags(meta['php_directory'],meta['php']['explicit_modules'],sys.argv[2])]
    tracked=[];db=web=None;provisioned=False;deadline=time.monotonic()+plan.TESTING_SECONDS;counts_seen=0
    report={'status':'FAIL_PRESERVE_STATE','lab_id':sys.argv[2],'source_pin':sys.argv[4],'unit_invocation_id':os.environ['INVOCATION_ID'],'force_kill':False,'automatic_retry':False,'synthetic_only':True}
    def spawn(argv,label,stdin=False):
        log=(lab/(label+'.log')).open('xb')
        try:p=subprocess.Popen(argv,stdin=subprocess.PIPE if stdin else subprocess.DEVNULL,stdout=log,stderr=log,cwd=c.ROOT,env=env)
        finally:log.close()
        ident=c.proc_identity(p.pid);tracked.append((p,ident,label))
        if ident is None and p.poll()is None:raise RuntimeError('CHILD_IDENTITY_REQUIRED')
        return p,ident
    def wait(p,seconds):
        end=min(deadline,time.monotonic()+seconds)
        while p.poll()is None:
            if time.monotonic()>=end:raise RuntimeError('NATIVE_COMMAND_DEADLINE')
            time.sleep(.05)
        return p.returncode
    def command(argv,label,seconds=90,stdin=None):
        p,_=spawn(argv,label,stdin is not None)
        if stdin is not None:p.stdin.write(stdin);p.stdin.close()
        if wait(p,seconds):raise RuntimeError('NATIVE_COMMAND_FAILED')
        file=lab/(label+'.log')
        if file.stat().st_size>1048576:raise RuntimeError('NATIVE_OUTPUT_BOUND')
        return file.read_text()
    def write_config():
        # This instance's existing private file only; never global configuration.
        with(lab/'configuration.json').open('r+',encoding='utf-8')as f:
            json.dump(config,f);f.truncate();f.flush();os.fsync(f.fileno())
    def php(mode,*args):
        nonlocal counts_seen
        result=command([*base,str(c.ROOT/'tools/registration-native.php'),mode,*args],'php-'+secrets.token_hex(6)).strip()
        if mode=='counts':
            values=json.loads(result);counts_seen+=1;c.exclusive(lab/('COUNTS-'+str(counts_seen).zfill(2)+'.json'),values)
            if counts_seen==1 and(values['users']!=3 or any(values[k]!=0 for k in ['registration_intakes','registration_intake_revisions','registration_intake_evidence','registration_intake_operations','registration_kyc_attempts'])):
                raise RuntimeError('INITIAL_COUNTS_STOP')
        return result
    def race(intake,attempt,modes):
        key=secrets.token_hex(8);directory=lab/('race-'+key);directory.mkdir(mode=0o700);c.exclusive(directory/'request.json',attempt);workers=[]
        for tag,mode in zip(['a','b'],modes,strict=True):
            p,_=spawn([*base,str(c.ROOT/'tools/registration-native.php'),mode,intake,tag,key],'race-'+key+'-'+tag);workers.append(p)
        end=min(deadline,time.monotonic()+15)
        while not all((directory/('READY-'+tag)).is_file()for tag in ['a','b']):
            if time.monotonic()>=end or any(p.poll()is not None for p in workers):raise RuntimeError('NATIVE_BARRIER_FAILED')
            time.sleep(.02)
        with(directory/'GO').open('x')as f:f.write('GO')
        return [wait(p,30)for p in workers]
    try:
        for port in [plan.DB_PORT,plan.HTTP_PORT]:
            with socket.socket()as s:s.bind(('127.0.0.1',port))
        dynamic=plan.account(pwd.getpwuid(os.getuid()).pw_name)
        command(plan.initialize(sys.argv[2],dynamic),'initialize')
        db,db_identity=spawn(plan.daemon(sys.argv[2]),'database')
        end=min(deadline,time.monotonic()+45)
        while not(lab/'database.sock').exists():
            if time.monotonic()>=end or db.poll()is not None:raise RuntimeError('DATABASE_START_FAILED')
            time.sleep(.1)
        # Unix socket identity BEFORE schema/account DDL, with no host defaults.
        live=command(plan.bootstrap_client(sys.argv[2],dynamic),'bootstrap-identity',stdin=b'SELECT @@datadir,@@port;\n').strip().split('\t')
        if len(live)!=2 or Path(live[0]).resolve()!=lab/'data'or int(live[1])!=plan.DB_PORT or not c.same_process(db,db_identity):
            raise RuntimeError('BOOTSTRAP_DATABASE_IDENTITY_STOP')
        command(plan.bootstrap_client(sys.argv[2],dynamic),'provision',stdin=plan.provisioning_sql(sys.argv[2],password,stop_password).encode());provisioned=True
        stop_text='[client]\nuser=oro_unified_stop\npassword='+stop_password+'\nhost=127.0.0.1\nport='+str(plan.DB_PORT)+'\nprotocol=tcp\n'
        fd=os.open(lab/'stop.ini',os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600)
        with os.fdopen(fd,'w')as f:f.write(stop_text)
        stop_pin=c.sha(lab/'stop.ini')
        php('setup');env.pop('OROCONNECT_UNIFIED_NATIVE_SETUP');config.pop('setup_token');config.pop('automatic_approval_fixture_setup')
        config['synthetic_approval']={'enabled':True,'fixture_manifest_sha256':c.sha(lab/'fixtures/manifest.json')};write_config()
        web,web_identity=spawn([*base,'-d','session.save_path='+str(lab/'sessions'),'-S','127.0.0.1:33939','-t',str(c.ROOT/'backend'),str(c.ROOT/'backend/unified-router.php')],'http')
        time.sleep(.5)
        if not c.same_process(web,web_identity):raise RuntimeError('HTTP_START_FAILED')
        scenario=c.load('scenario');scenario.LAB=lab;scenario.CHECKS=[];scenario.DEADLINE=deadline
        c.load('campaign').run(php,race,scenario,lab,report)
    except BaseException as e:
        report.update(status='FAIL_PRESERVE_STATE',safe_error=type(e).__name__)
        if 'scenario'in locals():report['http_checks']=scenario.CHECKS
    finally:
        cleaning=True;errors=[]
        for p,ident,label in reversed(tracked):
            if p in (db,web)or p.poll()is not None:continue
            try:
                if not c.same_process(p,ident):raise RuntimeError('CHILD_CUSTODY_STOP')
                p.terminate();p.wait(timeout=10)
            except Exception:errors.append(label)
        if web is not None and web.poll()is None:
            try:
                if not c.same_process(web,web_identity):raise RuntimeError('HTTP_CUSTODY_STOP')
                web.terminate();web.wait(timeout=10)
            except Exception:errors.append('http')
        if db is not None and db.poll()is None:
            try:
                if not c.same_process(db,db_identity):raise RuntimeError('DATABASE_CUSTODY_STOP')
                if provisioned:
                    if c.sha(lab/'stop.ini')!=stop_pin:raise RuntimeError('STOP_FILE_CUSTODY_STOP')
                    argv=plan.shutdown(sys.argv[2])
                else:
                    argv=['/usr/bin/mariadb-admin','--no-defaults','--protocol=socket','--socket='+str(lab/'database.sock'),'--user='+dynamic,'shutdown']
                # One graceful compensation; no fallback/retry if it fails.
                p,ident=spawn(argv,'shutdown');p.wait(timeout=20)
                if p.returncode:raise RuntimeError('GRACEFUL_SHUTDOWN_FAILED')
                db.wait(timeout=30);report['mysqladmin_exit_code']=0
            except Exception:errors.append('database')
        absent=all(p.poll()is not None for p,_,_ in tracked)
        report.update(owned_processes_absent=absent,cleanup_errors=errors,count_checkpoints=counts_seen,
            process_receipts=[{'identity':ident,'exit_code':p.poll(),'label':label}for p,ident,label in tracked])
        if errors or not absent:report['status']='STOP_CLEANUP_UNCONFIRMED'
        if absent:
            for port in [plan.DB_PORT,plan.HTTP_PORT]:
                try:
                    with socket.socket()as s:s.bind(('127.0.0.1',port))
                except OSError:report['status']='STOP_LISTENER_UNCONFIRMED'
        c.exclusive(lab/'RESULT.json',report)
        print('NATIVE_LINUX_DRIVER_RESULT '+json.dumps({'status':report['status'],'lab_id':sys.argv[2],'owned_processes_absent':absent,'count_checkpoints':counts_seen}),flush=True)
    return 0 if report['status']=='PASS'and absent else 1

if __name__=='__main__':
    try:code=main()
    except BaseException as e:
        print('NATIVE_LINUX_DRIVER_STOP '+json.dumps({'error_class':type(e).__name__}),flush=True);code=1
    raise SystemExit(code)
