"""Owned x86 diagnostic, in-process Kotlin, no C2 JIT; not a release build.
Kotlin configuration reference: https://kotlinlang.org/docs/compiler-execution-strategy.html
"""
from pathlib import Path
import ctypes,hashlib,json,os,subprocess,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[1];DEST=B.parents[2]/'.build-exact-v11-x86'
E=B/'docs/verification/android-runtime-crash-20261209'
assert not (E/'EXACT-V11-X86-ISOLATED-JDK17-ASSEMBLY-COMPILE-RESULT.json').exists(),'PRESERVE_EXISTING_DIAGNOSTIC'
source=json.loads((DEST/'DIAGNOSTIC-SOURCE.json').read_bytes())
admitted=json.loads((DEST/'CACHED-AUTOLINK-CONTINUATION.json').read_bytes())
assert hashlib.sha256((DEST/'android/settings.gradle').read_bytes()).hexdigest()==admitted['settings_sha256']
assert hashlib.sha256((DEST/'direct_node-react-native-config.json').read_bytes()).hexdigest()==admitted['actual_autolinking_sha256']
assert hashlib.sha256((DEST/'android/app/build.gradle').read_bytes()).hexdigest()==source['diagnostic_gradle_sha256']
bundle=(DEST/'android/app/src/runtimeDiagnostic/assets/index.android.bundle').read_bytes()
assert hashlib.sha256(bundle).hexdigest()==source['published_bundle_sha256']
env=dict(os.environ)
for k in list(env):
 if k.startswith(('EXPO_PUBLIC_','OROCONNECT_'))or k in {'EXPO_TOKEN','EAS_BUILD_PROFILE','EAS_BUILD','NODE_OPTIONS'}:env.pop(k,None)
env.update(JAVA_HOME='C:/xampp/htdocs/oroconnect/.build-exact-v11-x86/tooling/temurin17/jdk-17.0.21.1+2',ANDROID_HOME='C:/Users/USER/AppData/Local/Android/Sdk',
 GRADLE_USER_HOME=str(B.parent/'.build/kyc-recovery-gradle'),ANDROID_USER_HOME=str(DEST/'android-user'),CI='1',EXPO_NO_DOTENV='1',EXPO_NO_TELEMETRY='1',
 OROCONNECT_KYC_DEVELOPMENT_BUILD='1',EAS_BUILD_PROFILE='module01b-development',EXPO_PUBLIC_UNIFIED_LAB='1',
 EXPO_PUBLIC_UNIFIED_API_BASE='http://127.0.0.1:33939/api/index.php',NODE_OPTIONS='--max-old-space-size=256',CMAKE_BUILD_PARALLEL_LEVEL='1')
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

# Build settings only: no change to native app dependencies, exact JS, package or signer.
memory=Memory();memory.length=ctypes.sizeof(memory);assert k.GlobalMemoryStatusEx(ctypes.byref(memory))
assert memory.available>=512*1024**2 and memory.page_available>=1024*1024**2,'LOCAL_MEMORY_ADMISSION_REQUIRED_NO_COMPILE'

job=k.CreateJobObjectW(None,None);limits=Limits();limits.basic.flags=0x2000|0x200;limits.job_memory=1280*1024**2
assert job and k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits))
command=['cmd.exe','/d','/c','gradlew.bat',':app:assembleRuntimeDiagnostic','-I','../single-jvm-public-config.gradle','--no-daemon','--no-parallel','--max-workers=1','--console=plain','--no-scan',
 '-PreactNativeArchitectures=x86_64','-Pkotlin.compiler.execution.strategy=in-process','-Pkotlin.daemon.useFallbackStrategy=false','-Dorg.gradle.jvmargs=-Xmx640m -XX:MaxMetaspaceSize=256m -XX:+UseSerialGC -XX:TieredStopAtLevel=1 -XX:ReservedCodeCacheSize=64m -XX:ActiveProcessorCount=1']
log=E/'EXACT-V11-X86-ISOLATED-JDK17-ASSEMBLY-COMPILE.log';code=None;reason=None;began=time.monotonic();lowest=None;pressure=0
try:
 with log.open('xb')as f:
  p=subprocess.Popen(command,cwd=DEST/'android',env=env,stdout=f,stderr=f,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];resume.restype=ctypes.c_long;assert resume(wintypes.HANDLE(int(p._handle)))==0
  print('EXACT_V11_X86_ISOLATED_JDK17_ASSEMBLY_DIAGNOSTIC_STARTED_1280MIB_BOUND_NO_EAS_NO_PRODUCTION_SIGNER',flush=True)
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
 'package':'com.oroconnect.mobile','abi':'x86_64','native_source':'PRESERVED_V11_WITH_DIAGNOSTIC_BUILD_TYPE',
 'bundle_sha256':hashlib.sha256(bundle).hexdigest(),'published_bundle_changed':False,'production_key_read':False,'new_keys_created':False,
 'eas_builds':0,'application_started':False,'native_optimization':'O0_g0_DIAGNOSTIC_ONLY_NOT_RELEASE_ACCEPTANCE','physical_crash_cause':'UNCONFIRMED','java_heap_max_mib':640,'build_java_runtime':'ISOLATED_TEMURIN_17.0.21.1','public_expo_config_sha256':'801300ef4d4fd490adf1eb122d286db5faab7b74b9cd97259290c4d4ff41ede2','production_changed':False}
if apk.exists():report.update(apk_sha256=hashlib.sha256(apk.read_bytes()).hexdigest(),apk_bytes=apk.stat().st_size)
with(E/'EXACT-V11-X86-ISOLATED-JDK17-ASSEMBLY-COMPILE-RESULT.json').open('x')as f:json.dump(report,f,indent=2)
print(json.dumps(report),flush=True)
raise SystemExit(0 if code==0 and apk.exists()else 1)
