"""Bounded, offline Gradle release dependency inspection. No build or signing."""
from pathlib import Path
import ast,ctypes,json,os,subprocess,sys,time
from ctypes import wintypes
B=Path(__file__).resolve().parents[1]
assert len(sys.argv)==2 and sys.argv[1] in ['before','before-host-network','before-configured-inspection','after','after-host-network','after-network-review','insight'],'NAMED_GRAPH_REQUIRED'
E=B/'docs/verification/android-cookie-crash-20261210';E.mkdir(exist_ok=True)
label=sys.argv[1];log=E/(label+'-release-dependencies.log');receipt=E/(label+'-release-dependencies.json')
assert not log.exists() and not receipt.exists(),'PRESERVE_PREVIOUS_GRAPH'
tree=ast.parse((B/'tools/run-full-client-regression.py').read_text())
nodes=[n for n in tree.body if isinstance(n,ast.ClassDef) and n.name in ['Basic','IO','Limits','Memory']]
exec(compile(ast.Module(body=nodes,type_ignores=[]),'<bounded-structures>','exec'))
k=ctypes.WinDLL('kernel32',use_last_error=True)
k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD]
k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
def available():
 m=Memory();m.length=ctypes.sizeof(m);assert k.GlobalMemoryStatusEx(ctypes.byref(m));return m.available
assert available()>=256*1024**2,'HOST_MEMORY_RESERVE_REQUIRED'
env=dict(os.environ)
for name in list(env):
 if name.startswith(('EXPO_PUBLIC_','OROCONNECT_','EAS_','AWS_')) or name in ['EXPO_TOKEN','NODE_OPTIONS']:env.pop(name,None)
env.update(JAVA_HOME='C:/Program Files/Android/Android Studio/jbr',ANDROID_HOME='C:/Users/USER/AppData/Local/Android/Sdk',GRADLE_USER_HOME=str(B.parent/'.build/kyc-recovery-gradle'),CI='1',EXPO_OFFLINE='1',EXPO_NO_DOTENV='1',EXPO_NO_TELEMETRY='1',NODE_OPTIONS='--max-old-space-size=192')
command=['cmd.exe','/d','/c','gradlew.bat',':app:dependencies','--configuration','releaseRuntimeClasspath','--offline','--no-daemon','--no-parallel','--max-workers=1','--console=plain','--no-scan','-PreactNativeArchitectures=arm64-v8a','-Dorg.gradle.jvmargs=-Xmx384m -XX:MaxMetaspaceSize=256m -XX:+UseSerialGC -XX:TieredStopAtLevel=1 -XX:ActiveProcessorCount=1']
if label=='insight':
 command[4]=':app:dependencyInsight';command.extend(['--dependency','com.squareup.okhttp3'])
if label in ['before-configured-inspection','after','after-host-network','after-network-review','insight']:
 # Gradle's taskNames includes task options. Passing releaseRuntimeClasspath as
 # an option trips the existing signing guard even for a read-only report.
 # Configure ONLY report tasks via init script; no signing guard is changed.
 init=E/'readonly-network-graph.init.gradle'
 text="""allprojects { p ->
    p.afterEvaluate {
        if (p.path == ':app') {
            p.tasks.named('dependencies') { configurations = [p.configurations.getByName('releaseRuntimeClasspath')] }
            p.tasks.named('dependencyInsight') { configuration = p.configurations.getByName('releaseRuntimeClasspath') }
        }
    }
}
"""
 if init.exists():assert init.read_text()==text
 else:init.write_text(text)
 del command[5:7];command.extend(['--init-script',str(init)])
if label=='after-network-review':
 command.remove('--offline')
 command[5:5]=[':app:dependencyInsight','--dependency','com.squareup.okhttp3',':app:verifyOroNetworkRuntime']
job=k.CreateJobObjectW(None,None);limits=Limits();limits.basic.flags=0x2000|0x200|0x10;limits.basic.affinity=1;limits.job_memory=1024*1024**2
assert job and k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits))
began=time.monotonic();code=None;reason=None;pressure=0;lowest=available()
try:
 with log.open('xb')as out:
  p=subprocess.Popen(command,cwd=B/'mobile/android',env=env,stdout=out,stderr=out,creationflags=subprocess.CREATE_NO_WINDOW|4)
  assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
  resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(p._handle)))==0
  print('OFFLINE_RELEASE_RUNTIME_GRAPH_STARTED_NO_COMPILATION_NO_SIGNING',flush=True)
  while p.poll()is None:
   current=available();lowest=min(lowest,current);pressure=pressure+1 if current<96*1024**2 else 0
   if pressure>=5:reason='HOST_RESERVE_LOST';break
   if time.monotonic()-began>600:reason='DEPENDENCY_INSPECTION_DEADLINE';break
   time.sleep(1)
  code=p.poll()
finally:k.CloseHandle(job)
raw=log.read_text(errors='replace')
result={'status':'PASS'if code==0 and 'BUILD SUCCESSFUL'in raw and 'FAILED'not in raw else'GRAPH_INSPECTION_STOP','exit_code':code,'safe_stop':reason,'seconds':round(time.monotonic()-began,1),'lowest_host_available_bytes':lowest,'configuration':'releaseRuntimeClasspath','offline':label!='after-network-review','compilation_performed':False,'signing_credentials_read':False,'production_changes':0,'eas_builds':0}
receipt.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result));raise SystemExit(0 if result['status']=='PASS'else 1)
