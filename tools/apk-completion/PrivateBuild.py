"""Portable private Android build handoff. No device, DB or provider operations.
All execution is explicit, resource-admitted, stage-bound and non-retrying.
"""
import argparse,ctypes,hashlib,json,os,re,shutil,stat,subprocess,sys,threading,time,zipfile
from pathlib import Path,PurePosixPath
from datetime import datetime,timezone
from WindowsOwnedProcess import identity

if not __debug__:
    raise RuntimeError('OPTIMIZED_PYTHON_REFUSED_GUARDS_REQUIRED')

HERE=Path(__file__).resolve().parent
STAGES={'java':(':oroconnect-kyc-native:compileDebugJavaWithJavac',1800,None),
        'dev-menu':(':expo-dev-menu:compileDebugKotlin',1800,'java'),
        'assemble':(':app:assembleDebug',5400,'dev-menu')}
MIB=1024**2;GIB=1024**3

def digest(p):
    h=hashlib.sha256()
    with Path(p).open('rb') as f:
        for chunk in iter(lambda:f.read(MIB),b''):h.update(chunk)
    return h.hexdigest()
def utc():return datetime.now(timezone.utc).isoformat()
def write(p,v):
    with Path(p).open('x',encoding='utf-8') as f:json.dump(v,f,indent=2)
def memory():
    class M(ctypes.Structure):_fields_=[('length',ctypes.c_ulong),('load',ctypes.c_ulong)]+[(n,ctypes.c_ulonglong) for n in ['total','available','pagefile','available_pagefile','virtual','available_virtual','extended']]
    m=M();m.length=ctypes.sizeof(m);assert ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(m))
    return {'total_physical_bytes':m.total,'available_physical_bytes':m.available,'available_commit_bytes':m.available_pagefile,'memory_load_percent':m.load,'cpu_count':os.cpu_count()}
def admission(m,free_disk):
    # Conservative budget, not an upstream minimum or guarantee: 1GiB heap,
    # 384MiB metaspace, native/compiler margin and at least1GiB physical reserve.
    errors=[]
    if m['available_physical_bytes']<3*GIB:errors.append('AVAILABLE_PHYSICAL_MEMORY_BELOW_3_GIB')
    if m['available_commit_bytes']<4*GIB:errors.append('AVAILABLE_COMMIT_BELOW_4_GIB')
    if m['cpu_count']<2:errors.append('FEWER_THAN_TWO_LOGICAL_CPUS')
    if free_disk<12*GIB:errors.append('FREE_WORKSPACE_BELOW_12_GIB')
    return {'admitted':not errors,'blockers':errors,'measurements':m,'free_workspace_bytes':free_disk,'gradle_started':False,'policy':'conservative private-build budget; not vendor minimum or proof of impossibility'}
def safe_member(name):
    p=PurePosixPath(name)
    parts=name.split('/')
    reserved=re.compile(r'(?i)^(?:con|prn|aux|nul|com[1-9]|lpt[1-9])(?:\..*)?$')
    return bool(name and not re.search(r'[\\:<>"|?*\x00-\x1f]',name) and not p.is_absolute() and not any(x in {'..','.',''} or x.endswith(('.', ' ')) or reserved.fullmatch(x) for x in parts))
def physical(path):
    p=Path(path).absolute()
    for q in [p,*p.parents]:
        if q.exists() and q.lstat().st_file_attributes & stat.FILE_ATTRIBUTE_REPARSE_POINT:raise RuntimeError('REPARSE_PATH_REFUSED')
    return p
def verify_bundle(pin):
    manifest=HERE/'SHA256SUMS.txt'
    assert re.fullmatch('[a-f0-9]{64}',pin) and digest(manifest)==pin,'HANDOFF_MANIFEST_PIN_MISMATCH'
    for line in manifest.read_text(encoding='utf-8').splitlines():
        h,n=line.split('  ',1);assert safe_member(n) and re.fullmatch('[a-f0-9]{64}',h)
        p=physical(HERE/n);assert p.is_file() and digest(p)==h,'HANDOFF_FILE_MISMATCH'
