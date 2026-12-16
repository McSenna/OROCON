"""One owned Chrome process tree, fixed fictional localhost read scope."""
from pathlib import Path
import ast,ctypes,json,os,subprocess,sys,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[1];O=B/'docs/verification/resident-service-history-links-20261211';assert not(O/'BROWSER-RESOURCE-r2.json').exists()
assert json.loads((O/'HTTP-RESULT.json').read_bytes())['status']=='ACTUAL_LOCAL_RESIDENT_USAGE_HTTP_DB_PASS'
root=Path(os.environ['LOCALAPPDATA'])/'Temp/oroconnect-unified-local-7e54f43fd73875f0';handoff=root/'resident-service-history-links-browser-r2/AUTH-HANDOFF.PRIVATE.json';assert handoff.is_file() and not handoff.is_symlink()
tree=ast.parse((B/'tools/run-full-client-regression.py').read_text(encoding='utf-8'));exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,ast.ClassDef) and n.name in ['Basic','IO','Limits','Memory']],type_ignores=[]),'<owned-types>','exec'))
k=ctypes.WinDLL('kernel32',use_last_error=True);k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE;k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
def memory():
 m=Memory();m.length=ctypes.sizeof(m);assert k.GlobalMemoryStatusEx(ctypes.byref(m));return m.available
assert memory()>=256*1024**2,'HOST_MEMORY_ADMISSION'
job=k.CreateJobObjectW(None,None);limit=Limits();limit.basic.flags=0x2000|0x200|0x10;limit.basic.affinity=1;limit.job_memory=768*1024**2;assert k.SetInformationJobObject(job,9,ctypes.byref(limit),ctypes.sizeof(limit))
code=None;reason=None;began=time.monotonic();pressure=0
try:
 with(O/'BROWSER-r2.log').open('xb') as log:
  p=subprocess.Popen(['C:/Program Files/nodejs/node.exe','--max-old-space-size=128',str(B/'tools/visual-resident-service-links-r2.cjs'),str(handoff)],cwd=B,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)));resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(p._handle)))==0
  print('FIXED_FICTIONAL_COMPILED_HISTORY_BROWSER_STARTED',flush=True)
  while p.poll()is None:
   pressure=pressure+1 if memory()<128*1024**2 else 0
   if pressure>=5 or time.monotonic()-began>180:reason='RESOURCE_OR_DEADLINE_STOP';break
   time.sleep(1)
  code=p.poll()
finally:
 k.CloseHandle(job)
 if handoff.exists():handoff.unlink()
r={'status':'PASS' if code==0 else 'STOP_PRESERVE','exit_code':code,'safe_stop':reason,'seconds':round(time.monotonic()-began,1),'private_handoff_deleted':not handoff.exists(),'production_changed':False,'browser_writes':0}
(O/'BROWSER-RESOURCE-r2.json').write_text(json.dumps(r,indent=2)+'\n');print(json.dumps(r));raise SystemExit(0 if code==0 else 1)
