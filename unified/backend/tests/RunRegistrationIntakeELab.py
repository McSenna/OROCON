"""Exclusive synthetic E lab, actual A2/C review persistence; no OCR engine or HTTP.
No production credentials/config/route, remote address or existing lab is used.
"""
import csv
import json
import os
from pathlib import Path
import secrets
import socket
import subprocess
import sys
import time

ROOT = Path(__file__).resolve().parents[2]
OUT = ROOT/'.codex-tmp/module01a-e-20261129-r1'
if sys.argv[1:] not in [[], ['--final'], ['--validation'], ['--confirmation'], ['--hybrid']]:
    raise RuntimeError('E_FIXED_SCOPE_ONLY')
LAB = OUT/('lab-hybrid' if sys.argv[1:] == ['--hybrid'] else 'lab-final' if sys.argv[1:] == ['--final'] else 'lab-validation' if sys.argv[1:] == ['--validation'] else 'lab-confirmation' if sys.argv[1:] else 'lab')
PHP = 'C:/xampp/php/php.exe'
BIN = Path('C:/xampp/mysql/bin')
FLAGS = ['-n', '-d', 'extension_dir=C:/xampp/php/ext', '-d', 'extension=pdo_mysql',
         '-d', 'extension=mbstring', '-d', 'extension=fileinfo', '-d', 'extension=gd',
         '-d', 'disable_functions=mail,fsockopen,pfsockopen,stream_socket_client', '-d', 'allow_url_fopen=0', '-d', 'display_errors=0', '-d', 'log_errors=1',
         '-d', 'upload_max_filesize=8M', '-d', 'post_max_size=8M', '-d', 'memory_limit=256M']
SUITES = []


def php(name, *args):
    env = os.environ.copy()
    env.update(OROCONNECT_ENV='e-synthetic-test', OROCONNECT_E_TEST_LAB=LAB.name,
               OROCONNECT_TEST_UPLOAD_ROOT=str(LAB/'private-images'))
    r = subprocess.run([PHP, *FLAGS, str(ROOT/'backend/tests'/name), *args],
                       capture_output=True, timeout=240, cwd=ROOT, env=env)
    with (LAB/'php-results.log').open('ab') as log:
        log.write(r.stdout+r.stderr)
    if r.returncode:
        raise RuntimeError('E_PHP_TEST_FAILED_'+name+'_DETAILS_IN_PRIVATE_LOG')
    text = r.stdout.decode('utf-8').strip()
    print(text, flush=True)
    if text.startswith('{'):
        SUITES.append(json.loads(text))


def main():
    if ROOT not in LAB.resolve().parents or LAB.exists():
        raise RuntimeError('E_EXCLUSIVE_LAB_REQUIRED_NO_RETRY')
    for port in [33936]:
        with socket.socket() as probe:
            probe.bind(('127.0.0.1', port))
    LAB.mkdir(parents=True)
    sid = list(csv.reader(subprocess.check_output(['whoami', '/user', '/fo', 'csv', '/nh'], text=True).splitlines()))[0][1]
    if not sid.startswith('S-1-'):
        raise RuntimeError('E_ACL_REQUIRED')
    subprocess.run(['icacls', str(LAB), '/inheritance:r', '/grant:r', '*'+sid+':(OI)(CI)F'], check=True, stdout=subprocess.DEVNULL)
    (LAB/'ATTEMPT.json').write_text(json.dumps({'scope': 'SYNTHETIC_LOCAL_E_LAB', 'database_port': 33936}))
    for name in ['http', 'private-images']:
        (LAB/name).mkdir()
    (LAB/'private-images/.htaccess').write_text('Require all denied\nOptions -Indexes -ExecCGI\n')
    password, control = secrets.token_hex(32), secrets.token_hex(32)
    data = (LAB/'data').as_posix()
    with (LAB/'initialize.log').open('xb') as log:
        subprocess.run([str(BIN/'mysql_install_db.exe'), '--datadir='+data, '--skip-networking', '--silent'], stdout=log, stderr=log, check=True, timeout=60, creationflags=subprocess.CREATE_NO_WINDOW)
    (LAB/'init.sql').write_text("ALTER USER 'root'@'localhost' IDENTIFIED BY '"+control+"';\n"
        "CREATE DATABASE oroconnect_module01a_e_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n"
        "CREATE USER 'oro_e_test'@'127.0.0.1' IDENTIFIED BY '"+password+"';\n"
        "CREATE USER 'oro_e_control'@'127.0.0.1' IDENTIFIED BY '"+control+"';\n"
        "GRANT ALL ON oroconnect_module01a_e_test.* TO 'oro_e_test'@'127.0.0.1';\n"
        "GRANT SHUTDOWN ON *.* TO 'oro_e_control'@'127.0.0.1';\n")
    (LAB/'connection.json').write_text(json.dumps(dict(host='127.0.0.1', port=33936, user='oro_e_test', password=password, datadir=data+'/', review_key=secrets.token_hex(32))))
    (LAB/'shutdown.ini').write_text('[client]\nuser=oro_e_control\npassword='+control+'\nhost=127.0.0.1\nport=33936\nprotocol=tcp\n')
    (LAB/'my.ini').write_text('[mysqld]\nbasedir=C:/xampp/mysql\ndatadir='+data+
        '\nport=33936\nbind-address=127.0.0.1\nskip-networking=0\nskip-name-resolve\nskip-named-pipe\nskip-log-bin\nevent-scheduler=OFF\n'
        'sql-mode=STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION\ninnodb-buffer-pool-size=32M\ninnodb-log-file-size=8M\nmax-connections=12\n'
        'log-error='+(LAB/'server.log').as_posix()+'\npid-file='+(LAB/'server.pid').as_posix()+'\ninit-file='+(LAB/'init.sql').as_posix()+'\n')
    db = None
    try:
        with (LAB/'db-process.log').open('xb') as log:
            db = subprocess.Popen([str(BIN/'mysqld.exe'), '--defaults-file='+(LAB/'my.ini').as_posix()], stdout=log, stderr=log, cwd=LAB, creationflags=subprocess.CREATE_NO_WINDOW)
        end = time.monotonic()+30
        while time.monotonic() < end:
            if db.poll() is not None:
                raise RuntimeError('E_DB_START_FAILED')
            if (LAB/'server.pid').exists() and (LAB/'server.pid').read_text().strip() == str(db.pid):
                try:
                    with socket.create_connection(('127.0.0.1', 33936), timeout=1):
                        break
                except OSError:
                    pass
            time.sleep(.25)
        else:
            raise RuntimeError('E_DB_START_TIMEOUT')
        php('RegistrationIntakeHybridNativeTest.php' if LAB.name == 'lab-hybrid' else 'RegistrationIntakeENativeTest.php')
    finally:
        (LAB/'RESULTS.json').write_text(json.dumps({'native_suites': SUITES, 'complete': bool(SUITES), 'failures': sum(len(s['failures']) for s in SUITES)}, indent=2)+'\n')
        if db is not None and db.poll() is None:
            r = subprocess.run([str(BIN/'mysqladmin.exe'), '--defaults-file='+(LAB/'shutdown.ini').as_posix(), 'shutdown'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=20)
            if r.returncode:
                raise RuntimeError('E_OWNED_LAB_SHUTDOWN_UNVERIFIED')
            db.wait(timeout=20)
        print('E_DISPOSABLE_LAB_STOPPED_PRIVATE_EVIDENCE_PRESERVED', flush=True)
    if not SUITES or any(s['failures'] for s in SUITES):
        raise RuntimeError('E_TEST_FAILURE')


if __name__ == '__main__':
    main()
