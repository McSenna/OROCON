"""Archive verified private source, never modify or rebuild the pinned host."""
import hashlib,json,os,re,shutil,stat,sys,time,urllib.request,zipfile
from pathlib import Path
from ApkResourceRecovery import ROOT,REPORT,SOURCE,sha,save,read
from PackageBuildRecovery import source_diff

PROFILE={'schema':1,'gradle_heap_mib':1024,'gradle_metaspace_mib':384,'workers':1,'parallel':False,'kotlin_strategy':'in-process','kotlin_incremental':True,'jdk_major':17,'available_physical_mib_required':3072,'available_commit_mib_required':4096,'free_workspace_gib_required':12,'automatic_approval':False,'genuine_processing':False,'policy':'conservative build admission budget; not vendor minimum or guarantee'}
API='http://127.0.0.1:33961/oroconnect/backend/index.php'
def properties(body):
    changes={'org.gradle.jvmargs':'-Xmx1024m -XX:MaxMetaspaceSize=384m','org.gradle.parallel':'false','org.gradle.workers.max':'1','kotlin.compiler.execution.strategy':'in-process','kotlin.incremental':'true','org.gradle.vfs.watch':'false','org.gradle.java.installations.auto-download':'false'}
    s=body.decode('utf-8')
    for k,v in changes.items():
        pattern=r'(?m)^'+re.escape(k)+r'=.*$'
        assert len(re.findall(pattern,s))<=1
        s=re.sub(pattern,k+'='+v,s) if re.search(pattern,s) else s.rstrip()+'\n'+k+'='+v+'\n'
    return s.encode('utf-8')
def config(body):
    needle=b'extra: { ...config.extra, kycNativeDevelopment: true, genuineBiometricCallsAuthorized: false }'
    assert body.count(needle)==1
    return body.replace(needle,b"extra: { ...config.extra, apiBase: '"+API.encode()+b"', kycNativeDevelopment: true, genuineBiometricCallsAuthorized: false }",1)
def selected_files():
    names=['package.json','package-lock.json','app.json','app.config.js','App.tsx','index.js','babel.config.js','metro.config.js','tsconfig.json','eas.json','eslint.config.js','cloud-staging.cjs','staging-network-security-config.xml']
    result=[SOURCE/n for n in names]
    for folder in ['android','assets','src','modules','plugins','tests','node_modules']:
        for d,dirs,files in os.walk(SOURCE/folder,followlinks=False):
            parent=Path(d)
            for name in dirs+files:
                assert not (parent/name).lstat().st_file_attributes & stat.FILE_ATTRIBUTE_REPARSE_POINT,'SOURCE_REPARSE_REFUSED'
            # npm packages ship required executable JS under build/. Only native
            # generated build directories may be excluded.
            dirs[:]=[n for n in dirs if n not in {'.git','.gradle','.kotlin','.cxx','.cache','.expo'} and not (n=='build' and (parent.name in {'android','ReactAndroid'} or any(p.endswith('gradle-plugin') for p in parent.parts)))]
            result.extend(parent/n for n in files if n not in {'local.properties','.env','.npmrc'} and not n.startswith('.env.'))
    return sorted(set(result))
