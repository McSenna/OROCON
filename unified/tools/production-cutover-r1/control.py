"""One reviewed official cutover, with separate evidence-gated operator phases."""
from pathlib import Path
import hashlib,json,os,re,stat,subprocess,sys,time
ROOT=Path('/root/oroconnect-backups/official-cutover-20261209-r1')
def bootstrap(pin):
    # Verify the owner-approved manifest and every executable before loading
    # a sibling module. -I must never be worked around with sys.path injection.
    if sys.platform!='linux' or os.geteuid()!=0 or os.uname().nodename.split('.')[0]!='srv2145834':raise RuntimeError('AUTHORIZED_ADMINISTRATOR_HOST_REQUIRED')
    s=ROOT.lstat()
    if ROOT.resolve()!=ROOT or not stat.S_ISDIR(s.st_mode)or s.st_uid!=0 or stat.S_IMODE(s.st_mode)!=0o700:raise RuntimeError('PRIVATE_CUTOVER_ROOT_REQUIRED')
    manifest=ROOT/'REVIEW-SHA256SUMS.txt';s=manifest.lstat();raw=manifest.read_bytes()
    if manifest.resolve()!=manifest or s.st_uid!=0 or s.st_nlink!=1 or not stat.S_ISREG(s.st_mode)or stat.S_IMODE(s.st_mode)!=0o400 or not re.fullmatch('[a-f0-9]{64}',pin)or hashlib.sha256(raw).hexdigest()!=pin:raise RuntimeError('EXACT_OWNER_REVIEW_APPROVAL_REQUIRED')
    for line in raw.decode().splitlines():
        expected,name=line.split('  ',1)
        if not re.fullmatch('[A-Za-z0-9_.-]+',name):raise RuntimeError('REVIEW_MEMBER_NAME_REQUIRED')
        p=ROOT/name;s=p.lstat()
        if p.resolve()!=p or not stat.S_ISREG(s.st_mode)or s.st_uid!=0 or s.st_nlink!=1 or stat.S_IMODE(s.st_mode)!=0o400 or s.st_size>4194304 or hashlib.sha256(p.read_bytes()).hexdigest()!=expected:raise RuntimeError('REVIEW_MEMBER_CHANGED_STOP')
def library():
    # Built-in isolated execution only; no sibling-path imports under -I.
    p=ROOT/'release_ops.py';s=p.lstat();raw=p.read_bytes()
    if p.resolve()!=p or s.st_uid!=0 or s.st_nlink!=1 or not stat.S_ISREG(s.st_mode)or stat.S_IMODE(s.st_mode)!=0o400:raise RuntimeError('IMMUTABLE_RELEASE_LIBRARY_REQUIRED')
    ns={'__name__':'reviewed_release_operations','__file__':str(p)};exec(compile(raw,str(p),'exec'),ns);return ns
def verify_review(o,pin):
    raw=o['trusted'](ROOT/'REVIEW-SHA256SUMS.txt',262144,mode=0o400)
    o['require'](re.fullmatch('[a-f0-9]{64}',pin)is not None and o['digest'](raw)==pin,'EXACT_OWNER_REVIEW_APPROVAL_REQUIRED')
    for line in raw.decode().splitlines():
        digest,name=line.split('  ',1)
        o['require'](re.fullmatch('[A-Za-z0-9_.-]+',name)is not None,'REVIEW_MEMBER_NAME_REQUIRED')
        o['trusted'](ROOT/name,4194304,digest,0o400)
def passed_receipts(o):
    base=Path('/root/oroconnect-backups/official-upgrade-20261208-r5')
    for name in ('BACKUP-RESULT.json','BACKUP-CLOSURE.json','RESTORE-RESULT.json','RESTORE-CLOSURE.json'):
        v=json.loads(o['trusted'](base/name,1048576,mode=0o600));o['require'](v.get('status')=='PASS','PASSED_R5_RECOVERY_REQUIRED')
    v=json.loads(o['trusted'](Path('/root/oroconnect-backups/official-migration-rehearsal-20261208-r3/RESTORE-RESULT.json'),1048576,mode=0o600))
    m=v.get('details',{}).get('migration_rehearsal',{})
    o['require'](v.get('status')=='PASS'and m.get('status')=='PASS'and m.get('ddl_statements')==34 and m.get('old_rows_equal_by_ephemeral_keyed_seal')is True and m.get('packet_sha256')==o['PACKET_PIN'],'PASSED_EXACT_R3_MIGRATION_REQUIRED')
