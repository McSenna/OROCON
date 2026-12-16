"""One current encrypted backup/isolated restore, returning to unchanged R11."""
from pathlib import Path
import hashlib,json,os,re,stat,subprocess,sys,time

ROOT=Path('/root/oroconnect-backups/v17-current-recovery-20261211-r2')
STAGE=Path('/root/oroconnect-backups/registration-v17-stage-20261211-r1')
GATE=Path('/var/lib/oroconnect-v17-backup-window-20261211-r2')
SERVICES={'apache2.service':'dcb2131d36594b369ea3dcca321d05c8','mariadb.service':'fc51c290c88f414f83d0c2473b117f3a'}
VHOSTS={'oroconnect.conf':'324d89fb1ec37194abaf9839332d1ef0d3de5d028874a518652a22ec84723663','oroconnect-ssl.conf':'d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32'}
LIBRARY_PIN='e91d0ade4df16ff632c5556fe7b8f272316854f40d75f2b8760c55249399ac36'
sha=lambda b:hashlib.sha256(b).hexdigest()
def require(v,code):
    if not v:raise RuntimeError(code)
def trusted(p,private=False,limit=1048576):
    s=p.lstat();require(p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and not s.st_mode&0o022 and s.st_size<=limit and(not private or stat.S_IMODE(s.st_mode)==0o600),'ROOT_CURRENT_RECOVERY_CUSTODY_REQUIRED')
    return p.read_bytes()
def record(name,v):
    p=ROOT/name
    with p.open('x',encoding='utf-8')as f:os.chmod(p,0o600);json.dump(v,f,indent=2);f.write('\n');f.flush();os.fsync(f.fileno())
def command(args,timeout=10):
    p=subprocess.run(args,stdin=subprocess.DEVNULL,capture_output=True,timeout=timeout)
    require(p.returncode==0 and len(p.stdout)<=1048576,'BOUNDED_RECOVERY_COMMAND_REQUIRED')
    return p.stdout
def services():
    for name,pin in SERVICES.items():
        v=dict(s.split('=',1)for s in command(['/usr/bin/systemctl','show',name,'--property=InvocationID,ActiveState','--no-pager']).decode().splitlines()if '='in s)
        require(v.get('ActiveState')=='active'and v.get('InvocationID')==pin,'CURRENT_SERVICE_GENERATION_CHANGED')
def maintenance_text(raw):
    text=raw.decode();require(text.count('</VirtualHost>')==1 and 'OROCONNECT_V17_BACKUP_WINDOW'not in text,'EXACT_SINGLE_ORIGINAL_VHOST_REQUIRED')
    parts=re.split(r'(^[ \t]*<VirtualHost[^\r\n]*>\r?\n)',text,flags=re.M)
    require(len(parts)==3,'EXACT_VHOST_OPENING_REQUIRED')
    block='\n# BEGIN OROCONNECT_V17_BACKUP_WINDOW\nRewriteEngine On\nRewriteCond '+str(GATE/'active')+' -f\nRewriteRule ^ - [R=503,L]\n# END OROCONNECT_V17_BACKUP_WINDOW\n'
    return (''.join(parts[:2])+block+parts[2]).encode()
def replace_vhost(name,body,expected):
    require(name in VHOSTS,'FIXED_VHOST_REQUIRED');p=Path('/etc/apache2/sites-available')/name
    old=trusted(p);require(sha(old)==expected,'KNOWN_VHOST_GENERATION_REQUIRED');s=p.stat()
    t=p.with_name(name+'.oroconnect-v17-backup.tmp')
    with t.open('xb')as f:f.write(body);f.flush();os.fsync(f.fileno())
    os.chown(t,s.st_uid,s.st_gid);os.chmod(t,stat.S_IMODE(s.st_mode))
    require(sha(trusted(p))==expected,'VHOST_CHANGED_BEFORE_REPLACE');os.replace(t,p)
