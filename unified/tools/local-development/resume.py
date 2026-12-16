"""Resume the existing fictional local database after Metro's first exit. No reset."""
from pathlib import Path
import ctypes,importlib.util,json,os,socket,subprocess,sys,time
from ctypes import wintypes
spec=importlib.util.spec_from_file_location('local_launcher',Path(__file__).with_name('launch.py'));m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
B,D,STATE=m.B,m.D,m.STATE
# Historical cache-recovery continuation. New explicit rebinds use session.py.
network_spec=importlib.util.spec_from_file_location('local_network',Path(__file__).with_name('network.py'));network=importlib.util.module_from_spec(network_spec);network_spec.loader.exec_module(network)
selected=network.current_network();HOST,PREFIX=selected['host'],selected['prefix']
if sys.argv[1:]==['--start']:
 old=json.loads(STATE.read_text());assert old['status']=='LOCAL_SERVICES_CLOSED_PRESERVE' and old['safe_reason']=='OWNED_SERVICE_EXITED_EXPO','EXACT_PRESERVED_LOCAL_STOP_REQUIRED'
 marker=D/'RESUME-r2-ATTEMPT.json';assert not marker.exists(),'PRESERVE_PREVIOUS_RESUME'
 assert m.memory()>=512*1024**2,'LOCAL_RESUME_MEMORY_REQUIRED'
 root=Path(old['private_root']);assert root.parent==Path(os.environ['TEMP']) and root.name.startswith('oroconnect-unified-local-')
 for host,port in [('127.0.0.1',33975),('127.0.0.1',33939),('127.0.0.1',33940),(HOST,33939),(HOST,8081)]:
  with socket.socket()as s:s.bind((host,port))
 marker.write_text(json.dumps(old,indent=2)+'\n')
 with(root/'resume-supervisor.log').open('xb')as log:p=subprocess.Popen([sys.executable,'-I','-S','-B',str(Path(__file__).resolve()),'--serve',str(root)],cwd=B,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW)
 print(json.dumps({'status':'PRESERVED_LOCAL_DATABASE_RESUME_STARTED','pid':p.pid,'production_changed':False}));sys.exit(0)
assert len(sys.argv)==3 and sys.argv[1]=='--serve'
root=Path(sys.argv[2]);assert root.parent==Path(os.environ['TEMP']) and root.name.startswith('oroconnect-unified-local-')
c=json.loads((root/'configuration.json').read_text());assert c['environment']=='isolated-development' and c['db_port']==33975 and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake'
assert c['lan_development']['host']==HOST and c['lan_development']['prefix']==PREFIX,'LOCAL_NETWORK_REBIND_REQUIRED_USE_SESSION_TOOL'
ini=(root/'my.ini').read_text();assert 'init-file='in ini
resume_ini=root/'my-resume-r2.ini';assert not resume_ini.exists();resume_ini.write_text('\n'.join(v for v in ini.splitlines()if not v.startswith('init-file='))+'\n')
# Existing data,accounts,keys,policies and test records are reused byte-for-byte.
k=ctypes.WinDLL('kernel32',use_last_error=True)
class Basic(ctypes.Structure):_fields_=[('process',ctypes.c_longlong),('job',ctypes.c_longlong),('flags',wintypes.DWORD),('min',ctypes.c_size_t),('max',ctypes.c_size_t),('active',wintypes.DWORD),('affinity',ctypes.c_size_t),('priority',wintypes.DWORD),('scheduling',wintypes.DWORD)]
class IO(ctypes.Structure):_fields_=[(n,ctypes.c_ulonglong)for n in ['r','w','o','rb','wb','ob']]
class Limits(ctypes.Structure):_fields_=[('basic',Basic),('io',IO),('process_memory',ctypes.c_size_t),('job_memory',ctypes.c_size_t),('peak_process',ctypes.c_size_t),('peak_job',ctypes.c_size_t)]
k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
job=k.CreateJobObjectW(None,None);limits=Limits();limits.basic.flags=0x2000|0x200|0x10;limits.basic.affinity=1;limits.job_memory=1280*1024**2
assert job and k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits))
env={key:value for key,value in os.environ.items()if not key.startswith(('OROCONNECT_','EXPO_PUBLIC_','VITE_','AWS_','EAS_')) and key not in ['NODE_OPTIONS','EXPO_TOKEN','CI']}
env.update(OROCONNECT_UNIFIED_CONFIG=str(root/'configuration.json'),OROCONNECT_LOCAL_LAN_ENABLED='1',OROCONNECT_ENV='testing')
logs=[];processes=[];reason='USER_STOP_OR_LOCAL_SESSION_EXPIRY';lowest=m.memory();began=time.monotonic();db=None
def spawn(name,args,cwd,environment):
 log=(root/(name+'-r2.log')).open('xb');logs.append(log)
 p=subprocess.Popen([str(v)for v in args],cwd=cwd,env=environment,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW|4)
 assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
 resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(p._handle)))==0
 processes.append((name,p));return p
