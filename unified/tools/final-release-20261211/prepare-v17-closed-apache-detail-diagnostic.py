"""Extend only the saved-log classifier; never repeat the stopped component run."""
from pathlib import Path
import ast, hashlib, json, re

B=Path(__file__).resolve().parents[2]
old=B/'releases/v17-closed-apache-diagnostic-20261211-r1/diagnostic.py'
R=B/'releases/v17-closed-apache-diagnostic-20261211-r2'
raw=old.read_text(encoding='utf-8')
assert hashlib.sha256(old.read_bytes()).hexdigest()==hashlib.sha256(raw.encode()).hexdigest()
tree=ast.parse(raw)
node=next(n for n in tree.body if isinstance(n,ast.FunctionDef) and n.name=='classify')
symbols=['CoreReleasePolicy','BasicRegistrationProductionPolicy','UnifiedDevelopment',
 'RegistrationManualPhoto','IdentityEvidenceCipher','IdentityUploadService',
 'RegistrationReleaseAdmission','RegistrationRuntimeConfiguration','PDO',
 'v17check','proc_open','proc_close','imagecreatetruecolor','imagettftext',
 'imagepng','finfo','mb_strlen','hash_equals','seal','open','inspect','binding',
 'configuration','normalize','verify','database','active','blocked']
replacement='SAFE_SYMBOLS='+repr(symbols)+'\n'+r'''
def classify(raw):
    text=raw.decode('utf-8',errors='replace');low=text.lower()
    labels=[]
    for needle,label in (
        ('explicit_component_stop','EXPLICIT_COMPONENT_STOP'),
        ('permission denied','PERMISSION_DENIED'),
        ('operation not permitted','OPERATION_NOT_PERMITTED'),
        ('no such file or directory','MISSING_FILE'),
        ('address already in use','PORT_IN_USE'),
        ('read-only file system','READ_ONLY_FILESYSTEM'),
        ('maximum execution time','PHP_EXECUTION_LIMIT'),
        ('allowed memory size','PHP_MEMORY_LIMIT'),
        ('unable to load dynamic library','PHP_EXTENSION_LOAD_FAILURE'),
        ('undefined symbol','NATIVE_UNDEFINED_SYMBOL'),
        ('call to undefined function','PHP_UNDEFINED_FUNCTION'),
        ('call to undefined method','PHP_UNDEFINED_METHOD'),
        ('cannot declare class','PHP_DUPLICATE_CLASS'),
        ('cannot redeclare','PHP_DUPLICATE_DECLARATION'),
        ('failed opening required','PHP_REQUIRE_FAILURE'),
        ('failed to open stream','PHP_STREAM_FAILURE'),
        ('class "','PHP_CLASS_REFERENCE'),
        ('syntax error','SYNTAX_ERROR'),
        ('caught sigwinch','APACHE_GRACEFUL_STOP_REQUESTED'),
        ('caught sigterm','APACHE_TERMINATE_REQUESTED'),
        ('resuming normal operations','APACHE_RUNNING'),
        ('maxruntime','SYSTEMD_MAX_RUNTIME'),
        ('runtime time limit','SYSTEMD_RUNTIME_LIMIT'),
        ('timed out','TIMEOUT_RECORDED'),
        ('out of memory','MEMORY_FAILURE'),
        ('mod_php','PHP_MODULE_MENTION'),
    ):
        if needle in low: labels.append(label)
    codes=sorted(set(x for x in re.findall(r'^(?:AssertionError|RuntimeError): ([A-Z0-9_]{1,100})\s*$',text,re.M) if x in SAFE_CODES))
    classes=sorted(set(re.findall(r'^(AssertionError|RuntimeError|PermissionError|FileNotFoundError|OSError|ValueError|TypeError|KeyError|MemoryError|TimeoutExpired|JSONDecodeError):',text,re.M)))
    php_kinds=sorted(set(re.findall(r'PHP (Fatal error|Warning|Notice|Deprecated|Parse error|Startup):',text)))
    lines=sorted(set(int(x) for x in re.findall(r'File "'+re.escape(str(SOURCE/'worker.py'))+r'", line ([0-9]{1,5})\b',text)))
    # A PHP stack may contain private function arguments; only known source symbols
    # are returned, and only when they name the target of an actual missing/duplicate
    # declaration error. No argument, path, raw message or configuration is returned.
    targets=[]
    patterns=[r'Call to undefined function ([A-Za-z_][A-Za-z0-9_]*)\(',
              r'Call to undefined method ([A-Za-z_][A-Za-z0-9_]*)::',
              r'Class "([A-Za-z_][A-Za-z0-9_]*)" not found',
              r'Cannot declare class ([A-Za-z_][A-Za-z0-9_]*),',
              r'Cannot redeclare ([A-Za-z_][A-Za-z0-9_]*)\(']
    for pattern in patterns:
        targets.extend(x for x in re.findall(pattern,text,re.I) if x in SAFE_SYMBOLS)
    php_lines=sorted(set(int(x) for x in re.findall(r'/probe\.php(?: on line |:)([0-9]{1,5})\b',text)))
    return dict(signals=labels,worker_safe_codes=codes,exception_classes=classes,
        worker_line_numbers=lines,php_error_kinds=php_kinds,
        known_error_target_symbols=sorted(set(targets)),probe_line_numbers=php_lines,
        apache_error_codes=sorted(set(re.findall(r'\bAH[0-9]{5}\b',text))),
        errno_numbers=sorted(set(int(x) for x in re.findall(r'\[Errno ([0-9]{1,3})\]',text))),
        traceback_present='Traceback (most recent call last)' in text)
'''
lines=raw.splitlines(keepends=True)
program=''.join(lines[:node.lineno-1])+replacement+'\n'+''.join(lines[node.end_lineno:])
program=program.replace("status='V17_SAVED_CLOSED_APACHE_READ_ONLY_DIAGNOSTIC'", "status='V17_SAVED_CLOSED_APACHE_DETAIL_DIAGNOSTIC'")
compile(program,'saved-detail-diagnostic','exec')
ns={'re':re,'SOURCE':Path('/opt/oroconnect-v17-closed-apache-20261211-r1'),
    'SAFE_CODES':['EXPLICIT_COMPONENT_STOP']}