def no_writers(o):
    # Metadata only, no resident rows. The administrator must also ensure no
    # independent human writer runs during this explicitly exclusive window.
    args=['/usr/bin/mariadb','--no-defaults','--protocol=socket','--host=localhost','--user=root','--skip-password','--batch','--skip-column-names','--connect-timeout=3']
    sql="SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID<>CONNECTION_ID() AND (DB='oro_live_v2' OR USER='oro_live_svc'); SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA='oro_live_v2' AND STATUS='ENABLED';"
    values=o['command'](args+['--execute='+sql]).decode().splitlines();o['require'](values==['0','0'],'APPLICATION_DATABASE_WRITERS_OR_EVENTS_PRESENT')
    found=[]
    for p in Path('/proc').iterdir():
        if not p.name.isdecimal()or int(p.name)==os.getpid():continue
        try:
            cmd=(p/'cmdline').read_bytes().split(b'\0');exe=Path(os.fsdecode(cmd[0])).name if cmd and cmd[0]else''
            if exe.startswith(('php','node','python'))and any(b'oroconnect'in x.lower()for x in cmd):found.append(int(p.name))
        except (FileNotFoundError,ProcessLookupError,PermissionError):pass
    o['require'](not found,'INDEPENDENT_APPLICATION_PROCESS_REQUIRES_REVIEW')
    for folder in ('/etc/cron.d','/etc/cron.hourly','/etc/cron.daily','/etc/cron.weekly','/etc/cron.monthly','/var/spool/cron/crontabs'):
        p=Path(folder)
        if p.is_dir():
            for f in p.iterdir():
                if f.is_file()and not f.is_symlink()and f.stat().st_size<=262144:
                    o['require'](b'oroconnect'not in f.read_bytes().lower(),'APPLICATION_CRON_REQUIRES_WRITE_WINDOW_REVIEW')
    for name in ('/etc/crontab','/etc/anacrontab'):
        p=Path(name)
        if p.is_file():o['require'](b'oroconnect'not in p.read_bytes().lower(),'SYSTEM_CRON_REQUIRES_WRITE_WINDOW_REVIEW')
    timers=o['command'](['/usr/bin/systemctl','list-timers','--all','--no-pager','--no-legend']).lower()
    o['require'](b'oroconnect'not in timers,'APPLICATION_TIMER_REQUIRES_WRITE_WINDOW_REVIEW')
