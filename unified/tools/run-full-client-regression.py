"""Sequential JS regression sweep with real networking refused in Node children."""
from pathlib import Path
import ctypes,hashlib,json,os,re,subprocess,sys,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[1]
official_review=sys.argv[1:]==['website','--v14-consolidated-r2']
final_sweep=official_review or sys.argv[1:] in [['mobile','--v14-final-local-r6'],['mobile-types','--v14-final-local-r6']]
consolidated_followup=final_sweep or sys.argv[1:] in [['mobile','--v14-calendar-boundaries-r5'],['mobile-types','--v14-calendar-boundaries-r5'],['frontend','--v14-calendar-boundaries-r5']]
camera_followup=consolidated_followup or sys.argv[1:] in [['mobile','--v14-camera-return-r3'],['mobile-types','--v14-camera-return-r3'],['mobile','--v14-camera-return-r4']]
assert camera_followup or sys.argv[1:] in [['frontend'],['mobile'],['mobile-types'],['website'],['local-website'],['frontend','--preload-path-correction'],['mobile-types','--local-identity-transport'],['mobile','--identity-transport'],['frontend','--operational-redesign-r1'],['frontend','--operational-redesign-followup'],['local-website','--operational-redesign-r2'],['mobile','--v14-operational-ui-r1'],['mobile-types','--v14-operational-ui-r1'],['mobile','--v14-boundary-adapters-r2'],['frontend','--v14-intake-layout-r1']],'ONE_CLIENT_REQUIRED'
client=sys.argv[1];revision='r2' if any(v in sys.argv for v in ['--preload-path-correction','--local-identity-transport']) else 'r1'
folder='frontend-operational-redesign-followup' if '--operational-redesign-followup' in sys.argv else 'localhost-inspection-compile-r2' if '--operational-redesign-r2' in sys.argv else 'frontend-operational-redesign-r1' if '--operational-redesign-r1' in sys.argv else 'mobile-identity-transport-r1' if '--identity-transport' in sys.argv else 'localhost-inspection-compile-r1' if client=='local-website' else 'website-compile-r1' if client=='website' else f'{client}-full-regression-{revision}'
if '--v14-operational-ui-r1' in sys.argv:folder=client+'-v14-operational-ui-r1'
if '--v14-boundary-adapters-r2' in sys.argv:folder=client+'-v14-boundary-adapters-r2'
if '--v14-intake-layout-r1' in sys.argv:folder=client+'-v14-intake-layout-r1'
if camera_followup:folder=client+'-v14-camera-return-'+sys.argv[2][-2:]
if consolidated_followup:folder=client+'-v14-calendar-boundaries-r5'
if final_sweep:folder=client+'-v14-final-local-r6'
if official_review:folder='website-v14-consolidated-r2'
O=B/'docs/verification/local-baseline-20261209'/folder
assert not O.exists(),'PRESERVE_PREVIOUS_FULL_REGRESSION';O.mkdir()
cwd=B/('frontend' if client in ['website','local-website'] else 'mobile' if client=='mobile-types' else client);node='C:/Program Files/nodejs/node.exe'
env=dict(os.environ)
for key in list(env):
 if key.startswith(('EXPO_PUBLIC_','OROCONNECT_','VITE_')) or key in ['EXPO_TOKEN','EAS_BUILD','EAS_BUILD_PROFILE','NODE_OPTIONS']:env.pop(key,None)
env.update(CI='1',EXPO_OFFLINE='1',EXPO_NO_DOTENV='1',EXPO_NO_TELEMETRY='1',
 NODE_OPTIONS='--require "'+(B/'tools/tests/forbid-test-network.cjs').as_posix()+'"',ORO_TEST_NETWORK_AUDIT_FILE=str(O/'network-audit.jsonl'))
if client=='mobile-types':
 command=[node,'--max-old-space-size=384','node_modules/typescript/bin/tsc','--noEmit']
elif client in ['website','local-website']:
 command=[node,'--max-old-space-size=384',str(B/'tools/build-consolidated-local-website.cjs'),*(['--local-inspection']if client=='local-website'else[]),*(['--operational-redesign-r2']if '--operational-redesign-r2'in sys.argv else[])]
 if official_review:command+=['--v14-official-review']
elif client=='frontend':
 command=[node,'--max-old-space-size=192','node_modules/vitest/vitest.mjs','run','--maxWorkers=1','--no-file-parallelism','--reporter=json','--outputFile='+str(O/'vitest-result.json')]
 if '--v14-intake-layout-r1' in sys.argv:command+=['src/pages/RegistrationIntakeReview.test.jsx']
 if consolidated_followup:command+=['src/pages/RegistrationIntakeReview.test.jsx','src/router/PublicRoutes.race.test.jsx','src/components/LayoutPolicy.race.test.jsx','src/components/Layout.releasePolicy.race.test.jsx','src/pages/appointmentPolicy.race.test.jsx']
 if '--operational-redesign-followup'in sys.argv:command+=['src/pages/DefenseDashboard.race.test.jsx','src/pages/ServiceAnalytics.race.test.jsx','src/pages/DocumentFinance.race.test.jsx','src/utils/selectedReportPrint.race.test.jsx','src/test/CompleteAdminRoutes.race.test.jsx']
