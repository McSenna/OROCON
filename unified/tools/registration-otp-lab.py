"""OTP-only fresh unified MariaDB/HTTP preparation; NO SMTP path.
--check-only starts NOTHING. --execute-owner-console requires an interactive
Windows console, >=512MiB free RAM, free loopback ports, verified own binaries,
and a fresh OS-temp datadir. Never runs/imports consumed lab launchers.
"""
from pathlib import Path
import csv,ctypes,hashlib,json,os,secrets,signal,socket,subprocess,sys,tempfile,time,threading
ROOT=Path(__file__).resolve().parents[1];PHP=Path('C:/xampp/php/php.exe');BIN=Path('C:/xampp/mysql/bin');PORT=33965;HTTP=33939
sys.path.insert(0,str(ROOT.parent/'tools'))
if hashlib.sha256((ROOT.parent/'tools/WindowsOwnedProcess.py').read_bytes()).hexdigest()!='952915ac967944891618a3e2fe50f9303c89ec96ef8b0a43fb47771e5b9c724b':raise RuntimeError('OTP_PROCESS_GUARD_SOURCE_CHANGED')
from WindowsOwnedProcess import identity
class Memory(ctypes.Structure):
    _fields_=[('length',ctypes.c_ulong),('load',ctypes.c_ulong)]+[(k,ctypes.c_ulonglong)for k in ['total','available','page_total','page_available','virtual_total','virtual_available','extended']]
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def memory():
    m=Memory();m.length=ctypes.sizeof(m)
    if not ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(m)):raise RuntimeError('MEMORY_OBSERVATION_UNAVAILABLE')
    return m.available//1048576
def mysql_processes():
    p=subprocess.run(['powershell.exe','-NoProfile','-NonInteractive','-Command',"@(Get-CimInstance Win32_Process -Filter \"Name='mysqld.exe'\" | Select-Object -ExpandProperty ProcessId) | ConvertTo-Json -Compress"],capture_output=True,text=True,timeout=15,check=True)
    ids=json.loads(p.stdout or'[]');ids=ids if isinstance(ids,list)else[ids]
    rows={str(pid):identity(int(pid))for pid in ids}
    if any(not row for row in rows.values()):raise RuntimeError('EXISTING_DB_IDENTITY_UNAVAILABLE')
    return rows
def flags(log):return ['-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=mbstring','-d','extension=fileinfo','-d','extension=gd','-d','extension=openssl','-d','extension=curl',
    '-d','zend.exception_ignore_args=1','-d','allow_url_fopen=0','-d','disable_functions=mail,fsockopen,pfsockopen,stream_socket_client','-d','display_errors=0','-d','log_errors=1','-d','error_log='+str(log),'-d','memory_limit=128M','-d','upload_max_filesize=8M','-d','post_max_size=8M']
def check_manifest():
    entries=(ROOT/'SHA256SUMS.txt').read_text(encoding='utf-8').splitlines()
    for line in entries:
        pin,name=line.split('  ',1);p=ROOT/name
        if not p.resolve().is_relative_to(ROOT.resolve())or sha(p)!=pin:raise RuntimeError('SOURCE_MANIFEST_MISMATCH')
    for p in ['tools/registration-native.php','tools/registration-native-lab.py','tools/registration_http_scenario.py','tools/unified-services-native.php']:
        if not any(n.endswith('  '+p)for n in entries):raise RuntimeError('CURRENT_HARNESS_NOT_CHECKSUM_PINNED')
    return len(entries)
