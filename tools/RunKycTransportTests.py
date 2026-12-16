"""One disposable DATABASE-ONLY unit fixture. Never launches/restarts an acceptance
lab, HTTP server, original DB or registration demo. Graceful owned shutdown only.
"""
import csv
import hashlib
import json
import os
from pathlib import Path
import secrets
import socket
import subprocess
import time

ROOT=Path(__file__).resolve().parents[1]
BIN=Path('C:/xampp/mysql/bin')
PHP=Path('C:/xampp/php/php.exe')
REPORT=ROOT/'reports/module01b-build-recovery'

from WindowsOwnedProcess import identity as process_identity

def main():
    # CIM/generation checks require the actual workspace owner's context. Refuse
    # the restricted Codex token BEFORE creating any database process/private ACL.
    owner=subprocess.check_output(['whoami'],text=True).strip().lower()
    if owner.endswith('\\codexsandboxoffline'):
        raise RuntimeError('DATABASE_ONLY_TEST_REQUIRES_OWNER_CONTEXT_NO_PROCESS_STARTED')
    port=33957
    with socket.socket() as s:s.bind(('127.0.0.1',port))
    parent=ROOT/'.test-infrastructure';parent.mkdir(exist_ok=True)
    fixture=parent/('kyc-http-'+secrets.token_hex(8));fixture.mkdir(exist_ok=False)
    assert fixture.resolve().is_relative_to(ROOT)
    sid=list(csv.reader(subprocess.check_output(['whoami','/user','/fo','csv','/nh'],text=True).splitlines()))[0][1]
    if not sid.startswith('S-1-'):raise RuntimeError('TEST_ACL_IDENTITY_UNAVAILABLE')
    subprocess.run(['icacls',str(fixture),'/inheritance:r','/grant:r','*'+sid+':(OI)(CI)F'],capture_output=True,check=True)
    result={'fixture':str(fixture),'kind':'database_only_unit_test','port':port,'acceptance_lab_started':False,'provider_calls':0}
    with (fixture/'ATTEMPT.json').open('x') as f:json.dump(result,f)
    root_password=secrets.token_hex(32);password=secrets.token_hex(32);datadir=(fixture/'data').as_posix()
    with (fixture/'initialize.log').open('xb') as log:
        subprocess.run([str(BIN/'mysql_install_db.exe'),'--datadir='+datadir,'--skip-networking','--silent'],stdout=log,stderr=log,check=True,timeout=90,creationflags=subprocess.CREATE_NO_WINDOW)
    (fixture/'init.sql').write_text("ALTER USER 'root'@'localhost' IDENTIFIED BY '"+root_password+"';\n"
        "CREATE DATABASE oroconnect_kyc_development_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n"
        "CREATE USER 'oro_kyc_test'@'127.0.0.1' IDENTIFIED BY '"+password+"';\n"
        "GRANT ALL ON oroconnect_kyc_development_test.* TO 'oro_kyc_test'@'127.0.0.1';\n"
        "CREATE USER 'oro_kyc_stop'@'127.0.0.1' IDENTIFIED BY '"+root_password+"';\n"
        "GRANT SHUTDOWN ON *.* TO 'oro_kyc_stop'@'127.0.0.1';\n")
    ini=('[mysqld]\nbasedir=C:/xampp/mysql\ndatadir='+datadir+'\nport='+str(port)+'\nbind-address=127.0.0.1\n'
        'skip-name-resolve\nskip-named-pipe\nskip-log-bin\nevent-scheduler=OFF\n'
        'sql-mode=STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION\ninnodb-buffer-pool-size=32M\ninnodb-log-file-size=8M\nmax-connections=12\n'
        'pid-file='+(fixture/'server.pid').as_posix()+'\nlog-error='+(fixture/'server.log').as_posix()+'\ninit-file='+(fixture/'init.sql').as_posix()+'\n')
    (fixture/'my.ini').write_text(ini);ini_hash=hashlib.sha256((fixture/'my.ini').read_bytes()).hexdigest()
    (fixture/'shutdown.ini').write_text('[client]\nuser=oro_kyc_stop\npassword='+root_password+'\nhost=127.0.0.1\nport='+str(port)+'\nprotocol=tcp\n')
    connection={'host':'127.0.0.1','port':port,'datadir':datadir+'/','password':password,'test_key':secrets.token_hex(32)}
    (fixture/'connection.json').write_text(json.dumps(connection))
    process=None;identity=None;http=None
    try:
        with (fixture/'process.log').open('xb') as log:
            process=subprocess.Popen([str(BIN/'mysqld.exe'),'--defaults-file='+(fixture/'my.ini').as_posix()],cwd=fixture,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW)
        identity=process_identity(process.pid)
        if not identity or Path(identity['ExecutablePath']).resolve()!=(BIN/'mysqld.exe').resolve() or '--defaults-file='+(fixture/'my.ini').as_posix() not in identity['CommandLine']:
            raise RuntimeError('OWNED_DB_PROCESS_IDENTITY_UNCONFIRMED')
        result['owned_pid']=process.pid;result['creation_ticks']=identity['CreationTicks']
        (fixture/'PROCESS-IDENTITY.json').write_text(json.dumps(identity,indent=2)+'\n')
        ready=False
        ready_deadline=time.monotonic()+120
        while time.monotonic()<ready_deadline:
            if process.poll() is not None:raise RuntimeError('OWNED_DB_START_FAILED')
            if (fixture/'server.pid').exists() and (fixture/'server.pid').read_text().strip()==str(process.pid):
                try:
                    with socket.create_connection(('127.0.0.1',port),timeout=.3):ready=True;break
                except OSError:pass
            time.sleep(.2)
        if not ready:raise RuntimeError('OWNED_DB_START_TIMEOUT')
        cmd=[str(PHP),'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=openssl',
             str(ROOT/'backend/tests/KycPersistenceNativeTest.php'),str(fixture/'connection.json')]
        p=subprocess.run(cmd,cwd=ROOT,capture_output=True,text=True,timeout=90)
        (fixture/'TEST-OUTPUT.txt').write_text(p.stdout+p.stderr)
        result['test_exit_code']=p.returncode
        if p.returncode==0:
            result['persistence_results']=json.loads(p.stdout)
            env={**os.environ,'OROCONNECT_ENV':'testing','OROCONNECT_KYC_HTTP_FIXTURE':str(fixture/'connection.json'),'OROCONNECT_API_ORIGIN':'http://127.0.0.1:33961','OROCONNECT_CORS_ORIGINS':'','OROCONNECT_TRUSTED_PROXIES':'','OROCONNECT_TEST_SESSION_NAME':'oroconnect_kyc_unit'}
            env.pop('OROCONNECT_MODULE01A_PROFILE',None)
            (fixture/'sessions').mkdir()
            flags=['-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=openssl','-d','extension=gd','-d','extension=fileinfo','-d','extension=mbstring','-d','allow_url_fopen=0','-d','disable_functions=mail,fsockopen,pfsockopen,stream_socket_client','-d','display_errors=0','-d','log_errors=1','-d','error_log='+str(fixture/'PHP-PRIVATE-ERRORS.txt'),'-d','session.save_path='+str(fixture/'sessions')]
            setup=subprocess.run([str(PHP),*flags,str(ROOT/'backend/tests/SetupKycHttpFixture.php')],capture_output=True,text=True,env=env,cwd=ROOT,timeout=30)
            (fixture/'HTTP-SETUP.txt').write_text(setup.stdout+setup.stderr)
            if setup.returncode:raise RuntimeError('HTTP_SYNTHETIC_SETUP_FAILED')
            with socket.socket() as probe:probe.bind(('127.0.0.1',33961))
            with (fixture/'HTTP-SERVER.txt').open('xb') as log:
                http=subprocess.Popen([str(PHP),*flags,'-S','127.0.0.1:33961',str(ROOT/'backend/tests/support/KycHttpEntry.php')],stdout=log,stderr=log,env=env,cwd=ROOT,creationflags=subprocess.CREATE_NO_WINDOW)
            for _ in range(100):
                if http.poll() is not None:raise RuntimeError('HTTP_FIXTURE_START_FAILED')
                try:
                    with socket.create_connection(('127.0.0.1',33961),timeout=.2):break
                except OSError:time.sleep(.1)
            node=subprocess.run(['node',str(ROOT/'tools/KycHttpE2E.cjs'),str(fixture)],capture_output=True,text=True,cwd=ROOT,timeout=120)
            (fixture/'HTTP-E2E.txt').write_text(node.stdout+node.stderr);result['http_exit_code']=node.returncode
            if node.returncode==0:result['http_results']=json.loads(node.stdout)
            else:result['test_status']='HTTP_FAIL_PRIVATE_EVIDENCE_RETAINED'
            final=subprocess.run([str(PHP),*flags,str(ROOT/'backend/tests/KycHttpFinal.php')],capture_output=True,text=True,env=env,cwd=ROOT,timeout=30)
            (fixture/'HTTP-FINAL.txt').write_text(final.stdout+final.stderr);result['final_exit_code']=final.returncode
            if final.returncode==0:result['final_results']=json.loads(final.stdout)
        else:result['test_status']='FAIL_RETAINED_PRIVATE_OUTPUT'
    except Exception as e:
        result['error_type']=type(e).__name__;result['test_status']='BLOCKED_RETAINED_PRIVATE_EVIDENCE'
    finally:
        if http is not None and http.poll() is None:
            http.terminate();http.wait(timeout=10);result['owned_http_test_child_stopped']=True
        if process is not None and process.poll() is None:
            actual=process_identity(process.pid)
            pid_file=fixture/'server.pid'
            if identity and actual==identity and hashlib.sha256((fixture/'my.ini').read_bytes()).hexdigest()==ini_hash and pid_file.exists() and pid_file.read_text().strip()==str(process.pid):
                stop=subprocess.run([str(BIN/'mysqladmin.exe'),'--defaults-file='+str(fixture/'shutdown.ini'),'shutdown'],capture_output=True,text=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW)
                result['graceful_shutdown_exit_code']=stop.returncode
                try:process.wait(timeout=20)
                except subprocess.TimeoutExpired:result['cleanup']='BLOCKED_NO_FORCE_KILL'
                if process.poll() is not None:result['cleanup']='OWNED_DATABASE_STOPPED'
            else:result['cleanup']='BLOCKED_PROCESS_IDENTITY_CHANGED_NO_SHUTDOWN'
        elif process is not None:result['cleanup']='OWNED_PROCESS_ALREADY_EXITED'
        result['force_kill']=False;result['restart']=False
        (fixture/'RESULT.json').write_text(json.dumps(result,indent=2)+'\n')
        (REPORT/'DATABASE-RESULT.json').write_text(json.dumps(result,indent=2)+'\n')
        print(json.dumps(result,indent=2))

if __name__=='__main__':main()
