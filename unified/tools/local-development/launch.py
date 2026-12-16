"""Owned lightweight fictional local services. No production connection or build."""
from pathlib import Path
import ctypes,hashlib,http.client,importlib.util,ipaddress,json,os,secrets,socket,subprocess,sys,tempfile,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210'
PHP=Path('C:/xampp/php/php.exe');MYSQL=Path('C:/xampp/mysql/bin');NODE=Path('C:/Program Files/nodejs/node.exe')
STATE=D/'LOCAL-SERVICES.json'
HOST=None;PREFIX=None;DBPORT=33975
def memory():
 class M(ctypes.Structure):_fields_=[('length',wintypes.DWORD),('load',wintypes.DWORD)]+[(n,ctypes.c_ulonglong)for n in ['total','available','page_total','page_available','virtual_total','virtual_available','extended']]
 m=M();m.length=ctypes.sizeof(m);assert ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(m));return m.available
def phpflags(root):return ['-n','-d','extension_dir=C:/xampp/php/ext',*sum((['-d','extension='+v]for v in ['pdo_mysql','mbstring','fileinfo','gd','openssl','curl']),[]),
 '-d','allow_url_fopen=0','-d','disable_functions=mail,fsockopen,pfsockopen,stream_socket_client','-d','display_errors=0','-d','log_errors=1','-d','error_log='+str(root/'php-errors.private.log'),
 '-d','memory_limit=96M','-d','upload_max_filesize=8M','-d','post_max_size=9M','-d','session.save_path='+str(root/'sessions')]
def record(value):
 # Readers must see one complete supervisor generation during graceful stops.
 with tempfile.NamedTemporaryFile(mode='w',encoding='utf-8',dir=STATE.parent,prefix='.local-services-',suffix='.tmp',delete=False)as f:
  pending=Path(f.name);f.write(json.dumps(value,indent=2)+'\n');f.flush();os.fsync(f.fileno())
 try:os.replace(pending,STATE)
 finally:
  if pending.exists():pending.unlink()
