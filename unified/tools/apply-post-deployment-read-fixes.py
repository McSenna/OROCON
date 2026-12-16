"""One guarded code/routing update; no SQL, accounts, credentials or model operations.

Keep the prior immutable release intact. The supplemental source manifest records
the exact delta over the original authorized source; original approval/configuration
and its security gates remain unchanged. Rollback changes routing only.
"""
from pathlib import Path, PurePosixPath
import hashlib, json, os, re, stat, subprocess, sys

ROOT=Path('/root/oroconnect-backups/official-read-fixes-20261209-r1')
BASE=Path('/opt/oroconnect-official-release-20261209-r2')
NEXT=Path('/opt/oroconnect-official-release-20261209-r3')
CUTOVER=Path('/root/oroconnect-backups/official-cutover-20261209-r1')
BASE_MANIFEST='a5be2471e687769c93157d0a88424f1f44abb09f4af30ece112220690557af7a'
VHOSTS={'oroconnect.conf':'5c900a1fb9bd9182320de7f8d387d380af3c8762f0235d4a24bd4c5d93363b49',
        'oroconnect-ssl.conf':'955a990e2e2c73c63ebe128fec6e7f8ee2d14dfed0889995e9257003d83ce994'}
SERVICES={'apache2.service':'a7a00f0da0a447f0a5d4ed5f02bc6663',
          'mariadb.service':'7c8c6540be9f48a3a8b59f347c1eceb6',
          'oroconnect-orobot.service':'7a007f1962ee4abaa8d37e59e990de64'}

def require(ok,code):
    if not ok:raise RuntimeError(code)

def sha(raw):return hashlib.sha256(raw).hexdigest()

def trusted(path,pin=None,mode=None,uid=0,gid=None,limit=4194304):
    s=path.lstat()
    require(path.resolve()==path and stat.S_ISREG(s.st_mode) and s.st_nlink==1
        and s.st_uid==uid and not s.st_mode&0o022 and s.st_size<=limit,'FILE_CUSTODY_STOP')
    if mode is not None:require(stat.S_IMODE(s.st_mode)==mode,'FILE_MODE_STOP')
    if gid is not None:require(s.st_gid==gid,'FILE_GROUP_STOP')
    raw=path.read_bytes()
    if pin is not None:require(sha(raw)==pin,'FILE_PIN_STOP')
    return raw

def directory(path,mode,gid=None):
    s=path.lstat()
    require(path.resolve()==path and stat.S_ISDIR(s.st_mode) and s.st_uid==0
        and stat.S_IMODE(s.st_mode)==mode and (gid is None or s.st_gid==gid),'DIRECTORY_CUSTODY_STOP')

