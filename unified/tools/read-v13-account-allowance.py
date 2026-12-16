"""Bounded read-only account/signer/quota query. Never invokes EAS build."""
from pathlib import Path
import ast,ctypes,json,os,subprocess,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v13-20261210-r1';O=R/'ACCOUNT-SIGNER-ALLOWANCE.json';assert not O.exists()
t=ast.parse((B/'tools/run-full-client-regression.py').read_text());exec(compile(ast.Module(body=[n for n in t.body if isinstance(n,ast.ClassDef)and n.name in ['Basic','IO','Limits','Memory']],type_ignores=[]),'<fixed-job-structures>','exec'))
k=ctypes.WinDLL('kernel32',use_last_error=True);k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
job=k.CreateJobObjectW(None,None);v=Limits();v.basic.flags=0x2000|0x200|0x10;v.basic.affinity=1;v.job_memory=512*1024**2;assert k.SetInformationJobObject(job,9,ctypes.byref(v),ctypes.sizeof(v))
env=dict(os.environ);env.pop('EXPO_TOKEN',None);env.pop('NODE_OPTIONS',None)
began=time.monotonic();code=None;log=R/'ACCOUNT-READONLY.log'
try:
 with log.open('xb')as output:
  p=subprocess.Popen(['C:/Program Files/nodejs/node.exe','--max-old-space-size=192',str(R/'remote-metadata.cjs')],env=env,stdout=output,stderr=output,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(p._handle)))==0
  try:code=p.wait(timeout=75)
  except subprocess.TimeoutExpired:pass
finally:k.CloseHandle(job)
try:value=json.loads(log.read_bytes())
except ValueError:value={'status':'READONLY_METADATA_UNCONFIRMED','private_session_printed':False}
assert code==0 and value['status']=='EXPO_PROJECT_AND_SIGNER_METADATA_PASS_NO_BUILD','READONLY_METADATA_NOT_CONFIRMED_PRESERVE_LOG'
O.write_text(json.dumps(value,indent=2)+'\n')
active=[r for r in value['recent_android_builds']if r['status']not in ['FINISHED','ERRORED','CANCELED']]
print(json.dumps({'status':value['status'],'subscription':value['build_allowance'].get('subscription'),'signer_matches_preserved_apk':value['signer_matches_preserved_apk'],'active_builds':len(active),'new_builds':0,'production_changed':False,'seconds':round(time.monotonic()-began,1)}))
