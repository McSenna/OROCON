"""One launch of a verified development-signed diagnostic in a fresh offline guest.

Private ADB server, no USB selection, guest-only network rejection before install.
Original published JS/config are retained; this is not a signed release acceptance.
"""
from pathlib import Path
import ctypes,hashlib,json,os,re,socket,subprocess,time,threading
from ctypes import wintypes
B=Path(__file__).resolve().parents[1];D=B.parents[2]/'.build-exact-v11-x86'
E=B/'docs/verification/android-runtime-crash-20261209'
verified=json.loads((E/'VERIFIED-V11-X86-DIAGNOSTIC-APK.json').read_bytes())
assert verified['publishable'] is False and verified['exact_published_v11_hermes_bundle'] is True
apk=B/verified['apk_relative_to_unified'] if 'apk_relative_to_unified' in verified else D/'android/app/build/outputs/apk/runtimeDiagnostic/app-runtimeDiagnostic.apk'
assert apk.resolve().is_relative_to(B.parents[2].resolve()),'WORKSPACE_DIAGNOSTIC_ONLY'
assert hashlib.sha256(apk.read_bytes()).hexdigest()==verified['apk_sha256']
root=B/'.build-private/offline-v11-x86-runtime-r1'
out=E/'OFFLINE-V11-X86-RUNTIME-RESULT.json'
assert not root.exists() and not out.exists(),'PRESERVE_PREVIOUS_RUNTIME_ATTEMPT'
sdk=Path('C:/Users/USER/AppData/Local/Android/Sdk')
image=B/'.build-private/android-runtime-emulator/image/x86_64'
image_receipt=json.loads((image.parent.parent/'IMAGE-DOWNLOAD-RESULT.json').read_bytes())
assert image_receipt['status']=='OFFICIAL_ANDROID_11_EMULATOR_IMAGE_VERIFIED'
assert 'AndroidVersion.ApiLevel=30' in (image/'source.properties').read_text()
class Memory(ctypes.Structure):
 _fields_=[('length',wintypes.DWORD),('load',wintypes.DWORD)]+[(n,ctypes.c_ulonglong)for n in ['total','available','page_total','page_available','virtual_total','virtual_available','extended']]
class Basic(ctypes.Structure):
 _fields_=[('per_process',ctypes.c_longlong),('per_job',ctypes.c_longlong),('flags',wintypes.DWORD),('min_working',ctypes.c_size_t),('max_working',ctypes.c_size_t),('active',wintypes.DWORD),('affinity',ctypes.c_size_t),('priority',wintypes.DWORD),('scheduling',wintypes.DWORD)]
class IO(ctypes.Structure):_fields_=[(n,ctypes.c_ulonglong)for n in ['read_ops','write_ops','other_ops','read_bytes','write_bytes','other_bytes']]
class Limits(ctypes.Structure):_fields_=[('basic',Basic),('io',IO),('process_memory',ctypes.c_size_t),('job_memory',ctypes.c_size_t),('peak_process',ctypes.c_size_t),('peak_job',ctypes.c_size_t)]
k=ctypes.WinDLL('kernel32',use_last_error=True)
k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE
k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.SetInformationJobObject.restype=wintypes.BOOL
k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.AssignProcessToJobObject.restype=wintypes.BOOL
k.CloseHandle.argtypes=[wintypes.HANDLE];k.CloseHandle.restype=wintypes.BOOL
k.TerminateJobObject.argtypes=[wintypes.HANDLE,wintypes.UINT];k.TerminateJobObject.restype=wintypes.BOOL
k.GlobalMemoryStatusEx.argtypes=[ctypes.POINTER(Memory)];k.GlobalMemoryStatusEx.restype=wintypes.BOOL
resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];resume.restype=ctypes.c_long
def memory():
 value=Memory();value.length=ctypes.sizeof(value);assert k.GlobalMemoryStatusEx(ctypes.byref(value));return value
# The existing pagefile can back the bounded guest; no host setting is changed.
# A continuous monitor below protects a stronger 128MiB reserve during adb waits.
v=memory();admission_began=time.monotonic()
while (v.available<640*1024**2 or v.page_available<3*1024**3) and time.monotonic()-admission_began<45:
 time.sleep(2);v=memory()
assert v.available>=640*1024**2 and v.page_available>=3*1024**3,'LOCAL_RUNTIME_MEMORY_ADMISSION_REQUIRED_NO_EMULATOR_STARTED'
for port in (5039,5582,5583):
 with socket.socket() as s:s.bind(('127.0.0.1',port))
