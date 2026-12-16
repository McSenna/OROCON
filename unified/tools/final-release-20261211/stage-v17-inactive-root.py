"""Root inactive source staging and metadata preflight; no live route/config/DDL."""
from pathlib import Path,PurePosixPath
import hashlib,io,json,os,re,shutil,stat,subprocess,tarfile,time

CONTROL=Path('/root/oroconnect-backups/registration-v17-stage-20261211-r1')
DEST=Path('/opt/oroconnect-official-release-20261211-v17-r1')
PAYLOAD_PIN='d0daa810b94415495da35fbc6a86574213a8aab38c9c3124b6feaa494c4154db'
VHOSTS={'oroconnect.conf':'324d89fb1ec37194abaf9839332d1ef0d3de5d028874a518652a22ec84723663',
        'oroconnect-ssl.conf':'d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32'}
sha=lambda raw:hashlib.sha256(raw).hexdigest()

def require(value,code):
    if not value:raise RuntimeError(code)

def validate_payload(raw,rows):
    require(len(raw)<=64*1024**2,'PAYLOAD_SIZE_BOUND')
    expected={v['path']:v for v in rows}
    require(len(expected)==len(rows) and len(rows)>0,'UNIQUE_INVENTORY_REQUIRED')
    bodies={}
    with tarfile.open(fileobj=io.BytesIO(raw),mode='r:') as archive:
        for member in archive:
            name=member.name;rel=PurePosixPath(name)
            require(bool(re.fullmatch(r'[A-Za-z0-9_./-]+',name))and not rel.is_absolute()
                    and '..'not in rel.parts and '.'not in rel.parts
                    and str(rel)==name and len(rel.parts)>1
                    and rel.parts[0]in('backend','public'), 'CANONICAL_RUNTIME_PATH_REQUIRED')
            require(member.isfile()and not member.issym()and not member.islnk(),'REGULAR_PAYLOAD_MEMBER_REQUIRED')
            require(name in expected and name not in bodies,'EXACT_UNIQUE_MEMBER_REQUIRED')
            row=expected[name]
            require(0<=member.size==row['bytes']<=16*1024**2,'EXACT_MEMBER_SIZE_REQUIRED')
            body=archive.extractfile(member).read(member.size+1)
            require(len(body)==member.size and sha(body)==row['sha256'],'PAYLOAD_MEMBER_DIGEST_REQUIRED')
            bodies[name]=body
    require(set(bodies)==set(expected),'COMPLETE_PAYLOAD_REQUIRED')
    return bodies

def trusted(path,owner=0,mode=None,limit=64*1024**2):
    s=path.lstat()
    require(path.resolve()==path and stat.S_ISREG(s.st_mode)and s.st_uid==owner
            and s.st_nlink==1 and not s.st_mode&0o022 and s.st_size<=limit
            and(mode is None or stat.S_IMODE(s.st_mode)==mode),'TRUSTED_FILE_CUSTODY_REQUIRED')
    return path.read_bytes()

def command(args,seconds=8):
    p=subprocess.run(args,stdin=subprocess.DEVNULL,capture_output=True,timeout=seconds)
    require(p.returncode==0 and len(p.stdout)<=262144,'BOUNDED_METADATA_COMMAND_REQUIRED')
    return p.stdout

def services():
    result={}
    for name in ('apache2.service','mariadb.service'):
        v=dict(line.split('=',1)for line in command(['/usr/bin/systemctl','show',name,
               '--property=ActiveState,InvocationID','--no-pager']).decode().splitlines()if '='in line)
        require(v.get('ActiveState')=='active'and re.fullmatch('[a-f0-9]{32}',v.get('InvocationID','')),'ACTIVE_CORE_SERVICES_REQUIRED')
        result[name]=v['InvocationID']
    return result

