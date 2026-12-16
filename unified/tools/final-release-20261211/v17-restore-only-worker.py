"""One isolated restore of the preserved successful generation3 snapshot.

No backup entry point, live DB client, maintenance or application activation.
The accepted engine provides hidden input, limits, pipes and disposable DB.
"""
from pathlib import Path
import hashlib,json,os,re,stat,sys

ROOT=Path('/root/oroconnect-backups/v17-restore-only-20261211-r1')
SOURCE=Path('/root/oroconnect-backups/v17-current-recovery-20261211-r3')
LIBRARY_PIN='e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36'
ARTIFACTS=('database.sql.gz.gpg','application.tar.gz.gpg','database-account-grants.txt.gz.gpg')

def trusted(p,mode=0o600,limit=1048576):
    s=p.lstat()
    if p.resolve()!=p or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or stat.S_IMODE(s.st_mode)!=mode or s.st_size>limit:
        raise RuntimeError('RESTORE_ONLY_PRIVATE_CUSTODY_REQUIRED')
    return p.read_bytes()

def pipeline_label(stages):
    args=[v[0]if isinstance(v,tuple)else v for v in stages]
    names=[Path(v[0]).name for v in args]
    if names==['mariadb-install-db']:return 'PRIVATE_DATABASE_INITIALIZATION'
    if names==['gpg','gzip','mariadb']:return 'PRIVATE_DATABASE_IMPORT'
    if names==['gpg','tar']:return 'APPLICATION_ARCHIVE_INTEGRITY'
    if names==['gpg','gzip']:
        name=Path(args[0][-1]).name
        if name==ARTIFACTS[0]:return 'DATABASE_DECRYPTION_AND_GZIP_INTEGRITY'
        if name==ARTIFACTS[2]:return 'ENCRYPTED_GRANT_ARCHIVE_INTEGRITY'
    raise RuntimeError('RESTORE_ONLY_PIPELINE_NOT_ALLOWED')

def safe_signals(diagnostics):
    raw=b'\n'.join(bytes(v)for v in diagnostics).lower()
    signals=[]
    for text,code in ((b'bad session key','GPG_BAD_SESSION_KEY'),(b'bad passphrase','GPG_BAD_PASSPHRASE'),
        (b'permission denied','PERMISSION_DENIED'),(b'no such file or directory','MISSING_FILE'),
        (b'cannot allocate memory','MEMORY_ALLOCATION_FAILED'),(b'unknown option','UNKNOWN_OPTION'),
        (b'unknown variable','UNKNOWN_VARIABLE'),(b'operation not permitted','OPERATION_NOT_PERMITTED'),
        (b'decryption failed','GPG_DECRYPTION_FAILED'),(b'no valid openpgp data','GPG_INVALID_CIPHERTEXT')):
        if text in raw:signals.append(code)
    sql=sorted(set(x.decode('ascii')for x in re.findall(rb'error\s+([0-9]{3,5})(?:\s|\()',raw)))
    return signals,sql