def paths(workspace):
    assert not re.search(r'[&|<>^%!\r\n]',str(workspace)),'UNSAFE_WORKSPACE_PATH'
    root=physical(workspace);assert root.is_dir()
    return root,root/'.build/kyc-apk-host',root/'.build/apk-private',root/'build-evidence'
def env(root,jdk,sdk):
    private=root/'.build/apk-private';cache=root/'.build/private-gradle'
    for p in [private,cache,*[private/x for x in ['tmp','android-user','npm','expo','node','metro/transform','metro/file-map','maven']]]:physical(p).mkdir(parents=True,exist_ok=True)
    e={k:v for k,v in os.environ.items() if not k.startswith(('AWS_','OROCONNECT_','EXPO_PUBLIC_')) and k not in {'COMPOSER_AUTH','JAVA_TOOL_OPTIONS','GRADLE_OPTS','NODE_OPTIONS','ANDROID_PREFS_ROOT','ANDROID_USER_HOME','ANDROID_SDK_HOME','NODE_COMPILE_CACHE','VSCODE_NODE_COMPILE_CACHE_ROOT','BABEL_CACHE_PATH'}}
    e.update({'JAVA_HOME':str(jdk),'ANDROID_HOME':str(sdk),'GRADLE_USER_HOME':str(cache),'TEMP':str(private/'tmp'),'TMP':str(private/'tmp'),'ANDROID_USER_HOME':str(private/'android-user'),'JAVA_TOOL_OPTIONS':'-Djava.io.tmpdir='+str(private/'tmp'),'npm_config_cache':str(private/'npm'),'EXPO_HOME':str(private/'expo'),'NODE_COMPILE_CACHE':str(private/'node'),'BABEL_CACHE_PATH':str(private/'babel.json'),'CI':'1','EXPO_OFFLINE':'1','EXPO_NO_DOTENV':'1','EXPO_NO_TELEMETRY':'1','OROCONNECT_KYC_DEVELOPMENT_BUILD':'1','EAS_BUILD_PROFILE':'kyc-development','EXPO_PUBLIC_MODULE01A_INTEGRATION':'1','EXPO_PUBLIC_MODULE01B_KYC_TRANSPORT':'1','EXPO_PUBLIC_MODULE01B_SYNTHETIC_CAPTURE':'0'})
    # Ordinary app bootstrap must also stay on the owned development loopback.
    e['EXPO_PUBLIC_API_BASE']=e['EXPO_PUBLIC_API_BASE_URL']='http://127.0.0.1:33961/oroconnect/backend/index.php'
    return e
def toolchains(jdk,sdk):
    jdk=physical(jdk);sdk=physical(sdk)
    p=subprocess.run([str(jdk/'bin/java.exe'),'-Xmx64m','-version'],capture_output=True,text=True,timeout=20)
    assert p.returncode==0 and re.search(r'version "17\.',p.stdout+p.stderr),'JDK_17_REQUIRED'
    for n in ['platforms/android-36/android.jar','build-tools/36.0.0/aapt2.exe','ndk/27.1.12297006/source.properties','cmake/3.22.1/bin/cmake.exe']:
        assert (sdk/n).is_file(),'REQUIRED_EXISTING_ANDROID_TOOLCHAIN_MISSING:'+n
    return jdk,sdk,p.stdout+p.stderr
