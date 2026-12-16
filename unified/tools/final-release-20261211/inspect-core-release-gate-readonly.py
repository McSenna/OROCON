"""Root read-only diagnosis of the exact core-release preflight stop.

No flag removal, release retry, credential input, database access or log output.
"""
from pathlib import Path
from datetime import datetime, timezone
import hashlib, http.client, json, os, socket, ssl, stat, subprocess

ROOT = Path('/root/oroconnect-backups/v17-core-release-20261211-r1')
GATE = Path('/var/lib/oroconnect-release-window-20261209-r1')
MANIFEST = '2de7e8a65f4fb6dfcf88722c0140efda058016ea2ba964d4b9954799cef8346c'
OLD = {
    'oroconnect.conf': '324d89fb1ec37194abaf9839332d1ef0d3de5d028874a518652a22ec84723663',
    'oroconnect-ssl.conf': 'd7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32',
}
NEW = {
    'oroconnect.conf': '48b9c4cbf025ddea1f7733d55d383a31760f52c44447d7b5e6fe253f8ab6c2a0',
    'oroconnect-ssl.conf': '1ce1897c64b80b3ca1d065bb906056301d074b4af47b67f716077aeda7ae0f37',
}


def need(ok, code):
    if not ok:
        raise RuntimeError(code)


def digest(raw):
    return hashlib.sha256(raw).hexdigest()


def trusted(path, limit=1048576, mode=0o600):
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW)
    try:
        s = os.fstat(fd)
        need(path.resolve() == path and stat.S_ISREG(s.st_mode) and s.st_uid == 0
             and s.st_nlink == 1 and stat.S_IMODE(s.st_mode) == mode and s.st_size <= limit,
             'FIXED_DIAGNOSTIC_FILE_CUSTODY_REQUIRED')
        with os.fdopen(fd, 'rb', closefd=False) as f:
            raw = f.read(limit + 1)
        need(len(raw) <= limit, 'BOUNDED_DIAGNOSTIC_READ_REQUIRED')
        return raw
    finally:
        os.close(fd)


def flag_metadata(path, content=False):
    if not os.path.lexists(path):
        return {'present': False}
    s = path.lstat()
    row = dict(present=True, symlink=stat.S_ISLNK(s.st_mode),
               regular_file=stat.S_ISREG(s.st_mode), directory=stat.S_ISDIR(s.st_mode),
               uid=s.st_uid, gid=s.st_gid, mode=oct(stat.S_IMODE(s.st_mode)),
               bytes=s.st_size, hard_links=s.st_nlink,
               modified_utc=datetime.fromtimestamp(s.st_mtime, timezone.utc).isoformat())
    if content and stat.S_ISREG(s.st_mode) and s.st_uid == 0 and s.st_nlink == 1 and not s.st_mode & 0o022 and s.st_size <= 256:
        raw = trusted(path, limit=256, mode=stat.S_IMODE(s.st_mode))
        row.update(content_sha256=digest(raw), empty=not raw,
                   current_release_owner_marker=raw == b'v17-core-release-20261211-r1\n',
                   content_printed=False)
    return row


def service_metadata():
    rows = {}
    for name in ('apache2.service', 'mariadb.service'):
        p = subprocess.run(['/usr/bin/systemctl', 'show', name,
                            '--property=ActiveState,InvocationID', '--no-pager'],
                           stdin=subprocess.DEVNULL, capture_output=True, timeout=5)
        need(p.returncode == 0 and len(p.stdout) < 2048, 'BOUNDED_SERVICE_METADATA_REQUIRED')
        rows[name] = dict(line.split('=', 1) for line in p.stdout.decode().splitlines() if '=' in line)
    return rows


class LoopbackTLS(http.client.HTTPSConnection):
    def connect(self):
        plain = socket.create_connection(('127.0.0.1', 443), timeout=self.timeout)
        self.sock = ssl.create_default_context().wrap_socket(plain, server_hostname='oroconnect.tech')


def main():
    need(os.geteuid() == 0 and os.uname().nodename.split('.')[0] == 'srv2145834',
         'EXPECTED_ROOT_HOST_REQUIRED')
    before = service_metadata()
    raw = trusted(ROOT / 'REVIEW-SHA256SUMS.txt')
    need(digest(raw) == MANIFEST, 'EXACT_AUTHORIZED_REVIEW_REQUIRED')
    for line in raw.decode().splitlines():
        pin, name = line.split('  ', 1)
        need(name in ('operator.py', 'RELEASE-PLAN.json', 'REVIEW-NOTES.txt',
                      'OFFLINE-TESTS.json', 'CORE-SOURCE-REVIEW.json'), 'FIXED_REVIEW_MEMBER_REQUIRED')
        need(digest(trusted(ROOT / name)) == pin, 'SEALED_CORE_RELEASE_MEMBER_REQUIRED')
    routes = {}
    for name in OLD:
        pin = digest(trusted(Path('/etc/apache2/sites-available') / name, mode=0o644))
        routes[name] = dict(r11_matches=pin == OLD[name], reviewed_v17_matches=pin == NEW[name])
    gate = {label: flag_metadata(GATE / label, content=True) for label in ('active', 'loopback-tests')}
    gate['directory'] = flag_metadata(GATE)
    gate['parent'] = flag_metadata(GATE.parent)
    gate['www_data_can_traverse'] = subprocess.run(
        ['/usr/sbin/runuser', '-u', 'www-data', '--', '/usr/bin/test', '-x', str(GATE)],
        stdin=subprocess.DEVNULL, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=5).returncode == 0
    markers = {name: os.path.lexists(ROOT / name) for name in (
        'ATTEMPT.json', 'RESULT.json', 'POST-ADMIN_LOGIN.json', 'POST-ADMIN_OTP.json', 'POST-RESIDENT_LOGIN.json')}
    result_state = None
    if markers['RESULT.json']:
        saved = json.loads(trusted(ROOT / 'RESULT.json'))
        result_state = {k: saved.get(k) for k in ('status', 'phase', 'safe_code',
                                                'r11_restored_and_reopened', 'manual_recovery_required')}
    c = LoopbackTLS('oroconnect.tech', 443, timeout=8)
    try:
        c.request('HEAD', '/', headers={'Host': 'oroconnect.tech', 'Connection': 'close'})
        response = c.getresponse()
        https_status = response.status
    finally:
        c.close()
    print(json.dumps(dict(status='CORE_RELEASE_EXISTING_GATE_READ_ONLY_DIAGNOSTIC',
        authorized_manifest=MANIFEST, sealed_release_matches=True, gate=gate,
        release_markers=markers, saved_release_state=result_state, routes=routes,
        official_loopback_https_head_status=https_status, services=before,
        core_service_generations_unchanged=service_metadata() == before,
        credentials_requested=False, private_configuration_read=False, raw_logs_printed=False,
        database_connections=0, files_changed=0, flags_removed=0, services_started=False,
        production_release_switched=False, production_changed=False, sms_sent=0, automatic_retry=False)), flush=True)


if __name__ == '__main__':
    try:
        main()
    except Exception as e:
        import re
        code = str(e) if isinstance(e, RuntimeError) and re.fullmatch('[A-Z0-9_]{1,120}', str(e)) else type(e).__name__
        print(json.dumps(dict(status='CORE_GATE_DIAGNOSTIC_STOP_PRESERVE', safe_code=code,
                              files_changed=0, production_changed=False, credentials_printed=False)))
        raise SystemExit(1)