def load():
    library=trusted(ROOT/'recovery-library-r5.py',0o400)
    if hashlib.sha256(library).hexdigest()!=LIBRARY_PIN:raise RuntimeError('ACCEPTED_RECOVERY_LIBRARY_REQUIRED')
    text=library.decode()
    if text.count('-20261208-r5.service')!=2:raise RuntimeError('EXACT_LIBRARY_UNITS_REQUIRED')
    text=text.replace('-20261208-r5.service','-v17-restore-only-20261211-r1.service')
    failure="raise Stop('PIPELINE_EXIT_'+str(failed[0][0])+'_'+str(failed[0][1])+('_SQL_'+codes[0]if codes else''))"
    if text.count(failure)!=1:raise RuntimeError('EXACT_LIBRARY_PIPELINE_FAILURE_REQUIRED')
    text=text.replace(failure,'save_pipeline_failure(stages,failed,diagnostics)\n            '+failure)
    old="saved(mode.upper()+'-RESULT.json',result);print(json.dumps(result,allow_nan=False),flush=True)"
    if text.count(old)!=1:raise RuntimeError('EXACT_LIBRARY_RESULT_REQUIRED')
    text=text.replace(old,"saved(mode.upper()+'-RESULT.json',result);print(json.dumps(dict(status=status,mode=mode,phase=phase,safe_reason=reason,private_result_saved=True,production_restore_executed=False,credentials_printed=False)),flush=True)")
    ns={'__name__':'accepted_restore_only_library','__file__':str(ROOT/'worker.py')}
    exec(compile(text,'ACCEPTED_ENGINE_RESTORE_ONLY','exec'),ns)
    bindings=json.loads(trusted(ROOT/'SOURCE-BINDINGS.json'))
    baseline=json.loads(trusted(SOURCE/'BASELINE.json'))
    ns['ROOT']=ROOT;ns['GENERATIONS']=baseline['services'];ns['TABLES']=tuple(baseline['tables'])
    old_restore=ns['restore'];old_schema=ns['schema'];old_client=ns['client'];old_gpg=ns['gpg'];old_pipeline=ns['pipeline'];old_properties=ns['properties']
    def receipt():
        for name,pin in bindings['receipts_sha256'].items():
            if name not in ('BACKUP-RESULT.json','BACKUP-CLOSURE.json','BASELINE.json')or hashlib.sha256(trusted(SOURCE/name)).hexdigest()!=pin:
                raise ns['Stop']('PRESERVED_BACKUP_RECEIPT_CHANGED')
        result=json.loads(trusted(SOURCE/'BACKUP-RESULT.json'));closure=json.loads(trusted(SOURCE/'BACKUP-CLOSURE.json'))
        if result.get('status')!='PASS'or result.get('mode')!='backup'or result.get('database')!='oro_live_v2' or closure.get('status')!='PASS'or closure.get('unit_closed')is not True:
            raise ns['Stop']('SUCCESSFUL_PRESERVED_BACKUP_REQUIRED')
        for name in ARTIFACTS:
            p=SOURCE/name;ns['custody'](p,private=True);a=result['details']['artifacts'][name]
            if p.stat().st_size!=a['bytes']or ns['sha'](p)!=a['sha256']:raise ns['Stop']('PRESERVED_BACKUP_CIPHERTEXT_CHANGED')
        return result
    def preflight():
        if os.geteuid()!=0 or os.uname().nodename.split('.')[0]!='srv2145834':raise ns['Stop']('EXPECTED_ROOT_HOST_REQUIRED')
        ns['custody'](ROOT,True,True);ns['custody'](SOURCE,True,True);ns['services']();receipt()
        for name in ns['TOOLS']:
            if not Path(name).is_file()or not os.access(name,os.X_OK):raise ns['Stop']('RECOVERY_EXECUTABLE_REQUIRED')
        if ns['memory']()[0]<4*ns['GIB']:raise ns['Stop']('FOUR_GIB_AVAILABLE_REQUIRED')
        if os.statvfs(ROOT).f_bavail*os.statvfs(ROOT).f_frsize<12*ns['GIB']:raise ns['Stop']('TWELVE_GIB_FREE_DISK_REQUIRED')
        return ns['services']()
    def client(socket=None):
        if socket!=ROOT/'restore-runtime/db.sock':raise ns['Stop']('ONLY_EXACT_DISPOSABLE_DATABASE_SOCKET_ALLOWED')
        return old_client(socket)
    def schema(socket=None):
        if socket!=ROOT/'restore-runtime/db.sock':raise ns['Stop']('ONLY_DISPOSABLE_SCHEMA_QUERY_ALLOWED')
        return old_schema(socket)
    def gpg(password,decrypt=False,source=None):
        if not decrypt or source is None:raise ns['Stop']('RESTORE_ONLY_NO_NEW_ENCRYPTION')
        source=Path(source)
        if source.parent not in (ROOT,SOURCE)or source.name not in ARTIFACTS:raise ns['Stop']('ONLY_PRESERVED_CIPHERTEXT_ALLOWED')
        return old_gpg(password,True,SOURCE/source.name)
    def save_pipeline_failure(stages,failed,diagnostics):
        signals,sql=safe_signals(diagnostics)
        value=dict(stage=pipeline_label(stages),exit_codes=[dict(stage_index=i,exit_code=code)for i,code in failed],
            signals=signals,sql_error_codes=sql,raw_stderr_saved=False,credentials_printed=False,
            production_restore_executed=False,automatic_retry=False)
        ns['saved']('RESTORE-PIPELINE-FAILURE.json',value);print(json.dumps(value),flush=True)
    def pipeline(stages,output=None,input_bytes=None,deadline=600):
        if output is not None or input_bytes is not None:raise ns['Stop']('RESTORE_ONLY_NO_OUTPUT_ARTIFACT_OR_INJECTED_INPUT')
        label=pipeline_label(stages)
        print(json.dumps(dict(restore_stage=label,production_database_access=False)),flush=True)
        return old_pipeline(stages,output,input_bytes,deadline)
    def restore(password):
        result=old_restore(password);record=receipt()
        if result['restored_row_counts']!=record['details']['current_row_counts_private']:raise ns['Stop']('RESTORED_COUNTS_DIFFER_FROM_BACKUP_SNAPSHOT')
        ns['pipeline']([ns['gpg'](password,True,SOURCE/ARTIFACTS[2]),['/usr/bin/gzip','-t']])
        result.pop('restored_row_counts')
        result.update(restored_counts_match_backup_snapshot=True,live_counts_not_queried=True,
            backup_reused=True,new_backup_created=False,maintenance_used=False,production_tables_written=0,
            grant_archive_integrity_verified=True,database_grants_reapplied=False)
        return result
    def properties(mode):
        if mode!='restore':raise ns['Stop']('RESTORE_ONLY_MODE_REQUIRED')
        values=old_properties(mode)
        values=[v+' /var/lib/oroconnect /var/lib/php/sessions /opt/oroconnect-official-release-20261209-r11 /opt/oroconnect-official-release-20261211-v17-r1'if v.startswith('InaccessiblePaths=-/run/user -/var/lib/mysql')else v for v in values]
        readonly=[SOURCE/n for n in (*ARTIFACTS,'BACKUP-RESULT.json','BACKUP-CLOSURE.json','BASELINE.json')]
        readonly+=[ROOT/n for n in ('worker.py','recovery-library-r5.py','SOURCE-BINDINGS.json')]
        return ['BindReadOnlyPaths='+' '.join(map(str,readonly))if v.startswith('BindReadOnlyPaths=')else v for v in values]
    def forbidden_backup(*_):raise ns['Stop']('RESTORE_ONLY_BACKUP_FORBIDDEN')
    ns.update(preflight=preflight,receipt=receipt,client=client,schema=schema,gpg=gpg,pipeline=pipeline,
        save_pipeline_failure=save_pipeline_failure,restore=restore,properties=properties,backup=forbidden_backup)
    return ns

if __name__=='__main__':
    try:
        if sys.argv[1:]not in (['--launch-restore'],['restore']):raise RuntimeError('ONLY_EXPLICIT_RESTORE_ACTION_ALLOWED')
        raise SystemExit(load()['main']())
    except Exception as e:
        print(json.dumps(dict(status='RESTORE_ONLY_STOP_PRESERVE',safe_code=str(e)if re.fullmatch('[A-Z0-9_]{1,120}',str(e))else type(e).__name__,automatic_retry=False)),flush=True)
        raise SystemExit(1)
