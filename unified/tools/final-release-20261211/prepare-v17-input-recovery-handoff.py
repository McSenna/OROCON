"""Offline preparation of one owner-executed recovery after confirmed short input.

No network, secret input, maintenance or backup is performed by this preparer.
The prior generation and its consumed attempt are never reused or modified.
"""
from pathlib import Path
import ast,base64,copy,hashlib,json,types,zlib

B=Path(__file__).resolve().parents[2]
P=B/'releases/v17-current-recovery-20261211-r4'
R=B/'releases/v17-current-recovery-20261211-r5'
sha=lambda b:hashlib.sha256(b).hexdigest()
assert not R.exists(),'PRESERVE_REVIEWED_INPUT_HANDOFF'
for line in (P/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
    pin,name=line.split('  ',1)
    assert sha((P/name).read_bytes())==pin,'PRESERVED_R4_PACKET_CHANGED'
prior=json.loads((P/'OFFLINE-REVIEW.json').read_bytes())
oldroot='/root/oroconnect-backups/v17-current-recovery-20261211-r2'
newroot='/root/oroconnect-backups/v17-current-recovery-20261211-r3'
oldgate='/var/lib/oroconnect-v17-backup-window-20261211-r2'
newgate='/var/lib/oroconnect-v17-backup-window-20261211-r3'
oldunit='-v17-20261211-r2.service'
newunit='-v17-20261211-r3.service'
files={}
checks=[]
for name in ('worker.py','control.py'):
    raw=(P/name).read_bytes()
    assert sha(raw)==prior['source_sha256'][name]
    assert raw.count(oldroot.encode())==1 and raw.count(oldunit.encode())==1
    updated=raw.replace(oldroot.encode(),newroot.encode()).replace(oldunit.encode(),newunit.encode())
    if name=='control.py':
        assert updated.count(oldgate.encode())==1
        updated=updated.replace(oldgate.encode(),newgate.encode())
    # Prove there are no functional changes to either accepted source.
    restored=updated.replace(newroot.encode(),oldroot.encode()).replace(newunit.encode(),oldunit.encode()).replace(newgate.encode(),oldgate.encode())
    assert restored==raw
    compile(updated,name,'exec');files[name]=updated
    checks.append(name+'_only_root_unit_and_nonsecret_gate_generation_changed')

guard=r'''
def verify_previous(run,backup,closure,attempt,launch,worker_pin):
 def need(value,code):
  if not value:raise RuntimeError(code)
 need(run.get('status')=='CURRENT_RECOVERY_STOP_PRESERVE' and run.get('safe_code')=='CURRENT_BACKUP_STOP_PRESERVE','EXACT_PREVIOUS_INPUT_STOP_REQUIRED')
 for key,value in {'r11_original_routes_restored':True,'core_service_generations_preserved':True,
   'manual_reopen_required':False,'current_encrypted_backup_verified':False,
   'current_isolated_restore_verified':False,'production_database_restore':False,
   'ddl_executed':False,'application_release_changed':False,'registration_enabled':False,
   'sms_sent':0,'credentials_printed':False,'automatic_retry':False}.items():
  need(type(run.get(key)) is type(value) and run.get(key)==value,'PREVIOUS_R11_REOPEN_AND_NO_DEPLOYMENT_REQUIRED')
 need(backup.get('status')=='FAIL_PRESERVE_NO_RETRY' and backup.get('mode')=='backup'
   and backup.get('phase')=='HIDDEN_INPUT' and backup.get('safe_reason')=='BACKUP_PASSPHRASE_LENGTH_REQUIRED'
   and backup.get('details')=={} and backup.get('production_restore_executed') is False
   and backup.get('application_release_executed') is False and backup.get('credentials_printed') is False
   and backup.get('automatic_retry') is False,'PREVIOUS_STOP_BEFORE_ANY_PRIVATE_BACKUP_REQUIRED')
 need(closure.get('status')=='FAIL_PRESERVE_NO_RETRY' and closure.get('mode')=='backup'
   and closure.get('systemd_run_exit_code')==1 and closure.get('unit_closed') is True
   and closure.get('production_generations_unchanged') is True
   and closure.get('private_restore_runtime_empty_after_unit') is True
   and closure.get('production_restore_executed') is False and closure.get('deployment_executed') is False
   and closure.get('automatic_retry') is False,'PREVIOUS_RECOVERY_UNIT_CLOSURE_REQUIRED')
 need(attempt.get('mode')=='backup' and attempt.get('database')=='oro_live_v2'
   and attempt.get('source_sha256')==worker_pin and attempt.get('automatic_retry') is False,'PREVIOUS_ATTEMPT_SOURCE_BINDING_REQUIRED')
 need(launch.get('unit')=='oroconnect-official-recovery-backup-v17-20261211-r2.service'
   and launch.get('source_sha256')==worker_pin and launch.get('automatic_retry') is False,'PREVIOUS_LAUNCH_BINDING_REQUIRED')
'''
ns={};exec(compile(guard,'<prior-input-stop-guard>','exec'),ns)
worker_pin=prior['source_sha256']['worker.py']
good=[dict(status='CURRENT_RECOVERY_STOP_PRESERVE',safe_code='CURRENT_BACKUP_STOP_PRESERVE',
 r11_original_routes_restored=True,core_service_generations_preserved=True,manual_reopen_required=False,
 current_encrypted_backup_verified=False,current_isolated_restore_verified=False,production_database_restore=False,
 ddl_executed=False,application_release_changed=False,registration_enabled=False,sms_sent=0,credentials_printed=False,automatic_retry=False),
 dict(status='FAIL_PRESERVE_NO_RETRY',mode='backup',phase='HIDDEN_INPUT',safe_reason='BACKUP_PASSPHRASE_LENGTH_REQUIRED',
 details={},production_restore_executed=False,application_release_executed=False,credentials_printed=False,automatic_retry=False),
 dict(status='FAIL_PRESERVE_NO_RETRY',mode='backup',systemd_run_exit_code=1,unit_closed=True,
 production_generations_unchanged=True,private_restore_runtime_empty_after_unit=True,
 production_restore_executed=False,deployment_executed=False,automatic_retry=False),
 dict(mode='backup',database='oro_live_v2',source_sha256=worker_pin,automatic_retry=False),
 dict(unit='oroconnect-official-recovery-backup-v17-20261211-r2.service',source_sha256=worker_pin,automatic_retry=False)]
ns['verify_previous'](*good,worker_pin);checks.append('exact_input_only_stop_admitted')
for index,key,value in [(0,'r11_original_routes_restored',False),(0,'manual_reopen_required',True),
 (0,'current_encrypted_backup_verified',True),(0,'ddl_executed',True),(0,'sms_sent',False),
 (1,'phase','BACKUP'),(1,'safe_reason','OTHER'),(1,'details',{'artifacts':{}}),
 (1,'credentials_printed',True),(2,'unit_closed',False),(2,'private_restore_runtime_empty_after_unit',False),
 (2,'production_generations_unchanged',False),(3,'source_sha256','0'*64),(4,'unit','other.service')]:
    bad=copy.deepcopy(good);bad[index][key]=value
    try:ns['verify_previous'](*bad,worker_pin)
    except RuntimeError:checks.append('denied_'+str(index)+'_'+key)
    else:raise AssertionError('UNSAFE_PRIOR_STATE_ACCEPTED')

# Test the unchanged real phrase routine with fictional in-memory input only.
source=(B/'tools/production-recovery-r5/00-STAGE.READABLE.COMMAND.txt').read_text()
marker='OROCONNECT_REVIEWED_RECOVERY_SOURCE_END'
library=source.split("<<'"+marker+"'\n",1)[1].split('\n'+marker+'\n',1)[0].encode()+b'\n'
assert sha(library)=='e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36'
engine={'__name__':'offline_phrase_boundary','__file__':'OFFLINE_ONLY'}
exec(compile(library,'<accepted-engine>','exec'),engine)
engine['sys']=types.SimpleNamespace(stdin=types.SimpleNamespace(isatty=lambda:True))
for length in (19,20,256,257):
    answers=iter(['x'*length,'x'*length])
    engine['getpass']=types.SimpleNamespace(GetPassWarning=UserWarning,getpass=lambda _:next(answers))
    try:value=engine['phrase'](True)
    except engine['Stop'] as e:
        assert length in(19,257) and str(e)=='BACKUP_PASSPHRASE_LENGTH_REQUIRED'
    else:
        assert length in(20,256) and len(value)==length
        for i in range(len(value)):value[i]=0
    checks.append('unchanged_private_input_ascii_boundary_'+str(length))

pins={name:sha(raw)for name,raw in files.items()}
header='FILES='+repr({name:base64.b64encode(zlib.compress(raw,9)).decode()for name,raw in files.items()})+'\nPINS='+repr(pins)+'\nOLD_PINS='+repr(prior['source_sha256'])+'\n'
program=header+guard+r'''
from pathlib import Path
import base64,hashlib,json,os,pwd,stat,subprocess,zlib
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'
old=Path('/root/oroconnect-backups/v17-current-recovery-20261211-r2')
root=Path('/root/oroconnect-backups/v17-current-recovery-20261211-r3')
def directory(p,mode):
 s=p.lstat();assert p.resolve()==p and stat.S_ISDIR(s.st_mode) and s.st_uid==0 and stat.S_IMODE(s.st_mode)==mode,'PRIVATE_RECOVERY_DIRECTORY_CUSTODY_REQUIRED'
def trusted(p,mode,pin=None):
 s=p.lstat();assert p.resolve()==p and stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==mode and s.st_size<=1048576,'PRIVATE_PRIOR_RECOVERY_CUSTODY_REQUIRED'
 raw=p.read_bytes()
 if pin:assert hashlib.sha256(raw).hexdigest()==pin,'PRESERVED_PRIOR_SOURCE_CHANGED'
 return raw
directory(old,0o700)
for name,pin in OLD_PINS.items():trusted(old/name,0o400,pin)
library=trusted(old/'recovery-library-r5.py',0o400,'e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36')
names=('RUN-RESULT.json','BACKUP-RESULT.json','BACKUP-CLOSURE.json','BACKUP-ATTEMPT.json','BACKUP-LAUNCH.json')
receipts={name:trusted(old/name,0o600)for name in names}
verify_previous(*(json.loads(receipts[name])for name in names),OLD_PINS['worker.py'])
assert not any(p.name.startswith('RESTORE-')for p in old.iterdir()),'PRESERVE_ANY_PRIOR_RESTORE_ATTEMPT'
directory(old/'restore-runtime',0o700)
assert not any((old/'restore-runtime').iterdir()),'PRIOR_PRIVATE_RUNTIME_NOT_EMPTY'
for p in old.iterdir():
 assert not (p.name.endswith('.gpg') and p.name not in ('crypto-synthetic.gpg','crypto-corrupted.gpg')),'PRESERVE_ANY_PRIOR_PRIVATE_CIPHERTEXT'
for name in ('database.sql.gz.gpg','application.tar.gz.gpg','database-account-grants.txt.gz.gpg'):
 assert not os.path.lexists(old/name),'PRESERVE_ANY_PRIOR_PRIVATE_BACKUP_ARTIFACT'
for mode in ('backup','restore'):
 unit='oroconnect-official-recovery-'+mode+'-v17-20261211-r2.service'
 p=subprocess.run(['/usr/bin/systemctl','show',unit,'--property=LoadState,ActiveState','--no-pager'],stdin=subprocess.DEVNULL,capture_output=True,text=True,timeout=5)
 state=dict(x.split('=',1)for x in p.stdout.splitlines()if '='in x)
 assert p.returncode in(0,1,4) and state.get('LoadState')=='not-found','NO_PRIOR_RECOVERY_UNIT_REQUIRED'
vhosts={'oroconnect.conf':'324d89fb1ec37194abaf9839332d1ef0d3de5d028874a518652a22ec84723663','oroconnect-ssl.conf':'d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32'}
for name,pin in vhosts.items():trusted(Path('/etc/apache2/sites-available')/name,0o644,pin)
assert not os.path.lexists(root) and not os.path.lexists('/var/lib/oroconnect-v17-backup-window-20261211-r3'),'FRESH_GENERATION_REQUIRED_NO_RETRY'
assert pwd.getpwnam('www-data').pw_uid==33 and pwd.getpwnam('www-data').pw_gid==33 and os.access('/usr/sbin/runuser',os.X_OK),'ACTUAL_APACHE_ACCOUNT_PROBE_REQUIRED'
bodies={}
for name,body in FILES.items():
 assert name in ('worker.py','control.py')
 raw=zlib.decompress(base64.b64decode(body));assert len(raw)<=65536 and hashlib.sha256(raw).hexdigest()==PINS[name],'EXACT_REVIEWED_SOURCE_REQUIRED'
 compile(raw,name,'exec');bodies[name]=raw
parent=root.parent;s=parent.lstat()
assert parent.resolve()==parent and s.st_uid==0 and stat.S_ISDIR(s.st_mode) and not s.st_mode&0o022,'BACKUP_PARENT_CUSTODY_REQUIRED'
root.mkdir(mode=0o700)
for name in ('gnupg','restore-runtime','configuration-before'):(root/name).mkdir(mode=0o700)
for name,body in dict(bodies,**{'recovery-library-r5.py':library}).items():
 p=root/name
 with p.open('xb')as f:f.write(body);f.flush();os.fsync(f.fileno())
 os.chmod(p,0o400)
with (root/'PREVIOUS-INPUT-STOP.json').open('x')as f:
 os.chmod(root/'PREVIOUS-INPUT-STOP.json',0o600)
 json.dump(dict(previous_root=str(old),receipts_sha256={name:hashlib.sha256(raw).hexdigest()for name,raw in receipts.items()},
  prior_backup_worker_attempts=1,prior_private_backup_artifacts=0,prior_restore_attempts=0,
  previous_generation_preserved=True,owner_confirmed_short_or_blank_input=True,
  engine_changed=False,automatic_retry=False),f);f.flush();os.fsync(f.fileno())
print('PRIOR_INPUT_STOP_PRESERVED_FRESH_OWNER_EXECUTED_GENERATION_READY',flush=True)
print('HIDDEN_INPUT_REQUIRES_20_TO_256_ASCII_CHARACTERS_SAVE_OFFLINE_CONFIRM_TWICE_REUSE_FOR_RESTORE',flush=True)
os.execv('/usr/bin/python3',['/usr/bin/python3','-I','-S','-B',str(root/'control.py'),'--current-backup-and-restore'])
'''
compile(program,'<owner-input-recovery-generation3>','exec')
assert program.index('verify_previous(*(json.loads')<program.index('root.mkdir(')<program.index('os.execv(')
checks.append('saved_input_stop_proven_before_new_generation_or_execution')
assert "old.unlink"not in program and 'os.remove'not in program and 'shutil.rmtree'not in program
checks.append('no_old_source_marker_or_ciphertext_deletion')
command="(\nset +x\nset +v\nset -eu\numask 077\nif /usr/bin/timeout --foreground 2400s /usr/bin/python3 -I -S -B - <<'ORO_V17_INPUT_RECOVERY_NEW_GENERATION'\n"+program+"\nORO_V17_INPUT_RECOVERY_NEW_GENERATION\nthen oro_recovery_exit=0; else oro_recovery_exit=$?; fi\nprintf 'V17_INPUT_RECOVERY_EXIT_CODE=%s\\n' \"$oro_recovery_exit\"\nexit \"$oro_recovery_exit\"\n)\n"
reopen=(P/'REOPEN-ONLY-IF-NEEDED.COMMAND.txt').read_text()
assert prior['source_sha256']['control.py']in reopen and oldroot in reopen
reopen=reopen.replace(prior['source_sha256']['control.py'],pins['control.py']).replace(oldroot,newroot)
R.mkdir()
for name,raw in files.items():(R/name).write_bytes(raw)
(R/'BACKUP-RESTORE-AFTER-INPUT-STOP.COMMAND.txt').write_text(command,encoding='utf-8',newline='\n')
(R/'REOPEN-ONLY-IF-NEEDED.COMMAND.txt').write_text(reopen,encoding='utf-8',newline='\n')
review=dict(status='OWNER_INPUT_RECOVERY_FRESH_GENERATION_OFFLINE_REVIEW_PASS',checks_passed=len(checks),checks=checks,
 source_sha256=pins,command_sha256=sha(command.encode()),reopen_command_sha256=sha(reopen.encode()),
 prior_worker_attempt_preserved=True,prior_private_backup_must_not_have_started=True,
 engine_changes=False,root_generation=3,root_operation_executed=False,backup_verified=False,restore_verified=False,production_changed=False)
(R/'OFFLINE-REVIEW.json').write_text(json.dumps(review,indent=2)+'\n',encoding='utf-8',newline='\n')
(R/'README.txt').write_text('''ONE OWNER-EXECUTED BACKUP/RESTORE AFTER CONFIRMED SHORT INPUT
The owner confirms the prior hidden entry was short or blank. No input mechanism
change is needed. The20-256 UTF-8 byte requirement, hidden input, confirmation,
encryption, systemd limits, closed writers and RAM-only restore remain unchanged.

Prepare a NEW strong passphrase of20-256 printable ASCII characters and save it
offline. At the hidden Create prompt type it and press Enter. Nothing appears
while typing. At Confirm type the identical phrase and press Enter. At the later
restore prompt reuse that SAME phrase. Never put it in chat, shell arguments or
an environment variable. Do not paste it into the console before a hidden prompt.

Run the new command ONCE in the planned temporary maintenance window with no
staff writes. The old generation2 receipts must prove HIDDEN_INPUT/LENGTH failure,
empty backup details, closed unit and restored R11. Real backup artifacts and any
restore attempt forbid execution. Previous files and consumed markers are kept;
generation3 has new exclusive paths and units. No automatic retry is performed.

This temporarily returns503, makes an encrypted current snapshot and verifies
an isolated socket-only RAM restore, then restores exact R11 routing. No live DB
restore, DDL, release switch, registration activation, SMS or APK publication.
Keep the console open. Return final sanitized JSON/V17_INPUT_RECOVERY_EXIT_CODE.
On any stop preserve output without rerunning. If manual_reopen_required:true,
use this packet's REOPEN-ONLY command after the test units close.

Offline checks are preparation evidence only. Actual backup, isolated restore,
closed application acceptance, institutional approval and cutover remain pending.
''',encoding='utf-8',newline='\n')
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p.read_bytes())+'  '+p.name+'\n'for p in sorted(R.iterdir())if p.is_file()),encoding='ascii',newline='\n')
print(json.dumps({k:v for k,v in review.items()if k not in ('checks','source_sha256')}))
