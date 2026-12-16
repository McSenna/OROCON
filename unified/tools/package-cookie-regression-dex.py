"""D8-package actual corrected network classes and check defined/reference types.
This is Android bytecode verification, not an installed APK or Android VM test.
"""
from pathlib import Path
import hashlib,json,re,struct,subprocess
B=Path(__file__).resolve().parents[1];D=B/'.build-private/cookie-network-20261210';E=B/'docs/verification/android-cookie-crash-20261210';O=E/'CORRECTED-NETWORK-DEX.json';assert not O.exists()
C=B.parent/'.build/kyc-recovery-gradle/caches/modules-2/files-2.1';sdk=Path('C:/Users/USER/AppData/Local/Android/Sdk')
def one(g,a,v):
 files=list((C/g/a/v).glob('*/*.jar'));assert len(files)==1;return files[0]
files=[D/'react-network-0.81.5.jar',D/'okhttp-android-5.4.0-classes.jar',D/'okhttp-urlconnection-5.4.0.jar',D/'okhttp-java-net-cookiejar-5.4.0.jar',one('com.squareup.okio','okio-jvm','3.17.0'),one('org.jetbrains.kotlin','kotlin-stdlib','2.2.21')]
for name in ['okhttp-urlconnection','okhttp-java-net-cookiejar']:
 meta=json.loads((D/(name+'-5.4.0.module')).read_bytes());matches=[f for v in meta['variants']for f in v.get('files',[])if f['name']==name+'-5.4.0.jar'];assert matches
 digest=hashlib.sha256((D/(name+'-5.4.0.jar')).read_bytes()).hexdigest();assert all(f['sha256']==digest for f in matches)
dest=D/'corrected-network-dex';dest.mkdir()
command=['C:/Program Files/Android/Android Studio/jbr/bin/java.exe','-Xmx384m','-XX:+UseSerialGC','-XX:ActiveProcessorCount=1','-cp',str(sdk/'build-tools/36.0.0/lib/d8.jar'),'com.android.tools.r8.D8','--release','--min-api','24','--lib',str(sdk/'platforms/android-36/android.jar'),'--output',str(dest),*map(str,files)]
p=subprocess.run(command,capture_output=True,text=True,timeout=90,creationflags=subprocess.CREATE_NO_WINDOW);(E/'network-d8.log').write_text(p.stdout+p.stderr);assert p.returncode==0,'D8_NETWORK_PACKAGING_REQUIRED'
definitions=set();references=set();dex=[]
for path in dest.glob('classes*.dex'):
 data=path.read_bytes()
 def u32(at):return struct.unpack_from('<I',data,at)[0]
 sc,so=u32(56),u32(60);tc,to=u32(64),u32(68);cc,co=u32(96),u32(100)
 def string(i):
  at=u32(so+4*i)
  for _ in range(5):
   n=data[at];at+=1
   if n<128:break
  return data[at:data.index(0,at)].decode('utf-8',errors='replace')
 def typ(i):return string(u32(to+4*i))
 references.update(typ(i)for i in range(tc));definitions.update(typ(u32(co+32*i))for i in range(cc))
 dex.append({'file':path.name,'bytes':len(data),'sha256':hashlib.sha256(data).hexdigest()})
missing=sorted(t for t in references-definitions if t.startswith('Lokhttp3/')and t.endswith(';'))
assert not missing,missing
assert 'Lokhttp3/internal/Util;'not in references,'LEGACY_UTIL_REFERENCE_REINTRODUCED'
required=['Lokhttp3/JavaNetCookieJar;','Lokhttp3/java/net/cookiejar/JavaNetCookieJar;','Lcom/facebook/react/modules/network/ReactCookieJarContainer;']
assert all(t in definitions for t in required)
result={'status':'CORRECTED_ANDROID_NETWORK_DEX_LINKAGE_PASS','dex':dex,'okhttp_unresolved_class_references':missing,'legacy_missing_util_reference_absent':True,'actual_android_core':True,'rn_cookie_container_packaged':True,'android_min_api':24,'android_vm_or_device_executed':False,'full_signed_apk_tested':False,'new_eas_builds':0,'production_changed':False}
O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
