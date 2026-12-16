"""Seal a read-only diagnostic of the one preserved closed Apache failure."""
from pathlib import Path
import ast, hashlib, json, re

B = Path(__file__).resolve().parents[2]
R = B / 'releases/v17-closed-apache-diagnostic-20261211-r1'
PINS = {
    'worker.py': 'cfb057ccbf22781dfa8344656927d1bda37bca39149dca755e26bdf085d8ef51',
    'web/probe.php': 'e9104c9430979a1ae9ab5f6a874da56f3f079bb44d0ac456e62c440fa183093c',
}
worker = (B / 'releases/v17-closed-apache-20261211-r2/worker.py').read_bytes()
assert hashlib.sha256(worker).hexdigest() == PINS['worker.py']
codes = sorted(set(re.findall(r"'([A-Z][A-Z0-9_]{4,100})'", worker.decode())))

sanitizer = r'''
def classify(raw):
    # Return only enumerated labels and numeric locations, never log excerpts.
    text = raw.decode('utf-8', errors='replace')
    low = text.lower()
    labels = []
    for needle, label in (
        ('permission denied', 'PERMISSION_DENIED'),
        ('operation not permitted', 'OPERATION_NOT_PERMITTED'),
        ('no such file or directory', 'MISSING_FILE'),
        ('address already in use', 'PORT_IN_USE'),
        ('address family not supported', 'ADDRESS_FAMILY_UNSUPPORTED'),
        ('read-only file system', 'READ_ONLY_FILESYSTEM'),
        ('cannot allocate memory', 'ALLOCATION_FAILURE'),
        ('out of memory', 'MEMORY_FAILURE'),
        ('failed at step namespace', 'SYSTEMD_NAMESPACE_SETUP_FAILURE'),
        ('failed to set up mount namespacing', 'SYSTEMD_MOUNT_NAMESPACE_FAILURE'),
        ('memoryerror', 'PYTHON_MEMORY_ERROR'),
        ('syntaxerror', 'PYTHON_SYNTAX_ERROR'),
    ):
        if needle in low:
            labels.append(label)
    assertions = sorted(set(v for v in re.findall(
        r'^AssertionError: ([A-Z0-9_]{1,100})\s*$', text, re.M) if v in SAFE_CODES))
    classes = sorted(set(re.findall(
        r'^(AssertionError|PermissionError|FileNotFoundError|OSError|RuntimeError|'
        r'ValueError|TypeError|KeyError|MemoryError|TimeoutExpired|JSONDecodeError):', text, re.M)))
    lines = sorted(set(int(v) for v in re.findall(
        r'File "' + re.escape(str(SOURCE / 'worker.py')) + r'", line ([0-9]{1,5})\b', text)))
    errnos = sorted(set(int(v) for v in re.findall(r'\[Errno ([0-9]{1,3})\]', text)))
    exits = sorted(set(int(v) for v in re.findall(r'\bstatus=([0-9]{1,3})/', text)
                       if 0 < int(v) <= 255))
    return dict(signals=labels, worker_assertion_codes=assertions,
                exception_classes=classes, worker_line_numbers=lines,
                errno_numbers=errnos, systemd_exit_numbers=exits,
                traceback_present='Traceback (most recent call last)' in text)
'''

