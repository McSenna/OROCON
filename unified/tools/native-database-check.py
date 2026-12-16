"""Fresh database-ONLY synthetic check. Never restarts a retired lab or main XAMPP.
Reuses the reviewed Windows process-generation reader and graceful mysqladmin shutdown.
No HTTP, mail, provider, face/ID data, APK, firewall, DNS or production connections.
"""
from pathlib import Path
import csv,ctypes,hashlib,json,os,secrets,socket,subprocess,sys,time
root=Path(__file__).resolve().parents[1];work=root.parent
sys.path.insert(0,str(work/'tools'))
from WindowsOwnedProcess import identity
BIN=Path('C:/xampp/mysql/bin');PHP=Path('C:/xampp/php/php.exe');PORT=33963
class Memory(ctypes.Structure):
    _fields_=[('length',ctypes.c_ulong),('load',ctypes.c_ulong)]+[(s,ctypes.c_ulonglong)for s in ['total','available','page_total','page_available','virtual_total','virtual_available','extended']]
def sha(path):return hashlib.sha256(path.read_bytes()).hexdigest()
def memory_report():
    m=Memory();m.length=ctypes.sizeof(m)
    ok=bool(ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(m)))
    return {'observation_success':ok,'total_memory_mib':m.total//1048576 if ok else None,
        'available_memory_mib':m.available//1048576 if ok else None,'database_started':False}
def main():
    report={'status':'BLOCKED_NOT_STARTED','production_connections':0,'old_lab_restarted':False,'force_kill':False,'restart':False}
    destination=root/'docs/verification/NATIVE-DATABASE-RESULT.json'
    if destination.exists():raise RuntimeError('Exclusive native test report already exists; no automatic retry.')
    memory=Memory();memory.length=ctypes.sizeof(memory)
    if not ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(memory))or memory.available<512*1048576:raise RuntimeError('At least 512 MiB free memory is required; no application stopped.')
    report['available_memory_mib']=memory.available//1048576
    main_before=identity(9292)
    if not main_before or Path(main_before['ExecutablePath']).resolve()!=(BIN/'mysqld.exe').resolve():raise RuntimeError('Main XAMPP identity unavailable; no database started.')
    with socket.socket()as s:s.bind(('127.0.0.1',PORT))
    parent=root/'.test-infrastructure';parent.mkdir(exist_ok=True)
    fixture=parent/('documents-'+secrets.token_hex(8));fixture.mkdir(exist_ok=False)
    assert fixture.resolve().is_relative_to(root.resolve())
    sid=list(csv.reader(subprocess.check_output(['whoami','/user','/fo','csv','/nh'],text=True).splitlines()))[0][1]
    assert sid.startswith('S-1-')
    subprocess.run(['icacls',str(fixture),'/inheritance:r','/grant:r','*'+sid+':(OI)(CI)F'],capture_output=True,check=True)
    report.update(status='STARTED',private_fixture=str(fixture),port=PORT)
    (fixture/'ATTEMPT.json').open('x').write(json.dumps(report,indent=2)+'\n')
    password=secrets.token_hex(32);stop=secrets.token_hex(32);database='oroconnect_defense2_unified_'+secrets.token_hex(8)
    datadir=(fixture/'data').as_posix();process=None;generation=None
    try:
        with (fixture/'initialize.log').open('xb')as log:
            subprocess.run([str(BIN/'mysql_install_db.exe'),'--datadir='+datadir,'--skip-networking','--silent'],stdout=log,stderr=log,timeout=90,check=True,creationflags=subprocess.CREATE_NO_WINDOW)
        (fixture/'init.sql').write_text("ALTER USER 'root'@'localhost' IDENTIFIED BY '"+stop+"';\nCREATE DATABASE "+database+" CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\nCREATE USER 'oro_unified_test'@'127.0.0.1' IDENTIFIED BY '"+password+"';\nGRANT ALL ON "+database+".* TO 'oro_unified_test'@'127.0.0.1';\nCREATE USER 'oro_unified_stop'@'127.0.0.1' IDENTIFIED BY '"+stop+"';\nGRANT SHUTDOWN ON *.* TO 'oro_unified_stop'@'127.0.0.1';\n")
        (fixture/'my.ini').write_text('[mysqld]\nbasedir=C:/xampp/mysql\ndatadir='+datadir+'\nport='+str(PORT)+'\nbind-address=127.0.0.1\nskip-name-resolve\nskip-named-pipe\nskip-log-bin\nevent-scheduler=OFF\nsql-mode=STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION\ninnodb-buffer-pool-size=32M\ninnodb-log-file-size=8M\nmax-connections=12\npid-file='+(fixture/'server.pid').as_posix()+'\nlog-error='+(fixture/'server.log').as_posix()+'\ninit-file='+(fixture/'init.sql').as_posix()+'\n')
        ini_hash=sha(fixture/'my.ini')
        (fixture/'shutdown.ini').write_text('[client]\nuser=oro_unified_stop\npassword='+stop+'\nhost=127.0.0.1\nport='+str(PORT)+'\nprotocol=tcp\n')
        (fixture/'connection.json').write_text(json.dumps({'host':'127.0.0.1','port':PORT,'database':database,'user':'oro_unified_test','password':password,'datadir':datadir+'/'}))
        env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EXPO_PUBLIC_'))}
        with(fixture/'process.log').open('xb')as log:
            process=subprocess.Popen([str(BIN/'mysqld.exe'),'--defaults-file='+(fixture/'my.ini').as_posix()],cwd=fixture,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW)
        generation=identity(process.pid)
        if not generation or Path(generation['ExecutablePath']).resolve()!=(BIN/'mysqld.exe').resolve()or '--defaults-file='+(fixture/'my.ini').as_posix()not in generation['CommandLine']:raise RuntimeError('Owned database identity unconfirmed.')
        deadline=time.monotonic()+90
        while time.monotonic()<deadline:
            if process.poll()is not None:raise RuntimeError('Owned database start failed.')
            if(fixture/'server.pid').exists()and(fixture/'server.pid').read_text().strip()==str(process.pid):
                try:
                    with socket.create_connection(('127.0.0.1',PORT),timeout=.3):break
                except OSError:pass
            time.sleep(.2)
        else:raise RuntimeError('Owned database start timed out.')
        flags=['-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=mbstring','-d','extension=openssl',
            '-d','allow_url_fopen=0','-d','disable_functions=mail,fsockopen,pfsockopen,stream_socket_client','-d','display_errors=0',
            '-d','log_errors=1','-d','error_log='+str(fixture/'PHP-PRIVATE-ERRORS.txt')]
        def command(mode):return [str(PHP),*flags,str(root/'backend/tests/native-document-suite.php'),str(fixture/'connection.json'),mode]
        tested=subprocess.run(command('test'),env=env,capture_output=True,text=True,timeout=120,creationflags=subprocess.CREATE_NO_WINDOW)
        (fixture/'TEST-OUTPUT.txt').open('x').write(tested.stdout+tested.stderr)
        if tested.returncode:raise RuntimeError('Native synthetic suite failed; private output retained.')
        report['suite']=[json.loads(line)for line in tested.stdout.splitlines()if line.strip()]
        # Two independent sessions race on one request; no retry and no public endpoint.
        workers=[subprocess.Popen(command(mode),env=env,stdout=subprocess.PIPE,stderr=subprocess.STDOUT,text=True,creationflags=subprocess.CREATE_NO_WINDOW)for mode in ('race-a','race-b')]
        raced=[]
        for i,worker in enumerate(workers):
            output=worker.communicate(timeout=30)[0];(fixture/('RACE-'+str(i)+'.txt')).open('x').write(output)
            if worker.returncode:raise RuntimeError('Native race worker failed.')
            raced.append(json.loads(output))
        if sorted(x['status']for x in raced)!=['CONFLICT_NO_DUPLICATE','CREATED']:raise RuntimeError('Concurrent receipt result invalid.')
        report['concurrency']=raced
        after=subprocess.run(command('after'),env=env,capture_output=True,text=True,timeout=30,creationflags=subprocess.CREATE_NO_WINDOW)
        (fixture/'AFTER.txt').open('x').write(after.stdout+after.stderr)
        if after.returncode:raise RuntimeError('Native after-check failed.')
        report['after']=json.loads(after.stdout);report['status']='PASS'
    except Exception as e:report['status']='FAIL_PRESERVE_STATE';report['safe_error']=type(e).__name__
    finally:
        if process is not None and process.poll()is None:
            actual=identity(process.pid)
            if generation and actual==generation and sha(fixture/'my.ini')==ini_hash and(fixture/'server.pid').read_text().strip()==str(process.pid):
                stopped=subprocess.run([str(BIN/'mysqladmin.exe'),'--defaults-file='+str(fixture/'shutdown.ini'),'shutdown'],capture_output=True,text=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW)
                report['graceful_shutdown_exit_code']=stopped.returncode
                try:process.wait(timeout=20)
                except subprocess.TimeoutExpired:report['cleanup']='BLOCKED_NO_FORCE_KILL'
                if process.poll()is not None:report['cleanup']='OWNED_DATABASE_STOPPED'
            else:report['cleanup']='BLOCKED_IDENTITY_NO_SHUTDOWN'
        else:report['cleanup']='NO_RUNNING_OWNED_DATABASE'
        report['owned_process_absent']=process is None or process.poll()is not None
        with socket.socket()as s:report['listener_absent']=s.connect_ex(('127.0.0.1',PORT))!=0
        report['main_xampp_identity_unchanged']=identity(9292)==main_before
        report['main_xampp_before']={k:main_before[k]for k in ['ProcessId','ExecutablePath','CreationTicks']}
        (fixture/'RESULT.json').open('x').write(json.dumps(report,indent=2)+'\n')
        destination.open('x').write(json.dumps(report,indent=2)+'\n');print(json.dumps(report))
    return 0 if report['status']=='PASS'and report['owned_process_absent']and report['listener_absent']and report['main_xampp_identity_unchanged']else 1
if __name__=='__main__':
    if sys.argv[1:]==['--memory-report']:print(json.dumps(memory_report()))
    elif sys.argv[1:]:raise SystemExit('Unknown mode; nothing started.')
    else:raise SystemExit(main())
