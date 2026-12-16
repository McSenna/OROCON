"""Apply the exact additive upgrade only to an isolated R5 snapshot in tmpfs.

Reuses the verified native recovery supervisor by pinned source execution, never
ordinary sibling imports. No production DB connection, backup, or deployment.
"""
from pathlib import Path
import hashlib,hmac,json,os,re,selectors,stat,subprocess,sys,time

ROOT=Path('/root/oroconnect-backups/official-migration-rehearsal-20261208-r3')
BACKUP=Path('/root/oroconnect-backups/official-upgrade-20261208-r5')
LIBRARY_PIN='e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36'
SCHEMA_PIN='45f7c1c2e8693bff5607a797f477b4feca5e4f538bd91d3b690acb6c7a888a58'
ARTIFACTS={'database.sql.gz.gpg':('0665cf14ebf053f28ed14960c1a660956d8dc6999e15d756a0cffa8d016de850',97985),
    'application.tar.gz.gpg':('7ac9e9df5f77eec39b85236af6b80fb482221c59ee627801542b22015da7e36b',34213736)}
# Set by the local packet builder before sealing; reviewed alongside exact SQL.
PACKET_PIN='1dc2957768132ea33b58074805ff0e5ba006f4462e9bfa4997dac7ceb4806aeb'

def trusted(path,mode,limit):
    p=Path(path);s=p.lstat()
    if p.resolve()!=p or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or stat.S_IMODE(s.st_mode)!=mode or not 0<s.st_size<=limit:
        raise RuntimeError('MIGRATION_SOURCE_CUSTODY_REQUIRED')
    raw=p.read_bytes()
    after=p.lstat()
    if any(getattr(s,k)!=getattr(after,k)for k in('st_dev','st_ino','st_mode','st_uid','st_gid','st_nlink','st_size','st_mtime_ns','st_ctime_ns')):
        raise RuntimeError('MIGRATION_SOURCE_CHANGED')
    return raw

def load_library():
    raw=trusted(BACKUP/'worker.py',0o400,65536)
    if hashlib.sha256(raw).hexdigest()!=LIBRARY_PIN:raise RuntimeError('SUCCESSFUL_R5_SOURCE_PIN_REQUIRED')
    text=raw.decode('utf-8')
    # Two fixed unit-name locations: worker's cgroup identity and parent launcher.
    if text.count('oroconnect-official-recovery-')!=2 or text.count('-20261208-r5.service')!=2:
        raise RuntimeError('NATIVE_SUPERVISOR_SOURCE_CONTRACT_CHANGED')
    text=text.replace('oroconnect-official-recovery-','oroconnect-official-migration-').replace('-20261208-r5.service','-20261208-r3.service')
    hook="        if schema(socket)!=record['details']['schema_sha256']:raise Stop('RESTORED_SCHEMA_FINGERPRINT_MISMATCH')\n"
    if text.count(hook)!=1:raise RuntimeError('MIGRATION_HOOK_CONTRACT_REQUIRED')
    text=text.replace(hook,hook+'        migration_details=migration(socket)\n')
    for old,new in (
        ("gpg(password,True,ROOT/'database.sql.gz.gpg')","gpg(password,True,BACKUP/'database.sql.gz.gpg')"),
        ("gpg(password,True,ROOT/'application.tar.gz.gpg')","gpg(password,True,BACKUP/'application.tar.gz.gpg')"),
        ("return {'database_restore_verified':True","return {'migration_rehearsal':migration_details,'database_restore_verified':True")):
        if text.count(old) not in(1,2):raise RuntimeError('PINNED_RESTORE_CONTRACT_REQUIRED')
        text=text.replace(old,new)
    ns={'__name__':'pinned_verified_recovery_library','__file__':str(ROOT/'worker.py')}
    exec(compile(text,'PINNED_SUCCESSFUL_R5_SUPERVISOR','exec'),ns)
    ns['ROOT']=ROOT;ns['BACKUP']=BACKUP
    return ns

