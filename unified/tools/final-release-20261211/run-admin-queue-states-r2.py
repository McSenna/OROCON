"""Bounded mounted UI checks; no browser/provider/production requests."""
from pathlib import Path
import ast,ctypes,json,os,subprocess,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[2];O=B/'docs/verification/final-admin-queue-states-20261211-r2';O.mkdir(exist_ok=False)
tree=ast.parse((B/'tools/run-full-client-regression.py').read_text(encoding='utf-8'))
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,ast.ClassDef)and n.name in ['Basic','IO','Limits','Memory']],type_ignores=[]),'<bounded-job>','exec'))
k=ctypes.WinDLL('kernel32',use_last_error=True);k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE;k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
def memory():
 m=Memory();m.length=ctypes.sizeof(m);assert k.GlobalMemoryStatusEx(ctypes.byref(m));return m.available
assert memory()>=256*1024**2,'HOST_MEMORY_ADMISSION'
env={key:value for key,value in os.environ.items()if not key.startswith(('OROCONNECT_','EXPO_','EAS_','VITE_','AWS_'))and key!='NODE_OPTIONS'}
env.update(CI='1',NODE_OPTIONS='--require "'+(B/'tools/tests/forbid-test-network.cjs').as_posix()+'"',ORO_TEST_NETWORK_AUDIT_FILE=str(O/'NETWORK.jsonl'))
files=['src/pages/RegistrationIntakeReview.test.jsx','src/pages/BasicRegistrationReview.race.test.jsx','src/pages/RegistrationIntakeQueue.test.jsx']
job=k.CreateJobObjectW(None,None);limits=Limits();limits.basic.flags=0x2000|0x200|0x10;limits.basic.affinity=1;limits.job_memory=512*1024**2;assert k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits))
code=None;reason=None;began=time.monotonic();pressure=0
try:
 with(O/'TEST.log').open('xb')as log:
  p=subprocess.Popen(['C:/Program Files/nodejs/node.exe','--max-old-space-size=192','node_modules/vitest/vitest.mjs','run','--maxWorkers=1','--no-file-parallelism','--reporter=json','--outputFile='+str(O/'vitest.json'),*files],cwd=B/'frontend',env=env,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)));resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(p._handle)))==0
  print('MOUNTED_QUEUE_AND_MANUAL_REVIEW_REGRESSION_STARTED_NETWORK_BLOCKED',flush=True)
  while p.poll()is None:
   pressure=pressure+1 if memory()<128*1024**2 else 0
   if pressure>=5 or time.monotonic()-began>150:reason='RESOURCE_OR_DEADLINE_STOP';break
   time.sleep(1)
  code=p.poll()
finally:k.CloseHandle(job)
result={'status':'PASS'if code==0 else'STOP_PRESERVE','exit_code':code,'safe_stop':reason,'production_changed':False,'actual_native_basic_runtime':False}
if(O/'vitest.json').is_file():
 v=json.loads((O/'vitest.json').read_bytes());result.update(tests=v['numTotalTests'],passed=v['numPassedTests'],failed=v['numFailedTests'])
 assert len(v['testResults'])==len(files) and v['numTotalTests']>0 and v['numPendingTests']==0
(O/'RESULT.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result));raise SystemExit(0 if result['status']=='PASS' else 1)
