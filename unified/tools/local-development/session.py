"""Explicitly rebind the owned fictional session after a verified LAN change.

Preserve its database,accounts,keys,prior logs and receipts. No automatic restart,
network/firewall configuration,production connection or EAS operation.
"""
from pathlib import Path
import ctypes,importlib.util,json,os,socket,subprocess,sys,time
from ctypes import wintypes
HERE=Path(__file__).resolve().parent
def module(name,file):
 s=importlib.util.spec_from_file_location(name,HERE/file);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
m=module('local_launcher','launch.py');network=module('current_lan','network.py')
B,D,STATE=m.B,m.D,m.STATE
def require(v,c):
 if not v:raise RuntimeError(c)
if sys.argv[1:]==['--rebind']:
 old=json.loads(STATE.read_text());require(old['status']in ['LOCAL_SERVICES_READY_FOR_USER_INSPECTION','LOCAL_SERVICES_RUNNING_LAN_CHANGED_REBIND_REQUIRED'],'EXISTING_RUNNING_LOCAL_SESSION_REQUIRED')
 root=Path(old['private_root']);require(root.parent==Path(os.environ['TEMP']) and root.name.startswith('oroconnect-unified-local-') and root.resolve()==root and not root.is_junction(),'EXACT_PRIVATE_ROOT_REQUIRED')
 c=json.loads((root/'configuration.json').read_text());require(c['environment']=='isolated-development' and c['production_enabled']is False and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake' and c['db_port']==33975,'ISOLATED_LOCAL_PROFILE_REQUIRED')
 selected=network.current_network();require((selected['host'],selected['prefix'])!=(c['lan_development']['host'],c['lan_development']['prefix']),'LAN_ALREADY_CURRENT_NO_RESTART_REQUIRED')
 with socket.socket()as probe:probe.bind((selected['host'],0))
 require(m.memory()>=256*1024**2,'LOCAL_SESSION_START_RESERVE_REQUIRED')
 tag=time.strftime('%Y%m%dT%H%M%SZ',time.gmtime());attempt=root/('network-rebind-'+tag);require(not attempt.exists(),'PRESERVE_NETWORK_REBIND_ATTEMPT');attempt.mkdir()
 (attempt/'before-configuration.json').write_bytes((root/'configuration.json').read_bytes());(attempt/'before-state.json').write_text(json.dumps(old,indent=2)+'\n')
 qr=D/'EXPO-GO-QR.svg';(attempt/'before-qr.svg').write_bytes(qr.read_bytes())
 (attempt/'selected-network.json').write_text(json.dumps(selected)+'\n')
 require(not(root/'STOP').exists(),'PRESERVE_EXISTING_STOP_REQUEST');(root/'STOP').write_text('EXPLICIT_LOCAL_NETWORK_REBIND_PRESERVE_DATABASE')
 end=time.monotonic()+45
 while time.monotonic()<end:
  closed=json.loads(STATE.read_text())
  if closed['status']=='LOCAL_SERVICES_CLOSED_PRESERVE':break
  time.sleep(.25)
 else:raise RuntimeError('OWNED_SESSION_CLOSURE_UNCONFIRMED_NO_RESTART')
 require(closed['private_root']==str(root),'CLOSED_SESSION_IDENTITY_REQUIRED')
 end=time.monotonic()+15
 while True:
  try:
   for host,port in [('127.0.0.1',33975),('127.0.0.1',33939),('127.0.0.1',33940),(selected['host'],33939),(selected['host'],8081)]:
    with socket.socket()as probe:probe.bind((host,port))
   break
  except OSError:
   require(time.monotonic()<end,'LOCAL_PORTS_STILL_OCCUPIED_NO_RESTART');time.sleep(.25)
 c['lan_development'].update(host=selected['host'],prefix=selected['prefix'],expires_at=int(time.time())+12*3600)
 (root/'configuration.json').write_text(json.dumps(c)+'\n');(root/'STOP').unlink()
 with(attempt/'supervisor.log').open('xb')as log:
  p=subprocess.Popen([sys.executable,'-I','-S','-B',str(Path(__file__).resolve()),'--serve',str(root),str(attempt)],cwd=B,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW)
 print(json.dumps(dict(status='EXPLICIT_LOCAL_NETWORK_REBIND_STARTED',network=selected,pid=p.pid,existing_database_preserved=True,production_changed=False,new_eas_builds=0)))
 sys.exit(0)
require(len(sys.argv)==4 and sys.argv[1]=='--serve','EXPLICIT_SESSION_MODE_REQUIRED')
root=Path(sys.argv[2]);attempt=Path(sys.argv[3]);require(root.parent==Path(os.environ['TEMP']) and root.name.startswith('oroconnect-unified-local-') and attempt.parent==root and attempt.name.startswith('network-rebind-'),'PRIVATE_SESSION_PATH_REQUIRED')
c=json.loads((root/'configuration.json').read_text());selected=network.current_network();HOST,PREFIX=selected['host'],selected['prefix']
require(c['environment']=='isolated-development' and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake' and c['db_port']==33975 and c['lan_development']['host']==HOST and c['lan_development']['prefix']==PREFIX,'CURRENT_EXPLICIT_LOCAL_NETWORK_REQUIRED')
ini=root/'my-resume-r2.ini';require(ini.is_file() and 'init-file='not in ini.read_text(),'PRESERVED_DATABASE_WITHOUT_INIT_SQL_REQUIRED')
# Static compiled admin replaces Vite. Keep the existing one-CPU,1.25GiB job and
# continuous128MiB reserve;minimum startup256MiB avoids treating paged-out RAM as
# a second database/compiler budget. PHP has96MiB/script and Node384MiB JS heap.
require(m.memory()>=256*1024**2,'LOCAL_SESSION_START_RESERVE_REQUIRED')
k=ctypes.WinDLL('kernel32',use_last_error=True)
class Basic(ctypes.Structure):_fields_=[('process',ctypes.c_longlong),('job',ctypes.c_longlong),('flags',wintypes.DWORD),('min',ctypes.c_size_t),('max',ctypes.c_size_t),('active',wintypes.DWORD),('affinity',ctypes.c_size_t),('priority',wintypes.DWORD),('scheduling',wintypes.DWORD)]
class IO(ctypes.Structure):_fields_=[(n,ctypes.c_ulonglong)for n in ['r','w','o','rb','wb','ob']]
class Limits(ctypes.Structure):_fields_=[('basic',Basic),('io',IO),('process_memory',ctypes.c_size_t),('job_memory',ctypes.c_size_t),('peak_process',ctypes.c_size_t),('peak_job',ctypes.c_size_t)]
k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
job=k.CreateJobObjectW(None,None);limits=Limits();limits.basic.flags=0x2000|0x200|0x10;limits.basic.affinity=1;limits.job_memory=1280*1024**2
require(job and k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits)),'OWNED_SESSION_JOB_REQUIRED')
env={key:value for key,value in os.environ.items()if not key.startswith(('OROCONNECT_','EXPO_PUBLIC_','VITE_','AWS_','EAS_'))and key not in ['NODE_OPTIONS','EXPO_TOKEN','CI']}
env.update(OROCONNECT_UNIFIED_CONFIG=str(root/'configuration.json'),OROCONNECT_LOCAL_LAN_ENABLED='1',OROCONNECT_ENV='testing')
logs=[];processes=[];db=None;reason='USER_STOP_OR_SESSION_EXPIRY';began=time.monotonic();lowest=m.memory()
def spawn(name,args,cwd,environment):
 log=(attempt/(name+'.log')).open('xb');logs.append(log)
 p=subprocess.Popen([str(v)for v in args],cwd=cwd,env=environment,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW|4)
 require(k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle))),'OWNED_PROCESS_JOB_ADMISSION_REQUIRED')
 resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];require(resume(wintypes.HANDLE(int(p._handle)))==0,'OWNED_PROCESS_RESUME_REQUIRED')
 processes.append((name,p));return p
