"""Prepare a read-only root diagnostic; no backup, decryption or maintenance."""
from pathlib import Path
import ast,hashlib,json
B=Path(__file__).resolve().parents[2]
R=B/'releases/v17-restore-diagnostic-20261211-r1'
assert not R.exists(),'PRESERVE_DIAGNOSTIC_HANDOFF'
P=B/'releases/v17-current-recovery-20261211-r5'
for line in (P/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
 pin,name=line.split('  ',1);assert hashlib.sha256((P/name).read_bytes()).hexdigest()==pin
pins=json.loads((P/'OFFLINE-REVIEW.json').read_bytes())['source_sha256']
program='SOURCE_PINS='+repr(pins)+'\n'+r'''
from pathlib import Path
import hashlib,json,os,re,stat,subprocess
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'
root=Path('/root/oroconnect-backups/v17-current-recovery-20261211-r3')
def trusted(p,mode,limit=1048576):
 s=p.lstat();assert p.resolve()==p and stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==mode and s.st_size<=limit,'PRESERVED_RECEIPT_CUSTODY_REQUIRED'
 return p.read_bytes()
def digest(p):
 h=hashlib.sha256()
 with p.open('rb')as f:
  for b in iter(lambda:f.read(1048576),b''):h.update(b)
 return h.hexdigest()
def safe_code(v):return v if isinstance(v,str) and re.fullmatch('[A-Z0-9_]{1,120}',v)else None
s=root.lstat();assert root.resolve()==root and stat.S_ISDIR(s.st_mode) and s.st_uid==0 and stat.S_IMODE(s.st_mode)==0o700,'PRIVATE_BACKUP_ROOT_REQUIRED'
for name,pin in SOURCE_PINS.items():assert hashlib.sha256(trusted(root/name,0o400)).hexdigest()==pin,'ORIGINAL_RECOVERY_SOURCE_CHANGED'
run=json.loads(trusted(root/'RUN-RESULT.json',0o600))
backup=json.loads(trusted(root/'BACKUP-RESULT.json',0o600))
closure=json.loads(trusted(root/'BACKUP-CLOSURE.json',0o600))
restore=json.loads(trusted(root/'RESTORE-RESULT.json',0o600))
restore_close=json.loads(trusted(root/'RESTORE-CLOSURE.json',0o600))
assert run.get('current_encrypted_backup_verified') is True and run.get('current_isolated_restore_verified') is False and run.get('r11_original_routes_restored') is True and run.get('manual_reopen_required') is False,'EXPECTED_SAVED_BACKUP_PASS_RESTORE_STOP_REQUIRED'
assert backup.get('status')=='PASS' and backup.get('mode')=='backup' and closure.get('status')=='PASS' and closure.get('unit_closed') is True,'PRESERVE_SUCCESSFUL_BACKUP_REQUIRED'
artifacts={}
for name in ('database.sql.gz.gpg','application.tar.gz.gpg','database-account-grants.txt.gz.gpg'):
 p=root/name;s=p.lstat();a=backup['details']['artifacts'][name]
 assert p.resolve()==p and stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==0o600 and s.st_size==a['bytes'] and s.st_size>0,'CIPHERTEXT_CUSTODY_REQUIRED'
 artifacts[name]=digest(p)==a['sha256']
 assert artifacts[name],'PRESERVE_CHANGED_CIPHERTEXT'
units={}
for mode in ('backup','restore'):
 unit='oroconnect-official-recovery-'+mode+'-v17-20261211-r3.service'
 p=subprocess.run(['/usr/bin/systemctl','show',unit,'--property=LoadState,ActiveState','--no-pager'],stdin=subprocess.DEVNULL,capture_output=True,text=True,timeout=5)
 v=dict(x.split('=',1)for x in p.stdout.splitlines()if '='in x)
 assert p.returncode in (0,1,4) and v.get('LoadState')=='not-found','PRESERVE_EXISTING_RECOVERY_UNIT'
 units[mode]='COLLECTED'
runtime=root/'restore-runtime';s=runtime.lstat()
assert runtime.resolve()==runtime and stat.S_ISDIR(s.st_mode) and s.st_uid==0 and stat.S_IMODE(s.st_mode)==0o700,'RESTORE_RUNTIME_CUSTODY_REQUIRED'
runtime_empty=not any(runtime.iterdir())
assert runtime_empty and restore_close.get('unit_closed') is True and restore_close.get('private_restore_runtime_empty_after_unit') is True,'PRIVATE_RUNTIME_CLOSURE_REQUIRED'
vhosts={'oroconnect.conf':'324d89fb1ec37194abaf9839332d1ef0d3de5d028874a518652a22ec84723663','oroconnect-ssl.conf':'d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32'}
for name,pin in vhosts.items():assert hashlib.sha256(trusted(Path('/etc/apache2/sites-available')/name,0o644)).hexdigest()==pin,'RESTORED_R11_ROUTING_REQUIRED'
# Only the fixed failed restore unit's bounded journal; no other unit/history.
# Never print raw journal entries, command arguments, paths, counts or SQL.
p=subprocess.run(['/usr/bin/journalctl','--quiet','--no-pager','--output=cat','--lines=80','--unit=oroconnect-official-recovery-restore-v17-20261211-r3.service'],stdin=subprocess.DEVNULL,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=6)
assert len(p.stdout)<=131072 and len(p.stderr)<=16384,'BOUNDED_UNIT_JOURNAL_REQUIRED'
raw=p.stdout.lower();signals=[]
for needle,label in ((b'bad session key','GPG_BAD_SESSION_KEY'),(b'bad passphrase','GPG_BAD_PASSPHRASE'),
 (b'permission denied','PERMISSION_DENIED'),(b'no such file or directory','MISSING_FILE'),
 (b'mariadb-install-db','INSTALL_DB_MENTION'),(b'cannot allocate memory','ALLOCATION_FAILURE'),
 (b'out of memory','MEMORY_FAILURE'),(b'pipeline_exit_0_2','PIPELINE_EXIT_0_2_RECORDED')):
 if needle in raw:signals.append(label)
cause='NOT_ESTABLISHED_FROM_SAVED_RECORDS'
if 'GPG_BAD_SESSION_KEY'in signals or 'GPG_BAD_PASSPHRASE'in signals:cause='GPG_DECRYPTION_SECRET_OR_SESSION_KEY_FAILURE'
print(json.dumps(dict(status='V17_SAVED_RESTORE_READ_ONLY_DIAGNOSTIC',backup_status='PASS',
 encrypted_artifacts_match_receipt=artifacts,restore_phase=safe_code(restore.get('phase')),
 restore_safe_reason=safe_code(restore.get('safe_reason')),restore_details_empty=restore.get('details')=={},
 restore_unit_closed=True,private_runtime_empty=True,prior_units=units,r11_original_routes_match=True,
 restore_pipeline_stderr_persisted_by_old_engine=False,journal_read_success=p.returncode==0,
 journal_has_entries=bool(p.stdout.strip()),journal_signals=signals,confirmed_cause=cause,
 backup_reused_read_only=True,passphrase_requested=False,decryption_attempted=False,
 database_connections=0,maintenance_started=False,files_changed=0,production_changed=False,
 sms_sent=0,automatic_retry=False)))
'''
compile(program,'<read-only-saved-restore-diagnostic>','exec')
tree=ast.parse(program)
calls=[n for n in ast.walk(tree)if isinstance(n,ast.Call)]
runs=[n.args[0]for n in calls if isinstance(n.func,ast.Attribute)and isinstance(n.func.value,ast.Name)and n.func.value.id=='subprocess'and n.func.attr=='run']
assert len(runs)==2 and all(isinstance(n,ast.List)and isinstance(n.elts[0],ast.Constant)for n in runs)
assert {n.elts[0].value for n in runs}=={'/usr/bin/systemctl','/usr/bin/journalctl'}
assert all(n.func.attr not in ('write_text','write_bytes','unlink','mkdir','rmdir','chmod','chown','execv')for n in calls if isinstance(n.func,ast.Attribute))
assert all(n.args[0].value=='rb'for n in calls if isinstance(n.func,ast.Attribute)and n.func.attr=='open')
command="(\nset +x\nset +v\nset -eu\nif /usr/bin/timeout --foreground 45s /usr/bin/python3 -I -S -B - <<'ORO_V17_RESTORE_SAVED_READ_ONLY'\n"+program+"\nORO_V17_RESTORE_SAVED_READ_ONLY\nthen oro_diag_exit=0; else oro_diag_exit=$?; fi\nprintf 'V17_RESTORE_DIAGNOSTIC_EXIT_CODE=%s\\n' \"$oro_diag_exit\"\nexit \"$oro_diag_exit\"\n)\n"
R.mkdir()
(R/'INSPECT-SAVED-RESTORE.COMMAND.txt').write_text(command,encoding='utf-8',newline='\n')
result=dict(status='SAVED_RESTORE_DIAGNOSTIC_PREPARATION_PASS',syntax='PASS',readonly_ast_checks='PASS',
 preparation_harness_stop_preserved='Overbroad string check matched ciphertext filename; replaced with exact subprocess/file-operation AST checks before packet creation',source_pins=pins,
 command_sha256=hashlib.sha256(command.encode()).hexdigest(),scope='Fixed generation3 receipts/ciphertext hashes/unit journal/R11 route hashes only',
 reads_passphrase=False,decrypts=False,starts_backup_or_restore=False,root_executed=False,production_changed=False)
(R/'OFFLINE-REVIEW.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8',newline='\n')
print(json.dumps(result))
