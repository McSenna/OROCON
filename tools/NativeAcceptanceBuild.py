"""Bounded native diagnostics/builds with isolated writable paths and private stop."""
import ctypes,json,os,re,shutil,subprocess,sys,threading,time,urllib.request
from datetime import datetime,timezone
from pathlib import Path
from PrivateKycBuild import verify
from WindowsOwnedProcess import identity
ROOT=Path(__file__).resolve().parents[1];HOST=ROOT/'.build/kyc-recovery-host'
REPORT=ROOT/'reports/module01b-native-acceptance';PRIVATE=ROOT/'.build/native-acceptance-private';CACHE=ROOT/'.build/kyc-recovery-gradle'
JAVA=Path('C:/Program Files/Android/Android Studio/jbr');INIT=REPORT/'task-timing.init.gradle'
def now():return datetime.now(timezone.utc).isoformat()
def environment():
    e={k:v for k,v in os.environ.items() if not k.startswith(('AWS_','EXPO_PUBLIC_','OROCONNECT_')) and k not in {'COMPOSER_AUTH','JAVA_TOOL_OPTIONS','GRADLE_OPTS','ANDROID_PREFS_ROOT','ANDROID_SDK_HOME','ANDROID_USER_HOME','NODE_OPTIONS','NODE_COMPILE_CACHE','VSCODE_NODE_COMPILE_CACHE_ROOT','BABEL_CACHE_PATH'}}
    for name in ['tmp','android-user','npm','composer-home','composer-cache','expo','node-compile']:(PRIVATE/name).mkdir(parents=True,exist_ok=True)
    e.update({'CI':'1','EXPO_OFFLINE':'1','EXPO_NO_DOTENV':'1','EXPO_NO_TELEMETRY':'1','OROCONNECT_KYC_DEVELOPMENT_BUILD':'1','EAS_BUILD_PROFILE':'kyc-development',
      'EXPO_PUBLIC_MODULE01A_INTEGRATION':'1','EXPO_PUBLIC_MODULE01B_KYC_TRANSPORT':'1','EXPO_PUBLIC_MODULE01B_SYNTHETIC_CAPTURE':'0',
      'JAVA_HOME':str(JAVA),'ANDROID_HOME':str(Path(os.environ['LOCALAPPDATA'])/'Android/Sdk'),'GRADLE_USER_HOME':str(CACHE),
      'TEMP':str(PRIVATE/'tmp'),'TMP':str(PRIVATE/'tmp'),'JAVA_TOOL_OPTIONS':'-Djava.io.tmpdir='+str(PRIVATE/'tmp'),
      'ANDROID_USER_HOME':str(PRIVATE/'android-user'),'npm_config_cache':str(PRIVATE/'npm'),
      'COMPOSER_HOME':str(PRIVATE/'composer-home'),'COMPOSER_CACHE_DIR':str(PRIVATE/'composer-cache'),'EXPO_HOME':str(PRIVATE/'expo'),
      'NODE_COMPILE_CACHE':str(PRIVATE/'node-compile'),'BABEL_CACHE_PATH':str(PRIVATE/'babel-cache.json')})
    return e
def resources():
    class Memory(ctypes.Structure):_fields_=[('length',ctypes.c_ulong),('load',ctypes.c_ulong)]+[(n,ctypes.c_ulonglong) for n in ['total','available','pagefile','available_pagefile','virtual','available_virtual','extended']]
    m=Memory();m.length=ctypes.sizeof(m);assert ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(m))
    return {'utc':now(),'memory_load_percent':m.load,'available_physical_bytes':m.available,'total_physical_bytes':m.total,'available_pagefile_bytes':m.available_pagefile,'free_workspace_bytes':shutil.disk_usage(ROOT).free,'cpu_count':os.cpu_count()}
