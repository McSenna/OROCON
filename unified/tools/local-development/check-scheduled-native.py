"""Current queue/cancellation races in the already-owned fictional local database.

No new server,existing database reset,production connection or SMTP transport.
"""
from pathlib import Path
import ctypes, hashlib, json, os, subprocess, time
from ctypes import wintypes
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'SCHEDULED-NATIVE-r1.json'
assert not O.exists(),'PRESERVE_CURRENT_NATIVE_ATTEMPT'
state=json.loads((D/'LOCAL-SERVICES.json').read_text());root=Path(state['private_root'])
assert root.parent==Path(os.environ['TEMP']) and root.name.startswith('oroconnect-unified-local-') and state['production']=='R11_PRESERVED'
c=json.loads((root/'configuration.json').read_text());assert c['environment']=='isolated-development' and c['db_port']==33975 and c['provider_dispatch_enabled']is False
directory=root/'scheduled-native-r1';assert not directory.exists()
class Memory(ctypes.Structure):
 _fields_=[('length',wintypes.DWORD),('load',wintypes.DWORD)]+[(n,ctypes.c_ulonglong)for n in ['total','available','page_total','page_available','virtual_total','virtual_available','extended']]
k=ctypes.WinDLL('kernel32',use_last_error=True);memory=Memory();memory.length=ctypes.sizeof(memory);assert k.GlobalMemoryStatusEx(ctypes.byref(memory))
assert memory.available>=256*1024**2,'NO_WORKER_STARTED_MEMORY_ADMISSION_REQUIRED'
directory.mkdir()
O.write_text('{"status":"NATIVE_ATTEMPT_RESERVED_FICTIONAL_DATABASE_ONLY"}\n')
env={key:value for key,value in os.environ.items()if not key.startswith(('OROCONNECT_','AWS_','EAS_','EXPO_PUBLIC_'))}
env['OROCONNECT_UNIFIED_CONFIG']=str(root/'configuration.json')
args=['C:/xampp/php/php.exe','-n','-d','memory_limit=32M','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql',
      '-d','zend.exception_ignore_args=1',str(Path(__file__).with_name('scheduled-native.php'))]
report={'status':'LOCAL_SCHEDULED_NATIVE_INCOMPLETE','new_database_servers':0,'production_connections':0,'real_smtp_calls':0,'automatic_retry':False}
processes=[];phase='SETUP'
try:
 p=subprocess.run(args+['setup'],env=env,capture_output=True,timeout=25)
 (directory/'setup.log').write_bytes(p.stdout+p.stderr);assert p.returncode==0,'LOCAL_NATIVE_SETUP_FAILED'
 report['setup']=json.loads(p.stdout)
 for scenario,names in [('claim',['claim1','claim2']),('race',['race1','race2'])]:
  phase=scenario.upper();workers=[]
  for name in names:
   log=(directory/(name+'.log')).open('xb');p=subprocess.Popen(args+[name],env=env,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW)
   workers.append((name,p,log));processes.append((p,log))
  end=time.monotonic()+15
  while not all((directory/(name+'.ready')).is_file()for name,_,_ in workers):
   assert time.monotonic()<end and all(p.poll()is None for _,p,_ in workers),'CURRENT_QUEUE_BARRIER_FAILED'
   time.sleep(.05)
  (directory/(scenario+'-release')).write_text('FICTIONAL')
  for _,p,log in workers:
   assert p.wait(timeout=15)==0,'CURRENT_QUEUE_WORKER_FAILED';log.close()
 phase='VERIFY';p=subprocess.run(args+['verify'],env=env,capture_output=True,timeout=15)
 (directory/'verify.log').write_bytes(p.stdout+p.stderr);assert p.returncode==0,'CURRENT_QUEUE_VERIFY_FAILED'
 report['verification']=json.loads(p.stdout);assert report['verification']['status']=='PASS'
 report['status']='LOCAL_CURRENT_REVISION_NATIVE_QUEUE_AND_CANCEL_PASS'
except Exception as e:
 report.update(status='LOCAL_NATIVE_STOP_PRESERVE_NO_RETRY',phase=phase,error_class=type(e).__name__)
finally:
 for p,log in processes:
  if p.poll()is None:p.terminate();p.wait(timeout=5)
  if not log.closed:log.close()
report['source_sha256']={name:hashlib.sha256((B/name).read_bytes()).hexdigest()for name in [
 'backend/services/scheduled/ScheduledEmailQueue.php','backend/migrations/20261209_scheduled_email_dispatches.REVIEW.sql',
 'tools/local-development/scheduled-native.php']}
report['scope']='Actual MariaDB concurrent queue engine with explicit local fixture authorization/inert transport;not production policy,Linux/systemd,HTTP composition or email delivery acceptance.'
O.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report))
