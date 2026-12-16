"""Run real RN/OkHttp Java classes, original mismatch and matched adapter."""
from pathlib import Path
import hashlib,json,re,subprocess,sys,zipfile
B=Path(__file__).resolve().parents[1];C=B.parent/'.build/kyc-recovery-gradle/caches/modules-2/files-2.1';D=B/'.build-private/cookie-network-20261210';E=B/'docs/verification/android-cookie-crash-20261210'
assert not sys.argv[1:] or len(sys.argv)==3 and sys.argv[1]=='--run-id' and re.fullmatch('[A-Za-z0-9_-]{1,64}',sys.argv[2]),'EXPLICIT_REGRESSION_RUN_ID_REQUIRED'
if sys.argv[1:]:E=E/'regression-runs'/sys.argv[2];E.mkdir(parents=True,exist_ok=False)
O=E/'NATIVE-COOKIE-JVM-REGRESSION.json';assert not O.exists(),'PRESERVE_TEST_RESULT'
def cached(group,name,version,suffix):
 files=list((C/group/name/version).glob('*/*.'+suffix))
 if name=='react-android':files=[p for p in files if p.name.endswith('-release.aar')]
 assert len(files)==1,(name,files);return files[0]
paths={
 'core_android':cached('com.squareup.okhttp3','okhttp-android','5.4.0','aar'),
 'old_cookie':cached('com.squareup.okhttp3','okhttp-urlconnection','4.9.2','jar'),
 'okio':cached('com.squareup.okio','okio-jvm','3.17.0','jar'),
 'kotlin':cached('org.jetbrains.kotlin','kotlin-stdlib','2.2.21','jar'),
 'react':cached('com.facebook.react','react-android','0.81.5','aar')}
core=D/'okhttp-android-5.4.0-classes.jar'
with zipfile.ZipFile(paths['core_android'])as z:core.write_bytes(z.read('classes.jar'))
react=D/'react-network-0.81.5.jar'
with zipfile.ZipFile(paths['react'])as aar:
 import io
 with zipfile.ZipFile(io.BytesIO(aar.read('classes.jar')))as z,zipfile.ZipFile(react,'w')as out:
  for name in ['ReactCookieJarContainer','CookieJarContainer']:
   entry='com/facebook/react/modules/network/'+name+'.class';out.writestr(entry,z.read(entry))
base=[str(core),str(paths['okio']),str(paths['kotlin']),str(react)]
correct=[str(D/'okhttp-urlconnection-5.4.0.jar'),str(D/'okhttp-java-net-cookiejar-5.4.0.jar')]
classes=D/'test-classes';classes.mkdir(exist_ok=True)
java=Path('C:/Program Files/Android/Android Studio/jbr/bin');rows=[]
def run(name,command):
 log=E/(name+'.log')
 if log.exists():
  preserved=E/(name+'-initial-sandbox.log')
  if not preserved.exists():preserved.write_bytes(log.read_bytes())
 p=subprocess.Popen(command,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True,creationflags=subprocess.CREATE_NO_WINDOW)
 try:stdout,stderr=p.communicate(timeout=10)
 except subprocess.TimeoutExpired:
  if name=='corrected-native-cookie':
   trace=subprocess.run([str(java/'jcmd.exe'),str(p.pid),'Thread.print'],capture_output=True,text=True,timeout=10)
   (E/'corrected-cookie-slow-thread.txt').write_text(trace.stdout+trace.stderr)
  try:stdout,stderr=p.communicate(timeout=15)
  except subprocess.TimeoutExpired:
   p.kill();stdout,stderr=p.communicate(timeout=5)
   (E/(name+'-timeout.log')).write_text(stdout+stderr);print(stdout+stderr,flush=True);raise
 p.stdout=stdout;p.stderr=stderr
 log.write_text(p.stdout+p.stderr)
 print(p.stdout[-2200:]+p.stderr[-2000:],flush=True)
 rows.append({'stage':name,'exit_code':p.returncode});assert p.returncode==0,name
run('javac-native-cookie',[str(java/'javac.exe'),'-J-Xmx128m','-J-XX:+UseSerialGC','-cp',';'.join(base+correct),'-d',str(classes),str(B/'tools/tests/NativeCookieRegression.java')])
for label,core_path,extras,args in [('negative',core,[str(paths['old_cookie'])],['negative']),('corrected-android-cookie',core,correct,['android-cookie-only']),('corrected-jvm-http',D/'okhttp-jvm-5.4.0.jar',correct,[])]:
 runtime_base=[str(core_path)]+base[1:]
 run(label+'-native-cookie',[str(java/'java.exe'),'-Xmx96m','-XX:+UseSerialGC','-XX:ActiveProcessorCount=1','-cp',';'.join([str(classes)]+runtime_base+extras),'NativeCookieRegression']+args)
report={'status':'NATIVE_COOKIE_JVM_NEGATIVE_AND_CORRECTED_REGRESSION_PASS','stages':rows,'actual_react_android_classes':True,'actual_okhttp_android_cookie_classes':True,'negative_control':'Exact NoClassDefFoundError okhttp3/internal/Util','corrected_core_and_cookie_version':'5.4.0','transport':'Real loopback HTTP using official JVM variant and java.net.CookieManager through actual ReactCookieJarContainer;Android core cookie decoder separately executed','android_vm_or_physical_device_tested':False,'php_authentication_tested':False,'process_restart_persistence_tested':False,'production_requests':0,'eas_builds':0,'artifacts':{k:{'filename':p.name,'sha256':hashlib.sha256(p.read_bytes()).hexdigest()}for k,p in paths.items()}}
O.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report))