def record(name,value):
    raw=value if isinstance(value,bytes) else (json.dumps(value,separators=(',',':'))+'\n').encode()
    fd=os.open(ROOT/name,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
    with os.fdopen(fd,'wb')as f:f.write(raw);f.flush();os.fsync(f.fileno())

def command(args,timeout=10):
    p=subprocess.run(args,stdin=subprocess.DEVNULL,capture_output=True,timeout=timeout)
    require(p.returncode==0,'COMMAND_FAILED_'+Path(args[0]).name.upper())
    require(len(p.stdout)<=4194304,'COMMAND_OUTPUT_BOUND_REQUIRED')
    return p.stdout

def services():
    for name,pin in SERVICES.items():
        raw=command(['/usr/bin/systemctl','show',name,'--property=ActiveState,InvocationID','--no-pager'])
        d=dict(x.split('=',1)for x in raw.decode().splitlines()if '='in x)
        require(d.get('ActiveState')=='active'and d.get('InvocationID')==pin,'SERVICE_GENERATION_CHANGED_STOP')

def private_pins():
    p=Path('/etc/oroconnect/release-20261209-r1');directory(p,0o750,33)
    return {name:sha(trusted(p/name,mode=0o400,uid=33,gid=33,limit=65536))
        for name in ('runtime.json','approval.json','notifications.json','orobot-factory.json')}

def verify_tree(root,inventory):
    directory(root,0o550,33)
    expected={item['path']for item in inventory};actual=set()
    for p in root.rglob('*'):
        s=p.lstat();require(p.resolve()==p and s.st_uid==0 and s.st_gid==33,'SOURCE_CUSTODY_STOP')
        if stat.S_ISDIR(s.st_mode):require(stat.S_IMODE(s.st_mode)==0o550,'SOURCE_DIRECTORY_MODE_STOP')
        else:
            require(stat.S_ISREG(s.st_mode) and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==0o444,'SOURCE_FILE_MODE_STOP')
            actual.add(p.relative_to(root).as_posix())
    require(actual==expected,'EXACT_SOURCE_INVENTORY_REQUIRED')
    for item in inventory:trusted(root/item['path'],item['sha256'],0o444,0,33)

def patched_vhost(raw):
    old=BASE.as_posix().encode();new=NEXT.as_posix().encode()
    require(old in raw and new not in raw,'BASE_ROUTING_REQUIRED')
    result=raw.replace(old,new)
    marker=b'<Directory "'+new+b'/public">\n'
    require(result.count(marker)==1,'EXACT_PUBLIC_DIRECTORY_REQUIRED')
    # Revalidate HTML on subsequent navigation; hashed assets keep their identity.
    result=result.replace(marker,marker+b'<Files "index.html">\nHeader always set Cache-Control "no-cache, must-revalidate"\n</Files>\n')
    return result

def atomic_vhost(name,raw,expected):
    path=Path('/etc/apache2/sites-available')/name
    trusted(path,expected)
    original_mode=stat.S_IMODE(path.lstat().st_mode)
    temp=path.with_name(name+'.oro-read-fixes-r1.tmp')
    fd=os.open(temp,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o644)
    with os.fdopen(fd,'wb')as f:
        os.fchmod(f.fileno(),original_mode);f.write(raw);f.flush();os.fsync(f.fileno())
    trusted(path,expected);os.replace(temp,path)

def smoke():
    def get(route,expected,head=False):
        args=['/usr/bin/curl','--noproxy','*','--silent','--show-error','--connect-timeout','3','--max-time','10',
            '--resolve','oroconnect.tech:443:127.0.0.1','--write-out','\n%{http_code}']
        if head:args+=['--head']
        body,status=command(args+['https://oroconnect.tech'+route],15).rsplit(b'\n',1)
        require(status==str(expected).encode(),'HTTPS_STATUS_'+str(expected)+'_REQUIRED')
        return body
    get('/',200);get('/login',200);get('/api/index.php/me',401)
    capabilities=json.loads(get('/api/index.php/release/capabilities',200))['data']
    require(capabilities.get('release_scope')=='core-services-kyc-disabled'
        and capabilities.get('registration_available')is False and capabilities.get('facial_kyc_available')is False,
        'IDENTITY_POLICY_RESTRICTIONS_REQUIRED')
    get('/api/index.php/ocr/analytics',503)
    require(b'cache-control: no-cache, must-revalidate'in get('/',200,True).lower(),'HTML_REVALIDATION_HEADER_REQUIRED')

def main():
    changed={};saved={};phase='ADMISSION'
    try:
        require(sys.platform=='linux' and os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED')
        require(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode,'ISOLATED_FLAGS_REQUIRED')
        require(len(sys.argv)==3 and sys.argv[1]=='--review-sha256'and re.fullmatch('[a-f0-9]{64}',sys.argv[2]),'EXACT_REVIEW_REQUIRED')
        os.umask(0o077);directory(ROOT,0o700)
        manifest=trusted(ROOT/'REVIEW-SHA256SUMS.txt',sys.argv[2],0o400)
        for line in manifest.decode().splitlines():
            pin,name=line.split('  ',1);q=PurePosixPath(name)
            require(not q.is_absolute()and '..'not in q.parts and re.fullmatch('[A-Za-z0-9_./-]+',name),'REVIEW_MEMBER_PATH_REQUIRED')
            trusted(ROOT/name,pin,0o400)
        require(not os.path.lexists(ROOT/'ATTEMPT.json')and not os.path.lexists(NEXT),'CONSUMED_PATCH_OR_NEXT_SOURCE_PRESERVE_NO_RETRY')
        services();before_private=private_pins()
        inventory=json.loads(trusted(CUTOVER/'SOURCE-INVENTORY.json',BASE_MANIFEST,0o400))
        verify_tree(BASE,inventory)
        patches=json.loads(trusted(ROOT/'PATCH-INVENTORY.json',mode=0o400))
        for item in patches:
            name=item['path'];require(name in ('backend/services/DocumentQueueService.php','backend/services/DocumentFinanceService.php','public/index.html')
                or re.fullmatch(r'public/assets/index-[A-Za-z0-9_-]+\.js',name),'NARROW_READ_FIX_SCOPE_REQUIRED')
        require(len(patches)==4,'EXACT_FOUR_FILE_UPDATE_REQUIRED')
        for name,pin in VHOSTS.items():
            path=Path('/etc/apache2/sites-available')/name
            require(Path('/etc/apache2/sites-enabled',name).resolve()==path,'ENABLED_VHOST_BINDING_REQUIRED')
            saved[name]=trusted(path,pin)
        require(not os.path.lexists('/var/lib/oroconnect-release-window-20261209-r1/active'),'EXISTING_RELEASE_OPEN_REQUIRED')
        record('ATTEMPT.json',{'operation':'TARGETED_READ_FIX_SOURCE_AND_ROUTING_ONLY','review_sha256':sys.argv[2],
            'original_release_review':'3dd3b687e9a3d6c9f4d80051f3bd9ab992fe76a2fcdef771b59cab49f669054e','automatic_retry':False})
        for name,raw in saved.items():record(name+'.before',raw)
        phase='IMMUTABLE_SOURCE_PREPARATION'
        NEXT.mkdir(mode=0o550);os.chown(NEXT,0,33);os.chmod(NEXT,0o550)
        final={v['path']:dict(v)for v in inventory}
        for v in patches:final[v['path']]=v
        patch_names={v['path']for v in patches}
        for name,v in final.items():
            source=ROOT/'payload'/name if name in patch_names else BASE/name
            raw=trusted(source,v['sha256'],0o400 if name in patch_names else 0o444)
            target=NEXT/name
            parents=[];p=target.parent
            while p!=NEXT:parents.append(p);p=p.parent
            for p in reversed(parents):
                if not p.exists():p.mkdir(mode=0o550);os.chown(p,0,33);os.chmod(p,0o550)
            fd=os.open(target,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o444)
            with os.fdopen(fd,'wb')as f:os.fchmod(f.fileno(),0o444);os.fchown(f.fileno(),0,33);f.write(raw)
        verify_tree(NEXT,list(final.values()))
        record('SUPPLEMENTAL-SOURCE-INVENTORY.json',list(final.values()))
        services();require(private_pins()==before_private,'PRIVATE_CONFIGURATION_CHANGED_STOP')
        phase='ROUTING_SWITCH'
        for name,raw in saved.items():
            updated=patched_vhost(raw);atomic_vhost(name,updated,VHOSTS[name]);changed[name]=sha(updated)
        command(['/usr/sbin/apache2ctl','configtest'])
        command(['/usr/bin/systemctl','reload','apache2.service'],30)
        phase='POSTCHECK';smoke();services()
        require(private_pins()==before_private,'PRIVATE_CONFIGURATION_CHANGED_AFTER_SWITCH')
        record('RESULT.json',{'status':'TARGETED_READ_FIXES_DEPLOYED_AUTHENTICATED_RECHECK_PENDING','source_root':str(NEXT),
            'new_vhost_hashes':changed,'original_source_preserved':True,'private_configuration_unchanged':True,
            'database':'oro_live_v2','database_connections':0,'database_writes':0,'migrations_executed':0,
            'account_states_changed':False,'financial_permissions_granted':False,'biometric_processing_enabled':False,
            'models_restarted':False,'local_https_smoke':'PASS','authenticated_read_acceptance':'PENDING',
            'source_binding':'SUPPLEMENTAL_EXACT_DELTA_OVER_PRESERVED_AUTHORIZED_BASE','automatic_retry':False})
        print('TARGETED_READ_FIXES_DEPLOYED_PRESERVED_DATABASE_AUTHENTICATED_RECHECK_PENDING',flush=True)
        return 0
    except Exception as e:
        rollback='NOT_NEEDED_NO_ROUTING_CHANGE'
        if changed:
            try:
                for name,pin in changed.items():atomic_vhost(name,saved[name],pin)
                command(['/usr/sbin/apache2ctl','configtest']);command(['/usr/bin/systemctl','reload','apache2.service'],30)
                rollback='PRIOR_ROUTING_RESTORED_NO_DATABASE_RESTORE'
            except Exception:rollback='ROUTING_ROLLBACK_UNCONFIRMED_ADMINISTRATOR_REQUIRED'
        result={'status':'TARGETED_READ_FIX_STOP_PRESERVE_NO_RETRY','phase':phase,
            'code':str(e)if isinstance(e,RuntimeError)else type(e).__name__,'routing_rollback':rollback,
            'database_restore_executed':False,'automatic_retry':False}
        print(json.dumps(result,separators=(',',':')),flush=True)
        return 1

if __name__=='__main__':raise SystemExit(main())
