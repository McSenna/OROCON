"""Complete an unsealed local source handoff; retain the incomplete first ZIP.
Not a Gradle retry or service operation. Source and old manifests stay read-only.
"""
import hashlib,json,os,shutil,stat,time,zipfile
from pathlib import Path
from ApkResourceRecovery import ROOT,REPORT,SOURCE,save,sha,read
from MakeApkHandoff import properties,config,PROFILE
from PackageBuildRecovery import source_diff

def inventory():
    top={'package.json','package-lock.json','app.json','app.config.js','App.tsx','index.js','babel.config.js','metro.config.js','tsconfig.json','eas.json','eslint.config.js','cloud-staging.cjs','staging-network-security-config.xml'}
    folders={'android','assets','src','modules','plugins','tests','node_modules'}
    items=[]
    def walk(folder):
        with os.scandir(folder) as stream:
            for ent in stream:
                st=ent.stat(follow_symlinks=False);p=Path(ent.path)
                assert not st.st_file_attributes & stat.FILE_ATTRIBUTE_REPARSE_POINT,'SOURCE_LINK_REFUSED'
                if stat.S_ISDIR(st.st_mode):
                    native=p.name=='build' and (p.parent.name in {'android','ReactAndroid'} or any(x.endswith('gradle-plugin') for x in p.parent.parts))
                    if p.name not in {'.git','.gradle','.kotlin','.cxx','.cache','.expo'} and not native:walk(p)
                elif stat.S_ISREG(st.st_mode) and p.name not in {'local.properties','.env','.npmrc'} and not p.name.startswith('.env.'):
                    items.append((p,st))
    for name in sorted(top):p=SOURCE/name;items.append((p,p.stat()))
    for name in sorted(folders):walk(SOURCE/name)
    return sorted(items,key=lambda r:r[0].relative_to(SOURCE).as_posix())
def main():
    folder=REPORT/'handoff';partial=folder/'sources.zip'
    assert not (folder/'sources.payload.zip').exists() and not (folder/'SOURCE-INDEX.json').exists()
    with zipfile.ZipFile(partial) as z:prior={'entries':len(z.infolist()),'last_file':z.namelist()[-1]}
    if not (REPORT/'ARCHIVE-PREPARATION-RECONCILIATION.json').exists():
        save('ARCHIVE-PREPARATION-RECONCILIATION.json',{'status':'FIRST_ARCHIVE_INCOMPLETE_NOT_A_BUILD','partial_archive_sha256':sha(partial),'partial_archive_bytes':partial.stat().st_size,**prior,'original_terminal_result':'UNAVAILABLE','exact_original_exit':'UNVERIFIED','completion_receipt_present':False,'confirmed_generator_defect':'Original filter excluded every build/ directory, including required npm JS. Corrected to exclude native generated build outputs only.','new_complete_archive':'handoff/sources.complete.zip','partial_preserved':True,'old_checkpoint_modified':False})
    assert sha(partial)==read('ARCHIVE-PREPARATION-RECONCILIATION.json')['partial_archive_sha256']
    write_index=folder/'SOURCE-INDEX.json';items=inventory();summary={'entries':len(items),'source_bytes':sum(s.st_size for p,s in items),'required_npm_build_directories_preserved':True}
    if (REPORT/'ARCHIVE-EXPECTED.json').exists():assert read('ARCHIVE-EXPECTED.json')==summary
    else:save('ARCHIVE-EXPECTED.json',summary)
    expected={p.relative_to(SOURCE).as_posix() for p,s in items}
    # Use the actual pinned package entry, not a guessed generated JS filename.
    expo=json.loads((SOURCE/'node_modules/expo/package.json').read_text(encoding='utf-8'))
    assert 'node_modules/expo/'+expo['main'] in expected and 'node_modules/expo/'+expo['types'] in expected and 'node_modules/expo-dev-menu/build/DevMenu.js' in expected,'ESSENTIAL_NPM_BUILD_SOURCE_MISSING'
    official=read('GRADLE-DISTRIBUTION-PIN.json')['sha256'];index={};changes=[];started=time.monotonic()
    with zipfile.ZipFile(folder/'sources.payload.zip','x',compression=zipfile.ZIP_STORED,allowZip64=True) as z:
        for i,(p,st) in enumerate(items):
            assert time.monotonic()-started<1800,'ARCHIVE_BOUND_EXCEEDED'
            # Windows DirEntry.stat may report st_ino=0. Compare identity using
            # the SAME authoritative Path.stat API before and after the read.
            identity_before=p.stat()
            assert (st.st_size,st.st_mtime_ns)==(identity_before.st_size,identity_before.st_mtime_ns),'SOURCE_CHANGED_SINCE_INVENTORY'
            key=p.relative_to(SOURCE).as_posix();h=hashlib.sha256();original=None;count=0;data=None
            if key=='android/gradle.properties':data=properties(p.read_bytes())
            elif key=='app.config.js':data=config(p.read_bytes())
            elif key=='metro.config.js':data=p.read_bytes().replace(b"'../kyc-recovery-metro-private'",b"'../apk-private/metro'")
            elif key=='android/gradle/wrapper/gradle-wrapper.properties':data=p.read_bytes().rstrip()+b'\ndistributionSha256Sum='+official.encode()+b'\n'
            if data is not None:
                original_bytes=p.read_bytes();original=hashlib.sha256(original_bytes).hexdigest();z.writestr(key,data);h.update(data);count=len(data)
                changes.append({'path':key,'before_sha256':original,'sha256':h.hexdigest(),'patch':''.join(source_diff(original_bytes.decode('utf-8'),data.decode('utf-8'),'HANDOFF-HOST/'+key))})
            else:
                with p.open('rb') as inp,z.open(key,'w',force_zip64=True) as out:
                    for block in iter(lambda:inp.read(1048576),b''):out.write(block);h.update(block);count+=len(block)
                original=h.hexdigest()
            identity_after=p.stat();assert (identity_before.st_size,identity_before.st_mtime_ns,identity_before.st_ino)==(identity_after.st_size,identity_after.st_mtime_ns,identity_after.st_ino),'SOURCE_CHANGED'
            index[key]={'bytes':count,'sha256':h.hexdigest(),'source_sha256':original}
            if i%10000==0:print(json.dumps({'entries_archived':i,'seconds':round(time.monotonic()-started,2)}),flush=True)
    with write_index.open('x',encoding='utf-8') as f:json.dump(index,f,indent=2)
    save('HANDOFF-SOURCE-CHANGES.json',changes)
    # Prepared helper copies are not sealed until the final handoff manifest.
    for n in ['PrivateBuild.py','WindowsOwnedProcess.py']:shutil.copyfile(ROOT/'tools/apk-completion'/n,folder/n)
    save('HANDOFF-ARCHIVE.json',{'entries':len(index),'archive_name':'sources.payload.zip','uncompressed_bytes':sum(v['bytes'] for v in index.values()),'archive_sha256':sha(folder/'sources.payload.zip'),'archive_bytes':(folder/'sources.payload.zip').stat().st_size,'seconds':round(time.monotonic()-started,2),'original_partial_sha256_unchanged':sha(partial)==read('ARCHIVE-PREPARATION-RECONCILIATION.json')['partial_archive_sha256'],'gradle_started':False})
    print(json.dumps(read('HANDOFF-ARCHIVE.json')),flush=True)
if __name__=='__main__':main()
