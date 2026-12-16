"""One explicit quiet-host restart of the owned local session;never reset data."""
from pathlib import Path
import ctypes,json,os,subprocess,sys,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'LOCALHOST-POST-UI-MEMORY-RESUME.json'
assert not O.exists(),'PRESERVE_PREVIOUS_CONTROLLED_RESUME'
S=D/'LOCAL-SERVICES.json';state=json.loads(S.read_text());assert state['status']=='LOCAL_SERVICES_CLOSED_PRESERVE'and state['safe_reason']=='HOST_MEMORY_RESERVE_LOST','OBSERVED_LOCAL_MEMORY_STOP_REQUIRED'
root=Path(state['private_root']);assert root.parent==Path(os.environ['TEMP'])and root.name.startswith('oroconnect-unified-local-')and root.resolve()==root and not root.is_junction(),'OWNED_LOCAL_ROOT_REQUIRED'
c=json.loads((root/'configuration.json').read_text());assert c['environment']=='isolated-development'and c['production_enabled']is False and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake'and c['db_host']=='127.0.0.1'and c['db_port']==33975
assert not(root/'STOP').exists()and'init-file='not in(root/'my-resume-r2.ini').read_text(),'NO_INIT_OR_STOP_OVERRIDE_REQUIRED'
class Memory(ctypes.Structure):_fields_=[('length',wintypes.DWORD),('load',wintypes.DWORD)]+[(n,ctypes.c_ulonglong)for n in ['total','available','page_total','page_available','virtual_total','virtual_available','extended']]
quiet=0;end=time.monotonic()+30;available=0
while time.monotonic()<end:
 m=Memory();m.length=ctypes.sizeof(m);assert ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(m));available=m.available
 quiet=quiet+1 if available>=384*1024**2 and m.page_available>=2*1024**3 else 0
 if quiet>=5:break
 time.sleep(1)
if quiet<5:
 report={'status':'LOCALHOST_REMAINS_PRESERVED_MEMORY_ADMISSION_BLOCKED','available_host_bytes':available,'required_available_bytes':384*1024**2,'services_started':False,'database_reset':False,'production_changed':False}
 O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps(report));raise SystemExit(1)
p=subprocess.run([sys.executable,'-I','-S','-B',str(Path(__file__).with_name('serve-localhost.py')),'--start'],capture_output=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW)
assert p.returncode==0,'CONTROLLED_LOCAL_RESTART_STOP_PRESERVE'
report={'status':'CONTROLLED_LOCALHOST_RESUME_STARTED_READINESS_PENDING','quiet_host_seconds':quiet,'available_before_start_bytes':available,'existing_fictional_database_preserved':True,'private_accounts_unchanged':True,'automatic_restart_added':False,'database_reset':False,'production_changed':False}
O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps(report))
