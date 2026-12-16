"""Bounded temporary Apache/PHP component probe; existing fictional DB only."""
from pathlib import Path
import ast,ctypes,hashlib,http.client,importlib.util,json,os,secrets,socket,subprocess,sys,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[2];T=Path(__file__).resolve().parent
def load(name,p):
 s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
access=load('apache_private_access',B/'tools/local-development/local-test-access.py');root,_,_=access.context()
revision='r1'
pdo_only=sys.argv[1:]==['--pdo-diagnostic-only']
database_resume=sys.argv[1:]==['--database-ocr-with-preserved-database']
if database_resume:
 previous=json.loads((B/'docs/verification/closed-apache-components-20261211-r3.json').read_bytes());assert previous['component_response']['driver_error']==2002
 state=json.loads((B/'docs/verification/local-development-20261210/LOCAL-SERVICES.json').read_bytes());assert state['status']=='LOCAL_SERVICES_CLOSED_PRESERVE'and state['safe_reason']=='EXPLICIT_STOP_OR_EXPIRY';revision='r4'
 with socket.socket()as port:port.bind(('127.0.0.1',33975))
 database_ini=root/'my-resume-r2.ini';assert database_ini.is_file()and'init-file='not in database_ini.read_text(),'EXISTING_DATABASE_NO_INITIALIZATION_REQUIRED'
elif pdo_only:
 previous=json.loads((B/'docs/verification/closed-apache-components-20261211-r2.json').read_bytes());assert previous['component_response']['phase']=='DATABASE'and previous['component_response']['checks_passed']==11;revision='r3'
elif sys.argv[1:]==['--with-preserved-http-diagnostics']:
 previous=json.loads((B/'docs/verification/closed-apache-components-20261211-r1.json').read_bytes());assert previous['safe_stop']=='ACTUAL_APACHE_COMPONENT_CHECK_REQUIRED';revision='r2'
else:assert not sys.argv[1:]
D=root/('closed-apache-components-'+revision);O=B/('docs/verification/closed-apache-components-20261211-'+revision+'.json')
assert not D.exists()and not O.exists(),'PRESERVE_APACHE_COMPONENT_ATTEMPT'
with socket.socket()as port:port.bind(('127.0.0.1',33941))
tree=ast.parse((B/'tools/run-full-client-regression.py').read_text());exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,ast.ClassDef)and n.name in['Basic','IO','Limits','Memory']],type_ignores=[]),'<bounded-apache>','exec'))
k=ctypes.WinDLL('kernel32',use_last_error=True);k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE;k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
def free():
 m=Memory();m.length=ctypes.sizeof(m);assert k.GlobalMemoryStatusEx(ctypes.byref(m));return m.available
assert free()>=(448 if database_resume else 320)*1024**2,'APACHE_MEMORY_RESERVE_REQUIRED'
D.mkdir();access.private_acl(D);web=D/'web';web.mkdir();(D/'tmp').mkdir()
(web/'probe.php').write_bytes((T/'closed-apache-components.php').read_bytes())
token=secrets.token_hex(32);backend=B/'releases/official-coordinated-deployment-20261211-r6/payload/backend';tess=Path('C:/Program Files/Tesseract-OCR/tesseract.exe');assert tess.is_file()
phpini='\n'.join(['extension_dir="C:/xampp/php/ext"',*['extension='+v for v in['pdo_mysql','openssl','fileinfo','gd','mbstring']],
 'display_errors=Off','log_errors=On','zend.exception_ignore_args=On','memory_limit=96M','max_execution_time=20',
 'upload_max_filesize=4M','post_max_size=5M','allow_url_fopen=Off','disable_functions=mail,curl_exec,curl_multi_exec,stream_socket_client,fsockopen,pfsockopen',
 'upload_tmp_dir="'+(D/'tmp').as_posix()+'"','error_log="'+(D/'php.private.log').as_posix()+'"'])+'\n'
