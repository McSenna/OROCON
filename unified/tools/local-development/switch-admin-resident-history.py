"""Select a verified loopback-only fictional UI;preserve the same local database."""
from pathlib import Path
import ctypes,hashlib,http.client,json,os,subprocess,sys,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210'
assert sys.argv[1:]==['--resident-history-reviewed-local']
revision='resident-history-r1';upper=revision.upper()
O=D/('LOCAL-FICTIONAL-IDENTITY-'+upper+'-READINESS.json');assert not O.exists()
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
state_path=D/'LOCAL-SERVICES.json';state=read(state_path);root=Path(state['private_root']);assert root.parent==Path(os.environ['TEMP'])and root.name=='oroconnect-unified-local-7e54f43fd73875f0'and root.resolve()==root and not root.is_junction()
c=read(root/'configuration.json');assert c['environment']=='isolated-development'and c['production_enabled']is False and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake'and c['db_port']==33975
config_pin=sha(root/'configuration.json');account_pin=sha(root/'LOCAL-ACCOUNTS.PRIVATE.txt');assert'init-file='not in(root/'my-resume-r2.ini').read_text()
name='docs/verification/local-baseline-20261209/RESIDENT-HISTORY-LOCAL-R3-COMPILE.json';compiled=read(B/name);assert compiled['api']=='http://127.0.0.1:33939/api/index.php'and compiled['local_only_fictional_identity_interfaces']is True and compiled['identity_interface_scope']=='isolated-development'and compiled['backend_policy_activated']is False
output=(B/compiled['output_directory']).resolve();assert output.is_relative_to((B/'frontend/.build-private').resolve())and sha(output/'index.html')==compiled['index_sha256']
for asset in compiled['assets']:assert sha(output/asset['route'].lstrip('/'))==asset['sha256']
assert read(D/'RESIDENT-HISTORY-COMPILE-RESOURCE-r3.json')['status']=='PASS'
selection=D/'LOCAL-ADMIN-ASSETS.json';prior=selection.read_bytes();selected=json.loads(prior);assert selected['receipt']=='docs/verification/local-baseline-20261209/DOCUMENT-PDF-LOCAL-R2-COMPILE.json'and sha(B/selected['receipt'])==selected['receipt_sha256']
assert state['status']in ['LOCALHOST_ONLY_RUNNING_READINESS_PENDING','LOCALHOST_ONLY_READY','LOCAL_SERVICES_CLOSED_PRESERVE']
attempt=root/('fictional-identity-'+revision+'-'+time.strftime('%Y%m%dT%H%M%SZ',time.gmtime()));attempt.mkdir();(attempt/'BEFORE-LOCAL-ASSET-SELECTION.json').write_bytes(prior);(attempt/'BEFORE-LOCAL-SERVICES.json').write_bytes(state_path.read_bytes())
if state['status']!='LOCAL_SERVICES_CLOSED_PRESERVE':
 stop=root/'STOP';assert not stop.exists();stop.write_text('EXPLICIT_LOCAL_FICTIONAL_IDENTITY_UI_REFRESH_NO_RESET\n',encoding='ascii')
 end=time.monotonic()+40
 while time.monotonic()<end:
  if read(state_path)['status']=='LOCAL_SERVICES_CLOSED_PRESERVE':break
  time.sleep(.25)
 else:raise RuntimeError('OWNED_LOCAL_SHUTDOWN_UNCONFIRMED')
 stop.rename(attempt/'STOP-REQUEST.PRESERVED.txt')
else:assert state['safe_reason']in ['HOST_MEMORY_RESERVE_LOST','EXPLICIT_STOP_OR_EXPIRY']and not(root/'STOP').exists() and read(D/'RESIDENT-HISTORY-COMPILE-LOCAL-PAUSE.json')['status']=='ISOLATED_LOCAL_SERVICES_PAUSED_SAME_DATABASE'
class Memory(ctypes.Structure):_fields_=[('length',wintypes.DWORD),('load',wintypes.DWORD)]+[(n,ctypes.c_ulonglong)for n in ['total','available','page_total','page_available','virtual_total','virtual_available','extended']]
quiet=0;end=time.monotonic()+30
while time.monotonic()<end:
 m=Memory();m.length=ctypes.sizeof(m);assert ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(m));quiet=quiet+1 if m.available>=384*1024**2 and m.page_available>=2*1024**3 else 0
 if quiet>=5:break
 time.sleep(1)
assert quiet>=5,'LOCALHOST_QUIET_MEMORY_REQUIRED_PRESERVED'
selection.write_text(json.dumps({'receipt':name,'receipt_sha256':sha(B/name),'production_changed':False,'local_fictional_identity_only':True},indent=2)+'\n')
p=subprocess.run([sys.executable,'-I','-S','-B',str(Path(__file__).with_name('serve-localhost.py')),'--start'],capture_output=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW);assert p.returncode==0,'LOCAL_R3_START_STOP_PRESERVE'
def get(port,path):
 c=http.client.HTTPConnection('127.0.0.1',port,timeout=3);c.request('GET',path);r=c.getresponse();raw=r.read(2097153);c.close();assert len(raw)<=2097152;return r.status,raw
ready=False;end=time.monotonic()+35
while time.monotonic()<end:
 try:
  code,body=get(33940,'/login');me,_=get(33939,'/api/index.php/me')
  if code==200 and hashlib.sha256(body).hexdigest()==compiled['index_sha256']and me==401:ready=True;break
 except OSError:pass
 time.sleep(.5)
assert ready,'LOCAL_R3_PUBLIC_READINESS_UNCONFIRMED'
for asset in compiled['assets']:
 code,body=get(33940,asset['route']);assert code==200 and hashlib.sha256(body).hexdigest()==asset['sha256']
assert sha(root/'configuration.json')==config_pin and sha(root/'LOCAL-ACCOUNTS.PRIVATE.txt')==account_pin
result={'status':'LOCAL_FICTIONAL_IDENTITY_UI_READY','admin_url':'http://127.0.0.1:33940/login','compiled_receipt':name,'assets_and_index_exact_match':True,'production_changed':False,'backend_policy_changed':False,'existing_database_and_private_accounts_preserved':True,'database_reset':False,'seed_or_migration':False,'real_email_model_biometric_calls':0,'automatic_restart_added':False}
O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
