"""Inspect actual signed v13 DEX for the exact cookie incident;no device changes."""
from pathlib import Path
import hashlib,json,re,struct,zipfile
B=Path(__file__).resolve().parents[2];R=B/'releases/android-final-v15-20261211-r3';O=R/'APK-COOKIE-LINKAGE.json';assert not O.exists()
v=json.loads((R/'APK-VERIFICATION.json').read_bytes());assert v['version_code']==15 and v['preserved_signer_matches']is True
apk=R/v['filename']
with apk.open('rb')as f:assert hashlib.file_digest(f,'sha256').hexdigest()==v['sha256']
names=['okhttp3.JavaNetCookieJar','okhttp3.java.net.cookiejar.JavaNetCookieJar','okhttp3.OkHttpClient','com.facebook.react.modules.network.ReactCookieJarContainer','expo.modules.oroconnectkyc.OroConnectKycModule','expo.modules.oroconnectkyc.GestureCamera']
targets={'L'+name.replace('.','/')+';':name for name in names};found={};legacy_reference=[];core_marker=False
with zipfile.ZipFile(apk)as z:
 for name in z.namelist():
  if not re.fullmatch(r'classes\d*\.dex',name):continue
  data=z.read(name)
  def u32(at):return struct.unpack_from('<I',data,at)[0]
  sc,so=u32(56),u32(60);tc,to=u32(64),u32(68);cc,co=u32(96),u32(100)
  def string(i):
   at=u32(so+4*i)
   for _ in range(5):
    b=data[at];at+=1
    if b<128:break
   return data[at:data.index(0,at)].decode('utf-8',errors='replace')
  def typ(i):return string(u32(to+4*i))
  for i in range(cc):
   desc=typ(u32(co+32*i))
   if desc in targets:found[targets[desc]]=name
  if any(typ(i)=='Lokhttp3/internal/Util;'for i in range(tc)):legacy_reference.append(name)
  core_marker=core_marker or b'okhttp/5.4.0'in data
assert not legacy_reference,'LEGACY_MISSING_COOKIE_UTIL_REFERENCE_IN_SIGNED_APK'
assert len(found)==len(names)and core_marker,'CORRECTED_NATIVE_COOKIE_AND_CAMERA_CLASSES_REQUIRED'
result={'status':'SIGNED_V15_APK_COOKIE_CRASH_LINKAGE_PASS_ANDROID_DEVICE_TEST_PENDING','build_id':v['build_id'],'sha256':v['sha256'],'version_code':15,'native_class_definitions':found,'okhttp_core_marker':'5.4.0','legacy_missing_util_reference_dex':legacy_reference,'android_execution_tested':False,'physical_login_tested':False,'production_changed':False}
O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
