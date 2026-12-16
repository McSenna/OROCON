"""One quiet-host localhost resume;preserve fictional records,accounts and guards."""
from pathlib import Path
import ctypes,http.client,json,os,subprocess,sys,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'LOCALHOST-POST-V13-R2-SUBMISSION-RESUME.json';A=O.with_name('LOCALHOST-POST-V13-R2-RESUME-ATTEMPT.json')
assert not O.exists()and not A.exists(),'PRESERVE_LOCAL_RESUME_ATTEMPT'
state=json.loads((D/'LOCAL-SERVICES.json').read_bytes());assert state['status']=='LOCAL_SERVICES_CLOSED_PRESERVE'and state['safe_reason']=='HOST_MEMORY_RESERVE_LOST'
root=Path(state['private_root']);assert root.parent==Path(os.environ['TEMP'])and root.name=='oroconnect-unified-local-7e54f43fd73875f0'and root.resolve()==root and not root.is_junction()
c=json.loads((root/'configuration.json').read_bytes());assert c['environment']=='isolated-development'and c['production_enabled']is False and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake'and c['db_host']=='127.0.0.1'and c['db_port']==33975
assert'init-file='not in(root/'my-resume-r2.ini').read_text()and not(root/'STOP').exists()
class Memory(ctypes.Structure):_fields_=[('length',wintypes.DWORD),('load',wintypes.DWORD)]+[(n,ctypes.c_ulonglong)for n in ['total','available','page_total','page_available','virtual_total','virtual_available','extended']]
quiet=0;end=time.monotonic()+30;available=0
while time.monotonic()<end:
 m=Memory();m.length=ctypes.sizeof(m);assert ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(m));available=m.available
 quiet=quiet+1 if available>=512*1024**2 and m.page_available>=2*1024**3 else 0
 if quiet>=5:break
 time.sleep(1)
if quiet<5:
 result={'status':'LOCALHOST_REMAINS_PRESERVED_QUIET_MEMORY_REQUIRED','available_host_bytes':available,'required_available_bytes':512*1024**2,'services_started':False,'database_reset':False,'production_changed':False}
 O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result));raise SystemExit(1)
with A.open('x')as f:json.dump({'status':'ONE_LOCALHOST_RESUME_ATTEMPT','database_reset':False,'automatic_retry':False},f)
p=subprocess.run([sys.executable,'-I','-S','-B',str(Path(__file__).with_name('serve-localhost.py')),'--start'],capture_output=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW);assert p.returncode==0,'LOCAL_START_STOP_PRESERVE'
def get(port,path):
 c=http.client.HTTPConnection('127.0.0.1',port,timeout=3);c.request('GET',path);r=c.getresponse();raw=r.read(1048577);c.close();assert len(raw)<=1048576;return r.status,raw
ready=False;end=time.monotonic()+35
while time.monotonic()<end:
 try:
  me,_=get(33939,'/api/index.php/me');page,_=get(33940,'/login')
  if me==401 and page==200:ready=True;break
 except OSError:pass
 time.sleep(.5)
result={'status':'LOCALHOST_PRESERVED_ADMIN_API_READY'if ready else'LOCALHOST_READY_UNCONFIRMED_PRESERVE_NO_RETRY','anonymous_me_status':me if ready else None,'admin_page_status':page if ready else None,'quiet_host_seconds':quiet,'available_before_start':available,'services_started':True,'original_fictional_accounts_and_database_preserved':True,'database_reset':False,'production_changed':False,'real_email_model_biometric_calls':0,'automatic_restart_added':False}
O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result));raise SystemExit(0 if ready else 1)
