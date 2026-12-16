"""Explicit lightweight localhost continuation; preserve existing fictional DB.

No Metro,LAN listener,network change,reset,migration,provider call or automatic retry.
"""
from pathlib import Path
import ctypes,importlib.util,json,os,socket,subprocess,sys,time
from ctypes import wintypes
HERE=Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('local_launcher',HERE/'launch.py');m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
B,D,STATE=m.B,m.D,m.STATE
def require(v,c):
 if not v:raise RuntimeError(c)
old=json.loads(STATE.read_text());root=Path(old['private_root'])
require(root.parent==Path(os.environ['TEMP']) and root.name.startswith('oroconnect-unified-local-') and root.resolve()==root and not root.is_junction(),'EXACT_PRIVATE_ROOT_REQUIRED')
c=json.loads((root/'configuration.json').read_text());require(c['environment']=='isolated-development' and c['db_host']=='127.0.0.1' and c['db_port']==33975 and c['production_enabled']is False and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake','FICTIONAL_LOCAL_ONLY_REQUIRED')
ini=root/'my-resume-r2.ini';require(ini.is_file() and 'init-file='not in ini.read_text(),'PRESERVED_DATABASE_NO_INIT_REQUIRED')
if sys.argv[1:]==['--start']:
 require(old['status']=='LOCAL_SERVICES_CLOSED_PRESERVE','PREVIOUS_SESSION_MUST_BE_CLOSED')
 require(m.memory()>=256*1024**2,'LOCALHOST_START_MEMORY_REQUIRED')
 for port in [33975,33939,33940]:
  with socket.socket()as s:s.bind(('127.0.0.1',port))
 attempt=root/('localhost-only-'+time.strftime('%Y%m%dT%H%M%SZ',time.gmtime()));attempt.mkdir()
 (attempt/'before-state.json').write_text(json.dumps(old,indent=2)+'\n')
 require(not(root/'STOP').exists(),'PRESERVE_EXISTING_STOP_REQUEST')
 with(attempt/'supervisor.log').open('xb')as log:p=subprocess.Popen([sys.executable,'-I','-S','-B',str(Path(__file__).resolve()),'--serve',str(attempt)],cwd=B,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW)
 print(json.dumps({'status':'EXPLICIT_LOCALHOST_ONLY_STARTED','supervisor_pid':p.pid,'metro_started':False,'database_reset':False,'production_changed':False}));sys.exit(0)
require(len(sys.argv)==3 and sys.argv[1]=='--serve','EXPLICIT_LOCALHOST_MODE_REQUIRED');attempt=Path(sys.argv[2]);require(attempt.parent==root and attempt.name.startswith('localhost-only-'),'OWNED_ATTEMPT_REQUIRED')
k=ctypes.WinDLL('kernel32',use_last_error=True)
class Basic(ctypes.Structure):_fields_=[('process',ctypes.c_longlong),('job',ctypes.c_longlong),('flags',wintypes.DWORD),('min',ctypes.c_size_t),('max',ctypes.c_size_t),('active',wintypes.DWORD),('affinity',ctypes.c_size_t),('priority',wintypes.DWORD),('scheduling',wintypes.DWORD)]
class IO(ctypes.Structure):_fields_=[(n,ctypes.c_ulonglong)for n in ['r','w','o','rb','wb','ob']]
class Limits(ctypes.Structure):_fields_=[('basic',Basic),('io',IO),('process_memory',ctypes.c_size_t),('job_memory',ctypes.c_size_t),('peak_process',ctypes.c_size_t),('peak_job',ctypes.c_size_t)]
k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
job=k.CreateJobObjectW(None,None);limits=Limits();limits.basic.flags=0x2000|0x200|0x10;limits.basic.affinity=1;limits.job_memory=512*1024**2
require(job and k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits)),'OWNED_LOCALHOST_JOB_REQUIRED')
env={key:value for key,value in os.environ.items()if not key.startswith(('OROCONNECT_','EXPO_PUBLIC_','VITE_','AWS_','EAS_'))and key not in ['NODE_OPTIONS','EXPO_TOKEN','CI']}
env.update(OROCONNECT_UNIFIED_CONFIG=str(root/'configuration.json'),OROCONNECT_ENV='testing')
logs=[];processes=[];db=None;reason='EXPLICIT_STOP_OR_EXPIRY';began=time.monotonic();lowest=m.memory()
def spawn(name,args,cwd):
 log=(attempt/(name+'.log')).open('xb');logs.append(log)
 p=subprocess.Popen([str(v)for v in args],cwd=cwd,env=env,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW|4)
 require(k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle))),'OWNED_JOB_ADMISSION_REQUIRED')
 resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];require(resume(wintypes.HANDLE(int(p._handle)))==0,'OWNED_PROCESS_RESUME_REQUIRED')
 processes.append((name,p));return p
try:
 db=spawn('database',[m.MYSQL/'mysqld.exe','--defaults-file='+ini.as_posix()],root)
 end=time.monotonic()+45
 while time.monotonic()<end:
  require(db.poll()is None,'PRESERVED_DATABASE_EXITED')
  with socket.socket()as s:
   if s.connect_ex(('127.0.0.1',33975))==0:break
  time.sleep(.2)
 else:raise RuntimeError('PRESERVED_DATABASE_START_TIMEOUT')
 spawn('api-loopback',[m.PHP,*m.phpflags(root),'-S','127.0.0.1:33939','-t',B/'backend',B/'backend/unified-router.php'],B)
 spawn('admin',[sys.executable,'-I','-S','-B',HERE/'static-admin.py'],B)
 state={'status':'LOCALHOST_ONLY_RUNNING_READINESS_PENDING','private_root':str(root),'admin_url':'http://127.0.0.1:33940','api_url':'http://127.0.0.1:33939/api/index.php','expo_url':None,
  'database_port':33975,'fictional_only':True,'real_provider_dispatch':False,'production':'R11_PRESERVED','new_eas_builds':0,'metro_started':False,'lan_listener_started':False,
  'job_memory_max_bytes':512*1024**2,'host_reserve_bytes':128*1024**2,'stop_file':str(root/'STOP'),'private_accounts_file':str(root/'LOCAL-ACCOUNTS.PRIVATE.txt'),
  'existing_database_and_accounts_preserved':True,'attempt':str(attempt),'processes':[{'service':name,'pid':p.pid}for name,p in processes]}
 m.record(state);pressure=0
 while not(root/'STOP').exists() and time.monotonic()-began<12*3600:
  available=m.memory();lowest=min(lowest,available);pressure=pressure+1 if available<128*1024**2 else 0
  if pressure>=5:reason='HOST_MEMORY_RESERVE_LOST';break
  if any(p.poll()is not None for _,p in processes):reason='OWNED_LOCALHOST_SERVICE_EXITED';break
  time.sleep(1)
except Exception as e:reason=str(e)if str(e).replace('_','').isalnum()else'LOCALHOST_START_UNCONFIRMED'
finally:
 if db and db.poll()is None:
  try:subprocess.run([str(m.MYSQL/'mysqladmin.exe'),'--defaults-extra-file='+(root/'shutdown.ini').as_posix(),'shutdown'],capture_output=True,timeout=15,creationflags=subprocess.CREATE_NO_WINDOW)
  except Exception:pass
 k.CloseHandle(job)
 for log in logs:log.close()
 m.record({'status':'LOCAL_SERVICES_CLOSED_PRESERVE','safe_reason':reason,'private_root':str(root),'api_url':'http://127.0.0.1:33939/api/index.php','expo_url':None,'lowest_available_bytes':lowest,'production':'R11_PRESERVED','new_eas_builds':0})
