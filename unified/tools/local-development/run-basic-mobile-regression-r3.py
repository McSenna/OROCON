"""One bounded actual local registration test;separate from the approved frozen v14."""
from pathlib import Path
import ast,ctypes,json,os,subprocess,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'BASIC-MOBILE-REGRESSION-RESOURCE-r3.json';log=D/'BASIC-MOBILE-REGRESSION-r3.log';assert not O.exists()and not log.exists()
tree=ast.parse((B/'tools/run-full-client-regression.py').read_text(encoding='utf-8'));exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,ast.ClassDef)and n.name in ['Basic','IO','Limits','Memory']],type_ignores=[]),'<bounded>','exec'))
k=ctypes.WinDLL('kernel32',use_last_error=True);k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE;k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
def memory():
 m=Memory();m.length=ctypes.sizeof(m);assert k.GlobalMemoryStatusEx(ctypes.byref(m));return m.available
assert memory()>=256*1024**2
env={key:value for key,value in os.environ.items()if not key.startswith(('OROCONNECT_','EXPO_PUBLIC_','AWS_','EAS_','VITE_'))and key not in ['NODE_OPTIONS','EXPO_TOKEN']};env.update(CI='1',EXPO_OFFLINE='1',EXPO_NO_DOTENV='1',NODE_OPTIONS='--require '+str(B/'tools/tests/forbid-test-network.cjs'),ORO_TEST_NETWORK_AUDIT_FILE=str(D/'BASIC-MOBILE-REGRESSION-NETWORK-r3.jsonl'))
job=k.CreateJobObjectW(None,None);limit=Limits();limit.basic.flags=0x2000|0x200|0x10;limit.basic.affinity=1;limit.job_memory=512*1024**2;assert k.SetInformationJobObject(job,9,ctypes.byref(limit),ctypes.sizeof(limit))
began=time.monotonic();code=None;stop=None;pressure=0
try:
 with log.open('xb')as stream:
  p=subprocess.Popen(['C:/Program Files/nodejs/node.exe','--max-old-space-size=192','--test','--test-concurrency=1','tests/basicManualRegistration.test.cjs','tests/module01aIntegration.test.cjs','tests/module01aFetchReceiver.test.cjs','tests/registrationCompletionRecovery.test.cjs','tests/registrationGenuineRuntime.test.cjs','tests/registrationStatus.test.cjs','tests/registrationIntakeCaptureScreens.test.cjs'],cwd=B/'mobile',env=env,stdout=stream,stderr=stream,creationflags=subprocess.CREATE_NO_WINDOW|4);assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(p._handle)))==0
  print('ACTUAL_FICTIONAL_BASIC_REGISTRATION_STARTED_NO_PRODUCTION',flush=True)
  while p.poll()is None:
   pressure=pressure+1 if memory()<128*1024**2 else 0
   if pressure>=5:stop='HOST_RESERVE_LOST';break
   if time.monotonic()-began>240:stop='LOCAL_REGISTRATION_DEADLINE';break
   time.sleep(1)
  code=p.poll()
finally:k.CloseHandle(job)
result={'status':'PASS'if code==0 else'STOP_PRESERVE','exit_code':code,'safe_stop':stop,'seconds':round(time.monotonic()-began,1),'native_or_real_email_tested':False,'production_changed':False};O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result));raise SystemExit(0 if code==0 else 1)