exec(compile(replacement,'offline-classifier-only','exec'),ns)
checks=['python_syntax','same_fixed_read_only_scope_as_prior_diagnostic']
cases=[
 ('RuntimeError: EXPLICIT_COMPONENT_STOP\n','EXPLICIT_COMPONENT_STOP'),
 ('[php:error] PHP Fatal error: Call to undefined function imagepng() in /private/probe.php on line 42','PHP_UNDEFINED_FUNCTION'),
 ('PHP Fatal error: Cannot declare class RegistrationManualPhoto, because the name is already in use','PHP_DUPLICATE_CLASS'),
 ('PHP Fatal error: Uncaught Error: Class "CoreReleasePolicy" not found','PHP_CLASS_REFERENCE'),
 ('PHP Warning: PHP Startup: Unable to load dynamic library','PHP_EXTENSION_LOAD_FAILURE'),
 ('[mpm_prefork:notice] AH00170: caught SIGWINCH, shutting down gracefully','APACHE_GRACEFUL_STOP_REQUESTED'),
 ('Runtime time limit exceeded. Stopping.','SYSTEMD_RUNTIME_LIMIT'),
]
for text,label in cases:
    value=ns['classify'](text.encode())
    assert label in value['signals']+value['worker_safe_codes']
    checks.append('classifier_'+label.lower())
secret='fictional-credential-value-never-returned'
v=ns['classify'](('PHP Fatal error: Class "'+secret+'" not found\n'+secret).encode())
assert secret not in json.dumps(v) and not v['known_error_target_symbols']
checks.append('unknown_symbols_arguments_and_secrets_never_returned')
assert ns['classify'](cases[1][0].encode())['known_error_target_symbols']==['imagepng']
assert ns['classify'](cases[1][0].encode())['probe_line_numbers']==[42]
checks.append('known_symbol_and_numeric_location_only')
new=ast.parse(program)
assert not any(isinstance(n,ast.Call) and isinstance(n.func,ast.Attribute) and n.func.attr in
    ('mkdir','chmod','chown','unlink','write_bytes','write_text','rename','rmdir') for n in ast.walk(new))
checks.append('no_remote_filesystem_mutations')
command="(\nset +x\nset +v\nset -eu\nif /usr/bin/timeout --foreground 45s /usr/bin/python3 -I -S -B - <<'ORO_V17_CLOSED_APACHE_SAVED_DETAIL_ONLY'\n"+program+"\nORO_V17_CLOSED_APACHE_SAVED_DETAIL_ONLY\nthen oro_diag_exit=0; else oro_diag_exit=$?; fi\nprintf 'V17_CLOSED_APACHE_DETAIL_EXIT_CODE=%s\\n' \"$oro_diag_exit\"\nexit \"$oro_diag_exit\"\n)\n"
assert not R.exists(),'PRESERVE_DETAIL_PACKET'
R.mkdir()
(R/'diagnostic.py').write_bytes(program.encode())
(R/'INSPECT-SAVED-PHP-AND-SHUTDOWN.COMMAND.txt').write_bytes(command.encode())
review=dict(status='SAVED_DETAIL_DIAGNOSTIC_OFFLINE_PASS',checks_passed=len(checks),checks=checks,
 command_sha256=hashlib.sha256(command.encode()).hexdigest(),root_diagnostic_executed=False,production_changed=False)
(R/'OFFLINE-REVIEW.json').write_text(json.dumps(review,indent=2)+'\n',encoding='utf-8')
print(json.dumps(review))