def main():
 global HOST,PREFIX
 spec=importlib.util.spec_from_file_location('local_network',Path(__file__).with_name('network.py'));network=importlib.util.module_from_spec(spec);spec.loader.exec_module(network)
 selected=network.current_network();HOST,PREFIX=selected['host'],selected['prefix']
 if sys.argv[1:]==['--start']:
  D.mkdir(exist_ok=True)
  assert not STATE.exists(),'PRESERVE_EXISTING_LOCAL_SERVICES'
  assert memory()>=384*1024**2,'LOCAL_SERVICE_MEMORY_RESERVE_REQUIRED'
  for host,port in [('127.0.0.1',DBPORT),('127.0.0.1',33939),('127.0.0.1',33940),(HOST,33939),(HOST,8081)]:
   with socket.socket()as s:s.bind((host,port))
  root=Path(tempfile.gettempdir())/('oroconnect-unified-local-'+secrets.token_hex(8));root.mkdir()
  owner=subprocess.check_output(['whoami','/user','/fo','csv','/nh'],text=True,creationflags=subprocess.CREATE_NO_WINDOW)
  import csv
  sid=list(csv.reader(owner.splitlines()))[0][1];assert sid.startswith('S-1-')
  subprocess.run(['icacls',str(root),'/inheritance:r','/grant:r','*'+sid+':(OI)(CI)F'],capture_output=True,check=True,creationflags=subprocess.CREATE_NO_WINDOW)
  record({'status':'STARTING','private_root':str(root),'production':'R11_PRESERVED','new_eas_builds':0})
  with(root/'supervisor.log').open('xb')as log:
   p=subprocess.Popen([sys.executable,'-I','-S','-B',str(Path(__file__).resolve()),'--serve',str(root)],cwd=B,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW)
  print(json.dumps({'status':'OWNED_LOCAL_SUPERVISOR_STARTED','pid':p.pid,'state':str(STATE),'production_changed':False}));return
 assert len(sys.argv)==3 and sys.argv[1]=='--serve','EXPLICIT_LOCAL_SERVICE_MODE_REQUIRED'
 root=Path(sys.argv[2]);assert root.parent==Path(tempfile.gettempdir()) and root.name.startswith('oroconnect-unified-local-') and root.is_dir()
 for name in ['fixtures','scratch','raw','inbox','private-images','sessions','dispatch-quota','pdf-scratch']:(root/name).mkdir()
 (root/'private-images/.htaccess').write_bytes(b'Require all denied\n')
 # Restrict the complete owned process tree; closing the job cannot affect pre-existing services.
 k=ctypes.WinDLL('kernel32',use_last_error=True)
 class Basic(ctypes.Structure):_fields_=[('process',ctypes.c_longlong),('job',ctypes.c_longlong),('flags',wintypes.DWORD),('min',ctypes.c_size_t),('max',ctypes.c_size_t),('active',wintypes.DWORD),('affinity',ctypes.c_size_t),('priority',wintypes.DWORD),('scheduling',wintypes.DWORD)]
 class IO(ctypes.Structure):_fields_=[(n,ctypes.c_ulonglong)for n in ['r','w','o','rb','wb','ob']]
 class Limits(ctypes.Structure):_fields_=[('basic',Basic),('io',IO),('process_memory',ctypes.c_size_t),('job_memory',ctypes.c_size_t),('peak_process',ctypes.c_size_t),('peak_job',ctypes.c_size_t)]
 k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
 k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD]
 k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
 job=k.CreateJobObjectW(None,None);limits=Limits();limits.basic.flags=0x2000|0x200|0x10;limits.basic.affinity=1;limits.job_memory=1024*1024**2
 assert job and k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits))
 processes=[];handles=[];db=None;stage='INITIALIZE';start=time.monotonic();reason='LOCAL_STOP_REQUESTED'
 env={key:value for key,value in os.environ.items()if not key.startswith(('OROCONNECT_','EXPO_PUBLIC_','VITE_','AWS_','EAS_')) and key not in ['NODE_OPTIONS','EXPO_TOKEN']}
 def spawn(name,args,cwd=B,environment=env):
  log=(root/(name+'.log')).open('xb');handles.append(log)
  p=subprocess.Popen([str(v)for v in args],cwd=cwd,env=environment,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(p._handle)))==0
  processes.append((name,p));return p
 def runphp(name,args):
  p=spawn(name,[PHP,*phpflags(root),*args]);assert p.wait(timeout=90)==0,'LOCAL_PHP_'+name.upper()+'_STOP'
 try:
  initialize=spawn('initialize',[MYSQL/'mysql_install_db.exe','--datadir='+str(root/'data'),'--skip-networking','--silent']);assert initialize.wait(timeout=90)==0,'LOCAL_DATABASE_INITIALIZE_FAILED'
  runid=root.name.rsplit('-',1)[1];dbname='oroconnect_defense2_unified_'+runid;user='oc_unified_'+runid[:8];password=secrets.token_hex(32);shutdown=secrets.token_hex(32);setup=secrets.token_hex(32)
  (root/'init.sql').write_text("ALTER USER 'root'@'localhost' IDENTIFIED BY '"+shutdown+"';\nCREATE DATABASE "+dbname+" CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\nCREATE USER '"+user+"'@'127.0.0.1' IDENTIFIED BY '"+password+"';\nGRANT ALL ON "+dbname+".* TO '"+user+"'@'127.0.0.1';\nCREATE USER 'oro_local_stop'@'127.0.0.1' IDENTIFIED BY '"+shutdown+"';\nGRANT SHUTDOWN ON *.* TO 'oro_local_stop'@'127.0.0.1';\n",encoding='utf-8')
  (root/'my.ini').write_text('[mysqld]\nbasedir=C:/xampp/mysql\ndatadir='+(root/'data').as_posix()+f'\nport={DBPORT}\nbind-address=127.0.0.1\nskip-name-resolve\nskip-named-pipe\nskip-log-bin\nevent-scheduler=OFF\ninnodb-buffer-pool-size=32M\ninnodb-log-file-size=8M\nmax-connections=10\npid-file='+(root/'database.pid').as_posix()+'\nlog-error='+(root/'database.log').as_posix()+'\ninit-file='+(root/'init.sql').as_posix()+'\n',encoding='utf-8')
  (root/'shutdown.ini').write_text(f'[client]\nhost=127.0.0.1\nport={DBPORT}\nuser=oro_local_stop\npassword={shutdown}\nprotocol=tcp\n',encoding='utf-8')
  for name in ['identity','metadata']:(root/(name+'.key')).write_bytes(secrets.token_bytes(32))
  c={'environment':'isolated-development','production_enabled':False,'provider_dispatch_enabled':False,'mail_transport':'fake','db_host':'127.0.0.1','db_port':DBPORT,'db_name':dbname,'db_user':user,'db_password':password,
   'private_root':str(root),'private_datadir':str(root/'data'),'review_key':secrets.token_hex(32),'identity_key_file':str(root/'identity.key'),'identity_key_id':'fictional-local-key',
   'kyc_metadata_key_file':str(root/'metadata.key'),'kyc_metadata_key_id':'fictional-local-metadata','setup_token':setup,'automatic_approval_fixture_setup':True,'synthetic_reviewer_ids':[2],'synthetic_approval':{'enabled':False},
   'lan_development':{'enabled':True,'fictional_only':True,'host':HOST,'prefix':PREFIX,'api_port':33939,'expires_at':int(time.time())+12*3600}}
  config=root/'configuration.json';config.write_text(json.dumps(c),encoding='utf-8');env.update(OROCONNECT_UNIFIED_CONFIG=str(config),OROCONNECT_UNIFIED_NATIVE_SETUP=setup,OROCONNECT_LOCAL_LAN_ENABLED='1',OROCONNECT_ENV='testing')
  stage='DATABASE_START';db=spawn('database',[MYSQL/'mysqld.exe','--defaults-file='+(root/'my.ini').as_posix()])
  until=time.monotonic()+45
  while time.monotonic()<until:
   assert db.poll() is None,'LOCAL_DATABASE_START_FAILED'
   if (root/'database.pid').exists() and (root/'database.pid').read_text().strip()==str(db.pid):
    with socket.socket()as s:
     if s.connect_ex(('127.0.0.1',DBPORT))==0:break
   time.sleep(.2)
  else:raise RuntimeError('LOCAL_DATABASE_START_TIMEOUT')
  stage='SCHEMA_AND_FICTIONAL_SEED';runphp('seed',[B/'tools/local-development/seed.php']);env.pop('OROCONNECT_UNIFIED_NATIVE_SETUP')
  stage='HTTP';servers=[]
  for name,host in [('api-loopback','127.0.0.1'),('api-lan',HOST)]:servers.append(spawn(name,[PHP,*phpflags(root),'-S',host+':33939','-t',B/'backend',B/'backend/unified-router.php']))
  webenv=dict(env,VITE_API_BASE_URL='http://127.0.0.1:33939/api/index.php',VITE_LOCAL_FICTIONAL='1',NODE_OPTIONS='--max-old-space-size=192')
  spawn('admin',[NODE,B/'frontend/node_modules/vite/bin/vite.js','--host','127.0.0.1','--port','33940','--strictPort','--mode','unified'],B/'frontend',webenv)
  stage='EXPO_GO';mobileenv=dict(env,OROCONNECT_LOCAL_EXPO_GO='1',EXPO_PUBLIC_LOCAL_EXPO_GO='1',EXPO_PUBLIC_UNIFIED_LAB='1',EXPO_PUBLIC_UNIFIED_API_BASE='http://'+HOST+':33939/api/index.php',
   EXPO_OFFLINE='1',EXPO_NO_TELEMETRY='1',EXPO_NO_DOTENV='1',CI='1',REACT_NATIVE_PACKAGER_HOSTNAME=HOST,ORO_LOCAL_LAN_HOST=HOST,ORO_LOCAL_LAN_PREFIX=str(PREFIX),
   NODE_OPTIONS='--max-old-space-size=384 --require "'+(B/'tools/local-development/metro-network-scope.cjs').as_posix()+'"')
  spawn('expo',[NODE,B/'mobile/node_modules/expo/bin/cli','start','--go','--lan','--port','8081','--max-workers','1'],B/'mobile',mobileenv)
  stage='SERVING';record({'status':'LOCAL_SERVICES_STARTING_READINESS_PENDING','private_root':str(root),'admin_url':'http://127.0.0.1:33940','api_url':'http://'+HOST+':33939/api/index.php',
   'expo_url':'exp://'+HOST+':8081','database_port':DBPORT,'fictional_only':True,'real_provider_dispatch':False,'production':'R11_PRESERVED','job_memory_max_bytes':1024*1024**2,'processes':[{'service':n,'pid':p.pid}for n,p in processes if p.poll() is None],
   'stop_file':str(root/'STOP'),'private_accounts_file':str(root/'LOCAL-ACCOUNTS.PRIVATE.txt'),'expires_after_hours':12,'new_eas_builds':0})
  pressure=0
  while not(root/'STOP').exists() and time.monotonic()-start<12*3600:
   failed=[n for n,p in processes if n in ['database','api-loopback','api-lan','admin','expo'] and p.poll() is not None]
   if failed:reason='OWNED_SERVICE_EXITED_'+failed[0].upper();break
   pressure=pressure+1 if memory()<128*1024**2 else 0
   if pressure>=5:reason='HOST_MEMORY_RESERVE_LOST';break
   time.sleep(1)
 except Exception as e:
  reason=str(e) if str(e).replace('_','').isalnum() else 'LOCAL_SETUP_UNCONFIRMED'
 finally:
  if db is not None and db.poll() is None and(root/'shutdown.ini').exists():
   try:subprocess.run([str(MYSQL/'mysqladmin.exe'),'--defaults-extra-file='+(root/'shutdown.ini').as_posix(),'shutdown'],capture_output=True,timeout=15,creationflags=subprocess.CREATE_NO_WINDOW)
   except Exception:pass
  k.CloseHandle(job)
  for h in handles:h.close()
  record({'status':'LOCAL_SERVICES_CLOSED_PRESERVE','phase':stage,'safe_reason':reason,'private_root':str(root),'production':'R11_PRESERVED','new_eas_builds':0})
if __name__=='__main__':main()