def final_backup(o):
    before=o['admission']();passed_receipts(o)
    for name,pin in o['VHOSTS'].items():o['trusted'](o['vhost_path'](name),131072,pin)
    o['require'](not os.path.lexists(o['GATE'])and not os.path.lexists(o['FINAL']),'FRESH_WRITE_WINDOW_REQUIRED')
    o['record']('WINDOW-ATTEMPT.json',{'operation':'ONE_EXCLUSIVE_FINAL_WRITE_WINDOW_AND_BACKUP','automatic_retry':False})
    for name in o['VHOSTS']:o['exclusive'](ROOT/(name+'.before'),o['trusted'](o['vhost_path'](name)))
    o['GATE'].mkdir(mode=0o755);o['exclusive'](o['GATE']/'active',b'closed\n',0o444)
    main=int(before['apache2.service']['MainPID']);old=o['apache_workers'](main);changed={}
    try:
        for name,pin in o['VHOSTS'].items():
            raw=o['maintenance_text'](o['trusted'](ROOT/(name+'.before')).decode()).encode();o['atomic_vhost'](name,raw,pin);changed[name]=o['digest'](raw)
        o['configtest']()
    except Exception:
        # Before reload only: restore only the exact files this operation wrote.
        for name,pin in changed.items():o['atomic_vhost'](name,o['trusted'](ROOT/(name+'.before')),pin)
        raise
    o['reload_apache']();o['drain'](old,main);o['gate_closed']();no_writers(o)
    o['record']('WRITE-WINDOW.json',{'status':'WRITE_WINDOW_CLOSED_AND_DRAINED','database':'oro_live_v2','gate_root':str(o['GATE']),
        'apache_old_workers_drained':True,'application_database_sessions':0,'enabled_database_events':0,'independent_application_processes':0,
        'maintenance_vhost_hashes':changed,'production_generations':o['generations'](),'other_administrator_writes_forbidden':True})
    o['FINAL'].mkdir(mode=0o700)
    for name in ('gnupg','restore-runtime'):(o['FINAL']/name).mkdir(mode=0o700)
    o['exclusive'](o['FINAL']/'worker.py',o['trusted'](ROOT/'final_backup_worker.py',65536,mode=0o400),0o400)
    p=subprocess.run(['/usr/bin/timeout','--foreground','1150s','/usr/bin/python3','-I','-S','-B',str(o['FINAL']/'worker.py'),'--launch-backup'])
    o['require'](p.returncode==0,'FINAL_BACKUP_FAILED_PRESERVE_CLOSED_WRITE_WINDOW')
    result=json.loads(o['trusted'](o['FINAL']/'BACKUP-RESULT.json',1048576,mode=0o600));closure=json.loads(o['trusted'](o['FINAL']/'BACKUP-CLOSURE.json',1048576,mode=0o600))
    o['require'](result.get('status')=='PASS'and result.get('details',{}).get('private_uploads_included')is True and closure.get('unit_closed')is True,'FINAL_BACKUP_SAVED_RECEIPT_REQUIRED')
    o['gate_closed']();o['record']('WINDOW-RESULT.json',{'status':'FINAL_ENCRYPTED_BACKUP_PASS_WRITES_REMAIN_CLOSED','private_uploads_included':True,'production_migration_executed':False,'release_switched':False})
def migrate(o):
    o['admission']();o['gate_closed']();no_writers(o);o['require'](o['read']('WINDOW-RESULT.json').get('status')=='FINAL_ENCRYPTED_BACKUP_PASS_WRITES_REMAIN_CLOSED','SUCCESSFUL_FINAL_BACKUP_REQUIRED')
    o['record']('MIGRATION-LAUNCH.json',{'operation':'EXACT_34_STATEMENTS_ON_ORO_LIVE_V2','automatic_retry':False})
    unit='oroconnect-official-final-recovery-migration-20261209-r1.service'
    props=['Type=exec','User=root','Group=root','CPUQuota=100%','CPUAffinity=0','MemoryMax=2G','MemorySwapMax=0','MemoryAccounting=yes','TasksMax=96','UMask=0077','RuntimeMaxSec=700','TimeoutStopSec=30','KillMode=control-group','SendSIGKILL=no','LimitCORE=0','NoNewPrivileges=yes','PrivateTmp=yes','PrivateDevices=yes','ProtectSystem=strict','ProtectHome=read-only','ReadWritePaths='+str(ROOT),'ProtectKernelTunables=yes','ProtectKernelModules=yes','ProtectKernelLogs=yes','ProtectControlGroups=yes','RestrictAddressFamilies=AF_UNIX','IPAddressDeny=any','RestrictNamespaces=yes']
    args=['/usr/bin/systemd-run','--quiet','--pipe','--wait','--collect','--expand-environment=no','--unit='+unit]+['--property='+p for p in props]+['/usr/bin/python3','-I','-S','-B',str(ROOT/'migration_worker.py')]
    r=subprocess.run(args,stdin=subprocess.DEVNULL,capture_output=True,timeout=760)
    o['exclusive'](ROOT/'MIGRATION-UNIT-OUTPUT.txt',r.stdout+r.stderr)
    if not os.path.lexists(ROOT/'MIGRATION-RESULT.json'):
        reason='MIGRATION_UNIT_STARTUP_UNCONFIRMED'
        for line in r.stdout.splitlines():
            try:v=json.loads(line)
            except (ValueError,UnicodeError):continue
            if isinstance(v,dict)and re.fullmatch('[A-Z0-9_]{1,150}',v.get('code','')):reason=v['code']
        raise o['Stop'](reason)
    result=o['read']('MIGRATION-RESULT.json');o['require'](r.returncode==0 and result.get('status')=='PASS','MIGRATION_FAILED_PRESERVE_STATE_NO_RETRY')
    state=subprocess.run(['/usr/bin/systemctl','show',unit,'--property=LoadState,ActiveState','--no-pager'],capture_output=True,text=True,timeout=5)
    values=dict(x.split('=',1)for x in state.stdout.splitlines()if '='in x)
    o['require'](state.returncode in (0,1,4)and(values.get('LoadState')=='not-found'or values.get('ActiveState')in ('inactive','failed')),'MIGRATION_UNIT_CLOSURE_UNCONFIRMED')
    o['generations']();o['record']('MIGRATION-CLOSURE.json',{'status':'PASS','unit_closed':True,'production_generations_unchanged':True,'application_release_switched':False})
