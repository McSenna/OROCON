"""Exclusive synthetic C lab, real Tesseract and actual A2/B2 persistence.
No production credentials/config/route, remote address or existing lab is used.
"""
import csv
import hashlib
import http.client
import importlib.util
import json
import os
from pathlib import Path
import secrets
import socket
import subprocess
import sys
import time

ROOT = Path(__file__).resolve().parents[2]
OUT = ROOT/'.codex-tmp/module01a-c-20261129-r1'
if sys.argv[1:] not in [[], ['--final'], ['--validation']]:
    raise RuntimeError('C_FIXED_SCOPE_ONLY')
LAB = OUT/('lab-final' if sys.argv[1:] == ['--final'] else 'lab-validation' if sys.argv[1:] else 'lab')
PHP = 'C:/xampp/php/php.exe'
BIN = Path('C:/xampp/mysql/bin')
FLAGS = ['-n', '-d', 'extension_dir=C:/xampp/php/ext', '-d', 'extension=pdo_mysql',
         '-d', 'extension=mbstring', '-d', 'extension=fileinfo', '-d', 'extension=gd',
         '-d', 'allow_url_fopen=0', '-d', 'display_errors=0', '-d', 'log_errors=1',
         '-d', 'upload_max_filesize=8M', '-d', 'post_max_size=8M', '-d', 'memory_limit=256M']
spec = importlib.util.spec_from_file_location('b2_test_support', ROOT/'backend/tests/RunRegistrationIntakeB2Lab.py')
b2 = importlib.util.module_from_spec(spec)
spec.loader.exec_module(b2)  # Reuse multipart construction ONLY; never calls old main/lab.
CHECKS = []
SUITES = []


def check(ok, name):
    CHECKS.append({'check': name, 'status': 'PASS' if ok else 'FAIL'})
    if not ok:
        print('FAIL '+name, flush=True)


def php(name, *args):
    env = os.environ.copy()
    env.update(OROCONNECT_ENV='c-synthetic-test', OROCONNECT_C_TEST_LAB=LAB.name,
               OROCONNECT_TEST_UPLOAD_ROOT=str(LAB/'private-images'))
    r = subprocess.run([PHP, *FLAGS, str(ROOT/'backend/tests'/name), *args],
                       capture_output=True, timeout=90, cwd=ROOT, env=env)
    with (LAB/'php-results.log').open('ab') as log:
        log.write(r.stdout+r.stderr)
    if r.returncode:
        raise RuntimeError('C_PHP_TEST_FAILED_'+name+'_DETAILS_IN_PRIVATE_LOG')
    text = r.stdout.decode('utf-8').strip()
    print(text, flush=True)
    if text.startswith('{'):
        SUITES.append(json.loads(text))


def call(path, body, owner=1, mode='normal', content_type='application/json'):
    conn = http.client.HTTPConnection('127.0.0.1', 33933, timeout=35)
    try:
        conn.request('POST', path, body, {'Content-Type': content_type, 'X-C-Fixture': TOKEN,
                     'X-C-Owner': str(owner), 'X-C-Mode': mode})
        r = conn.getresponse()
        raw = r.read(65537)
        assert len(raw) <= 65536
        result = json.loads(raw)
        check(not any(s in raw for s in [b'raw_text', b'engine_stdout', b'private-images', b'scratch/', b'storage_reference', b'not-a-live-hash']), 'private details absent '+str(len(CHECKS)))
        return r.status, result
    finally:
        conn.close()


