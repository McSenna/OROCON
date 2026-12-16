"""Fixed-target production release operations. Importing performs no operations."""
from pathlib import Path
import hashlib,json,os,re,stat,subprocess,time

ROOT=Path('/root/oroconnect-backups/official-cutover-20261209-r1')
SOURCE=Path('/opt/oroconnect-official-release-20261209-r2')
FINAL=Path('/root/oroconnect-backups/official-final-backup-20261209-r1')
GATE=Path('/var/lib/oroconnect-release-window-20261209-r1')
PRIVATE=Path('/var/lib/oroconnect/release-20261208-r1')
GENERATIONS={'apache2.service':'a7a00f0da0a447f0a5d4ed5f02bc6663','mariadb.service':'7c8c6540be9f48a3a8b59f347c1eceb6'}
VHOSTS={'oroconnect.conf':'5d270c935614065d23c13a90794c828bd94f422d1bf1532766b2e002879cb28e','oroconnect-ssl.conf':'3d6e5f86ab669ea135782b0a16c279566b518425b4b603f0df8b06b119efa42c'}
ENV=Path('/etc/oroconnect/production.env')
ENV_PIN='b6608293f280ef8cad235fe49b900aad32e7021ab6dd8194fb2fc7c2b11906bd'
MAIL=Path('/var/www/oroconnect/backend-next/config/notifications.local.php')
MAIL_PIN='27bd77cfcc9dc9e0adc43a155d0613e0409ab2afd37f4fde251289a88d74b6f8'
SCHEMA_PIN='45f7c1c2e8693bff5607a797f477b4feca5e4f538bd91d3b690acb6c7a888a58'
PACKET_PIN='1dc2957768132ea33b58074805ff0e5ba006f4462e9bfa4997dac7ceb4806aeb'

class Stop(RuntimeError):pass
def require(value,code):
    if not value:raise Stop(code)
def digest(raw):return hashlib.sha256(raw).hexdigest()
def trusted(path,limit=131072,pin=None,mode=None):
    p=Path(path);s=p.lstat()
    require(p.resolve()==p and stat.S_ISREG(s.st_mode)and s.st_uid==0 and s.st_nlink==1 and not s.st_mode&0o022 and 0<s.st_size<=limit,'ROOT_FILE_CUSTODY_REQUIRED')
    if mode is not None:require(stat.S_IMODE(s.st_mode)==mode,'REVIEWED_FILE_MODE_REQUIRED')
    raw=p.read_bytes();after=p.lstat()
    require(all(getattr(s,k)==getattr(after,k)for k in ('st_dev','st_ino','st_uid','st_gid','st_mode','st_nlink','st_size','st_mtime_ns','st_ctime_ns')),'FILE_GENERATION_CHANGED')
    if pin:require(digest(raw)==pin,'REVIEWED_FILE_HASH_REQUIRED')
    return raw
def directory(path,mode=None):
    p=Path(path);s=p.lstat();require(p.resolve()==p and stat.S_ISDIR(s.st_mode)and s.st_uid==0 and not s.st_mode&0o022,'ROOT_DIRECTORY_CUSTODY_REQUIRED')
    if mode is not None:require(stat.S_IMODE(s.st_mode)==mode,'ROOT_DIRECTORY_MODE_REQUIRED')
def exclusive(path,raw,mode=0o600,uid=0,gid=0):
    p=Path(path);fd=os.open(p,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,mode)
    with os.fdopen(fd,'wb')as stream:stream.write(raw);stream.flush();os.fsync(stream.fileno())
    os.chown(p,uid,gid);os.chmod(p,mode)
def record(name,value):exclusive(ROOT/name,(json.dumps(value,separators=(',',':'),allow_nan=False)+'\n').encode())
def read(name):return json.loads(trusted(ROOT/name,1048576,mode=0o600))
def command(args,timeout=10,input_bytes=None,maximum=1048576):
    r=subprocess.run([str(v)for v in args],input=input_bytes,stdin=subprocess.DEVNULL if input_bytes is None else None,capture_output=True,timeout=timeout)
    if r.returncode:
        safe=re.search(rb'\b(?:HOSTED_OROBOT_|CORE_|PRESERVED_|KYC_|UNIFIED_|REGISTRATION_)[A-Z0-9_]{1,140}\b',r.stderr)
        raise Stop(safe[0].decode()if safe else 'COMMAND_EXIT_'+str(r.returncode)+'_'+Path(str(args[0])).name.upper().replace('-','_').replace('.','_'))
    require(len(r.stdout)<=maximum and len(r.stderr)<=maximum,'COMMAND_OUTPUT_BOUND')
    return r.stdout