def install_runtime(o,pin):
    o['require'](o['read']('MIGRATION-CLOSURE.json').get('status')=='PASS','MIGRATION_CLOSURE_REQUIRED');o['gate_closed']()
    o['require'](not os.path.lexists(o['PRIVATE']),'EXISTING_PRIVATE_RUNTIME_PRESERVE')
    now=int(time.time());source_pin=o['digest'](o['trusted'](ROOT/'SOURCE-INVENTORY.json',262144,mode=0o400));evidence=o['trusted'](ROOT/'RELEASE-EVIDENCE.json',131072,mode=0o400)
    accepted=json.loads(evidence)
    o['require'](accepted.get('schema')=='oroconnect.core-release-evidence.v1'and accepted.get('r9_synthetic_core_workflows')=='PASS'and accepted.get('r5_private_recovery')=='PASS'and accepted.get('r3_exact_migration_rehearsal')=='PASS'and accepted.get('security_review')=='OFFLINE_CONTROLS_REVIEWED_NOT_PRODUCTION_CERTIFICATION'and accepted.get('rollback')=='PRE_OPEN_ROUTING_ROLLBACK_TESTED_DATABASE_NOT_RESTORED','ACTUAL_REVIEWED_RELEASE_EVIDENCE_REQUIRED')
    approval={'version':'official-core-20261209-r1','approved_by':'authorized-vps-administrator:root@srv2145834','approval_reference':'OWNER-MANIFEST-'+pin[:16],
        'owner_approved_review_manifest_sha256':pin,'issued_at':now,'expires_at':now+90*86400,'release_scope':'core-services-kyc-disabled',
        'application_id':'com.oroconnect.mobile','api_origin':'https://oroconnect.tech','signer_sha256':'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b',
        'source_manifest_sha256':source_pin,'acceptance_sha256':o['digest'](evidence),
        'accepted':dict.fromkeys(['backup_restore','migration_rehearsal','core_workflows','security_review','rollback_prepared'],True),
        'public_registration_authorized':False,'real_id_processing_authorized':False,'biometric_processing_authorized':False,'automatic_account_activation_authorized':False,'email_delivery_authorized':True}
    binding={'db_host':'127.0.0.1','db_port':3306,'db_name':'oro_live_v2','db_user':'oro_live_svc','private_datadir':'/var/lib/mysql','private_root':str(o['PRIVATE'])}
    compact=lambda value:json.dumps(value,separators=(',',':'),ensure_ascii=False).encode()
    approval['database_binding_sha256']=o['digest'](compact(binding));approval_raw=compact(approval).decode()
    inputs={'environment':o['trusted'](o['ENV'],65536,o['ENV_PIN']).decode(),'mail':o['trusted'](o['MAIL'],65536,o['MAIL_PIN']).decode(),'approval':approval_raw,'source_pin':source_pin,'acceptance_pin':o['digest'](evidence),'now':now}
    code="require $argv[1]; $i=json_decode(stream_get_contents(STDIN),true,24,JSON_THROW_ON_ERROR); echo json_encode(OfficialCoreRuntimeConfiguration::render($i['environment'],$i['mail'],$i['approval'],$i['source_pin'],$i['acceptance_pin'],$i['now']),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);"
    raw=o['command'](['/usr/bin/php8.3','-d','auto_prepend_file=','-d','auto_append_file=','-d','display_errors=0','-d','log_errors=0','-r',code,str(o['SOURCE']/'tools/official-release-config/OfficialCoreRuntimeConfiguration.php')],15,compact(inputs),32768)
    rendered=json.loads(raw);o['require'](set(rendered['private_files'])=={'approval.json','notifications.json','orobot-factory.json','runtime.json'},'EXACT_RENDERED_PRIVATE_FILES_REQUIRED')
    o['directory'](o['PRIVATE'].parent);o['PRIVATE'].mkdir(mode=0o750);os.chown(o['PRIVATE'],0,33)
    for name,value in rendered['private_files'].items():o['exclusive'](o['PRIVATE']/name,value.encode(),0o400,33,33)
    for name in ('ai-lock','pdf-scratch'):(o['PRIVATE']/name).mkdir(mode=0o700);os.chown(o['PRIVATE']/name,33,33)
    o['record']('RUNTIME-ENVIRONMENT.json',rendered['server_environment'])
    target=Path('/opt/oroconnect-release-runtime-20261208-r1');o['require'](not os.path.lexists(target),'EXISTING_MODEL_RUNTIME_PRESERVE');target.mkdir(mode=0o755)
    guard=o['trusted'](o['SOURCE']/'local-ai/release_orobot.py',65536,'744952c1774aa324902006373d9c18b4a26a45191fe9fc246164f4df92ad6dcb',0o444)
    o['exclusive'](target/'release_orobot.py',guard,0o444)
    unit=Path('/etc/systemd/system/oroconnect-orobot.service');o['require'](not os.path.lexists(unit),'EXISTING_OROBOT_UNIT_PRESERVE')
    o['exclusive'](unit,o['trusted'](o['SOURCE']/'local-ai/oroconnect-orobot.service.in',16384),0o644)
    o['command'](['/usr/bin/systemctl','daemon-reload']);o['command'](['/usr/bin/systemctl','start','oroconnect-orobot.service'],30)
    due=time.monotonic()+75;receipt=Path('/run/oroconnect-orobot-runtime/ADMISSION.json')
    while not receipt.exists():
        o['require'](time.monotonic()<due,'HOSTED_OROBOT_ADMISSION_TIMEOUT');time.sleep(.5)
    # Run the actual PHP observer as the Apache UID, not as root. It checks the
    # existing kernel/service evidence and makes no generation/model benchmark.
    probe="require $argv[1]; $a=new HostedOroBotAdmission($argv[2],$argv[3],$argv[4]); $a(); echo 'HOSTED_ADMISSION_PASS';"
    r=o['command'](['/usr/sbin/runuser','-u','www-data','--','/usr/bin/php8.3','-d','auto_prepend_file=','-d','auto_append_file=','-d','display_errors=0','-d','log_errors=0','-r',probe,str(o['SOURCE']/'backend/services/local/HostedOroBotAdmission.php'),'744952c1774aa324902006373d9c18b4a26a45191fe9fc246164f4df92ad6dcb','cb259c364687b24edf81f4d7ed15700ba402c80f17fba9be859a0e4fd2e795fe','1af2c02c89d4cc5357cc4a55f8c60458bbdc8efdc18efbb31e24652ff675d3d5'],10)
    o['require'](r==b'HOSTED_ADMISSION_PASS','HOSTED_PHP_OBSERVER_UNCONFIRMED')
    identity=o['command'](['/usr/bin/systemctl','show','oroconnect-orobot.service','--property=ActiveState,InvocationID,MainPID','--no-pager']).decode()
    unit_identity=dict(x.split('=',1)for x in identity.splitlines()if '='in x)
    o['require'](unit_identity.get('ActiveState')=='active'and re.fullmatch('[a-f0-9]{32}',unit_identity.get('InvocationID',''))is not None,'ACTUAL_OROBOT_UNIT_IDENTITY_REQUIRED')
    o['record']('OROBOT-UNIT.json',unit_identity)
    o['record']('RUNTIME-RESULT.json',{'status':'PRIVATE_RUNTIME_INSTALLED_OROBOT_NATIVE_ADMISSION_PASS','institutional_kyc_authority_created':False,'document_financial_authority_created':False,'genuine_generation_tested':False})
