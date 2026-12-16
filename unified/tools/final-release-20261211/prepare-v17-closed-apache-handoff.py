"""Review one native closed SAPI check and exact inactive directory-mode repair."""
from pathlib import Path
import ast,base64,hashlib,json,subprocess,zlib
B=Path(__file__).resolve().parents[2];T=Path(__file__).resolve().parent
R=B/'releases/v17-closed-apache-20261211-r2'
assert not R.exists(),'PRESERVE_CLOSED_APACHE_PACKET'
sha=lambda b:hashlib.sha256(b).hexdigest()
prereq=json.loads((B/'docs/verification/v17-closed-apache-prerequisites-20261211-r1.json').read_bytes())
assert prereq['status']=='V17_CLOSED_APACHE_PREREQUISITES_PRESENT'
recovery=json.loads((B/'docs/verification/v17-current-recovery-owner-pass-20261211-r6.json').read_bytes())
assert recovery['current_encrypted_backup_verified']is True and recovery['current_isolated_restore_verified']is True
files={'worker.py':(T/'v17-closed-apache-worker.py').read_bytes(),'web/probe.php':(T/'v17-closed-apache-probe.php').read_bytes()}
compile(files['worker.py'],'closed-apache-worker','exec')
p=subprocess.run(['C:/xampp/php/php.exe','-n','-l',str(T/'v17-closed-apache-probe.php')],capture_output=True,timeout=10,creationflags=subprocess.CREATE_NO_WINDOW)
assert p.returncode==0,'PROBE_PHP_SYNTAX_REQUIRED'
checks=['python_syntax','php_syntax','actual_native_module_font_inventory_present','actual_generation4_backup_and_restore_receipt_present']
syntax=json.loads((B/'docs/verification/v17-closed-apache-syntax-20261211-r1.json').read_bytes())
assert syntax['status']=='NATIVE_EXACT_APACHE_SYNTAX_PASS'and syntax['exact_worker_sha256']==sha(files['worker.py'])
checks.append('exact_generated_configuration_actual_native_apache_syntax_pass')
worker=files['worker.py'].decode();probe=files['web/probe.php'].decode()
for value in ('getpass','mariadb-dump','apache2ctl','systemctl','sudo','oroconnect_unified_control'):
 assert value not in worker;checks.append('worker_no_'+value.replace('-','_'))
assert "os.geteuid()==33"in worker and "getenv('OROCONNECT_CLOSED_TOKEN')"in probe
checks.append('real_www_data_identity_and_nonce_required')
assert "($_SERVER['HTTP_HOST']??'')!=='127.0.0.1:33941'"in probe and "($_SERVER['REQUEST_METHOD']??'')!=='POST'"in probe
checks.append('fixed_loopback_host_method_path')
assert "is_uploaded_file"in probe and "only_exact_fictional_fixture_processed"in probe
checks.append('actual_multipart_and_exact_fixture')
assert "SET TRANSACTION READ ONLY"in probe and probe.count('SELECT ')==2 and 'information_schema.'in probe
for value in ('INSERT ','UPDATE ','DELETE ','ALTER ','CREATE ','DROP ','->store(','->upload('):assert value not in probe
checks.append('only_two_readonly_metadata_selects_no_application_row_or_evidence_storage_mutation')
assert "new IdentityEvidenceCipher($key,'fictional-native-sapi')"in probe and '$key=random_bytes(32)'in probe
checks.append('ephemeral_fixture_key_not_production_identity_key')
assert 'production_identity_key_read' in probe and "'full_registration_http_tested'=>false"in probe and "'native_android_tested'=>false"in probe
checks.append('acceptance_limits_explicit_not_fabricated')

