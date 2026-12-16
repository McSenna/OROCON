"""Offline review; prepare one explicit restore-only verification of saved backup."""
from pathlib import Path
import ast,base64,contextlib,hashlib,io,json,runpy,types,zlib
B=Path(__file__).resolve().parents[2]
T=B/'tools/final-release-20261211'
P=B/'releases/v17-current-recovery-20261211-r5'
R=B/'releases/v17-restore-only-20261211-r1'
assert not R.exists(),'PRESERVE_RESTORE_ONLY_HANDOFF'
sha=lambda b:hashlib.sha256(b).hexdigest()
for line in (P/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
    pin,name=line.split('  ',1);assert sha((P/name).read_bytes())==pin
oldpins=json.loads((P/'OFFLINE-REVIEW.json').read_bytes())['source_sha256']
source=(B/'tools/production-recovery-r5/00-STAGE.READABLE.COMMAND.txt').read_text()
marker='OROCONNECT_REVIEWED_RECOVERY_SOURCE_END'
library=source.split("<<'"+marker+"'\n",1)[1].split('\n'+marker+'\n',1)[0].encode()+b'\n'
assert sha(library)=='e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36'
worker=(T/'v17-restore-only-worker.py').read_bytes();compile(worker,'restore-only-worker','exec')
module=runpy.run_path(str(T/'v17-restore-only-worker.py'),run_name='offline_restore_only_review')
baseline=dict(services={'apache2.service':'a'*32,'mariadb.service':'b'*32},tables=['residents','users'])
bindings=dict(receipts_sha256={})
def fake_trusted(p,mode=0o600,limit=1048576):
    if p.name=='recovery-library-r5.py':return library
    if p.name=='SOURCE-BINDINGS.json':return json.dumps(bindings).encode()
    if p.name=='BASELINE.json':return json.dumps(baseline).encode()
    raise AssertionError('UNEXPECTED_FILE_READ')
module['load'].__globals__['trusted']=fake_trusted
ns=module['load']();checks=[]
def check(v,name):assert v,name;checks.append(name)
def denied(action,name):
    try:action()
    except (ns['Stop'],RuntimeError):checks.append(name)
    else:raise AssertionError('UNSAFE_RESTORE_ONLY_ACTION_ALLOWED_'+name)
check(ns['TABLES']==tuple(baseline['tables']) and ns['GENERATIONS']==baseline['services'],'schema_and_service_bindings_from_backup_snapshot')
for socket in (None,Path('/run/mysqld/mysqld.sock'),Path('/tmp/other.sock')):
    denied(lambda:ns['client'](socket),'live_or_unbound_database_client_denied')
    denied(lambda:ns['schema'](socket),'live_or_unbound_schema_query_denied')
socket=ns['ROOT']/'restore-runtime/db.sock'
args=ns['client'](socket)
check('--socket='+str(socket)in args and '--host=localhost'not in args,'private_client_has_exact_socket_no_host_fallback')
for action,name in ((lambda:ns['gpg'](bytearray(b'fictional'),False),'new_encryption_denied'),
                    (lambda:ns['gpg'](bytearray(b'fictional'),True,Path('/tmp/other.gpg')),'unbound_ciphertext_denied'),
                    (lambda:ns['backup'](None),'backup_entry_forbidden'),
                    (lambda:ns['properties']('backup'),'backup_unit_forbidden')):denied(action,name)
args,pw=ns['gpg'](bytearray(b'fictional'),True,ns['ROOT']/'database.sql.gz.gpg')
check(args[-1]==str(module['SOURCE']/'database.sql.gz.gpg') and '--decrypt'in args,'decryption_reads_original_ciphertext_without_copy')
for stages,label in [([['/usr/bin/mariadb-install-db']],'PRIVATE_DATABASE_INITIALIZATION'),
    ([['/usr/bin/gpg','--decrypt',str(module['SOURCE']/'database.sql.gz.gpg')],['/usr/bin/gzip','-t']],'DATABASE_DECRYPTION_AND_GZIP_INTEGRITY'),
    ([['/usr/bin/gpg'],['/usr/bin/gzip','-dc'],['/usr/bin/mariadb']],'PRIVATE_DATABASE_IMPORT'),
    ([['/usr/bin/gpg'],['/usr/bin/tar','-tzf','-']],'APPLICATION_ARCHIVE_INTEGRITY')]:
    check(module['pipeline_label'](stages)==label,'exact_stage_label_'+label)
denied(lambda:module['pipeline_label']([['/usr/bin/curl']]),'unrelated_pipeline_denied')
denied(lambda:ns['pipeline']([['/usr/bin/gpg']],output='any'),'output_artifact_denied')
denied(lambda:ns['pipeline']([['/usr/bin/gpg']],input_bytes=b'fictional'),'injected_sql_input_denied')
signals,sql=module['safe_signals']([b'gpg: decryption failed: Bad session key; PRIVATE-FICTIONAL-TEXT; ERROR 1064 (42000)'])
check(signals==['GPG_BAD_SESSION_KEY','GPG_DECRYPTION_FAILED'] and sql==['1064'],'safe_error_classification_without_raw_text')
saved=[];ns['saved']=lambda name,value:saved.append((name,value))
stream=io.StringIO()
with contextlib.redirect_stdout(stream):
    ns['save_pipeline_failure']([['/usr/bin/gpg','--decrypt',str(module['SOURCE']/'database.sql.gz.gpg')],['/usr/bin/gzip','-t']],[(0,2)],[b'Bad session key PRIVATE-FICTIONAL-TEXT'])
check(len(saved)==1 and saved[0][0]=='RESTORE-PIPELINE-FAILURE.json'and'PRIVATE-FICTIONAL-TEXT'not in stream.getvalue(),'failure_record_and_terminal_output_redact_raw_diagnostics')
ns['os']=types.SimpleNamespace(sched_getaffinity=lambda _:{0})
props=ns['properties']('restore')
for value in ('MemoryMax=2G','MemorySwapMax=0','CPUQuota=100%','RestrictAddressFamilies=AF_UNIX','IPAddressDeny=any','LimitCORE=0','ProtectSystem=strict'):
    check(value in props,'accepted_isolation_'+value)
check(any(v.startswith('TemporaryFileSystem=')and'size=1280M'in v for v in props),'plaintext_restore_in_private_bounded_tmpfs')
protected=next(v for v in props if v.startswith('InaccessiblePaths=-/run/user -/var/lib/mysql'))
check(all(v in protected for v in ('/run/mysqld','/etc/oroconnect','/var/lib/oroconnect','/var/lib/php/sessions','/opt/oroconnect-official-release-20261209-r11')),'production_database_keys_evidence_sessions_source_inaccessible')
readonly=next(v for v in props if v.startswith('BindReadOnlyPaths='))
check(all(str(module['SOURCE']/n)in readonly for n in module['ARTIFACTS']),'all_original_ciphertext_bind_mounted_readonly')
check('window()'not in worker.decode() and 'writer_check'not in worker.decode(),'no_maintenance_or_live_writer_admission')

pin=sha(worker)
program='WORKER='+repr(base64.b64encode(zlib.compress(worker,9)).decode())+'\nWORKER_PIN='+repr(pin)+'\nOLD_PINS='+repr(oldpins)+'\n'+r'''
from pathlib import Path
import base64,hashlib,json,os,stat,subprocess,zlib
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'
source=Path('/root/oroconnect-backups/v17-current-recovery-20261211-r3')
root=Path('/root/oroconnect-backups/v17-restore-only-20261211-r1')
def directory(p):
 s=p.lstat();assert p.resolve()==p and stat.S_ISDIR(s.st_mode)and s.st_uid==0 and stat.S_IMODE(s.st_mode)==0o700,'PRIVATE_RECOVERY_DIRECTORY_REQUIRED'
def trusted(p,mode=0o600,pin=None):
 s=p.lstat();assert p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==mode and s.st_size<=1048576,'PRESERVED_RECOVERY_FILE_CUSTODY_REQUIRED'
 raw=p.read_bytes()
 if pin:assert hashlib.sha256(raw).hexdigest()==pin,'PRESERVED_RECOVERY_SOURCE_CHANGED'
 return raw
def file_sha(p):
 h=hashlib.sha256()
 with p.open('rb')as f:
  for b in iter(lambda:f.read(1048576),b''):h.update(b)
 return h.hexdigest()
directory(source)
for name,pin in OLD_PINS.items():trusted(source/name,0o400,pin)
library=trusted(source/'recovery-library-r5.py',0o400,'e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36')
names=('BACKUP-RESULT.json','BACKUP-CLOSURE.json','BASELINE.json')
receipts={name:trusted(source/name)for name in names}
backup=json.loads(receipts['BACKUP-RESULT.json']);closure=json.loads(receipts['BACKUP-CLOSURE.json'])
baseline=json.loads(receipts['BASELINE.json']);run=json.loads(trusted(source/'RUN-RESULT.json'))
failed=json.loads(trusted(source/'RESTORE-RESULT.json'));closed=json.loads(trusted(source/'RESTORE-CLOSURE.json'))
assert backup.get('status')=='PASS' and backup.get('mode')=='backup' and backup.get('database')=='oro_live_v2' and backup['details']['encryption_integrity_verified']is True,'SUCCESSFUL_ENCRYPTED_BACKUP_REQUIRED'
assert closure.get('status')=='PASS' and closure.get('unit_closed')is True and closure.get('production_generations_unchanged')is True,'SUCCESSFUL_BACKUP_CLOSURE_REQUIRED'
assert backup['details']['live_writes_paused']is True and backup['details']['schema_sha256']==baseline['schema_sha256'],'CONSISTENT_SNAPSHOT_AND_SCHEMA_BINDING_REQUIRED'
assert run.get('current_encrypted_backup_verified')is True and run.get('current_isolated_restore_verified')is False and run.get('r11_original_routes_restored')is True and run.get('manual_reopen_required')is False,'PREVIOUS_BACKUP_PASS_RESTORE_STOP_AND_R11_REOPEN_REQUIRED'
assert failed.get('status')=='FAIL_PRESERVE_NO_RETRY' and failed.get('mode')=='restore' and failed.get('phase')=='RAM_ONLY_RESTORATION' and failed.get('safe_reason')=='PIPELINE_EXIT_0_2','EXACT_PRESERVED_RESTORE_STOP_REQUIRED'
assert closed.get('unit_closed')is True and closed.get('production_generations_unchanged')is True and closed.get('private_restore_runtime_empty_after_unit')is True,'FAILED_RESTORE_UNIT_CLOSURE_REQUIRED'
directory(source/'restore-runtime');assert not any((source/'restore-runtime').iterdir()),'PRESERVE_EXISTING_PRIVATE_RUNTIME'
for name in ('database.sql.gz.gpg','application.tar.gz.gpg','database-account-grants.txt.gz.gpg'):
 p=source/name;s=p.lstat();a=backup['details']['artifacts'][name]
 assert p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==0o600 and s.st_size==a['bytes'] and file_sha(p)==a['sha256'],'PRESERVE_CHANGED_CIPHERTEXT'
for service,invocation in baseline['services'].items():
 assert service in ('apache2.service','mariadb.service'),'FIXED_CORE_SERVICES_REQUIRED'
 p=subprocess.run(['/usr/bin/systemctl','show',service,'--property=InvocationID,ActiveState','--no-pager'],stdin=subprocess.DEVNULL,capture_output=True,text=True,timeout=5)
 v=dict(x.split('=',1)for x in p.stdout.splitlines()if '='in x)
 assert p.returncode==0 and v.get('ActiveState')=='active'and v.get('InvocationID')==invocation,'CURRENT_SERVICE_GENERATION_CHANGED'
for suffix in ('-v17-20261211-r3.service','-v17-restore-only-20261211-r1.service'):
 for mode in ('backup','restore'):
  p=subprocess.run(['/usr/bin/systemctl','show','oroconnect-official-recovery-'+mode+suffix,'--property=LoadState','--no-pager'],stdin=subprocess.DEVNULL,capture_output=True,text=True,timeout=5)
  v=dict(x.split('=',1)for x in p.stdout.splitlines()if '='in x)
  assert p.returncode in (0,1,4)and v.get('LoadState')=='not-found','EXCLUSIVE_CLOSED_RECOVERY_UNITS_REQUIRED'
vhosts={'oroconnect.conf':'324d89fb1ec37194abaf9839332d1ef0d3de5d028874a518652a22ec84723663','oroconnect-ssl.conf':'d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32'}
for name,pin in vhosts.items():trusted(Path('/etc/apache2/sites-available')/name,0o644,pin)
assert not os.path.lexists(root),'PRESERVE_ANY_PRIOR_RESTORE_ONLY_ATTEMPT'
raw=zlib.decompress(base64.b64decode(WORKER));assert len(raw)<=65536 and hashlib.sha256(raw).hexdigest()==WORKER_PIN,'EXACT_RESTORE_ONLY_SOURCE_REQUIRED'
compile(raw,'restore-only-worker','exec')
parent=root.parent;s=parent.lstat();assert parent.resolve()==parent and s.st_uid==0 and stat.S_ISDIR(s.st_mode)and not s.st_mode&0o022,'BACKUP_PARENT_CUSTODY_REQUIRED'
root.mkdir(mode=0o700)
for name in ('gnupg','restore-runtime'):(root/name).mkdir(mode=0o700)
for name,body in {'worker.py':raw,'recovery-library-r5.py':library}.items():
 p=root/name
 with p.open('xb')as f:f.write(body);f.flush();os.fsync(f.fileno())
 os.chmod(p,0o400)
bindings=dict(source_root=str(source),receipts_sha256={name:hashlib.sha256(body).hexdigest()for name,body in receipts.items()},
 prior_restore_result_sha256=hashlib.sha256(trusted(source/'RESTORE-RESULT.json')).hexdigest(),
 prior_failure_preserved=True,backup_reused=True,new_backup=False,maintenance=False,automatic_retry=False)
with (root/'SOURCE-BINDINGS.json').open('x')as f:
 os.chmod(root/'SOURCE-BINDINGS.json',0o600);json.dump(bindings,f);f.flush();os.fsync(f.fileno())
print('PRESERVED_SUCCESSFUL_BACKUP_BOUND_READONLY_RESTORE_ONLY_NO_MAINTENANCE',flush=True)
print('AT_HIDDEN_PROMPT_REUSE_SAME_SUCCESSFUL_BACKUP_PASSPHRASE_NO_NEW_PASSPHRASE',flush=True)
os.execv('/usr/bin/python3',['/usr/bin/python3','-I','-S','-B',str(root/'worker.py'),'--launch-restore'])
'''
compile(program,'<one-explicit-restore-only>','exec')
check('apache2ctl'not in program and "'reload'"not in program and 'mariadb-dump'not in program,'handoff_has_no_maintenance_reload_or_dump')
check('source.mkdir'not in program and 'source.unlink'not in program,'successful_backup_root_not_modified')
command="(\nset +x\nset +v\nset -eu\numask 077\nif /usr/bin/timeout --foreground 1250s /usr/bin/python3 -I -S -B - <<'ORO_V17_RESTORE_ONLY_SAVED_BACKUP'\n"+program+"\nORO_V17_RESTORE_ONLY_SAVED_BACKUP\nthen oro_restore_exit=0; else oro_restore_exit=$?; fi\nprintf 'V17_RESTORE_ONLY_EXIT_CODE=%s\\n' \"$oro_restore_exit\"\nexit \"$oro_restore_exit\"\n)\n"
R.mkdir();(R/'worker.py').write_bytes(worker)
(R/'RESTORE-ONLY-SAVED-BACKUP.COMMAND.txt').write_text(command,encoding='utf-8',newline='\n')
review=dict(status='RESTORE_ONLY_SAVED_BACKUP_OFFLINE_REVIEW_PASS',checks_passed=len(checks),checks=checks,
 worker_sha256=pin,command_sha256=sha(command.encode()),actual_restore_executed=False,
 previous_failure_cause='NOT_ESTABLISHED_FROM_SAVED_RECORDS',precise_stage_and_safe_failure_signals_added=True,
 successful_backup_reused_read_only=True,maintenance=False,live_database_access=False,new_backup=False,
 production_changed=False,automatic_retry=False)
(R/'OFFLINE-REVIEW.json').write_text(json.dumps(review,indent=2)+'\n',encoding='utf-8',newline='\n')
(R/'README.txt').write_text('''ONE EXPLICIT RESTORE-ONLY VERIFICATION OF PRESERVED GENERATION3 BACKUP
Owner root diagnostic confirms successful backup receipt, all3 matching encrypted
artifact hashes, closed units, empty private runtime and restored R11. Previous
pipeline stderr was not persisted; exact cause is not established from records.
No claim of incorrect passphrase, corrupt backup or MariaDB defect is made.

This operation preserves that backup and every failed record. It uses a NEW
restore-only root/unit. No backup, maintenance, route change, production database
connection, live counts, DDL, application switch, mail, SMS or publication.
The original encrypted files are bound read-only. Plaintext DB restoration is
restricted to the private unit's bounded tmpfs and exact disposable Unix socket.
CPU/memory/network restrictions and hidden passphrase input remain. A complete
schema fingerprint, snapshot row counts, table checks and archive integrity must
pass; current production rows are not queried or compared to an old snapshot.

Run ONCE. Keep root console open. At the hidden prompt reuse the EXACT SAME
successful backup passphrase saved offline; do NOT create a new passphrase.
Nothing appears while typing. Do not send it in chat. This new explicit test
records precise pipeline stages and sanitized error classifications/exit codes,
without raw stderr, arguments, SQL or resident information. No automatic retry.
Return final sanitized JSON and V17_RESTORE_ONLY_EXIT_CODE. Preserve any stop.
No maintenance is used, so this operation requires no R11 reopen command.

This validates the preserved snapshot, not its freshness for a later cutover.
Legitimate production writes after that snapshot must be preserved in the final
authorized write window. No old database is automatically restored over live.
''',encoding='utf-8',newline='\n')
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p.read_bytes())+'  '+p.name+'\n'for p in sorted(R.iterdir())if p.is_file()),encoding='ascii',newline='\n')
print(json.dumps({k:v for k,v in review.items()if k!='checks'}))