(D/'php.ini').write_text(phpini,encoding='utf-8',newline='\n')
config='\n'.join(['ServerRoot "C:/xampp/apache"','Listen 127.0.0.1:33941','ServerName 127.0.0.1',
 'PidFile "'+(D/'httpd.pid').as_posix()+'"','ErrorLog "'+(D/'apache.private.log').as_posix()+'"','LogLevel warn','ServerTokens Prod','ServerSignature Off','Timeout 20','KeepAlive Off','ThreadsPerChild 2','MaxConnectionsPerChild 20',
 *['LoadModule '+a+' "C:/xampp/apache/modules/'+b+'"'for a,b in[('authz_core_module','mod_authz_core.so'),('authz_host_module','mod_authz_host.so'),('env_module','mod_env.so')]],
 'LoadFile "C:/xampp/php/php8ts.dll"','LoadModule php_module "C:/xampp/php/php8apache2_4.dll"','PHPIniDir "'+D.as_posix()+'"',
 'DocumentRoot "'+web.as_posix()+'"','<Directory "'+web.as_posix()+'">','Require local','AllowOverride None','Options -Indexes','</Directory>',
 '<FilesMatch "\\.php$">','SetHandler application/x-httpd-php','</FilesMatch>',
 'SetEnv OROCONNECT_UNIFIED_CONFIG "'+(root/'configuration.json').as_posix()+'"',
 'SetEnv OROCONNECT_CLOSED_BACKEND "'+backend.as_posix()+'"','SetEnv OROCONNECT_CLOSED_APACHE_TOKEN '+token,
 'SetEnv OROCONNECT_CLOSED_TESSERACT "'+tess.as_posix()+'"','SetEnv OROCONNECT_CLOSED_TESSERACT_SHA256 '+hashlib.sha256(tess.read_bytes()).hexdigest()])+'\n'
(D/'httpd.conf').write_text(config,encoding='utf-8',newline='\n')
env={key:v for key,v in os.environ.items()if not key.startswith(('OROCONNECT_','EXPO_','EAS_','AWS_','VITE_'))};env['PATH']='C:\\xampp\\php;'+env.get('PATH','')
httpd='C:/xampp/apache/bin/httpd.exe';job=None;child=None;database=None;database_log=None;result=None;began=time.monotonic();low=free();shutdown_ok=None
def request(method,body=None,headers=None):
 conn=http.client.HTTPConnection('127.0.0.1',33941,timeout=25)
 try:
  conn.request(method,'/probe.php',body=body,headers=headers or{});response=conn.getresponse();raw=response.read(65537);assert len(raw)<=65536;return response.status,json.loads(raw)
 finally:conn.close()
