"""ROOT: stage and syntax-check source-only vhost copies in a private namespace.
Never installs a vhost, runs a migration, changes runtime policy or serves traffic.
"""
from pathlib import Path
from datetime import datetime,timezone
import hashlib,json,os,re,stat,subprocess,time

ROOT=Path('/root/oroconnect-backups/v17-core-cutover-preview-20261211-r1')
OLD='/opt/oroconnect-official-release-20261209-r11'
NEW='/opt/oroconnect-official-release-20261211-v17-r1'
UNIT='oroconnect-v17-core-cutover-preview-20261211-r1.service'
PINS={'oroconnect.conf':'324d89fb1ec37194abaf9839332d1ef0d3de5d028874a518652a22ec84723663',
 'oroconnect-ssl.conf':'d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32'}
DISABLED=('public_registration_authorized','real_id_processing_authorized',
          'biometric_processing_authorized','automatic_account_activation_authorized')

def need(v,code):
    if not v:raise RuntimeError(code)

def trusted(p,owners=(0,),mode=None,limit=262144):
    p=Path(p);fd=os.open(p,os.O_RDONLY|os.O_NOFOLLOW)
    try:
        s=os.fstat(fd)
        need(p.resolve()==p and stat.S_ISREG(s.st_mode) and s.st_uid in owners and
             s.st_nlink==1 and not s.st_mode&0o022 and s.st_size<=limit and
             (mode is None or stat.S_IMODE(s.st_mode)==mode),'EXACT_PRIVATE_FILE_CUSTODY_REQUIRED')
        with os.fdopen(fd,'rb',closefd=False) as f:raw=f.read(limit+1)
        need(len(raw)<=limit,'BOUNDED_FILE_REQUIRED');return raw
    finally:os.close(fd)

def digest(p):
    h=hashlib.sha256()
    with Path(p).open('rb')as f:
        for part in iter(lambda:f.read(1048576),b''):h.update(part)
    return h.hexdigest()

def pairs(values):
    out={}
    for k,v in values:
        need(k not in out,'DUPLICATE_JSON_KEY_REFUSED');out[k]=v
    return out

def decoded(raw):return json.loads(raw,object_pairs_hook=pairs)

