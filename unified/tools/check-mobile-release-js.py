"""One bounded local Metro/Hermes export; no APK, signing, EAS or app requests."""
from pathlib import Path
import ctypes,hashlib,json,os,subprocess,time,sys
from ctypes import wintypes
B=Path(__file__).resolve().parents[1];M=B/'mobile';E=B/'docs/verification/android-runtime-crash-20261209'
continuation=sys.argv[1:]==['--after-linked-root-correction']
nested=sys.argv[1:]==['--after-nested-dependency-correction']
assert not sys.argv[1:]or continuation or nested,'EXACT_LOCAL_JS_CHECK_MODE_REQUIRED'
if continuation:
 assert 'Unable to resolve module expo' in (E/'NAVIGATION7-RELEASE-JS-CHECK.log').read_text(encoding='utf-8',errors='replace')
label='NAVIGATION7-RELEASE-JS-LINKED-ROOT-CHECK'if continuation else'NAVIGATION7-RELEASE-JS-CHECK'
if nested:
 assert 'Unable to resolve module semver/functions/satisfies' in (E/'NAVIGATION7-RELEASE-JS-LINKED-ROOT-CHECK.log').read_text(encoding='utf-8',errors='replace')
 label='NAVIGATION7-RELEASE-JS-NESTED-DEPENDENCY-CHECK'
log=E/(label+'.log');out=M/('.build-private/'+label.lower())
assert not log.exists()and not out.exists(),'PRESERVE_EXISTING_JS_CHECK'
env=dict(os.environ)
for k in list(env):
 if k.startswith(('EXPO_PUBLIC_','OROCONNECT_'))or k in {'EXPO_TOKEN','EAS_BUILD','EAS_BUILD_PROFILE','NODE_OPTIONS'}:env.pop(k,None)
pin=hashlib.sha256((M/'package-lock.json').read_bytes()).hexdigest()
env.update(EXPO_NO_DOTENV='1',EXPO_NO_TELEMETRY='1',EXPO_OFFLINE='1',CI='1',NODE_OPTIONS='--max-old-space-size=384',
 OROCONNECT_OFFICIAL_RELEASE_BUILD='1',EAS_BUILD_PROFILE='consolidated-release',OROCONNECT_RELEASE_VERSION_CODE='11',
 EXPO_PUBLIC_REGISTRATION_MODE='official-release',EXPO_PUBLIC_RELEASE_APPROVAL_SHA256=pin,
 EXPO_PUBLIC_UNIFIED_API_BASE='https://oroconnect.tech/api/index.php',EXPO_PUBLIC_RELEASE_SCOPE='core-services-kyc-disabled')
class Basic(ctypes.Structure):
 _fields_=[('per_process',ctypes.c_longlong),('per_job',ctypes.c_longlong),('flags',wintypes.DWORD),('min_working',ctypes.c_size_t),('max_working',ctypes.c_size_t),('active',wintypes.DWORD),('affinity',ctypes.c_size_t),('priority',wintypes.DWORD),('scheduling',wintypes.DWORD)]
class IO(ctypes.Structure):_fields_=[(n,ctypes.c_ulonglong)for n in ['read_ops','write_ops','other_ops','read_bytes','write_bytes','other_bytes']]
class Limits(ctypes.Structure):_fields_=[('basic',Basic),('io',IO),('process_memory',ctypes.c_size_t),('job_memory',ctypes.c_size_t),('peak_process',ctypes.c_size_t),('peak_job',ctypes.c_size_t)]
k=ctypes.WinDLL('kernel32',use_last_error=True)
k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.SetInformationJobObject.restype=wintypes.BOOL
k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.AssignProcessToJobObject.restype=wintypes.BOOL
k.CloseHandle.argtypes=[wintypes.HANDLE];k.CloseHandle.restype=wintypes.BOOL
job=k.CreateJobObjectW(None,None);limits=Limits();limits.basic.flags=0x2000|0x200;limits.job_memory=1024**3
assert job and k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits))
began=time.monotonic();code=None;timed=False
try:
 with log.open('xb')as f:
  p=subprocess.Popen(['C:/Program Files/nodejs/node.exe','--max-old-space-size=384',str(M/'node_modules/expo/bin/cli'),'export','--platform','android','--output-dir',str(out),'--max-workers','1'],cwd=M,env=env,stdout=f,stderr=f,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];resume.restype=ctypes.c_long;assert resume(wintypes.HANDLE(int(p._handle)))==0
  print('LOCAL_METRO_HERMES_EXPORT_STARTED_1GIB_BOUND_NO_APK_NO_EAS',flush=True)
  try:code=p.wait(timeout=300)
  except subprocess.TimeoutExpired:timed=True
finally:k.CloseHandle(job)
files=[]
if out.exists():
 for file in out.rglob('*'):
  if file.is_file():files.append({'path':file.relative_to(out).as_posix(),'bytes':file.stat().st_size,'sha256':hashlib.sha256(file.read_bytes()).hexdigest()})
report={'status':'LOCAL_RELEASE_JS_EXPORT_PASS_NATIVE_RUNTIME_PENDING'if code==0 else'LOCAL_RELEASE_JS_EXPORT_STOP_PRESERVE','exit_code':code,'timed_out':timed,'seconds':round(time.monotonic()-began,1),'job_memory_max_bytes':1024**3,'metro_workers':1,'files':files,'pin_purpose':'PUBLIC_LOCAL_DEPENDENCY_BINDING_NOT_BUILD_OR_INSTITUTIONAL_APPROVAL','apk_built':False,'eas_builds':0,'signing_material_read':False,'application_started':False,'production_requests':0,'production_changed':False,'physical_crash_root_cause':'UNCONFIRMED'}
with(E/(label+'-RESULT.json')).open('x')as f:json.dump(report,f,indent=2)
print(json.dumps({k:v for k,v in report.items()if k!='files'}),flush=True)
raise SystemExit(0 if code==0 else 1)
