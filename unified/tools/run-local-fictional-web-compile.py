"""One bounded localhost-only compile;no official build,cloud or deployment."""
from pathlib import Path
import ast,ctypes,json,os,subprocess,sys,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[1];D=B/'docs/verification/local-development-20261210'
assert sys.argv[1:] in [[],['--r4-layout'],['--r5-layout']]
revision='r5'if sys.argv[1:]==['--r5-layout']else'r4'if sys.argv[1:]else'r3'
O=D/('LOCAL-FICTIONAL-IDENTITY-COMPILE-BOUND-'+revision+'.json');assert not O.exists()
tree=ast.parse((B/'tools/run-full-client-regression.py').read_text(encoding='utf-8'));exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,ast.ClassDef)and n.name in ['Basic','IO','Limits','Memory']],type_ignores=[]),'<bounded>','exec'))
k=ctypes.WinDLL('kernel32',use_last_error=True);k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE;k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
def available():
 m=Memory();m.length=ctypes.sizeof(m);assert k.GlobalMemoryStatusEx(ctypes.byref(m));return m.available
assert available()>=256*1024**2,'COMPILE_MEMORY_ADMISSION_REQUIRED'
env={k:v for k,v in os.environ.items()if not k.startswith(('VITE_','OROCONNECT_','AWS_','EAS_','EXPO_'))and k not in ['NODE_OPTIONS']}
job=k.CreateJobObjectW(None,None);limit=Limits();limit.basic.flags=0x2000|0x200|0x10;limit.basic.affinity=1;limit.job_memory=768*1024**2;assert k.SetInformationJobObject(job,9,ctypes.byref(limit),ctypes.sizeof(limit))
began=time.monotonic();lowest=available();pressure=0;stop=None;code=None
try:
 with(D/('LOCAL-FICTIONAL-IDENTITY-COMPILE-'+revision+'.log')).open('xb')as log:
  p=subprocess.Popen(['C:/Program Files/nodejs/node.exe','--max-old-space-size=256',str(B/'tools/build-consolidated-local-website.cjs'),'--local-inspection','--fictional-identity-'+revision],cwd=B,env=env,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(p._handle)))==0
  print('FICTIONAL_LOCALHOST_ONLY_WEB_COMPILE_STARTED_NO_DEPLOYMENT',flush=True)
  while p.poll()is None:
   free=available();lowest=min(lowest,free);pressure=pressure+1 if free<128*1024**2 else 0
   if pressure>=5:stop='HOST_MEMORY_RESERVE_LOST';break
   if time.monotonic()-began>180:stop='LOCAL_COMPILE_DEADLINE';break
   time.sleep(1)
  code=p.poll()
finally:k.CloseHandle(job)
result={'status':'PASS'if code==0 else'STOP_PRESERVE','exit_code':code,'safe_stop':stop,'seconds':round(time.monotonic()-began,1),'lowest_available_host_bytes':lowest,'job_memory_max_bytes':limit.job_memory,'production_changed':False,'backend_policy_changed':False,'cloud_builds':0}
O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result));raise SystemExit(0 if code==0 else 1)
