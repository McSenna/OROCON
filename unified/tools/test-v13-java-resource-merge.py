"""Reproduce the EAS resource conflict with real AGP, then test the exact fix.
Only the failed resource-merge task is exercised. No app/key/cloud/production use.
"""
from pathlib import Path
import ast,ctypes,hashlib,json,os,re,subprocess,sys,time,zipfile
from ctypes import wintypes
B=Path(__file__).resolve().parents[1];E=B/'docs/verification/android-cookie-crash-20261210'
C=B.parent/'.build/kyc-recovery-gradle';D=B/'.build-private/cookie-network-20261210'
assert not sys.argv[1:]or len(sys.argv)==3 and sys.argv[1]=='--run-id'and re.fullmatch('[a-z0-9-]{1,50}',sys.argv[2]),'EXPLICIT_LOCAL_TEST_RUN_REQUIRED'
run='initial'if not sys.argv[1:]else sys.argv[2]
if sys.argv[1:]:E=E/'regression-runs'/run;E.mkdir(parents=True,exist_ok=False)
P=B/('.build-private/v13-java-resource-merge'+(''if run=='initial'else'-'+run));P.mkdir(exist_ok=False)
target='META-INF/versions/9/OSGI-INF/MANIFEST.MF'
source=B/'mobile/android/app/build.gradle';text=source.read_text(encoding='utf-8')
block=re.search(r'    packagingOptions \{\n(        resources \{.*?\n        \})',text,re.S).group(1)
assert "excludes += '"+target+"'" in block and len(re.findall('excludes',block))==1
paths=[D/(n+'-5.4.0.jar')for n in ['okhttp-urlconnection','okhttp-java-net-cookiejar','okhttp-coroutines']]
paths+=list((C/'caches/modules-2/files-2.1/org.jspecify/jspecify/1.0.0').glob('*/*.jar'))
assert len(paths)==4 and all(p.is_file()for p in paths)
inventory=[]
for p in paths:
 with zipfile.ZipFile(p)as z:
  assert target in z.namelist()
  inventory.append({'filename':p.name,'sha256':hashlib.sha256(p.read_bytes()).hexdigest(),'conflicting_resource_sha256':hashlib.sha256(z.read(target)).hexdigest()})
(P/'settings.gradle').write_text("rootProject.name='OroResourceMergeRegression'\ninclude ':app'\n")
(P/'build.gradle').write_text("buildscript { repositories { google(); mavenCentral() }; dependencies { classpath 'com.android.tools.build:gradle:8.11.0' } }\n")
(P/'local.properties').write_text('sdk.dir=C:/Users/USER/AppData/Local/Android/Sdk\n')
(P/'app/src/main/resources/META-INF/services').mkdir(parents=True)
(P/'app/src/main/AndroidManifest.xml').write_text('<manifest xmlns:android="http://schemas.android.com/apk/res/android"/>')
(P/'app/src/main/resources/META-INF/services/oroconnect.packaging.RegressionMarker').write_text('preserve-service-descriptors\n')
(P/'app/src/main/resources/oroconnect-regression.txt').write_text('preserve-ordinary-resources\n')
app="""apply plugin: 'com.android.application'
android {
 namespace 'invalid.fixture.resourcecheck'
 compileSdk 36
 defaultConfig { applicationId 'invalid.fixture.resourcecheck'; minSdk 24; targetSdk 36; versionCode 1; versionName 'test' }
 if (providers.gradleProperty('oroCorrectedPackaging').isPresent()) {
  packagingOptions {
"""+block+"""
  }
 }
}
dependencies { implementation files("""+','.join(json.dumps(p.as_posix())for p in paths)+") }\n"
(P/'app/build.gradle').write_text(app,encoding='utf-8')
tree=ast.parse((B/'tools/run-full-client-regression.py').read_text(encoding='utf-8'));nodes=[n for n in tree.body if isinstance(n,ast.ClassDef)and n.name in ['Basic','IO','Limits','Memory']];exec(compile(ast.Module(body=nodes,type_ignores=[]),'<bounded>','exec'))
k=ctypes.WinDLL('kernel32',use_last_error=True);k.CreateJobObjectW.argtypes=[ctypes.c_void_p,wintypes.LPCWSTR];k.CreateJobObjectW.restype=wintypes.HANDLE;k.SetInformationJobObject.argtypes=[wintypes.HANDLE,ctypes.c_int,ctypes.c_void_p,wintypes.DWORD];k.AssignProcessToJobObject.argtypes=[wintypes.HANDLE,wintypes.HANDLE];k.CloseHandle.argtypes=[wintypes.HANDLE]
def available():
 v=Memory();v.length=ctypes.sizeof(v);assert k.GlobalMemoryStatusEx(ctypes.byref(v));return v.available