def switch(o,pin):
    o['admission']();o['gate_closed']();o['require'](o['read']('MIGRATION-CLOSURE.json').get('status')=='PASS','MIGRATION_PASS_REQUIRED')
    o['record']('SWITCH-ATTEMPT.json',{'operation':'OFFICIAL_ROOT_AND_API_SWITCH','automatic_retry':False});install_runtime(o,pin)
    environment=o['read']('RUNTIME-ENVIRONMENT.json');window=o['read']('WRITE-WINDOW.json');new={}
    for name,current in window['maintenance_vhost_hashes'].items():
        raw=o['active_text'](o['trusted'](o['vhost_path'](name),pin=current).decode(),environment).encode();new[name]=raw
    # Save exact expected new hashes before mutation so an interrupted switch
    # can be reconciled/rolled back without guessing or restoring the database.
    o['record']('SWITCH-CONFIGURATION.json',{'new_vhost_hashes':{n:o['digest'](v)for n,v in new.items()}})
    for name,raw in new.items():o['atomic_vhost'](name,raw,window['maintenance_vhost_hashes'][name])
    o['configtest']();o['reload_apache']();o['gate_closed']()
    o['exclusive'](o['GATE']/'loopback-tests',b'local-smoke-only\n',0o444)
    body=json.loads(o['https']('/api/index.php/release/capabilities',200));o['require'](body.get('data',{}).get('facial_kyc_available')is False,'KYC_RESTRICTION_NOT_OBSERVED')
    o['https']('/',200);o['https']('/api/index.php/me',401);o['https']('/api/index.php/ocr',503)
    csrf=json.loads(o['https']('/api/index.php/csrf-token',200));o['require'](csrf.get('success')is True and isinstance(csrf.get('data',{}).get('csrf_token'),str),'HTTPS_CSRF_BOOTSTRAP_UNCONFIRMED')
    # No login/password/OTP, resident data or fake provider is supplied here.
    o['record']('SWITCH-RESULT.json',{'status':'OFFICIAL_SOURCE_SWITCHED_EXTERNAL_WRITES_STILL_CLOSED','website_and_core_api_smoke':'PASS','private_orobot_native_admission':'PASS','authenticated_genuine_orobot_generation':'NOT_YET_TESTED','authenticated_core_services':'NOT_YET_TESTED','gmail_live_otp':'NOT_REPEATED','apk_device_acceptance':'PENDING','real_biometric_processing_enabled':False,'document_submissions_policy_restricted':True,'new_vhost_hashes':{n:o['digest'](v)for n,v in new.items()},'database':'oro_live_v2'})