try:
 syntax=subprocess.run([httpd,'-t','-f',str(D/'httpd.conf')],env=env,capture_output=True,timeout=15,creationflags=subprocess.CREATE_NO_WINDOW)
 (D/'syntax.private.log').write_bytes(syntax.stdout+syntax.stderr);assert syntax.returncode==0,'TEMPORARY_APACHE_CONFIG_SYNTAX_REQUIRED'
 job=k.CreateJobObjectW(None,None);limits=Limits();limits.basic.flags=0x2000|0x200|0x10;limits.basic.affinity=1;limits.job_memory=(768 if database_resume else 512)*1024**2
 assert k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits))
 if database_resume:
  database_log=(D/'database.private.log').open('xb')
  database=subprocess.Popen(['C:/xampp/mysql/bin/mysqld.exe','--defaults-file='+database_ini.as_posix()],cwd=root,env=env,stdout=database_log,stderr=database_log,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(database._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(database._handle)))==0
  until=time.monotonic()+35
  while time.monotonic()<until:
   assert database.poll()is None,'PRESERVED_DATABASE_START_FAILED'
   assert free()>=128*1024**2,'HOST_RESERVE_REQUIRED'
   try:
    with socket.create_connection(('127.0.0.1',33975),timeout=.2):break
   except OSError:time.sleep(.2)
  else:raise RuntimeError('PRESERVED_DATABASE_START_TIMEOUT')
 with(D/'process.private.log').open('xb')as log:
  child=subprocess.Popen([httpd,'-f',str(D/'httpd.conf'),'-DFOREGROUND'],env=env,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(child._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(child._handle)))==0
  print('TEMPORARY_LOOPBACK_APACHE_COMPONENT_PROBE_STARTED_NO_PRODUCTION_CHANGE',flush=True)
  for _ in range(100):
   low=min(low,free());assert free()>=128*1024**2,'HOST_RESERVE_REQUIRED'
   if child.poll()is not None:raise RuntimeError('TEMPORARY_APACHE_EXITED')
   try:
    with socket.create_connection(('127.0.0.1',33941),timeout=.2):break
   except OSError:time.sleep(.15)
  status,_=request('GET');assert status==404,'NONCELESS_ACCESS_MUST_BE_DENIED'
  h=load('apache_multipart',B/'tools/registration_http_scenario.py');body,kind=h.multipart({},(root/'fixtures/manual-face-local.png').read_bytes())
  # Existing multipart helper names its sole image field "image".
  body=body.replace(b'name="image"',b'name="photo"')
  if pdo_only:body=b'probe_mode=pdo_diagnostic';kind='application/x-www-form-urlencoded'
  if database_resume:body=b'probe_mode=database_ocr';kind='application/x-www-form-urlencoded'
  status,value=request('POST',body,{'Content-Type':kind,'X-OroConnect-Probe':token})
  (D/'http-response.private.json').write_text(json.dumps(dict(http_status=status,response=value),indent=2))
  assert status==200 and value.get('status')==('CLOSED_NATIVE_PDO_CONNECTION_PASS'if pdo_only else'CLOSED_APACHE_COMPONENTS_PASS'),'ACTUAL_APACHE_COMPONENT_CHECK_REQUIRED'
  result=value|dict(unauthenticated_request_denied=True,temporary_listener='127.0.0.1:33941',seconds=round(time.monotonic()-began,1),lowest_available_bytes=low,
   source_payload_manifest_sha256=hashlib.sha256((B/'releases/official-coordinated-deployment-20261211-r6/REVIEW-SHA256SUMS.txt').read_bytes()).hexdigest(),temporary_server_stopped=True)
except Exception as e:
 result=dict(status='CLOSED_APACHE_STOP_PRESERVE',safe_stop=str(e)if str(e).replace('_','').isalnum()else type(e).__name__,error_type=type(e).__name__,production_changed=False,automatic_retry=False)
 if 'value'in locals():result['component_response']=value
finally:
 if database is not None and database.poll()is None:
  try:
   stop=subprocess.run(['C:/xampp/mysql/bin/mysqladmin.exe','--defaults-extra-file='+(root/'shutdown.ini').as_posix(),'shutdown'],capture_output=True,timeout=15,creationflags=subprocess.CREATE_NO_WINDOW);shutdown_ok=stop.returncode==0;database.wait(timeout=5)
  except Exception:shutdown_ok=False
 if job:k.CloseHandle(job)
 if database_log:database_log.close()
 if child:
  try:child.wait(timeout=5)
  except subprocess.TimeoutExpired:pass
if database_resume:result.update(existing_database_temporarily_reused=True,database_initialized=False,temporary_database_shutdown_clean=shutdown_ok,prior_local_closed_state_preserved=True,photo_checks_repeated=False)
O.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8',newline='\n');print(json.dumps({key:v for key,v in result.items()if key!='checks'}));raise SystemExit(0 if result['status']in['CLOSED_APACHE_COMPONENTS_PASS','CLOSED_NATIVE_PDO_CONNECTION_PASS']else 1)
