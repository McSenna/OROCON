"""New recovery generation after proved maintenance failure, before any backup."""
from pathlib import Path
import ast,base64,hashlib,json,runpy,zlib
B=Path(__file__).resolve().parents[2];T=B/'tools/final-release-20261211'
P=B/'releases/v17-current-recovery-20261211-r3';OLD=B/'releases/v17-current-recovery-20261211-r2'
R=B/'releases/v17-current-recovery-20261211-r4'
sha=lambda b:hashlib.sha256(b).hexdigest()
assert not R.exists(),'PRESERVE_NEW_GENERATION_REVIEW'
for parent in(P,OLD):
    for line in(parent/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
        pin,name=line.split('  ',1);assert sha((parent/name).read_bytes())==pin
prior=json.loads((P/'OFFLINE-REVIEW.json').read_bytes());control=(T/'v17-current-recovery-control.py').read_bytes()
worker=(OLD/'worker.py').read_bytes()
oldroot=b'/root/oroconnect-backups/v17-current-recovery-20261211-r1';newroot=b'/root/oroconnect-backups/v17-current-recovery-20261211-r2'
assert worker.count(oldroot)==1 and worker.count(b'-v17-20261211-r1.service')==1
worker=worker.replace(oldroot,newroot).replace(b'-v17-20261211-r1.service',b'-v17-20261211-r2.service')
def functions(raw):
    text=raw.decode();return {n.name:ast.get_source_segment(text,n)for n in ast.parse(text).body if isinstance(n,ast.FunctionDef)}
before=functions((P/'control.py').read_bytes());after=functions(control)
assert before.keys()==after.keys()and {n for n in before if before[n]!=after[n]}=={'https','unit_closed','run'}
assert newroot in control and b'/var/lib/oroconnect-v17-backup-window-20261211-r2'in control
ns=runpy.run_path(str(T/'v17-current-recovery-control.py'),run_name='offline_gate_correction_review');checks=[]
def check(v,name):assert v,name;checks.append(name)
run=after['run']
check(run.index('os.chmod(GATE,0o755)')<run.index("with (GATE/'active').open")<run.index("'-f',str(GATE/'active')")<run.index('replace_vhost(name,body,pin)'),'gate_mode_and_actual_apache_probe_before_any_route_write')
check("s.st_uid==0 and s.st_gid==0"in run and "stat.S_IMODE(s.st_mode)==0o755"in run,'root_owned_nonsecret_directory_exact_mode')
check("os.chmod(GATE/'active',0o444)"in run and "'-r',str(GATE/'active')"in run,'readonly_flag_and_apache_read_test')
check('os.chmod(ROOT'not in control.decode(),'private_backup_root_permissions_not_broadened')
check(before['baseline']==after['baseline'],'logical_datadir_fix_and_private_storage_bounds_preserved')
check(before['reopen']==after['reopen'],'exact_r11_reopen_body_preserved')
def response(status):return b'fixture\nHTTP_CODE='+status.encode()
def simulate(statuses):
    it=iter(statuses);ns['https'].__globals__['command']=lambda *a,**k:response(next(it))
    ns['https'](503)
simulate(['503','503']);checks.append('both_503_probes_required')
for statuses,expected in [(['200'],'MAINTENANCE_ROOT_HTTP_503_REQUIRED_GOT_200'),
                          (['503','500'],'MAINTENANCE_CAPABILITIES_HTTP_503_REQUIRED_GOT_500'),
                          (['bad'],'MAINTENANCE_ROOT_HTTP_503_REQUIRED_GOT_UNKNOWN')]:
    try:simulate(statuses)
    except RuntimeError as e:check(str(e)==expected,'safe_exact_route_status_diagnostic')
    else:raise AssertionError('FAILED_GATE_ADMITTED')
native=json.loads((B/'docs/verification/v17-gate-umask-native-20261211-r1.json').read_bytes())
check(native['status']=='NATIVE_POSIX_GATE_UMASK_REGRESSION_PASS'and native['private_fixture_parent_mode']=='0o700','actual_linux_umask_and_private_parent_regression')
for name,raw in [('worker',worker),('control',control)]:compile(raw,name,'exec')
R.mkdir();(R/'worker.py').write_bytes(worker);(R/'control.py').write_bytes(control)
files={'worker.py':worker,'control.py':control};pins={n:sha(b)for n,b in files.items()}
header='FILES='+repr({n:base64.b64encode(zlib.compress(b,9)).decode()for n,b in files.items()})+'\nPINS='+repr(pins)+'\nOLD_CONTROL_PIN='+repr(prior['control_sha256'])+'\nOLD_WORKER_PIN='+repr(prior['unchanged_worker_sha256'])+'\n'
program=header+r'''
from pathlib import Path
import base64,hashlib,json,os,pwd,stat,subprocess,zlib
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'
old=Path('/root/oroconnect-backups/v17-current-recovery-20261211-r1');root=Path('/root/oroconnect-backups/v17-current-recovery-20261211-r2')
def trusted(p,mode,pin=None):
 s=p.lstat();assert p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==mode and s.st_size<=1048576,'PRIVATE_PRIOR_RECOVERY_CUSTODY_REQUIRED'
 raw=p.read_bytes()
 if pin:assert hashlib.sha256(raw).hexdigest()==pin,'PRESERVED_PRIOR_SOURCE_CHANGED'
 return raw
assert old.resolve()==old and old.stat().st_uid==0 and stat.S_IMODE(old.stat().st_mode)==0o700
trusted(old/'control.py',0o400,OLD_CONTROL_PIN);trusted(old/'worker.py',0o400,OLD_WORKER_PIN)
library=trusted(old/'recovery-library-r5.py',0o400,'e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36')
v=json.loads(trusted(old/'RUN-RESULT.json',0o600))
assert v['status']=='CURRENT_RECOVERY_STOP_PRESERVE'and v['safe_code']=='MAINTENANCE_HTTPS_STATUS_REQUIRED'and v['r11_original_routes_restored']is True and v['manual_reopen_required']is False,'PROVED_PRIOR_WINDOW_ROLLBACK_REQUIRED'
assert v['current_encrypted_backup_verified']is False and v['current_isolated_restore_verified']is False and v['ddl_executed']is False and v['application_release_changed']is False,'NO_PRIOR_BACKUP_OR_DEPLOY_REQUIRED'
for mode in('BACKUP','RESTORE'):
 assert not any(p.name.startswith(mode+'-')for p in old.iterdir()),'PRESERVE_ANY_PRIOR_BACKUP_ATTEMPT_NO_RETRY'
 unit='oroconnect-official-recovery-'+mode.lower()+'-v17-20261211-r1.service'
 p=subprocess.run(['/usr/bin/systemctl','show',unit,'--property=LoadState,ActiveState','--no-pager'],capture_output=True,text=True,timeout=5)
 state=dict(x.split('=',1)for x in p.stdout.splitlines()if '='in x)
 assert p.returncode in(0,1,4)and state.get('LoadState')=='not-found','NO_PRIOR_RECOVERY_UNIT_REQUIRED'
pins={'oroconnect.conf':'324d89fb1ec37194abaf9839332d1ef0d3de5d028874a518652a22ec84723663','oroconnect-ssl.conf':'d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32'}
for name,pin in pins.items():trusted(Path('/etc/apache2/sites-available')/name,0o644,pin)
assert not os.path.lexists(root)and not os.path.lexists('/var/lib/oroconnect-v17-backup-window-20261211-r2'),'FRESH_GENERATION_REQUIRED_NO_RETRY'
assert pwd.getpwnam('www-data').pw_uid==33 and pwd.getpwnam('www-data').pw_gid==33 and os.access('/usr/sbin/runuser',os.X_OK),'ACTUAL_APACHE_ACCOUNT_PROBE_REQUIRED'
bodies={}
for name,body in FILES.items():
 assert name in('worker.py','control.py')
 raw=zlib.decompress(base64.b64decode(body));assert len(raw)<=65536 and hashlib.sha256(raw).hexdigest()==PINS[name],'EXACT_CORRECTED_SOURCE_REQUIRED'
 compile(raw,name,'exec');bodies[name]=raw
parent=root.parent;s=parent.lstat();assert parent.resolve()==parent and s.st_uid==0 and stat.S_ISDIR(s.st_mode)and not s.st_mode&0o022
root.mkdir(mode=0o700)
for name in('gnupg','restore-runtime','configuration-before'):(root/name).mkdir(mode=0o700)
for name,body in dict(bodies,**{'recovery-library-r5.py':library}).items():
 p=root/name
 with p.open('xb')as f:f.write(body);f.flush();os.fsync(f.fileno())
 os.chmod(p,0o400)
with (root/'PREVIOUS-FAILED-WINDOW.json').open('x')as f:
 os.chmod(root/'PREVIOUS-FAILED-WINDOW.json',0o600);json.dump(dict(previous_root=str(old),previous_result_sha256=hashlib.sha256((old/'RUN-RESULT.json').read_bytes()).hexdigest(),prior_r11_rollback_verified=True,prior_backup_attempts=0,old_state_preserved=True,correction='Explicit nonsecret flag modes and actual www-data stat/read before live route changes'),f)
print('FAILED_WINDOW_PRESERVED_FRESH_UNUSED_BACKUP_GENERATION_READY',flush=True)
os.execv('/usr/bin/python3',['/usr/bin/python3','-I','-S','-B',str(root/'control.py'),'--current-backup-and-restore'])
'''
compile(program,'<fresh-gate-corrected-recovery>','exec')
command="(\nset +x\nset +v\nset -eu\numask 077\nif /usr/bin/timeout --foreground 2400s /usr/bin/python3 -I -S -B - <<'ORO_V17_VERIFIED_GATE_RECOVERY'\n"+program+"\nORO_V17_VERIFIED_GATE_RECOVERY\nthen oro_recovery_exit=0; else oro_recovery_exit=$?; fi\nprintf 'V17_VERIFIED_GATE_RECOVERY_EXIT_CODE=%s\\n' \"$oro_recovery_exit\"\nexit \"$oro_recovery_exit\"\n)\n"
(R/'BACKUP-RESTORE-VERIFIED-GATE.COMMAND.txt').write_text(command,encoding='utf-8',newline='\n')
reopen=(P/'REOPEN-ONLY-IF-NEEDED.COMMAND.txt').read_text()
assert prior['control_sha256']in reopen and '/root/oroconnect-backups/v17-current-recovery-20261211-r1/control.py'in reopen
reopen=reopen.replace(prior['control_sha256'],pins['control.py']).replace('/root/oroconnect-backups/v17-current-recovery-20261211-r1/control.py','/root/oroconnect-backups/v17-current-recovery-20261211-r2/control.py')
(R/'REOPEN-ONLY-IF-NEEDED.COMMAND.txt').write_text(reopen,encoding='utf-8',newline='\n')
review=dict(status='CURRENT_RECOVERY_GATE_PERMISSION_CORRECTION_REVIEW_PASS',affected_checks=len(checks),checks=checks,
    prior_encryption_worker_reused_with_new_root_and_unit_only=True,old_scope_guards_reused=True,
    native_posix_umask_regression='PASS',actual_apache_uid33_probe='REQUIRED_BEFORE_ANY_ROUTE_WRITE',
    old_failed_window_preserved=True,requires_no_prior_backup_attempt=True,root_generation=2,
    source_sha256=pins,command_sha256=sha(command.encode()),reopen_command_sha256=sha(reopen.encode()),
    actual_backup_started=False,actual_restore_started=False,production_changed=False)
(R/'OFFLINE-REVIEW.json').write_text(json.dumps(review,indent=2)+'\n',encoding='utf-8',newline='\n')
(R/'README.txt').write_text('''VERIFIED NONSECRET GATE - CURRENT BACKUP/RESTORE, FRESH GENERATION
Previous maintenance attempt failed before any backup unit and restored exact
R11 routes. The root-owned nonsecret gate inherited0700 from umask0077, so Apache
could not stat the marker. The correction explicitly sets ONLY that gate0755
and marker0444 and requires actual www-data test-f/test-r before route writes.
Private backup/config/credential directories stay0700/0400/0600 as applicable.
The POSIX umask regression passed on the actual VPS in a fictional temp fixture.

The root command verifies the saved failed-window result, exact restored R11
hashes and absence of any old backup/restore attempt or unit. It preserves the
entire old root/window and uses new generation2 paths/units. The logical datadir
binding correction remains. No old marker is deleted or reused; no backup is
automatically retried. The actual backup/restore authorization remains unused.

Run ONCE during a temporary maintenance window with no staff writes. Keep console
open and enter the passphrase only at hidden prompts. Return final sanitized JSON
and V17_VERIFIED_GATE_RECOVERY_EXIT_CODE. Preserve any stop without rerunning.
If manual_reopen_required:true, use this folder's updated REOPEN-ONLY command
after test units close. This is backup and RAM/socket-only restore, then return
to R11: no migration, release switch, public registration, SMS or APK publication.
''',encoding='utf-8',newline='\n')
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p.read_bytes())+'  '+p.name+'\n'for p in sorted(R.iterdir())if p.is_file()),encoding='ascii',newline='\n')
print(json.dumps({k:v for k,v in review.items()if k not in('checks','source_sha256')}))