assert available()>=256*1024**2,'HOST_RESERVE_REQUIRED'
env=dict(os.environ)
for key in list(env):
 if key.startswith(('OROCONNECT_','EAS_','AWS_','EXPO_'))or key=='NODE_OPTIONS':env.pop(key,None)
(P/'android-user').mkdir()
env.update(JAVA_HOME='C:/Program Files/Android/Android Studio/jbr',ANDROID_HOME='C:/Users/USER/AppData/Local/Android/Sdk',ANDROID_USER_HOME=str(P/'android-user'),GRADLE_USER_HOME=str(C),CI='1')
wrapper=B/'mobile/android/gradlew.bat';rows=[]
for corrected in [False,True]:
 label='corrected'if corrected else'negative'
 log=E/('AGP-JAVA-RESOURCE-MERGE-'+label+'.log');assert not log.exists()
 cmd=['cmd.exe','/d','/c',str(wrapper),'-p',str(P),':app:mergeReleaseJavaResource','--offline','--no-daemon','--no-parallel','--max-workers=1','--console=plain','--no-scan','-Dorg.gradle.jvmargs=-Xmx384m -XX:MaxMetaspaceSize=256m -XX:+UseSerialGC -XX:ActiveProcessorCount=1 -XX:TieredStopAtLevel=1']
 if corrected:cmd+=['-PoroCorrectedPackaging=1']
 job=k.CreateJobObjectW(None,None);limits=Limits();limits.basic.flags=0x2000|0x200|0x10;limits.basic.affinity=1;limits.job_memory=896*1024**2;assert job and k.SetInformationJobObject(job,9,ctypes.byref(limits),ctypes.sizeof(limits))
 began=time.monotonic();lowest=available();pressure=0;stop=None;code=None
 try:
  with log.open('xb')as f:
   process=subprocess.Popen(cmd,cwd=B/'mobile/android',env=env,stdout=f,stderr=f,creationflags=subprocess.CREATE_NO_WINDOW|4)
   assert k.AssignProcessToJobObject(job,wintypes.HANDLE(int(process._handle)))
   resume=ctypes.WinDLL('ntdll').NtResumeProcess;resume.argtypes=[wintypes.HANDLE];assert resume(wintypes.HANDLE(int(process._handle)))==0
   print('REAL_AGP_RESOURCE_MERGE_'+label.upper()+'_STARTED_NO_APK_NO_KEY',flush=True)
   while process.poll()is None:
    free=available();lowest=min(lowest,free);pressure=pressure+1 if free<96*1024**2 else 0
    if pressure>=5:stop='HOST_RESERVE_LOST';break
    if time.monotonic()-began>300:stop='MERGE_DEADLINE';break
    time.sleep(1)
   code=process.poll()
 finally:k.CloseHandle(job)
 raw=log.read_text(encoding='utf-8',errors='replace')
 row={'stage':label,'exit_code':code,'seconds':round(time.monotonic()-began,1),'lowest_host_available_bytes':lowest,'safe_stop':stop,'exact_duplicate_reproduced':target in raw and '4 files found with path'in raw,'build_successful':'BUILD SUCCESSFUL'in raw}
 rows.append(row)
 (E/('AGP-JAVA-RESOURCE-MERGE-'+label+'.json')).write_text(json.dumps(row,indent=2)+'\n')
 print(json.dumps(row),flush=True)
 assert stop is None and (code==0 and row['build_successful']if corrected else code!=0 and row['exact_duplicate_reproduced']),'REAL_AGP_MERGE_EXPECTATION_FAILED'
outputs=list((P/'app/build/intermediates').rglob('*.jar'));merged=[]
for p in outputs:
 with zipfile.ZipFile(p)as z:
  names=set(z.namelist())
  if 'oroconnect-regression.txt'in names:
   assert target not in names and 'META-INF/services/oroconnect.packaging.RegressionMarker'in names
   assert z.read('oroconnect-regression.txt')==(P/'app/src/main/resources/oroconnect-regression.txt').read_bytes()
   merged.append({'file':p.relative_to(P).as_posix(),'sha256':hashlib.sha256(p.read_bytes()).hexdigest(),'ordinary_resource_preserved':True,'service_descriptor_preserved':True,'conflicting_osgi_metadata_absent':True})
assert merged,'ACTUAL_MERGE_OUTPUT_REQUIRED'
result={'status':'REAL_AGP_NEGATIVE_AND_CORRECTED_RESOURCE_MERGE_PASS','agp':'8.11.0','gradle':'8.14.3','exact_source_packaging_block_sha256':hashlib.sha256(block.encode()).hexdigest(),'source_sha256':hashlib.sha256(source.read_bytes()).hexdigest(),'excluded_path':target,'jars':inventory,'runs':rows,'merged_outputs':merged,'native_classes_removed':False,'full_application_assembly_tested':False,'android_runtime_tested':False,'cloud_builds':0,'production_changes':0}
(E/'AGP-JAVA-RESOURCE-MERGE-REGRESSION.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