root.mkdir();(root/'.htaccess').write_text('Require all denied\n',encoding='ascii')
avds=root/'avd';avd=avds/'OroConnectOfflineV11.avd';avd.mkdir(parents=True)
(avds/'OroConnectOfflineV11.ini').write_text('avd.ini.encoding=UTF-8\npath='+str(avd)+'\ntarget=android-30\n',encoding='utf-8')
(avd/'config.ini').write_text('\n'.join([
 'AvdId=OroConnectOfflineV11','avd.ini.encoding=UTF-8','abi.type=x86_64','hw.cpu.arch=x86_64',
 'hw.cpu.ncore=1','hw.ramSize=768','hw.lcd.width=720','hw.lcd.height=1280','hw.lcd.density=320',
 'hw.gpu.enabled=yes','hw.gpu.mode=swiftshader','hw.audioInput=no','hw.audioOutput=no',
 'hw.camera.back=none','hw.camera.front=none','disk.dataPartition.size=2147483648',
 'image.sysdir.1='+str(image),'tag.id=google_apis','tag.display=Google APIs','PlayStore.enabled=false',
 'showDeviceFrame=no','fastboot.forceColdBoot=yes'])+'\n',encoding='utf-8')
env=dict(os.environ)
env.update(ANDROID_AVD_HOME=str(avds),ANDROID_USER_HOME=str(root/'android-user'),
 ANDROID_EMULATOR_HOME=str(root/'emulator-user'),ANDROID_ADB_SERVER_PORT='5039',
 ADB_SERVER_SOCKET='tcp:127.0.0.1:5039')
job=k.CreateJobObjectW(None,None);limits=Limits();limits.basic.flags=0x2000|0x200;limits.job_memory=1536*1024**2
assert job and k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits))
handles=[];processes=[];began=time.monotonic();phase='PRIVATE_ADB_SERVER';launch_attempts=0
monitor_done=threading.Event();monitor_reason=[];lowest_available=[v.available]
def monitor():
 low=0
 while not monitor_done.wait(1):
  available=memory().available;lowest_available[0]=min(lowest_available[0],available)
  low=low+1 if available<128*1024**2 else 0
  if low>=5 or time.monotonic()-began>=420:
   monitor_reason.append('HOST_MEMORY_RESERVE_LOST' if low>=5 else 'LOCAL_RUNTIME_DEADLINE')
   k.TerminateJobObject(job,31);return
watcher=threading.Thread(target=monitor,daemon=True);watcher.start()
report={'status':'OFFLINE_DIAGNOSTIC_RUNTIME_STOP_PRESERVE','physical_crash_cause':'UNCONFIRMED',
 'production_changed':False,'eas_builds':0,'login_attempts':0,'service_records_created':0,
 'raw_device_logs_saved':False,'original_production_signer':False,'publishable':False}
def owned(command,name):
 log=(root/name).open('xb');handles.append(log)
 p=subprocess.Popen(command,env=env,stdout=log,stderr=log,creationflags=subprocess.CREATE_NO_WINDOW|4)
 processes.append(p);assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(p._handle)))
 assert resume(wintypes.HANDLE(int(p._handle)))==0;return p
def guard():
 assert not monitor_reason,'CONTINUOUS_RESOURCE_MONITOR_STOP'
 assert time.monotonic()-began<420,'LOCAL_RUNTIME_DEADLINE'
 assert memory().available>=96*1024**2,'LOCAL_RUNTIME_MEMORY_RESERVE_LOST'
 assert all(p.poll() is None for p in processes),'OWNED_RUNTIME_PROCESS_EXITED'
def adb(args,required=True,timeout=20):
 guard()
 p=subprocess.run([str(sdk/'platform-tools/adb.exe'),'-P','5039','-s','emulator-5582',*args],env=env,
  capture_output=True,timeout=timeout,creationflags=subprocess.CREATE_NO_WINDOW)
 assert len(p.stdout)<=8*1024**2 and len(p.stderr)<=1024**2,'ADB_OUTPUT_BOUND'
 if required:assert p.returncode==0,'SCOPED_ADB_OPERATION_FAILED'
 return p.stdout.decode('utf-8',errors='replace').strip()
def crashes(raw):
 # Reuse the tested sanitizer; arbitrary messages never leave process memory.
 js="let s='';process.stdin.setEncoding('utf8');process.stdin.on('data',d=>s+=d);process.stdin.on('end',()=>process.stdout.write(JSON.stringify(require('./tools/collect-android-crash.cjs').packageCrashes(s))));"
 p=subprocess.run(['C:/Program Files/nodejs/node.exe','--max-old-space-size=64','-e',js],cwd=B,
  input=raw,capture_output=True,text=True,timeout=15,creationflags=subprocess.CREATE_NO_WINDOW,check=True)
 return json.loads(p.stdout)
