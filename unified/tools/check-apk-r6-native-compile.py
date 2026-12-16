"""One bounded local compile of the failed native module. No EAS build or signing."""
from pathlib import Path
import ctypes,json,os,subprocess,sys,time
from ctypes import wintypes
BASE=Path(__file__).resolve().parents[1]
ROOT=BASE/'releases/android-20261209-r6'
SOURCE=ROOT/'source'
def main():
    assert os.name=='nt'
    module_only=sys.argv[1:]==['--module-only']
    diagnostic=sys.argv[1:]==['--diagnostic']
    regenerated=sys.argv[1:]==['--regenerated-script-cache']
    online=sys.argv[1:]==['--focused-online']
    focused=sys.argv[1:] in (['--focused-native'],['--focused-online'])
    workspace_debug=sys.argv[1:] in (['--workspace-debug'],['--regenerated-script-cache'],['--focused-native'],['--focused-online'])
    debug_library=sys.argv[1:] in (['--debug-library'],['--diagnostic'],['--workspace-debug'],['--regenerated-script-cache'],['--focused-native'],['--focused-online'])
    assert not sys.argv[1:] or module_only or debug_library,'EXACT_LOCAL_MODULE_MODE_REQUIRED'
    label='NATIVE-FOCUSED-ONLINE-COMPILE'if online else 'NATIVE-FOCUSED-COMPILE'if focused else 'NATIVE-REGENERATED-SCRIPT-COMPILE'if regenerated else 'NATIVE-WORKSPACE-DEBUG-COMPILE'if workspace_debug else 'NATIVE-DEBUG-CONFIGURATION-DIAGNOSTIC'if diagnostic else 'NATIVE-DEBUG-LIBRARY-COMPILE'if debug_library else 'NATIVE-MODULE-COMPILE'if module_only else 'NATIVE-COMPILE'
    log=ROOT/(label+'.log');assert not log.exists(),'PRESERVE_EXISTING_LOCAL_COMPILE'
    env=dict(os.environ)
    env.update(json.loads((SOURCE/'eas.json').read_bytes())['build']['consolidated-release']['env'])
    for key in ['EXPO_TOKEN','OROCONNECT_KYC_DEVELOPMENT_BUILD','EXPO_PUBLIC_UNIFIED_LAB','EXPO_PUBLIC_GENUINE_DEVELOPMENT']:
        env.pop(key,None)
    env.update(JAVA_HOME='C:/Program Files/Android/Android Studio/jbr',ANDROID_HOME='C:/Users/USER/AppData/Local/Android/Sdk',
        GRADLE_USER_HOME=str(BASE.parent/'.build/kyc-recovery-gradle'),EAS_BUILD_PROFILE='consolidated-release',
        CI='1',EXPO_OFFLINE='1',EXPO_NO_DOTENV='1',EXPO_NO_TELEMETRY='1')
    if workspace_debug:
        preferences=ROOT/'private-android-preferences';preferences.mkdir(exist_ok=True)
        env['ANDROID_USER_HOME']=str(preferences)
    class Basic(ctypes.Structure):
        _fields_=[('per_process',ctypes.c_longlong),('per_job',ctypes.c_longlong),('flags',wintypes.DWORD),
          ('min_working',ctypes.c_size_t),('max_working',ctypes.c_size_t),('active',wintypes.DWORD),
          ('affinity',ctypes.c_size_t),('priority',wintypes.DWORD),('scheduling',wintypes.DWORD)]
    class IO(ctypes.Structure):
        _fields_=[(n,ctypes.c_ulonglong)for n in ['read_ops','write_ops','other_ops','read_bytes','write_bytes','other_bytes']]
    class Limits(ctypes.Structure):
        _fields_=[('basic',Basic),('io',IO),('process_memory',ctypes.c_size_t),('job_memory',ctypes.c_size_t),('peak_process',ctypes.c_size_t),('peak_job',ctypes.c_size_t)]
    k=ctypes.WinDLL('kernel32',use_last_error=True)
    k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
    k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.SetInformationJobObject.restype=wintypes.BOOL
    k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.AssignProcessToJobObject.restype=wintypes.BOOL
    k.CloseHandle.argtypes=[wintypes.HANDLE];k.CloseHandle.restype=wintypes.BOOL
    job=k.CreateJobObjectW(None,None);assert job
    limits=Limits();limits.basic.flags=0x2000|0x200;limits.job_memory=3*1024**3
    assert k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits))
    task=':oroconnect-kyc-native:compileDebugKotlin'if debug_library else ':oroconnect-kyc-native:compileReleaseKotlin'
    command=['cmd.exe','/d','/c','gradlew.bat',task,
        '--no-daemon','--no-parallel','--max-workers=1','--no-scan','--console=plain',
        '--project-cache-dir',str(ROOT/'private-project-cache'),'-PreactNativeArchitectures=arm64-v8a',
        '-Dorg.gradle.jvmargs=-Xmx1536m -XX:MaxMetaspaceSize=512m']
    if module_only or focused:command.append('--configure-on-demand')
    if diagnostic:command.extend(['--stacktrace','--offline'])
    if workspace_debug:command.extend(['--stacktrace','-Pkotlin.compiler.execution.strategy=in-process'])
    if workspace_debug and not online:command.append('--offline')
    started=time.monotonic();code=None;timed=False
    try:
        with log.open('xb')as output:
            p=subprocess.Popen(command,cwd=SOURCE/'android',env=env,stdout=output,stderr=output,creationflags=subprocess.CREATE_NO_WINDOW|0x4)
            if not k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle))):p.terminate();raise RuntimeError('OWNED_JOB_REQUIRED')
            resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];resume.restype=ctypes.c_long
            assert resume(wintypes.HANDLE(int(p._handle)))==0
            print('LOCAL_NATIVE_RELEASE_COMPILE_STARTED_ONE_WORKER_3GIB_BOUND_NO_CLOUD_BUILD',flush=True)
            try:code=p.wait(timeout=900)
            except subprocess.TimeoutExpired:timed=True
    finally:
        # Only this newly launched process tree belongs to the job. Shared
        # Gradle processes, production services and other applications are excluded.
        k.CloseHandle(job)
    text=log.read_text(encoding='utf-8',errors='replace')
    result={'status':'PASS'if code==0 and 'BUILD SUCCESSFUL'in text else 'LOCAL_COMPILE_STOP_PRESERVE',
        'task':task,'exit_code':code,'timed_out':timed,
        'seconds':round(time.monotonic()-started,2),'job_memory_max_bytes':3*1024**3,'workers':1,
        'cloud_builds_submitted':0,'signing_credentials_read':False,'apk_installed':False,
        'production_changed':False,'automatic_retry':False}
    result['configuration_on_demand']=module_only or focused
    with (ROOT/(label+'-RESULT.json')).open('x',encoding='utf-8')as f:json.dump(result,f,indent=2);f.write('\n')
    print(json.dumps(result));return 0 if result['status']=='PASS'else 1
if __name__=='__main__':raise SystemExit(main())