program = 'PINS=' + repr(PINS) + '\nSAFE_CODES=' + repr(codes) + '\n' + r'''
from pathlib import Path
import hashlib,json,os,re,stat,subprocess
CONTROL=Path('/root/oroconnect-backups/v17-closed-apache-20261211-r1')
SOURCE=Path('/opt/oroconnect-v17-closed-apache-20261211-r1')
RUNTIME=Path('/run/oroconnect-v17-closed-apache-r1')
RECOVERY=Path('/root/oroconnect-backups/v17-current-recovery-20261211-r4')
UNIT='oroconnect-v17-closed-apache-20261211-r1.service'
VHOSTS={'oroconnect.conf':'324d89fb1ec37194abaf9839332d1ef0d3de5d028874a518652a22ec84723663',
 'oroconnect-ssl.conf':'d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32'}

def need(value,code):
    if not value: raise RuntimeError(code)

def directory(p,uid,gid,mode):
    s=p.lstat()
    need(p.resolve()==p and stat.S_ISDIR(s.st_mode) and
         (s.st_uid,s.st_gid,stat.S_IMODE(s.st_mode))==(uid,gid,mode),
         'SAVED_DIRECTORY_CUSTODY_REQUIRED')

def read(p,owners,mode=None,limit=1048576):
    fd=os.open(p,os.O_RDONLY|os.O_NOFOLLOW)
    try:
        s=os.fstat(fd)
        need(p.resolve()==p and stat.S_ISREG(s.st_mode) and s.st_uid in owners and
             s.st_nlink==1 and not s.st_mode&0o022 and s.st_size<=limit and
             (mode is None or stat.S_IMODE(s.st_mode)==mode),'SAVED_FILE_CUSTODY_REQUIRED')
        with os.fdopen(fd,'rb',closefd=False) as stream: raw=stream.read(limit+1)
        need(len(raw)<=limit,'BOUNDED_SAVED_LOG_REQUIRED')
        return raw
    finally: os.close(fd)

def show(unit,properties):
    p=subprocess.run(['/usr/bin/systemctl','show',unit,'--property='+properties,'--no-pager'],
        stdin=subprocess.DEVNULL,capture_output=True,text=True,timeout=5)
    need(p.returncode in (0,1,4) and len(p.stdout)<=16384 and len(p.stderr)<=16384,
         'BOUNDED_UNIT_METADATA_REQUIRED')
    return dict(x.split('=',1) for x in p.stdout.splitlines() if '=' in x)

def services():
    out={}
    for name in ('apache2.service','mariadb.service'):
        value=show(name,'ActiveState,InvocationID')
        need(value.get('ActiveState')=='active' and
             re.fullmatch('[a-f0-9]{32}',value.get('InvocationID','')),
             'ACTIVE_CORE_SERVICE_REQUIRED')
        out[name]=value['InvocationID']
    return out
''' + sanitizer + r'''

def main():
    need(os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834',
         'EXPECTED_ROOT_HOST_REQUIRED')
    before=services()
    directory(CONTROL,0,0,0o700)
    directory(SOURCE,0,33,0o750)
    directory(SOURCE/'web',0,33,0o750)
    directory(RUNTIME,0,0,0o700)
    for name,pin in PINS.items():
        need(hashlib.sha256(read(SOURCE/name,(0,),0o640)).hexdigest()==pin,
             'PRESERVED_COMPONENT_SOURCE_REQUIRED')
    result=json.loads(read(CONTROL/'RESULT.json',(0,),0o600))
    need(result.get('status')=='V17_NATIVE_CLOSED_APACHE_STOP_PRESERVE' and
         result.get('component') is None and result.get('unit_closed') is True and
         result.get('core_service_generations_and_routes_unchanged') is True,
         'EXACT_SAVED_CLOSED_COMPONENT_STOP_REQUIRED')
    backup=json.loads(read(RECOVERY/'RUN-RESULT.json',(0,),0o600))
    need(backup.get('current_encrypted_backup_verified') is True and
         backup.get('current_isolated_restore_verified') is True and
         backup.get('r11_original_routes_restored') is True,
         'PRESERVE_VERIFIED_BACKUP_AND_RESTORE_REQUIRED')
    state=show(UNIT,'LoadState,ActiveState,MainPID,Result,ExecMainCode,ExecMainStatus')
    need(state.get('LoadState')=='not-found' or
         (state.get('ActiveState') in ('inactive','failed') and state.get('MainPID')=='0'),
         'FAILED_COMPONENT_UNIT_MUST_BE_CLOSED')
    for name,pin in VHOSTS.items():
        need(hashlib.sha256(read(Path('/etc/apache2/sites-available')/name,(0,))).hexdigest()==pin,
             'RESTORED_R11_ROUTES_REQUIRED')
    logs={'unit':classify(read(CONTROL/'UNIT.private.log',(0,),0o600))}
    present={}
    for name in ('fixture.png','php.ini','httpd.conf','syntax.private.log',
                 'process.private.log','apache.private.log','php.private.log','RESULT.json'):
        p=RUNTIME/name
        if not os.path.lexists(p):
            present[name]={'present':False}
            continue
        s=p.lstat()
        need(p.resolve()==p and stat.S_ISREG(s.st_mode) and s.st_uid==33 and
             s.st_nlink==1 and not s.st_mode&0o022,'FIXED_RUNTIME_MEMBER_CUSTODY_REQUIRED')
        present[name]={'present':True,'empty':s.st_size==0}
        # Do not read generated configuration, nonce, parameters or image contents.
        if name in ('syntax.private.log','process.private.log','apache.private.log','php.private.log'):
            logs[name]=classify(read(p,(33,)))
    p=subprocess.run(['/usr/bin/journalctl','--quiet','--no-pager','--output=cat',
        '--lines=80','--unit='+UNIT],stdin=subprocess.DEVNULL,capture_output=True,timeout=6)
    need(len(p.stdout)<=262144 and len(p.stderr)<=16384,'BOUNDED_FIXED_UNIT_JOURNAL_REQUIRED')
    logs['journal']=classify(p.stdout)
    need(services()==before,'UNCHANGED_CORE_SERVICE_GENERATIONS_REQUIRED')
    for name,pin in VHOSTS.items():
        need(hashlib.sha256(read(Path('/etc/apache2/sites-available')/name,(0,))).hexdigest()==pin,
             'UNCHANGED_R11_ROUTES_REQUIRED')
    print(json.dumps(dict(status='V17_SAVED_CLOSED_APACHE_READ_ONLY_DIAGNOSTIC',
        saved_component_result_absent=True,unit_closed=True,
        unit_collected=state.get('LoadState')=='not-found',
        saved_unit_exit_code=result.get('unit_exit_code'),
        runtime_files=present,diagnostics=logs,journal_read_success=p.returncode==0,
        verified_backup_and_restore_preserved=True,
        r11_routes_and_service_generations_unchanged=True,raw_logs_printed=False,
        private_configuration_contents_read=False,passphrase_requested=False,database_connections=0,
        files_changed=0,services_started=False,maintenance_started=False,
        production_changed=False,sms_sent=0,automatic_retry=False)))

try: main()
except Exception as e:
    code=str(e) if isinstance(e,RuntimeError) and re.fullmatch('[A-Z0-9_]{1,100}',str(e)) else type(e).__name__
    print(json.dumps(dict(status='V17_CLOSED_APACHE_DIAGNOSTIC_STOP_PRESERVE',safe_code=code,
        raw_logs_printed=False,files_changed=0,database_connections=0,production_changed=False,
        sms_sent=0,automatic_retry=False)))
    raise SystemExit(1)
'''

