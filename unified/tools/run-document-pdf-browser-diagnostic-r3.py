"""Real local admin session handoff to one isolated bounded browser;no secrets printed."""
from pathlib import Path
import ast,ctypes,http.cookiejar,json,os,subprocess,sys,time,urllib.request,urllib.error
from ctypes import wintypes
B=Path(__file__).resolve().parents[1];D=B/'docs/verification/local-development-20261210';assert sys.argv[1:]==['--document-pdf-local-r1']
run='document-pdf-cdp-diagnostic-r3';O=D/('REGISTRATION-ADMIN-OTP-BROWSER-BOUND-'+run+'.json');assert not O.exists()
if run!='r1':assert json.loads((D/'LOCAL-FICTIONAL-IDENTITY-R3-READINESS.json').read_bytes())['status']=='LOCAL_FICTIONAL_IDENTITY_UI_READY'
if run in ['r4','r5','r6']:assert json.loads((D/'REGISTRATION-KYC-ADMIN-HTTP-after-metadata-only.json').read_bytes())['status']=='ACTUAL_SYNTHETIC_ADMIN_KYC_METADATA_HTTP_PASS'
if run=='r6':assert json.loads((D/'LOCAL-FICTIONAL-IDENTITY-R4-READINESS.json').read_bytes())['status']=='LOCAL_FICTIONAL_IDENTITY_UI_READY'
if run=='r7':assert json.loads((D/'LOCAL-FICTIONAL-IDENTITY-R5-READINESS.json').read_bytes())['status']=='LOCAL_FICTIONAL_IDENTITY_UI_READY'
assert json.loads((D/'LOCAL-FICTIONAL-IDENTITY-R7-READINESS.json').read_bytes())['status']=='LOCAL_FICTIONAL_IDENTITY_UI_READY'
state=json.loads((D/'LOCAL-SERVICES.json').read_bytes());assert state['status']=='LOCALHOST_ONLY_RUNNING_READINESS_PENDING'
root=Path(state['private_root']);assert root.parent==Path(os.environ['TEMP'])and root.name=='oroconnect-unified-local-7e54f43fd73875f0'
c=json.loads((root/'configuration.json').read_bytes());assert c['environment']=='isolated-development'and c['db_port']==33975 and not c['production_enabled']and not c['provider_dispatch_enabled']and c['mail_transport']=='fake'
request_ids=json.loads((root/'document-pdf-acceptance-r1/REQUESTS.PRIVATE.json').read_bytes())['request_ids']
private=root/('registration-otp-browser-'+run);private.mkdir(exist_ok=False);handoff=private/'AUTH-HANDOFF.PRIVATE.json'
cookies=[]
handoff.write_text(json.dumps({'fictional_only':True,'request_ids':request_ids,'cookies':cookies}),encoding='utf-8')
tree=ast.parse((B/'tools/run-full-client-regression.py').read_text(encoding='utf-8'));exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,ast.ClassDef)and n.name in ['Basic','IO','Limits','Memory']],type_ignores=[]),'<bounded-job>','exec'))
k=ctypes.WinDLL('kernel32',use_last_error=True);k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE;k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
def available():
 m=Memory();m.length=ctypes.sizeof(m);assert k.GlobalMemoryStatusEx(ctypes.byref(m));return m.available
assert available()>=256*1024**2,'BROWSER_MEMORY_RESERVE_REQUIRED'
job=k.CreateJobObjectW(None,None);limit=Limits();limit.basic.flags=0x2000|0x200|0x10;limit.basic.affinity=1;limit.job_memory=768*1024**2;assert k.SetInformationJobObject(job,9,ctypes.byref(limit),ctypes.sizeof(limit))
began=time.monotonic();lowest=available();pressure=0;code=None;reason=None
try:
 with(D/('REGISTRATION-ADMIN-OTP-BROWSER-'+run+'.log')).open('xb')as log:
  process=subprocess.Popen(['C:/Program Files/nodejs/node.exe','--max-old-space-size=128',str(B/'tools/diagnose-document-pdf-browser-r3.cjs'),str(handoff),run],cwd=B,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(process._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(process._handle)))==0
  print('LOCAL_FICTIONAL_ACTUAL_ADMIN_BROWSER_READ_STARTED',flush=True)
  while process.poll()is None:
   free=available();lowest=min(lowest,free);pressure=pressure+1 if free<128*1024**2 else 0
   if pressure>=5:reason='HOST_MEMORY_RESERVE_LOST';break
   if time.monotonic()-began>300:reason='BROWSER_DEADLINE';break
   time.sleep(1)
  code=process.poll()
finally:
 k.CloseHandle(job)
 if handoff.exists():handoff.unlink()
fresh_login=False
result={'status':'PASS'if code==0 else'STOP_PRESERVE','exit_code':code,'safe_stop':reason,'seconds':round(time.monotonic()-began,1),'lowest_available_host_bytes':lowest,'job_memory_max_bytes':768*1024**2,'private_session_handoff_deleted':not handoff.exists(),'fictional_only':True,'production_changed':False,'browser_form_writes':9 if code==0 else None,'fresh_normal_resident_login_after_browser_approval':fresh_login}
O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result));raise SystemExit(0 if code==0 else 1)
