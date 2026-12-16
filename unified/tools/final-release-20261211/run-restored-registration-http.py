"""One bounded acceptance of changed forms through existing isolated services."""
from pathlib import Path
import ast,ctypes,importlib.util,json,os,subprocess,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[2];D=B/'docs/verification'
O=D/'restored-registration-http-resource-20261211-r1.json';log=D/'restored-registration-http-20261211-r1.log'
assert not O.exists()and not log.exists(),'PRESERVE_ACCEPTANCE'
spec=importlib.util.spec_from_file_location('local_access',B/'tools/local-development/local-test-access.py');helper=importlib.util.module_from_spec(spec);spec.loader.exec_module(helper)
root,accounts,state=helper.context();directory=root/'restored-registration-ui-20261211-r1';assert not directory.exists();directory.mkdir();helper.private_acl(directory)
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_PUBLIC_','AWS_','EAS_','VITE_'))and k not in ['NODE_OPTIONS','EXPO_TOKEN']};env.update(CI='1',EXPO_OFFLINE='1',EXPO_NO_DOTENV='1',OROCONNECT_UNIFIED_CONFIG=str(root/'configuration.json'))
seed=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=mbstring',str(Path(__file__).with_name('fixture-restored-registration.php'))],env=env,capture_output=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW)
assert seed.returncode==0 and json.loads(seed.stdout)['status']=='ONE_LOCAL_FICTIONAL_MASTERLIST_ROW_CREATED','PRESERVE_FICTIONAL_SEED_FAILURE'
helper.private_acl(directory/'MASTERLIST.PRIVATE.json')
tree=ast.parse((B/'tools/run-full-client-regression.py').read_text(encoding='utf-8'));exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,ast.ClassDef)and n.name in ['Basic','IO','Limits','Memory']],type_ignores=[]),'<bounded>','exec'))
k=ctypes.WinDLL('kernel32',use_last_error=True);k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE;k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
def memory():
 m=Memory();m.length=ctypes.sizeof(m);assert k.GlobalMemoryStatusEx(ctypes.byref(m));return m.available
assert memory()>=256*1024**2,'HOST_RESERVE_REQUIRED'
job=k.CreateJobObjectW(None,None);limit=Limits();limit.basic.flags=0x2000|0x200|0x10;limit.basic.affinity=1;limit.job_memory=512*1024**2;assert k.SetInformationJobObject(job,9,ctypes.byref(limit),ctypes.sizeof(limit))
began=time.monotonic();code=None;stop=None;pressure=0
try:
 with log.open('xb')as stream:
  p=subprocess.Popen(['C:/Program Files/nodejs/node.exe','--max-old-space-size=192',str(Path(__file__).with_name('check-restored-registration-http.cjs'))],cwd=B/'mobile',env=env,stdout=stream,stderr=stream,creationflags=subprocess.CREATE_NO_WINDOW|4);assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(p._handle)))==0
  print('RESTORED_FORM_ISOLATED_HTTP_ACCEPTANCE_STARTED_NO_REAL_EMAIL_SMS_OR_PRODUCTION',flush=True)
  while p.poll()is None:
   pressure=pressure+1 if memory()<128*1024**2 else 0
   if pressure>=5:stop='HOST_RESERVE_LOST';break
   if time.monotonic()-began>240:stop='LOCAL_ACCEPTANCE_DEADLINE';break
   time.sleep(1)
  code=p.poll()
finally:k.CloseHandle(job)
result={'status':'PASS'if code==0 else'STOP_PRESERVE','exit_code':code,'safe_stop':stop,'seconds':round(time.monotonic()-began,1),'native_camera_tested':False,'real_gmail_delivery':False,'production_changed':False,'automatic_retry':False};O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result));raise SystemExit(0 if code==0 else 1)
