"""Sequential isolated browser/compile checks within one bounded Windows job."""
from pathlib import Path
import ctypes,hashlib,json,os,subprocess,sys,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[1]
profiles={'dialogs':('r23',['residents,announcements,complaints','dialog-review']),'visual':('r18',[]),'empty':('r14',['dashboard,reports','empty-report']),
 'print':('r15',['dashboard,reports','print-report']),'tones':('r19',['dashboard,documents,finance,reports','coherent-review']),'tone-followup':('r20',['dashboard,documents,finance,reports','coherent-review']),
 'empty-mobile-followup':('r21',['reports','empty-report'])}
assert len(sys.argv)==2 and sys.argv[1]in profiles,'NAMED_REDESIGN_CHECK_REQUIRED'
profile=sys.argv[1];attempt,args=profiles[profile]
D=B/'docs/verification/admin-complete-visual-20261209'
receipt=D/(attempt+'-BOUNDED-RESULT.json');log=D/(attempt+'-BOUNDED.log')
assert not receipt.exists()and not log.exists()and not(D/attempt).exists(),'PRESERVE_PREVIOUS_REDESIGN_CHECK'
command=['C:/Program Files/nodejs/node.exe','--max-old-space-size='+('384'if profile=='tones'else'192'),str(B/'tools/visual-admin-dialog-acceptance.cjs'),attempt]
command+=args if args else [','.join(['dashboard','documents','types','residents','appointments','settings','appointmentAnnouncements','officials','announcements','complaints','notifications','ocr','verification','queue','intake','scheduled','activity','finance','reports']),'coherent-review']
if profile in ['empty','print','tone-followup','empty-mobile-followup','dialogs']:command+=['--reuse-r19']
elif profile=='visual':command+=['--reuse-r13']
if profile=='empty-mobile-followup':command+=['--mobile-only']
class Basic(ctypes.Structure):_fields_=[('process',ctypes.c_longlong),('job',ctypes.c_longlong),('flags',wintypes.DWORD),('min',ctypes.c_size_t),('max',ctypes.c_size_t),('active',wintypes.DWORD),('affinity',ctypes.c_size_t),('priority',wintypes.DWORD),('scheduling',wintypes.DWORD)]
class IO(ctypes.Structure):_fields_=[(n,ctypes.c_ulonglong)for n in ['r','w','o','rb','wb','ob']]
class Limits(ctypes.Structure):_fields_=[('basic',Basic),('io',IO),('process_memory',ctypes.c_size_t),('job_memory',ctypes.c_size_t),('peak_process',ctypes.c_size_t),('peak_job',ctypes.c_size_t)]
class Memory(ctypes.Structure):_fields_=[('length',wintypes.DWORD),('load',wintypes.DWORD)]+[(n,ctypes.c_ulonglong)for n in ['total','available','page_total','page_available','virtual_total','virtual_available','extended']]
k=ctypes.WinDLL('kernel32',use_last_error=True)
k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD]
k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
def available():
 v=Memory();v.length=ctypes.sizeof(v);assert k.GlobalMemoryStatusEx(ctypes.byref(v));return v.available
assert available()>=256*1024**2,'BROWSER_HOST_RESERVE_REQUIRED_NO_LAUNCH'
env=dict(os.environ)
for key in list(env):
 if key.startswith(('EXPO_PUBLIC_','OROCONNECT_','VITE_','AWS_','EAS_'))or key in ['NODE_OPTIONS','EXPO_TOKEN']:env.pop(key,None)
job=k.CreateJobObjectW(None,None);limits=Limits();limits.basic.flags=0x2000|0x200|0x10;limits.basic.affinity=1;limits.job_memory=768*1024**2
assert job and k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits))
began=time.monotonic();reason=None;code=None;lowest=available();pressure=0
try:
 with log.open('xb')as output:
  p=subprocess.Popen(command,cwd=B,env=env,stdout=output,stderr=output,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(p._handle)))==0
  print(json.dumps({'status':'BOUNDED_ADMIN_VISUAL_STARTED','profile':profile,'attempt':attempt,'production_requests_blocked':True}),flush=True)
  while p.poll()is None:
   memory=available();lowest=min(lowest,memory);pressure=pressure+1 if memory<128*1024**2 else 0
   if pressure>=5:reason='HOST_RESERVE_LOST';break
   if time.monotonic()-began>600:reason='BROWSER_CHECK_DEADLINE';break
   time.sleep(1)
  code=p.poll()
finally:k.CloseHandle(job)
result={'status':'PASS'if code==0 else'STOP_PRESERVE','exit_code':code,'reason':reason,'seconds':round(time.monotonic()-began,1),
 'lowest_host_available_bytes':lowest,'job_memory_max_bytes':768*1024**2,'cpu_affinity_count':1,'profile':profile,'attempt':attempt,
 'production_changed':False,'native_android_runtime_tested':False,'source_pins':{p.relative_to(B).as_posix():hashlib.sha256(p.read_bytes()).hexdigest()for p in (B/'frontend/src').rglob('*')if p.is_file()and p.suffix in ['.jsx','.js','.css']}}
receipt.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8');print(json.dumps({k:v for k,v in result.items()if k!='source_pins'}),flush=True)
raise SystemExit(0 if code==0 else 1)
