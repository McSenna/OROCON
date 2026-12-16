"""Preserve the exact observed old localhost-test flag, then use unchanged approval.

One exclusive continuation, no authentication retry, no source/operator edits.
"""
from pathlib import Path
import hashlib, json, os, stat, sys

ROOT = Path('/root/oroconnect-backups/v17-core-release-20261211-r1')
CONTROL = ROOT / 'legacy-gate-continuation-r1'
GATE = Path('/var/lib/oroconnect-release-window-20261209-r1')
FLAG = GATE / 'loopback-tests'
PRESERVED = GATE / 'loopback-tests.preserved-v17-core-20261211-r1'
MANIFEST = '2de7e8a65f4fb6dfcf88722c0140efda058016ea2ba964d4b9954799cef8346c'
OPERATOR = '2256ee4dab6cead1a2c0772bd2db17c6cc7273f6add2b899fbf5aa3172d99d13'
FLAG_SHA = 'ecda8a9c6104147a1a45ff5b92584f6ae372daf0c69e831af196c49ca0578925'
GENERATIONS = {'apache2.service': 'dcb2131d36594b369ea3dcca321d05c8',
               'mariadb.service': 'fc51c290c88f414f83d0c2473b117f3a'}


def need(ok, code):
    if not ok:
        raise RuntimeError(code)


def gate_shape(directory, marker, raw, active_exists, preserved_exists, expected_links=1):
    return (stat.S_ISDIR(directory.st_mode) and directory.st_uid == 0 and directory.st_gid == 0
            and stat.S_IMODE(directory.st_mode) == 0o755 and not active_exists and not preserved_exists
            and stat.S_ISREG(marker.st_mode) and marker.st_uid == 0 and marker.st_gid == 0
            and stat.S_IMODE(marker.st_mode) == 0o444 and marker.st_nlink == expected_links
            and marker.st_size == 17 and len(raw) == 17 and hashlib.sha256(raw).hexdigest() == FLAG_SHA)


def identity(s):
    return s.st_dev, s.st_ino, s.st_uid, s.st_gid, s.st_mode, s.st_size, s.st_mtime_ns


def fsync_gate():
    fd = os.open(GATE, os.O_RDONLY | os.O_DIRECTORY)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def preserve_exact_flag(core):
    """No overwrite: hardlink the original inode before removing its active name."""
    need(GATE.resolve() == GATE and FLAG.resolve() == FLAG, 'EXACT_NON_SYMLINK_GATE_REQUIRED')
    raw = core['read'](FLAG, mode=0o444, limit=256)
    before = FLAG.lstat()
    need(gate_shape(GATE.lstat(), before, raw, os.path.lexists(GATE / 'active'),
                    os.path.lexists(PRESERVED)), 'EXACT_OBSERVED_LEGACY_GATE_REQUIRED')
    # An existing destination fails atomically. Never overwrite an earlier receipt.
    os.link(FLAG, PRESERVED, follow_symlinks=False)
    fsync_gate()
    linked = FLAG.lstat()
    saved = PRESERVED.lstat()
    need(identity(linked) == identity(before) == identity(saved)
         and linked.st_nlink == saved.st_nlink == 2, 'LEGACY_FLAG_INODE_CHANGED_PRESERVE')
    need(not os.path.lexists(GATE / 'active'), 'NEW_MAINTENANCE_OWNER_PRESERVE')
    core['verify_routes'](core['OLD'])
    need(identity(FLAG.lstat()) == identity(before) and FLAG.lstat().st_nlink == 2,
         'LEGACY_FLAG_CHANGED_BEFORE_UNLINK')
    os.unlink(FLAG)
    fsync_gate()
    need(core['sha'](core['read'](PRESERVED, mode=0o444, limit=256)) == FLAG_SHA,
         'PRESERVED_LEGACY_FLAG_REQUIRED')
    core['gate_admission']()


