"""Exclusive local synthetic B2 integration lab; no production routes or data.

No normal config is read. DB identity is independently checked in PHP before SQL.
Private credentials never go to argv/stdout; only this child DB/server is stopped.
Failed attempts remain on disk; rerun requires a separately reviewed fresh lab.
"""
import csv
import hashlib
import http.client
import json
import os
from pathlib import Path
import secrets
import socket
import struct
import subprocess
import sys
import time
import zlib

ROOT = Path(__file__).resolve().parents[2]
OUT = ROOT / '.codex-tmp/module01a-b2-20261129-r1'
if sys.argv[1:] not in [[], ['--final'], ['--validation']]:
    raise RuntimeError('B2_FIXED_LOCAL_SCOPE_ONLY')
LAB = OUT / ('lab-validation' if sys.argv[1:]==['--validation'] else 'lab-final' if sys.argv[1:] else 'lab')
BIN = Path('C:/xampp/mysql/bin')
PHP = 'C:/xampp/php/php.exe'
FLAGS = ['-n', '-d', 'extension_dir=C:/xampp/php/ext', '-d', 'extension=pdo_mysql',
         '-d', 'extension=mbstring', '-d', 'extension=fileinfo', '-d', 'extension=gd',
         '-d', 'allow_url_fopen=0', '-d', 'display_errors=0', '-d', 'log_errors=1',
         '-d', 'upload_max_filesize=12M', '-d', 'post_max_size=12M', '-d', 'memory_limit=256M']
RESULTS = []


def check(ok, name):
    RESULTS.append({'check': name, 'status': 'PASS' if ok else 'FAIL'})
    if not ok:
        print('FAIL ' + name, flush=True)


def php(file, *args):
    env = os.environ.copy()
    env['OROCONNECT_ENV'] = 'b2-synthetic-test'
    env['OROCONNECT_B2_TEST_LAB'] = LAB.name
    env['OROCONNECT_TEST_UPLOAD_ROOT'] = str(LAB/'private-images')
    run = subprocess.run([PHP, *FLAGS, str(ROOT/'backend/tests'/file), *args],
                         cwd=ROOT, env=env, capture_output=True, timeout=90)
    with (LAB/'php-results.log').open('ab') as log:
        log.write(run.stdout + run.stderr)
    if run.returncode:
        # Exceptions might contain SQL or config details: keep them private.
        raise RuntimeError('B2_LOCAL_PHP_FAILED_SEE_PRIVATE_PHP_RESULTS')
    return run.stdout.decode('utf-8').strip()


def chunk(kind, data):
    return struct.pack('>I', len(data)) + kind + data + struct.pack('>I', zlib.crc32(kind+data))


def synthetic_png(width, height):
    compressor = zlib.compressobj()
    body = bytearray()
    row = b'\x00' + b'\x80\xc0\xe0' * width
    for _ in range(height):
        body.extend(compressor.compress(row))
    body.extend(compressor.flush())
    return (b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', width, height, 8, 2, 0, 0, 0))
            + chunk(b'tEXt', b'Comment\0SYNTHETIC NOT AN ID') + chunk(b'IDAT', bytes(body)) + chunk(b'IEND', b''))


def multipart(fields, body, filename='synthetic.png', mime='image/png', field='image'):
    boundary = 'B2Synthetic' + secrets.token_hex(12)
    parts = []
    for key, value in fields.items():
        parts.extend([('--'+boundary+'\r\nContent-Disposition: form-data; name="'+key+'"\r\n\r\n').encode(),
                      str(value).encode(), b'\r\n'])
    if body is not None:
        parts.extend([('--'+boundary+'\r\nContent-Disposition: form-data; name="'+field+'"; filename="'+filename+'"\r\nContent-Type: '+mime+'\r\n\r\n').encode(), body, b'\r\n'])
    parts.append(('--'+boundary+'--\r\n').encode())
    return b''.join(parts), boundary


def request(fields, body, *, owner='owner-b', mode='enabled', filename='synthetic.png', mime='image/png', field='image'):
    payload, boundary = multipart(fields, body, filename, mime, field)
    conn = http.client.HTTPConnection('127.0.0.1', 33931, timeout=20)
    try:
        conn.request('POST', '/synthetic-evidence', payload, {'Content-Type': 'multipart/form-data; boundary='+boundary,
                     'X-B2-Fixture': TOKEN, 'X-B2-Owner': owner, 'X-B2-Mode': mode})
        res = conn.getresponse()
        raw = res.read(65537)
        if len(raw) > 65536:
            raise RuntimeError('B2_RESPONSE_LIMIT')
        data = json.loads(raw)
        check(not any(x in raw for x in [b'private-images', b'tmp_name', b'storage_reference', b'SYNTHETIC NOT A RESIDENT', b'not-a-login-hash']), 'sanitized response '+str(len(RESULTS)))
        return res.status, data
    finally:
        conn.close()