def daemons():
    found=[]
    for log in (CACHE/'daemon/8.14.3').glob('daemon-*.out.log'):
        pid=int(log.name.split('-')[1].split('.')[0]);p=identity(pid)
        if p and 'GradleDaemon' in p['CommandLine'] and str(CACHE).lower() in p['CommandLine'].lower():found.append({'pid':pid,'creation_ticks':p['CreationTicks'],'exe':p['ExecutablePath']})
    return found
def private_processes():
    # Local read-only metadata. Return no unrelated process or command contents.
    code="$ErrorActionPreference='Stop'; $root='"+str(ROOT)+"'; $items=@(Get-CimInstance Win32_Process -Filter \"Name='java.exe' OR Name='node.exe' OR Name='ninja.exe' OR Name='cmake.exe' OR Name='clang++.exe' OR Name='aapt2.exe'\" | Where-Object { $_.CommandLine -and $_.CommandLine.ToLowerInvariant().Contains($root.ToLowerInvariant()) } | ForEach-Object { @{pid=$_.ProcessId;parent_pid=$_.ParentProcessId;executable=[IO.Path]::GetFileName($_.ExecutablePath);private_workbench_reference=$true} }); ConvertTo-Json -Compress -InputObject $items"
    r=subprocess.run(['powershell.exe','-NoProfile','-NonInteractive','-Command',code],capture_output=True,text=True,timeout=30)
    if r.returncode!=0:raise RuntimeError('PRIVATE_PROCESS_AUDIT_UNAVAILABLE')
    value=json.loads(r.stdout);assert type(value) is list;return value
def public_probe(label):
    rows=[]
    for url in ['https://repo.maven.apache.org/maven2/org/jetbrains/kotlin/kotlin-gradle-plugin/2.2.21/kotlin-gradle-plugin-2.2.21.pom','https://dl.google.com/dl/android/maven2/com/android/tools/build/gradle/8.11.0/gradle-8.11.0.pom','https://www.jitpack.io']:
        start=time.monotonic()
        try:
            with urllib.request.urlopen(url,timeout=6) as r:row={'url':url,'status':r.status,'bounded_bytes':len(r.read(8192)),'tls_verified':True}
        except Exception as e:row={'url':url,'error_type':type(e).__name__}
        row['seconds']=round(time.monotonic()-start,2);rows.append(row)
    result={'public_artifact_probes':rows,'sandbox_network_disabled_flag':os.environ.get('CODEX_SANDBOX_NETWORK_DISABLED'),'resources':resources(),'biometric_calls':0}
    with (REPORT/(label+'.json')).open('x') as f:json.dump(result,f,indent=2)
    print(json.dumps(result))
