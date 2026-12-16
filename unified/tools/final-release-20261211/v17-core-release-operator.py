"""One owner-authorized, source-only core switch with closed HTTPS/login checks.
No SQL migration, runtime policy edit, SMS, new service transaction or APK publish.
"""
from pathlib import Path
from http.cookies import SimpleCookie
import getpass,hashlib,http.client,json,os,re,signal,socket,ssl,stat,subprocess,sys,time,warnings

ROOT=Path('/root/oroconnect-backups/v17-core-release-20261211-r1')
PREVIEW=Path('/root/oroconnect-backups/v17-core-cutover-preview-20261211-r1')
SOURCE=Path('/opt/oroconnect-official-release-20261211-v17-r1')
GATE=Path('/var/lib/oroconnect-release-window-20261209-r1')
OLD={'oroconnect.conf':'324d89fb1ec37194abaf9839332d1ef0d3de5d028874a518652a22ec84723663',
 'oroconnect-ssl.conf':'d7d39208d74b235495af725ca019582e6b98f3a2e33ac7b1f359c3b713436d32'}
NEW={'oroconnect.conf':'48b9c4cbf025ddea1f7733d55d383a31760f52c44447d7b5e6fe253f8ab6c2a0',
 'oroconnect-ssl.conf':'1ce1897c64b80b3ca1d065bb906056301d074b4af47b67f716077aeda7ae0f37'}

def need(v,code):
    if not v:raise RuntimeError(code)

def sha(raw):return hashlib.sha256(raw).hexdigest()

def read(p,owners=(0,),mode=None,limit=262144):
    p=Path(p);fd=os.open(p,os.O_RDONLY|os.O_NOFOLLOW)
    try:
        s=os.fstat(fd)
        need(p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid in owners and s.st_nlink==1
             and not s.st_mode&0o022 and s.st_size<=limit and(mode is None or stat.S_IMODE(s.st_mode)==mode),'FILE_CUSTODY_REQUIRED')
        with os.fdopen(fd,'rb',closefd=False)as f:raw=f.read(limit+1)
        need(len(raw)<=limit,'BOUNDED_FILE_REQUIRED');return raw
    finally:os.close(fd)

def exclusive(p,raw,mode=0o600):
    fd=os.open(p,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,mode)
    with os.fdopen(fd,'wb')as f:f.write(raw);f.flush();os.fsync(f.fileno())
    os.chmod(p,mode)

def record(name,v):exclusive(ROOT/name,(json.dumps(v,indent=2)+'\n').encode())

def command(args,timeout=12):
    p=subprocess.run(args,stdin=subprocess.DEVNULL,capture_output=True,timeout=timeout)
    need(p.returncode==0 and len(p.stdout)<=65536 and len(p.stderr)<=65536,'SYSTEM_COMMAND_UNCONFIRMED')
    return p.stdout

def generations():
    out={}
    for name in ('apache2.service','mariadb.service'):
        text=command(['/usr/bin/systemctl','show',name,'--property=ActiveState,InvocationID','--no-pager']).decode()
        v=dict(x.split('=',1)for x in text.splitlines()if '='in x)
        need(v.get('ActiveState')=='active','ACTIVE_CORE_SERVICE_REQUIRED');out[name]=v['InvocationID']
    return out

def paths(name):
    need(name in OLD,'FIXED_VHOST_REQUIRED')
    p=Path('/etc/apache2/sites-available')/name
    need((Path('/etc/apache2/sites-enabled')/name).resolve()==p,'EXACT_ENABLED_VHOST_REQUIRED')
    return p

def verify_routes(pins):
    need(all(sha(read(paths(n),mode=0o644))==pin for n,pin in pins.items()),'EXACT_LIVE_ROUTE_GENERATION_REQUIRED')

def replace_vhost(name,raw,expected):
    p=paths(name);need(sha(read(p,mode=0o644))==expected,'ROUTE_CHANGED_BEFORE_REPLACE')
    temporary=p.with_name(p.name+'.oroconnect-v17-core.tmp')
    exclusive(temporary,raw,0o644);need(sha(read(p,mode=0o644))==expected,'CONCURRENT_VHOST_CHANGE')
    os.replace(temporary,p)
    fd=os.open(p.parent,os.O_RDONLY|os.O_DIRECTORY)
    try:os.fsync(fd)
    finally:os.close(fd)

