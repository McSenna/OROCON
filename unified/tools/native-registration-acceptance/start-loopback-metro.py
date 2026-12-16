"""One bounded OFFLINE Expo Go session. Never starts Android, builds, mail or SMS."""
from pathlib import Path
from ctypes import wintypes
import ctypes, hashlib, importlib.util, json, os, re, socket, subprocess, sys, time
B=Path(__file__).resolve().parents[2];R=B/'.build-private/native-registration-acceptance-v16-r1';D=R/'project'
OWNER='S-1-5-21-525161491-3375695521-667585846-1001'
def require(v,c):
 if not v:raise RuntimeError(c)
def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest()
class Memory(ctypes.Structure):
 _fields_=[('length',wintypes.DWORD),('load',wintypes.DWORD)]+[(n,ctypes.c_ulonglong)for n in ['total','available','page_total','page_available','virtual_total','virtual_available','extended']]
def memory():
 m=Memory();m.length=ctypes.sizeof(m);require(ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(m)),'MEMORY_INVENTORY_REQUIRED');return m
def check():
 require(os.name=='nt'and not ctypes.windll.shell32.IsUserAnAdmin(),'NORMAL_OWNER_SESSION_REQUIRED')
 p=subprocess.run(['whoami.exe','/user','/fo','csv','/nh'],capture_output=True,text=True,timeout=5,creationflags=subprocess.CREATE_NO_WINDOW)
 require(p.returncode==0 and OWNER in p.stdout,'EXPECTED_OWNER_REQUIRED')
 receipt=json.loads((R/'PREPARATION.json').read_bytes())
 for n,h in receipt['source_pins'].items():require(digest(D/n)==h,'REVIEWED_TEST_WORKSPACE_CHANGED')
 require((D/'node_modules/expo/bin/cli').is_file(),'EXISTING_EXPO_CLI_REQUIRED')
 # Reuse, but do not open, mailboxes/accounts. Verify only isolated config custody.
 s=json.loads((B/'docs/verification/local-development-20261210/LOCAL-SERVICES.json').read_bytes());private=Path(s['private_root'])
 require(private.parent==Path(os.environ['TEMP'])and private.name=='oroconnect-unified-local-7e54f43fd73875f0'and private.resolve()==private and not private.is_junction(),'EXISTING_PRIVATE_LOCALHOST_REQUIRED')
 p=private/'configuration.json';require(p.is_file()and p.resolve()==p and not p.is_symlink()and p.stat().st_size<65536,'LOCAL_CONFIGURATION_REQUIRED')
 spec=importlib.util.spec_from_file_location('local_private_access',B/'tools/local-development/local-test-access.py');access=importlib.util.module_from_spec(spec);spec.loader.exec_module(access)
 access.private_acl(private);access.private_acl(p)
 c=json.loads(p.read_bytes());require(c['environment']=='isolated-development'and c['production_enabled']is False and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake'and c['db_host']=='127.0.0.1'and c['db_port']==33975,'FICTIONAL_LOCALHOST_ONLY_REQUIRED')
 require(not(R/'STOP').exists(),'EXISTING_STOP_PRESERVED')
 return memory()
def serve():
 m=check();require(m.available>=512*1024**2 and m.page_available>=1024**3,'METRO_RESOURCE_ADMISSION_REQUIRED_NO_PROCESS_STARTED')
 with socket.socket()as s:s.bind(('127.0.0.1',8081))
 marker=R/'METRO-ATTEMPT.json'
 with marker.open('x',encoding='utf-8')as f:json.dump({'attempted':True,'port':8081,'new_apks':0,'production_changed':False},f)
 # Kernel job owns only this Metro process tree. Never stop unrelated services.
 class Basic(ctypes.Structure):_fields_=[('process',ctypes.c_longlong),('job',ctypes.c_longlong),('flags',wintypes.DWORD),('min',ctypes.c_size_t),('max',ctypes.c_size_t),('active',wintypes.DWORD),('affinity',ctypes.c_size_t),('priority',wintypes.DWORD),('scheduling',wintypes.DWORD)]
 class IO(ctypes.Structure):_fields_=[(n,ctypes.c_ulonglong)for n in ['r','w','o','rb','wb','ob']]
 class Limits(ctypes.Structure):_fields_=[('basic',Basic),('io',IO),('process_memory',ctypes.c_size_t),('job_memory',ctypes.c_size_t),('peak_process',ctypes.c_size_t),('peak_job',ctypes.c_size_t)]
 k=ctypes.WinDLL('kernel32',use_last_error=True)
 k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
 k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.SetInformationJobObject.restype=wintypes.BOOL
 k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.AssignProcessToJobObject.restype=wintypes.BOOL
 k.CloseHandle.argtypes=[wintypes.HANDLE];k.TerminateJobObject.argtypes=[wintypes.HANDLE,wintypes.UINT]
 job=k.CreateJobObjectW(None,None);limit=Limits();limit.basic.flags=0x2000|0x200|0x10;limit.basic.affinity=1;limit.job_memory=640*1024**2
 require(job and k.SetInformationJobObject(job,9,ctypes.byref(limit),ctypes.sizeof(limit)),'OWNED_METRO_JOB_REQUIRED')
 env={n:v for n,v in os.environ.items()if not n.startswith(('OROCONNECT_','EXPO_','EAS_','AWS_','VITE_'))and n not in ['NODE_OPTIONS','CI','REACT_NATIVE_PACKAGER_HOSTNAME']}
 env.update(EXPO_OFFLINE='1',EXPO_NO_TELEMETRY='1',CI='1',NODE_OPTIONS='--max-old-space-size=256',npm_config_offline='true',REACT_NATIVE_PACKAGER_HOSTNAME='127.0.0.1',EXPO_PUBLIC_NATIVE_REGISTRATION_ACCEPTANCE='1',EXPO_PUBLIC_LOCAL_EXPO_GO='1',EXPO_PUBLIC_UNIFIED_API_BASE='http://127.0.0.1:33939/api/index.php')
 command=['C:/Program Files/nodejs/node.exe','--max-old-space-size=256',str(D/'node_modules/expo/bin/cli'),'start','--offline','--localhost','--go','--port','8081','--max-workers','1']
 began=time.monotonic();low=0;lowest=m.available;child=None;reason='STOPPED'
 try:
  with(R/'METRO.PRIVATE.log').open('xb')as log:
   child=subprocess.Popen(command,cwd=D,env=env,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW|4)
   if not k.AssignProcessToJobObject(job,wintypes.HANDLE(int(child._handle))):
    child.kill();raise RuntimeError('OWNED_METRO_JOB_ADMISSION_REQUIRED')
   resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];require(resume(wintypes.HANDLE(int(child._handle)))==0,'OWNED_METRO_RESUME_REQUIRED')
   while time.monotonic()-began<4*3600 and not(R/'STOP').exists():
    m=memory();lowest=min(lowest,m.available);low=low+1 if m.available<128*1024**2 else 0
    if low>=5:reason='HOST_MEMORY_RESERVE_LOST';break
    if child.poll()is not None:reason='METRO_EXITED_PRESERVE_NO_RETRY';break
    time.sleep(1)
   else:reason='EXPLICIT_STOP_OR_SESSION_EXPIRED'
 finally:
  k.TerminateJobObject(job,31);k.CloseHandle(job)
  (R/'METRO-RESULT.json').write_text(json.dumps({'status':reason,'lowest_available_bytes':lowest,'native_tests_executed':False,'production_changed':False,'builds':0,'automatic_retry':False},indent=2)+'\n')
