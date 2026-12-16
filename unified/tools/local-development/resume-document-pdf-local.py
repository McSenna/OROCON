"""One explicit local recovery after a resource stop; preserve the same database."""
from pathlib import Path
import ctypes,hashlib,http.client,json,os,subprocess,sys,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'DOCUMENT-PDF-LOCAL-RESUME-r1.json'
assert not O.exists();state=json.loads((D/'LOCAL-SERVICES.json').read_bytes());assert state['status']=='LOCAL_SERVICES_CLOSED_PRESERVE' and state['safe_reason']=='HOST_MEMORY_RESERVE_LOST'
root=Path(state['private_root']);assert root.parent==Path(os.environ['TEMP']) and root.name=='oroconnect-unified-local-7e54f43fd73875f0'
c=json.loads((root/'configuration.json').read_bytes());assert c['environment']=='isolated-development' and c['db_port']==33975 and not c['production_enabled'] and not c['provider_dispatch_enabled'] and c['mail_transport']=='fake'
assert 'init-file=' not in (root/'my-resume-r2.ini').read_text() and not(root/'STOP').exists()
pin=hashlib.sha256((root/'configuration.json').read_bytes()).hexdigest()
class Memory(ctypes.Structure):_fields_=[('length',wintypes.DWORD),('load',wintypes.DWORD)]+[(n,ctypes.c_ulonglong)for n in ['total','available','page_total','page_available','virtual_total','virtual_available','extended']]
for _ in range(5):
 v=Memory();v.length=ctypes.sizeof(v);assert ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(v));assert v.available>=384*1024**2 and v.page_available>=2*1024**3,'QUIET_HOST_REQUIRED_NO_START';time.sleep(1)
p=subprocess.run([sys.executable,'-I','-S','-B',str(Path(__file__).with_name('serve-localhost.py')),'--start'],capture_output=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW);assert p.returncode==0
receipt=json.loads((B/'docs/verification/local-baseline-20261209/DOCUMENT-PDF-LOCAL-R2-COMPILE.json').read_bytes())
for _ in range(70):
 try:
  connection=http.client.HTTPConnection('127.0.0.1',33940,timeout=2);connection.request('GET','/documents');response=connection.getresponse();body=response.read(2097152);connection.close()
  if response.status==200 and hashlib.sha256(body).hexdigest()==receipt['index_sha256']:break
 except OSError:pass
 time.sleep(.5)
else:raise RuntimeError('LOCAL_READINESS_UNCONFIRMED_PRESERVE')
assert hashlib.sha256((root/'configuration.json').read_bytes()).hexdigest()==pin
result={'status':'LOCALHOST_DOCUMENT_PDF_RECOVERED_SAME_DATABASE','configuration_unchanged':True,'database_reset':False,'seed_or_migration_repeated':False,'automatic_restart_added':False,'production_changed':False}
O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