def https(code):
    for route in ('/','/api/index.php/release/capabilities'):
        raw=command(['/usr/bin/curl','--silent','--show-error','--noproxy','*','--resolve','oroconnect.tech:443:127.0.0.1',
            '--connect-timeout','3','--max-time','8','--max-filesize','65536','--write-out','\nHTTP_CODE=%{http_code}',
            'https://oroconnect.tech'+route])
        actual=raw.rsplit(b'\nHTTP_CODE=',1)[-1].decode('ascii','replace')
        label='ROOT'if route=='/'else'CAPABILITIES'
        require(actual==str(code),'MAINTENANCE_'+label+'_HTTP_'+str(code)+'_REQUIRED_GOT_'+(actual if re.fullmatch('[0-9]{3}',actual)else'UNKNOWN'))
def writer_check(ns):
    sql="SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID<>CONNECTION_ID() AND (DB='oro_live_v2' OR USER='oro_live_svc'); SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA='oro_live_v2' AND STATUS='ENABLED';"
    values=command(ns['client']()+['--execute='+sql]).decode().splitlines()
    require(values==['0','0'],'APPLICATION_WRITERS_OR_EVENTS_PRESENT')
    for folder in ('/etc/cron.d','/etc/cron.hourly','/etc/cron.daily','/etc/cron.weekly','/etc/cron.monthly','/var/spool/cron/crontabs'):
        root=Path(folder)
        if not root.is_dir():continue
        for p in root.iterdir():
            if p.is_file()and not p.is_symlink():
                require(p.stat().st_size<=262144,'BOUNDED_CRON_REVIEW_REQUIRED')
                require(b'oroconnect'not in p.read_bytes().lower(),'APPLICATION_CRON_REQUIRES_WINDOW_REVIEW')
    for name in ('/etc/crontab','/etc/anacrontab'):
        p=Path(name)
        if p.is_file():require(b'oroconnect'not in p.read_bytes().lower(),'SYSTEM_CRON_REQUIRES_WINDOW_REVIEW')
    require(b'oroconnect'not in command(['/usr/bin/systemctl','list-timers','--all','--no-legend','--no-pager']).lower(),'APPLICATION_TIMER_REQUIRES_WINDOW_REVIEW')
    for p in Path('/proc').iterdir():
        if not p.name.isdecimal()or int(p.name)==os.getpid():continue
        try:
            args=(p/'cmdline').read_bytes().split(b'\0');exe=Path(os.fsdecode(args[0])).name if args and args[0]else''
            if exe.startswith(('php','node','python'))and any(b'oroconnect'in a.lower()for a in args):
                require(not any(a.startswith(b'/opt/oroconnect-official-release-')or a.startswith(b'/var/www/oroconnect/')for a in args),'INDEPENDENT_BACKEND_PROCESS_REQUIRES_REVIEW')
        except (FileNotFoundError,ProcessLookupError,PermissionError):continue
def library():
    raw=trusted(ROOT/'recovery-library-r5.py');require(sha(raw)==LIBRARY_PIN,'ACCEPTED_RECOVERY_LIBRARY_REQUIRED')
    ns={'__name__':'accepted_r5_baseline_metadata','__file__':str(ROOT/'worker.py')}
    exec(compile(raw,'ACCEPTED_R5_METADATA_ONLY','exec'),ns);return ns
def storage_backup_role(key,path,roots,live_datadir):
    # The live MariaDB datadir is protected by the logical transaction dump,
    # never by copying an active physical datadir into the file archive.
    if key=='private_datadir':
        require(path==live_datadir,'PRIVATE_DATADIR_DATABASE_BINDING_REQUIRED')
        return 'LOGICAL_DATABASE_SNAPSHOT'
    require(any(path==root or path.is_relative_to(root)for root in roots),'PRIVATE_STORAGE_BACKUP_SCOPE_REVIEW_REQUIRED')
    return 'ENCRYPTED_FILE_ARCHIVE'
