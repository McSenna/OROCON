"""Current-generation adapter around the immutable, previously accepted R5 engine."""
from pathlib import Path
import hashlib,json,os,re,stat,sys

ROOT=Path('/root/oroconnect-backups/v17-current-recovery-20261211-r1')
LIBRARY_PIN='e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36'

def trusted(p,mode=None,limit=1048576):
    s=p.lstat()
    if p.resolve()!=p or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or s.st_mode&0o022 or s.st_size>limit or(mode is not None and stat.S_IMODE(s.st_mode)!=mode):raise RuntimeError('CURRENT_RECOVERY_CUSTODY_REQUIRED')
    return p.read_bytes()

def load():
    raw=trusted(ROOT/'recovery-library-r5.py',0o400)
    if hashlib.sha256(raw).hexdigest()!=LIBRARY_PIN:raise RuntimeError('ACCEPTED_RECOVERY_LIBRARY_REQUIRED')
    text=raw.decode()
    if text.count('-20261208-r5.service')!=2:raise RuntimeError('EXACT_LIBRARY_UNIT_NAMES_REQUIRED')
    text=text.replace('-20261208-r5.service','-v17-20261211-r1.service')
    text=text.replace('EXPECTED_28_INNODB_TABLES_REQUIRED','EXACT_CURRENT_INNODB_TABLES_REQUIRED')
    # Keep full receipts private. Terminal summaries never include table counts.
    old="saved(mode.upper()+'-RESULT.json',result);print(json.dumps(result,allow_nan=False),flush=True)"
    if text.count(old)!=1:raise RuntimeError('EXACT_LIBRARY_RESULT_PRINT_REQUIRED')
    text=text.replace(old,"saved(mode.upper()+'-RESULT.json',result);print(json.dumps({'status':status,'mode':mode,'phase':phase,'safe_reason':reason,'private_result_saved':True,'credentials_printed':False,'production_restore_executed':False}),flush=True)")
    ns={'__name__':'accepted_recovery_library','__file__':str(ROOT/'worker.py')}
    exec(compile(text,'ACCEPTED_R5_CURRENT_ADAPTER','exec'),ns)
    baseline=json.loads(trusted(ROOT/'BASELINE.json',0o600))
    ns['ROOT']=ROOT;ns['GENERATIONS']=baseline['services'];ns['TABLES']=tuple(baseline['tables'])
    ns['ARCHIVE_PATHS']=tuple(baseline['archive_paths'])
    old_schema=ns['schema'];old_backup=ns['backup'];old_restore=ns['restore'];old_properties=ns['properties'];old_receipt=ns['receipt']
    def window():
        v=json.loads(trusted(ROOT/'WRITE-WINDOW.json',0o600))
        if v.get('status')!='CLOSED_AND_DRAINED_NO_EXTERNAL_WRITES' or v.get('database')!='oro_live_v2':raise ns['Stop']('CURRENT_CLOSED_WRITE_WINDOW_REQUIRED')
        for name,pin in v['maintenance_vhost_hashes'].items():
            if hashlib.sha256(trusted(Path('/etc/apache2/sites-available')/name)).hexdigest()!=pin:raise ns['Stop']('CURRENT_MAINTENANCE_BINDING_CHANGED')
        return v
    def schema(socket=None):
        value=old_schema(socket)
        if value!=baseline['schema_sha256']:raise ns['Stop']('CURRENT_FROZEN_SCHEMA_CHANGED')
        return value
    def preflight():
        if os.geteuid()!=0 or os.uname().nodename.split('.')[0]!='srv2145834':raise ns['Stop']('EXPECTED_ROOT_HOST_REQUIRED')
        ns['custody'](ROOT,True,True);window();ns['services']()
        for ref in baseline['private_bindings']:
            p=Path(ref['path']);s=p.lstat()
            if p.resolve()!=p or not stat.S_ISREG(s.st_mode)or s.st_uid!=ref['uid']or s.st_gid!=ref['gid']or stat.S_IMODE(s.st_mode)!=ref['mode']or s.st_nlink!=1 or s.st_mode&0o022 or hashlib.sha256(p.read_bytes()).hexdigest()!=ref['sha256']:raise ns['Stop']('CURRENT_PRIVATE_BINDING_CHANGED')
        for name in ns['TOOLS']:
            if not Path(name).is_file()or not os.access(name,os.X_OK):raise ns['Stop']('RECOVERY_EXECUTABLE_REQUIRED')
        if ns['memory']()[0]<4*ns['GIB']:raise ns['Stop']('FOUR_GIB_AVAILABLE_REQUIRED')
        if os.statvfs(ROOT).f_bavail*os.statvfs(ROOT).f_frsize<12*ns['GIB']:raise ns['Stop']('TWELVE_GIB_FREE_DISK_REQUIRED')
        schema()
        return ns['services']()
    def counts(socket=None):
        sql='START TRANSACTION READ ONLY; '+';'.join('SELECT COUNT(*) FROM `'+t+'`'for t in ns['TABLES'])+'; ROLLBACK;'
        rows=ns['command'](ns['client'](socket)+['--database=oro_live_v2','--execute='+sql],30).decode().splitlines()
        if len(rows)!=len(ns['TABLES'])or any(not re.fullmatch('[0-9]+',v)for v in rows):raise ns['Stop']('BOUNDED_TABLE_COUNTS_REQUIRED')
        return dict(zip(ns['TABLES'],map(int,rows)))
    def backup(password):
        window();before=counts();result=old_backup(password)
        # Account/host values were strictly validated and privately frozen before
        # maintenance. Authentication hashes and grants travel only through pipes
        # into ciphertext; they are never printed or applied to either database.
        statements=[]
        for user,host in baseline['database_accounts']:
            if not re.fullmatch('[A-Za-z0-9_.-]{0,80}',user)or not re.fullmatch('[A-Za-z0-9_.:%-]{1,255}',host):raise ns['Stop']('CANONICAL_DATABASE_ACCOUNT_REQUIRED')
            account="'"+user+"'@'"+host+"'"
            statements+=['SHOW CREATE USER '+account,'SHOW GRANTS FOR '+account]
        grants=ROOT/'database-account-grants.txt.gz.gpg'
        ns['pipeline']([ns['client']()+['--execute='+';'.join(statements)+';'],['/usr/bin/gzip','-1'],ns['gpg'](password)],grants)
        ns['pipeline']([ns['gpg'](password,True,grants),['/usr/bin/gzip','-t']])
        result['artifacts'][grants.name]={'sha256':ns['sha'](grants),'bytes':grants.stat().st_size}
        if counts()!=before:raise ns['Stop']('WRITES_OBSERVED_DURING_CLOSED_BACKUP')
        result.update(live_writes_paused=True,cross_database_file_snapshot_atomicity='APPLICATION_WRITERS_CLOSED_AND_DRAINED',
                      current_row_counts_private=before,active_private_and_upload_roots_included=True,
                      php_sessions_included=True,original_vhosts_included_separately=True,database_account_grants_encrypted=True)
        return result
    def receipt():
        result=old_receipt();p=ROOT/'database-account-grants.txt.gz.gpg';ns['custody'](p,private=True)
        if ns['sha'](p)!=result['details']['artifacts'][p.name]['sha256']:raise ns['Stop']('DATABASE_GRANTS_CIPHERTEXT_MISMATCH')
        return result
    def restore(password):
        window();result=old_restore(password)
        before=ns['receipt']()['details']['current_row_counts_private']
        if result['restored_row_counts']!=before:raise ns['Stop']('CURRENT_BACKUP_RESTORED_COUNTS_DIFFER')
        ns['pipeline']([ns['gpg'](password,True,ROOT/'database-account-grants.txt.gz.gpg'),['/usr/bin/gzip','-t']])
        result.pop('restored_row_counts');result.update(restored_counts_match_closed_snapshot=True,
            restored_table_count=len(before),production_tables_written=0,grant_archive_integrity_verified=True,
            database_grants_reapplied=False)
        return result
    def properties(mode):
        values=old_properties(mode)
        if mode=='restore':
            values=[v+' /var/lib/oroconnect /var/lib/php/sessions /opt/oroconnect-official-release-20261209-r11 /opt/oroconnect-official-release-20261211-v17-r1'
                    if v.startswith('InaccessiblePaths=-/run/user -/var/lib/mysql')else v for v in values]
            values=[v+' '+' '.join(str(ROOT/n)for n in('BASELINE.json','recovery-library-r5.py','database-account-grants.txt.gz.gpg'))
                    if v.startswith('BindReadOnlyPaths=')else v for v in values]
        return values
    ns.update(preflight=preflight,schema=schema,backup=backup,restore=restore,properties=properties,receipt=receipt)
    return ns

if __name__=='__main__':
    try:raise SystemExit(load()['main']())
    except Exception as e:
        print(json.dumps(dict(status='CURRENT_RECOVERY_STOP_PRESERVE',code=str(e)if re.fullmatch('[A-Z0-9_]{1,100}',str(e))else type(e).__name__,automatic_retry=False)))
        raise SystemExit(1)
