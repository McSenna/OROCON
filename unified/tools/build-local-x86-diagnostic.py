"""Bounded local debug runtime, separate identity and existing development key only."""
from pathlib import Path
import ctypes,hashlib,json,os,shutil,subprocess,time,sys
from ctypes import wintypes
BASE=Path(__file__).resolve().parents[1]
REPO=BASE.parents[2]
DEST=REPO/'.build-native-x86'
EVIDENCE=BASE/'docs/verification/android-runtime-crash-20261209'
continuation=sys.argv[1:]==['--continue-development-profile']
assert not sys.argv[1:] or continuation,'EXACT_LOCAL_DIAGNOSTIC_MODE_REQUIRED'
if continuation:
    old=json.loads((EVIDENCE/'LOCAL-X86-DEBUG-COMPILE-RESULT.json').read_text())
    assert old['exit_code']==1 and 'ISOLATED_MODULE01B_PROFILE_REQUIRED' in (EVIDENCE/'LOCAL-X86-DEBUG-COMPILE.log').read_text(encoding='utf-8',errors='replace')
else:
    assert not DEST.exists(),'PRESERVE_EXISTING_DIAGNOSTIC_BUILD'
    DEST.mkdir()
src=BASE/'mobile'
skip={'node_modules','build','.gradle','.cxx','.git','.build-private','.expo','dist','coverage'}
inventory=[]
for folder,dirs,files in ([] if continuation else os.walk(src)):
    dirs[:]=[d for d in dirs if d not in skip and not Path(folder,d).is_symlink()]
    for name in files:
        p=Path(folder,name);rel=p.relative_to(src)
        if p.is_symlink() or name in {'local.properties','credentials.json'} or name.endswith(('.keystore','.jks')):continue
        if any(part.startswith('.env') for part in rel.parts):continue
        out=DEST/rel;out.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p,out)
        inventory.append({'path':rel.as_posix(),'sha256':hashlib.sha256(p.read_bytes()).hexdigest()})
target=(src/'node_modules').resolve();assert target.is_relative_to(REPO)
if not continuation:subprocess.run(['cmd.exe','/d','/c','mklink','/J',str(DEST/'node_modules'),str(target)],check=True,capture_output=True)
key=BASE.parent/'.build/kyc-recovery-host/android/app/debug.keystore'
assert key.is_file() and key.stat().st_size==2257,'EXISTING_DEVELOPMENT_KEY_REQUIRED'
if not continuation:
    shutil.copyfile(key,DEST/'android/app/debug.keystore')
    (DEST/'DIAGNOSTIC-SOURCE.json').write_text(json.dumps({'source_inventory':inventory,'node_modules_target':str(target),'debug_key_reused':True,'production_key_read':False},indent=2)+'\n')
else:
    baseline=json.loads((DEST/'DIAGNOSTIC-SOURCE.json').read_text())
    assert all(hashlib.sha256((DEST/i['path']).read_bytes()).hexdigest()==i['sha256'] for i in baseline['source_inventory']),'DIAGNOSTIC_SOURCE_CHANGED'
env=dict(os.environ)
for k in list(env):
    if k.startswith(('EXPO_PUBLIC_','OROCONNECT_RELEASE_')) or k in {'EXPO_TOKEN','EAS_BUILD_PROFILE','EAS_BUILD','OROCONNECT_OFFICIAL_RELEASE_BUILD','OROCONNECT_RELEASE_SIGNING_PROPERTIES'}:env.pop(k,None)
env.update(JAVA_HOME='C:/Program Files/Android/Android Studio/jbr',ANDROID_HOME='C:/Users/USER/AppData/Local/Android/Sdk',
    GRADLE_USER_HOME=str(BASE.parent/'.build/kyc-recovery-gradle'),ANDROID_USER_HOME=str(DEST/'android-user'),
    CI='1',EXPO_NO_DOTENV='1',EXPO_NO_TELEMETRY='1',OROCONNECT_KYC_DEVELOPMENT_BUILD='1',EAS_BUILD_PROFILE='module01b-development',EXPO_PUBLIC_UNIFIED_LAB='1',
    EXPO_PUBLIC_UNIFIED_API_BASE='http://127.0.0.1:33939/api/index.php')