def check(root):return admission(memory(),shutil.disk_usage(root).free)
def prepare(workspace,jdk,sdk,pin):
    verify_bundle(pin);root,host,private,report=paths(workspace)
    gate=check(root)
    if not gate['admitted']:print(json.dumps(gate));return 2
    jdk,sdk,version=toolchains(jdk,sdk)
    assert not host.exists() and not report.exists(),'EXISTING_WORKSPACE_NO_OVERWRITE'
    report.mkdir();write(report/'PREPARE.ATTEMPT.json',{'utc':utc(),'handoff_manifest_sha256':pin,'resource_admission':gate})
    index=json.loads((HERE/'SOURCE-INDEX.json').read_text(encoding='utf-8'))
    host.mkdir(parents=True)
    with zipfile.ZipFile(HERE/'sources.payload.zip') as z:
        assert len(z.infolist())==len(index) and len({x.filename.casefold() for x in z.infolist()})==len(index)
        assert sum(x.file_size for x in z.infolist())<12*GIB
        for info in z.infolist():
            name=info.filename;assert safe_member(name) and not stat.S_ISLNK(info.external_attr>>16)
            row=index[name];assert info.file_size==row['bytes']
            target=physical(host/name);assert target.is_relative_to(host)
            target.parent.mkdir(parents=True,exist_ok=True);h=hashlib.sha256()
            with z.open(info) as source,target.open('xb') as dest:
                for chunk in iter(lambda:source.read(MIB),b''):dest.write(chunk);h.update(chunk)
            assert h.hexdigest()==row['sha256'],'EXTRACTED_SOURCE_MISMATCH'
    for package,version_expected in [('expo','54.0.37'),('react','19.1.0'),('react-native','0.81.5'),('expo-dev-menu','7.0.19')]:
        assert json.loads((host/'node_modules'/package/'package.json').read_text(encoding='utf-8'))['version']==version_expected
    assert digest(host/'package-lock.json')=='3a3a5800492c12fd13926b99e6575c77e1b63ca321ce66299e030b04f4aad15c'
    with (host/'android/local.properties').open('x',encoding='utf-8') as f:f.write('sdk.dir='+sdk.as_posix()+'\n')
    e=env(root,jdk,sdk)
    controls={n:row['sha256'] for n,row in index.items()}
    write(report/'PREPARED.json',{'utc':utc(),'source_entries_verified':len(index),'handoff_manifest_sha256':pin,'jdk':str(jdk),'jdk_version':version,'sdk':str(sdk),'controls':controls,'genuine_processing':False,'automatic_approval':False,'apk_installed':False})
    print('PRIVATE_APK_HOST_PREPARED_NO_BUILD_NO_INSTALL');return 0
def owned_jvms(root):
    cache=root/'.build/private-gradle';found=[]
    for log in (cache/'daemon/8.14.3').glob('daemon-*.out.log'):
        pid=int(log.name.split('-')[1].split('.')[0]);p=identity(pid)
        if p and 'GradleDaemon' in p['CommandLine'] and str(cache).lower() in p['CommandLine'].lower():found.append(p)
    return found
def command(stage,host,private):
    task=STAGES[stage][0]
    return ['cmd.exe','/d','/c','gradlew.bat',task,'--no-daemon','--no-parallel','--max-workers=1','--no-scan','--console=plain','--info','--stacktrace','--project-cache-dir',str(private/'project-cache'),'-Dmaven.repo.local='+str(private/'maven'),'-I',str(HERE/'task-timing.init.gradle'),'-PreactNativeArchitectures=arm64-v8a']