def backup_receipts(lib):
    lib['custody'](BACKUP,True,True)
    records={name:json.loads(trusted(BACKUP/name,0o600,1048576))for name in
        ('BACKUP-RESULT.json','BACKUP-CLOSURE.json','RESTORE-RESULT.json','RESTORE-CLOSURE.json')}
    for v in records.values():
        if v.get('status')!='PASS' or v.get('production_restore_executed')is not False:
            raise lib['Stop']('VERIFIED_R5_RECOVERY_RECEIPTS_REQUIRED')
    for name in('BACKUP-CLOSURE.json','RESTORE-CLOSURE.json'):
        if records[name].get('unit_closed')is not True or records[name].get('production_generations_unchanged')is not True:
            raise lib['Stop']('VERIFIED_R5_CLOSURE_REQUIRED')
    b=records['BACKUP-RESULT.json'];r=records['RESTORE-RESULT.json']['details']
    if b.get('database')!='oro_live_v2' or b['details'].get('schema_sha256')!=SCHEMA_PIN or r.get('database_restore_verified')is not True or r.get('schema_fingerprint_matches')is not True or r.get('table_integrity_checks')!=28:
        raise lib['Stop']('VERIFIED_R5_RESTORATION_REQUIRED')
    for name,(pin,size)in ARTIFACTS.items():
        p=lib['custody'](BACKUP/name,private=True)
        if p.stat().st_size!=size or lib['sha'](p)!=pin or b['details']['artifacts'][name]!={'sha256':pin,'bytes':size}:
            raise lib['Stop']('EXISTING_R5_ENCRYPTED_ARTIFACT_PIN_REQUIRED')
    return b

def packet():
    raw=trusted(ROOT/'MIGRATIONS.json',0o400,131072)
    if hashlib.sha256(raw).hexdigest()!=PACKET_PIN:raise RuntimeError('EXACT_MIGRATION_PACKET_PIN_REQUIRED')
    p=json.loads(raw)
    if p.get('database')!='oro_live_v2' or p.get('old_tables')!=28 or len(p.get('statements',[]))!=34 or len(p.get('new_tables',[]))!=16:
        raise RuntimeError('EXACT_MIGRATION_PACKET_REQUIRED')
    for i,s in enumerate(p['statements'],1):
        if s.get('ordinal')!=i or hashlib.sha256(s['sql'].encode()).hexdigest()!=s.get('sha256'):
            raise RuntimeError('MIGRATION_STATEMENT_PIN_REQUIRED')
    return p

def quote(identifier):
    if not re.fullmatch('[A-Za-z_][A-Za-z0-9_]*',identifier):raise RuntimeError('CANONICAL_SQL_IDENTIFIER_REQUIRED')
    return '`'+identifier+'`'

def row_seal(lib,socket,table,columns,primary,key):
    projection=','.join("COALESCE(HEX("+quote(c)+"),'N')"for c in columns)
    sql='START TRANSACTION READ ONLY; SELECT '+projection+' FROM '+quote(table)+' ORDER BY '+','.join(map(quote,primary))+'; ROLLBACK;'
    args=lib['client'](socket)+['--quick','--raw','--database=oro_live_v2','--execute='+sql]
    mac=hmac.new(key,digestmod='sha256');rows=0;due=time.monotonic()+45
    child=subprocess.Popen(args,stdin=subprocess.DEVNULL,stdout=subprocess.PIPE,stderr=subprocess.PIPE)
    selector=selectors.DefaultSelector();selector.register(child.stdout,selectors.EVENT_READ,'out');selector.register(child.stderr,selectors.EVENT_READ,'err')
    error=bytearray()
    try:
        while selector.get_map():
            if time.monotonic()>due:raise lib['Stop']('PRIVATE_ROW_PRESERVATION_DEADLINE')
            for event,_ in selector.select(.2):
                data=os.read(event.fd,65536)
                if not data:selector.unregister(event.fileobj);continue
                if event.data=='out':mac.update(data);rows+=data.count(b'\n')
                else:
                    error.extend(data)
                    if len(error)>16384:raise lib['Stop']('PRIVATE_ROW_DIAGNOSTIC_BOUND')
        if child.wait(timeout=3)!=0:raise lib['Stop']('PRIVATE_ROW_PRESERVATION_QUERY_FAILED')
        return rows,mac.digest()
    finally:
        selector.close();child.stdout.close();child.stderr.close()
        if child.poll()is None:
            child.terminate()
            try:child.wait(timeout=5)
            except subprocess.TimeoutExpired:pass
        for i in range(len(error)):error[i]=0

def validate_auth_versions(query,Stop):
    # Canonical zero is a valid credential epoch, never a replacement for proof.
    auth_column=query("SELECT COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='oro_live_v2' AND TABLE_NAME='users' AND COLUMN_NAME='auth_version'")
    if len(auth_column)!=1 or not re.fullmatch(r'bigint(?:\(20\))? unsigned\tNO',auth_column[0]):raise Stop('EXISTING_AUTH_VERSION_SCHEMA_INCOMPATIBLE_NO_REWRITE')
    if query('SELECT COUNT(*) FROM users WHERE auth_version IS NULL OR auth_version<0 OR auth_version>18446744073709551615')!=['0']:raise Stop('EXISTING_AUTH_VERSION_INVALID_NO_REWRITE')

