"""Physical native build host. No deployment, app installation or provider calls."""
import hashlib,json,os,shutil,stat,subprocess,sys,time
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]; HOST=ROOT/'.build/kyc-recovery-host';REPORT=ROOT/'reports/module01b-build-recovery'
def reparse(p):return bool(p.lstat().st_file_attributes & stat.FILE_ATTRIBUTE_REPARSE_POINT)
def inside(p,root):return p.resolve().is_relative_to(root.resolve())
def skip(name,parent):
    return name in {'.gradle','.kotlin','.cache','.cxx','.git'} or name=='build' and (parent.name in {'android','ReactAndroid'} or any(p.endswith('gradle-plugin') for p in parent.parts))

def audit_private(root):
    # Generated Gradle outputs do not belong in source-copy comparisons, but
    # ignoring their contents must never hide a writable link into another tree.
    for d,dirs,files in os.walk(root,followlinks=False):
        for name in dirs+files:
            if reparse(Path(d)/name):raise RuntimeError('PRIVATE_DEPENDENCY_REPARSE_POINT_REFUSED')
def inventory(root):
    root=root.resolve(); result={}
    for d,dirs,files in os.walk(root,followlinks=True):
        parent=Path(d)
        dirs[:]=[n for n in dirs if not skip(n,parent)]
        for name in dirs+files:
            p=parent/name
            if reparse(p) and not inside(p,root):raise RuntimeError('DEPENDENCY_LINK_ESCAPES_SOURCE')
            if reparse(p) and p.is_dir():raise RuntimeError('NESTED_DEPENDENCY_DIRECTORY_LINK_REFUSED')
        for name in files:
            p=parent/name;result[p.relative_to(root).as_posix()]={'bytes':p.stat().st_size,'inode':p.stat().st_ino}
    return result
def verify():
    scope=ROOT.resolve();physical_host=HOST.resolve()
    if not physical_host.is_relative_to(scope):raise RuntimeError('HOST_ESCAPES_WORKBENCH')
    current=ROOT
    for part in HOST.relative_to(ROOT).parts:
        current=current/part
        if reparse(current):raise RuntimeError('HOST_NOT_PHYSICAL')
    if reparse(HOST) or reparse(HOST/'node_modules') or HOST.resolve()==(ROOT/'mobile').resolve():raise RuntimeError('HOST_NOT_PHYSICAL')
    audit_private(HOST/'node_modules')
    original=(ROOT/'mobile/node_modules').resolve(); original_index=inventory(original); target=HOST/'node_modules';copied=inventory(target)
    if set(original_index)!=set(copied):raise RuntimeError('DEPENDENCY_COPY_FILESET_MISMATCH')
    for name,info in copied.items():
        p=target/name
        # inventory supplies relative OS filenames, and audit_private has already
        # rejected every link, including generated directories. Resolve roots
        # once instead of reopening/resolving tens of thousands of file paths.
        if Path(name).is_absolute() or '..' in Path(name).parts or reparse(p) or info['inode']==original_index[name]['inode'] or info['bytes']!=original_index[name]['bytes']:raise RuntimeError('DEPENDENCY_COPY_NOT_INDEPENDENT')
    for name,version in [('expo','54.0.37'),('react','19.1.0'),('react-native','0.81.5')]:
        if json.loads((target/name/'package.json').read_text())['version']!=version:raise RuntimeError('BASELINE_VERSION_MISMATCH')
    if (HOST/'package-lock.json').read_bytes()!=(ROOT/'mobile/package-lock.json').read_bytes():raise RuntimeError('LOCKFILE_CHANGED')
    return {'dependency_files':len(copied),'physical_private_copy':True,'shared_inodes':0,'directory_reparse_points':0,'package_lock_sha256':hashlib.sha256((HOST/'package-lock.json').read_bytes()).hexdigest()}
def env():
    return {**os.environ,'CI':'1','EXPO_OFFLINE':'1','EXPO_NO_DOTENV':'1','EXPO_NO_TELEMETRY':'1','OROCONNECT_KYC_DEVELOPMENT_BUILD':'1','EAS_BUILD_PROFILE':'kyc-development',
      'JAVA_HOME':'C:/Program Files/Android/Android Studio/jbr','ANDROID_HOME':str(Path.home()/'AppData/Local/Android/Sdk'),
      'GRADLE_USER_HOME':str(ROOT/'.build/kyc-recovery-gradle'),'EXPO_HOME':str(ROOT/'.build/kyc-recovery-expo'),'npm_config_cache':str(ROOT/'.build/kyc-recovery-npm')}