def run(stage,workspace,pin):
    assert stage in STAGES;verify_bundle(pin);root,host,private,report=paths(workspace)
    prepared=json.loads((report/'PREPARED.json').read_text(encoding='utf-8'));assert prepared['handoff_manifest_sha256']==pin
    for name,h in prepared['controls'].items():assert digest(physical(host/name))==h,'BUILD_CONTROL_CHANGED'
    gate=check(root)
    if not gate['admitted']:print(json.dumps(gate));return 2
    task,bound,prior=STAGES[stage]
    if prior:
        v=json.loads((report/(prior+'.RESULT.json')).read_text(encoding='utf-8'));assert v['exit_code']==0 and not v['timed_out'] and v['build_successful'],'PRIOR_STAGE_NOT_VERIFIED'
    assert not owned_jvms(root),'OWNED_GRADLE_ALREADY_RUNNING'
    jdk,sdk,_=toolchains(prepared['jdk'],prepared['sdk']);e=env(root,jdk,sdk);cmd=command(stage,host,private)
    write(report/(stage+'.ATTEMPT.json'),{'utc':utc(),'command':cmd,'bound_seconds':bound,'resource_admission':gate,'handoff_manifest_sha256':pin})
    start=time.monotonic();samples=[];timed=False;stop=None;interrupted=False;safe_error=None
    with (report/(stage+'.log')).open('x',encoding='utf-8') as log:
        p=subprocess.Popen(cmd,cwd=host/'android',env=e,stdout=subprocess.PIPE,stderr=subprocess.STDOUT,creationflags=subprocess.CREATE_NO_WINDOW)
        def drain():
            for line in iter(p.stdout.readline,b''):log.write(utc()+' +'+str(round(time.monotonic()-start,3))+' '+line.decode('utf-8','replace'));log.flush()
        reader=threading.Thread(target=drain,daemon=True);reader.start();next_sample=0
        try:
            while p.poll() is None:
                elapsed=time.monotonic()-start
                if elapsed>=next_sample:
                    samples.append({'elapsed':round(elapsed,2),'memory':memory(),'owned_jvms':[{'pid':q['ProcessId'],'creation_ticks':q['CreationTicks']} for q in owned_jvms(root)]});next_sample=elapsed+30
                if elapsed>=bound:timed=True;break
                time.sleep(1)
        except BaseException as error:
            interrupted=True;safe_error=type(error).__name__
        if p.poll() is None:
            with (report/(stage+'.PRIVATE-STOP.txt')).open('xb') as output:
                try:stop=subprocess.run(['cmd.exe','/d','/c','gradlew.bat','--stop'],cwd=host/'android',env=e,stdout=output,stderr=output,timeout=90).returncode
                except subprocess.TimeoutExpired:stop=None
            try:code=p.wait(timeout=60)
            except subprocess.TimeoutExpired:code=None
        else:code=p.returncode
        reader.join(timeout=15)
    end=time.monotonic()+90
    while owned_jvms(root) and time.monotonic()<end:time.sleep(2)
    body=(report/(stage+'.log')).read_text(encoding='utf-8');success=code==0 and not timed and not interrupted and bool(re.search(r'BUILD SUCCESSFUL',body))
    result={'stage':stage,'task':task,'started_utc':json.loads((report/(stage+'.ATTEMPT.json')).read_text())['utc'],'finished_utc':utc(),'exit_code':code,'timed_out':timed,'interrupted':interrupted,'safe_error':safe_error,'bound_seconds':bound,'seconds':round(time.monotonic()-start,2),'build_successful':success,'private_stop_exit_code':stop,'remaining_owned_daemons':[{'pid':p['ProcessId'],'creation_ticks':p['CreationTicks']} for p in owned_jvms(root)],'samples':samples,'apk_installed':False,'provider_calls':0,'force_kill':False}
    write(report/(stage+'.RESULT.json'),result);print(json.dumps(result));return 0 if success and not result['remaining_owned_daemons'] else 1