def statement_input(step):
    # MariaDB 10.11 client/mysql.cc stores delimiter in char[16], including NUL.
    # Do not let the client truncate our terminator into executable suffix text.
    delimiter='ORO_'+step['sha256'][:8]
    if not 1<=len(delimiter.encode('ascii'))<=15:
        raise RuntimeError('MIGRATION_CLIENT_DELIMITER_LENGTH_REQUIRED')
    if delimiter in step['sql']:
        raise RuntimeError('MIGRATION_DELIMITER_COLLISION')
    setup="SET SESSION sql_mode='STRICT_ALL_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'; SET SESSION foreign_key_checks=1; SET SESSION check_constraint_checks=1;\n"
    return (setup+'DELIMITER '+delimiter+'\n'+step['sql']+'\n'+delimiter+'\n').encode('utf-8')

def migrate(lib,socket):
    p=packet();Stop=lib['Stop'];tables=lib['TABLES']
    def query(sql):return lib['command'](lib['client'](socket)+['--database=oro_live_v2','--execute='+sql],15).decode('utf-8').splitlines()
    columns={t:[]for t in tables};primary={t:[]for t in tables}
    for line in query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='oro_live_v2' ORDER BY TABLE_NAME,ORDINAL_POSITION"):
        t,c=line.split('\t');quote(t);quote(c);columns[t].append(c)
    for line in query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='oro_live_v2' AND INDEX_NAME='PRIMARY' ORDER BY TABLE_NAME,SEQ_IN_INDEX"):
        t,c=line.split('\t');primary[t].append(c)
    if any(not columns[t]or not primary[t]for t in tables):raise Stop('EXISTING_PRIMARY_KEY_PRESERVATION_REQUIRED')
    expected_enums={
        'appointments':"enum('pending','approved','completed','cancelled','rejected')",
        'complaints':"enum('pending','in_progress','resolved','rejected')"}
    for t,expected in expected_enums.items():
        found=query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='oro_live_v2' AND TABLE_NAME='"+t+"' AND COLUMN_NAME='status'")
        if found!=[expected]:raise Stop('EXACT_EXISTING_ENUM_REQUIRED_'+t.upper())
    # CredentialVersion::normalize and the existing password-recovery migration
    # define zero as a valid initial credential epoch. Preserve every value.
    validate_auth_versions(query,Stop)
    # Existing constraints/indexes/triggers are compared without exposing rows.
    metadata_sql=("SELECT 'I',TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,COALESCE(SUB_PART,0) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='oro_live_v2' ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX;"
        "SELECT 'F',TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='oro_live_v2' AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION;"
        "SELECT 'G',EVENT_OBJECT_TABLE,TRIGGER_NAME,SHA2(ACTION_STATEMENT,256) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='oro_live_v2' ORDER BY EVENT_OBJECT_TABLE,TRIGGER_NAME;")
    baseline_metadata=query(metadata_sql)
    column_sql="SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COALESCE(HEX(COLUMN_DEFAULT),'-'),EXTRA,COALESCE(COLLATION_NAME,'-') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='oro_live_v2' ORDER BY TABLE_NAME,ORDINAL_POSITION"
    original_columns={tuple(line.split('\t')[:2]):line.split('\t')for line in query(column_sql)}
    key=bytearray(os.urandom(32));baseline={};checks=0
    try:
        for t in tables:baseline[t]=row_seal(lib,socket,t,columns[t],primary[t],key)
        for step in p['statements']:
            # Submit the unchanged complete body, including internal semicolons.
            payload=statement_input(step)
            try:lib['pipeline']([lib['client'](socket)+['--database=oro_live_v2']],input_bytes=payload,deadline=45)
            except Stop as e:raise Stop('MIGRATION_STEP_'+str(step['ordinal'])+'_'+str(e))from None
        actual=query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA='oro_live_v2' AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME")
        if set(actual)!=set(tables)|set(p['new_tables']):raise Stop('EXACT_44_TABLES_REQUIRED')
        preserved=[line for line in query(metadata_sql)if line.split('\t')[1]in tables]
        if preserved!=baseline_metadata:raise Stop('EXISTING_INDEX_FOREIGN_KEY_OR_TRIGGER_CHANGED')
        after_columns={tuple(line.split('\t')[:2]):line.split('\t')for line in query(column_sql)}
        for identifier,before in original_columns.items():
            expected=list(before)
            if identifier==('appointments','status'):
                expected[2]="enum('pending','approved','completed','cancelled','rejected','no_show')"
                expected[4]="'pending'".encode().hex().upper()
            if identifier==('complaints','status'):
                expected[2]="enum('received','under_review','in_progress','resolved','closed','pending','rejected')"
                expected[4]="'received'".encode().hex().upper()
            if after_columns.get(identifier)!=expected:raise Stop('EXISTING_COLUMN_DEFINITION_CHANGED_'+identifier[0].upper()+'_'+identifier[1].upper())
        for t in tables:
            after=row_seal(lib,socket,t,columns[t],primary[t],key)
            if after[0]!=baseline[t][0]or not hmac.compare_digest(after[1],baseline[t][1]):raise Stop('EXISTING_ROW_CONTENT_CHANGED_'+t.upper())
            checks+=1
        for t in p['new_tables']:
            if query('SELECT COUNT(*) FROM '+quote(t))!=['0']:raise Stop('NEW_TABLE_SEEDED_WITHOUT_AUTHORIZATION')
        integrity=query('CHECK TABLE '+','.join(map(quote,actual))+' QUICK;')
        if len(integrity)!=44 or any(not line.endswith('\tstatus\tOK')for line in integrity):raise Stop('MIGRATED_TABLE_CHECK_FAILED')
        return {'status':'PASS','ddl_statements':34,'old_tables_preserved':checks,'new_tables_empty':16,'table_integrity_checks':44,
            'old_rows_equal_by_ephemeral_keyed_seal':True,'existing_indexes_foreign_keys_triggers_preserved':True,
            'plaintext_row_output':False,'row_seals_persisted':False,'production_database_connections':0,
            'production_migration_executed':False,'packet_sha256':PACKET_PIN,'ddl_implicitly_commits':True}
    finally:
        for i in range(len(key)):key[i]=0
        baseline.clear()

