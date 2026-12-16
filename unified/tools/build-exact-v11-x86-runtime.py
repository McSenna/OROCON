"""One memory-bounded, existing-development-signed x86 diagnostic; never publish.

Frozen v11 native source/dependencies and exact published Hermes bytes. Only the
diagnostic package/build type/ABI/signer differ. No EAS or production key access.
"""
from pathlib import Path
import ctypes,hashlib,json,os,shutil,subprocess,time,zipfile
from ctypes import wintypes
B=Path(__file__).resolve().parents[1];REPO=B.parents[2]
SOURCE=B/'releases/android-20261209-r6/source'
DEST=REPO/'.build-exact-v11-x86';E=B/'docs/verification/android-runtime-crash-20261209'
APK=B/'releases/android-20261209-r6/OroConnect-1.0.0-v11-arm64.apk'
assert not DEST.exists(),'PRESERVE_PREVIOUS_EXACT_X86_ATTEMPT'
assert hashlib.sha256(APK.read_bytes()).hexdigest()=='a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925'
assert SOURCE.is_dir()and(SOURCE/'node_modules').is_dir(),'PRESERVED_V11_SOURCE_AND_DEPENDENCIES_REQUIRED'
DEST.mkdir();inventory=[]
skip={'node_modules','.build-private','.expo','.git','build','.gradle','.cxx','dist','coverage'}
for folder,dirs,files in os.walk(SOURCE):
 dirs[:]=[d for d in dirs if d not in skip and not Path(folder,d).is_symlink()]
 for name in files:
  p=Path(folder,name);rel=p.relative_to(SOURCE)
  if p.is_symlink()or name in {'local.properties','credentials.json'}or name.endswith(('.keystore','.jks'))or any(v.startswith('.env')for v in rel.parts):continue
  q=DEST/rel;q.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p,q)
  inventory.append({'path':rel.as_posix(),'sha256':hashlib.sha256(p.read_bytes()).hexdigest()})
modules=(SOURCE/'node_modules').resolve();assert modules.is_relative_to(REPO)
subprocess.run(['cmd.exe','/d','/c','mklink','/J',str(DEST/'node_modules'),str(modules)],check=True,capture_output=True)
key=B.parent/'.build/kyc-recovery-host/android/app/debug.keystore'
assert key.is_file()and key.stat().st_size==2257,'EXISTING_DEVELOPMENT_KEY_REQUIRED'
shutil.copyfile(key,DEST/'android/app/debug.keystore')
with zipfile.ZipFile(APK)as z:
 bundle=z.read('assets/index.android.bundle')
asset=DEST/'android/app/src/runtimeDiagnostic/assets/index.android.bundle';asset.parent.mkdir(parents=True);asset.write_bytes(bundle)
gradle=DEST/'android/app/build.gradle';text=gradle.read_text(encoding='utf-8')
assert text.count('    buildTypes {')==1
text=text.replace('    buildTypes {','''    buildTypes {
        runtimeDiagnostic {
            initWith release
            signingConfig signingConfigs.debug
            debuggable false
            matchingFallbacks = ['release']
        }''')
# Skip Metro: the variant loads the exact signed v11 Hermes bundle above.
assert text.count('react {')==1
text=text.replace('react {',"react {\n    debuggableVariants = ['debug', 'runtimeDiagnostic']")
gradle.write_text(text,encoding='utf-8',newline='\n')
(DEST/'DIAGNOSTIC-SOURCE.json').write_text(json.dumps({'source_inventory':inventory,'source':str(SOURCE),'modules':str(modules),
 'published_bundle_sha256':hashlib.sha256(bundle).hexdigest(),'bundle_changed':False,'diagnostic_gradle_sha256':hashlib.sha256(gradle.read_bytes()).hexdigest(),
 'production_key_read':False,'existing_development_key_reused':True,'physical_crash_cause':'UNCONFIRMED'},indent=2)+'\n')
env=dict(os.environ)
for k in list(env):
 if k.startswith(('EXPO_PUBLIC_','OROCONNECT_'))or k in {'EXPO_TOKEN','EAS_BUILD_PROFILE','EAS_BUILD','NODE_OPTIONS'}:env.pop(k,None)
env.update(JAVA_HOME='C:/Program Files/Android/Android Studio/jbr',ANDROID_HOME='C:/Users/USER/AppData/Local/Android/Sdk',
 GRADLE_USER_HOME=str(B.parent/'.build/kyc-recovery-gradle'),ANDROID_USER_HOME=str(DEST/'android-user'),CI='1',EXPO_NO_DOTENV='1',EXPO_NO_TELEMETRY='1',
 OROCONNECT_KYC_DEVELOPMENT_BUILD='1',EAS_BUILD_PROFILE='module01b-development',EXPO_PUBLIC_UNIFIED_LAB='1',
 EXPO_PUBLIC_UNIFIED_API_BASE='http://127.0.0.1:33939/api/index.php',NODE_OPTIONS='--max-old-space-size=256')