def baseline(ns):
    services()
    for name,pin in VHOSTS.items():require(sha(trusted(Path('/etc/apache2/sites-available')/name))==pin,'EXACT_R11_ROUTING_REQUIRED')
    stage=json.loads(trusted(STAGE/'STAGE-RESULT.json',True))
    require(stage['status']=='V17_BACKEND_ADMIN_STAGED_INACTIVE_PREFLIGHT_COMPLETE'and stage['files']==670 and stage['payload_sha256']=='d0daa810b94415495da35fbc6a86574213a8aab38c9c3124b6feaa494c4154db','SUCCESSFUL_CURRENT_STAGE_REQUIRED')
    require(ns['memory']()[0]>=4*ns['GIB'],'FOUR_GIB_AVAILABLE_REQUIRED')
    require(os.statvfs(ROOT).f_bavail*os.statvfs(ROOT).f_frsize>=12*ns['GIB'],'TWELVE_GIB_DISK_RESERVE_REQUIRED')
    rows=command(ns['client']()+["--execute=SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA='oro_live_v2' ORDER BY TABLE_NAME;"]).decode().splitlines()
    table_names=[]
    for row in rows:
        name,engine=row.split('\t');require(re.fullmatch('[a-z][a-z0-9_]{0,63}',name)and engine=='InnoDB','CURRENT_CANONICAL_INNODB_TABLES_REQUIRED');table_names.append(name)
    require(len(table_names)==len(set(table_names))and {'users','residents','registration_intakes','registration_intake_revisions','registration_intake_evidence','registration_intake_operations'}.issubset(table_names),'REGISTRATION_BASE_TABLES_REQUIRED')
    ns['TABLES']=tuple(table_names);fingerprint=ns['schema']()
    accounts=[]
    for row in command(ns['client']()+['--execute=SELECT User,Host FROM mysql.user ORDER BY User,Host;']).decode().splitlines():
        user,host=row.split('\t');require(re.fullmatch('[A-Za-z0-9_.-]{0,80}',user)and re.fullmatch('[A-Za-z0-9_.:%-]{1,255}',host),'CANONICAL_DATABASE_ACCOUNT_REQUIRED')
        accounts.append([user,host])
    require(0<len(accounts)<=128,'BOUNDED_DATABASE_ACCOUNTS_REQUIRED')
    raw=trusted(Path('/etc/apache2/sites-available/oroconnect-ssl.conf'))
    refs=re.findall(rb'^\s*SetEnv\s+OROCONNECT_UNIFIED_CONFIG\s+"?([^"\s]+)"?\s*$',raw,re.M)
    pins=re.findall(rb'^\s*SetEnv\s+OROCONNECT_UNIFIED_CONFIG_SHA256\s+"?([a-f0-9]{64})"?\s*$',raw,re.M)
    require(len(refs)==len(pins)==1,'ACTIVE_CONFIG_BINDING_REQUIRED');p=Path(refs[0].decode());s=p.lstat()
    require(p.is_relative_to('/etc/oroconnect')and p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_nlink==1
            and(s.st_uid,s.st_gid,stat.S_IMODE(s.st_mode))in((0,0,0o400),(33,33,0o400))and s.st_size<=131072,'OBSERVED_PRIVATE_CONFIG_CUSTODY_REQUIRED')
    body=p.read_bytes();require(sha(body)==pins[0].decode(),'ACTIVE_CONFIG_PIN_REQUIRED');c=json.loads(body)
    require(c.get('release_scope')=='core-services-kyc-disabled'and c.get('public_registration_authorized')is False
            and c.get('real_id_processing_authorized')is False,'PRESERVED_CORE_SCOPE_REQUIRED')
    archives=list(ns['ARCHIVE_PATHS'])+['var/lib/oroconnect','var/lib/php/sessions','opt/oroconnect-official-release-20261209-r11',
        'opt/oroconnect-official-release-20261211-v17-r1',str(ROOT/'configuration-before').lstrip('/')]
    roots=[Path('/')/v for v in archives]
    live_datadir=Path(command(ns['client']()+['--execute=SELECT @@datadir;']).decode().strip())
    require(live_datadir==Path('/var/lib/mysql')and live_datadir.resolve()==live_datadir and live_datadir.is_dir()
            and not live_datadir.is_symlink(),'EXACT_LIVE_DATABASE_DIRECTORY_REQUIRED')
    storage_roles={}
    for key in ('private_root','uploads_root','identity_key_file','private_datadir'):
        value=c.get(key)
        if isinstance(value,str)and value.startswith('/'):
            q=Path(value)
            if key=='private_datadir':require(q==live_datadir and q.resolve()==q and not q.is_symlink(),'PRIVATE_DATADIR_DATABASE_BINDING_REQUIRED')
            storage_roles[key]=storage_backup_role(key,q,roots,live_datadir)
    for name in ns['TOOLS']:require(Path(name).is_file()and os.access(name,os.X_OK),'RECOVERY_EXECUTABLE_REQUIRED')
    result=dict(schema_sha256=fingerprint,tables=table_names,services=SERVICES,archive_paths=archives,database_accounts=accounts,
        private_bindings=[dict(path=str(p),uid=s.st_uid,gid=s.st_gid,mode=stat.S_IMODE(s.st_mode),sha256=sha(body))],
        storage_backup_roles=storage_roles,raw_live_database_files_archived=False,
        registration_enabled=False,sms_enabled=False)
    ns['ROOT']=ROOT;ns['ARCHIVE_PATHS']=tuple(archives);ns['archive_scope']()
    writer_check(ns)
    return result