def schema():
    names=('users','residents','registration_intakes','registration_intake_revisions',
           'registration_intake_evidence','registration_intake_operations','registration_email_otps',
           'registration_intake_manual_photos','document_pdf_artifacts','document_pdf_heads','document_pdf_events')
    values=','.join("'"+v+"'"for v in names)
    sql="START TRANSACTION READ ONLY; SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA='oro_live_v2' AND TABLE_NAME IN ("+values+") ORDER BY TABLE_NAME; SELECT CONCAT('COLUMN:',TABLE_NAME,':',COLUMN_NAME),COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='oro_live_v2' AND ((TABLE_NAME='registration_intake_revisions' AND COLUMN_NAME='id') OR (TABLE_NAME='registration_intake_operations' AND COLUMN_NAME='response_schema_json')) ORDER BY TABLE_NAME,COLUMN_NAME; SELECT 'LIVE_APPLICATION_CONNECTIONS',COUNT(*) FROM information_schema.PROCESSLIST WHERE ID<>CONNECTION_ID() AND (DB='oro_live_v2' OR USER='oro_live_svc'); SELECT 'ENABLED_DATABASE_EVENTS',COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA='oro_live_v2' AND STATUS='ENABLED'; ROLLBACK;"
    raw=command(['/usr/bin/mariadb','--no-defaults','--protocol=socket','--host=localhost','--user=root',
                 '--skip-password','--batch','--skip-column-names','--connect-timeout=3','--execute='+sql])
    tables={};columns={};counts={}
    for line in raw.decode().splitlines():
        key,value=line.split('\t',1)
        if key.startswith('COLUMN:'):columns[key[7:]]=value
        elif key in ('LIVE_APPLICATION_CONNECTIONS','ENABLED_DATABASE_EVENTS'):counts[key]=int(value)
        else:require(key in names,'WHITELISTED_SCHEMA_METADATA_REQUIRED');tables[key]=value
    base=names[:7]
    missing=[v for v in base if v not in tables]
    return dict(status='READ_ONLY_SCHEMA_AND_WRITER_METADATA',tables=tables,columns=columns,
                missing_registration_base_tables=missing,all_existing_selected_tables_innodb=all(v=='InnoDB'for v in tables.values()),
                photo_parent_bigint_unsigned=columns.get('registration_intake_revisions:id')=='bigint(20) unsigned',
                application_connections=counts.get('LIVE_APPLICATION_CONNECTIONS'),enabled_database_events=counts.get('ENABLED_DATABASE_EVENTS'),
                database_connections=1,database_writes=0,resident_or_transaction_rows_read=0,ddl_executed=False)

def backup_metadata():
    candidates={
        'accepted_recovery_library':Path('/root/oroconnect-backups/official-upgrade-20261208-r5/worker.py'),
        'prior_final_backup':Path('/root/oroconnect-backups/official-final-backup-20261209-r1/BACKUP-RESULT.json'),
        'prior_restore':Path('/root/oroconnect-backups/official-upgrade-20261208-r5/RESTORE-RESULT.json')}
    result={}
    for label,p in candidates.items():
        try:
            s=p.lstat();ok=p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and not s.st_mode&0o022
            result[label]=dict(present=True,custody_ok=ok,age_seconds=max(0,int(time.time()-s.st_mtime)))
            if label=='accepted_recovery_library'and ok:
                result[label]['matches_preserved_library']=sha(trusted(p))=='e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36'
        except FileNotFoundError:result[label]=dict(present=False)
    result.update(current_backup_created=False,current_restore_verified=False,write_window_closed=False,
                  requires_current_encrypted_consistent_snapshot=True,old_worker_not_executed=True)
    return result