def main():
    need(os.geteuid() == 0 and os.uname().nodename.split('.')[0] == 'srv2145834',
         'EXPECTED_ROOT_HOST_REQUIRED')
    for p in (ROOT.parent, ROOT):
        s = p.lstat()
        need(p.resolve() == p and stat.S_ISDIR(s.st_mode) and s.st_uid == 0
             and stat.S_IMODE(s.st_mode) == 0o700, 'PRIVATE_RELEASE_CONTROL_REQUIRED')
    fd = os.open(ROOT / 'operator.py', os.O_RDONLY | os.O_NOFOLLOW)
    try:
        s = os.fstat(fd)
        need(stat.S_ISREG(s.st_mode) and s.st_uid == 0 and s.st_nlink == 1
             and stat.S_IMODE(s.st_mode) == 0o600 and s.st_size <= 1048576,
             'SEALED_OPERATOR_CUSTODY_REQUIRED')
        with os.fdopen(fd, 'rb', closefd=False) as f:
            raw = f.read(1048577)
    finally:
        os.close(fd)
    need(hashlib.sha256(raw).hexdigest() == OPERATOR, 'UNCHANGED_AUTHORIZED_OPERATOR_REQUIRED')
    core = {'__name__': 'preserved_authorized_operator', '__file__': str(ROOT / 'operator.py')}
    exec(compile(raw, str(ROOT / 'operator.py'), 'exec'), core)
    sys.argv = [str(ROOT / 'operator.py'), '--deploy-approved-core', MANIFEST]
    core['verify_review']()
    need(not os.path.lexists(CONTROL), 'PRESERVE_EXISTING_GATE_CONTINUATION_NO_RETRY')
    need(all(not os.path.lexists(ROOT / name) for name in (
        'ATTEMPT.json', 'RESULT.json', 'POST-ADMIN_LOGIN.json',
        'POST-ADMIN_OTP.json', 'POST-RESIDENT_LOGIN.json')), 'NO_PRIOR_RELEASE_OR_LOGIN_ATTEMPT_REQUIRED')
    core['verify_routes'](core['OLD'])
    need(core['generations']() == GENERATIONS, 'UNCHANGED_R11_SERVICE_GENERATIONS_REQUIRED')
    need(core['Client']().request('/')[0] == 200, 'EXISTING_R11_HTTPS_MUST_BE_OPEN')
    # Validate the exact known flag before reserving the continuation.
    need(GATE.resolve() == GATE and FLAG.resolve() == FLAG
         and gate_shape(GATE.lstat(), FLAG.lstat(), core['read'](FLAG, mode=0o444, limit=256),
                        os.path.lexists(GATE / 'active'), os.path.lexists(PRESERVED)),
         'EXACT_OBSERVED_LEGACY_GATE_REQUIRED')
    CONTROL.mkdir(mode=0o700)
    os.chmod(CONTROL, 0o700)
    core['exclusive'](CONTROL / 'ATTEMPT.json', (json.dumps(dict(
        operation='PRESERVE_EXACT_UNUSED_LEGACY_GATE_THEN_AUTHORIZED_CORE_RELEASE',
        authorized_manifest=MANIFEST, legacy_flag_sha256=FLAG_SHA,
        automatic_retry=False)) + '\n').encode())
    preserve_exact_flag(core)
    need(core['generations']() == GENERATIONS, 'SERVICE_GENERATIONS_PRESERVED_BEFORE_RELEASE')
    core['exclusive'](CONTROL / 'FLAG-PRESERVED.json', (json.dumps(dict(
        status='EXACT_LEGACY_FLAG_PRESERVED', original_bytes_and_inode_retained=True,
        original_mode_retained=True, legacy_flag_sha256=FLAG_SHA,
        preserved_path=str(PRESERVED), authorized_operator_unchanged=True,
        release_attempt_started=False, automatic_retry=False)) + '\n').encode())
    print('EXACT_OLD_LOOPBACK_FLAG_PRESERVED_UNCHANGED_AUTHORIZED_OPERATOR_CONTINUING', flush=True)
    # This is the first actual attempt; the same sealed operator rechecks every guard.
    # Its existing source-only rollback and private-input handling remain intact.
    exec(compile(raw, str(ROOT / 'operator.py'), 'exec'),
         {'__name__': '__main__', '__file__': str(ROOT / 'operator.py')})


if __name__ == '__main__':
    try:
        main()
    except Exception as e:
        import re
        code = str(e) if isinstance(e, RuntimeError) and re.fullmatch('[A-Z0-9_]{1,120}', str(e)) else type(e).__name__
        print(json.dumps(dict(status='LEGACY_GATE_CONTINUATION_STOP_PRESERVE', safe_code=code,
                              credentials_printed=False, automatic_retry=False,
                              registration_enabled=False, sms_sent=0, official_download_changed=False)))
        raise SystemExit(1)
