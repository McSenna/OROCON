"""One offline release JS/Hermes export; no APK, EAS or production request."""
from pathlib import Path
import ast,ctypes,hashlib,json,os,subprocess,sys,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[1];M=B/'mobile';r2=sys.argv[1:]==['--final-presentation-r2'];D=B/('docs/verification/restored-registration-export-20261211-r2'if r2 else'docs/verification/restored-registration-export-20261211-r1');D.mkdir(exist_ok=False)
assert sys.argv[1:]in([],['--final-presentation-r2'])
consolidated=sys.argv[1:]==['--consolidated-calendar-r3']
followup=sys.argv[1:]==['--camera-return-correction'];label='HERMES-EXPORT-CONSOLIDATED'if consolidated else'HERMES-EXPORT-CAMERA-RETURN'if followup else'HERMES-EXPORT'
O=D/(label+'.json');log=D/(label+'.log');out=M/('.build-private/v14-local-hermes-r2'if followup else'.build-private/restored-registration-20261211-r1')
if r2:out=M/'.build-private/restored-registration-20261211-r2'
if consolidated:out=M/'.build-private/v14-local-hermes-r3'
assert not O.exists()and not log.exists()and not out.exists(),'PRESERVE_PREVIOUS_EXPORT'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
files=[p for p in (M/'src').rglob('*')if p.is_file()]+[M/n for n in ['App.tsx','index.js','app.json','app.config.js','package.json','package-lock.json','metro.config.js','babel.config.js']]
pins={p.relative_to(M).as_posix():sha(p)for p in files}
if followup:
 prior=json.loads((D/'HERMES-EXPORT.json').read_bytes());assert prior['status']=='RESTORED_REGISTRATION_OFFLINE_HERMES_EXPORT_PASS'
 assert [name for name,pin in pins.items()if prior['source_pins'].get(name)!=pin]==['src/screens/CameraScreen.tsx'],'EXACT_CAMERA_RETURN_CORRECTION_REQUIRED'
binding=hashlib.sha256(json.dumps(pins,sort_keys=True).encode()).hexdigest()
tree=ast.parse((B/'tools/run-full-client-regression.py').read_text(encoding='utf-8'));exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,ast.ClassDef)and n.name in ['Basic','IO','Limits','Memory']],type_ignores=[]),'<owned-bounded-job>','exec'))
k=ctypes.WinDLL('kernel32',use_last_error=True);k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE;k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
def available():
 m=Memory();m.length=ctypes.sizeof(m);assert k.GlobalMemoryStatusEx(ctypes.byref(m));return m.available
quiet=0;end=time.monotonic()+40
while time.monotonic()<end:
 quiet=quiet+1 if available()>=320*1024**2 else 0
 if quiet>=3:break
 time.sleep(1)
assert quiet>=3,'HOST_RESERVE_REQUIRED_NO_EXPORT_STARTED'
env={key:value for key,value in os.environ.items()if not key.startswith(('OROCONNECT_','EXPO_PUBLIC_','EAS_','AWS_','VITE_'))and key not in ['EXPO_TOKEN','NODE_OPTIONS']}
env.update(CI='1',EXPO_OFFLINE='1',EXPO_NO_DOTENV='1',EXPO_NO_TELEMETRY='1',OROCONNECT_OFFICIAL_RELEASE_BUILD='1',OROCONNECT_RELEASE_VERSION_CODE='15',EAS_BUILD_PROFILE='consolidated-release',EXPO_PUBLIC_REGISTRATION_MODE='official-release',EXPO_PUBLIC_RELEASE_APPROVAL_SHA256=binding,EXPO_PUBLIC_UNIFIED_API_BASE='https://oroconnect.tech/api/index.php',EXPO_PUBLIC_RELEASE_SCOPE='basic-ocr-manual-review')
job=k.CreateJobObjectW(None,None);limit=Limits();limit.basic.flags=0x2000|0x200|0x10;limit.basic.affinity=1;limit.job_memory=1024**3;assert k.SetInformationJobObject(job,9,ctypes.byref(limit),ctypes.sizeof(limit))
began=time.monotonic();lowest=available();pressure=0;code=None;stop=None
try:
 with log.open('xb')as stream:
  p=subprocess.Popen(['C:/Program Files/nodejs/node.exe','--max-old-space-size=384',str(M/'node_modules/expo/bin/cli'),'export','--platform','android','--output-dir',str(out),'--max-workers','1'],cwd=M,env=env,stdout=stream,stderr=stream,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(p._handle)))==0
  print('RESTORED_REGISTRATION_HERMES_EXPORT_STARTED_NO_APK_NO_EAS',flush=True)
  while p.poll()is None:
   free=available();lowest=min(lowest,free);pressure=pressure+1 if free<128*1024**2 else 0
   if pressure>=5:stop='HOST_MEMORY_RESERVE_LOST';break
   if time.monotonic()-began>600:stop='EXPORT_DEADLINE';break
   time.sleep(1)
  code=p.poll()
finally:k.CloseHandle(job)
unchanged=all(sha(M/name)==pin for name,pin in pins.items())
result={'status':'RESTORED_REGISTRATION_OFFLINE_HERMES_EXPORT_PASS'if code==0 and unchanged else'EXPORT_STOP_PRESERVE_NO_RETRY','exit_code':code,'safe_stop':stop,'source_unchanged_during_export':unchanged,'seconds':round(time.monotonic()-began,1),'job_memory_max_bytes':limit.job_memory,'lowest_host_available_bytes':lowest,'source_pins':pins,'public_binding_not_approval':binding,'version_code_context':15,'official_api':'https://oroconnect.tech/api/index.php','policy_scope':'basic-ocr-manual-review','new_eas_builds':0,'apk_built':False,'android_native_runtime_tested':False,'production_changed':False,'output_files':[{'path':p.relative_to(out).as_posix(),'bytes':p.stat().st_size,'sha256':sha(p)}for p in out.rglob('*')if p.is_file()]if out.exists()else[]}
O.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8');print(json.dumps({key:value for key,value in result.items()if key not in ['source_pins','output_files']}));raise SystemExit(0 if result['status']=='RESTORED_REGISTRATION_OFFLINE_HERMES_EXPORT_PASS'else 1)