def configtest_reload():
    command(['/usr/sbin/apache2ctl','configtest'],15)
    command(['/usr/bin/systemctl','reload','apache2.service'],25)

class LoopbackTLS(http.client.HTTPSConnection):
    def connect(self):
        plain=socket.create_connection(('127.0.0.1',443),timeout=self.timeout)
        self.sock=ssl.create_default_context().wrap_socket(plain,server_hostname='oroconnect.tech')

class Client:
    def __init__(self):self.cookies={}
    def request(self,path,method='GET',body=None,headers=None):
        need(path.startswith('/')and not path.startswith('//')and '\r'not in path and '\n'not in path,'FIXED_HTTPS_PATH_REQUIRED')
        h={'Host':'oroconnect.tech','Accept':'application/json,text/html,*/*','Connection':'close'}
        if self.cookies:h['Cookie']='; '.join(k+'='+v for k,v in self.cookies.items())
        h.update(headers or{});data=None
        if body is not None:
            data=json.dumps(body).encode();h['Content-Type']='application/json';h['Origin']='https://oroconnect.tech'
        c=LoopbackTLS('oroconnect.tech',443,timeout=20)
        try:
            c.request(method,path,data,h);r=c.getresponse();raw=r.read(16*1024**2+1)
            need(len(raw)<=16*1024**2,'BOUNDED_HTTPS_RESPONSE_REQUIRED')
            for key,value in r.getheaders():
                if key.lower()=='set-cookie':
                    jar=SimpleCookie();jar.load(value)
                    for k,m in jar.items():
                        if m.value:self.cookies[k]=m.value
                        else:self.cookies.pop(k,None)
            return r.status,raw
        finally:c.close()
    def api(self,route,label,expected=200,body=None):
        method='GET';headers={}
        if body is not None:
            method='POST';status,raw=self.request('/api/index.php/csrf-token')
            need(status==200,'NORMAL_CSRF_BOOTSTRAP_REQUIRED')
            token=json.loads(raw).get('data',{}).get('csrf_token')
            need(isinstance(token,str)and re.fullmatch('[a-f0-9]{64}',token),'NORMAL_CSRF_TOKEN_REQUIRED')
            headers['X-CSRF-Token']=token
            record('POST-'+label+'.json',dict(operation=label,attempts=1,automatic_retry=False))
        status,raw=self.request('/api/index.php/'+route,method,body,headers)
        need(status==expected,'SMOKE_'+label+'_HTTP_'+str(status))
        value=json.loads(raw)
        need(isinstance(value,dict),'SMOKE_'+label+'_JSON_REQUIRED')
        need(value.get('success')is(expected<400),'SMOKE_'+label+'_SUCCESS_REQUIRED')
        return value

def gate_admission():
    s=GATE.lstat()
    need(GATE.resolve()==GATE and stat.S_ISDIR(s.st_mode)and s.st_uid==0 and not s.st_mode&0o022,'EXISTING_GATE_CUSTODY_REQUIRED')
    need(not os.path.lexists(GATE/'active')and not os.path.lexists(GATE/'loopback-tests'),'EXISTING_GATE_MUST_BE_OPEN')
    command(['/usr/sbin/runuser','-u','www-data','--','/usr/bin/test','-x',str(GATE)])

def remove_owned_flag(name):
    p=GATE/name
    if os.path.lexists(p):
        need(read(p,mode=0o444)==b'v17-core-release-20261211-r1\n','OWNED_RELEASE_FLAG_REQUIRED');p.unlink()

def owned_flag(name):exclusive(GATE/name,b'v17-core-release-20261211-r1\n',0o444)

def private_input(prompt):
    # getpass must STOP if the console cannot hide input; no echoed fallback.
    with warnings.catch_warnings():
        warnings.simplefilter('error',getpass.GetPassWarning)
        return getpass.getpass(prompt)

def rollback():
    # Restore source/routing only; no database restore, DROP, account or data reset.
    changed=False
    for n in OLD:
        current=sha(read(paths(n),mode=0o644))
        need(current in (OLD[n],NEW[n]),'UNKNOWN_ROUTE_PRESERVE_MANUAL_RECOVERY')
        original=read(PREVIEW/(n+'.before'),mode=0o600)
        need(sha(original)==OLD[n],'ORIGINAL_R11_COPY_REQUIRED')
        if current!=OLD[n]:replace_vhost(n,original,current);changed=True
    if changed:configtest_reload()
    verify_routes(OLD)
    remove_owned_flag('loopback-tests');remove_owned_flag('active')
    status,_=Client().request('/');need(status==200,'R11_REOPEN_SMOKE_REQUIRED')

