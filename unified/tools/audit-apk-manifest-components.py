"""Pinned APK manifest component/resource coverage; offline, not runtime proof."""
from pathlib import Path
import hashlib,json,re,struct,subprocess,zipfile
B=Path(__file__).resolve().parents[1]
O=B/'docs/verification/android-runtime-crash-20261209/V10-V11-MANIFEST-COMPONENT-COVERAGE-r2.json'
assert not O.exists(),'PRESERVE_COMPONENT_AUDIT'
tool='C:/Users/USER/AppData/Local/Android/Sdk/build-tools/36.0.0/aapt2.exe'
specs=[(10,Path('C:/Users/USER/Downloads/application-f61f832c-1db6-423b-9612-970c4abfc81e.apk'),'ea57c366ee733b2a9ca67d52beabf52ecedda14c425a908d7eb9ed79dd5b7bb9'),
 (11,B/'releases/android-20261209-r6/OroConnect-1.0.0-v11-arm64.apk','a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925')]
def u32(raw,pos):return struct.unpack_from('<I',raw,pos)[0]
def string(raw,pos):
 for _ in range(5):
  value=raw[pos];pos+=1
  if value<128:break
 else:raise RuntimeError('INVALID_DEX_STRING')
 return raw[pos:raw.index(0,pos)].decode('utf-8',errors='replace')
rows=[]
for version,apk,pin in specs:
 with apk.open('rb')as f:assert hashlib.file_digest(f,'sha256').hexdigest()==pin
 classes=set()
 with zipfile.ZipFile(apk)as z:
  for info in z.infolist():
   if not re.fullmatch(r'classes(?:[2-9][0-9]*)?\.dex',info.filename):continue
   assert info.file_size<64*1024**2
   raw=z.read(info);assert raw[:4]==b'dex\n' and u32(raw,32)==len(raw)
   strings,types,count,start=u32(raw,60),u32(raw,68),u32(raw,96),u32(raw,100)
   assert count<=65536
   for i in range(count):
    typeid=u32(raw,start+i*32);nameid=u32(raw,types+typeid*4)
    classes.add(string(raw,u32(raw,strings+nameid*4)))
 def dump(*args):
  p=subprocess.run([tool,'dump',*args,str(apk)],capture_output=True,text=True,encoding='utf-8',errors='replace',timeout=30,check=True,creationflags=subprocess.CREATE_NO_WINDOW)
  assert len(p.stdout)<16*1024**2
  return p.stdout
 manifest=dump('xmltree','--file','AndroidManifest.xml');resources=dump('resources')
 components=[];component=None;depth=0;current_component=None
 for line in manifest.splitlines():
  match=re.match(r'(\s*)E: (\S+)',line)
  if match:
   current_depth=len(match[1])
   if component and current_depth<=depth:component=None;current_component=None
   if match[2]in ['application','activity','activity-alias','service','provider','receiver']:
    component=match[2];depth=current_depth;current_component=None
  name=re.search(r'A: (?:android:|http://schemas.android.com/apk/res/android:)(name|targetActivity)[^=]*="([A-Za-z0-9_.$]+)"',line)
  if component and name and len(line)-len(line.lstrip())==depth+2:
   value=name[2]
   if value.startswith('.'):value='com.oroconnect.mobile'+value
   descriptor='L'+value.replace('.','/')+';'
   current_component={'kind':component,'class':value,'packaged':descriptor in classes,'framework_class':value.startswith('android.'),'manifest_enabled':True}
   components.append(current_component)
  enabled=re.search(r'A: (?:android:|http://schemas.android.com/apk/res/android:)enabled[^=]*=(true|false)',line)
  if component and current_component and enabled and len(line)-len(line.lstrip())==depth+2:current_component['manifest_enabled']=enabled[1]=='true'
 refs=set(re.findall(r'@0x(7f[0-9a-fA-F]{6})',manifest))
 defined=set(re.findall(r'resource 0x(7f[0-9a-fA-F]{6})',resources))
 rows.append({'version_code':version,'apk_sha256':pin,'components':components,'unpackaged_enabled_nonframework_components':[v for v in components if not v['packaged']and not v['framework_class']and v['manifest_enabled']],
  'manifest_application_resource_references':len(refs),'missing_manifest_application_resource_ids':sorted(refs-defined)})
assert all(r['components']and r['manifest_application_resource_references']for r in rows),'NONEMPTY_MANIFEST_INSPECTION_REQUIRED'
report={'status':'PINNED_APK_MANIFEST_COMPONENT_AND_RESOURCE_COVERAGE_COMPLETED','builds':rows,
 'scope':'Checks declared component classes and app-owned resource IDs. Does not execute providers,constructors,theme inheritance,native/JNI or JavaScript.',
 'native_runtime_tested':False,'crash_cause_identified':False,'apk_changed':False,'new_eas_builds':0,'production_changed':False}
O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'status':report['status'],'builds':[{'version_code':r['version_code'],'declared_components':len(r['components']),'unpackaged_enabled_nonframework_components':r['unpackaged_enabled_nonframework_components'],'missing_resource_ids':r['missing_manifest_application_resource_ids']}for r in rows],'native_runtime_tested':False}))