program='FILES='+repr({n:base64.b64encode(zlib.compress(v,9)).decode()for n,v in files.items()})+'\nPINS='+repr({n:sha(v)for n,v in files.items()})+'\nNATIVE='+repr(prereq)+'\n'+r'''
from pathlib import Path,PurePosixPath
import base64,hashlib,json,os,re,stat,subprocess,zlib
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'
CONTROL=Path('/root/oroconnect-backups/v17-closed-apache-20261211-r1')
SOURCE=Path('/opt/oroconnect-v17-closed-apache-20261211-r1')
RUNTIME=Path('/run/oroconnect-v17-closed-apache-r1')
RELEASE=Path('/opt/oroconnect-official-release-20261211-v17-r1')
STAGE=Path('/root/oroconnect-backups/registration-v17-stage-20261211-r1')
RECOVERY=Path('/root/oroconnect-backups/v17-current-recovery-20261211-r4')
UNIT='oroconnect-v17-closed-apache-20261211-r1.service'
VHOSTS={'oroconnect.conf':'324d89fb1ec37194abaf9839332d1ef0d3de5d028874a518652a22ec84723663','oroconnect-ssl.conf':'d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32'}
def need(v,code):
 if not v:raise RuntimeError(code)
def trusted(p,mode=None,limit=1048576):
 s=p.lstat();need(p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and not s.st_mode&0o022 and s.st_size<=limit and(mode is None or stat.S_IMODE(s.st_mode)==mode),'ROOT_FILE_CUSTODY_REQUIRED')
 return p.read_bytes()
def digest(p):
 h=hashlib.sha256()
 with p.open('rb')as f:
  for b in iter(lambda:f.read(1048576),b''):h.update(b)
 return h.hexdigest()
def command(args):
 p=subprocess.run(args,stdin=subprocess.DEVNULL,capture_output=True,timeout=8)
 need(p.returncode==0 and len(p.stdout)<=65536,'BOUNDED_METADATA_COMMAND_REQUIRED');return p.stdout
def services():
 result={}
 for name in ('apache2.service','mariadb.service'):
  raw=command(['/usr/bin/systemctl','show',name,'--property=InvocationID,ActiveState','--no-pager']).decode()
  v=dict(x.split('=',1)for x in raw.splitlines()if '='in x);need(v.get('ActiveState')=='active','ACTIVE_CORE_SERVICE_REQUIRED');result[name]=v['InvocationID']
 return result
def unit_state():
 p=subprocess.run(['/usr/bin/systemctl','show',UNIT,'--property=LoadState,ActiveState,MainPID','--no-pager'],stdin=subprocess.DEVNULL,capture_output=True,text=True,timeout=5)
 need(p.returncode in (0,1,4),'BOUNDED_UNIT_METADATA_REQUIRED');return dict(x.split('=',1)for x in p.stdout.splitlines()if '='in x)
def record(name,value):
 p=CONTROL/name
 with p.open('x')as f:os.chmod(p,0o600);json.dump(value,f,indent=2);f.flush();os.fsync(f.fileno())
before=services()
for name,pin in VHOSTS.items():need(hashlib.sha256(trusted(Path('/etc/apache2/sites-available')/name)).hexdigest()==pin,'EXACT_R11_ROUTES_REQUIRED')
recovery=json.loads(trusted(RECOVERY/'RUN-RESULT.json',0o600))
need(recovery.get('status')=='CURRENT_V17_BACKUP_RESTORE_PASS_R11_REOPENED'and recovery.get('current_encrypted_backup_verified')is True and recovery.get('current_isolated_restore_verified')is True and recovery.get('manual_reopen_required')is False,'ACTUAL_SUCCESSFUL_CURRENT_RECOVERY_REQUIRED')
for mode in ('BACKUP','RESTORE'):
 r=json.loads(trusted(RECOVERY/(mode+'-RESULT.json'),0o600));c=json.loads(trusted(RECOVERY/(mode+'-CLOSURE.json'),0o600))
 need(r.get('status')=='PASS'and c.get('status')=='PASS'and c.get('unit_closed')is True and c.get('private_restore_runtime_empty_after_unit')is True,'RECOVERY_PHASE_PASS_AND_CLOSED_REQUIRED')
need(not any(os.path.lexists(p)for p in (CONTROL,SOURCE,RUNTIME))and unit_state().get('LoadState')=='not-found','EXCLUSIVE_CLOSED_SAPI_ATTEMPT_REQUIRED')
mem={x.split(':',1)[0]:int(x.split()[1])*1024 for x in Path('/proc/meminfo').read_text().splitlines()if x.startswith('MemAvailable:')}
need(mem['MemAvailable']>=4*1024**3,'FOUR_GIB_AVAILABLE_REQUIRED')
for row in NATIVE['files']:
 p=Path(row['path']);s=p.lstat();need(p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and not s.st_mode&0o022 and digest(p)==row['sha256'],'PINNED_INSTALLED_COMPONENT_REQUIRED')
inventory_raw=trusted(STAGE/'PAYLOAD-INVENTORY.json',0o400)
need(hashlib.sha256(inventory_raw).hexdigest()=='6398233a32a13c826c5e221f132a824bf3bfd81dfc79412af39f6b2cb85e5007','EXACT_REVIEWED_RUNTIME_INVENTORY_REQUIRED')
inventory=json.loads(inventory_raw)['inventory'];need(len(inventory)==670,'EXACT_670_RUNTIME_FILES_REQUIRED')
expected_files=set();expected_dirs={RELEASE}
for row in inventory:
 name=row['path'];rel=PurePosixPath(name)
 need(not rel.is_absolute()and '..'not in rel.parts and rel.as_posix()==name and '\\'not in name and ':'not in name,'CANONICAL_RUNTIME_MEMBER_REQUIRED')
 p=RELEASE/name;need(p not in expected_files,'NO_DUPLICATE_RUNTIME_MEMBER');expected_files.add(p)
 s=p.lstat();need(p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_gid==33 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==0o640 and digest(p)==row['sha256'],'EXACT_STAGED_RUNTIME_CUSTODY_AND_BYTES_REQUIRED')
 for parent in p.parents:
  if parent==RELEASE or parent.is_relative_to(RELEASE):expected_dirs.add(parent)
actual_files=set();actual_dirs={RELEASE}
for p in RELEASE.rglob('*'):
 s=p.lstat()
 if stat.S_ISDIR(s.st_mode):actual_dirs.add(p)
 elif stat.S_ISREG(s.st_mode):actual_files.add(p)
 else:raise RuntimeError('STAGED_SPECIAL_OR_SYMLINK_MEMBER_REFUSED')
need(actual_files==expected_files and actual_dirs==expected_dirs,'EXACT_STAGED_FILE_AND_DIRECTORY_SET_REQUIRED')
for p in expected_dirs:
 s=p.lstat();need(p.resolve()==p and stat.S_ISDIR(s.st_mode)and s.st_uid==0 and s.st_gid==33 and stat.S_IMODE(s.st_mode)in (0o700,0o750),'ONLY_INTENDED_INACTIVE_DIRECTORY_MODES_ALLOWED')
ssl=trusted(Path('/etc/apache2/sites-available/oroconnect-ssl.conf'))
server={}
for key in ('OROCONNECT_UNIFIED_CONFIG','OROCONNECT_UNIFIED_CONFIG_SHA256','OROCONNECT_RELEASE_EXECUTION_ENABLED','OROCONNECT_RELEASE_APPROVAL_SHA256'):
 values=re.findall(rb'^\s*SetEnv\s+'+key.encode()+rb'\s+"?([^"\s]+)"?\s*$',ssl,re.M)
 need(len(values)==1,'CURRENT_SERVER_ENV_BINDING_REQUIRED');server[key]=values[0].decode()
need(re.fullmatch('/etc/oroconnect/[A-Za-z0-9_./-]+',server['OROCONNECT_UNIFIED_CONFIG'])and server['OROCONNECT_RELEASE_EXECUTION_ENABLED']=='1','EXACT_CURRENT_RELEASE_ENVIRONMENT_REQUIRED')
for key in ('OROCONNECT_UNIFIED_CONFIG_SHA256','OROCONNECT_RELEASE_APPROVAL_SHA256'):need(re.fullmatch('[a-f0-9]{64}',server[key]),'EXACT_CURRENT_CONFIGURATION_PIN_REQUIRED')
for name,body in FILES.items():
 need(name in ('worker.py','web/probe.php'),'FIXED_COMPONENT_SOURCE_MEMBERS_REQUIRED')
 raw=zlib.decompress(base64.b64decode(body));need(len(raw)<=65536 and hashlib.sha256(raw).hexdigest()==PINS[name],'EXACT_PROBE_SOURCE_REQUIRED')
CONTROL.mkdir(mode=0o700);os.chmod(CONTROL,0o700)
record('ATTEMPT.json',dict(operation='CLOSED_NATIVE_APACHE_COMPONENT_ACCEPTANCE',payload_manifest_sha256='53016819bf931e9121064967537f1b045f9a3a73b198e50642ec7ebe1e316e6c',recovery_root=str(RECOVERY),production_migration=False,source_switch=False,automatic_retry=False))
changed=[]
for p in sorted(expected_dirs):
 if stat.S_IMODE(p.stat().st_mode)==0o700:os.chmod(p,0o750);changed.append(str(p.relative_to(RELEASE)))
record('INACTIVE-DIRECTORY-MODES.json',dict(directory_mode='0750',owner='root:www-data',changed_directories=changed,exact_file_bytes_unchanged=True,private_config_key_backup_modes_unchanged=True))
for p in (SOURCE,SOURCE/'web'):
 p.mkdir(mode=0o750);os.chmod(p,0o750);os.chown(p,0,33)
for name,body in FILES.items():
 p=SOURCE/name
 with p.open('xb')as f:f.write(zlib.decompress(base64.b64decode(body)))
 os.chmod(p,0o640);os.chown(p,0,33)
RUNTIME.mkdir(mode=0o700);os.chmod(RUNTIME,0o700);os.chown(RUNTIME,33,33)
(RUNTIME/'tmp').mkdir(mode=0o700);os.chown(RUNTIME/'tmp',33,33)
tess=next(v['sha256']for v in NATIVE['files']if v['path']=='/usr/bin/tesseract')
params=dict(server_environment=server,extension_dir=NATIVE['php']['extension_dir'],tesseract_sha256=tess,admin_sha256=digest(RELEASE/'public/index.html'))
with (RUNTIME/'PARAMETERS.json').open('x')as f:json.dump(params,f)
os.chmod(RUNTIME/'PARAMETERS.json',0o600);os.chown(RUNTIME/'PARAMETERS.json',33,33)
command(['/usr/sbin/runuser','-u','www-data','--','/usr/bin/test','-r',str(RELEASE/'backend/config/UnifiedDevelopment.php')])
command(['/usr/sbin/runuser','-u','www-data','--','/usr/bin/test','-r',str(RELEASE/'public/index.html')])
args=['/usr/bin/systemd-run','--quiet','--wait','--collect','--expand-environment=no','--unit='+UNIT]
properties=['Type=exec','User=www-data','Group=www-data','UMask=0077','CPUQuota=100%','CPUAffinity='+str(min(os.sched_getaffinity(0))),
 'MemoryMax=768M','MemorySwapMax=0','MemoryAccounting=yes','TasksMax=64','RuntimeMaxSec=90','TimeoutStopSec=15','KillMode=control-group','SendSIGKILL=no',
 'LimitCORE=0','NoNewPrivileges=yes','PrivateTmp=yes','PrivateDevices=yes','ProtectSystem=strict','ProtectHome=yes','ProtectKernelTunables=yes','ProtectKernelModules=yes',
 'ProtectKernelLogs=yes','ProtectControlGroups=yes','RestrictNamespaces=yes','RestrictAddressFamilies=AF_UNIX AF_INET','IPAddressDeny=any','IPAddressAllow=127.0.0.1/32',
 'ReadWritePaths='+str(RUNTIME),'InaccessiblePaths=/run/mysqld /var/run/mysqld /var/lib/php/sessions',
 'Environment=PATH=/usr/bin:/usr/sbin LANG=C.UTF-8']
for prop in properties:args+=['--property='+prop]
args+=['/usr/bin/python3','-I','-S','-B',str(SOURCE/'worker.py')]
with (CONTROL/'UNIT.private.log').open('xb')as log:
 p=subprocess.run(args,stdin=subprocess.DEVNULL,stdout=log,stderr=log,timeout=115)
state=unit_state();closed=state.get('LoadState')=='not-found'or(state.get('ActiveState')in ('inactive','failed')and state.get('MainPID')=='0')
component=None
if closed and (RUNTIME/'RESULT.json').is_file():
 raw=(RUNTIME/'RESULT.json').read_bytes();need(len(raw)<=65536,'BOUNDED_COMPONENT_RESULT_REQUIRED');component=json.loads(raw)
if closed:os.chown(RUNTIME,0,0);os.chmod(RUNTIME,0o700)
unchanged=before==services()and all(hashlib.sha256(trusted(Path('/etc/apache2/sites-available')/name)).hexdigest()==pin for name,pin in VHOSTS.items())
complete=p.returncode==0 and closed and unchanged and component is not None and component.get('status')=='V17_NATIVE_CLOSED_APACHE_COMPONENTS_PASS'
result=dict(status='V17_NATIVE_CLOSED_APACHE_PASS'if complete else'V17_NATIVE_CLOSED_APACHE_STOP_PRESERVE',component=component,
 unit_exit_code=p.returncode,unit_closed=closed,core_service_generations_and_routes_unchanged=unchanged,
 inactive_source_directories_corrected=len(changed),private_runtime_secured_after_unit=closed,production_database_writes=0,
 public_registration_enabled=False,production_release_switched=False,services_restarted=False,sms_sent=0,
 official_download_changed=False,automatic_retry=False,full_registration_http_tested=False,native_android_tested=False)
record('RESULT.json',result);print(json.dumps(result),flush=True)
need(complete,'PRESERVE_CLOSED_APACHE_RESULT')
'''
compile(program,'closed-apache-root-operator','exec')
assert program.index('actual_files==expected_files')<program.index('os.chmod(p,0o750)')
checks.append('all670_files_and_exact_directories_verified_before_chmod')
assert "stat.S_IMODE(s.st_mode)in (0o700,0o750)"in program and 'os.chmod(RELEASE.parent'not in program
checks.append('only_inactive_root_owned_group33_directories700_to750')
assert "'-u','www-data'"in program and "'User=www-data'"in program
checks.append('actual_apache_traversal_probe_and_nonroot_unit')
assert "'MemoryMax=768M'"in program and "'IPAddressDeny=any'"in program and 'ProtectSystem=strict'in program
checks.append('resource_and_local_only_network_limits')
assert "'InaccessiblePaths=/run/mysqld /var/run/mysqld /var/lib/php/sessions'"in program
checks.append('live_unix_sockets_and_sessions_inaccessible_fixed_metadata_only_tcp_client')
for sql in ('CREATE DATABASE','ALTER TABLE','DROP TABLE','INSERT INTO'):assert sql not in program
checks.append('no_ddl_seed_or_application_rows')
command="(\nset +x\nset +v\nset -eu\numask 077\nif /usr/bin/timeout --foreground 150s /usr/bin/python3 -I -S -B - <<'ORO_V17_CLOSED_APACHE_ONCE'\n"+program+"\nORO_V17_CLOSED_APACHE_ONCE\nthen oro_sapi_exit=0; else oro_sapi_exit=$?; fi\nprintf 'V17_CLOSED_APACHE_EXIT_CODE=%s\\n' \"$oro_sapi_exit\"\nexit \"$oro_sapi_exit\"\n)\n"
R.mkdir()
for name,raw in files.items():
 p=R/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)
