"""Continue only the proved pre-backup stop; no attempt markers are reset."""
from pathlib import Path
import ast,base64,hashlib,json,runpy,zlib
B=Path(__file__).resolve().parents[2];T=B/'tools/final-release-20261211'
P=B/'releases/v17-current-recovery-20261211-r2';R=B/'releases/v17-current-recovery-20261211-r3'
sha=lambda b:hashlib.sha256(b).hexdigest()
assert not R.exists(),'PRESERVE_CORRECTED_RECOVERY_REVIEW'
for line in(P/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
    pin,name=line.split('  ',1);assert sha((P/name).read_bytes())==pin
prior=json.loads((P/'OFFLINE-REVIEW.json').read_bytes());control=(T/'v17-current-recovery-control.py').read_bytes()
assert (T/'v17-current-recovery-worker.py').read_bytes()==(P/'worker.py').read_bytes(),'UNCHANGED_WORKER_REQUIRED'
def funcs(raw):
    text=raw.decode();return {n.name:ast.get_source_segment(text,n)for n in ast.parse(text).body if isinstance(n,ast.FunctionDef)}
old=funcs((P/'control.py').read_bytes());new=funcs(control)
assert set(new)==set(old)|{'storage_backup_role'}
assert [name for name in old if old[name]!=new[name]]==['baseline'],'ONLY_STORAGE_ADMISSION_CHANGE_ALLOWED'
ns=runpy.run_path(str(T/'v17-current-recovery-control.py'),run_name='offline_corrected_storage_review')
role=ns['storage_backup_role'];roots=[Path('/var/lib/oroconnect'),Path('/var/www/oroconnect'),Path('/etc/oroconnect')];live=Path('/var/lib/mysql')
checks=[]
for key,path,expected in [('private_datadir','/var/lib/mysql','LOGICAL_DATABASE_SNAPSHOT'),
                          ('private_root','/var/lib/oroconnect/release','ENCRYPTED_FILE_ARCHIVE'),
                          ('uploads_root','/var/www/oroconnect/uploads','ENCRYPTED_FILE_ARCHIVE'),
                          ('identity_key_file','/etc/oroconnect/key.bin','ENCRYPTED_FILE_ARCHIVE')]:
    assert role(key,Path(path),roots,live)==expected;checks.append(key+'_correct_snapshot_role')
for key,path in [('private_datadir','/var/lib/oroconnect/release'),('private_datadir','/var/lib/mysql/other'),
                 ('uploads_root','/var/lib/mysql'),('identity_key_file','/tmp/key.bin'),('private_root','/outside/private')]:
    try:role(key,Path(path),roots,live)
    except RuntimeError:checks.append(key+'_unexpected_path_denied')
    else:raise AssertionError('OUTSIDE_SCOPE_STORAGE_ACCEPTED')
assert 'SELECT @@datadir;'in new['baseline'] and 'live_datadir.resolve()==live_datadir'in new['baseline']
assert "live_datadir==Path('/var/lib/mysql')"in new['baseline']
checks.append('native_datadir_and_canonical_directory_required')
assert "raw_live_database_files_archived=False"in new['baseline'];checks.append('raw_live_database_not_archived')
R.mkdir();(R/'control.py').write_bytes(control)
header='SOURCE='+repr(base64.b64encode(zlib.compress(control,9)).decode())+'\nNEW_PIN='+repr(sha(control))+'\nOLD_PIN='+repr(prior['sources_sha256']['control.py'])+'\nWORKER_PIN='+repr(prior['sources_sha256']['worker.py'])+'\n'
program=header+r'''
from pathlib import Path
import base64,hashlib,json,os,stat,subprocess,zlib
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'
root=Path('/root/oroconnect-backups/v17-current-recovery-20261211-r1');s=root.lstat()
assert root.resolve()==root and stat.S_ISDIR(s.st_mode)and s.st_uid==0 and stat.S_IMODE(s.st_mode)==0o700,'PRESERVED_PRIVATE_RECOVERY_ROOT_REQUIRED'
def trusted(p,pin):
 s=p.lstat();assert p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==0o400,'EXACT_REVIEWED_SOURCE_CUSTODY_REQUIRED'
 raw=p.read_bytes();assert hashlib.sha256(raw).hexdigest()==pin,'REVIEWED_SOURCE_CHANGED'
 return raw
old=trusted(root/'control.py',OLD_PIN);trusted(root/'worker.py',WORKER_PIN)
trusted(root/'recovery-library-r5.py','e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36')
expected={'control.py','worker.py','recovery-library-r5.py','gnupg','restore-runtime','configuration-before'}
assert {p.name for p in root.iterdir()}==expected,'PRESERVE_ANY_STARTED_BACKUP_OR_BASELINE_NO_RETRY'
for name in('gnupg','restore-runtime','configuration-before'):
 p=root/name;s=p.lstat();assert p.resolve()==p and stat.S_ISDIR(s.st_mode)and s.st_uid==0 and stat.S_IMODE(s.st_mode)==0o700 and not any(p.iterdir()),'NO_PRIOR_RUNTIME_OR_WINDOW_STATE_REQUIRED'
assert not os.path.lexists('/var/lib/oroconnect-v17-backup-window-20261211-r1'),'PREVIOUS_MAINTENANCE_GATE_PRESERVE'
for mode in('backup','restore'):
 p=subprocess.run(['/usr/bin/systemctl','show','oroconnect-official-recovery-'+mode+'-v17-20261211-r1.service','--property=LoadState,ActiveState','--no-pager'],capture_output=True,text=True,timeout=5)
 values=dict(v.split('=',1)for v in p.stdout.splitlines()if '='in v)
 assert p.returncode in(0,1,4)and values.get('LoadState')=='not-found','NO_PREVIOUS_RECOVERY_UNIT_REQUIRED'
raw=zlib.decompress(base64.b64decode(SOURCE));assert len(raw)<=65536 and hashlib.sha256(raw).hexdigest()==NEW_PIN,'CORRECTED_SOURCE_REQUIRED'
compile(raw,'CORRECTED_CURRENT_RECOVERY_CONTROL','exec')
original=root/'control.py.admission-stop-r2'
with original.open('xb')as f:f.write(old)
os.chmod(original,0o400)
receipt=root/'ADMISSION-STOP-PRESERVED.json'
with receipt.open('x')as f:
 os.chmod(receipt,0o600);json.dump(dict(reported_stop='PRIVATE_STORAGE_BACKUP_SCOPE_REVIEW_REQUIRED',provenance='owner_root_console_result',no_baseline_or_attempt_or_runtime_state=True,previous_control_sha256=OLD_PIN,corrected_control_sha256=NEW_PIN,change='Verify private_datadir against native MariaDB datadir and use logical snapshot; preserve file archive bounds',automatic_retry=False),f)
temporary=root/'control.py.corrected-new'
with temporary.open('xb')as f:f.write(raw);f.flush();os.fsync(f.fileno())
os.chmod(temporary,0o400);assert hashlib.sha256((root/'control.py').read_bytes()).hexdigest()==OLD_PIN
os.replace(temporary,root/'control.py')
print('PRE_BACKUP_STOP_PRESERVED_NARROW_LOGICAL_DATADIR_CORRECTION_INSTALLED',flush=True)
os.execv('/usr/bin/python3',['/usr/bin/python3','-I','-S','-B',str(root/'control.py'),'--current-backup-and-restore'])
'''
compile(program,'<named-pre-backup-continuation>','exec')
command="(\nset +x\nset +v\nset -eu\numask 077\nif /usr/bin/timeout --foreground 2400s /usr/bin/python3 -I -S -B - <<'ORO_V17_RECOVERY_STORAGE_CONTINUATION'\n"+program+"\nORO_V17_RECOVERY_STORAGE_CONTINUATION\nthen oro_recovery_exit=0; else oro_recovery_exit=$?; fi\nprintf 'V17_CURRENT_RECOVERY_CONTINUATION_EXIT_CODE=%s\\n' \"$oro_recovery_exit\"\nexit \"$oro_recovery_exit\"\n)\n"
(R/'CONTINUE-PREBACKUP-STORAGE-CORRECTION.COMMAND.txt').write_text(command,encoding='utf-8',newline='\n')
reopen=(P/'REOPEN-ONLY-IF-NEEDED.COMMAND.txt').read_text()
assert prior['sources_sha256']['control.py']in reopen
reopen=reopen.replace(prior['sources_sha256']['control.py'],sha(control))
(R/'REOPEN-ONLY-IF-NEEDED.COMMAND.txt').write_text(reopen,encoding='utf-8',newline='\n')
review=dict(status='CURRENT_RECOVERY_STORAGE_ADMISSION_CORRECTION_REVIEW_PASS',affected_checks=len(checks),checks=checks,
    old_guard_checks_reused=38,unchanged_worker_sha256=prior['sources_sha256']['worker.py'],previous_control_sha256=prior['sources_sha256']['control.py'],
    control_sha256=sha(control),only_existing_function_changed='baseline',new_helper='storage_backup_role',
    maintenance_and_backup_restore_and_reopen_code_unchanged=True,native_vhost_preview_reused=True,
    command_sha256=sha(command.encode()),reopen_command_sha256=sha(reopen.encode()),
    actual_backup_started=False,actual_restore_started=False,production_changed=False)
(R/'OFFLINE-REVIEW.json').write_text(json.dumps(review,indent=2)+'\n',encoding='utf-8',newline='\n')
(R/'README.txt').write_text('''NAMED CONTINUATION OF THE STOP BEFORE BASELINE/BACKUP/MAINTENANCE
R11 binds private_datadir to the LIVE MariaDB directory. It must be verified
against SELECT @@datadir and protected by the logical dump, never a raw file
copy of an active datadir. All other private path/archive guards remain strict.

The continuation requires the untouched pre-backup state: exact original source,
empty runtime folders, no baseline/attempt/backup/window markers and no recovery
unit. It preserves the old source and stop receipt, installs only the reviewed
admission correction, then continues the still-unused one-backup/one-restore flow.
It deletes no marker, retries no backup and widens no file archive scope.

Run at a temporary maintenance window with no staff writes. Keep root console
open. Enter the passphrase privately in hidden prompts, never in chat. Return
sanitized final JSON and V17_CURRENT_RECOVERY_CONTINUATION_EXIT_CODE. Preserve
any stop without rerunning. If manual_reopen_required:true, use this folder's
updated separately pinned REOPEN-ONLY command after test units have closed.
There is no migration, release switch, real registration activation, SMS or APK
publication. R11 is restored after backup/isolated restoration. Native execution
is not accepted until actual result/closure receipts exist.
''',encoding='utf-8',newline='\n')
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p.read_bytes())+'  '+p.name+'\n'for p in sorted(R.iterdir())if p.is_file()),encoding='ascii',newline='\n')
print(json.dumps({k:v for k,v in review.items()if k!='checks'}))
