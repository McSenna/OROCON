"""Local preparation only. Never invokes SSH, MariaDB, systemd or providers."""
from pathlib import Path
import ast,difflib,hashlib,io,json,os,subprocess,sys,tarfile,tempfile
ROOT=Path(__file__).resolve().parents[2]
OUT=ROOT/'docs/verification/vps-native-campaign-20261207-r1/ready-for-review'
SOURCE_REVIEW=ROOT/'docs/verification/local-app-wiring-20261207-r1/CURRENT-SOURCE-SHA256SUMS.txt'
SOURCE_PIN='552929f9774f88c3312d8c782496e6d8e01b8385cf86a146f5487a1adc220958'
REMOTE='/home/oroconnect/oroconnect-unified-native-20261207-r1.tar'
def digest(data):return hashlib.sha256(data).hexdigest()

def main():
    if digest(SOURCE_REVIEW.read_bytes())!=SOURCE_PIN:raise RuntimeError('APPLICATION_REVIEW_CHANGED')
    if OUT.exists():raise RuntimeError('PACKAGE_ALREADY_PREPARED')
    OUT.mkdir();leaves={}
    for line in SOURCE_REVIEW.read_text().splitlines():
        pin,name=line.split('  ',1);p=ROOT/name
        if digest(p.read_bytes())!=pin:raise RuntimeError('CURRENT_SOURCE_CHANGED')
        if name.startswith('backend/')and not any(s in ('uploads','logs','backups','.codex-tmp')for s in Path(name).parts):leaves[name]=p.read_bytes()
    # Reuse installed Composer runtime; no Composer install/update/network.
    vendor=[]
    for p in(ROOT/'backend/vendor').rglob('*'):
        if not p.is_file():continue
        rel=p.relative_to(ROOT);parts=p.relative_to(ROOT/'backend/vendor').parts
        if any(s.lower()in ('example','examples','test','tests','.git','cache')for s in parts):continue
        if p.suffix.lower()in ('.key','.pem','.p12','.pfx'):continue
        if p.is_symlink():raise RuntimeError('VENDOR_SYMLINK_STOP')
        leaves[rel.as_posix()]=p.read_bytes();vendor.append(rel.as_posix())
    for name in ['tools/native_linux_plan.py','tools/vps-native-preflight.py','tools/registration-native.php','tools/registration_http_scenario.py','tools/unified-services-native.php']:
        leaves[name]=(ROOT/name).read_bytes()
    for name in ['common.py','guard.py','driver.py','owner.py','campaign.py']:
        leaves['tools/linux-native/'+name]=(ROOT/'tools/linux-native'/name).read_bytes()
    setup='backend/integration/tests/Setup.php';before=leaves[setup].decode()
    old="$font='C:/Windows/Fonts/arial.ttf';"
    replacement="$font=$setup['synthetic_font_path']??'C:/Windows/Fonts/arial.ttf';if(!is_string($font)||!is_file($font)||is_link($font))throw new RuntimeException('SYNTHETIC_FONT_UNAVAILABLE');if(isset($setup['synthetic_font_path'])&&(!is_string($setup['synthetic_font_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$setup['synthetic_font_sha256'])||!hash_equals($setup['synthetic_font_sha256'],hash_file('sha256',$font))))throw new RuntimeException('SYNTHETIC_FONT_HASH_REQUIRED');"
    if before.count(old)!=1:raise RuntimeError('EXACT_FIXTURE_DIFF_REQUIRED')
    after=before.replace(old,replacement);leaves[setup]=after.encode()
    (OUT/'FONT-ONLY.patch').write_text(''.join(difflib.unified_diff(before.splitlines(True),after.splitlines(True),fromfile='a/'+setup,tofile='b/'+setup)),encoding='utf-8')
    for name,data in leaves.items():
        if '.local.'in name.lower()or Path(name).name.startswith('.env')or Path(name).suffix.lower()in ('.key','.pem','.p12','.pfx'):
            raise RuntimeError('PRIVATE_SOURCE_EXCLUDED')
        if name.startswith('backend/config/')and (b'txb_'in data or b"SMTP_PASSWORD' => '"in data):raise RuntimeError('CREDENTIAL_LITERAL_REVIEW_REQUIRED')
    manifest=''.join(digest(data)+'  '+name+'\n'for name,data in sorted(leaves.items())).encode();source_pin=digest(manifest)
    (OUT/'LINUX-SHA256SUMS.txt').write_bytes(manifest)
    archive=OUT/'UNIFIED-NATIVE-BUNDLE.tar'
    with tarfile.open(archive,'w')as tar:
        for name,data in sorted({**leaves,'LINUX-SHA256SUMS.txt':manifest}.items()):
            info=tarfile.TarInfo(name);info.size=len(data);info.mode=0o444;info.uid=info.gid=0;info.mtime=0
            tar.addfile(info,io.BytesIO(data))
    if archive.stat().st_size>=67108864:raise RuntimeError('ARCHIVE_SIZE_BOUND')
    archive_pin=digest(archive.read_bytes());destination='/opt/oroconnect-unified-acceptance-source-'+source_pin
    stage='''import hashlib,io,json,os,socket,stat,tarfile
from pathlib import Path,PurePosixPath
if socket.gethostname().split('.')[0]!='srv2145834'or os.getuid()!=0:raise RuntimeError('HOST_ROOT_REQUIRED')
mem={v.split(':',1)[0]:int(v.split()[1])*1024 for v in Path('/proc/meminfo').read_text().splitlines()if v.startswith('MemAvailable:')}
if mem['MemAvailable']<4294967296:raise RuntimeError('FOUR_GIB_REQUIRED')
archive=Path(REMOTE);s=archive.lstat()
if archive.resolve()!=archive or not stat.S_ISREG(s.st_mode)or s.st_nlink!=1 or s.st_uid!=1000 or s.st_mode&0o077 or s.st_size>=67108864:raise RuntimeError('ARCHIVE_CUSTODY_STOP')
data=archive.read_bytes()
if hashlib.sha256(data).hexdigest()!=ARCHIVE_PIN:raise RuntimeError('ARCHIVE_HASH_STOP')
target=Path(DESTINATION);attempt=Path('/root/oroconnect-unified-native-stage-attempt-20261207-r1.json');receipt=Path('/root/oroconnect-unified-native-stage-result-20261207-r1.json')
if target.exists()or target.is_symlink()or attempt.exists()or receipt.exists():raise RuntimeError('EXISTING_STATE_NO_RETRY')
tar=tarfile.open(fileobj=io.BytesIO(data),mode='r:');items=tar.getmembers();names=[m.name for m in items]
if len(names)!=len(set(names))or any(not m.isfile()or m.size>16777216 for m in items):raise RuntimeError('ARCHIVE_MEMBER_STOP')
manifest=tar.extractfile('LINUX-SHA256SUMS.txt').read()
if hashlib.sha256(manifest).hexdigest()!=SOURCE_PIN:raise RuntimeError('SOURCE_MANIFEST_HASH_STOP')
expected={}
for line in manifest.decode().splitlines():
 pin,name=line.split('  ',1);rel=PurePosixPath(name)
 if rel.is_absolute()or '..'in rel.parts or rel.as_posix()!=name or ':'in name or chr(92)in name or name in expected:raise RuntimeError('SOURCE_PATH_STOP')
 expected[name]=pin
if set(names)!=set(expected)|{'LINUX-SHA256SUMS.txt'}:raise RuntimeError('SOURCE_MEMBER_SET_STOP')
for name,pin in expected.items():
 if hashlib.sha256(tar.extractfile(name).read()).hexdigest()!=pin:raise RuntimeError('MEMBER_HASH_STOP')
fd=os.open(attempt,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600)
with os.fdopen(fd,'w')as f:json.dump({'source_pin':SOURCE_PIN,'archive_pin':ARCHIVE_PIN,'automatic_retry':False},f)
target.mkdir(mode=0o700)
for member in items:
 p=target/member.name;p.parent.mkdir(parents=True,exist_ok=True)
 fd=os.open(p,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o444)
 with os.fdopen(fd,'wb')as f:f.write(tar.extractfile(member).read())
 os.chmod(p,0o444)
for p in sorted((p for p in target.rglob('*')if p.is_dir()),key=lambda p:len(p.parts),reverse=True):os.chmod(p,0o555)
os.chmod(target,0o555)
fd=os.open(receipt,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600)
with os.fdopen(fd,'w')as f:json.dump({'status':'SOURCE_STAGED_NO_DATABASE_NO_ATTEMPT','source_pin':SOURCE_PIN,'members':len(expected),'services_started':False},f)
print('LINUX_NATIVE_SOURCE_STAGED_NOT_EXECUTED')
'''
    stage='REMOTE='+repr(REMOTE)+'\nARCHIVE_PIN='+repr(archive_pin)+'\nSOURCE_PIN='+repr(source_pin)+'\nDESTINATION='+repr(destination)+'\n'+stage
    ast.parse(stage)
    wrap=lambda code:"(\nif /usr/bin/timeout 90s /usr/bin/python3 -I -S -B - <<'ORO_NATIVE_STAGE'\n"+code+"ORO_NATIVE_STAGE\nthen oro_native_exit=0; else oro_native_exit=$?; fi\nprintf 'LINUX_NATIVE_STAGE_EXIT_CODE=%s\\n' \"$oro_native_exit\"\nexit \"$oro_native_exit\"\n)\n"
    (OUT/'00-STAGE.READABLE.COMMAND.txt').write_text(wrap(stage),encoding='utf-8',newline='\n')
    for num,mode,label in [('01','--check-only','PREFLIGHT'),('02','--execute','CAMPAIGN'),('03','--readback','READBACK'),('04','--cleanup','COMPENSATION')]:
        cmd='( /usr/bin/python3 -I -S -B '+destination+'/tools/linux-native/owner.py '+mode+' --source-pin '+source_pin+'; oro_native_exit=$?; printf "LINUX_NATIVE_'+label+'_EXIT_CODE=%s\\n" "$oro_native_exit"; exit "$oro_native_exit" )\n'
        (OUT/(num+'-'+label+'.COMMAND.txt')).write_text(cmd,encoding='utf-8',newline='\n')
    # Existing approved exclusive SSH transfer pattern; no invocation now.
    uploader=(ROOT/'benchmarks/local-ai-vps-20261207-r3/owner_upload.py').read_text()
    uploader=uploader.replace('OWNER-REVIEW-SHA256SUMS.txt','APPROVAL-SHA256SUMS.txt').replace('FINAL-BENCHMARK-BUNDLE.tgz','UNIFIED-NATIVE-BUNDLE.tar')
    uploader=uploader.replace('/home/oroconnect/oroconnect-local-ai-benchmark-20261207-r3.tgz',REMOTE)
    uploader=uploader.replace('8388609','67108864').replace('timeout 30s','timeout 120s').replace('timeout=45','timeout=150')
    uploader=uploader.replace('EXCLUSIVE_BENCHMARK_UPLOAD_VERIFIED_NOT_EXECUTED','EXCLUSIVE_NATIVE_SOURCE_UPLOAD_VERIFIED_NOT_EXECUTED')
    (OUT/'owner_upload.py').write_text(uploader,encoding='utf-8',newline='\n');ast.parse(uploader)
    inventory=[{'path':name,'sha256':digest(data),'bytes':len(data)}for name,data in sorted(leaves.items())]
    (OUT/'UPLOAD-SCOPE.json').write_text(json.dumps({'files':len(leaves),'bytes':sum(v['bytes']for v in inventory),'archive_bytes':archive.stat().st_size,'archive_sha256':archive_pin,'source_manifest_sha256':source_pin,'remote_archive':REMOTE,'source_directory':destination,'existing_vendor_files':len(vendor),'inventory':inventory},indent=2)+'\n')
    (OUT/'OWNER-REPORTED-COMPATIBILITY.json').write_text(json.dumps({'source':'OWNER_REPORTED_NO_REMOTE_CALL','status':'METADATA_READY_LINUX_CAMPAIGN_NOT_AUTHORIZED_OR_EXECUTED','exit_code':0,'available_bytes':7593811968,'swap_bytes':0,'mariadb':'10.11.14','tesseract':'5.3.4','systemd':255,'php_extensions_ready':True,'font_available':True,'apache_and_mariadb_running':True,'files_written':0,'services_started':False,'database_connections':0},indent=2)+'\n')
    print(json.dumps({'source_manifest_sha256':source_pin,'archive_sha256':archive_pin,'source_files':len(leaves),'archive_bytes':archive.stat().st_size,'upload_performed':False}))

if __name__=='__main__':main()