def main():
    assert read('CHECKPOINT.json')['status']=='PASS'
    folder=REPORT/'handoff';folder.mkdir()
    for name in ['PrivateBuild.py','WindowsOwnedProcess.py']:shutil.copy2(ROOT/'tools/apk-completion'/name,folder/name)
    shutil.copy2(ROOT/'reports/module01b-native-acceptance/task-timing.init.gradle',folder/'task-timing.init.gradle')
    (folder/'PROFILE.json').write_text(json.dumps(PROFILE,indent=2),encoding='utf-8')
    with urllib.request.urlopen('https://services.gradle.org/distributions/gradle-8.14.3-bin.zip.sha256',timeout=15) as response:
        official=response.read(256).decode('ascii').strip();assert response.status==200 and re.fullmatch('[a-f0-9]{64}',official)
    save('GRADLE-DISTRIBUTION-PIN.json',{'version':'8.14.3','sha256':official,'source':'https://services.gradle.org/distributions/gradle-8.14.3-bin.zip.sha256','tls_verified':True})
    assert not (SOURCE/'android/gradle/gradle-daemon-jvm.properties').exists(),'UNREVIEWED_DAEMON_CRITERIA'
    files=selected_files();index={};changed=[];start=time.monotonic();size=0
    (REPORT/'configuration').mkdir()
    with zipfile.ZipFile(folder/'sources.zip','x',compression=zipfile.ZIP_STORED,allowZip64=True) as archive:
        for i,p in enumerate(files):
            assert time.monotonic()-start<1200,'SOURCE_ARCHIVE_BOUND_REACHED_NO_RETRY'
            key=p.relative_to(SOURCE).as_posix();before=p.stat();data=None
            if key=='android/gradle.properties':data=properties(p.read_bytes())
            elif key=='app.config.js':data=config(p.read_bytes())
            elif key=='metro.config.js':data=p.read_bytes().replace(b"'../kyc-recovery-metro-private'",b"'../apk-private/metro'")
            elif key=='android/gradle/wrapper/gradle-wrapper.properties':
                b=p.read_bytes();assert b'distributionSha256Sum=' not in b;data=b.rstrip()+b'\ndistributionSha256Sum='+official.encode()+b'\n'
            h=hashlib.sha256();original=hashlib.sha256();count=0
            if data is not None:
                original.update(p.read_bytes());archive.writestr(key,data);h.update(data);count=len(data)
                after_name=key.replace('/','__');(REPORT/'configuration'/after_name).write_bytes(data)
                patch=source_diff(p.read_bytes().decode('utf-8'),data.decode('utf-8'),'HANDOFF-HOST/'+key)
                changed.append({'path':key,'before_sha256':original.hexdigest(),'sha256':h.hexdigest(),'patch':''.join(patch)})
            else:
                with p.open('rb') as source,archive.open(key,'w',force_zip64=True) as output:
                    for chunk in iter(lambda:source.read(1024**2),b''):output.write(chunk);h.update(chunk);count+=len(chunk)
                original=h.copy()
            after=p.stat();assert (before.st_size,before.st_mtime_ns,before.st_ino)==(after.st_size,after.st_mtime_ns,after.st_ino),'SOURCE_CHANGED_DURING_ARCHIVE'
            index[key]={'bytes':count,'sha256':h.hexdigest(),'source_sha256':original.hexdigest()};size+=count
            if i%5000==0:print(json.dumps({'archived_source_entries':i,'seconds':round(time.monotonic()-start,1)}),flush=True)
    with (folder/'SOURCE-INDEX.json').open('x',encoding='utf-8') as f:json.dump(index,f,indent=2)
    save('HANDOFF-SOURCE-CHANGES.json',changed)
    entries=[p for p in folder.iterdir() if p.is_file()]
    with (folder/'SHA256SUMS.txt').open('x',encoding='utf-8',newline='') as f:
        for p in sorted(entries):f.write(sha(p)+'  '+p.name+'\n')
    pin=sha(folder/'SHA256SUMS.txt');save('HANDOFF.json',{'manifest_sha256':pin,'source_entries':len(index),'uncompressed_bytes':size,'archive_bytes':(folder/'sources.zip').stat().st_size,'archive_sha256':sha(folder/'sources.zip'),'physically_copied_dependencies_in_archive':True,'old_host_modified':False,'builds_started':0,'exclusions':['generated build/ .gradle/ .cxx/ .kotlin/ .expo/ caches','local.properties','environment files and npm credential configuration'],'seconds':round(time.monotonic()-start,2)})
    print(json.dumps(read('HANDOFF.json')),flush=True)
if __name__=='__main__':main()