(R/'CLOSED-APACHE-ONCE.COMMAND.txt').write_text(command,encoding='utf-8',newline='\n')
review=dict(status='V17_CLOSED_APACHE_OFFLINE_PREPARATION_PASS',checks_passed=len(checks),checks=checks,
 source_sha256={name:sha(raw)for name,raw in files.items()},command_sha256=sha(command.encode()),
 existing_backup_restore_pass_preserved=True,backup_repeated=False,apk_rebuilt=False,
 actual_component_execution=False,inactive_directory_repair_executed=False,production_changed=False,
 prior_unexecuted_packet_preserved='v17-closed-apache-20261211-r1; MPM directives moved after module loading before any root execution',
 exact_generated_native_apache_syntax='PASS',
 staged_root_mode_observed='SSH metadata confirms root:33 mode0700; correction remains pending')
(R/'OFFLINE-REVIEW.json').write_text(json.dumps(review,indent=2)+'\n',encoding='utf-8',newline='\n')
(R/'README.txt').write_text('''CLOSED NATIVE UBUNTU APACHE COMPONENT ACCEPTANCE - ONE ROOT RUN
Requires the saved successful r6 encrypted backup AND isolated restore receipts.
No backup or passphrase prompt. No maintenance, live vhost change, public route,
database DDL, account or transaction write, email, SMS, APK build/publication.

Verifies exact670 staged file bytes/custody and directory set BEFORE correcting
only root:www-data inactive release directories from0700 to intended0750. Private
configuration, evidence, keys and backup modes stay unchanged. Actual www-data
traversal is checked. This fixes the source staging's umask0077 masking0750.

A new bounded www-data unit starts a short-lived Apache listener ONLY on
127.0.0.1:33941. Its fixed probe requires a fresh nonce, exact host/path/POST,
and processes only the exact generated FICTIONAL text PNG. It loads the actual
staged Composer/backend files and unchanged active private configuration as
Apache; confirms existing core restrictions; tests native multipart/GCM domain
separation with an EPHEMERAL fixture key, actual Tesseract, read-only PDO schema
metadata, and readability of the exact official compiled admin entry. The live
database receives only connection/session initialization and2 read-only schema
SELECTs; no resident/transaction rows. Production evidence/key files are unused.

This is COMPONENT acceptance. It does not prove full admitted registration HTTP,
genuine Gmail delivery, staff manual decision, browser rendering or physical
Android registration. Those are separate actual acceptance/policy gates. No
institutional approval or missing migration is fabricated. The photo table is
reported present/absent without executing SQL. Runtime is protected after unit
closure; logs remain private. On any stop preserve output, do not rerun.
Return sanitized JSON and V17_CLOSED_APACHE_EXIT_CODE.
''',encoding='utf-8',newline='\n')
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p.read_bytes())+'  '+p.relative_to(R).as_posix()+'\n'for p in sorted(R.rglob('*'))if p.is_file()),encoding='ascii',newline='\n')
print(json.dumps({k:v for k,v in review.items()if k not in ('checks','source_sha256')}))
