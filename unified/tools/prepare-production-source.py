"""Freeze existing release-critical source for review. No upload, install or live changes."""
from pathlib import Path,PurePosixPath
import hashlib,json,os,tarfile

BASE=Path(__file__).resolve().parents[1]
REPO=BASE.parents[2]
OUT=BASE/'releases/production-source-20261209-r1'
COMPILED=BASE/'frontend/.build-private/official-download-compile-20261209-r1'
EVIDENCE=BASE/'docs/verification/official-local-integration-20261208-r1'

def require(v,code):
    if not v:raise RuntimeError(code)

def sha(p):
    with p.open('rb')as f:return hashlib.file_digest(f,'sha256').hexdigest()

def main():
    require(not OUT.exists(),'PRESERVE_EXISTING_SOURCE_PACKET')
    inventory=json.loads((EVIDENCE/'WEBSITE-APK-DOWNLOAD-SOURCE-INVENTORY.json').read_text())
    for item in inventory:require(sha(BASE/'frontend'/item['path'])==item['sha256'],'WEBSITE_SOURCE_CHANGED_SINCE_COMPILE')
    require(sha(BASE/'backend/composer.lock')==sha(REPO/'backend/composer.lock'),'EXISTING_DEPENDENCY_LOCK_MISMATCH')
    vendor=BASE/'backend/vendor'
    require(vendor.resolve()==(REPO/'backend/vendor').resolve(),'EXISTING_VENDOR_TARGET_MISMATCH')
    installed=json.loads((vendor/'composer/installed.json').read_text())['packages']
    locked=json.loads((BASE/'backend/composer.lock').read_text())['packages']
    require({p['name']:p['version']for p in installed}=={p['name']:p['version']for p in locked},'INSTALLED_DEPENDENCY_VERSIONS_MISMATCH')
    sources={}
    def add(p,name):
        require(not p.is_symlink()and not p.is_junction()and p.is_file(),'SOURCE_FILE_CUSTODY_REQUIRED')
        q=PurePosixPath(name)
        require(not q.is_absolute()and '..'not in q.parts and name not in sources,'SOURCE_MEMBER_NAME_STOP')
        require(not name.lower().endswith(('.local.php','.env','.jks','.keystore','.apk','.gpg','.log')),'PRIVATE_SOURCE_EXCLUDED')
        sources[name]=p
    def walk(folder,prefix):
        for parent,dirs,files in os.walk(folder,followlinks=False):
            for d in list(dirs):
                p=Path(parent)/d
                require(not p.is_symlink()and not p.is_junction(),'SOURCE_DIRECTORY_ALIAS_STOP')
                if d.lower()in ('tests','test','.git','.github','node_modules','examples','docs','doc'):dirs.remove(d)
            for name in sorted(files):
                if name.startswith('.')or name.lower().endswith(('.local.php','.env','.log')):continue
                p=Path(parent)/name;add(p,prefix+'/'+p.relative_to(folder).as_posix())
    for name in ('config','controllers','helpers','routes','services','templates'):
        walk(BASE/'backend'/name,'backend/'+name)
    for name in ('index.php','unified-router.php','composer.json','composer.lock'):
        add(BASE/'backend'/name,'backend/'+name)
    for name in ('router.php','Profile.php','Authorization.php'):
        add(BASE/'backend/integration'/name,'backend/integration/'+name)
    walk(vendor.resolve(),'backend/vendor')
    for p in COMPILED.rglob('*'):
        if p.is_file():add(p,'public/'+p.relative_to(COMPILED).as_posix())
    for name in ('release_orobot.py','vision_worker.py','oroconnect-orobot.service.in'):
        add(BASE/'local-ai'/name,'local-ai/'+name)
    for name in ('PreservedMailConfiguration.php','OfficialCoreRuntimeConfiguration.php','public-apk-downloads.apache.in'):
        add(BASE/'tools/official-release-config'/name,'tools/official-release-config/'+name)
    migration=BASE/'tools/production-migration-rehearsal-r3/MIGRATIONS.json'
    require(sha(migration)=='1dc2957768132ea33b58074805ff0e5ba006f4462e9bfa4997dac7ceb4806aeb','REHEARSED_MIGRATION_PIN_REQUIRED')
    add(migration,'migration/MIGRATIONS.json')
    # No test entry points, schema imports, fixtures or private runtime data.
    require(not any(n.startswith(('backend/tests/','backend/uploads/','backend/synthetic/','backend/staging/'))for n in sources),'RELEASE_SCOPE_STOP')
    require(not any(n.endswith(('test-email.php','test-sms.php','e2e_test.php','func_test.php','schema.sql'))for n in sources),'RELEASE_TEST_ENTRYPOINT_STOP')
    entries=[{'path':name,'bytes':p.stat().st_size,'sha256':sha(p)}for name,p in sorted(sources.items())]
    OUT.mkdir()
    archive=OUT/'source.tar'
    with tarfile.open(archive,'x',format=tarfile.USTAR_FORMAT)as tar:
        for item in entries:
            p=sources[item['path']];info=tarfile.TarInfo(item['path']);info.size=item['bytes'];info.mode=0o444;info.uid=0;info.gid=33;info.mtime=0
            with p.open('rb')as f:tar.addfile(info,f)
    expected={v['path']:v for v in entries};seen=set()
    with tarfile.open(archive,'r:')as tar:
        for m in tar:
            require(m.isfile()and m.name in expected and m.name not in seen,'ARCHIVE_MEMBER_SCOPE_STOP')
            with tar.extractfile(m)as f:digest=hashlib.file_digest(f,'sha256').hexdigest()
            require(m.size==expected[m.name]['bytes']and digest==expected[m.name]['sha256'],'ARCHIVE_MEMBER_HASH_STOP')
            seen.add(m.name)
    require(seen==set(expected),'ARCHIVE_MEMBER_MISSING')
    (OUT/'SOURCE-INVENTORY.json').write_text(json.dumps(entries,indent=2)+'\n',encoding='utf-8',newline='\n')
    (OUT/'SOURCE-SHA256SUMS.txt').write_text(''.join(v['sha256']+'  '+v['path']+'\n'for v in entries),encoding='utf-8',newline='\n')
    result={'status':'PRODUCTION_SOURCE_REVIEW_PACKET_PREPARED_NOT_UPLOADED_OR_DEPLOYED','files':len(entries),
        'archive_bytes':archive.stat().st_size,'archive_sha256':sha(archive),'all_archive_members_readback_verified':True,
        'existing_dependencies_reused':True,'secrets_and_resident_records_included':False,
        'private_runtime_configuration_populated':False,'final_cutover_command_prepared':False,
        'document_business_policy_reconciled':False,'production_migration_executed':False,'services_started':False,
        'database_connections':0,'network_requests':0,'apk_included':False}
    (OUT/'PREPARATION.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8',newline='\n')
    print(json.dumps(result))

if __name__=='__main__':
    try:main()
    except Exception as e:
        print(json.dumps({'status':'SOURCE_PREPARATION_STOP_PRESERVE','code':str(e)if type(e)is RuntimeError else type(e).__name__,'production_changed':False}))
        raise SystemExit(1)
