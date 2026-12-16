"""Offline review and exact root handoff for current backup/restore only."""
from pathlib import Path
import hashlib,json,re,runpy,types,zlib,base64,sys,ast
B=Path(__file__).resolve().parents[2];T=B/'tools/final-release-20261211'
assert sys.argv[1:]in([],['--separate-backup-restore-results'])
revision='r2'if sys.argv[1:]else'r1'
R=B/('releases/v17-current-recovery-20261211-'+revision)
assert not R.exists(),'PRESERVE_CURRENT_RECOVERY_HANDOFF'
sha=lambda b:hashlib.sha256(b).hexdigest()
source=(B/'tools/production-recovery-r5/00-STAGE.READABLE.COMMAND.txt').read_text()
marker='OROCONNECT_REVIEWED_RECOVERY_SOURCE_END'
library=source.split("<<'"+marker+"'\n",1)[1].split('\n'+marker+'\n',1)[0].encode()+b'\n'
assert sha(library)=='e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36'
worker=(T/'v17-current-recovery-worker.py').read_bytes();control=(T/'v17-current-recovery-control.py').read_bytes()
if revision=='r2':
    prior=B/'releases/v17-current-recovery-20261211-r1'
    for line in(prior/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
        pin,name=line.split('  ',1);assert sha((prior/name).read_bytes())==pin
    assert (prior/'worker.py').read_bytes()==worker
    def function_source(raw,name):
        text=raw.decode();node=next(n for n in ast.parse(text).body if isinstance(n,ast.FunctionDef)and n.name==name)
        return ast.get_source_segment(text,node)
    assert function_source((prior/'control.py').read_bytes(),'maintenance_text')==function_source(control,'maintenance_text')
for name,raw in [('accepted-library',library),('worker',worker),('control',control)]:compile(raw,name,'exec')
baseline=dict(tables=['residents','users'],services={'apache2.service':'a'*32,'mariadb.service':'b'*32},
              archive_paths=['etc/oroconnect'],schema_sha256='c'*64,database_accounts=[['oro_live_svc','localhost']],private_bindings=[])
module=runpy.run_path(str(T/'v17-current-recovery-worker.py'),run_name='offline_worker_review')
checks=[]
def check(v,name):
    assert v,name;checks.append(name)
def fake_trusted(p,mode=None,limit=1048576):
    if p.name=='recovery-library-r5.py':return library
    if p.name=='BASELINE.json':return json.dumps(baseline).encode()
    raise AssertionError('UNEXPECTED_PRIVATE_OR_FILE_READ')
module['load'].__globals__['trusted']=fake_trusted
ns=module['load']()
check(ns['TABLES']==tuple(baseline['tables']),'current_table_set_not_legacy_28')
check(ns['GENERATIONS']==baseline['services'],'current_services_frozen')
check(ns['ROOT'].as_posix()=='/root/oroconnect-backups/v17-current-recovery-20261211-r1','new_root_preserves_prior_backups')
original={'__name__':'old_library_offline','__file__':'OLD_ACCEPTED_LIBRARY'}
exec(compile(library,'OLD_ACCEPTED_LIBRARY','exec'),original)
for name in ('gpg','pipeline','network_admission','phrase','Monitor'):
    value=ns[name];old=original[name]
    if isinstance(value,type):
        for method in ('__init__','watch','__enter__','__exit__'):
            check(getattr(value,method).__code__.co_code==getattr(old,method).__code__.co_code,'unchanged_monitor_'+method)
    else:check(value.__code__.co_code==old.__code__.co_code,'accepted_engine_unchanged_'+name)
real_os=ns['os'];ns['os']=types.SimpleNamespace(sched_getaffinity=lambda pid:{0})
try:
    for mode in ('backup','restore'):
        props=ns['properties'](mode)
        for value in ('MemoryMax=2G','MemorySwapMax=0','CPUQuota=100%','RestrictAddressFamilies=AF_UNIX','IPAddressDeny=any','LimitCORE=0','ProtectSystem=strict'):
            check(value in props,mode+'_'+value)
        if mode=='restore':
            check(any(v.startswith('TemporaryFileSystem=')and'size=1280M'in v for v in props),'restore_ram_only')
            inaccessible=next(v for v in props if v.startswith('InaccessiblePaths=-/run/user -/var/lib/mysql'))
            check(all(v in inaccessible for v in ('/run/mysqld','/etc/oroconnect','/var/lib/oroconnect','/var/lib/php/sessions','/opt/oroconnect-official-release-20261209-r11')),'restore_cannot_access_live_data_and_evidence')
            readonly=next(v for v in props if v.startswith('BindReadOnlyPaths='))
            check(all(v in readonly for v in ('BASELINE.json','recovery-library-r5.py','database-account-grants.txt.gz.gpg')),'restore_receipts_and_grants_readonly')
finally:ns['os']=real_os
def bad_trusted(p,mode=None,limit=1048576):return library+b'changed'if p.name=='recovery-library-r5.py'else json.dumps(baseline).encode()
module['load'].__globals__['trusted']=bad_trusted
try:module['load']()
except RuntimeError as e:check(str(e)=='ACCEPTED_RECOVERY_LIBRARY_REQUIRED','changed_library_denied_before_execution')
else:raise AssertionError('CHANGED_LIBRARY_ACCEPTED')
c=runpy.run_path(str(T/'v17-current-recovery-control.py'),run_name='offline_control_review')
fixture=b'<VirtualHost *:443>\nDocumentRoot /old/public\nSetEnv KEEP existing\n</VirtualHost>\n'
closed=c['maintenance_text'](fixture)
check(closed.count(b'OROCONNECT_V17_BACKUP_WINDOW')==2,'unique_bounded_window_block')
check(b'RewriteRule ^ - [R=503,L]'in closed,'window_blocks_all_requests_including_loopback')
check(b'DocumentRoot /old/public\nSetEnv KEEP existing'in closed,'source_and_private_env_preserved')
for value in (closed,fixture+fixture,b'no virtual host'):
    try:c['maintenance_text'](value)
    except RuntimeError:checks.append('ambiguous_or_existing_window_denied')
    else:raise AssertionError('UNSAFE_VHOST_TEXT_ACCEPTED')
check(b'--single-transaction'in library and b'--skip-networking'in library,'accepted_snapshot_and_socket_only_restore')
check(b'--system'in worker or b'SHOW CREATE USER'in worker,'database_accounts_encrypted_not_applied')
check(b'production_database_restore=False'in control and b'ddl_executed=False'in control,'operation_scope_backup_only')
R.mkdir()
for name,raw in [('worker.py',worker),('control.py',control)]:
    (R/name).write_bytes(raw)
files={'worker.py':worker,'control.py':control}
compressed={name:base64.b64encode(zlib.compress(raw,9)).decode()for name,raw in files.items()}
pins={name:sha(raw)for name,raw in files.items()}
header='FILES='+repr(compressed)+'\nPINS='+repr(pins)+'\n'
program=header+r'''
from pathlib import Path
import base64,hashlib,json,os,stat,subprocess,zlib
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'
root=Path('/root/oroconnect-backups/v17-current-recovery-20261211-r1')
assert not os.path.lexists(root),'PRESERVE_CURRENT_RECOVERY_NO_RETRY'
parent=root.parent;s=parent.lstat();assert parent.resolve()==parent and stat.S_ISDIR(s.st_mode)and s.st_uid==0 and not s.st_mode&0o022,'ROOT_BACKUP_PARENT_REQUIRED'
old=Path('/root/oroconnect-backups/official-upgrade-20261208-r5/worker.py');s=old.lstat()
assert old.resolve()==old and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==0o400,'ACCEPTED_LIBRARY_CUSTODY_REQUIRED'
library=old.read_bytes();assert hashlib.sha256(library).hexdigest()=='e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36','ACCEPTED_LIBRARY_PIN_REQUIRED'
stage=Path('/root/oroconnect-backups/registration-v17-stage-20261211-r1/STAGE-RESULT.json');s=stage.lstat()
assert stage.resolve()==stage and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==0o600,'STAGE_RESULT_CUSTODY_REQUIRED'
v=json.loads(stage.read_bytes());assert v['status']=='V17_BACKEND_ADMIN_STAGED_INACTIVE_PREFLIGHT_COMPLETE'and v['r11_routes_unchanged']and v['payload_sha256']=='d0daa810b94415495da35fbc6a86574213a8aab38c9c3124b6feaa494c4154db','CURRENT_STAGE_REQUIRED'
bodies={}
for name,body in FILES.items():
 assert name in ('worker.py','control.py')
 raw=zlib.decompress(base64.b64decode(body));assert len(raw)<=65536 and hashlib.sha256(raw).hexdigest()==PINS[name],'REVIEWED_RECOVERY_SOURCE_REQUIRED'
 compile(raw,name,'exec');bodies[name]=raw
root.mkdir(mode=0o700)
for folder in ('gnupg','restore-runtime','configuration-before'):(root/folder).mkdir(mode=0o700)
for name,body in dict(bodies,**{'recovery-library-r5.py':library}).items():
 p=root/name
 with p.open('xb')as f:f.write(body);f.flush();os.fsync(f.fileno())
 os.chmod(p,0o400)
print('CURRENT_RECOVERY_SOURCE_VERIFIED_NO_DEPLOYMENT_OR_MIGRATION',flush=True)
os.execv('/usr/bin/python3',['/usr/bin/python3','-I','-S','-B',str(root/'control.py'),'--current-backup-and-restore'])
'''
compile(program,'<current-recovery-stage>','exec')
command="(\nset +x\nset +v\nset -eu\numask 077\nif /usr/bin/timeout --foreground 2400s /usr/bin/python3 -I -S -B - <<'ORO_V17_CURRENT_RECOVERY'\n"+program+"\nORO_V17_CURRENT_RECOVERY\nthen oro_backup_exit=0; else oro_backup_exit=$?; fi\nprintf 'V17_CURRENT_RECOVERY_EXIT_CODE=%s\\n' \"$oro_backup_exit\"\nexit \"$oro_backup_exit\"\n)\n"
(R/'BACKUP-RESTORE-RETURN-R11.COMMAND.txt').write_text(command,encoding='utf-8',newline='\n')
reopen="(\nset +x\nset +v\nset -eu\n/usr/bin/python3 -I -S -B - <<'ORO_V17_REOPEN_ONLY'\nfrom pathlib import Path\nimport hashlib,os,stat\np=Path('/root/oroconnect-backups/v17-current-recovery-20261211-r1/control.py');s=p.lstat()\nassert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834' and p.resolve()==p and stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==0o400\nassert hashlib.sha256(p.read_bytes()).hexdigest()=="+repr(pins['control.py'])+"\nos.execv('/usr/bin/python3',['/usr/bin/python3','-I','-S','-B',str(p),'--reopen-only'])\nORO_V17_REOPEN_ONLY\n)\n"
(R/'REOPEN-ONLY-IF-NEEDED.COMMAND.txt').write_text(reopen,encoding='utf-8',newline='\n')
result=dict(status='CURRENT_RECOVERY_OFFLINE_REVIEW_PASS_NATIVE_EXECUTION_PENDING',checks=len(checks),checks_named=checks,
    actual_encryption_tested=False,actual_database_restore_tested=False,actual_systemd_tested=False,
    accepted_library_sha256=sha(library),sources_sha256=pins,command_sha256=sha(command.encode()),
    reopen_command_sha256=sha(reopen.encode()),production_changed=False)
(R/'OFFLINE-REVIEW.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8',newline='\n')
(R/'README.txt').write_text('''CURRENT V17 RELEASE RECOVERY - BACKUP / RESTORE / RETURN TO R11 ONLY
Run at a short maintenance window when staff are not writing. This operation
temporarily returns503 for all web/API requests, drains Apache workers, refuses
unreviewed schedulers/writers, freezes current schema/private bindings, creates
encrypted database/files/config/keys/session/account-grant snapshots, restores
only into a disposable socket-only RAM database, compares schema/table counts,
and restores the exact original R11 routes. No migration, source switch, public
registration activation, APK publication, SMS, automatic identity approval or
production database restore is performed. Existing application/account/signing
keys are unchanged. No plaintext database dump is written to disk.

Keep the root console open. Enter the backup passphrase PRIVATELY when prompted
(twice for backup confirmation, once for restoration); never send it in chat.
Existing recovery encryption/hidden input/resources are reused from pinned R5.
The adapter replaces only old generation/table/scope bindings and adds encrypted
account grants plus closed-snapshot count comparison. Grants are never applied.
Offline review does not establish actual systemd/GPG/restore acceptance.

Return sanitized final JSON and V17_CURRENT_RECOVERY_EXIT_CODE; preserve a stop.
If manual_reopen_required is true, use the separately pinned REOPEN-ONLY command
after both test-owned units close. Do not rerun backup/restore, delete markers,
restore an old live database or stop MariaDB/Qwen. A later cutover must validate
backup freshness again if legitimate writes occur after this rehearsal/window.
Production activation still requires controller policy and actual native/runtime
acceptance. No institutional approval is created by this technical operation.
''',encoding='utf-8',newline='\n')
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p.read_bytes())+'  '+p.name+'\n'for p in sorted(R.iterdir())if p.is_file()),encoding='ascii',newline='\n')
print(json.dumps({k:v for k,v in result.items()if k not in('checks_named','sources_sha256')}))