def main():
 require(sys.argv[1:]in[['--check'],['--start'],['--serve']],'EXPLICIT_METRO_MODE_REQUIRED')
 if sys.argv[1]=='--serve':serve();return
 m=check()
 if sys.argv[1]=='--check':print(json.dumps({'status':'LOCAL_EXPO_OWNER_CONTEXT_CHECKED','memory_admitted':m.available>=512*1024**2 and m.page_available>=1024**3,'metro_started':False,'device_accessed':False,'production_changed':False}));return
 require(not(R/'METRO-ATTEMPT.json').exists()and not(R/'METRO-SUPERVISOR.json').exists(),'PRESERVE_PREVIOUS_METRO_SESSION_NO_AUTOMATIC_RETRY')
 require(m.available>=512*1024**2 and m.page_available>=1024**3,'METRO_RESOURCE_ADMISSION_REQUIRED_NO_PROCESS_STARTED')
 with(R/'SUPERVISOR.PRIVATE.log').open('xb')as log:p=subprocess.Popen([sys.executable,'-I','-S','-B',str(Path(__file__).resolve()),'--serve'],stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW)
 receipt={'status':'ONE_LOCAL_METRO_SUPERVISOR_STARTED','pid':p.pid,'url':'exp://127.0.0.1:8081','device_accessed':False,'production_changed':False,'native_tests_executed':False,'new_apks':0,'automatic_retry':False}
 (R/'METRO-SUPERVISOR.json').write_text(json.dumps(receipt,indent=2)+'\n');print(json.dumps(receipt))
if __name__=='__main__':
 try:main()
 except Exception as e:
  code=str(e)if re.fullmatch('[A-Z0-9_]+',str(e))else'LOCAL_METRO_STOP_PRESERVE'
  print(json.dumps({'status':'STOP_PRESERVE_NO_RETRY','code':code,'production_changed':False,'sms_sent':0,'genuine_emails_sent':0}));raise SystemExit(1)