def run(label,task,bound,extra=()):
    validate_request(label,task,bound,extra)
    assert json.loads((REPORT/'CHECKPOINT.json').read_text())['status']=='PASS'
    assert not (REPORT/(label+'.json')).exists() and not (REPORT/(label+'.log')).exists()
    before=verify();assert not daemons(),'PREEXISTING_PRIVATE_DAEMON'
    for p in [PRIVATE,CACHE,HOST,HOST/'node_modules']:
        assert not p.is_junction() and not p.is_symlink() and p.resolve().is_relative_to(ROOT.resolve())
    env=environment();cmd=['cmd.exe','/d','/c','gradlew.bat',task,'--no-daemon','--no-scan','--no-parallel','--max-workers=1','--console=plain','--info','--stacktrace','-I',str(INIT),*extra]
    start=time.monotonic();samples=[];timed=False;stop=None;code=None;threads=[];last_sample=0
    with (REPORT/(label+'.log')).open('x',encoding='utf-8') as log:
        p=subprocess.Popen(cmd,cwd=HOST/'android',env=env,stdout=subprocess.PIPE,stderr=subprocess.STDOUT,creationflags=subprocess.CREATE_NO_WINDOW)
        def drain():
            for line in iter(p.stdout.readline,b''):
                log.write(now()+' +'+str(round(time.monotonic()-start,3))+' '+line.decode('utf-8','replace'));log.flush()
        reader=threading.Thread(target=drain,daemon=True);reader.start()
        (REPORT/(label+'-PROCESS.json')).write_text(json.dumps({'pid':p.pid,'started_utc':now(),'command':cmd,'bound_seconds':bound},indent=2))
        while p.poll() is None:
            elapsed=time.monotonic()-start
            if elapsed-last_sample>=15:
                current=daemons();samples.append({'elapsed':round(elapsed,2),'resources':resources(),'owned_daemons':current});last_sample=elapsed
                if 120<=elapsed<=165 or 240<=elapsed<=285:
                    for d in current:
                        name=REPORT/(label+'-THREAD-'+str(int(elapsed))+'-'+str(d['pid'])+'.txt')
                        # Only private-registry, identity-checked Java process. No heap or environment dump.
                        check=identity(d['pid'])
                        executable=Path(check['ExecutablePath']).resolve() if check else None
                        approved_java=bool(executable and (executable==(JAVA/'bin/java.exe').resolve() or executable.is_relative_to((CACHE/'jdks').resolve())))
                        if check and check['CreationTicks']==d['creation_ticks'] and approved_java:
                            try:
                                r=subprocess.run([str(JAVA/'bin/jcmd.exe'),str(d['pid']),'Thread.print','-l'],env=env,capture_output=True,timeout=12)
                                with name.open('xb') as f:f.write(r.stdout[:2097152]+r.stderr[:65536])
                                threads.append({'file':name.name,'exit_code':r.returncode})
                            except subprocess.TimeoutExpired:threads.append({'file':name.name,'timed_out':True})
            if elapsed>=bound:timed=True;break
            time.sleep(1)
        if timed:
            with (REPORT/(label+'-PRIVATE-STOP.txt')).open('xb') as output:
                try:stop=subprocess.run(['cmd.exe','/d','/c','gradlew.bat','--stop'],cwd=HOST/'android',env=env,stdout=output,stderr=output,timeout=90).returncode
                except subprocess.TimeoutExpired:stop=None
            try:code=p.wait(timeout=60)
            except subprocess.TimeoutExpired:code=None
        else:code=p.returncode
        reader.join(timeout=15)
    result={'command':cmd,'exit_code':code,'timed_out':timed,'bound_seconds':bound,'seconds':round(time.monotonic()-start,2),'private_stop_exit_code':stop,'owned_launcher_exit_confirmed':code is not None,'resources':samples,'thread_observations':threads,'dependencies':before,'remaining_private_daemons':daemons(),'force_kill':False,'apk_installed':False,'provider_calls':0}
    with (REPORT/(label+'.json')).open('x') as f:json.dump(result,f,indent=2)
    print(json.dumps({k:v for k,v in result.items() if k not in {'resources','dependencies'}}));return 1 if timed or code is None else code
def validate_request(label,task,bound,extra):
    if not re.fullmatch(r'[A-Z][A-Z0-9-]{2,63}',label):raise ValueError('LABEL_REFUSED')
    allowed={':oroconnect-kyc-native:tasks',':oroconnect-kyc-native:compileDebugKotlin',':oroconnect-kyc-native:compileDebugJavaWithJavac',':app:checkDebugAarMetadata',':app:processDebugMainManifest',':app:assembleDebug'}
    if task not in allowed or type(bound) is not int or not 1<=bound<=1800:raise ValueError('BUILD_SCOPE_REFUSED')
    if any(x not in {'--all','--offline','-PreactNativeArchitectures=arm64-v8a'} for x in extra):raise ValueError('OPTION_REFUSED')
if __name__=='__main__':
    if sys.argv[1]=='probe':public_probe(sys.argv[2])
    elif sys.argv[1]=='verify-private-host':print(json.dumps(verify()))
    else:raise SystemExit(run(sys.argv[1],sys.argv[2],int(sys.argv[3]),sys.argv[4:]))