def run_http():
    drafts = json.loads((LAB/'drafts.json').read_text())
    png = (LAB/'fixtures/synthetic.png').read_bytes()
    jpg = (LAB/'fixtures/synthetic.jpg').read_bytes()
    exact = png[:-12] + chunk(b'tEXt', b'Comment\0'+b'X'*(4000000-len(png)-20)) + png[-12:]
    assert len(exact) == 4000000
    fixtures = {'png': png, 'jpg': jpg, 'exact': exact, 'width': synthetic_png(8000, 1),
                'too-wide': synthetic_png(8001, 1), 'pixels': synthetic_png(5000, 4001),
                'truncated-png': png[:-8], 'truncated-jpg': jpg[:-2],
                'polyglot': png[:-12]+chunk(b'tEXt', b'Comment\0<?php die();')+png[-12:]}
    grants = {'authorized_intakes': [v['intake_id'] for k, v in drafts.items() if k != 'owner-l'],
              'synthetic_hashes': [hashlib.sha256(v).hexdigest() for v in fixtures.values()]}
    (LAB/'server-grants.json').write_text(json.dumps(grants))
    uploaded = {}

    def fields(owner='owner-b', **extra):
        return dict(intake_id=drafts[owner]['intake_id'], revision='1', request_id=secrets.token_hex(16),
                    side='front', capture_source='gallery') | extra

    def deny(name, body=png, status=422, code=None, f=None, **kwargs):
        count = len(list((LAB/'private-images').rglob('*.png'))) + len(list((LAB/'private-images').rglob('*.jpg')))
        actual, data = request(fields() if f is None else f, body, **kwargs)
        check(actual == status and data.get('ok') is False and (code is None or data.get('error', {}).get('code') == code), name)
        after = len(list((LAB/'private-images').rglob('*.png'))) + len(list((LAB/'private-images').rglob('*.jpg')))
        check(count == after, name+' creates no retained image')

    deny('default deny before processing', status=503, code='INTAKE_EVIDENCE_DISABLED', mode='default')
    deny('explicit disabled boundary', status=503, code='INTAKE_EVIDENCE_DISABLED', mode='disabled')
    deny('server consent missing despite stored affirmative receipt', status=403, code='INTAKE_SERVER_CONSENT_REQUIRED', mode='no-consent')
    deny('cross-owner upload', status=404, code='INTAKE_NOT_FOUND', f=fields('owner-a'))
    deny('unknown draft', status=404, f=fields(intake_id='f'*32))
    deny('stale revision', status=409, f=fields(revision='2'))
    deny('unapproved Postal layout blocked', status=503, code='INTAKE_PROFILE_NOT_READY', f=fields('owner-d'), owner='owner-d')
    deny('invalid side', f=fields(side='selfie'))
    deny('wrong candidate side', f=fields(side='back'))
    for key in ['owner_id', 'user_id', 'evidence_id', 'storage_reference', 'id_type', 'approved', 'ocr_confidence', 'biometric_status', 'consent', 'accepted']:
        deny('privileged/unrecognized field '+key, f=fields(**{key: 'true'}))
    deny('wrong revision type syntax', f=fields(revision='01'))
    deny('request id traversal', f=fields(request_id='../escape'))
    deny('invalid capture source', f=fields(capture_source='verified_live'))
    deny('no image', body=None)
    deny('wrong file identifier', field='evidence')
    deny('empty file', body=b'')
    deny('PHP disguised as PNG', body=b'<?php echo "synthetic"; ?>')
    deny('SVG unsupported', body=b'<svg xmlns="http://www.w3.org/2000/svg"/>', filename='synthetic.svg', mime='image/svg+xml')
    deny('WebP unsupported', body=b'RIFF0000WEBP', filename='synthetic.webp', mime='image/webp')
    deny('MIME declaration mismatch', mime='image/jpeg', code='INTAKE_IMAGE_MIME_MISMATCH')
    deny('filename extension mismatch', filename='synthetic.jpg')
    deny('filename traversal', filename='../synthetic.png')
    deny('double execution extension', filename='synthetic.php.png')
    deny('truncated PNG', body=fixtures['truncated-png'])
    deny('truncated JPEG', body=fixtures['truncated-jpg'], filename='synthetic.jpg', mime='image/jpeg')
    deny('PHP polyglot', body=fixtures['polyglot'])
    deny('width exceeds 8000', body=fixtures['too-wide'])
    deny('pixel count exceeds 20 million', body=fixtures['pixels'])
    deny('image exceeds 4000000', body=exact+b'X', status=413)
    deny('multipart exceeds eight MiB', body=b'X'*8388609, status=413, code='INTAKE_UPLOAD_TOO_LARGE')
    deny('unlisted synthetic bytes rejected by test authorization', body=synthetic_png(2, 2), status=403, code='INTAKE_SYNTHETIC_ONLY')
    deny('private server grant absent', f=fields('owner-l'), owner='owner-l', status=403, code='INTAKE_SERVER_CONSENT_REQUIRED')
    deny('known DB rollback cleans newly stored bytes', mode='rollback-after-store', status=409, code='INTAKE_WRITE_CONFLICT')
    for label, owner, body, name, mime in [
        ('national', 'owner-a', png, 'synthetic.png', 'image/png'),
        ('driver', 'owner-c', jpg, 'synthetic.jpg', 'image/jpeg'),
        ('max-bytes', 'owner-e', exact, 'synthetic.png', 'image/png'),
        ('max-width', 'owner-f', fixtures['width'], 'synthetic.png', 'image/png')]:
        f = fields(owner)
        status, data = request(f, body, owner=owner, filename=name, mime=mime)
        check(status == 200 and data.get('ok') is True, label+' genuine multipart upload accepted')
        if status != 200:
            raise RuntimeError('B2_EXPECTED_UPLOAD_FAILED_'+label)
        result = data['result']
        check(result['content_sha256'] == hashlib.sha256(body).hexdigest() and result['bytes'] == len(body), label+' exact provenance')
        check(len(result['evidence_id']) == 32 and result['evidence_id'] not in [f['request_id'], f['intake_id']], label+' server evidence identifier')
        check(result['extraction_state'] == 'not_run' and result['state'] == 'draft', label+' no verification claim')
        uploaded[label] = result
        deny(label+' byte-identical replay rejected', body=body, status=409, code='INTAKE_UPLOAD_REPLAY', f=f, owner=owner, filename=name, mime=mime)
        deny(label+' occupied side rejected', body=body, status=409, code='INTAKE_EVIDENCE_ALREADY_PRESENT', f=fields(owner), owner=owner, filename=name, mime=mime)
    # Actual commit succeeds, driver reports failure: retain both bytes and receipt.
    status, data = request(fields('owner-g'), png, owner='owner-g', mode='ambiguous-commit')
    check(status == 503 and data['error']['code'] == 'RECONCILIATION_REQUIRED', 'ambiguous commit stops without retry')
    (LAB/'uploaded.json').write_text(json.dumps(uploaded))
    # Native verification checks the uncertain row/file separately.