class Basic(ctypes.Structure):
    _fields_=[('per_process',ctypes.c_longlong),('per_job',ctypes.c_longlong),('flags',wintypes.DWORD),('min_working',ctypes.c_size_t),('max_working',ctypes.c_size_t),('active',wintypes.DWORD),('affinity',ctypes.c_size_t),('priority',wintypes.DWORD),('scheduling',wintypes.DWORD)]
class IO(ctypes.Structure):_fields_=[(n,ctypes.c_ulonglong)for n in ['read_ops','write_ops','other_ops','read_bytes','write_bytes','other_bytes']]
class Limits(ctypes.Structure):_fields_=[('basic',Basic),('io',IO),('process_memory',ctypes.c_size_t),('job_memory',ctypes.c_size_t),('peak_process',ctypes.c_size_t),('peak_job',ctypes.c_size_t)]
k=ctypes.WinDLL('kernel32',use_last_error=True)
k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.SetInformationJobObject.restype=wintypes.BOOL
k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.AssignProcessToJobObject.restype=wintypes.BOOL
k.CloseHandle.argtypes=[wintypes.HANDLE];k.CloseHandle.restype=wintypes.BOOL
job=k.CreateJobObjectW(None,None);limits=Limits();limits.basic.flags=0x2000|0x200;limits.job_memory=3*1024**3
assert job and k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits))
command=['cmd.exe','/d','/c','gradlew.bat',':app:assembleDebug','--no-daemon','--no-parallel','--max-workers=1','--console=plain','--no-scan','-PreactNativeArchitectures=x86_64','-Dorg.gradle.jvmargs=-Xmx1536m -XX:MaxMetaspaceSize=512m']
label='LOCAL-X86-DEBUG-PROFILE-CONTINUATION'if continuation else'LOCAL-X86-DEBUG-COMPILE'
log=EVIDENCE/(label+'.log');code=None;timed=False;began=time.monotonic()
try:
    with log.open('xb')as out:
        p=subprocess.Popen(command,cwd=DEST/'android',env=env,stdout=out,stderr=out,creationflags=subprocess.CREATE_NO_WINDOW|4)
        assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
        resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];resume.restype=ctypes.c_long
        assert resume(wintypes.HANDLE(int(p._handle)))==0
        print('LOCAL_X86_DEBUG_BUILD_STARTED_NO_EAS_NO_PRODUCTION_SIGNER',flush=True)
        try:code=p.wait(timeout=1200)
        except subprocess.TimeoutExpired:timed=True
finally:k.CloseHandle(job)
text=log.read_text(encoding='utf-8',errors='replace');apk=DEST/'android/app/build/outputs/apk/debug/app-debug.apk'
result={'status':'LOCAL_DEBUG_COMPILE_PASS'if code==0 and apk.exists()else'LOCAL_DEBUG_COMPILE_STOP','exit_code':code,'timed_out':timed,'seconds':round(time.monotonic()-began,1),'package':'com.oroconnect.mobile.kycdev','abi':'x86_64','production_signer_used':False,'existing_development_signer_reused':True,'eas_builds':0,'physical_acceptance':False,'production_changed':False}
if apk.exists():result.update(apk_sha256=hashlib.sha256(apk.read_bytes()).hexdigest(),apk_bytes=apk.stat().st_size)
with (EVIDENCE/(label+'-RESULT.json')).open('x')as out:out.write(json.dumps(result,indent=2)+'\n')
print(json.dumps(result),flush=True)
raise SystemExit(0 if code==0 else 1)