else:
 tests=sorted((cwd/'tests').glob('*.test.cjs'))
 if camera_followup:tests=[cwd/'tests/cameraReturnNavigation.test.cjs']
 if consolidated_followup:tests=[cwd/'tests'/(name+'.test.cjs')for name in ['appointmentCalendar','formsPhase4','v14OperationalUi','cameraReturnNavigation','orobot']]
 if final_sweep:tests=sorted((cwd/'tests').glob('*.test.cjs'))
 if '--v14-boundary-adapters-r2' in sys.argv:
  tests=[cwd/'tests'/(name+'.test.cjs')for name in ['dashboardStats','registrationIntakeCaptureScreens','residentNotifications','formsPhase4','v14OperationalUi']]
 if '--identity-transport' in sys.argv:
  selected=['localExpoGo','localIdentityTransport','module01aIntegration','module01aFetchReceiver','kycFoundation','kycTransport']
  tests=[cwd/'tests'/(name+'.test.cjs')for name in selected];assert all(p.is_file()for p in tests)
 command=[node,'--max-old-space-size=192','--test','--test-concurrency=1','--test-reporter=tap',*[str(p) for p in tests]]
class Basic(ctypes.Structure):
 _fields_=[('per_process',ctypes.c_longlong),('per_job',ctypes.c_longlong),('flags',wintypes.DWORD),('min_working',ctypes.c_size_t),('max_working',ctypes.c_size_t),('active',wintypes.DWORD),('affinity',ctypes.c_size_t),('priority',wintypes.DWORD),('scheduling',wintypes.DWORD)]
class IO(ctypes.Structure):_fields_=[(n,ctypes.c_ulonglong)for n in ['read_ops','write_ops','other_ops','read_bytes','write_bytes','other_bytes']]
class Limits(ctypes.Structure):_fields_=[('basic',Basic),('io',IO),('process_memory',ctypes.c_size_t),('job_memory',ctypes.c_size_t),('peak_process',ctypes.c_size_t),('peak_job',ctypes.c_size_t)]
class Memory(ctypes.Structure):
 _fields_=[('length',wintypes.DWORD),('load',wintypes.DWORD)]+[(n,ctypes.c_ulonglong)for n in ['total','available','page_total','page_available','virtual_total','virtual_available','extended']]
k=ctypes.WinDLL('kernel32',use_last_error=True)
k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.SetInformationJobObject.restype=wintypes.BOOL
k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.AssignProcessToJobObject.restype=wintypes.BOOL
k.CloseHandle.argtypes=[wintypes.HANDLE];k.CloseHandle.restype=wintypes.BOOL
v=Memory();v.length=ctypes.sizeof(v);assert k.GlobalMemoryStatusEx(ctypes.byref(v))
assert v.available>=256*1024**2 and v.page_available>=2*1024**3,'CLIENT_TEST_MEMORY_ADMISSION_REQUIRED'
job=k.CreateJobObjectW(None,None);limits=Limits();limits.basic.flags=0x2000|0x200|0x10;limits.basic.affinity=1;limits.job_memory=768*1024**2
assert job and k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits))
began=time.monotonic();code=None;reason=None;pressure=0;lowest=v.available
try:
 with(O/'COMMAND.log').open('xb') as log:
  p=subprocess.Popen(command,cwd=cwd,env=env,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];resume.restype=ctypes.c_long;assert resume(wintypes.HANDLE(int(p._handle)))==0
  print(json.dumps({'status':'SEQUENTIAL_CLIENT_REGRESSION_STARTED','client':client,'real_network_forbidden':True}),flush=True)
  while p.poll() is None:
   v=Memory();v.length=ctypes.sizeof(v);assert k.GlobalMemoryStatusEx(ctypes.byref(v));lowest=min(lowest,v.available)
   pressure=pressure+1 if v.available<128*1024**2 else 0
   if pressure>=5:reason='HOST_MEMORY_RESERVE_LOST';break
   if time.monotonic()-began>900:reason='CLIENT_TEST_DEADLINE';break
   time.sleep(1)
  code=p.poll()
finally:k.CloseHandle(job)
report={'status':'PASS' if code==0 else 'FAIL_PRESERVE','client':client,'exit_code':code,'safe_stop':reason,
 'seconds':round(time.monotonic()-began,1),'lowest_host_available_bytes':lowest,'job_memory_max_bytes':768*1024**2,
 'cpu_affinity_count':1,'real_network_preload':True,'production_changes':0,'native_android_runtime_tested':False}
if client=='frontend' and (O/'vitest-result.json').exists():
 r=json.loads((O/'vitest-result.json').read_bytes());report.update(test_files=len(r['testResults']),tests=r['numTotalTests'],passed=r['numPassedTests'],failed=r['numFailedTests'])
 report['failures']=[{'file':Path(f['name']).relative_to(cwd).as_posix(),'tests':[t['fullName'] for t in f['assertionResults'] if t['status']=='failed']} for f in r['testResults'] if f['status']!='passed']
elif client=='mobile':
 text=(O/'COMMAND.log').read_text(encoding='utf-8',errors='replace')
 for key in ['tests','pass','fail','skipped']:
  value=re.search(r'^# '+key+r' (\d+)$',text,re.M);report[key]=int(value[1]) if value else None
 report['test_files']=len(tests);report['failing_test_names']=re.findall(r'^not ok \d+ - (.+)$',text,re.M)
if (O/'network-audit.jsonl').exists():
 audit=[json.loads(line) for line in (O/'network-audit.jsonl').read_text().splitlines()];report.update(node_processes_audited=len(audit),blocked_network_attempts=sum(v['blocked_network_attempts'] for v in audit))
report['source_pins']={p.relative_to(B).as_posix():hashlib.sha256(p.read_bytes()).hexdigest() for p in (cwd/'src').rglob('*') if p.is_file() and p.suffix in {'.js','.jsx','.ts','.tsx'}}
(O/'RESULT.json').write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
print(json.dumps({k:v for k,v in report.items() if k!='source_pins'}),flush=True)
raise SystemExit(0 if code==0 else 1)