def main():
    global TOKEN
    if ROOT not in LAB.resolve().parents or LAB.exists():
        raise RuntimeError('B2_EXCLUSIVE_LAB_REQUIRED_NO_RETRY')
    for port in [33930, 33931]:
        with socket.socket() as probe:
            probe.bind(('127.0.0.1', port))
    LAB.mkdir(parents=True)
    identity = subprocess.check_output(['whoami', '/user', '/fo', 'csv', '/nh'], text=True)
    sid = list(csv.reader(identity.splitlines()))[0][1]
    if not sid.startswith('S-1-'):
        raise RuntimeError('B2_ACL_IDENTITY_INVALID')
    subprocess.run(['icacls', str(LAB), '/inheritance:r', '/grant:r', '*'+sid+':(OI)(CI)F'], stdout=subprocess.DEVNULL, check=True)
    (LAB/'ATTEMPT.json').write_text(json.dumps({'scope': 'EXCLUSIVE_SYNTHETIC_B2_LOOPBACK_LAB', 'port': 33930}))
    for directory in ['http', 'private-images', 'fixtures', 'http-temporary']:
        (LAB/directory).mkdir()
    (LAB/'private-images/.htaccess').write_text('Require all denied\nOptions -Indexes -ExecCGI\nRemoveHandler .php .phtml .phar\n')
    password, control, TOKEN = secrets.token_hex(32), secrets.token_hex(32), secrets.token_hex(32)
    datadir = (LAB/'data').as_posix()
    with (LAB/'initialize.log').open('xb') as log:
        subprocess.run([str(BIN/'mysql_install_db.exe'), '--datadir='+datadir, '--skip-networking', '--silent'], stdout=log, stderr=log, check=True, timeout=60, creationflags=subprocess.CREATE_NO_WINDOW)
    (LAB/'init.sql').write_text("ALTER USER 'root'@'localhost' IDENTIFIED BY '"+control+"';\n"
        "CREATE DATABASE oroconnect_module01a_b2_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n"
        "CREATE USER 'oro_b2_test'@'127.0.0.1' IDENTIFIED BY '"+password+"';\n"
        "CREATE USER 'oro_b2_control'@'127.0.0.1' IDENTIFIED BY '"+control+"';\n"
        "GRANT SHUTDOWN ON *.* TO 'oro_b2_control'@'127.0.0.1';\n"
        "GRANT ALL ON oroconnect_module01a_b2_test.* TO 'oro_b2_test'@'127.0.0.1';\n")
    (LAB/'connection.json').write_text(json.dumps(dict(host='127.0.0.1', port=33930, user='oro_b2_test', password=password, datadir=datadir+'/', http_token=TOKEN)))
    (LAB/'shutdown.ini').write_text('[client]\nuser=oro_b2_control\npassword='+control+'\nhost=127.0.0.1\nport=33930\nprotocol=tcp\n')
    (LAB/'my.ini').write_text('[mysqld]\nbasedir=C:/xampp/mysql\ndatadir='+datadir+
        '\nport=33930\nbind-address=127.0.0.1\nskip-networking=0\nskip-name-resolve\nskip-named-pipe\nskip-log-bin\nevent-scheduler=OFF\n'
        'sql-mode=STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION\ninnodb-buffer-pool-size=32M\ninnodb-log-file-size=8M\nmax-connections=12\n'
        'log-error='+(LAB/'server.log').as_posix()+'\npid-file='+(LAB/'server.pid').as_posix()+'\ninit-file='+(LAB/'init.sql').as_posix()+'\n')
    db = web = None
    try:
        with (LAB/'db-process.log').open('xb') as log:
            db = subprocess.Popen([str(BIN/'mysqld.exe'), '--defaults-file='+(LAB/'my.ini').as_posix()], stdout=log, stderr=log, cwd=LAB, creationflags=subprocess.CREATE_NO_WINDOW)
        deadline = time.monotonic()+30
        while time.monotonic() < deadline:
            if db.poll() is not None:
                raise RuntimeError('B2_LAB_START_FAILED')
            if (LAB/'server.pid').exists() and (LAB/'server.pid').read_text().strip() == str(db.pid):
                try:
                    with socket.create_connection(('127.0.0.1', 33930), timeout=1):
                        break
                except OSError:
                    pass
            time.sleep(.25)
        else:
            raise RuntimeError('B2_LAB_START_TIMEOUT')
        print(php('RegistrationIntakeB2DatabaseTest.php', 'setup'), flush=True)
        print(php('RegistrationIntakeB2Images.php'), flush=True)
        env = os.environ.copy()
        env['OROCONNECT_ENV'] = 'b2-synthetic-test'
        env['OROCONNECT_B2_TEST_LAB'] = LAB.name
        env['OROCONNECT_TEST_UPLOAD_ROOT'] = str(LAB/'private-images')
        with (LAB/'http-process.log').open('xb') as log:
            web = subprocess.Popen([PHP, *FLAGS, '-d', 'upload_tmp_dir='+str(LAB/'http-temporary'), '-S', '127.0.0.1:33931', '-t', str(LAB/'http'), str(ROOT/'backend/tests/RegistrationIntakeB2Http.php')], cwd=LAB, env=env, stdout=log, stderr=log, creationflags=subprocess.CREATE_NO_WINDOW)
        for _ in range(40):
            if web.poll() is not None:
                raise RuntimeError('B2_HTTP_START_FAILED')
            try:
                with socket.create_connection(('127.0.0.1', 33931), timeout=1):
                    break
            except OSError:
                time.sleep(.1)
        run_http()
        print(php('RegistrationIntakeB2DatabaseTest.php', 'verify'), flush=True)
        check(not any((LAB/'http-temporary').iterdir()), 'native PHP request temporaries removed')
        result = {'scope': 'SYNTHETIC_LOOPBACK_ONLY', 'http_checks': RESULTS, 'failures': sum(r['status']=='FAIL' for r in RESULTS), 'real_ids': 'NOT_TESTED_NOT_PERMITTED', 'production': 'NOT_ACCESSED'}
        (OUT/('B2-VALIDATION-RESULTS.json' if sys.argv[1:]==['--validation'] else 'B2-FINAL-RESULTS.json' if sys.argv[1:] else 'B2-RESULTS.json')).write_text(json.dumps(result, indent=2)+'\n')
        print(json.dumps({'http_checks': len(RESULTS), 'failures': result['failures']}), flush=True)
        if result['failures']:
            raise RuntimeError('B2_CHECK_FAILURE')
    finally:
        if web is not None and web.poll() is None:
            web.terminate()  # Only this exact owned development-server Popen.
            web.wait(timeout=10)
        if db is not None and db.poll() is None:
            done = subprocess.run([str(BIN/'mysqladmin.exe'), '--defaults-file='+(LAB/'shutdown.ini').as_posix(), 'shutdown'], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=20)
            if done.returncode:
                raise RuntimeError('B2_LAB_SHUTDOWN_UNVERIFIED_PRESERVE')
            db.wait(timeout=20)
        if db is not None:
            print('B2_OWNED_DISPOSABLE_LAB_STOPPED_EVIDENCE_PRESERVED', flush=True)


if __name__ == '__main__':
    main()