compile(program, 'fixed-closed-apache-diagnostic', 'exec')
namespace = {'re': re, 'SOURCE': Path('/opt/oroconnect-v17-closed-apache-20261211-r1'), 'SAFE_CODES': codes}
exec(compile(sanitizer, 'sanitizer-only-offline', 'exec'), namespace)
classify = namespace['classify']
checks = ['diagnostic_python_syntax', 'exact_preserved_worker_pin']
tests = [
    (b'AssertionError: OWNED_COMPONENT_CGROUP_REQUIRED\n', 'OWNED_COMPONENT_CGROUP_REQUIRED'),
    (b'PermissionError: [Errno 13] Permission denied: /private/credential\n', 'PERMISSION_DENIED'),
    (b'FileNotFoundError: [Errno 2] No such file or directory\n', 'MISSING_FILE'),
    (b'OSError: [Errno 98] Address already in use\n', 'PORT_IN_USE'),
    (b'Failed at step NAMESPACE status=226/NAMESPACE\n', 'SYSTEMD_NAMESPACE_SETUP_FAILURE'),
    (b'OSError: [Errno 30] Read-only file system\n', 'READ_ONLY_FILESYSTEM'),
    (b'MemoryError: cannot allocate memory\n', 'ALLOCATION_FAILURE'),
]
for raw, label in tests:
    value = classify(raw)
    assert label in value['signals'] + value['worker_assertion_codes']
    checks.append('sanitizer_' + label.lower())
secret = 'fictional-secret-must-never-appear'
fake = ('Traceback (most recent call last):\n  File "' + str(namespace['SOURCE'] / 'worker.py') +
        '", line 10, in main\nAssertionError: ' + secret + '\n' +
        'SetEnv OROCONNECT_CLOSED_TOKEN ' + secret + '\n').encode()
value = classify(fake)
assert secret not in json.dumps(value) and value['worker_line_numbers'] == [10] and not value['worker_assertion_codes']
checks.append('unknown_codes_configuration_and_secret_text_never_returned')
assert classify(b'\xff\xfe\x00')['signals'] == []
checks.append('invalid_utf8_sanitized')
tree = ast.parse(program)
calls = [n for n in ast.walk(tree) if isinstance(n, ast.Call)]
assert not any(isinstance(n.func, ast.Attribute) and n.func.attr in
               ('write_text','write_bytes','mkdir','unlink','chmod','chown','rmdir','rename') for n in calls)
checks.append('no_filesystem_mutations')
for forbidden in ('systemd-run','mariadb','apache2 -','getpass','PARAMETERS.json','--decrypt'):
    # mariadb.service is a read-only service-state query, not a database client.
    assert forbidden not in program.replace('mariadb.service', '')
checks.append('no_unit_start_database_client_decryption_or_private_parameters_read')
command = "(\nset +x\nset +v\nset -eu\nif /usr/bin/timeout --foreground 45s /usr/bin/python3 -I -S -B - <<'ORO_V17_CLOSED_APACHE_SAVED_READ_ONLY'\n" + program + "\nORO_V17_CLOSED_APACHE_SAVED_READ_ONLY\nthen oro_diag_exit=0; else oro_diag_exit=$?; fi\nprintf 'V17_CLOSED_APACHE_DIAGNOSTIC_EXIT_CODE=%s\\n' \"$oro_diag_exit\"\nexit \"$oro_diag_exit\"\n)\n"
assert not R.exists(), 'PRESERVE_EXISTING_DIAGNOSTIC_PACKET'
R.mkdir()
(R / 'diagnostic.py').write_bytes(program.encode())
(R / 'INSPECT-SAVED-CLOSED-APACHE.COMMAND.txt').write_bytes(command.encode())
pin = hashlib.sha256(command.encode()).hexdigest()
review = dict(status='OFFLINE_DIAGNOSTIC_PREPARATION_PASS',checks_passed=len(checks),checks=checks,
              command_sha256=pin,root_diagnostic_executed=False,production_changed=False)
(R / 'OFFLINE-REVIEW.json').write_text(json.dumps(review,indent=2)+'\n',encoding='utf-8')
print(json.dumps(review))