class Basic(ctypes.Structure):
 _fields_=[('per_process',ctypes.c_longlong),('per_job',ctypes.c_longlong),('flags',wintypes.DWORD),('min_working',ctypes.c_size_t),('max_working',ctypes.c_size_t),('active',wintypes.DWORD),('affinity',ctypes.c_size_t),('priority',wintypes.DWORD),('scheduling',wintypes.DWORD)]
class IO(ctypes.Structure):_fields_=[(n,ctypes.c_ulonglong)for n in ['read_ops','write_ops','other_ops','read_bytes','write_bytes','other_bytes']]
class Limits(ctypes.Structure):_fields_=[('basic',Basic),('io',IO),('process_memory',ctypes.c_size_t),('job_memory',ctypes.c_size_t),('peak_process',ctypes.c_size_t),('peak_job',ctypes.c_size_t)]
class Memory(ctypes.Structure):
 _fields_=[('length',wintypes.DWORD),('load',wintypes.DWORD)]+[(n,ctypes.c_ulonglong)for n in ['total','available','page_total','page_available','virtual_total','virtual_available','extended']]
k=ctypes.WinDLL('kernel32',use_last_error=True)
k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.SetInformationJobObject.restype=wintypes.BOOL
k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.AssignProcessToJobObject.restype=wintypes.BOOL
k.CloseHandle.argtypes=[wintypes.HANDLE];k.CloseHandle.restype=wintypes.BOOL
k.GlobalMemoryStatusEx.argtypes=[ctypes.POINTER(Memory)];k.GlobalMemoryStatusEx.restype=wintypes.BOOL
job=k.CreateJobObjectW(None,None);limits=Limits();limits.basic.flags=0x2000|0x200;limits.job_memory=1280*1024**2
assert job and k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits))
command=['cmd.exe','/d','/c','gradlew.bat',':app:assembleRuntimeDiagnostic','--offline','--no-daemon','--no-parallel','--max-workers=1','--console=plain','--no-scan',
 '-PreactNativeArchitectures=x86_64','-Dorg.gradle.jvmargs=-Xmx384m -XX:MaxMetaspaceSize=256m']
log=E/'EXACT-V11-X86-RUNTIME-COMPILE.log';code=None;reason=None;began=time.monotonic();lowest=None;pressure=0
try:
 with log.open('xb')as f:
  p=subprocess.Popen(command,cwd=DEST/'android',env=env,stdout=f,stderr=f,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];resume.restype=ctypes.c_long;assert resume(wintypes.HANDLE(int(p._handle)))==0
  print('EXACT_V11_X86_NATIVE_DIAGNOSTIC_STARTED_1280MIB_BOUND_NO_EAS_NO_PRODUCTION_SIGNER',flush=True)
  while p.poll()is None:
   v=Memory();v.length=ctypes.sizeof(v);assert k.GlobalMemoryStatusEx(ctypes.byref(v));lowest=v.available if lowest is None else min(lowest,v.available)
   pressure=pressure+1 if v.available<96*1024**2 else 0
   if pressure>=5:reason='SUSTAINED_HOST_MEMORY_RESERVE_LOST';break
   if time.monotonic()-began>1200:reason='LOCAL_COMPILE_DEADLINE';break
   time.sleep(2)
  code=p.poll()
finally:k.CloseHandle(job)
apk=DEST/'android/app/build/outputs/apk/runtimeDiagnostic/app-runtimeDiagnostic.apk'
report={'status':'LOCAL_EXACT_JS_X86_COMPILE_PASS_RUNTIME_PENDING'if code==0 and apk.exists()else'LOCAL_EXACT_JS_X86_COMPILE_STOP_PRESERVE',
 'exit_code':code,'safe_stop':reason,'seconds':round(time.monotonic()-began,1),'job_memory_max_bytes':1280*1024**2,'lowest_available_host_bytes':lowest,
 'package':'com.oroconnect.mobile.kycdev','abi':'x86_64','native_source':'PRESERVED_V11_WITH_DIAGNOSTIC_BUILD_TYPE',
 'bundle_sha256':hashlib.sha256(bundle).hexdigest(),'published_bundle_changed':False,'production_key_read':False,'new_keys_created':False,
 'eas_builds':0,'application_started':False,'physical_crash_cause':'UNCONFIRMED','production_changed':False}
if apk.exists():report.update(apk_sha256=hashlib.sha256(apk.read_bytes()).hexdigest(),apk_bytes=apk.stat().st_size)
with(E/'EXACT-V11-X86-RUNTIME-COMPILE-RESULT.json').open('x')as f:json.dump(report,f,indent=2)
print(json.dumps(report),flush=True)
raise SystemExit(0 if code==0 and apk.exists()else 1)
