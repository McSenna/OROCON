"""Reproducible NEW unified native-MariaDB/HTTP campaign, synthetic only.
--check-only starts NOTHING. --execute-owner-console requires an interactive
Windows console, >=512MiB free RAM, free loopback ports, verified own binaries,
and a fresh OS-temp datadir. Never runs/imports consumed lab launchers.
"""
from pathlib import Path
import csv,ctypes,hashlib,json,os,secrets,signal,socket,subprocess,sys,tempfile,time
ROOT=Path(__file__).resolve().parents[1];PHP=Path('C:/xampp/php/php.exe');BIN=Path('C:/xampp/mysql/bin');PORT=33965;HTTP=33939
sys.path.insert(0,str(ROOT/'tools'))
from application_manifest import checked_manifest
REVIEW_MANIFEST=None;REVIEW_MANIFEST_PIN=None
sys.path.insert(0,str(ROOT.parent/'tools'))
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
    '-d','allow_url_fopen=0','-d','disable_functions=mail,fsockopen,pfsockopen,stream_socket_client','-d','display_errors=0','-d','log_errors=1','-d','error_log='+str(log),'-d','memory_limit=128M','-d','upload_max_filesize=8M','-d','post_max_size=8M']
def check_manifest():
    return checked_manifest(ROOT,REVIEW_MANIFEST,REVIEW_MANIFEST_PIN)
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
def main():
    global REVIEW_MANIFEST,REVIEW_MANIFEST_PIN
    args=sys.argv[1:];mode=args[:1]
    if len(args)==5 and args[1]=='--review-manifest'and args[3]=='--review-manifest-sha256':
        REVIEW_MANIFEST=args[2];REVIEW_MANIFEST_PIN=args[4]
    elif len(args)!=1:raise RuntimeError('EXPLICIT_NATIVE_MODE_REQUIRED')
    if mode not in [['--check-only'],['--execute-owner-console']]:raise RuntimeError('EXPLICIT_NATIVE_MODE_REQUIRED')
    report=preflight()
    if mode==['--check-only']or report['status']=='BLOCKED_NOT_STARTED':print(json.dumps(report));return 78 if report['status']=='BLOCKED_NOT_STARTED'else 0
    if not sys.stdin.isatty():raise RuntimeError('OWNER_INTERACTIVE_CONSOLE_REQUIRED_FOR_GRACEFUL_PHP_CLEANUP')
    # Snapshot, never stop or connect to any pre-existing database service.
    before=mysql_processes();runid=secrets.token_hex(8)
    lab=Path(tempfile.gettempdir())/('oroconnect-unified-registration-'+runid);lab.mkdir(mode=0o700,exist_ok=False)
    sid=list(csv.reader(subprocess.check_output(['whoami','/user','/fo','csv','/nh'],text=True).splitlines()))[0][1]
    if not sid.startswith('S-1-'):raise RuntimeError('PRIVATE_ACL_IDENTITY_REQUIRED')
    subprocess.run(['icacls',str(lab),'/inheritance:r','/grant:r','*'+sid+':(OI)(CI)F'],capture_output=True,check=True)
    for name in ['fixtures','scratch','raw','inbox','private-images','sessions','dispatch-quota','pdf-scratch']:(lab/name).mkdir()
    password=secrets.token_hex(32);stop=secrets.token_hex(32);setup=secrets.token_hex(32);db_name='oroconnect_defense2_unified_'+runid;db_user='oc_unified_'+runid[:8]
    report.update({'lab_id':runid,'private_lab':str(lab),'status':'RUNNING','services_started':True,'force_kill':False,'restarted':False})
    (lab/'ATTEMPT.json').open('x').write(json.dumps(report,indent=2))
    db=web=None;generation=web_generation=None;children=[]
    try:
        with(lab/'initialize.log').open('xb')as log:subprocess.run([str(BIN/'mysql_install_db.exe'),'--datadir='+str(lab/'data'),'--skip-networking','--silent'],stdout=log,stderr=log,timeout=90,check=True,creationflags=subprocess.CREATE_NO_WINDOW)
        (lab/'init.sql').write_text("ALTER USER 'root'@'localhost' IDENTIFIED BY '"+stop+"';\nCREATE DATABASE "+db_name+" CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\nCREATE USER '"+db_user+"'@'127.0.0.1' IDENTIFIED BY '"+password+"';\nGRANT ALL ON "+db_name+".* TO '"+db_user+"'@'127.0.0.1';\nCREATE USER 'oro_unified_stop'@'127.0.0.1' IDENTIFIED BY '"+stop+"';\nGRANT SHUTDOWN ON *.* TO 'oro_unified_stop'@'127.0.0.1';\n",encoding='utf-8')
        ini=lab/'my.ini';ini.write_text('[mysqld]\nbasedir=C:/xampp/mysql\ndatadir='+(lab/'data').as_posix()+'\nport='+str(PORT)+'\nbind-address=127.0.0.1\nskip-name-resolve\nskip-named-pipe\nskip-log-bin\nevent-scheduler=OFF\nsql-mode=STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION\ninnodb-buffer-pool-size=32M\ninnodb-log-file-size=8M\nmax-connections=12\npid-file='+(lab/'server.pid').as_posix()+'\nlog-error='+(lab/'server.log').as_posix()+'\ninit-file='+(lab/'init.sql').as_posix()+'\n',encoding='utf-8')
        ini_pin=sha(ini);shutdown=lab/'shutdown.ini';shutdown.write_text('[client]\nuser=oro_unified_stop\npassword='+stop+'\nhost=127.0.0.1\nport='+str(PORT)+'\nprotocol=tcp\n',encoding='utf-8');shutdown_pin=sha(shutdown)
        for key in ['identity','metadata']:(lab/(key+'.key')).write_bytes(secrets.token_bytes(32))
        c={'environment':'isolated-development','production_enabled':False,'provider_dispatch_enabled':False,'mail_transport':'fake','db_host':'127.0.0.1','db_port':PORT,'db_name':db_name,'db_user':db_user,'db_password':password,
            'private_root':str(lab.resolve()),'private_datadir':str((lab/'data').resolve()),'review_key':secrets.token_hex(32),'identity_key_file':str(lab/'identity.key'),'identity_key_id':'fictional-native-key',
            'kyc_metadata_key_file':str(lab/'metadata.key'),'kyc_metadata_key_id':'fictional-metadata-key','setup_token':setup,'automatic_approval_fixture_setup':True,'synthetic_reviewer_ids':[2],'synthetic_approval':{'enabled':False}}
        config=lab/'configuration.json';config.write_text(json.dumps(c),encoding='utf-8')
        env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EXPO_PUBLIC_'))};env.update({'OROCONNECT_UNIFIED_CONFIG':str(config),'OROCONNECT_UNIFIED_NATIVE_SETUP':setup,'OROCONNECT_ENV':'testing'})
        with(lab/'db-process.log').open('xb')as log:db=subprocess.Popen([str(BIN/'mysqld.exe'),'--defaults-file='+ini.as_posix()],cwd=lab,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW)
        generation=identity(db.pid)
        if not generation or Path(generation['ExecutablePath']).resolve()!=(BIN/'mysqld.exe').resolve()or '--defaults-file='+ini.as_posix()not in generation['CommandLine']:raise RuntimeError('OWNED_DATABASE_PROCESS_IDENTITY_REQUIRED')
        deadline=time.monotonic()+45
        while time.monotonic()<deadline:
            if db.poll()is not None:raise RuntimeError('OWNED_DATABASE_START_FAILED')
            if(lab/'server.pid').exists()and(lab/'server.pid').read_text().strip()==str(db.pid):
                with socket.socket()as s:
                    if s.connect_ex(('127.0.0.1',PORT))==0:break
            time.sleep(.1)
        else:raise RuntimeError('OWNED_DATABASE_START_TIMEOUT')
        base=[str(PHP),*flags(lab/'PHP-PRIVATE-ERRORS.txt')]
        campaign_deadline=time.monotonic()+1200
        def php(mode,*args):
            remaining=min(90,campaign_deadline-time.monotonic())
            if remaining<=0:raise RuntimeError('NATIVE_TESTING_DEADLINE_REACHED')
            p=subprocess.run(base+[str(ROOT/'tools/registration-native.php'),mode,*args],cwd=ROOT,env=env,capture_output=True,timeout=remaining)
            with(lab/'php-private-results.txt').open('ab')as f:f.write(p.stdout+p.stderr+b'\n')
            if p.returncode:raise RuntimeError('NATIVE_PHP_CHECK_FAILED_'+mode.upper())
            return p.stdout.decode('utf-8').strip()
        php('setup');env.pop('OROCONNECT_UNIFIED_NATIVE_SETUP');c.pop('setup_token');c.pop('automatic_approval_fixture_setup');c['synthetic_approval']={'enabled':True,'fixture_manifest_sha256':sha(lab/'fixtures/manifest.json')};config.write_text(json.dumps(c),encoding='utf-8')
        with(lab/'http-process.log').open('xb')as log:web=subprocess.Popen(base+['-d','session.save_path='+str(lab/'sessions'),'-S','127.0.0.1:'+str(HTTP),'-t',str(ROOT/'backend'),str(ROOT/'backend/unified-router.php')],cwd=ROOT,env=env,stdout=log,stderr=log,creationflags=subprocess.CREATE_NEW_PROCESS_GROUP)
        web_generation=identity(web.pid)
        if not web_generation or Path(web_generation['ExecutablePath']).resolve()!=PHP.resolve():raise RuntimeError('OWNED_PHP_IDENTITY_REQUIRED')
        time.sleep(.5)
        import registration_http_scenario as scenario
        scenario.LAB=lab;scenario.CHECKS=[];scenario.DEADLINE=campaign_deadline
        initial=json.loads(php('counts'));scenario.check(initial['users']==3 and initial['registration_intakes']==0,'native zero-intake/three-seed checkpoint')
        scenario.php=php
        def race(intake,attempt,modes):
            token=secrets.token_hex(8);directory=lab/('race-'+token);directory.mkdir();(directory/'request.json').open('x').write(json.dumps(attempt));procs=[]
            for tag,mode in zip(['a','b'],modes,strict=True):
                with(directory/(tag+'.txt')).open('xb')as log:
                    p=subprocess.Popen(base+[str(ROOT/'tools/registration-native.php'),mode,intake,tag,token],cwd=ROOT,env=env,stdout=log,stderr=log,creationflags=subprocess.CREATE_NEW_PROCESS_GROUP);procs.append(p);children.append(p)
            until=time.monotonic()+15
            while not all((directory/('READY-'+tag)).exists()for tag in ['a','b'])and time.monotonic()<until:time.sleep(.02)
            if not all((directory/('READY-'+tag)).exists()for tag in ['a','b']):raise RuntimeError('NATIVE_CONCURRENCY_BARRIER_FAILED')
            (directory/'GO').open('x').write('GO');return [p.wait(timeout=30)for p in procs]
        intake=scenario.workflow('national',71);attempt=json.loads(php('prepare-attempt',intake))
        codes=race(intake,attempt,['race-approve','race-approve'])
        scenario.check(0 in codes,'at least one native approval commits')
        counts=json.loads(php('counts'));scenario.check(counts['users']==4 and counts['approval_receipts']==1,'one account and one immutable activation receipt after native race')
        login=scenario.Client();login.bootstrap();login.post('login',{'email':'workflow-71@fixture.invalid','password':'synthetic-password-only'});login.bootstrap()
        status,body,_=login.call('me');scenario.check(status==200 and body['data']['user']['verification_status']=='verified','fresh normal resident login after automatic activation')
        status,body,_=login.call('registration/approval-outcome');scenario.check(status==200 and body['data']['mode']=='synthetic' and body['data']['automatic_activation']and not body['data']['genuine_identity_verified'],'owned fictional approval receipt, never genuine claim')
        # A second owned synthetic case exercises D06, not a new lab/session.
        corrected=scenario.workflow('driver',72);old_attempt=json.loads(php('prepare-attempt',corrected))
        prior=json.loads(php('counts'));scenario.correction_workflow(corrected);after=json.loads(php('counts'))
        scenario.check(after['users']==prior['users']and after['residents']==prior['residents'],'D06 resubmission creates no duplicate user or resident')
        php('reject-old-attempt',corrected,old_attempt['attempt_id']);new_attempt=json.loads(php('prepare-attempt',corrected))
        scenario.check(new_attempt['revision']==2 and new_attempt['attempt_id']!=old_attempt['attempt_id'],'replaced evidence requires distinct fresh KYC attempt')
        corrected_codes=race(corrected,new_attempt,['race-approve','race-correct']);case=json.loads(php('case-proof',corrected))
        scenario.check(0 in corrected_codes and ((case['status']=='verified'and case['approval_receipts']==1)or(case['status']=='pending'and case['approval_receipts']==0)),'concurrent correction/approval has exactly one consistent terminal decision')
        php('schema-constraints',intake);php('retention',intake);php('rollback')
        services=json.loads(php('services'));scenario.check(services['status']=='PASS','native shared document/payment workflow')
        account=json.loads((lab/'accounts.json').read_text())['resident'];service_client=scenario.Client();service_client.bootstrap()
        service_client.post('login',{'email':account['email'],'password':account['password']});service_client.bootstrap()
        paid_records=[r for r in services['records']if r['receipt_id']is not None]
        status,body,_=service_client.call('services/receipts');scenario.check(status==200 and len(body['data']['receipts'])==len(paid_records)==4,'native HTTP four actual payment records; free document needs no receipt')
        expected_states={r['receipt_id']:r.get('status','issued')for r in paid_records}
        scenario.check({r['id']:r['status']for r in body['data']['receipts']}==expected_states,'native HTTP exact retained refund/void states')
        status,body,_=service_client.call('services/fees');scenario.check(status==200 and len(body['data']['services'])==3,'native HTTP canonical three-service fee catalog')
        record=paid_records[0]
        status,body,_=service_client.call('services/request-summary?request_id='+str(record['request_id']));scenario.check(status==200 and body['data']['receipt']['id']==record['receipt_id'],'native HTTP exact owned receipt binding')
        status,body,_=service_client.call('documents/types');scenario.check(status==200 and len(body['data']['document_types'])==3 and all(t['policy']['configured']and t['fee']['id']for t in body['data']['document_types']),'native HTTP real catalogue PDO plus policy/fee contracts')
        status,body,_=service_client.call('services/document-review?request_id='+str(record['request_id']));scenario.check(status==200 and set(body['data']['latest_checks'])=={'pickup'},'native HTTP automatic processing retains separate mandatory pickup proof')
        status,body,_=service_client.call('services/document-review?request_id='+str(services['eligibility_request_id']));scenario.check(status==200 and len(body['data']['eligibility_history'])==1 and body['data']['eligibility_history'][0]['outcome']=='eligible','native HTTP owns the exact stored-facts automatic document-eligibility decision')
        status,body,headers=service_client.call('services/receipt-pdf?receipt_id='+record['receipt_id']);scenario.check(status==200 and headers.get('Content-Type')=='application/pdf'and body.startswith(b'%PDF-'),'native HTTP actual owned TCPDF payment download')
        unauthenticated=scenario.Client();status,body,_=unauthenticated.call('services/receipt-pdf?receipt_id='+record['receipt_id']);scenario.check(status==401,'native HTTP unauthenticated PDF denied')
        status,body,_=service_client.call('admin/services/analytics?from=2026-12-03&through=2026-12-03');scenario.check(status==403,'native HTTP resident denied admin analytics')
        scenario.unified_service_workflows(service_client,services)
        counts=json.loads(php('counts'))
        report.update({'status':'PASS','initial_counts':initial,'final_counts':counts,'http_checks':scenario.CHECKS,'native_service_checks':services,'native_approval_worker_exit_codes':codes,'correction_approval_worker_exit_codes':corrected_codes,'genuine_acceptance':'NOT TESTED'})
    except BaseException as exc:
        report.update({'status':'FAIL_PRESERVE_STATE','safe_error':type(exc).__name__,'failure_condition':str(exc)if isinstance(exc,RuntimeError)and all(ch.isupper()or ch in '_0123456789'for ch in str(exc))else'PRIVATE_LOG_REVIEW_REQUIRED'})
    finally:
        for p in children:
            if p.poll()is None:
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
        destination=ROOT/'docs/verification'/('REGISTRATION-NATIVE-'+runid+'.json');destination.open('x',encoding='utf-8').write(json.dumps(report,indent=2)+'\n')
        print(json.dumps({'status':report['status'],'lab_id':runid,'result':str(destination.relative_to(ROOT)),'database_process_absent':report['database_process_absent'],'php_process_absent':report['php_process_absent'],'production_operations':False}))
    return 0 if report['status']=='PASS'and report['database_process_absent']and report['php_process_absent']and report['preexisting_database_generations_unchanged']else 1
if __name__=='__main__':raise SystemExit(main())
