"""Prepare exclusive inactive release staging; no routing, service, config or DB changes."""
from pathlib import Path
import ast,hashlib,json,tarfile
BASE=Path(__file__).resolve().parents[1]
OUT=BASE/'releases/production-source-20261209-r1'
REMOTE='/home/oroconnect/oroconnect-production-source-20261209-r1.tar'
DEST='/opt/oroconnect-official-release-20261209-r1'
ARCHIVE_PIN='51a5c8f7d8b54cc0515831d103fa3f039768db26a0db0005a644f456adc374f5'
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def main():
    assert sha(OUT/'source.tar')==ARCHIVE_PIN
    inventory=json.loads((OUT/'SOURCE-INVENTORY.json').read_bytes());assert len(inventory)==629
    with tarfile.open(OUT/'source.tar','r:')as archive:
        entries=archive.getmembers();assert len(entries)==len(inventory)
        for member,item in zip(entries,inventory):
            assert member.name==item['path']and member.isfile()and member.size==item['bytes']
            assert hashlib.sha256(archive.extractfile(member).read()).hexdigest()==item['sha256']
    stage='''from pathlib import Path,PurePosixPath
import hashlib,io,json,os,stat,subprocess,sys,tarfile
def check(v,c):
    if not v:raise RuntimeError(c)
def custody(p,directory=False,uid=0,mode=None):
    s=p.lstat()
    check(p.resolve()==p and s.st_uid==uid and not s.st_mode&0o022,'CANONICAL_CUSTODY_REQUIRED')
    check(stat.S_ISDIR(s.st_mode)if directory else stat.S_ISREG(s.st_mode)and s.st_nlink==1,'REGULAR_CUSTODY_REQUIRED')
    if mode is not None:check(stat.S_IMODE(s.st_mode)==mode,'EXACT_MODE_REQUIRED')
    return s
def generations():
    found={}
    for name,pin in GENERATIONS.items():
        r=subprocess.run(['/usr/bin/systemctl','show',name,'--property=ActiveState,InvocationID','--no-pager'],capture_output=True,text=True,timeout=3,check=True)
        d=dict(x.split('=',1)for x in r.stdout.splitlines()if '='in x)
        check(d.get('ActiveState')=='active'and d.get('InvocationID')==pin,'PRODUCTION_GENERATION_CHANGED_STOP')
        found[name]=pin
    return found
check(sys.platform=='linux'and os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','AUTHORIZED_ADMINISTRATOR_HOST_REQUIRED')
check(sys.flags.isolated and sys.flags.no_site and sys.flags.dont_write_bytecode,'ISOLATED_FLAGS_REQUIRED')
before=generations()
for name,pin in CONFIG_PINS.items():
    p=Path(name);custody(p);check(hashlib.sha256(p.read_bytes()).hexdigest()==pin,'PROTECTED_CONFIGURATION_CHANGED_STOP')
available=next(int(x.split()[1])*1024 for x in Path('/proc/meminfo').read_text().splitlines()if x.startswith('MemAvailable:'))
check(available>=4294967296,'FOUR_GIB_AVAILABLE_REQUIRED')
custody(Path('/opt'),True);custody(Path('/root/oroconnect-backups'),True,mode=0o700)
custody(Path('/home/oroconnect'),True,uid=1000)
source=Path(REMOTE);s=custody(source,uid=1000,mode=0o600)
check(s.st_size==36024320,'EXACT_ARCHIVE_BYTES_REQUIRED')
raw=source.read_bytes();check(hashlib.sha256(raw).hexdigest()==ARCHIVE_PIN,'SOURCE_ARCHIVE_HASH_STOP')
target=Path(DEST);receipt=Path('/root/oroconnect-backups/official-release-staging-20261209-r1')
check(not os.path.lexists(target)and not os.path.lexists(receipt),'EXISTING_STAGING_PRESERVE_NO_RETRY')
archive=tarfile.open(fileobj=io.BytesIO(raw),mode='r:');members=archive.getmembers()
check(len(members)==629 and len({m.name for m in members})==629,'ARCHIVE_MEMBER_SET_STOP')
expected={v['path']:v for v in INVENTORY}
for m in members:
    p=PurePosixPath(m.name)
    check(m.isfile()and m.name in expected and not p.is_absolute()and '..'not in p.parts and p.as_posix()==m.name and chr(92)not in m.name,'ARCHIVE_PATH_STOP')
    check(m.mode==0o444 and m.uid==0 and m.gid==33 and m.size==expected[m.name]['bytes']and m.size<=4194304,'ARCHIVE_METADATA_STOP')
    check(hashlib.sha256(archive.extractfile(m).read()).hexdigest()==expected[m.name]['sha256'],'ARCHIVE_MEMBER_HASH_STOP')
def record(name,value):
    p=receipt/name
    fd=os.open(p,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
    with os.fdopen(fd,'w')as f:json.dump(value,f,separators=(',',':'));f.write('\\n');f.flush();os.fsync(f.fileno())
receipt.mkdir(mode=0o700)
record('STAGE-ATTEMPT.json',{'source_sha256':ARCHIVE_PIN,'automatic_retry':False,'operation':'INACTIVE_SOURCE_STAGING_ONLY'})
target.mkdir(mode=0o700);os.chown(target,0,33)
for m in members:
    p=target/m.name;p.parent.mkdir(parents=True,exist_ok=True)
    fd=os.open(p,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o444)
    with os.fdopen(fd,'wb')as f:f.write(archive.extractfile(m).read());f.flush();os.fsync(f.fileno())
    os.chown(p,0,33);os.chmod(p,0o444)
    check(hashlib.sha256(p.read_bytes()).hexdigest()==expected[m.name]['sha256'],'STAGED_MEMBER_READBACK_STOP')
for p in sorted((x for x in target.rglob('*')if x.is_dir()),key=lambda x:len(x.parts),reverse=True):
    os.chown(p,0,33);os.chmod(p,0o550)
os.chmod(target,0o550)
check(generations()==before,'PRODUCTION_GENERATION_CHANGED_STOP')
value={'status':'OFFICIAL_RELEASE_SOURCE_STAGED_INACTIVE_NO_DATABASE_NO_SWITCH','files':629,'archive_sha256':ARCHIVE_PIN,'source_root':DEST,'source_files_readback_verified':True,'source_owner_uid':0,'source_group_gid':33,'source_file_mode':'0444','source_directory_mode':'0550','database_connections':0,'services_started':False,'live_configuration_changed':False,'production_generations_unchanged':True,'automatic_retry':False}
record('STAGE-RESULT.json',value);print(json.dumps(value))
'''
    prefix='REMOTE='+repr(REMOTE)+'\nDEST='+repr(DEST)+'\nARCHIVE_PIN='+repr(ARCHIVE_PIN)+'\n'
    prefix+='GENERATIONS='+repr({'apache2.service':'a7a00f0da0a447f0a5d4ed5f02bc6663','mariadb.service':'7c8c6540be9f48a3a8b59f347c1eceb6'})+'\n'
    prefix+='CONFIG_PINS='+repr({'/etc/oroconnect/load-production.php':'c9636bcbf7b70c29927ab7cfc38a1b6a999d02a2840e5eb120ad807495899efc','/etc/oroconnect/production.env':'b6608293f280ef8cad235fe49b900aad32e7021ab6dd8194fb2fc7c2b11906bd'})+'\n'
    # Keep every pasted terminal line bounded; do not place a 629-entry list on
    # one canonical TTY line (which can truncate at the terminal input limit).
    prefix+='INVENTORY=[\n'+''.join(repr(item)+',\n'for item in inventory)+']\n'
    script=prefix+stage;ast.parse(script)
    bash="(\nset +x\nset +v\numask 077\nif /usr/bin/timeout 90s /usr/bin/python3 -I -S -B - <<'ORO_OFFICIAL_INACTIVE_STAGE'\n"+script+"ORO_OFFICIAL_INACTIVE_STAGE\nthen oro_stage_exit=0; else oro_stage_exit=$?; fi\nprintf 'OFFICIAL_RELEASE_STAGE_EXIT_CODE=%s\\n' \"$oro_stage_exit\"\nexit \"$oro_stage_exit\"\n)\n"
    assert max(len(line.encode())for line in bash.splitlines())<1800
    (OUT/'00-STAGE.READABLE.COMMAND.txt').write_text(bash,encoding='utf-8',newline='\n')
    uploader=(BASE/'benchmarks/local-ai-vps-20261207-r3/owner_upload.py').read_text(encoding='utf-8')
    uploader=uploader.replace('OWNER-REVIEW-SHA256SUMS.txt','STAGING-REVIEW-SHA256SUMS.txt').replace('FINAL-BENCHMARK-BUNDLE.tgz','source.tar')
    uploader=uploader.replace('/home/oroconnect/oroconnect-local-ai-benchmark-20261207-r3.tgz',REMOTE)
    uploader=uploader.replace('8388609','36024321').replace('timeout 30s','timeout 120s').replace('timeout=45','timeout=150')
    uploader=uploader.replace('EXCLUSIVE_BENCHMARK_UPLOAD_VERIFIED_NOT_EXECUTED','EXCLUSIVE_PRODUCTION_SOURCE_UPLOAD_VERIFIED_NOT_DEPLOYED')
    (OUT/'owner_upload.py').write_text(uploader,encoding='utf-8',newline='\n');ast.parse(uploader)
    notes='INACTIVE OFFICIAL RELEASE SOURCE STAGING ONLY\nOne exclusive source upload and immutable inactive staging. No database connection, migration, service start/reload, routing/configuration switch, mail, model execution or APK publication. Existing live application and records remain unchanged. Target: '+DEST+'\nStop on failure and preserve partial staging; no automatic retries. A separate concrete cutover review remains required.\n'
    (OUT/'STAGING-SCOPE.txt').write_text(notes,encoding='utf-8',newline='\n')
    names=['source.tar','SOURCE-INVENTORY.json','SOURCE-SHA256SUMS.txt','00-STAGE.READABLE.COMMAND.txt','owner_upload.py','STAGING-SCOPE.txt']
    manifest=''.join(sha(OUT/n)+'  '+n+'\n'for n in sorted(names))
    (OUT/'STAGING-REVIEW-SHA256SUMS.txt').write_text(manifest,encoding='utf-8',newline='\n')
    print(json.dumps({'status':'INACTIVE_RELEASE_STAGING_PREPARED_NOT_EXECUTED','review_sha256':hashlib.sha256(manifest.encode()).hexdigest(),'stage_sha256':sha(OUT/'00-STAGE.READABLE.COMMAND.txt'),'archive_sha256':ARCHIVE_PIN,'files':629,'production_changed':False}))
if __name__=='__main__':main()