def verify_apk(workspace,pin):
    verify_bundle(pin);root,host,private,report=paths(workspace)
    r=json.loads((report/'assemble.RESULT.json').read_text(encoding='utf-8'))
    assert r['build_successful'] and r['exit_code']==0 and not r['timed_out'] and not r['interrupted']
    assert not owned_jvms(root),'OWNED_BUILD_NOT_CLOSED'
    prepared=json.loads((report/'PREPARED.json').read_text(encoding='utf-8'));jdk,sdk,_=toolchains(prepared['jdk'],prepared['sdk']);e=env(root,jdk,sdk)
    apk=physical(host/'android/app/build/outputs/apk/debug/app-debug.apk');assert apk.is_file()
    assert apk.stat().st_mtime>=datetime.fromisoformat(r['started_utc']).timestamp(),'APK_NOT_FRESH'
    write(report/'verify-apk.ATTEMPT.json',{'utc':utc(),'apk_sha256':digest(apk),'handoff_manifest_sha256':pin})
    tools=sdk/'build-tools/36.0.0';outputs={}
    for label,cmd in [('BADGING',[str(tools/'aapt2.exe'),'dump','badging',str(apk)]),('MANIFEST',[str(tools/'aapt2.exe'),'dump','xmltree',str(apk),'--file','AndroidManifest.xml']),('SIGNATURE',['cmd.exe','/d','/c',str(tools/'apksigner.bat'),'verify','--verbose','--print-certs',str(apk)])]:
        p=subprocess.run(cmd,cwd=host,env=e,capture_output=True,timeout=60)
        with (report/(label+'.txt')).open('xb') as f:f.write(p.stdout+p.stderr)
        assert p.returncode==0,label+'_VERIFICATION_FAILED';outputs[label]=p.stdout.decode('utf-8','replace')
    badge=outputs['BADGING'];manifest=outputs['MANIFEST']
    assert "package: name='com.oroconnect.mobile.kycdev'" in badge and 'application-debuggable' in badge
    assert "sdkVersion:'24'" in badge and "targetSdkVersion:'36'" in badge and "native-code: 'arm64-v8a'" in badge
    assert 'expo.modules.oroconnectkyc.KycCaptureActivity' in manifest and 'oroconnect-kycdev' in manifest
    permissions=re.findall(r"uses-permission: name='([^']+)'",badge);assert 'android.permission.CAMERA' in permissions
    signer=re.findall(r'certificate SHA-256 digest: ([a-f0-9]{64})',outputs['SIGNATURE']);assert signer and 'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b' not in signer
    classes={n:False for n in ['OroConnectKycModule','KycCaptureActivity']}
    with zipfile.ZipFile(apk) as z:
        info=z.getinfo('assets/app.config');assert info.file_size<262144
        c=json.loads(z.read(info));assert c['android']['package']=='com.oroconnect.mobile.kycdev' and c['scheme']=='oroconnect-kycdev'
        assert c['extra']['genuineBiometricCallsAuthorized'] is False and c['extra']['apiBase']=='http://127.0.0.1:33961/oroconnect/backend/index.php'
        for info in z.infolist():
            if re.fullmatch(r'classes[0-9]*\.dex',info.filename):
                assert info.file_size<100000000;body=z.read(info)
                for n in classes:classes[n]|=n.encode() in body
    assert all(classes.values())
    v={'status':'DEBUG_APK_VERIFIED_NOT_INSTALLED','path':str(apk),'sha256':digest(apk),'bytes':apk.stat().st_size,'package':'com.oroconnect.mobile.kycdev','version':re.search(r"package: .*",badge)[0],'variant':'debug','signing':'Android debug test identity; not original release signer','signer_sha256':signer,'permissions':permissions,'sdk_min':24,'sdk_target':36,'abi':'arm64-v8a','native_classes':classes,'genuine_processing':False,'automatic_approval':False,'runtime':'NOT TESTED','apk_installed':False}
    write(report/'APK-VERIFIED.json',v);print(json.dumps(v));return 0
def main():
    a=argparse.ArgumentParser();a.add_argument('action',choices=['check','prepare','verify-apk',*STAGES]);a.add_argument('--workspace',required=True);a.add_argument('--manifest-sha256',required=True);a.add_argument('--jdk-home');a.add_argument('--sdk-home');v=a.parse_args()
    verify_bundle(v.manifest_sha256);root,*_=paths(v.workspace)
    if v.action=='check':r=check(root);print(json.dumps(r));return 0 if r['admitted'] else 2
    if v.action=='prepare':assert v.jdk_home and v.sdk_home;return prepare(v.workspace,v.jdk_home,v.sdk_home,v.manifest_sha256)
    if v.action=='verify-apk':return verify_apk(v.workspace,v.manifest_sha256)
    return run(v.action,v.workspace,v.manifest_sha256)
if __name__=='__main__':raise SystemExit(main())
