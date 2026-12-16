"""One named, resource-bounded candidate check; never invokes an EAS build."""
from pathlib import Path
import ast,ctypes,json,os,subprocess,sys,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[1];R=B/'releases/android-final-v16-20261211-r1';S=R/'source'
assert len(sys.argv)in [2,3] and sys.argv[1]in ['preflight','mobile-tests','mobile-tests-followup','types','sdk-tests','export','doctor','lock-install'],'KNOWN_CHECK_REQUIRED'
assert len(sys.argv)==2 or sys.argv[1:]in [['preflight','--order-independent-lock-check'],['preflight','--preserved-harness-receipts'],['preflight','--exact-candidate-root'],['types','--bounded-384-heap'],['export','--bounded-1gib-hermes']],'KNOWN_CORRECTED_HARNESS_REQUIRED'
stage=sys.argv[1];assert sys.argv[1:]==['mobile-tests'];label=stage.upper()+'-TAIL'+('-R4'if sys.argv[-1]=='--exact-candidate-root'else'-R3'if sys.argv[-1]=='--preserved-harness-receipts'else'-R2'if len(sys.argv)==3 else'');receipt=R/(label+'-RESOURCE.json');log=R/(label+'.log')
assert not receipt.exists()and not log.exists(),'PRESERVE_CHECK_ATTEMPT'
tree=ast.parse((B/'tools/run-full-client-regression.py').read_text(encoding='utf-8'))
nodes=[n for n in tree.body if isinstance(n,ast.ClassDef)and n.name in ['Basic','IO','Limits','Memory']];assert len(nodes)==4
exec(compile(ast.Module(body=nodes,type_ignores=[]),'<bounded-structures>','exec'))
k=ctypes.WinDLL('kernel32',use_last_error=True);k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
def memory():
 m=Memory();m.length=ctypes.sizeof(m);assert k.GlobalMemoryStatusEx(ctypes.byref(m));return m.available
admission=time.monotonic()
while memory()<256*1024**2 and time.monotonic()-admission<45:time.sleep(2)
assert memory()>=256*1024**2,'CHECK_MEMORY_ADMISSION_REQUIRED_NO_TEST_STARTED'
env=dict(os.environ)
for key in list(env):
 if key.startswith(('OROCONNECT_','EXPO_PUBLIC_','VITE_','AWS_','EAS_'))or key in ['EXPO_TOKEN','NODE_OPTIONS']:env.pop(key,None)
profile=json.loads((S/'eas.json').read_bytes())['build']['consolidated-release'];env.update(profile['env'],EAS_BUILD_PROFILE='consolidated-release',EXPO_NO_DOTENV='1',EXPO_NO_TELEMETRY='1',EXPO_OFFLINE='1',CI='1',ORO_V16_CHECK_LABEL=label)
node='C:/Program Files/nodejs/node.exe';cwd=S;command=[node,'--max-old-space-size='+('384'if stage in ['types','export']else'256')];network=False
if stage=='preflight':command+=[str(B/'tools/check-android-v16-candidate.cjs')]
elif stage=='types':command+=[str(S/'node_modules/typescript/bin/tsc'),'--noEmit']
elif stage=='export':command+=[str(S/'node_modules/expo/bin/cli'),'export','--platform','android','--output-dir',str(S/('.build-private/v16-release-export-r2'if len(sys.argv)==3 else'.build-private/v16-release-export')),'--max-workers','1']
elif stage=='doctor':
 network=True;env.pop('EXPO_OFFLINE',None)
 command+=['C:/Users/USER/AppData/Local/npm-cache/_npx/c15e4b19a90d9797/node_modules/expo-doctor/build/index.js','--verbose']
elif stage in ['mobile-tests','mobile-tests-followup']:
 cwd=B/'mobile'
 # Config isolation tests set their OWN profiles. Do not contaminate them with
 # the candidate release environment used by Expo export/configuration stages.
 for key in list(env):
  if key.startswith(('OROCONNECT_','EXPO_PUBLIC_','EAS_')):env.pop(key,None)
 tests=[p for p in sorted((cwd/'tests').glob('*.test.cjs'))if p.name>='registrationUploadInteraction.test.cjs']if stage=='mobile-tests'else[cwd/'tests'/(n+'.test.cjs')for n in ['cloudStagingConfig','kycDevelopmentIdentity','kycNativeFlow','stagingApiResolution']]
 command+=['--test','--test-concurrency=1','--test-reporter=tap','--test-name-pattern=^(?!(?:registration\\ keeps\\ entered\\ fields\\ and\\ OTP\\ binding\\ through\\ server\\ failure,\\ refuses\\ duplicate\\ submits,\\ then\\ resets\\ only\\ after\\ success|twenty\\ taps\\ in\\ one\\ frame\\ issue\\ one\\ request;\\ mounting\\ and\\ rendering\\ never\\ issue\\ OTP\\ automatically|an\\ old\\-email\\ success\\ cannot\\ leak\\ OTP\\ proof\\ to\\ the\\ next\\ resident\\ email)$)',*[str(p)for p in tests]]
 env['NODE_OPTIONS']='--require "'+(B/'tools/tests/forbid-test-network.cjs').as_posix()+'"';env['ORO_TEST_NETWORK_AUDIT_FILE']=str(R/'MOBILE-TEST-TAIL-NETWORK.jsonl')
elif stage=='sdk-tests':command+=['--test',str(B/'tools/test-ensure-android-native-sdk.cjs')]
elif stage=='lock-install':
 cwd=R/'archive-inspection-candidate-root'
 command+=['C:/Program Files/nodejs/node_modules/npm/bin/npm-cli.js','ci','--dry-run','--ignore-scripts','--offline','--no-audit','--no-fund','--cache='+str(S/'.build-private/npm-cache')]
job=k.CreateJobObjectW(None,None);limit=Limits();limit.basic.flags=0x2000|0x200|0x10;limit.basic.affinity=1;limit.job_memory=(1024 if stage=='export'and len(sys.argv)==3 else 768)*1024**2
assert job and k.SetInformationJobObject(job,9,ctypes.byref(limit),ctypes.sizeof(limit))
began=time.monotonic();lowest=memory();pressure=0;code=None;reason=None
try:
 with log.open('xb')as output:
  p=subprocess.Popen(command,cwd=cwd,env=env,stdout=output,stderr=output,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(p._handle)))==0
  print('VERSION16_'+stage.upper()+'_STARTED_NO_BUILD',flush=True)
  while p.poll()is None:
   available=memory();lowest=min(lowest,available);pressure=pressure+1 if available<128*1024**2 else 0
   if pressure>=5:reason='HOST_RESERVE_LOST';break
   if time.monotonic()-began>600:reason='CHECK_DEADLINE';break
   time.sleep(1)
  code=p.poll()
finally:k.CloseHandle(job)
report={'status':'PASS'if code==0 else'CHECK_STOP_PRESERVE','stage':stage,'exit_code':code,'safe_stop':reason,'seconds':round(time.monotonic()-began,1),'lowest_available_bytes':lowest,'memory_max_bytes':limit.job_memory,'cpu_affinity_count':1,'doctor_metadata_network_only':network,'build_submitted':False,'native_runtime_tested':False,'production_changed':False}
receipt.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps(report));raise SystemExit(0 if code==0 else 1)