def generations():
    result={}
    for name,pin in GENERATIONS.items():
        raw=command(['/usr/bin/systemctl','show',name,'--property=ActiveState,InvocationID,MainPID','--no-pager'])
        values=dict(x.split('=',1)for x in raw.decode().splitlines()if '='in x)
        require(values.get('ActiveState')=='active'and values.get('InvocationID')==pin,'PRODUCTION_GENERATION_CHANGED_STOP')
        result[name]=values
    return result
def source():
    directory(SOURCE,0o550)
    inventory=json.loads(trusted(ROOT/'SOURCE-INVENTORY.json',262144,mode=0o400));require(len(inventory)==629,'EXACT_STAGED_SOURCE_REQUIRED')
    for item in inventory:trusted(SOURCE/item['path'],4194304,item['sha256'],0o444)
    require(digest(trusted(SOURCE/'migration/MIGRATIONS.json',131072))==PACKET_PIN,'EXACT_REHEARSED_MIGRATION_REQUIRED')
def admission():
    require(os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','AUTHORIZED_ADMINISTRATOR_HOST_REQUIRED')
    directory(ROOT,0o700);directory(ROOT.parent,0o700)
    available=next(int(x.split()[1])*1024 for x in Path('/proc/meminfo').read_text().splitlines()if x.startswith('MemAvailable:'))
    require(available>=4294967296,'FOUR_GIB_AVAILABLE_REQUIRED')
    require(os.statvfs(ROOT).f_bavail*os.statvfs(ROOT).f_frsize>=12884901888,'TWELVE_GIB_FREE_DISK_REQUIRED')
    trusted(ENV,65536,ENV_PIN);trusted(MAIL,65536,MAIL_PIN);source()
    legacy=Path('/var/www/oroconnect/backend-next/services/AppointmentWorkflowService.php')
    require(digest(trusted(legacy,131072))=='2b438e4592c38a01cf068b26a42870075b3667a3b3a4a03277de10acf8b03d97','LEGACY_APPOINTMENT_AUTHORIZATION_RECONCILIATION_REQUIRED')
    return generations()
def vhost_path(name):
    require(name in VHOSTS,'FIXED_VHOST_REQUIRED')
    p=Path('/etc/apache2/sites-available')/name
    require((Path('/etc/apache2/sites-enabled')/name).resolve()==p,'EXISTING_ENABLED_VHOST_REQUIRED')
    return p
def atomic_vhost(name,raw,expected):
    p=vhost_path(name);old=trusted(p,pin=expected);s=p.stat();temporary=p.with_name(p.name+'.oroconnect-release-20261209-r1.tmp')
    exclusive(temporary,raw,stat.S_IMODE(s.st_mode),s.st_uid,s.st_gid)
    require(trusted(p)==old,'VHOST_CHANGED_BEFORE_ATOMIC_REPLACE');os.replace(temporary,p)
def maintenance_text(original):
    require(original.count('</VirtualHost>')==1,'SINGLE_VHOST_SCOPE_REQUIRED')
    require('OROCONNECT_RELEASE_WINDOW'not in original,'PREVIOUS_WINDOW_PRESERVE_NO_RETRY')
    block=('\n# BEGIN OROCONNECT_RELEASE_WINDOW\nRewriteEngine On\n'
        'RewriteCond '+(GATE/'active').as_posix()+' -f\n'
        'RewriteCond %{REMOTE_ADDR} !^127\\.0\\.0\\.1$ [OR]\n'
        'RewriteCond '+(GATE/'loopback-tests').as_posix()+' !-f\n'
        'RewriteRule ^ - [R=503,L]\n# END OROCONNECT_RELEASE_WINDOW\n')
    parts=re.split(r'(^[ \t]*<VirtualHost[^\r\n]*>\r?\n)',original,flags=re.M)
    require(len(parts)==3,'EXACT_VHOST_OPENING_REQUIRED');return ''.join(parts[:2])+block+parts[2]
def active_text(maintenance,environment):
    # Exact pinned source is already checked before any mutation. Retain all
    # unrelated certificate, redirect, headers and legacy directory rules.
    text,count=re.subn(r'(?m)^([ \t]*DocumentRoot[ \t]+)(?:"/var/www/oroconnect/public"|/var/www/oroconnect/public)([ \t]*)$',lambda m:m[1]+(SOURCE/'public').as_posix()+m[2],maintenance)
    require(count==1,'EXACT_DOCUMENTROOT_REQUIRED')
    text,count=re.subn(r'(?m)^([ \t]*Alias[ \t]+/api/index\.php[ \t]+)(?:/var/www/oroconnect/backend-next/index\.php|/home/oroconnect/oroconnect/backend/index\.php)([ \t]*)$',lambda m:m[1]+(SOURCE/'backend/unified-router.php').as_posix()+m[2],text)
    require(count==1,'EXACT_EXISTING_API_ALIAS_REQUIRED')
    require(set(environment)=={'OROCONNECT_UNIFIED_CONFIG','OROCONNECT_UNIFIED_CONFIG_SHA256','OROCONNECT_RELEASE_APPROVAL_SHA256','OROCONNECT_RELEASE_EXECUTION_ENABLED','OROCONNECT_LOCAL_APPLICATION_ENABLED'},'EXACT_PRIVATE_RUNTIME_BINDINGS_REQUIRED')
    env=dict(environment);env['OROCONNECT_CORE_VHOST']=digest(b'oroconnect-core-release:oro_live_v2:https://oroconnect.tech')
    for k,v in env.items():require(re.fullmatch(r'[A-Za-z0-9_./:-]+',v)is not None,'SAFE_SERVER_ENVIRONMENT_REQUIRED')
    block='\n# BEGIN OROCONNECT_OFFICIAL_SOURCE\n<Directory "'+SOURCE.as_posix()+'">\nRequire all denied\n</Directory>\n'
    block+='<Directory "'+(SOURCE/'public').as_posix()+'">\nOptions -Indexes -FollowSymLinks\nAllowOverride None\nRequire all granted\nRewriteEngine On\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteCond %{REQUEST_URI} !^/api(?:/|$)\nRewriteCond %{REQUEST_URI} !^/downloads(?:/|$)\nRewriteCond %{REQUEST_URI} !^/\\.well-known/acme-challenge(?:/|$)\nRewriteRule ^ /index.html [END]\n</Directory>\n'
    block+='<Directory "'+(SOURCE/'backend').as_posix()+'">\nOptions -Indexes -FollowSymLinks\nAllowOverride None\nRequire all denied\nAcceptPathInfo On\nphp_admin_value auto_prepend_file none\n<Files "unified-router.php">\nRequire all granted\n</Files>\n'
    block+=''.join('SetEnv '+k+' '+v+'\n'for k,v in env.items())+'</Directory>\n# END OROCONNECT_OFFICIAL_SOURCE\n'
    return text.replace('</VirtualHost>',block+'</VirtualHost>')
def configtest():command(['/usr/sbin/apache2ctl','configtest'],15)
def reload_apache():command(['/usr/bin/systemctl','reload','apache2.service'],30)
def apache_workers(main):
    result={}
    for p in Path('/proc').iterdir():
        if not p.name.isdecimal():continue
        try:
            values=(p/'stat').read_text().rsplit(') ',1)[1].split()
            if int(values[1])==main:result[int(p.name)]=values[19]
        except (FileNotFoundError,ProcessLookupError):pass
    return result
def drain(previous,main):
    due=time.monotonic()+180
    while any(apache_workers(main).get(pid)==start for pid,start in previous.items()):
        require(time.monotonic()<due,'OLD_APACHE_REQUESTS_NOT_DRAINED');time.sleep(.5)
def https(route,expected):
    output=command(['/usr/bin/curl','--silent','--show-error','--noproxy','*','--resolve','oroconnect.tech:443:127.0.0.1','--connect-timeout','3','--max-time','10','--max-filesize','1048576','--write-out','\nORO_HTTP_STATUS=%{http_code}','https://oroconnect.tech'+route],15)
    body,marker=output.rsplit(b'\nORO_HTTP_STATUS=',1);require(marker==str(expected).encode(),'HTTPS_STATUS_UNCONFIRMED_'+str(expected));return body
def gate_closed():
    trusted(GATE/'active',1024,mode=0o444);require(not os.path.lexists(GATE/'loopback-tests'),'FINAL_WRITE_GATE_NOT_EXCLUSIVE')
    https('/',503);https('/api/index.php/csrf-token',503)
def original_restore(current_hashes):
    for name in VHOSTS:
        original=trusted(ROOT/(name+'.before'),131072,VHOSTS[name],0o600)
        atomic_vhost(name,original,current_hashes[name])
    configtest();reload_apache()