try:
 db=spawn('database',[m.MYSQL/'mysqld.exe','--defaults-file='+ini.as_posix()],root,env)
 end=time.monotonic()+45
 while time.monotonic()<end:
  require(db.poll()is None,'PRESERVED_DATABASE_EXITED')
  with socket.socket()as probe:
   if probe.connect_ex(('127.0.0.1',33975))==0:break
  time.sleep(.2)
 else:raise RuntimeError('PRESERVED_DATABASE_START_TIMEOUT')
 for name,host in [('api-loopback','127.0.0.1'),('api-lan',HOST)]:spawn(name,[m.PHP,*m.phpflags(root),'-S',host+':33939','-t',B/'backend',B/'backend/unified-router.php'],B,env)
 spawn('admin',[sys.executable,'-I','-S','-B',HERE/'static-admin.py'],B,env)
 mobileenv=dict(env,OROCONNECT_LOCAL_EXPO_GO='1',EXPO_PUBLIC_LOCAL_EXPO_GO='1',EXPO_PUBLIC_UNIFIED_LAB='1',EXPO_PUBLIC_UNIFIED_API_BASE='http://'+HOST+':33939/api/index.php',EXPO_OFFLINE='1',EXPO_NO_TELEMETRY='1',EXPO_NO_DOTENV='1',REACT_NATIVE_PACKAGER_HOSTNAME=HOST,ORO_LOCAL_LAN_HOST=HOST,ORO_LOCAL_LAN_PREFIX=str(PREFIX),NODE_OPTIONS='--max-old-space-size=384 --require "'+(HERE/'metro-network-scope.cjs').as_posix()+'"')
 spawn('expo',[m.NODE,B/'mobile/node_modules/expo/bin/cli','start','--go','--lan','--port','8081','--max-workers','1'],B/'mobile',mobileenv)
 state=dict(status='LOCAL_NETWORK_REBOUND_READINESS_PENDING',private_root=str(root),admin_url='http://127.0.0.1:33940',api_url='http://'+HOST+':33939/api/index.php',expo_url='exp://'+HOST+':8081',database_port=33975,fictional_only=True,real_provider_dispatch=False,production='R11_PRESERVED',job_memory_max_bytes=1280*1024**2,host_reserve_bytes=128*1024**2,expo_hot_reload_enabled=True,admin_uses_compiled_actual_source=True,stop_file=str(root/'STOP'),private_accounts_file=str(root/'LOCAL-ACCOUNTS.PRIVATE.txt'),new_eas_builds=0,existing_database_and_accounts_preserved=True,network=selected,network_discovery='ACTIVE_IPV4_GATEWAY_ADAPTER_NO_HARDCODED_ADDRESS',network_attempt=str(attempt),processes=[dict(service=n,pid=p.pid)for n,p in processes])
 m.record(state);pressure=0;reported=False;last_network_check=0
 while not(root/'STOP').exists() and time.monotonic()-began<12*3600:
  available=m.memory();lowest=min(lowest,available);pressure=pressure+1 if available<128*1024**2 else 0
  if pressure>=5:reason='HOST_MEMORY_RESERVE_LOST';break
  failed=[(n,p.poll())for n,p in processes if p.poll()is not None]
  core=[n for n,code in failed if n!='expo']
  if core:reason='OWNED_CORE_SERVICE_EXITED_'+core[0].upper();break
  if failed and not reported:
   state.update(status='LOCAL_WEB_API_RUNNING_EXPO_UNAVAILABLE',failed_services=[dict(service=n,exit_code=code)for n,code in failed]);m.record(state);reported=True
  if time.monotonic()-last_network_check>30:
   last_network_check=time.monotonic()
   try:current=network.current_network();changed=(current['host'],current['prefix'])!=(HOST,PREFIX)
   except RuntimeError:changed=True
   if changed and not state.get('network_change_detected'):
    state.update(status='LOCAL_SERVICES_RUNNING_LAN_CHANGED_REBIND_REQUIRED',network_change_detected=True);m.record(state)
  time.sleep(1)
except Exception as e:reason=str(e)if str(e).replace('_','').isalnum()else'LOCAL_SESSION_START_UNCONFIRMED'
finally:
 if db and db.poll()is None:
  try:subprocess.run([str(m.MYSQL/'mysqladmin.exe'),'--defaults-extra-file='+(root/'shutdown.ini').as_posix(),'shutdown'],capture_output=True,timeout=15,creationflags=subprocess.CREATE_NO_WINDOW)
  except Exception:pass
 k.CloseHandle(job)
 for log in logs:log.close()
 m.record(dict(status='LOCAL_SERVICES_CLOSED_PRESERVE',safe_reason=reason,private_root=str(root),lowest_available_bytes=lowest,exit_codes=[dict(service=n,exit_code=p.poll())for n,p in processes],production='R11_PRESERVED',new_eas_builds=0))