def preflight():
    free=memory();report={'status':'BLOCKED_NOT_STARTED'if free<512 else'STATIC_ONLY_NOT_EXECUTED','available_memory_mib':free,'required_memory_mib':512,'services_started':False,'production_connections':0,'old_lab_reused':False}
    if free<512:report['blocker']='INSUFFICIENT_AVAILABLE_RAM';return report
    report['manifest_entries']=check_manifest()
    for p in [PHP,BIN/'mysqld.exe',BIN/'mysql_install_db.exe',BIN/'mysqladmin.exe',Path('C:/Program Files/Tesseract-OCR/tesseract.exe')]:
        if not p.is_file():raise RuntimeError('LOCAL_TEST_BINARY_REQUIRED')
    # Read-only PHP runtime probe, before any disposable directory or process.
    # TCPDF uses cURL constants even for a local, text-only PDF.
    probe=subprocess.run([str(PHP),*flags(os.devnull),'-r',
        "echo json_encode(array_map('extension_loaded',['pdo_mysql','mbstring','fileinfo','gd','openssl','curl']));"],capture_output=True,text=True,timeout=10,check=True)
    report['php_extensions_ready']=json.loads(probe.stdout)==[True]*6
    if not report['php_extensions_ready']:raise RuntimeError('NATIVE_PHP_EXTENSIONS_REQUIRED')
    for port in [PORT,HTTP]:
        with socket.socket()as s:s.bind(('127.0.0.1',port))
    return report
def verify_otp_manifest(pin):
    path=ROOT/'docs/REGISTRATION-OTP-INTEGRATION-SHA256SUMS.txt'
    if len(pin)!=64 or any(c not in '0123456789abcdef' for c in pin) or sha(path)!=pin:raise RuntimeError('OTP_MANIFEST_PIN_REQUIRED')
    rows=path.read_text(encoding='utf-8').splitlines()
    names=[]
    for row in rows:
        digest,name=row.split('  ',1);p=ROOT/name
        if not p.resolve().is_relative_to(ROOT.resolve()) or sha(p)!=digest:raise RuntimeError('OTP_SOURCE_CHANGED')
        names.append(name)
    if 'tools/registration-otp-lab.py' not in names:raise RuntimeError('OTP_RUNNER_NOT_PINNED')
    return len(rows)

