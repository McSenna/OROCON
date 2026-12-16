"""One quiet-host resume of the preserved local environment,then public health checks.
No init script,seed,DB reset,production access,provider request or automatic restart.
"""
from pathlib import Path
import ctypes,hashlib,http.client,json,os,subprocess,sys,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'LOCALHOST-POST-V12-SUBMISSION-RESUME.json'
assert not O.exists(),'PRESERVE_PREVIOUS_LOCALHOST_RESUME'
state=json.loads((D/'LOCAL-SERVICES.json').read_bytes())
assert state['status']=='LOCAL_SERVICES_CLOSED_PRESERVE'and state['safe_reason']=='HOST_MEMORY_RESERVE_LOST','KNOWN_LOCAL_MEMORY_STOP_REQUIRED'
root=Path(state['private_root']);assert root.parent==Path(os.environ['TEMP'])and root.name=='oroconnect-unified-local-7e54f43fd73875f0'and root.resolve()==root and not root.is_junction(),'PRIVATE_LOCAL_ROOT_REQUIRED'
config=json.loads((root/'configuration.json').read_bytes())
assert config['environment']=='isolated-development'and config['production_enabled']is False and config['provider_dispatch_enabled']is False and config['mail_transport']=='fake'and config['db_host']=='127.0.0.1'and config['db_port']==33975,'ISOLATED_FICTIONAL_DATABASE_REQUIRED'
assert'init-file='not in(root/'my-resume-r2.ini').read_text()and not(root/'STOP').exists(),'NO_DATABASE_RESET_OR_STOP_OVERRIDE'
class Memory(ctypes.Structure):_fields_=[('length',wintypes.DWORD),('load',wintypes.DWORD)]+[(n,ctypes.c_ulonglong)for n in ['total','available','page_total','page_available','virtual_total','virtual_available','extended']]
quiet=0;end=time.monotonic()+30;available=0
while time.monotonic()<end:
 m=Memory();m.length=ctypes.sizeof(m);assert ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(m));available=m.available
 quiet=quiet+1 if available>=384*1024**2 and m.page_available>=2*1024**3 else 0
 if quiet>=5:break
 time.sleep(1)
assert quiet>=5,'LOCALHOST_QUIET_MEMORY_ADMISSION_REQUIRED_NO_START'
started=subprocess.run([sys.executable,'-I','-S','-B',str(Path(__file__).with_name('serve-localhost.py')),'--start'],capture_output=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW)
assert started.returncode==0,'LOCALHOST_RESUME_STOP_PRESERVE'
def get(port,route):
 c=http.client.HTTPConnection('127.0.0.1',port,timeout=5);c.request('GET',route,headers={'Accept':'application/json'});r=c.getresponse();raw=r.read(2*1024**2);c.close();return r.status,raw
deadline=time.monotonic()+35;ready=False
while time.monotonic()<deadline:
 try:
  api,raw=get(33939,'/api/index.php/me');page,index=get(33940,'/login')
  if api==401 and page==200:ready=True;break
 except OSError:pass
 time.sleep(.5)
assert ready,'LOCALHOST_READINESS_UNCONFIRMED_NO_RETRY'
csrf,raw=get(33939,'/api/index.php/csrf-token');assert csrf==200 and isinstance(json.loads(raw).get('data',{}).get('csrf_token'),str)
selected=json.loads((D/'LOCAL-ADMIN-ASSETS.json').read_bytes());compiled=json.loads((B/selected['receipt']).read_bytes())
assert hashlib.sha256((B/selected['receipt']).read_bytes()).hexdigest()==selected['receipt_sha256']and hashlib.sha256(index).hexdigest()==compiled['index_sha256']
for asset in compiled['assets']:
 code,raw=get(33940,asset['route']);assert code==200 and hashlib.sha256(raw).hexdigest()==asset['sha256']
result={'status':'PRESERVED_LOCALHOST_ADMIN_API_DATABASE_READY','admin_url':'http://127.0.0.1:33940/login','anonymous_me_status':api,'csrf_status':csrf,'compiled_assets_match':True,'quiet_host_seconds':quiet,'available_before_start':available,'original_fictional_accounts_and_records_preserved':True,'database_reset':False,'production_changed':False,'real_email_model_biometric_calls':0,'automatic_restart_added':False}
with O.open('x',encoding='utf-8')as f:json.dump(result,f,indent=2)
print(json.dumps(result))