def store(name,raw):
    p=ROOT/name;fd=os.open(p,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
    with os.fdopen(fd,'wb')as f:f.write(raw);f.flush();os.fsync(f.fileno())
    os.chmod(p,0o600)

def record(name,value):store(name,(json.dumps(value,indent=2)+'\n').encode())

def show(unit):
    p=subprocess.run(['/usr/bin/systemctl','show',unit,'--property=LoadState,ActiveState,InvocationID,MainPID','--no-pager'],
        stdin=subprocess.DEVNULL,capture_output=True,text=True,timeout=5)
    need(p.returncode in (0,1,4)and len(p.stdout)<=16384 and len(p.stderr)<=16384,'BOUNDED_SERVICE_METADATA_REQUIRED')
    return dict(x.split('=',1)for x in p.stdout.splitlines()if '='in x)

def services():
    out={}
    for name in ('apache2.service','mariadb.service'):
        value=show(name);need(value.get('ActiveState')=='active','ACTIVE_CORE_SERVICE_REQUIRED')
        out[name]=value['InvocationID']
    return out

def render(original):
    """The ONLY vhost edit is replacing the pinned R11 source path prefix."""
    need(original.count(OLD)>=4 and NEW not in original,'EXACT_R11_SOURCE_LAYOUT_REQUIRED')
    need(original.count('DocumentRoot '+OLD+'/public')==1,'EXACT_R11_DOCUMENTROOT_REQUIRED')
    need(original.count('Alias /api/index.php '+OLD+'/backend/unified-router.php')==1,'EXACT_R11_API_ALIAS_REQUIRED')
    download='Alias /downloads/ /var/www/oroconnect-downloads/current/'
    need(original.count(download)==1,'PRESERVED_DOWNLOAD_ALIAS_REQUIRED')
    candidate=original.replace(OLD,NEW)
    need(candidate.replace(NEW,OLD)==original and candidate.count(download)==1,
         'SOURCE_ONLY_REVERSIBLE_TRANSFORMATION_REQUIRED')
    return candidate

def main():
    need(os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED')
    need(not os.path.lexists(ROOT)and show(UNIT).get('LoadState')=='not-found','EXCLUSIVE_PREVIEW_REQUIRED')
    before=services()
    recovery=decoded(trusted('/root/oroconnect-backups/v17-current-recovery-20261211-r4/RUN-RESULT.json',mode=0o600))
    need(recovery.get('current_encrypted_backup_verified')is True and recovery.get('current_isolated_restore_verified')is True
         and recovery.get('r11_original_routes_restored')is True,'EXISTING_SUCCESSFUL_RECOVERY_REQUIRED')
    component=decoded(trusted('/root/oroconnect-backups/v17-closed-apache-20261211-r2/RESULT.json',mode=0o600))
    need(component.get('status')=='V17_NATIVE_CLOSED_APACHE_PASS'and component.get('unit_closed')is True
         and component.get('component',{}).get('cleanup_complete')is True,'ACTUAL_CORE_APACHE_PASS_REQUIRED')
    invraw=trusted('/root/oroconnect-backups/registration-v17-stage-20261211-r1/PAYLOAD-INVENTORY.json',mode=0o400)
    need(hashlib.sha256(invraw).hexdigest()=='6398233a32a13c826c5e221f132a824bf3bfd81dfc79412af39f6b2cb85e5007','EXACT_STAGED_INVENTORY_REQUIRED')
    rows=decoded(invraw)['inventory'];need(len(rows)==670,'EXACT_670_FILE_CANDIDATE_REQUIRED')
    expected=set()
    for row in rows:
        rel=row['path'];p=Path(NEW)/rel
        need(not Path(rel).is_absolute()and '..'not in Path(rel).parts and '\\'not in rel and ':'not in rel,'CANONICAL_SOURCE_MEMBER_REQUIRED')
        s=p.lstat()
        need(p.resolve()==p and stat.S_ISREG(s.st_mode)and(s.st_uid,s.st_gid,stat.S_IMODE(s.st_mode),s.st_nlink)==(0,33,0o640,1)
             and digest(p)==row['sha256'],'EXACT_STAGED_FILE_REQUIRED')
        need(rel not in expected,'UNIQUE_SOURCE_INVENTORY_REQUIRED');expected.add(rel)
    actual=set()
    for p in Path(NEW).rglob('*'):
        s=p.lstat()
        if stat.S_ISDIR(s.st_mode):
            need(p.resolve()==p and(s.st_uid,s.st_gid,stat.S_IMODE(s.st_mode))==(0,33,0o750),'PRESERVED_STAGED_DIRECTORY_CUSTODY_REQUIRED')
        else:
            need(stat.S_ISREG(s.st_mode),'NO_SPECIAL_SOURCE_MEMBER');actual.add(p.relative_to(NEW).as_posix())
    need(actual==expected,'EXACT_STAGED_FILE_SET_REQUIRED')
    originals={};candidates={}
    for name,pin in PINS.items():
        p=Path('/etc/apache2/sites-available')/name
        need((Path('/etc/apache2/sites-enabled')/name).resolve()==p,'EXACT_ENABLED_SITE_REQUIRED')
        original=trusted(p,mode=0o644);need(hashlib.sha256(original).hexdigest()==pin,'EXACT_CURRENT_R11_ROUTES_REQUIRED')
        originals[name]=original;candidates[name]=render(original.decode()).encode()
    # Read only JSON metadata from the already admitted runtime. Never copy or
    # print credentials, the configuration body, approval identity or OTP values.
    ssl=originals['oroconnect-ssl.conf'].decode();values={}
    for key in ('OROCONNECT_UNIFIED_CONFIG','OROCONNECT_UNIFIED_CONFIG_SHA256'):
        found=re.findall(r'^\s*SetEnv\s+'+key+r'\s+"?([^"\s]+)"?\s*$',ssl,re.M)
        need(len(found)==1,'EXACT_ACTIVE_CONFIGURATION_REFERENCE_REQUIRED');values[key]=found[0]
    need(re.fullmatch(r'/etc/oroconnect/[A-Za-z0-9_./-]+',values['OROCONNECT_UNIFIED_CONFIG'])is not None,'PROTECTED_CONFIGURATION_PATH_REQUIRED')
    current=trusted(values['OROCONNECT_UNIFIED_CONFIG'],owners=(0,33),mode=0o400,limit=16384)
    need(hashlib.sha256(current).hexdigest()==values['OROCONNECT_UNIFIED_CONFIG_SHA256'],'EXACT_CURRENT_CONFIGURATION_PIN_REQUIRED')
    config=decoded(current)
    need(config.get('release_scope')=='core-services-kyc-disabled'and all(config.get(k)is False for k in DISABLED),'KEEP_IDENTITY_PROCESSING_DISABLED')
    need(config.get('notifications',{}).get('sms_enabled')is False,'KEEP_SMS_POSTPONED')
    ref=config['official_release'];approval=trusted(ref['path'],owners=(0,33),mode=0o400)
    need(hashlib.sha256(approval).hexdigest()==ref['sha256'],'PRESERVED_CORE_POLICY_REFERENCE_REQUIRED')
    receipt=decoded(approval)
    need(receipt.get('release_scope')=='core-services-kyc-disabled'and all(receipt.get(k)is False for k in DISABLED),'PRESERVED_APPROVAL_SCOPE_REQUIRED')
    expires=receipt.get('expires_at');need(type(expires)is int and expires>time.time(),'EXISTING_CORE_VALIDITY_REQUIRED')
    defense_end=int(datetime(2026,12,12,15,59,59,tzinfo=timezone.utc).timestamp())
    covers=expires>defense_end
    # Pure hash comparison of session/auth/service source; no source text or
    # user/session/transaction values leave this protected operation.
    critical=['backend/helpers/session.php','backend/helpers/security.php','backend/helpers/credential_version.php',
      'backend/helpers/csrf.php','backend/helpers/admin.php','backend/config/database.php',
      'backend/controllers/AuthController.php','backend/controllers/AppointmentController.php',
      'backend/controllers/ComplaintController.php','backend/services/AppointmentWorkflowService.php',
      'backend/services/local/LocalApplicationComposition.php','backend/services/local/HostedOroBotComposition.php']
    comparison=[]
    for name in critical:
        old=Path(OLD)/name;new=Path(NEW)/name
        need(old.is_file()and not old.is_symlink(),'EXISTING_CORE_SOURCE_MEMBER_REQUIRED')
        comparison.append(dict(path=name,same=digest(old)==digest(new),r11_sha256=digest(old),candidate_sha256=digest(new)))
    ROOT.mkdir(mode=0o700);os.chmod(ROOT,0o700)
    record('ATTEMPT.json',dict(operation='PRIVATE_SOURCE_ONLY_VHOST_PREVIEW',migration=False,public_cutover=False,automatic_retry=False))
    for name in PINS:
        store(name+'.before',originals[name]);store(name+'.preview',candidates[name])
    args=['/usr/bin/systemd-run','--quiet','--wait','--collect','--expand-environment=no','--unit='+UNIT]
    props=['Type=exec','User=root','Group=root','UMask=0077','CPUQuota=100%',
      'MemoryMax=512M','MemorySwapMax=0','TasksMax=48','RuntimeMaxSec=25','TimeoutStopSec=8',
      'PrivateNetwork=yes','PrivateTmp=yes','PrivateDevices=yes','ProtectSystem=strict','ProtectHome=read-only',
      'ProtectKernelTunables=yes','ProtectKernelModules=yes','ProtectControlGroups=yes',
      'ReadWritePaths='+str(ROOT),'NoNewPrivileges=yes','LimitCORE=0',
      'InaccessiblePaths=/run/mysqld /var/run/mysqld /var/lib/mysql /var/lib/php/sessions']
    props+=['BindReadOnlyPaths='+' '.join(str(ROOT/(name+'.preview'))+':/etc/apache2/sites-available/'+name for name in PINS)]
    for prop in props:args+=['--property='+prop]
    args+=['/usr/sbin/apache2ctl','-t','-E',str(ROOT/'APACHE-SYNTAX.private.log')]
    with (ROOT/'UNIT.private.log').open('xb')as log:
        p=subprocess.run(args,stdin=subprocess.DEVNULL,stdout=log,stderr=log,timeout=40)
    state=show(UNIT)
    closed=state.get('LoadState')=='not-found'or(state.get('ActiveState')in('inactive','failed')and state.get('MainPID')=='0')
    unchanged=before==services()and all(digest(Path('/etc/apache2/sites-available')/name)==pin for name,pin in PINS.items())
    result=dict(status='CORE_SOURCE_ONLY_VHOST_PREVIEW_PASS'if p.returncode==0 and closed and unchanged else'CORE_VHOST_PREVIEW_STOP_PRESERVE',
      candidate_route_sha256={name:hashlib.sha256(v).hexdigest()for name,v in candidates.items()},
      changed_directives='ONLY_R11_SOURCE_PATH_PREFIX_TO_EXACT_STAGED_V17',
      apache_configtest_exit_code=p.returncode,unit_closed=closed,
      r11_live_routes_and_service_generations_unchanged=unchanged,
      existing_private_configuration_preserved=True,existing_policy_approval_preserved=True,
      private_configuration_contents_printed=False,existing_core_policy_covers_entire_defense_day=covers,
      core_source_comparison=comparison,existing_download_alias_preserved=True,
      backend_configuration_changed=False,database_connections=0,database_writes=0,ddl_executed=False,
      registration_enabled=False,sms_sent=0,official_download_changed=False,
      production_release_switched=False,services_restarted=False,automatic_retry=False,
      authorization_for_cutover_recorded=False,
      required_before_cutover=['review_core_source_differences','exact_owner_core_release_authorization',
       'reviewed_guarded_cutover_and_source_rollback','closed_target_https_access_and_authenticated_smoke_checks'])
    record('RESULT.json',result);print(json.dumps(result),flush=True)
    need(result['status']=='CORE_SOURCE_ONLY_VHOST_PREVIEW_PASS','PRESERVE_NATIVE_PREVIEW_RESULT')

if __name__=='__main__':
    try:main()
    except Exception as e:
        code=str(e)if isinstance(e,RuntimeError)and re.fullmatch('[A-Z0-9_]{1,120}',str(e))else type(e).__name__
        print(json.dumps(dict(status='CORE_VHOST_PREVIEW_STOP_PRESERVE',safe_code=code,
          raw_output_printed=False,production_release_switched=False,database_writes=0,
          sms_sent=0,automatic_retry=False)))
        raise SystemExit(1)
