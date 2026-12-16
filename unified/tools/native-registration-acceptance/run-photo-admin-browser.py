"""One bounded local browser; no production,mail,SMS or cloud build."""
from pathlib import Path
import ast,ctypes,importlib.util,json,os,subprocess,sys,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[2];T=Path(__file__).resolve().parent
s=importlib.util.spec_from_file_location('private_local',B/'tools/local-development/local-test-access.py');a=importlib.util.module_from_spec(s);s.loader.exec_module(a);root,_,_=a.context()
d=root/'manual-photo-local';revision='r1'
protocol=sys.argv[1:]==['--protocol-only-ws']
if protocol:
 prior=json.loads((B/'docs/verification/manual-photo-admin-browser-20261211-r3/RESULT.json').read_bytes());assert prior['one_fictional_rejection_posts']==0 and prior['safe_stop']=='BROWSER_PROTOCOL_TIMEOUT_NETWORK_ENABLE';revision='protocol-only-ws'
elif sys.argv[1:]in[['--after-devtools-readiness-correction'],['--chrome-protocol-diagnostic']]:
 prior=json.loads((B/'docs/verification/manual-photo-admin-browser-20261211-r1/RESULT.json').read_bytes());assert prior['status']=='STOP_PRESERVE_NO_RETRY'and prior['one_fictional_rejection_posts']==0
 revision='r2'
 if sys.argv[1:]==['--chrome-protocol-diagnostic']:
  prior=json.loads((B/'docs/verification/manual-photo-admin-browser-20261211-r2/RESULT.json').read_bytes());assert prior['one_fictional_rejection_posts']==0 and prior['safe_stop']=='BROWSER_PROTOCOL_TIMEOUT';revision='r3'
else:assert sys.argv[1:]==[]
result=d/('BROWSER-OWNER-RESULT.json'if revision=='r1'else'BROWSER-OWNER-RESULT-'+revision+'.json');assert not result.exists(),'PRESERVE_BROWSER_RUN'
tree=ast.parse((B/'tools/run-full-client-regression.py').read_text());exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,ast.ClassDef)and n.name in ['Basic','IO','Limits','Memory']],type_ignores=[]),'<bounded-job>','exec'))
k=ctypes.WinDLL('kernel32',use_last_error=True);k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE;k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
def free():
 m=Memory();m.length=ctypes.sizeof(m);assert k.GlobalMemoryStatusEx(ctypes.byref(m));return m.available
assert free()>=256*1024**2,'BROWSER_MEMORY_RESERVE_REQUIRED'
job=k.CreateJobObjectW(None,None);limit=Limits();limit.basic.flags=0x2000|0x200|0x10;limit.basic.affinity=1;limit.job_memory=768*1024**2;assert k.SetInformationJobObject(job,9,ctypes.byref(limit),ctypes.sizeof(limit))
start=time.monotonic();low=free();pressure=0;code=None;stop=None
try:
 with(d/('BROWSER.PRIVATE.log'if revision=='r1'else'BROWSER-'+revision+'.PRIVATE.log')).open('xb')as log:
  child=subprocess.Popen(['C:/Program Files/nodejs/node.exe','--max-old-space-size=128',str(T/('photo-browser-protocol.cjs'if protocol else'photo-admin-browser.cjs')),str(root),revision],cwd=B,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW|4)
  if not k.AssignProcessToJobObject(job,wintypes.HANDLE(int(child._handle))):child.kill();raise RuntimeError('OWNED_BROWSER_JOB_REQUIRED')
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(child._handle)))==0
  print('EXISTING_LOCAL_ADMIN_PHOTO_BROWSER_STARTED',flush=True)
  while child.poll()is None:
   available=free();low=min(low,available);pressure=pressure+1 if available<128*1024**2 else 0
   if pressure>=5:stop='HOST_MEMORY_RESERVE_LOST';break
   if time.monotonic()-start>150:stop='BROWSER_DEADLINE';break
   time.sleep(1)
  code=child.poll()
finally:k.CloseHandle(job)
value=dict(status='PASS'if code==0 else'STOP_PRESERVE',exit_code=code,safe_stop=stop,lowest_available_bytes=low,production_changed=False,native_android_tested=False)
result.write_text(json.dumps(value));print(json.dumps(value));raise SystemExit(0 if code==0 else 1)