def main():
    require(os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED')
    require(CONTROL.resolve()==CONTROL and stat.S_IMODE(CONTROL.stat().st_mode)==0o700
            and CONTROL.stat().st_uid==0,'PRIVATE_CONTROL_CUSTODY_REQUIRED')
    receipt=CONTROL/'STAGE-RESULT.json'
    require(not receipt.exists()and not os.path.lexists(DEST),'PRESERVE_PREVIOUS_STAGE_NO_RETRY')
    before=services()
    for name,pin in VHOSTS.items():require(sha(trusted(Path('/etc/apache2/sites-available')/name,limit=131072))==pin,'R11_ROUTE_CHANGED_STOP')
    raw=trusted(CONTROL/'PRODUCTION-PAYLOAD.tar',mode=0o400)
    require(sha(raw)==PAYLOAD_PIN,'EXACT_REVIEWED_PAYLOAD_REQUIRED')
    inventory=json.loads(trusted(CONTROL/'PAYLOAD-INVENTORY.json',mode=0o400,limit=1048576))
    require(inventory['files']==670 and len(inventory['inventory'])==670,'REVIEWED_670_FILES_REQUIRED')
    bodies=validate_payload(raw,inventory['inventory'])
    require(shutil.disk_usage('/opt').free>1024**3,'STAGING_DISK_RESERVE_REQUIRED')
    parent=DEST.parent;s=parent.lstat()
    require(parent.resolve()==parent and s.st_uid==0 and not s.st_mode&0o022,'ROOT_RELEASE_PARENT_REQUIRED')
    attempt=CONTROL/'STAGE-ATTEMPT.json'
    with attempt.open('x',encoding='utf-8')as f:
        os.chmod(attempt,0o600);json.dump(dict(operation='INACTIVE_SOURCE_ONLY_NO_LIVE_CHANGE',destination=str(DEST),automatic_retry=False),f)
    DEST.mkdir(mode=0o750);os.chown(DEST,0,33)
    for name,body in sorted(bodies.items()):
        target=DEST/name
        for folder in reversed(target.parent.parents):
            if folder==DEST or folder.is_relative_to(DEST):
                if not folder.exists():folder.mkdir(mode=0o750);os.chown(folder,0,33)
        if not target.parent.exists():target.parent.mkdir(mode=0o750);os.chown(target.parent,0,33)
        with target.open('xb')as f:f.write(body)
        os.chown(target,0,33);os.chmod(target,0o640)
        require(sha(trusted(target))==sha(body),'STAGED_BYTES_CHANGED')
    metadata=schema();backup=backup_metadata()
    require(before==services(),'CORE_SERVICE_GENERATION_CHANGED')
    for name,pin in VHOSTS.items():require(sha(trusted(Path('/etc/apache2/sites-available')/name,limit=131072))==pin,'LIVE_ROUTES_CHANGED')
    result=dict(status='V17_BACKEND_ADMIN_STAGED_INACTIVE_PREFLIGHT_COMPLETE',staged_directory=str(DEST),files=670,
        payload_sha256=PAYLOAD_PIN,backend_review_manifest_sha256='53016819bf931e9121064967537f1b045f9a3a73b198e50642ec7ebe1e316e6c',
        compatible_android_code=17,apk_sha256='78c8db8b6d8abac2c86a6c521a513a3b6eb60535a8fde59f2e0571e374be68e0',
        schema=metadata,backup_readiness=backup,core_service_generations_unchanged=True,r11_routes_unchanged=True,
        configuration_read=False,configuration_changed=False,services_restarted=False,public_registration_enabled=False,
        sms_sent=0,official_download_changed=False,live_production_changed=False,
        remaining=['controller_approved_registration_artifacts','current_encrypted_backup_and_isolated_restore',
                   'native_closed_application_acceptance','physical_v17_registration_acceptance','reviewed_migration_and_cutover'])
    with receipt.open('x',encoding='utf-8')as f:os.chmod(receipt,0o600);json.dump(result,f,indent=2);f.write('\n')
    print(json.dumps(result))

if __name__=='__main__':
    try:main()
    except Exception as e:
        code=str(e)if re.fullmatch('[A-Z0-9_]{1,100}',str(e))else type(e).__name__
        print(json.dumps(dict(status='V17_INACTIVE_STAGE_STOP_PRESERVE',code=code,automatic_retry=False,live_route_writes_by_operator=0)))
        raise SystemExit(1)