def prepare():
    lib=load_library();lib['BACKUP']=BACKUP;lib['ROOT']=ROOT
    original_properties=lib['properties']
    def preflight():
        if sys.platform!='linux' or os.geteuid()!=0 or os.uname().nodename.split('.')[0]!='srv2145834':raise lib['Stop']('EXPECTED_ADMINISTRATOR_HOST_REQUIRED')
        if not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):raise lib['Stop']('EXACT_ISOLATED_PYTHON_FLAGS_REQUIRED')
        lib['custody'](ROOT.parent,True,True)
        for name,pin in lib['PINS'].items():
            lib['custody'](name)
            if lib['sha'](name)!=pin:raise lib['Stop']('PRODUCTION_CONFIGURATION_GENERATION_CHANGED')
        for name in lib['TOOLS']:
            if not Path(name).is_file()or not os.access(name,os.X_OK):raise lib['Stop']('REQUIRED_EXECUTABLE_UNAVAILABLE')
        if lib['memory']()[0]<4*1024**3:raise lib['Stop']('FOUR_GIB_AVAILABLE_REQUIRED')
        if os.statvfs(ROOT.parent).f_bavail*os.statvfs(ROOT.parent).f_frsize<12*1024**3:raise lib['Stop']('TWELVE_GIB_FREE_DISK_REQUIRED')
        backup_receipts(lib);return lib['services']()
    def properties(mode):
        if mode!='restore':raise lib['Stop']('MIGRATION_REHEARSAL_ONLY_NO_BACKUP')
        props=[v for v in original_properties(mode)if not v.startswith('BindReadOnlyPaths=')]
        readonly=[BACKUP/n for n in ('worker.py','database.sql.gz.gpg','application.tar.gz.gpg','BACKUP-RESULT.json','BACKUP-CLOSURE.json','RESTORE-RESULT.json','RESTORE-CLOSURE.json')]
        props+=['ReadOnlyPaths='+str(BACKUP),'BindReadOnlyPaths='+' '.join(map(str,readonly+[ROOT/'worker.py',ROOT/'MIGRATIONS.json']))]
        return props
    lib['preflight']=preflight;lib['receipt']=lambda:backup_receipts(lib);lib['properties']=properties
    lib['migration']=lambda socket:migrate(lib,socket)
    return lib

def main():
    if sys.argv[1:]not in(['--check-only'],['--launch-restore'],['restore']):raise RuntimeError('MIGRATION_REHEARSAL_ONLY_NO_PRODUCTION_EXECUTION')
    lib=prepare()
    if sys.argv[1:]in(['--check-only'],['--launch-restore']):
        packet()
    if sys.argv[1:]==['--check-only']:
        lib['preflight']();print('MIGRATION_REHEARSAL_PREFLIGHT_PASS_NO_DATABASE_NO_ATTEMPT');return 0
    return lib['main']()

if __name__=='__main__':
    try:raise SystemExit(main())
    except Exception as e:
        code=str(e)if re.fullmatch('[A-Z0-9_]{1,180}',str(e))else type(e).__name__
        print(json.dumps({'status':'MIGRATION_STOP_PRESERVE_NO_RETRY','code':code,'production_migration_executed':False}));raise SystemExit(1)