def unit_closed(mode):
    name='oroconnect-official-recovery-'+mode+'-v17-20261211-r2.service'
    p=subprocess.run(['/usr/bin/systemctl','show',name,'--property=LoadState,ActiveState','--no-pager'],capture_output=True,text=True,timeout=6)
    v=dict(x.split('=',1)for x in p.stdout.splitlines()if '='in x)
    return p.returncode in(0,1,4)and(v.get('LoadState')=='not-found'or v.get('ActiveState')in('inactive','failed'))
def reopen():
    require(unit_closed('backup')and unit_closed('restore'),'RECOVERY_UNITS_NOT_CLOSED_PRESERVE_MAINTENANCE')
    for name,pin in VHOSTS.items():
        original=trusted(ROOT/'configuration-before'/name,True);require(sha(original)==pin,'ORIGINAL_R11_BYTES_REQUIRED')
        p=Path('/etc/apache2/sites-available')/name;current=sha(trusted(p));maintenance=sha(maintenance_text(original))
        require(current in(pin,maintenance),'UNKNOWN_VHOST_PRESERVE_FOR_OPERATOR')
        if current!=pin:replace_vhost(name,original,current)
    command(['/usr/sbin/apache2ctl','configtest'],15);command(['/usr/bin/systemctl','reload','apache2.service'],30);services()
    for name,pin in VHOSTS.items():require(sha(trusted(Path('/etc/apache2/sites-available')/name))==pin,'R11_REOPEN_VERIFICATION_REQUIRED')
def workers():
    main=int(command(['/usr/bin/systemctl','show','apache2.service','--property=MainPID','--value']).strip());out={}
    for p in Path('/proc').iterdir():
        if not p.name.isdecimal():continue
        try:
            v=(p/'stat').read_text().rsplit(') ',1)[1].split()
            if int(v[1])==main:out[p.name]=v[19]
        except (FileNotFoundError,ProcessLookupError):continue
    return out
