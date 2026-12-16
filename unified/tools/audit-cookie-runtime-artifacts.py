"""Exact APK class-definition and cached module dependency evidence. No execution."""
from pathlib import Path
import hashlib,json,re,struct,zipfile
B=Path(__file__).resolve().parents[1];E=B/'docs/verification/android-cookie-crash-20261210';E.mkdir(exist_ok=True)
C=B.parent/'.build/kyc-recovery-gradle/caches/modules-2/files-2.1'
edges=[]
groups=['com.amplifyframework.ui','com.amplifyframework','aws.smithy.kotlin','aws.sdk.kotlin','com.squareup.okhttp3','com.squareup.okio','com.facebook.react']
for group in groups:
 for p in (C/group).glob('*/*/*/*.module'):
  d=json.loads(p.read_bytes());owner=d.get('component',{})
  for v in d.get('variants',[]):
   for dep in v.get('dependencies',[]):
    if dep['group'] in groups:
     row={'from':group+':'+p.parents[2].name+':'+p.parents[1].name,'variant':v['name'],'to':dep['group']+':'+dep['module'],'version':dep.get('version',{}),'metadata_sha256':hashlib.sha256(p.read_bytes()).hexdigest()}
     if row not in edges:edges.append(row)
targets=['okhttp3.JavaNetCookieJar','okhttp3.internal.Util','okhttp3.internal._UtilCommonKt','okhttp3.OkHttpClient','okhttp3.internal.http.BridgeInterceptor','com.facebook.react.modules.network.ReactCookieJarContainer']
descriptors={'L'+n.replace('.','/')+';':n for n in targets}
apkpaths=[Path('C:/Users/USER/Downloads/application-f61f832c-1db6-423b-9612-970c4abfc81e.apk'),B/'releases/android-20261209-r6/OroConnect-1.0.0-v11-arm64.apk',B/'releases/android-v12-20261210-r1/OroConnect-1.0.0-v12-arm64.apk']
# v11 path is taken only from the existing comparison tool's explicit literal.
source=(B/'tools/compare-apk-startup-and-native.py').read_text()
for path in re.findall(r"Path\(['\"]([^'\"]+\.apk)['\"]\)",source):
 if Path(path).is_file() and Path(path) not in apkpaths:apkpaths.append(Path(path))
results=[]
for apk in apkpaths:
 if not apk.is_file():continue
 with apk.open('rb')as f:digest=hashlib.file_digest(f,'sha256').hexdigest()
 found={};refs={};markers=[]
 with zipfile.ZipFile(apk)as z:
  for name in z.namelist():
   if not re.fullmatch(r'classes\d*\.dex',name):continue
   data=z.read(name)
   def u32(at):return struct.unpack_from('<I',data,at)[0]
   sc,so=u32(56),u32(60);tc,to=u32(64),u32(68);cc,co=u32(96),u32(100)
   def string(i):
    at=u32(so+4*i)
    for _ in range(5):
     n=data[at];at+=1
     if n<128:break
    return data[at:data.index(0,at)].decode('utf-8',errors='replace')
   def typename(i):return string(u32(to+4*i))
   for i in range(cc):
    desc=typename(u32(co+32*i))
    if desc in descriptors:found[descriptors[desc]]=name
   for i in range(tc):
    desc=typename(i)
    if desc in descriptors:refs.setdefault(descriptors[desc],[]).append(name)
   for needle in [b'okhttp/4.9.2',b'okhttp/4.12.0',b'okhttp/5.4.0']:
    if needle in data:markers.append(needle.decode())
 result={'filename':apk.name,'sha256':digest,'class_definitions':{n:found.get(n)for n in targets},'class_references':refs,'version_markers':sorted(set(markers))}
 results.append(result)
report={'status':'EXACT_APK_COOKIE_CLASSES_AND_CACHED_DEPENDENCY_METADATA_INSPECTED','apks':results,'metadata_edges':edges,'android_runtime_executed':False,'production_changed':False,'eas_builds':0}
out=E/'APK-AND-METADATA-EVIDENCE-V10-V11-V12.json';assert not out.exists(),'PRESERVE_AUDIT';out.write_text(json.dumps(report,indent=2)+'\n')
print(json.dumps({'status':report['status'],'apks':results,'okhttp_introducers':[r for r in edges if r['to'].startswith('com.squareup.okhttp3') and not r['from'].startswith('com.squareup.okhttp3')]}))
