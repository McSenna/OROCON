"""Inspect exact published DEX tables and SDK disassembly; no runtime or rebuild.

Only fixed startup classes, symbolic calls and allowlisted public flags leave
the parser. All other disassembly and constants are discarded in memory.
"""
from pathlib import Path
import hashlib,json,re,struct,subprocess,time,zipfile
B=Path(__file__).resolve().parents[1];E=B/'docs/verification/android-runtime-crash-20261209'
root=B/'.build-private/v10-startup-dex-r1';assert not root.exists(),'PRESERVE_PREVIOUS_DEX_AUDIT'
apk=Path('C:/Users/USER/Downloads/application-f61f832c-1db6-423b-9612-970c4abfc81e.apk')
digest=hashlib.sha256()
with apk.open('rb') as f:
 while block:=f.read(1024*1024):digest.update(block)
assert digest.hexdigest()=='ea57c366ee733b2a9ca67d52beabf52ecedda14c425a908d7eb9ed79dd5b7bb9'
root.mkdir();(root/'.htaccess').write_text('Require all denied\n',encoding='ascii')
targets=['com.oroconnect.mobile.MainApplication','com.oroconnect.mobile.MainActivity',
 'com.oroconnect.mobile.BuildConfig','com.facebook.react.PackageList','expo.modules.ExpoModulesPackageList',
 'com.facebook.react.ReactNativeApplicationEntryPoint','expo.modules.oroconnectkyc.OroConnectKycModule',
 'expo.modules.oroconnectkyc.KycCaptureActivity','androidx.camera.lifecycle.ProcessCameraProvider',
 'com.google.mlkit.vision.face.FaceDetection','com.google.common.util.concurrent.ListenableFuture',
 'com.google.common.util.concurrent.Futures','com.swmansion.rnscreens.RNScreensPackage',
 'com.swmansion.gesturehandler.RNGestureHandlerPackage','com.swmansion.reanimated.ReanimatedPackage',
 'com.swmansion.worklets.WorkletsPackage']
descriptors={'L'+name.replace('.','/')+';':name for name in targets};found={};dex_files=[];definitions=0
def u32(data,at):return struct.unpack_from('<I',data,at)[0]
def dex_string(data,at):
 for _ in range(5):
  value=data[at];at+=1
  if value<128:break
 else:raise RuntimeError('INVALID_DEX_STRING_LENGTH')
 end=data.index(0,at);return data[at:end].decode('utf-8',errors='replace')
with zipfile.ZipFile(apk) as z:
 for name in z.namelist():
  if not re.fullmatch(r'classes(?:[1-9][0-9]*)?\.dex',name):continue
  data=z.read(name);assert data[:4]==b'dex\n' and u32(data,32)==len(data)
  string_count,string_off=u32(data,56),u32(data,60);type_count,type_off=u32(data,64),u32(data,68)
  class_count,class_off=u32(data,96),u32(data,100);assert class_count<=65536 and type_count<=65536 and string_count<=1000000
  selected=[]
  for index in range(class_count):
   type_index=u32(data,class_off+32*index);assert type_index<type_count
   string_index=u32(data,type_off+4*type_index);assert string_index<string_count
   descriptor=dex_string(data,u32(data,string_off+4*string_index));definitions+=1
   if descriptor in descriptors:found[descriptors[descriptor]]=name;selected.append(descriptor)
  if selected:
   path=root/name;path.write_bytes(data);dex_files.append((path,selected))
results={};tool='C:/Users/USER/AppData/Local/Android/Sdk/build-tools/36.0.0/dexdump.exe'
inspect=set(targets[:6]);allowed_flags={'APPLICATION_ID','DEBUG','IS_NEW_ARCHITECTURE_ENABLED','IS_HERMES_ENABLED','REACT_NATIVE_RELEASE_LEVEL','VERSION_CODE','VERSION_NAME'}
for path,selected in dex_files:
 wanted={descriptors[d] for d in selected}&inspect
 if not wanted:continue
 p=subprocess.Popen([tool,'-d','-n',str(path)],stdout=subprocess.PIPE,stderr=subprocess.DEVNULL,text=True,encoding='utf-8',errors='replace',creationflags=subprocess.CREATE_NO_WINDOW)
 current=None;member=None;began=time.monotonic()
 try:
  for line in p.stdout:
   assert time.monotonic()-began<90,'BOUNDED_DEX_DISASSEMBLY_REQUIRED'
   match=re.search(r"Class descriptor\s*:\s*'([^']+)'",line)
   if match:
    current=descriptors.get(match[1]);member=None
    if current in wanted:results[current]={'symbolic_calls':[],'class_references':[],'public_build_flags':{}}
    else:current=None
   if not current:continue
   row=results[current]
   field=re.search(r"^\s*name\s*:\s*'([^']+)'",line)
   if field:member=field[1]
   if 'invoke-' in line:
    call=re.search(r'(invoke-[\w/-]+[^\r\n]+)',line)
    if call and len(row['symbolic_calls'])<200:row['symbolic_calls'].append(call[1].strip())
   if 'const-class' in line or 'new-instance' in line:
    reference=re.search(r'L[A-Za-z0-9_$/]+;',line)
    if reference and reference[0] not in row['class_references']:row['class_references'].append(reference[0])
   value=re.search(r'^\s*value\s*:\s*(.+)$',line)
   if current.endswith('.BuildConfig') and member in allowed_flags and value:
    raw=value[1].strip()
    safe={'true':True,'false':False,'10':10,'"com.oroconnect.mobile"':'com.oroconnect.mobile','"stable"':'stable','"1.0.0"':'1.0.0'}
    row['public_build_flags'][member]=safe.get(raw,'UNRECOGNIZED_PUBLIC_FLAG_VALUE')
 finally:
  if p.poll() is None:p.kill()
  p.wait(timeout=10);p.stdout.close()
report={'status':'EXACT_OWNER_IDENTIFIED_V10_STARTUP_DEX_INSPECTED_NOT_RUNTIME_ACCEPTANCE',
 'apk_sha256':digest.hexdigest(),'class_definitions_inspected':definitions,
 'target_class_presence':{name:name in found for name in targets},'compiled_startup_classes':results,
 'all_target_startup_classes_found':all(name in found for name in targets[:6]),
 'arbitrary_constants_printed':False,'runtime_executed':False,'physical_crash_cause':'UNCONFIRMED',
 'production_requests':0,'eas_builds':0}
with(E/'EXACT-V10-STARTUP-DEX-AUDIT.json').open('x') as f:json.dump(report,f,indent=2)
print(json.dumps({k:v for k,v in report.items() if k!='compiled_startup_classes'}),flush=True)