def run(name,command,cwd):
    target=REPORT/(name+'.txt')
    bound=300 if name.startswith('NATIVE-COMPILE-OFFLINE') else 600 if name.startswith('NATIVE-COMPILE-CACHED') else 1800 if name.startswith('NATIVE-DEBUG') else 1200 if name.startswith('NATIVE-COMPILE') else None
    timed_out=False;stop_code=None;code=None
    if bound is not None:
        cache=ROOT/'.build/kyc-recovery-gradle'
        assert cache.is_dir() and not cache.is_junction() and cache.resolve().is_relative_to(ROOT)
        assert HOST.is_dir() and not HOST.is_junction() and not (HOST/'node_modules').is_junction()
    with target.open('xb') as log:
        start=time.time();p=subprocess.Popen(command,cwd=cwd,env=env(),stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW)
        (REPORT/(name+'-PROCESS.json')).write_text(json.dumps({'pid':p.pid,'command':command,'cwd':str(cwd),'started':start,'native_timeout_seconds':bound},indent=2)+'\n')
        try:code=p.wait(timeout=bound)
        except subprocess.TimeoutExpired:
            timed_out=True
            # Only Gradle's registry in this physically private user-home. No
            # PID kill, shared cache stop, database or production operation.
            cache=ROOT/'.build/kyc-recovery-gradle'
            assert cache.is_dir() and not cache.is_junction() and cache.resolve().is_relative_to(ROOT)
            try:
                with (REPORT/(name+'-TIMEOUT-STOP.txt')).open('xb') as stop_log:
                    stopped=subprocess.run(['cmd.exe','/c','gradlew.bat','--stop'],cwd=HOST/'android',env=env(),stdout=stop_log,stderr=stop_log,timeout=90,creationflags=subprocess.CREATE_NO_WINDOW)
                stop_code=stopped.returncode;code=p.wait(timeout=60)
            except subprocess.TimeoutExpired:pass # Unknown state is preserved; never force-kill.
    result={'command':command,'exit_code':code,'seconds':round(time.time()-start,2),'native_timeout_seconds':bound,'timed_out':timed_out,'timeout_graceful_stop_exit_code':stop_code,'owned_launcher_exit_confirmed':code is not None,'force_kill':False,'apk_installed':False,'provider_calls':0}
    (REPORT/(name+'.json')).write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result));return 1 if timed_out or code is None else code
def main():
    mode=sys.argv[1]
    if mode=='clone':
        if HOST.exists():raise RuntimeError('PRIVATE_HOST_ALREADY_EXISTS')
        source=(ROOT/'mobile/node_modules').resolve();index=inventory(source)
        HOST.mkdir(parents=True)
        for name in ['package.json','package-lock.json','app.json','app.config.js','App.tsx','index.js','babel.config.js','metro.config.js','tsconfig.json']:
            if (ROOT/'mobile'/name).exists():shutil.copy2(ROOT/'mobile'/name,HOST/name)
        for name in ['src','assets','modules']:shutil.copytree(ROOT/'mobile'/name,HOST/name)
        shutil.copytree(source,HOST/'node_modules',symlinks=False,ignore=lambda d,names:[n for n in names if skip(n,Path(d))])
        result=verify();(REPORT/'DEPENDENCY-ISOLATION.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result));return
    verify()
    if mode=='prebuild':
        if run('NATIVE-PREBUILD',['node','node_modules/expo/bin/cli','prebuild','--no-install','--platform','android','--skip-dependency-update','react-native,react'],HOST):return
        android=HOST/'android';(android/'local.properties').write_text('sdk.dir='+env()['ANDROID_HOME'].replace('\\','/')+'\n')
        with (android/'gradle.properties').open('a') as f:f.write('\nandroid.builder.sdkDownload=false\norg.gradle.daemon=false\nkotlin.compiler.execution.strategy=in-process\norg.gradle.workers.max=2\n')
    elif mode in {'compile','debug'}:
        android=HOST/'android'; task=':oroconnect-kyc-native:compileDebugKotlin' if mode=='compile' else ':app:assembleDebug'
        run('NATIVE-'+mode.upper(),['cmd.exe','/c','gradlew.bat',task,'--no-daemon','--no-scan','--max-workers=2','--stacktrace'],android)
    else:raise RuntimeError('UNKNOWN_BUILD_MODE')
if __name__=='__main__':main()