try:
 owned([str(sdk/'platform-tools/adb.exe'),'-L','tcp:127.0.0.1:5039','server','nodaemon'],'private-adb.log')
 for n in range(50):
  guard()
  try:
   with socket.create_connection(('127.0.0.1',5039),timeout=.2):break
  except OSError:time.sleep(.2)
 else:raise RuntimeError('PRIVATE_ADB_NOT_READY')
 phase='OWNED_FRESH_EMULATOR_BOOT'
 owned([str(sdk/'emulator/emulator.exe'),'-avd','OroConnectOfflineV11','-port','5582','-memory','768','-cores','1',
  '-no-window','-no-audio','-no-snapshot','-no-boot-anim','-gpu','swiftshader','-camera-back','none',
  '-camera-front','none','-no-metrics'],'emulator-host.log')
 for n in range(120):
  if adb(['shell','getprop','sys.boot_completed'],False)=='1':break
  time.sleep(2)
 else:raise RuntimeError('OWNED_GUEST_BOOT_TIMEOUT')
 assert adb(['shell','getprop','ro.kernel.qemu'])=='1' and adb(['shell','getprop','ro.build.version.sdk'])=='30'
 phase='OFFLINE_GUEST_ADMISSION'
 adb(['root']);time.sleep(2)
 for n in range(20):
  if adb(['shell','id','-u'],False)=='0':break
  time.sleep(.5)
 else:raise RuntimeError('GUEST_ROOT_REQUIRED_FOR_OFFLINE_GUARD')
 for family in ('iptables','ip6tables'):
  command=f'{family} -N OC_OFFLINE && {family} -A OC_OFFLINE -o lo -j ACCEPT && {family} -A OC_OFFLINE -j REJECT && {family} -I OUTPUT 1 -j OC_OFFLINE'
  adb(['shell',command])
  rules=adb(['shell',family,'-S','OC_OFFLINE'])
  assert '-A OC_OFFLINE -o lo -j ACCEPT' in rules and '-A OC_OFFLINE -j REJECT' in rules,'GUEST_NETWORK_REJECTION_REQUIRED'
  output=adb(['shell',family,'-S','OUTPUT'])
  assert next(line for line in output.splitlines() if line.startswith('-A OUTPUT'))=='-A OUTPUT -j OC_OFFLINE'
 report['guest_ipv4_ipv6_nonloopback_blocked_before_install']=True
 phase='DIAGNOSTIC_INSTALL'
 assert adb(['shell','pm','path','com.oroconnect.mobile'],False)=='','FRESH_GUEST_ONLY_NO_EXISTING_APP'
 assert 'Success' in adb(['install',str(apk)],timeout=60),'DIAGNOSTIC_INSTALL_REQUIRED'
 resolved=adb(['shell','cmd','package','resolve-activity','--brief','com.oroconnect.mobile']).splitlines()[-1]
 assert resolved=='com.oroconnect.mobile/'+verified['activity'],'VERIFIED_DIAGNOSTIC_ACTIVITY_REQUIRED'
 before=crashes(adb(['logcat','-b','crash','-d','-v','threadtime']))
 phase='ONE_OFFLINE_APPLICATION_LAUNCH';launch_attempts=1
 adb(['shell','am','start','-W','-n',resolved],False,40)
 for n in range(20):guard();time.sleep(1)
 after=crashes(adb(['logcat','-b','crash','-d','-v','threadtime']))
 old={c['raw_text_sha256'] for c in before};fresh=[c for c in after if c['raw_text_sha256'] not in old]
 alive=bool(re.fullmatch(r'\d+(?:\s+\d+)*',adb(['shell','pidof','com.oroconnect.mobile'],False)))
 ui={}
 if alive:
  adb(['shell','uiautomator','dump','/data/local/tmp/oc-window.xml'],False,30)
  tree=adb(['exec-out','cat','/data/local/tmp/oc-window.xml'],False)
  ui={'brand_present':'OroConnect' in tree,'welcome_present':bool(re.search('Welcome|Get [Ss]tarted',tree)),
   'login_present':bool(re.search('Sign [Ii]n|Login',tree)),'crash_dialog_present':bool(re.search('keeps stopping|has stopped|Close app',tree)),
   'raw_ui_printed':False}
 report.update(status='DIAGNOSTIC_APPLICATION_CRASH_REPRODUCED' if fresh else 'DIAGNOSTIC_OFFLINE_PROCESS_ALIVE' if alive else 'DIAGNOSTIC_LAUNCH_UNCONFIRMED',
  new_package_crashes=fresh,application_process_alive=alive,public_fresh_guest_ui=ui,
  apk_sha256=verified['apk_sha256'],exact_published_v11_hermes_bundle=True,android_api=30)
except Exception as error:
 report.update(failure_phase=phase,exception_type=type(error).__name__,safe_code=str(error) if re.fullmatch('[A-Z_]+',str(error)) else 'UNCONFIRMED_NO_RAW_LOG_OUTPUT')
finally:
 monitor_done.set();watcher.join(timeout=3)
 k.CloseHandle(job)
 for p in processes:
  try:p.wait(timeout=10)
  except subprocess.TimeoutExpired:pass
 for f in handles:f.close()
 report.update(owned_processes_closed=all(p.poll() is not None for p in processes),launch_attempts=launch_attempts,
  seconds=round(time.monotonic()-began,1),process_group_memory_max_bytes=1536*1024**2,automatic_retry=False,
  initial_available_host_bytes=v.available,lowest_available_host_bytes=lowest_available[0],
  continuous_monitor_stop=monitor_reason[0] if monitor_reason else None)
 with out.open('x') as f:json.dump(report,f,indent=2)
 print(json.dumps(report),flush=True)
raise SystemExit(0 if report.get('application_process_alive') or report.get('new_package_crashes') else 1)