def run_requests():
    drafts = json.loads((LAB/'drafts.json').read_text())
    manifest = json.loads((LAB/'fixtures/manifest.json').read_text())
    grants = {'cases': [d['intake_id'] for d in drafts.values()], 'synthetic_hashes': [f['sha256'] for f in manifest.values()]}
    (LAB/'grants.json').write_text(json.dumps(grants))
    evidence = {}
    for owner in range(1, 12):
        fields = dict(intake_id=drafts[str(owner)]['intake_id'], revision='1', request_id=secrets.token_hex(16), side='front', capture_source='gallery')
        filename = 'driver' if owner == 2 else 'national'
        body, boundary = b2.multipart(fields, (LAB/'fixtures'/f'{filename}.png').read_bytes())
        status, result = call('/upload', body, owner, content_type='multipart/form-data; boundary='+boundary)
        check(status == 200 and result.get('ok'), 'B2 synthetic owned evidence upload '+str(owner))
        if status != 200:
            raise RuntimeError('C_REQUIRED_B2_UPLOAD_FAILED')
        evidence[owner] = result['result']
        if owner == 1:
            again, value = call('/upload', body, owner, content_type='multipart/form-data; boundary='+boundary)
            check(again == 409 and value.get('code') == 'INTAKE_UPLOAD_REPLAY', 'pinned B2 upload replay still rejected')

    def req(owner=1, **overrides):
        return dict(intake_id=drafts[str(owner)]['intake_id'], revision=1, request_id=secrets.token_hex(16), evidence_id=evidence[owner]['evidence_id']) | overrides

    def ocr(request, owner=1, mode='normal', expected=200, code=None):
        status, result = call('/ocr', json.dumps(request).encode(), owner, mode)
        check(status == expected and (result.get('ok') if expected == 200 else result.get('ok') is False)
              and (code is None or result.get('code') == code), 'OCR '+mode+' expected '+str(expected)+' '+(code or 'success'))
        return result

    ocr(req(), mode='disabled', expected=503, code='INTAKE_OCR_DISABLED')
    ocr(req(), owner=2, expected=404, code='INTAKE_NOT_FOUND')
    ocr(req(evidence_id='f'*32), expected=404, code='INTAKE_NOT_FOUND')
    ocr(req(evidence_id='../secret'), expected=422, code='INTAKE_OCR_REQUEST_INVALID')
    ocr(req(revision=2), expected=409, code='INTAKE_STALE_REVISION')
    for key in ['owner_id', 'confidence', 'raw_text', 'verified', 'liveness_passed', 'image_path']:
        ocr(req(**{key: 'not-authoritative'}), expected=422, code='INTAKE_OCR_REQUEST_INVALID')
    # Revoke a private server grant, not a client boolean or receipt rewrite.
    grants['cases'].remove(drafts['3']['intake_id']);(LAB/'grants.json').write_text(json.dumps(grants))
    ocr(req(3), owner=3, expected=403, code='INTAKE_SERVER_CONSENT_REQUIRED')
    first = req()
    result = ocr(first)
    saved = result['result']['ocr']
    check(saved['fields']['first_name']['value'] == 'ANA' and saved['fields']['last_name']['value'] == 'SAMPLE', 'actual engine labeled names')
    check(saved['fields']['id_number']['value'] == '1234567890123456', 'actual engine normalized PCN')
    check(saved['fields']['birthdate']['value'] == '1990-01-23', 'actual engine normalized DOB')
    check(saved['authenticity_verified'] is False and saved['completeness']['engine_confidence'] is None, 'OCR neither identity nor calibrated confidence')
    check(result['result']['autofill']['resident_confirmation_required'] and result['result']['autofill']['automatic_activation'] is False, 'autofill remains review-only')
    before = len(list((LAB/'raw').glob('*.json')))
    replay = ocr(first)
    check(replay['result'] == result['result'] and len(list((LAB/'raw').glob('*.json'))) == before, 'same OCR request returns immutable cached result without engine/archive replay')
    ocr(req(), expected=409, code='INTAKE_EXTRACTION_IMMUTABLE')
    driver = ocr(req(2), owner=2)
    check(driver['result']['ocr']['fields']['id_number']['value'] == 'A01-23-456789', 'actual driver labeled number retained')
    failed = req(4)
    ocr(failed, owner=4, mode='engine-error', expected=503, code='INTAKE_OCR_ENGINE_UNAVAILABLE')
    ocr(failed, owner=4, expected=409, code='INTAKE_OPERATION_NOT_RETRYABLE')
    ocr(req(4), owner=4)  # Explicit NEW OCR request after definite failed worker, no re-upload.
    ocr(req(5), owner=5, mode='timeout', expected=503, code='INTAKE_OCR_TIMEOUT')
    ocr(req(6), owner=6, mode='busy')
    ocr(req(7), owner=7, mode='revoke', expected=403, code='INTAKE_SERVER_CONSENT_REQUIRED')
    ocr(req(8), owner=8, mode='stale', expected=409, code='INTAKE_STALE_REVISION')
    ocr(req(9), owner=9, mode='tamper', expected=409, code='INTAKE_OCR_EVIDENCE_CHANGED')
    ocr(req(10), owner=10, mode='expire', expected=409, code='INTAKE_RESERVATION_INVALID')
    ocr(req(10), owner=10, expected=409, code='INTAKE_OPERATION_NOT_RETRYABLE')
    ocr(req(11), owner=11, mode='uncertain-commit', expected=503, code='RECONCILIATION_REQUIRED')
    observations = [json.loads(s) for s in (LAB/'engine-observations.jsonl').read_text().splitlines()]
    check(all(s['locks_released'] for s in observations), 'SQL ownership locks released during every engine invocation')
    check(not any((LAB/'scratch').iterdir()), 'all operation-owned processing snapshots cleaned')