def run():
    require(sys.argv[1:]==['--current-backup-and-restore'],'EXACT_CURRENT_RECOVERY_ACTION_REQUIRED')
    require(not (ROOT/'RUN-ATTEMPT.json').exists()and not os.path.lexists(GATE),'PRESERVE_CURRENT_RECOVERY_NO_RETRY')
    ns=library();before=baseline(ns);record('BASELINE.json',before)
    for name,pin in VHOSTS.items():
        raw=trusted(Path('/etc/apache2/sites-available')/name);require(sha(raw)==pin,'R11_SOURCE_CHANGED')
        p=ROOT/'configuration-before'/name
        with p.open('xb')as f:f.write(raw)
        os.chmod(p,0o600)
    record('RUN-ATTEMPT.json',dict(operation='CURRENT_ENCRYPTED_BACKUP_AND_RAM_ONLY_RESTORE',automatic_retry=False,
        temporary_public_maintenance=True,deploy=False,ddl=False,registration_activation=False))
    touched=False;complete=False;backup_verified=False;restore_verified=False;reopened=False;error=None
    try:
        old=workers();GATE.mkdir(mode=0o755)
        # mkdir's mode is masked by the required private umask. Only this
        # nonsecret root-owned flag directory is made traversable to Apache.
        os.chmod(GATE,0o755);s=GATE.lstat()
        require(GATE.resolve()==GATE and stat.S_ISDIR(s.st_mode)and s.st_uid==0 and s.st_gid==0
                and stat.S_IMODE(s.st_mode)==0o755,'NONSECRET_MAINTENANCE_GATE_CUSTODY_REQUIRED')
        with (GATE/'active').open('xb')as f:f.write(b'closed\n')
        os.chmod(GATE/'active',0o444)
        command(['/usr/sbin/runuser','-u','www-data','--','/usr/bin/test','-f',str(GATE/'active')])
        command(['/usr/sbin/runuser','-u','www-data','--','/usr/bin/test','-r',str(GATE/'active')])
        record('APACHE-GATE-READABILITY.json',dict(status='PASS',actual_apache_user='www-data',
            nonsecret_flag_stat_and_read=True,gate_mode='0755',flag_mode='0444',private_backup_modes_unchanged=True))
        changed={}
        for name,pin in VHOSTS.items():
            body=maintenance_text(trusted(ROOT/'configuration-before'/name,True));replace_vhost(name,body,pin)
            touched=True;changed[name]=sha(body)
        command(['/usr/sbin/apache2ctl','configtest'],15);command(['/usr/bin/systemctl','reload','apache2.service'],30)
        due=time.monotonic()+120
        while any(workers().get(pid)==value for pid,value in old.items()):
            require(time.monotonic()<due,'OLD_APACHE_WRITER_DRAIN_TIMEOUT');time.sleep(.5)
        https(503);writer_check(ns);services()
        record('WRITE-WINDOW.json',dict(status='CLOSED_AND_DRAINED_NO_EXTERNAL_WRITES',database='oro_live_v2',
            maintenance_vhost_hashes=changed,ordinary_staff_writes_prohibited=True,ddl_executed=False))
        for mode in ('backup','restore'):
            print('CURRENT_'+mode.upper()+'_STARTING_HIDDEN_PASSPHRASE_PROMPT_NO_LIVE_RESTORE',flush=True)
            with open('/dev/tty','r+b',buffering=0)as tty:
                p=subprocess.run(['/usr/bin/python3','-I','-S','-B',str(ROOT/'worker.py'),'--launch-'+mode],stdin=tty,stdout=tty,stderr=tty,timeout=1130)
            require(p.returncode==0,'CURRENT_'+mode.upper()+'_STOP_PRESERVE')
            result=json.loads(trusted(ROOT/(mode.upper()+'-RESULT.json'),True));closure=json.loads(trusted(ROOT/(mode.upper()+'-CLOSURE.json'),True))
            require(result['status']==closure['status']=='PASS'and closure['unit_closed']and closure['private_restore_runtime_empty_after_unit'],'RECOVERY_RESULT_AND_CLOSURE_REQUIRED')
            if mode=='backup':backup_verified=True
            else:restore_verified=True
        complete=True
    except Exception as e:error=str(e)if re.fullmatch('[A-Z0-9_]{1,120}',str(e))else type(e).__name__
    finally:
        if touched:
            try:reopen();reopened=True
            except Exception as e:error=error or(str(e)if re.fullmatch('[A-Z0-9_]{1,120}',str(e))else type(e).__name__)
    result=dict(status='CURRENT_V17_BACKUP_RESTORE_PASS_R11_REOPENED'if complete and reopened else'CURRENT_RECOVERY_STOP_PRESERVE',
        safe_code=error,current_encrypted_backup_verified=backup_verified,current_isolated_restore_verified=restore_verified,
        r11_original_routes_restored=reopened,core_service_generations_preserved=reopened,
        temporary_maintenance_used=touched,production_database_restore=False,ddl_executed=False,
        application_release_changed=False,registration_enabled=False,sms_sent=0,credentials_printed=False,automatic_retry=False,
        recovery_root=str(ROOT),manual_reopen_required=touched and not reopened)
    record('RUN-RESULT.json',result);print(json.dumps(result),flush=True)
    require(complete and reopened,'PRESERVE_CURRENT_RECOVERY_RESULT')

if __name__=='__main__':
    try:
        require(os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED')
        if sys.argv[1:]==['--reopen-only']:reopen();print('EXACT_ORIGINAL_R11_REOPENED_NO_DATABASE_RESTORE')
        else:run()
    except Exception as e:
        print(json.dumps(dict(status='CURRENT_RECOVERY_STOP_PRESERVE',code=str(e)if re.fullmatch('[A-Z0-9_]{1,120}',str(e))else type(e).__name__,automatic_retry=False)),flush=True)
        raise SystemExit(1)
