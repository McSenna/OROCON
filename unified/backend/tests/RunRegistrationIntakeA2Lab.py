"""Create one exclusive synthetic MariaDB lab. No existing service/data is used."""
import csv
import json
import os
from pathlib import Path
import secrets
import socket
import subprocess
import time

ROOT = Path(__file__).resolve().parents[2]
LAB = ROOT / '.codex-tmp/module01a-a2-20261129-r1'
BIN = Path('C:/xampp/mysql/bin')


def main():
    # An empty directory left by a failed ACL preparation contains no server,
    # credentials or DB data. Any artifact makes subsequent execution refuse.
    if ROOT not in LAB.resolve().parents or (LAB.exists() and any(LAB.iterdir())):
        raise RuntimeError('A2_EXCLUSIVE_LAB_REQUIRED_NO_RETRY')
    with socket.socket() as check:
        check.bind(('127.0.0.1', 33929))
    LAB.mkdir(parents=True, exist_ok=True)
    identity = subprocess.check_output(['whoami', '/user', '/fo', 'csv', '/nh'], text=True)
    sid = list(csv.reader(identity.splitlines()))[0][1]
    if not sid.startswith('S-1-'):
        raise RuntimeError('A2_ACL_IDENTITY_INVALID')
    subprocess.run(['icacls', str(LAB), '/inheritance:r', '/grant:r', '*'+sid+':(OI)(CI)F'],
                   stdout=subprocess.DEVNULL, check=True)
    with (LAB/'ATTEMPT.json').open('x', encoding='utf-8') as receipt:
        json.dump({'scope':'EXCLUSIVE_SYNTHETIC_A2_LOOPBACK_LAB','port':33929}, receipt)
    password, root_password = secrets.token_hex(32), secrets.token_hex(32)
    datadir = (LAB / 'data').as_posix()
    with (LAB / 'initialize.log').open('xb') as log:
        subprocess.run([str(BIN/'mysql_install_db.exe'), '--datadir='+datadir,
                        '--skip-networking', '--silent'], stdout=log, stderr=log,
                       check=True, timeout=60, creationflags=subprocess.CREATE_NO_WINDOW)
    # No Windows service and no active existing instance. Passwords are never argv.
    (LAB/'init.sql').write_text(
        "ALTER USER 'root'@'localhost' IDENTIFIED BY '"+root_password+"';\n"
        "CREATE DATABASE oroconnect_module01a_a2_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n"
        "CREATE DATABASE oroconnect_module01a_a2_partial CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n"
        "CREATE USER 'oro_a2_test'@'127.0.0.1' IDENTIFIED BY '"+password+"';\n"
        "CREATE USER 'oro_a2_control'@'127.0.0.1' IDENTIFIED BY '"+root_password+"';\n"
        "GRANT SHUTDOWN ON *.* TO 'oro_a2_control'@'127.0.0.1';\n"
        "GRANT ALL ON oroconnect_module01a_a2_test.* TO 'oro_a2_test'@'127.0.0.1';\n"
        "GRANT ALL ON oroconnect_module01a_a2_partial.* TO 'oro_a2_test'@'127.0.0.1';\n", encoding='utf-8')
    (LAB/'connection.json').write_text(json.dumps(dict(host='127.0.0.1', port=33929,
        user='oro_a2_test', password=password, datadir=datadir+'/')), encoding='utf-8')
    (LAB/'shutdown.ini').write_text('[client]\nuser=oro_a2_control\npassword='+root_password+
        '\nhost=127.0.0.1\nport=33929\nprotocol=tcp\n', encoding='utf-8')
    ini = ('[mysqld]\nbasedir=C:/xampp/mysql\ndatadir='+datadir+
        '\nport=33929\nbind-address=127.0.0.1\nskip-networking=0\nskip-name-resolve\n'
        'skip-named-pipe\nskip-log-bin\nevent-scheduler=OFF\n'
        'sql-mode=STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION\ninnodb-buffer-pool-size=32M\n'
        'innodb-log-file-size=8M\nmax-connections=12\nlog-error='+str((LAB/'server.log').as_posix())+
        '\npid-file='+str((LAB/'server.pid').as_posix())+'\ninit-file='+str((LAB/'init.sql').as_posix())+'\n')
    (LAB/'my.ini').write_text(ini, encoding='utf-8')
    with (LAB/'process.log').open('xb') as log:
        process = subprocess.Popen([str(BIN/'mysqld.exe'), '--defaults-file='+(LAB/'my.ini').as_posix()],
            stdout=log, stderr=log, creationflags=subprocess.CREATE_NO_WINDOW, cwd=LAB)
    (LAB/'process-id.txt').write_text(str(process.pid), encoding='ascii')
    deadline = time.monotonic()+25
    while time.monotonic() < deadline:
        if process.poll() is not None:
            raise RuntimeError('A2_SERVER_START_FAILED_PRESERVE_LAB')
        pidfile = LAB/'server.pid'
        if pidfile.exists() and pidfile.read_text().strip() == str(process.pid):
            try:
                with socket.create_connection(('127.0.0.1',33929), timeout=1):
                    print('A2_NEW_LOOPBACK_LAB_STARTED_TEST_IDENTITY_MUST_STILL_PASS')
                    return
            except OSError:
                pass
        time.sleep(.25)
    raise RuntimeError('A2_START_TIMEOUT_PRESERVE_LAB')


if __name__ == '__main__':
    main()