try:
 db=spawn('database',[m.MYSQL/'mysqld.exe','--defaults-file='+resume_ini.as_posix()],root,env)
 until=time.monotonic()+45
 while time.monotonic()<until:
  assert db.poll()is None,'PRESERVED_DATABASE_START_FAILED'
  with socket.socket()as s:
   if s.connect_ex(('127.0.0.1',33975))==0:break
  time.sleep(.2)
 else:raise RuntimeError('PRESERVED_DATABASE_START_TIMEOUT')
 for name,host in [('api-loopback','127.0.0.1'),('api-lan',HOST)]:spawn(name,[m.PHP,*m.phpflags(root),'-S',host+':33939','-t',B/'backend',B/'backend/unified-router.php'],B,env)
 assert (B/'docs/verification/local-baseline-20261209/LOCALHOST-INSPECTION-COMPILE.json').is_file(),'COMPILED_LOCAL_INSPECTION_REQUIRED'
 spawn('admin',[sys.executable,'-I','-S','-B',B/'tools/local-development/static-admin.py'],B,env)
 mobileenv=dict(env,OROCONNECT_LOCAL_EXPO_GO='1',EXPO_PUBLIC_LOCAL_EXPO_GO='1',EXPO_PUBLIC_UNIFIED_LAB='1',EXPO_PUBLIC_UNIFIED_API_BASE='http://'+HOST+':33939/api/index.php',EXPO_OFFLINE='1',EXPO_NO_TELEMETRY='1',EXPO_NO_DOTENV='1',
  REACT_NATIVE_PACKAGER_HOSTNAME=HOST,ORO_LOCAL_LAN_HOST=HOST,ORO_LOCAL_LAN_PREFIX=str(PREFIX),NODE_OPTIONS='--max-old-space-size=384 --require "'+(B/'tools/local-development/metro-network-scope.cjs').as_posix()+'"')
 spawn('expo',[m.NODE,B/'mobile/node_modules/expo/bin/cli','start','--go','--lan','--port','8081','--max-workers','1'],B/'mobile',mobileenv)
 state={'status':'LOCAL_SERVICES_RESUMED_READINESS_PENDING','private_root':str(root),'admin_url':'http://127.0.0.1:33940','api_url':'http://'+HOST+':33939/api/index.php','expo_url':'exp://'+HOST+':8081',
  'database_port':33975,'fictional_only':True,'real_provider_dispatch':False,'production':'R11_PRESERVED','job_memory_max_bytes':1280*1024**2,'expo_hot_reload_enabled':True,'admin_uses_compiled_actual_source':True,
  'stop_file':str(root/'STOP'),'private_accounts_file':str(root/'LOCAL-ACCOUNTS.PRIVATE.txt'),'new_eas_builds':0,'existing_database_and_accounts_preserved':True,
  'processes':[{'service':n,'pid':p.pid}for n,p in processes]}
 m.record(state);pressure=0;reported=False
 while not(root/'STOP').exists() and time.monotonic()-began<12*3600:
  available=m.memory();lowest=min(lowest,available);pressure=pressure+1 if available<128*1024**2 else 0
  if pressure>=5:reason='HOST_MEMORY_RESERVE_LOST';break
  failed=[(n,p.poll())for n,p in processes if p.poll()is not None]
  core=[n for n,code in failed if n!='expo']
  if core:reason='OWNED_CORE_SERVICE_EXITED_'+core[0].upper();break
  if failed and not reported:
   state.update(status='LOCAL_WEB_API_RUNNING_EXPO_UNAVAILABLE',failed_services=[{'service':n,'exit_code':code}for n,code in failed]);m.record(state);reported=True
  time.sleep(1)
except Exception as e:reason=str(e)if str(e).replace('_','').isalnum()else'LOCAL_RESUME_UNCONFIRMED'
finally:
 if db and db.poll()is None:
  try:subprocess.run([str(m.MYSQL/'mysqladmin.exe'),'--defaults-extra-file='+(root/'shutdown.ini').as_posix(),'shutdown'],capture_output=True,timeout=15,creationflags=subprocess.CREATE_NO_WINDOW)
  except Exception:pass
 k.CloseHandle(job)
 for log in logs:log.close()
 m.record({'status':'LOCAL_SERVICES_CLOSED_PRESERVE','safe_reason':reason,'private_root':str(root),'lowest_available_bytes':lowest,'exit_codes':[{'service':n,'exit_code':p.poll()}for n,p in processes],'production':'R11_PRESERVED','new_eas_builds':0})
