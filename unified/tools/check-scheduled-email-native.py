"""Own a loopback-only disposable MariaDB fixture; never touch an existing DB."""
from pathlib import Path
import ctypes,hashlib,json,os,secrets,socket,subprocess,sys,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[1]
mode=sys.argv[1:]
assert mode in [[],['--cancel-race'],['--originator-regression'],['--cancel-race-after-originator']],'UNRECOGNIZED_FIXTURE_MODE'
cancel_race=mode in [['--cancel-race'],['--cancel-race-after-originator']]
revision=4 if mode==['--cancel-race-after-originator'] else 3 if mode==['--originator-regression'] else 2 if cancel_race else 1
ROOT=B/f'.build-private/scheduled-email-native-20261209-r{revision}'
label={1:'scheduled-email-native',2:'scheduled-email-native-cancel-race',3:'scheduled-email-native-originator',4:'scheduled-email-native-cancel-originator'}[revision]
OUT=B/('docs/verification/local-baseline-20261209/'+label)
assert not ROOT.exists() and not OUT.exists(),'PRESERVE_PREVIOUS_NATIVE_FIXTURE'
class Memory(ctypes.Structure):
 _fields_=[('length',wintypes.DWORD),('load',wintypes.DWORD)]+[(n,ctypes.c_ulonglong)for n in ['total','available','page_total','page_available','virtual_total','virtual_available','extended']]
k=ctypes.WinDLL('kernel32',use_last_error=True)
memory=Memory();memory.length=ctypes.sizeof(memory);assert k.GlobalMemoryStatusEx(ctypes.byref(memory))
# Retain the cap of the successful fixture. The later 256 MiB bootstrap attempt
# failed before a server started; its evidence must not be overwritten.
fixture_cap_mib=384
assert memory.available>=(fixture_cap_mib+256)*1024**2,'SEQUENTIAL_NATIVE_TEST_MEMORY_ADMISSION_REQUIRED_NO_SERVER_STARTED'
with socket.socket()as probe:probe.bind(('127.0.0.1',13317))
assert ROOT.resolve().is_relative_to(B.resolve())
ROOT.mkdir(parents=True);OUT.mkdir(parents=True)
(ROOT/'.htaccess').write_text('Require all denied\n',encoding='ascii')
password=secrets.token_hex(24)
(ROOT/'fixture-connection.json').write_text(json.dumps({'port':13317,'database':'oc_scheduled_local_20261209_r1','password':password,'cancel_race':cancel_race}),encoding='utf-8')
os.chmod(ROOT/'fixture-connection.json',0o600)
php=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql',
     '-d','zend.exception_ignore_args=1',str(B/'backend/tests/support/ScheduledEmailNativeFixture.php')]
report={'status':'FAIL','production_connections':0,'real_smtp_calls':0,'windows_service_installed':False}
server=None
workers=[]
class Basic(ctypes.Structure):
 _fields_=[('per_process',ctypes.c_longlong),('per_job',ctypes.c_longlong),('flags',wintypes.DWORD),('min_working',ctypes.c_size_t),('max_working',ctypes.c_size_t),('active',wintypes.DWORD),('affinity',ctypes.c_size_t),('priority',wintypes.DWORD),('scheduling',wintypes.DWORD)]
class IO(ctypes.Structure):_fields_=[(n,ctypes.c_ulonglong)for n in ['read_ops','write_ops','other_ops','read_bytes','write_bytes','other_bytes']]
class Limits(ctypes.Structure):_fields_=[('basic',Basic),('io',IO),('process_memory',ctypes.c_size_t),('job_memory',ctypes.c_size_t),('peak_process',ctypes.c_size_t),('peak_job',ctypes.c_size_t)]
k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.SetInformationJobObject.restype=wintypes.BOOL
k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.AssignProcessToJobObject.restype=wintypes.BOOL
k.CloseHandle.argtypes=[wintypes.HANDLE];k.CloseHandle.restype=wintypes.BOOL
job=k.CreateJobObjectW(None,None);limits=Limits();limits.basic.flags=0x2000|0x200;limits.job_memory=fixture_cap_mib*1024**2
assert job and k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits))
resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];resume.restype=ctypes.c_long
def spawn(command,**kwargs):
 p=subprocess.Popen(command,creationflags=subprocess.CREATE_NO_WINDOW|4,**kwargs)
 if not k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle))):
  p.terminate();raise RuntimeError('OWNED_FIXTURE_JOB_ADMISSION_FAILED')
 assert resume(wintypes.HANDLE(int(p._handle)))==0
 return p
