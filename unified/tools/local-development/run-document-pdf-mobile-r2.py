"""Bound the actual-screenÃ¢â€ â€™local-API check;never permit production dispatch."""
from pathlib import Path
import ast,ctypes,json,os,subprocess,sys,time
from ctypes import wintypes
assert sys.argv[1:]in [[],['--document-only'],['--document-platform-correction-r2'],['--document-fee-contract-correction-r3'],['--document-isolation-r4'],['--v14-readiness-r5'],['--v14-policy-window-r6']],'KNOWN_SCREEN_CHECK_REQUIRED'
document_only=bool(sys.argv[1:]);revision='r4'if sys.argv[1:]==['--document-isolation-r4']else'r3'if sys.argv[1:]==['--document-fee-contract-correction-r3']else'r2'if sys.argv[1:]==['--document-platform-correction-r2']else'r1';name='PDF-MOBILE-SCREEN-CORRECTED-HTTP-'+revision if document_only else'MOBILE-SCREEN-HTTP-r1'
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/(name+'-RESOURCE.json');log=D/(name+'-SANITIZED.log')
if '--v14-readiness-r5'in sys.argv:name='PDF-MOBILE-SCREEN-CORRECTED-HTTP-r5';O=D/(name+'-RESOURCE.json');log=D/(name+'-SANITIZED.log')
if '--v14-policy-window-r6'in sys.argv:name='PDF-MOBILE-SCREEN-CORRECTED-HTTP-r6';O=D/(name+'-RESOURCE.json');log=D/(name+'-SANITIZED.log')
assert not O.exists()and not log.exists()and not(D/(name+'.json')).exists(),'PRESERVE_ACTUAL_SCREEN_ATTEMPT'
# Reuse only the four fixed Win32 structure declarations,not a runner entry point.
tree=ast.parse((B/'tools/run-full-client-regression.py').read_text(encoding='utf-8'))
nodes=[n for n in tree.body if isinstance(n,ast.ClassDef)and n.name in ['Basic','IO','Limits','Memory']];assert len(nodes)==4
exec(compile(ast.Module(body=nodes,type_ignores=[]),'<fixed-job-structures>','exec'))
k=ctypes.WinDLL('kernel32',use_last_error=True);k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
def memory():
 m=Memory();m.length=ctypes.sizeof(m);assert k.GlobalMemoryStatusEx(ctypes.byref(m));return m.available
assert memory()>=256*1024**2,'ACTUAL_SCREEN_MEMORY_ADMISSION_REQUIRED'
job=k.CreateJobObjectW(None,None);limit=Limits();limit.basic.flags=0x2000|0x200|0x10;limit.basic.affinity=1;limit.job_memory=512*1024**2
assert job and k.SetInformationJobObject(job,9,ctypes.byref(limit),ctypes.sizeof(limit))
env=dict(os.environ)
for key in list(env):
 if key.startswith(('OROCONNECT_','EXPO_PUBLIC_','VITE_','AWS_','EAS_'))or key in ['NODE_OPTIONS','EXPO_TOKEN']:env.pop(key,None)
env.update(CI='1',EXPO_NO_DOTENV='1',EXPO_OFFLINE='1',EXPO_NO_TELEMETRY='1')
began=time.monotonic();lowest=memory();pressure=0;code=None;reason=None
try:
 with log.open('xb')as output:
  p=subprocess.Popen(['C:/Program Files/nodejs/node.exe','--max-old-space-size=192',str(Path(__file__).with_name('check-document-pdf-mobile-r2.cjs')),*sys.argv[1:]],cwd=B/'mobile',env=env,stdout=output,stderr=output,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(p._handle)))==0
  print('ACTUAL_MOBILE_SCREEN_LOCAL_HTTP_CHECK_STARTED_ONE_CPU_512MIB_NO_PRODUCTION',flush=True)
  while p.poll()is None:
   available=memory();lowest=min(lowest,available);pressure=pressure+1 if available<128*1024**2 else 0
   if pressure>=5:reason='HOST_RESERVE_LOST';break
   if time.monotonic()-began>150:reason='ACTUAL_SCREEN_CHECK_DEADLINE';break
   time.sleep(1)
  code=p.poll()
finally:k.CloseHandle(job)
report={'status':'PASS'if code==0 else'STOP_PRESERVE','exit_code':code,'safe_stop':reason,'seconds':round(time.monotonic()-began,1),'lowest_host_available_bytes':lowest,'job_memory_max_bytes':512*1024**2,'cpu_affinity_count':1,'production_changed':False,'native_runtime_tested':False}
O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps(report));raise SystemExit(0 if code==0 else 1)