def login(client,kind,email,password):
    response=client.api('login',kind+'_LOGIN',body={'email':email,'password':password})
    if kind=='ADMIN':
        need(response.get('data',{}).get('pending_2fa')is True,'NORMAL_ADMIN_OTP_REQUIRED')
        otp=private_input('Existing administrator Gmail OTP (hidden; no resend): ')
        need(re.fullmatch('[0-9]{6}',otp)is not None,'SIX_DIGIT_ADMIN_OTP_REQUIRED')
        response=client.api('admin/auth/verify-otp','ADMIN_OTP',body={'otp':otp});del otp
    user=response.get('data',{}).get('user',{})
    need(user.get('role')==('admin'if kind=='ADMIN'else'resident')and type(user.get('id'))is int,'EXPECTED_EXISTING_ACCOUNT_ROLE_REQUIRED')
    for i in (1,2):
        me=client.api('me',kind+'_ME_'+str(i))
        need(me.get('data',{}).get('user',{}).get('id')==user['id'],'RETAINED_NEW_TEST_SESSION_REQUIRED')
    return user['id']

def verify_review():
    need(os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED')
    need(len(sys.argv)==3 and sys.argv[1]in('--deploy-approved-core','--rollback-approved-core')and re.fullmatch('[a-f0-9]{64}',sys.argv[2]),'EXACT_CORE_RELEASE_AUTHORIZATION_REQUIRED')
    raw=read(ROOT/'REVIEW-SHA256SUMS.txt',mode=0o600)
    need(sha(raw)==sys.argv[2],'EXACT_AUTHORIZED_REVIEW_PIN_REQUIRED')
    for line in raw.decode().splitlines():
        pin,name=line.split('  ',1)
        need(re.fullmatch('[A-Za-z0-9._-]+',name)and sha(read(ROOT/name,mode=0o600,limit=1048576))==pin,'EXACT_REVIEWED_OPERATOR_FILES_REQUIRED')

def main():
    verify_review()
    if sys.argv[1]=='--rollback-approved-core':
        need((ROOT/'ATTEMPT.json').is_file(),'EXISTING_RELEASE_ATTEMPT_REQUIRED')
        rollback();print(json.dumps(dict(status='CORE_SOURCE_ROLLBACK_R11_PASS',database_restored=False,records_deleted=False)));return
    need(not os.path.lexists(ROOT/'ATTEMPT.json'),'PRESERVE_ONE_RELEASE_ATTEMPT_NO_RETRY')
    before=generations();verify_routes(OLD)
    ssl_config=read(paths('oroconnect-ssl.conf'),mode=0o644).decode()
    references={}
    for key in('OROCONNECT_UNIFIED_CONFIG','OROCONNECT_UNIFIED_CONFIG_SHA256'):
        values=re.findall(r'^\s*SetEnv\s+'+key+r'\s+"?([^"\s]+)"?\s*$',ssl_config,re.M)
        need(len(values)==1,'EXACT_CURRENT_RUNTIME_REFERENCE_REQUIRED');references[key]=values[0]
    need(re.fullmatch(r'/etc/oroconnect/[A-Za-z0-9_./-]+',references['OROCONNECT_UNIFIED_CONFIG'])is not None,'EXACT_PROTECTED_RUNTIME_PATH_REQUIRED')
    need(sha(read(references['OROCONNECT_UNIFIED_CONFIG'],owners=(0,33),mode=0o400,limit=16384))==references['OROCONNECT_UNIFIED_CONFIG_SHA256'],
         'UNCHANGED_CURRENT_PRIVATE_RUNTIME_REQUIRED')
    preview=json.loads(read(PREVIEW/'RESULT.json',mode=0o600))
    need(preview.get('status')=='CORE_SOURCE_ONLY_VHOST_PREVIEW_PASS'and preview.get('candidate_route_sha256')==NEW
         and preview.get('existing_core_policy_covers_entire_defense_day')is True,'ACTUAL_NATIVE_ROUTE_PREVIEW_PASS_REQUIRED')
    core=json.loads(read('/root/oroconnect-backups/v17-closed-apache-20261211-r2/RESULT.json',mode=0o600))
    need(core.get('status')=='V17_NATIVE_CLOSED_APACHE_PASS','ACTUAL_NATIVE_COMPONENT_PASS_REQUIRED')
    recovery=json.loads(read('/root/oroconnect-backups/v17-current-recovery-20261211-r4/RUN-RESULT.json',mode=0o600))
    need(recovery.get('current_encrypted_backup_verified')is True and recovery.get('current_isolated_restore_verified')is True,'EXISTING_VERIFIED_BACKUP_AND_RESTORE_REQUIRED')
    inv=read('/root/oroconnect-backups/registration-v17-stage-20261211-r1/PAYLOAD-INVENTORY.json',mode=0o400)
    need(sha(inv)=='6398233a32a13c826c5e221f132a824bf3bfd81dfc79412af39f6b2cb85e5007','EXACT_INVENTORY_REQUIRED')
    rows=json.loads(inv)['inventory'];need(len(rows)==670,'EXACT_CANDIDATE_SIZE_REQUIRED')
    for row in rows:
        p=SOURCE/row['path'];s=p.lstat()
        need(p.resolve()==p and p.is_relative_to(SOURCE)and stat.S_ISREG(s.st_mode)
             and(s.st_uid,s.st_gid,stat.S_IMODE(s.st_mode),s.st_nlink)==(0,33,0o640,1)
             and sha(p.read_bytes())==row['sha256'],'EXACT_SOURCE_BYTES_AND_CUSTODY_REQUIRED')
    gate_admission()
    # Normal account credentials enter /dev/tty privately; never argv, env, disk,
    # stdout, logs or receipts. Only normal login/OTP/logout operations may POST.
    admin_email=private_input('Existing authorized ADMIN email (hidden): ')
    admin_password=private_input('Existing ADMIN password (hidden): ')
    resident_email=private_input('Existing verified RESIDENT email (hidden): ')
    resident_password=private_input('Existing RESIDENT password (hidden): ')
    need(all((admin_email,admin_password,resident_email,resident_password)),'EXISTING_AUTHORIZED_TEST_ACCOUNTS_REQUIRED')
    record('ATTEMPT.json',dict(operation='APPROVED_CORE_SOURCE_SWITCH',authorized_review=sys.argv[2],registration=False,sms=False,ddl=False,apk_publication=False,automatic_retry=False))
    phase='CLOSE_GATE';gate_owned=False;switched=False
    def interrupted(*_):raise RuntimeError('OPERATOR_INTERRUPTED')
    for s in(signal.SIGTERM,signal.SIGINT,signal.SIGHUP):signal.signal(s,interrupted)
    try:
        owned_flag('active');gate_owned=True
        command(['/usr/sbin/runuser','-u','www-data','--','/usr/bin/test','-r',str(GATE/'active')])
        need(Client().request('/')[0]==503,'MAINTENANCE_GATE_HTTPS_REQUIRED')
        # Wait for currently executing app requests to release their DB handles.
        # One bounded metadata query, no user rows or SQL statements are returned.
        time.sleep(2)
        counts=command(['/usr/bin/mariadb','--protocol=socket','--user=root','--batch','--skip-column-names','--execute',
          "SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE USER='oro_live_svc'"],8).strip()
        need(counts==b'0','EXISTING_APPLICATION_REQUESTS_MUST_DRAIN')
        phase='SOURCE_SWITCH'
        for name in OLD:
            raw=read(PREVIEW/(name+'.preview'),mode=0o600);need(sha(raw)==NEW[name],'EXACT_PREVIEWED_ROUTE_REQUIRED')
            replace_vhost(name,raw,OLD[name]);switched=True
        configtest_reload();verify_routes(NEW)
        need(generations()==before,'CORE_SERVICE_GENERATIONS_MUST_BE_PRESERVED')
        phase='CLOSED_HTTPS_SMOKE';owned_flag('loopback-tests')
        public=Client();index=(SOURCE/'public/index.html').read_bytes()
        need(public.request('/')[1]==index,'EXACT_NEW_ADMIN_HTML_REQUIRED')
        for row in rows:
            if row['path'].startswith('public/assets/')and row['path'].endswith(('.js','.css')):
                status,body=public.request('/'+row['path'][7:]);need(status==200 and sha(body)==row['sha256'],'EXACT_NEW_ADMIN_ASSET_REQUIRED')
        capability=public.api('release/capabilities','CORE_SCOPE')
        need(capability.get('data',{}).get('registration_available')is False,'PUBLIC_REGISTRATION_MUST_REMAIN_DISABLED')
        public.api('register/basic-capabilities','REGISTRATION_DISABLED',expected=503)
        public.api('me','UNAUTHENTICATED_ME',expected=401)
        admin=Client();resident=Client()
        phase='NORMAL_ADMIN_AUTH';login(admin,'ADMIN',admin_email,admin_password)
        del admin_email,admin_password
        for route,label in [('appointments','ADMIN_APPOINTMENTS'),('complaints','ADMIN_COMPLAINTS'),
          ('documents','ADMIN_DOCUMENTS'),('residents','ADMIN_MASTERLIST'),('admin/activity-logs?limit=1','ADMIN_ACTIVITY'),
          ('notifications/analytics','ADMIN_NOTIFICATIONS'),('admin/services/analytics?from=2026-12-01&through=2026-12-12','ADMIN_DASHBOARD_REPORTS')]:
            admin.api(route,label)
        phase='NORMAL_RESIDENT_AUTH';uid=login(resident,'RESIDENT',resident_email,resident_password)
        del resident_email,resident_password
        for route,label in [('appointment/user/'+str(uid),'RESIDENT_APPOINTMENT_HISTORY'),
          ('complaint/user/'+str(uid),'RESIDENT_COMPLAINT_HISTORY'),('documents/my-requests','RESIDENT_DOCUMENT_HISTORY'),
          ('documents/types','RESIDENT_DOCUMENT_CATALOGUE'),('notifications/my','RESIDENT_NOTIFICATIONS')]:
            resident.api(route,label)
        resident.api('admin/activity-logs','RESIDENT_ADMIN_DENIED',expected=403)
        resident.api('logout','RESIDENT_LOGOUT',body={});resident.api('me','RESIDENT_LOGOUT_CONFIRMED',expected=401)
        admin.api('logout','ADMIN_LOGOUT',body={});admin.api('me','ADMIN_LOGOUT_CONFIRMED',expected=401)
        phase='OPEN_VERIFIED_CORE';remove_owned_flag('loopback-tests');remove_owned_flag('active');gate_owned=False
        need(Client().request('/')[1]==index,'OPEN_NEW_WEBSITE_REQUIRED');verify_routes(NEW)
        record('RESULT.json',dict(status='V17_CORE_RELEASE_API_ACCEPTANCE_PASS_WEBSITE_OPEN',phase=phase,
          existing_runtime_and_database_preserved=True,normal_admin_gmail_otp_verified=True,
          authenticated_admin_and_resident_checks=True,new_test_sessions_logged_out=True,
          normal_authentication_otp_and_audit_writes=True,service_transactions_created=0,
          production_source_updated=True,ddl_executed=False,registration_enabled=False,
          sms_sent=0,official_download_changed=False,rollback_source='R11',
          native_android_acceptance_claimed=False,browser_visual_acceptance_claimed=False,automatic_retry=False))
        print(json.dumps(json.loads(read(ROOT/'RESULT.json',mode=0o600))),flush=True)
    except Exception as e:
        for s in(signal.SIGTERM,signal.SIGINT,signal.SIGHUP):signal.signal(s,signal.SIG_IGN)
        restored=False
        try:
            if gate_owned or switched:rollback()
            restored=True
        except Exception:pass
        code=str(e)if isinstance(e,RuntimeError)and re.fullmatch('[A-Z0-9_]{1,120}',str(e))else type(e).__name__
        result=dict(status='CORE_RELEASE_STOP_PRESERVE',phase=phase,safe_code=code,
          r11_restored_and_reopened=restored,manual_recovery_required=not restored,
          database_restored=False,records_deleted=False,registration_enabled=False,
          sms_sent=0,official_download_changed=False,credentials_printed=False,automatic_retry=False)
        record('RESULT.json',result);print(json.dumps(result),flush=True);raise SystemExit(1)

if __name__=='__main__':
    try:main()
    except Exception as e:
        code=str(e)if isinstance(e,RuntimeError)and re.fullmatch('[A-Z0-9_]{1,120}',str(e))else type(e).__name__
        print(json.dumps(dict(status='CORE_RELEASE_PREFLIGHT_STOP_PRESERVE',safe_code=code,credentials_printed=False,
          registration_enabled=False,sms_sent=0,official_download_changed=False,automatic_retry=False)))
        raise SystemExit(1)