def open_release(o):
    o['admission']();result=o['read']('SWITCH-RESULT.json');o['require'](result.get('status')=='OFFICIAL_SOURCE_SWITCHED_EXTERNAL_WRITES_STILL_CLOSED','RECONCILED_SWITCH_REQUIRED')
    for name,pin in result['new_vhost_hashes'].items():o['trusted'](o['vhost_path'](name),pin=pin)
    current=o['command'](['/usr/bin/systemctl','show','oroconnect-orobot.service','--property=ActiveState,InvocationID,MainPID','--no-pager']).decode()
    identity=dict(x.split('=',1)for x in current.splitlines()if '='in x);o['require'](identity==o['read']('OROBOT-UNIT.json'),'OROBOT_GENERATION_CHANGED_BEFORE_OPEN')
    o['command'](['/usr/bin/systemctl','enable','oroconnect-orobot.service'])
    o['record']('OPEN-ATTEMPT.json',{'operation':'OWNER_REVIEWED_OPEN_CORE_RELEASE_FOR_FOCUSED_LIVE_ACCEPTANCE','automatic_retry':False})
    o['trusted'](o['GATE']/'active',1024,mode=0o444);os.unlink(o['GATE']/'active')
    o['https']('/',200);o['https']('/api/index.php/release/capabilities',200)
    o['record']('OPEN-RESULT.json',{'status':'OFFICIAL_CORE_RELEASE_OPEN_LIVE_AUTHENTICATED_ACCEPTANCE_PENDING','database':'oro_live_v2','biometric_processing':False,'document_policy_restrictions_retained':True,'apk_publication':'PENDING_VERIFIED_COMPLETED_BUILD','authentication_and_security_controls_retained':True})