def main():
    global TOKEN
    if ROOT not in LAB.resolve().parents or LAB.exists():
        raise RuntimeError('C_EXCLUSIVE_LAB_REQUIRED_NO_RETRY')
    for port in [33932, 33933]:
        with socket.socket() as probe:
            probe.bind(('127.0.0.1', port))
    LAB.mkdir(parents=True)
    sid = list(csv.reader(subprocess.check_output(['whoami', '/user', '/fo', 'csv', '/nh'], text=True).splitlines()))[0][1]
    if not sid.startswith('S-1-'):
        raise RuntimeError('C_ACL_REQUIRED')
    subprocess.run(['icacls', str(LAB), '/inheritance:r', '/grant:r', '*'+sid+':(OI)(CI)F'], check=True, stdout=subprocess.DEVNULL)
    (LAB/'ATTEMPT.json').write_text(json.dumps({'scope': 'SYNTHETIC_LOCAL_C_LAB', 'database_port': 33932, 'http_port': 33933}))
    for name in ['http', 'private-images', 'scratch', 'raw', 'fixtures', 'http-temporary']:
        (LAB/name).mkdir()
    (LAB/'private-images/.htaccess').write_text('Require all denied\nOptions -Indexes -ExecCGI\n')
    password, control, TOKEN = secrets.token_hex(32), secrets.token_hex(32), secrets.token_hex(32)
    data = (LAB/'data').as_posix()
    with (LAB/'initialize.log').open('xb') as log:
        subprocess.run([str(BIN/'mysql_install_db.exe'), '--datadir='+data, '--skip-networking', '--silent'], stdout=log, stderr=log, check=True, timeout=60, creationflags=subprocess.CREATE_NO_WINDOW)
    (LAB/'init.sql').write_text("ALTER USER 'root'@'localhost' IDENTIFIED BY '"+control+"';\n"
        "CREATE DATABASE oroconnect_module01a_c_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n"
        "CREATE USER 'oro_c_test'@'127.0.0.1' IDENTIFIED BY '"+password+"';\n"
        "CREATE USER 'oro_c_control'@'127.0.0.1' IDENTIFIED BY '"+control+"';\n"
        "GRANT ALL ON oroconnect_module01a_c_test.* TO 'oro_c_test'@'127.0.0.1';\n"
        "GRANT SHUTDOWN ON *.* TO 'oro_c_control'@'127.0.0.1';\n")
    (LAB/'connection.json').write_text(json.dumps(dict(host='127.0.0.1', port=33932, user='oro_c_test', password=password, datadir=data+'/', http_token=TOKEN)))
    (LAB/'shutdown.ini').write_text('[client]\nuser=oro_c_control\npassword='+control+'\nhost=127.0.0.1\nport=33932\nprotocol=tcp\n')
    (LAB/'my.ini').write_text('[mysqld]\nbasedir=C:/xampp/mysql\ndatadir='+data+
        '\nport=33932\nbind-address=127.0.0.1\nskip-networking=0\nskip-name-resolve\nskip-named-pipe\nskip-log-bin\nevent-scheduler=OFF\n'
        'sql-mode=STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION\ninnodb-buffer-pool-size=32M\ninnodb-log-file-size=8M\nmax-connections=12\n'
        'log-error='+(LAB/'server.log').as_posix()+'\npid-file='+(LAB/'server.pid').as_posix()+'\ninit-file='+(LAB/'init.sql').as_posix()+'\n')
    db = web = None
    try:
        with (LAB/'db-process.log').open('xb') as log:
            db = subprocess.Popen([str(BIN/'mysqld.exe'), '--defaults-file='+(LAB/'my.ini').as_posix()], stdout=log, stderr=log, cwd=LAB, creationflags=subprocess.CREATE_NO_WINDOW)
        end = time.monotonic()+30
        while time.monotonic() < end:
            if db.poll() is not None:
                raise RuntimeError('C_DB_START_FAILED')
            if (LAB/'server.pid').exists() and (LAB/'server.pid').read_text().strip() == str(db.pid):
                try:
                    with socket.create_connection(('127.0.0.1', 33932), timeout=1):
                        break
                except OSError:
                    pass
            time.sleep(.25)
        else:
            raise RuntimeError('C_DB_START_TIMEOUT')
        php('RegistrationIntakeCNativeTest.php', 'setup')
        php('RegistrationIntakeCImages.php')
        php('RegistrationIntakeCRealEngineTest.php')
        env = os.environ.copy()
        env.update(OROCONNECT_ENV='c-synthetic-test', OROCONNECT_C_TEST_LAB=LAB.name, OROCONNECT_TEST_UPLOAD_ROOT=str(LAB/'private-images'))
        with (LAB/'http-process.log').open('xb') as log:
            web = subprocess.Popen([PHP, *FLAGS, '-d', 'upload_tmp_dir='+str(LAB/'http-temporary'), '-S', '127.0.0.1:33933', '-t', str(LAB/'http'), str(ROOT/'backend/tests/RegistrationIntakeCHttp.php')], stdout=log, stderr=log, env=env, cwd=LAB, creationflags=subprocess.CREATE_NO_WINDOW)
        for _ in range(50):
            if web.poll() is not None:
                raise RuntimeError('C_HTTP_START_FAILED')
            try:
                with socket.create_connection(('127.0.0.1', 33933), timeout=1):
                    break
            except OSError:
                time.sleep(.1)
        run_requests()
        php('RegistrationIntakeCNativeTest.php', 'verify')
    finally:
        (LAB/'RESULTS.json').write_text(json.dumps({'checks': CHECKS, 'native_suites': SUITES, 'failures': sum(s['status']=='FAIL' for s in CHECKS)}, indent=2)+'\n')
        if web is not None and web.poll() is None:
            web.terminate();web.wait(timeout=10)  # Only this owned test Popen.
        if db is not None and db.poll() is None:
            r = subprocess.run([str(BIN/'mysqladmin.exe'), '--defaults-file='+(LAB/'shutdown.ini').as_posix(), 'shutdown'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=20)
            if r.returncode:
                raise RuntimeError('C_OWNED_LAB_SHUTDOWN_UNVERIFIED')
            db.wait(timeout=20)
        print('C_DISPOSABLE_LAB_STOPPED_PRIVATE_EVIDENCE_PRESERVED', flush=True)
    print(json.dumps({'http_checks': len(CHECKS), 'failures': sum(s['status']=='FAIL' for s in CHECKS)}))
    if any(s['status']=='FAIL' for s in CHECKS):
        raise RuntimeError('C_TEST_FAILURE')


if __name__ == '__main__':
    main()