def phase(mode,timeout=25):
 p=spawn(php+[mode,str(ROOT)],stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
 stdout,stderr=p.communicate(timeout=timeout)
 (OUT/(mode+'.log')).write_text(stdout+stderr,encoding='utf-8')
 assert p.returncode==0,'NATIVE_FIXTURE_PHASE_FAILED_'+mode
 return json.loads(stdout)
try:
 with(ROOT/'initialization.log').open('xb')as output:
  init=spawn(['C:/xampp/mysql/bin/mysql_install_db.exe','--datadir='+str(ROOT/'data'),'--port=13317','--password='+password,'--silent'],stdout=output,stderr=output)
  init.wait(timeout=60)
 assert init.returncode==0,'LOCAL_DATABASE_INITIALIZATION_STOP'
 config=ROOT/'data/my.ini';assert config.exists()
 with(ROOT/'server.log').open('xb')as output:
  server=spawn(['C:/xampp/mysql/bin/mysqld.exe','--defaults-file='+str(config),
   '--bind-address=127.0.0.1','--port=13317','--innodb-buffer-pool-size=16M','--key-buffer-size=4M',
   '--max-connections=8','--performance-schema=OFF','--console'],stdout=output,stderr=output)
 for _ in range(100):
  assert server.poll()is None,'OWNED_FIXTURE_SERVER_STOPPED'
  try:
   with socket.create_connection(('127.0.0.1',13317),timeout=.2):break
  except OSError:time.sleep(.1)
 else:raise RuntimeError('OWNED_FIXTURE_LISTENER_NOT_READY')
 report['setup']=phase('setup')
 for mode in ['worker1','worker2']:
  f=(OUT/(mode+'.log')).open('xb')
  p=spawn(php+[mode,str(ROOT)],stdout=f,stderr=f)
  workers.append((mode,p,f))
 for _ in range(100):
  if all((ROOT/(mode+'.ready')).exists()for mode,_,_ in workers):break
  assert all(p.poll()is None for _,p,_ in workers),'NATIVE_FIXTURE_WORKER_STOPPED_BEFORE_BARRIER'
  time.sleep(.05)
 else:raise RuntimeError('NATIVE_FIXTURE_WORKERS_NOT_READY')
 (ROOT/'release-workers').write_text('SYNTHETIC',encoding='ascii')
 for mode,p,f in workers:
  code=p.wait(timeout=20);f.close();assert code==0,'NATIVE_FIXTURE_CONCURRENT_WORKER_FAILED'
 report['verification']=phase('verify')
 report['status']='PASS'
except Exception as error:
 report['safe_reason']=str(error)if str(error).replace('_','').isalnum()else type(error).__name__
finally:
 for _,p,f in workers:
  if p.poll()is None:p.terminate();p.wait(timeout=10)
  if not f.closed:f.close()
 if server is not None and server.poll()is None:
  try:phase('shutdown',10);server.wait(timeout=10)
  except Exception:server.terminate();server.wait(timeout=10)
 k.CloseHandle(job)
 report['owned_server_stopped']=server is None or server.poll()is not None
 report['process_group_memory_max_bytes']=fixture_cap_mib*1024**2
 report['queue_source_sha256']=hashlib.sha256((B/'backend/services/scheduled/ScheduledEmailQueue.php').read_bytes()).hexdigest()
 (OUT/'RESULT.json').write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
 print(json.dumps(report),flush=True)
raise SystemExit(0 if report['status']=='PASS'else 1)
