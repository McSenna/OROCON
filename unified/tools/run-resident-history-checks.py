"""Bounded affected checks; no real provider, production database or browser."""
from pathlib import Path
import ast,ctypes,hashlib,json,os,subprocess,sys,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[1]
assert len(sys.argv)==2 and sys.argv[1] in ['r1','r2','r3']
O=B/'docs/verification/resident-service-history-20261211'/sys.argv[1];O.mkdir(parents=True,exist_ok=False)
tree=ast.parse((B/'tools/run-full-client-regression.py').read_text(encoding='utf-8'));exec(compile(ast.Module(body=[n for n in tree.body if isinstance(n,ast.ClassDef) and n.name in ['Basic','IO','Limits','Memory']],type_ignores=[]),'<owned-job-types>','exec'))
k=ctypes.WinDLL('kernel32',use_last_error=True);k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE;k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
env={key:value for key,value in os.environ.items() if not key.startswith(('OROCONNECT_','EXPO_','EAS_','VITE_','AWS_')) and key!='NODE_OPTIONS'}
env.update(CI='1',NODE_OPTIONS='--require "'+(B/'tools/tests/forbid-test-network.cjs').as_posix()+'"',ORO_TEST_NETWORK_AUDIT_FILE=str(O/'network.jsonl'))
php=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_sqlite','-d','extension=mbstring','-d','allow_url_fopen=0','-d','disable_functions=mail,fsockopen,pfsockopen,stream_socket_client,curl_exec,curl_multi_exec,exec,shell_exec,system,passthru,popen,proc_open']
cases=[('domain',php+[str(B/'backend/tests/ResidentServiceUsageTest.php')],B),('existing-records',php+[str(B/'backend/tests/AdministrativeRecordsTest.php')],B),
 ('frontend',['C:/Program Files/nodejs/node.exe','--max-old-space-size=192','node_modules/vitest/vitest.mjs','run','--maxWorkers=1','--no-file-parallelism','--reporter=json','--outputFile='+str(O/'vitest.json'),'src/admin/residents/ResidentServiceHistory.race.test.jsx','src/admin/residents/ResidentRecords.race.test.jsx'],B/'frontend')]
results=[]
for name,command,cwd in cases:
 m=Memory();m.length=ctypes.sizeof(m);assert k.GlobalMemoryStatusEx(ctypes.byref(m)) and m.available>=256*1024**2,'HOST_MEMORY_ADMISSION'
 job=k.CreateJobObjectW(None,None);limit=Limits();limit.basic.flags=0x2000|0x200|0x10;limit.basic.affinity=1;limit.job_memory=512*1024**2;assert k.SetInformationJobObject(job,9,ctypes.byref(limit),ctypes.sizeof(limit))
 code=None;reason=None;began=time.monotonic();pressure=0
 try:
  with (O/(name+'.log')).open('xb') as log:
   p=subprocess.Popen(command,cwd=cwd,env=env,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW|4)
   assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)));resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(p._handle)))==0
   while p.poll()is None:
    m=Memory();m.length=ctypes.sizeof(m);assert k.GlobalMemoryStatusEx(ctypes.byref(m));pressure=pressure+1 if m.available<128*1024**2 else 0
    if pressure>=5 or time.monotonic()-began>180:reason='RESOURCE_OR_DEADLINE_STOP';break
    time.sleep(1)
   code=p.poll()
 finally:k.CloseHandle(job)
 result={'test':name,'exit_code':code,'safe_stop':reason,'seconds':round(time.monotonic()-began,1)}
 if name=='frontend' and (O/'vitest.json').exists():
  v=json.loads((O/'vitest.json').read_bytes());result.update(total=v['numTotalTests'],passed=v['numPassedTests'],failed=v['numFailedTests'])
  if len(v['testResults'])!=2 or v['numTotalTests']!=11 or v['numPassedTests']!=11:result['exit_code']=code=1;result['safe_stop']='EXACT_SELECTED_TESTS_NOT_CONFIRMED'
 elif code==0:
  for line in (O/(name+'.log')).read_text(encoding='utf-8',errors='replace').splitlines():
   try:receipt=json.loads(line)
   except ValueError:continue
   if isinstance(receipt,dict):result['receipt']=receipt
 results.append(result);print(json.dumps(result),flush=True)
 if code!=0:break
files=['backend/services/AdministrativeRecordService.php','backend/controllers/UnifiedServicesController.php','backend/routes/api.php','backend/tests/ResidentServiceUsageTest.php','frontend/src/admin/residents/ResidentServiceHistory.jsx','frontend/src/admin/residents/ResidentServiceHistory.race.test.jsx','frontend/src/admin/residents/ResidentRecords.jsx']
report={'status':'PASS' if len(results)==len(cases) and all(r['exit_code']==0 for r in results) else 'FAIL_PRESERVE','results':results,'source_sha256':{name:hashlib.sha256((B/name).read_bytes()).hexdigest() for name in files},'production_changed':False,'mariadb_tested':False,'compiled_browser_tested':False,'sms_sent':0}
(O/'RESULT.json').write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps({k:v for k,v in report.items() if k!='source_sha256'}));raise SystemExit(0 if report['status']=='PASS' else 1)
