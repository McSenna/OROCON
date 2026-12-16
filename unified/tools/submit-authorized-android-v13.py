"""Execute the approved sealed operator once, in an owned bounded process job."""
from pathlib import Path
import ast,ctypes,hashlib,json,os,subprocess,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v13-20261210-r1'
REVIEW='4ae4f7bee156734ec582ee22e8c4c0efa86f27098413a4d8bc5972b28d8292e0'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert sha(R/'REVIEW-SHA256SUMS.txt')==REVIEW
assert sha(R/'start-build.cjs')=='c7bb175950bd00782cd6f142bb409875e364e40c778c2c3e8344346c048c2cf7'
assert not any((R/n).exists()for n in ['BUILD-ATTEMPT.json','BUILD-SUBMISSION.json','SUBMISSION-RUNNER-ATTEMPT.json','SUBMISSION-RUNNER-RESULT.json']),'PRESERVE_EXISTING_ATTEMPT_NO_RETRY'
tree=ast.parse((B/'tools/run-full-client-regression.py').read_text())
exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,ast.ClassDef)and n.name in ['Basic','IO','Limits','Memory']],type_ignores=[]),'<bounded-structures>','exec'))
k=ctypes.WinDLL('kernel32',use_last_error=True)
k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
def available():
 m=Memory();m.length=ctypes.sizeof(m);assert k.GlobalMemoryStatusEx(ctypes.byref(m));return m.available
assert available()>=256*1024**2,'SUBMISSION_HOST_RESERVE_REQUIRED_NO_PROCESS_STARTED'
authorization={'status':'OWNER_EXPLICITLY_AUTHORIZED_ONE_FREE_VERSION13_BUILD','date':'2026-12-10','review_sha256':REVIEW,'source':'Owner explicit approval in this conversation','version_code':13,'package':'com.oroconnect.mobile','existing_project_and_original_signer_required':True,'paid_services_authorized':False,'automatic_retries_authorized':False,'production_changes_authorized':False,'publication_authorized':False,'physical_acceptance_required':True}
with(R/'OWNER-ONE-BUILD-AUTHORIZATION.json').open('x')as f:json.dump(authorization,f,indent=2)
with(R/'SUBMISSION-RUNNER-ATTEMPT.json').open('x')as f:json.dump({'status':'ONE_AUTHORIZED_OPERATOR_INVOCATION','review_sha256':REVIEW,'automatic_retry':False,'eas_request_sent_by_runner':False},f,indent=2)
env=dict(os.environ)
for name in list(env):
 if name.startswith(('OROCONNECT_','EXPO_PUBLIC_','EAS_','AWS_','VITE_'))or name in ['EXPO_TOKEN','NODE_OPTIONS']:env.pop(name,None)
env.update(NODE_OPTIONS='--max-old-space-size=384',CI='1',EXPO_NO_DOTENV='1',EXPO_NO_TELEMETRY='1',EAS_NO_UPDATE_CHECK='1')
job=k.CreateJobObjectW(None,None);limits=Limits();limits.basic.flags=0x2000|0x200|0x10;limits.basic.affinity=1;limits.job_memory=1280*1024**2
assert job and k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits))
code=None;reason=None;began=time.monotonic();lowest=available();pressure=0
try:
 with(R/'SUBMISSION-OPERATOR.log').open('xb')as output:
  p=subprocess.Popen(['C:/Program Files/nodejs/node.exe','--max-old-space-size=384',str(R/'start-build.cjs'),'--approved-review-sha256',REVIEW],cwd=R,env=env,stdout=output,stderr=output,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(p._handle)))==0
  print('AUTHORIZED_V13_SEALED_ONE_ATTEMPT_OPERATOR_STARTED_NO_PRODUCTION_CHANGE',flush=True)
  while p.poll()is None:
   current=available();lowest=min(lowest,current);pressure=pressure+1 if current<96*1024**2 else 0
   if pressure>=5:reason='SUSTAINED_HOST_RESERVE_LOST_PRESERVE_NO_RETRY';break
   if time.monotonic()-began>420:reason='OPERATOR_DEADLINE_PRESERVE_NO_RETRY';break
   time.sleep(1)
  code=p.poll()
finally:k.CloseHandle(job)
result={'status':'OPERATOR_COMPLETED_READ_SUBMISSION_RECEIPT'if code==0 else'OPERATOR_STOP_PRESERVE_NO_RETRY','exit_code':code,'safe_stop':reason,'seconds':round(time.monotonic()-began,1),'lowest_host_available_bytes':lowest,'job_memory_max_bytes':limits.job_memory,'production_changed':False,'automatic_retry':False}
with(R/'SUBMISSION-RUNNER-RESULT.json').open('x')as f:json.dump(result,f,indent=2)
print(json.dumps(result),flush=True)
if(R/'BUILD-SUBMISSION.json').exists():print((R/'BUILD-SUBMISSION.json').read_text(),flush=True)
else:print((R/'SUBMISSION-OPERATOR.log').read_text(errors='replace')[-1200:],flush=True)
raise SystemExit(0 if code==0 else 1)