def rollback(o):
    o['require'](not os.path.lexists(ROOT/'OPEN-ATTEMPT.json'),'POST_OPEN_ROLLBACK_REQUIRES_NEW_RECORD_RECONCILIATION')
    o['trusted'](o['GATE']/'active',1024,mode=0o444)
    o['record']('ROLLBACK-ATTEMPT.json',{'scope':'CODE_AND_VHOST_ONLY_BEFORE_EXTERNAL_WRITES_REOPEN','database_restore':False})
    if os.path.lexists(o['GATE']/'loopback-tests'):os.unlink(o['GATE']/'loopback-tests')
    planned=o['read']('SWITCH-CONFIGURATION.json')['new_vhost_hashes']if os.path.lexists(ROOT/'SWITCH-CONFIGURATION.json')else{}
    window=o['read']('WRITE-WINDOW.json');actual={}
    for name,original in o['VHOSTS'].items():
        pin=o['digest'](o['trusted'](o['vhost_path'](name)));o['require'](pin in (original,window['maintenance_vhost_hashes'][name],planned.get(name)),'UNKNOWN_VHOST_STATE_PRESERVE');actual[name]=pin
    # Restore original routes while retaining the write gate. No older dump is
    # imported; every new table and all current records stay intact.
    for name,pin in actual.items():
        raw=o['maintenance_text'](o['trusted'](ROOT/(name+'.before'),pin=o['VHOSTS'][name]).decode()).encode();o['atomic_vhost'](name,raw,pin)
    o['configtest']();o['reload_apache']();o['gate_closed']()
    if os.path.lexists(ROOT/'OROBOT-UNIT.json'):
        current=o['command'](['/usr/bin/systemctl','show','oroconnect-orobot.service','--property=ActiveState,InvocationID,MainPID','--no-pager']).decode()
        identity=dict(x.split('=',1)for x in current.splitlines()if '='in x)
        o['require'](identity==o['read']('OROBOT-UNIT.json'),'NEW_OROBOT_GENERATION_CHANGED_NO_STOP')
        o['command'](['/usr/bin/systemctl','stop','oroconnect-orobot.service'],30)
    o['record']('ROLLBACK-RESULT.json',{'status':'PREVIOUS_CODE_ROUTING_RESTORED_WRITES_REMAIN_CLOSED','database_restored':False,'additive_schema_preserved':True,'requires_compatibility_review_before_reopening':True})
def main():
    if not(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode):raise RuntimeError('EXACT_ISOLATED_FLAGS_REQUIRED')
    if len(sys.argv)!=4 or sys.argv[2]!='--approved-review-sha256':raise RuntimeError('EXACT_REVIEWED_OPERATOR_MODE_REQUIRED')
    mode,pin=sys.argv[1],sys.argv[3];bootstrap(pin);o=library();verify_review(o,pin)
    o['require'](mode in ('--check','--maintenance-and-backup','--migrate','--switch','--open-after-review','--rollback-before-open'),'FIXED_OPERATOR_MODE_REQUIRED')
    if mode=='--check':o['admission']();passed_receipts(o);print('OFFICIAL_CUTOVER_CHECK_PASS_NO_DATABASE_NO_ATTEMPT');return 0
    {'--maintenance-and-backup':lambda:final_backup(o),'--migrate':lambda:migrate(o),'--switch':lambda:switch(o,pin),'--open-after-review':lambda:open_release(o),'--rollback-before-open':lambda:rollback(o)}[mode]()
    print(json.dumps({'status':'OFFICIAL_CUTOVER_PHASE_COMPLETED','phase':mode,'automatic_retry':False}));return 0
if __name__=='__main__':
    try:raise SystemExit(main())
    except Exception as e:
        code=str(e)if re.fullmatch('[A-Z0-9_]{1,180}',str(e))else type(e).__name__
        print(json.dumps({'status':'CUTOVER_STOP_PRESERVE_STATE_NO_RETRY','code':code,'automatic_retry':False,'do_not_restore_old_database_over_new_records':True}),flush=True);raise SystemExit(1)