def main():
    args=sys.argv[1:]
    if len(args)!=3 or args[0] not in ['--check-only','--execute-owner-console'] or args[1]!='--manifest-sha256':raise RuntimeError('OTP_EXPLICIT_MODE_AND_PIN_REQUIRED')
    mode=[args[0]];otp_pin=args[2];entries=verify_otp_manifest(otp_pin)
    reservation=ROOT/'docs/verification/registration-otp-20261206-r1/NATIVE-ATTEMPT.json'
    if reservation.exists():raise RuntimeError('OTP_NATIVE_ATTEMPT_ALREADY_RESERVED_NO_RETRY')
    report=preflight();report.update({'otp_manifest_entries':entries,'genuine_mail_admitted':False,'smtp_calls':0,'synthetic_approval_enabled':False})
    if mode==['--check-only']or report['status']=='BLOCKED_NOT_STARTED':print(json.dumps(report));return 78 if report['status']=='BLOCKED_NOT_STARTED'else 0
    if not sys.stdin.isatty():raise RuntimeError('OWNER_INTERACTIVE_CONSOLE_REQUIRED_FOR_GRACEFUL_PHP_CLEANUP')
    # Snapshot, never stop or connect to any pre-existing database service.
    before=mysql_processes();runid=secrets.token_hex(8)
    with reservation.open('x',encoding='utf-8')as f:json.dump({'lab_id':runid,'otp_manifest_sha256':otp_pin,'status':'ONE_NATIVE_ATTEMPT_RESERVED_NO_RETRY'},f)
    lab=Path(tempfile.gettempdir())/('oroconnect-unified-registration-'+runid);lab.mkdir(mode=0o700,exist_ok=False)
    sid=list(csv.reader(subprocess.check_output(['whoami','/user','/fo','csv','/nh'],text=True).splitlines()))[0][1]
    if not sid.startswith('S-1-'):raise RuntimeError('PRIVATE_ACL_IDENTITY_REQUIRED')
    subprocess.run(['icacls',str(lab),'/inheritance:r','/grant:r','*'+sid+':(OI)(CI)F'],capture_output=True,check=True)
    for name in ['fixtures','scratch','raw','inbox','private-images','sessions','dispatch-quota','pdf-scratch']:(lab/name).mkdir()
    password=secrets.token_hex(32);stop=secrets.token_hex(32);setup=secrets.token_hex(32);db_name='oroconnect_defense2_unified_'+runid;db_user='oc_unified_'+runid[:8]
    report.update({'lab_id':runid,'private_lab':str(lab),'status':'RUNNING','services_started':True,'force_kill':False,'restarted':False})
    (lab/'ATTEMPT.json').open('x').write(json.dumps(report,indent=2))
    db=web=None;generation=web_generation=None;children=[];child_generations={}
    low_memory=threading.Event();monitor_stop=threading.Event();minimum=[memory()];session_deadline=time.monotonic()+1200
    def watch_memory():
        while not monitor_stop.wait(1):
            try:
                available=memory();minimum[0]=min(minimum[0],available)
                if available<512:low_memory.set()
            except Exception:low_memory.set()
    monitor=threading.Thread(target=watch_memory,daemon=True);monitor.start()
    def guard_runtime():
        if low_memory.is_set():raise RuntimeError('OTP_RUNTIME_MEMORY_FLOOR_OR_OBSERVATION_FAILURE')
        if time.monotonic()>=session_deadline-60:raise RuntimeError('OTP_TESTING_CUTOFF_CLEANUP_RESERVED')
    try:
        guard_runtime()
        with(lab/'initialize.log').open('xb')as log:subprocess.run([str(BIN/'mysql_install_db.exe'),'--datadir='+str(lab/'data'),'--skip-networking','--silent'],stdout=log,stderr=log,timeout=90,check=True,creationflags=subprocess.CREATE_NO_WINDOW)
        (lab/'init.sql').write_text("ALTER USER 'root'@'localhost' IDENTIFIED BY '"+stop+"';\nCREATE DATABASE "+db_name+" CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\nCREATE USER '"+db_user+"'@'127.0.0.1' IDENTIFIED BY '"+password+"';\nGRANT ALL ON "+db_name+".* TO '"+db_user+"'@'127.0.0.1';\nCREATE USER 'oro_unified_stop'@'127.0.0.1' IDENTIFIED BY '"+stop+"';\nGRANT SHUTDOWN ON *.* TO 'oro_unified_stop'@'127.0.0.1';\n",encoding='utf-8')
        ini=lab/'my.ini';ini.write_text('[mysqld]\nbasedir=C:/xampp/mysql\ndatadir='+(lab/'data').as_posix()+'\nport='+str(PORT)+'\nbind-address=127.0.0.1\nskip-name-resolve\nskip-named-pipe\nskip-log-bin\nevent-scheduler=OFF\nsql-mode=STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION\ninnodb-buffer-pool-size=32M\ninnodb-log-file-size=8M\nmax-connections=12\npid-file='+(lab/'server.pid').as_posix()+'\nlog-error='+(lab/'server.log').as_posix()+'\ninit-file='+(lab/'init.sql').as_posix()+'\n',encoding='utf-8')
        ini_pin=sha(ini);shutdown=lab/'shutdown.ini';shutdown.write_text('[client]\nuser=oro_unified_stop\npassword='+stop+'\nhost=127.0.0.1\nport='+str(PORT)+'\nprotocol=tcp\n',encoding='utf-8');shutdown_pin=sha(shutdown)
        for key in ['identity','metadata']:(lab/(key+'.key')).write_bytes(secrets.token_bytes(32))
        c={'environment':'isolated-development','production_enabled':False,'provider_dispatch_enabled':False,'mail_transport':'fake','db_host':'127.0.0.1','db_port':PORT,'db_name':db_name,'db_user':db_user,'db_password':password,
            'private_root':str(lab.resolve()),'private_datadir':str((lab/'data').resolve()),'review_key':secrets.token_hex(32),'identity_key_file':str(lab/'identity.key'),'identity_key_id':'fictional-native-key',
            'kyc_metadata_key_file':str(lab/'metadata.key'),'kyc_metadata_key_id':'fictional-metadata-key','setup_token':setup,'automatic_approval_fixture_setup':False,'synthetic_reviewer_ids':[2],'synthetic_approval':{'enabled':False}}
        config=lab/'configuration.json';config.write_text(json.dumps(c),encoding='utf-8')
        env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EXPO_PUBLIC_'))};env.update({'OROCONNECT_UNIFIED_CONFIG':str(config),'OROCONNECT_UNIFIED_NATIVE_SETUP':setup,'OROCONNECT_ENV':'testing'})
        with(lab/'db-process.log').open('xb')as log:db=subprocess.Popen([str(BIN/'mysqld.exe'),'--defaults-file='+ini.as_posix()],cwd=lab,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW)
        generation=identity(db.pid)
        if not generation or Path(generation['ExecutablePath']).resolve()!=(BIN/'mysqld.exe').resolve()or '--defaults-file='+ini.as_posix()not in generation['CommandLine']:raise RuntimeError('OWNED_DATABASE_PROCESS_IDENTITY_REQUIRED')
        deadline=time.monotonic()+45
        while time.monotonic()<deadline:
            guard_runtime()
            if db.poll()is not None:raise RuntimeError('OWNED_DATABASE_START_FAILED')
            if(lab/'server.pid').exists()and(lab/'server.pid').read_text().strip()==str(db.pid):
                with socket.socket()as s:
                    if s.connect_ex(('127.0.0.1',PORT))==0:break
            time.sleep(.1)
        else:raise RuntimeError('OWNED_DATABASE_START_TIMEOUT')
        base=[str(PHP),*flags(lab/'PHP-PRIVATE-ERRORS.txt')]
        campaign_deadline=session_deadline-60
        def test_script(path,limit=90,*arguments):
            guard_runtime()
            with(lab/'otp-child-stderr.txt').open('ab')as err:
                child=subprocess.Popen(base+[str(ROOT/path),*arguments],cwd=ROOT,env=env,stdout=subprocess.PIPE,stderr=err,creationflags=subprocess.CREATE_NEW_PROCESS_GROUP)
                children.append(child);child_generations[child.pid]=identity(child.pid)
                if not child_generations[child.pid]:raise RuntimeError('OTP_CHILD_GENERATION_UNVERIFIED')
                end=min(time.monotonic()+limit,campaign_deadline)
                while True:
                    guard_runtime()
                    if time.monotonic()>=end:raise RuntimeError('OTP_NATIVE_CHILD_DEADLINE')
                    try:out,_=child.communicate(timeout=.5);break
                    except subprocess.TimeoutExpired:continue
                if child.returncode:raise RuntimeError('OTP_NATIVE_CHILD_FAILED')
                if len(out)>8192:raise RuntimeError('OTP_NATIVE_RESULT_BOUND')
                return out.decode('utf-8').strip()
        def php(mode,*args):return test_script('tools/registration-native.php',90,mode,*args)
        php('setup');env.pop('OROCONNECT_UNIFIED_NATIVE_SETUP');c.pop('setup_token');c.pop('automatic_approval_fixture_setup')
        config.write_text(json.dumps(c),encoding='utf-8')
        env.update({'OROCONNECT_OTP_NATIVE_TEST':'synthetic-only','OROCONNECT_OTP_LAB_ID':runid,'OROCONNECT_UNIFIED_CONFIG_SHA256':sha(config)})
        initial=json.loads(test_script('tools/registration-otp-state.php'))
        if initial['users']!=3 or initial['registration_intakes']!=0 or initial['successful_submissions']!=0:raise RuntimeError('OTP_INITIAL_COUNTS_FAILED')
        native=[]
        for name in ['RegistrationOtpConcurrentConsumptionTest.php','RegistrationOtpResendRaceTest.php']:
            test_script('backend/tests/otp-acceptance/'+name);native.append({'test':name,'status':'PASS'})
        with(lab/'http-process.log').open('xb')as log:web=subprocess.Popen(base+['-d','session.save_path='+str(lab/'sessions'),'-S','127.0.0.1:'+str(HTTP),'-t',str(ROOT/'backend'),str(ROOT/'backend/unified-router.php')],cwd=ROOT,env=env,stdout=log,stderr=log,creationflags=subprocess.CREATE_NEW_PROCESS_GROUP)
        web_generation=identity(web.pid)
        if not web_generation or Path(web_generation['ExecutablePath']).resolve()!=PHP.resolve():raise RuntimeError('OWNED_PHP_IDENTITY_REQUIRED')
        time.sleep(.5)
        import registration_http_scenario as scenario
        scenario.LAB=lab;scenario.CHECKS=[];scenario.DEADLINE=campaign_deadline;scenario.php=php
        original_check=scenario.check
        def guarded_check(ok,label):guard_runtime();original_check(ok,label)
        scenario.check=guarded_check
        intake=scenario.workflow('national',1)
        final=json.loads(test_script('tools/registration-otp-state.php',90,intake))
        if not(final['users']==initial['users']+1 and final['registration_intakes']==1 and final['successful_submissions']==1 and final['sealed_revisions']==1 and final['owned_account_pending'] and final['owned_revision_sealed'] and final['owned_otp_consumed']):raise RuntimeError('OTP_ONE_PENDING_ACCOUNT_OR_PROOF_FAILED')
        expiry=json.loads(test_script('backend/tests/otp-acceptance/RegistrationOtpNativeExpiryTest.php',650))
        if expiry.get('status')!='PASS' or expiry.get('natural_database_expiry')is not True:raise RuntimeError('OTP_NATURAL_EXPIRY_FAILED')
        report.update({'status':'PASS','initial_counts':initial,'final_counts':final,'http_checks':scenario.CHECKS,'native_cases':native,'natural_expiry':expiry,'genuine_acceptance':'NOT_TESTED','genuine_mail_admitted':False,'smtp_calls':0})
    except BaseException as exc:
        report.update({'status':'FAIL_PRESERVE_STATE','safe_error':type(exc).__name__,'failure_condition':str(exc)if isinstance(exc,RuntimeError)and all(ch.isupper()or ch in '_0123456789'for ch in str(exc))else'PRIVATE_LOG_REVIEW_REQUIRED'})
    finally:
        monitor_stop.set();monitor.join(timeout=2);report['minimum_observed_memory_mib']=minimum[0]
        for p in children:
            if p.poll()is None:
                if not child_generations.get(p.pid) or identity(p.pid)!=child_generations[p.pid]:
                    report['child_cleanup']='IDENTITY_UNCONFIRMED_NO_SIGNAL_SENT';continue
                try:p.send_signal(signal.CTRL_BREAK_EVENT);p.wait(timeout=5)
                except Exception:report['child_cleanup']='OWNER_PROCESS_REVIEW_REQUIRED'
        if web and web.poll()is None:
            if identity(web.pid)==web_generation:
                try:web.send_signal(signal.CTRL_BREAK_EVENT);web.wait(timeout=8)
                except Exception:report['php_cleanup']='OWNER_GRACEFUL_CLEANUP_REQUIRED'
            else:report['php_cleanup']='IDENTITY_CHANGED_NO_SIGNAL_SENT'
        if db and db.poll()is None:
            try:
                if identity(db.pid)!=generation or sha(ini)!=ini_pin or sha(shutdown)!=shutdown_pin:raise RuntimeError('CLEANUP_IDENTITY_CHANGED')
                p=subprocess.run([str(BIN/'mysqladmin.exe'),'--defaults-extra-file='+str(shutdown),'shutdown'],capture_output=True,timeout=15);report['mysqladmin_exit_code']=p.returncode;db.wait(timeout=15)
            except Exception:report['database_cleanup']='OWNER_GUARDED_CLEANUP_REQUIRED'
        report['database_process_absent']=db is None or db.poll()is not None;report['php_process_absent']=web is None or web.poll()is not None
        report['preexisting_database_generations_unchanged']=all(identity(int(pid))==row for pid,row in before.items())
        if not report['database_process_absent']or not report['php_process_absent']or not report['preexisting_database_generations_unchanged']or'child_cleanup'in report:
            report['status']='STOP_CLEANUP_OR_CUSTODY_UNCONFIRMED'
        with(lab/'RESULT.json').open('x',encoding='utf-8')as f:json.dump(report,f,indent=2)
        destination=ROOT/'docs/verification'/('REGISTRATION-OTP-NATIVE-'+runid+'.json');destination.open('x',encoding='utf-8').write(json.dumps(report,indent=2)+'\n')
        print(json.dumps({'status':report['status'],'lab_id':runid,'result':str(destination.relative_to(ROOT)),'database_process_absent':report['database_process_absent'],'php_process_absent':report['php_process_absent'],'production_operations':False}))
    return 0 if report['status']=='PASS'and report['database_process_absent']and report['php_process_absent']and report['preexisting_database_generations_unchanged']else 1
if __name__=='__main__':raise SystemExit(main())
