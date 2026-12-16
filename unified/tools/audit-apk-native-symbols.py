"""Offline ARM64 dynamic-symbol coverage against packaged libs and NDK API24.
Names and metadata only. No loading,emulation,repacking,source upload or build.
"""
from pathlib import Path
import hashlib,json,struct,zipfile
B=Path(__file__).resolve().parents[1];D=B/'docs/verification/android-runtime-crash-20261209';O=D/'V10-V11-ARM64-SYMBOL-COVERAGE.json'
assert not O.exists(),'PRESERVE_NATIVE_SYMBOL_AUDIT'
NDK=Path('C:/Users/USER/AppData/Local/Android/Sdk/ndk/27.1.12297006/toolchains/llvm/prebuilt/windows-x86_64/sysroot/usr/lib/aarch64-linux-android/24')
assert NDK.is_dir(),'EXISTING_NDK_API24_REQUIRED'
def symbols(raw):
 assert raw[:6]==b'\x7fELF\x02\x01' and struct.unpack_from('<H',raw,18)[0]==183
 offset=struct.unpack_from('<Q',raw,40)[0];stride,count,_=struct.unpack_from('<HHH',raw,58)
 assert stride==64 and 0<count<2048 and offset+count*stride<=len(raw)
 sections=[struct.unpack_from('<IIQQQQIIQQ',raw,offset+i*stride)for i in range(count)]
 exported=set();strong=set();weak=set()
 for section in sections:
  if section[1]!=11:continue
  start,length,link=section[4:7];assert section[9]==24 and length%24==0 and start+length<=len(raw) and link<count
  strings=sections[link];table=raw[strings[4]:strings[4]+strings[5]]
  for i in range(length//24):
   name,info,other,defined,_,_=struct.unpack_from('<IBBHQQ',raw,start+i*24)
   if not name:continue
   assert name<len(table);end=table.find(b'\0',name);assert end>=name
   text=table[name:end].decode('utf-8');bind=info>>4
   if defined!=0 and bind in [1,2] and other&3 in [0,3]:exported.add(text)
   elif defined==0 and bind==1:strong.add(text)
   elif defined==0 and bind==2:weak.add(text)
 return exported,strong,weak
system=set();system_pins={};linker_scripts=[]
for file in sorted(NDK.glob('*.so')):
 raw=file.read_bytes();system_pins[file.name]=hashlib.sha256(raw).hexdigest()
 if raw[:4]!=b'\x7fELF':
  assert len(raw)<8192 and b'INPUT' in raw,'KNOWN_NDK_LINKER_SCRIPT_REQUIRED';linker_scripts.append(file.name);continue
 system.update(symbols(raw)[0])
specs={10:(Path('C:/Users/USER/Downloads/application-f61f832c-1db6-423b-9612-970c4abfc81e.apk'),'ea57c366ee733b2a9ca67d52beabf52ecedda14c425a908d7eb9ed79dd5b7bb9'),11:(B/'releases/android-20261209-r6/OroConnect-1.0.0-v11-arm64.apk','a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925')}
builds=[]
for code,(apk,pin)in specs.items():
 with apk.open('rb')as f:assert hashlib.file_digest(f,'sha256').hexdigest()==pin
 libs={}
 with zipfile.ZipFile(apk)as z:
  for info in z.infolist():
   if info.filename.startswith('lib/arm64-v8a/')and info.filename.endswith('.so'):
    assert info.file_size<=64*1024**2;libs[Path(info.filename).name]=symbols(z.read(info))
 available=system|set().union(*(v[0]for v in libs.values()))
 rows=[{'library':name,'strong_imports':len(v[1]),'weak_imports':len(v[2]),'uncovered_strong_imports':sorted(v[1]-available)}for name,v in sorted(libs.items())]
 builds.append({'version_code':code,'libraries':rows,'uncovered_strong_import_count':sum(len(v['uncovered_strong_imports'])for v in rows)})
report={'status':'OFFLINE_ARM64_SYMBOL_COVERAGE_COMPLETED','builds':builds,'system_api':24,'existing_ndk_stub_pins':system_pins,'linker_script_inputs_not_executable_stubs':linker_scripts,
 'scope':'Checks strong symbol-name coverage in the union of packaged exports and installed API24 NDK stubs. Does not model linker namespaces,DT_NEEDED visibility,symbol versions,relocations,JNI constructors,Java classes or JavaScript execution.',
 'crash_cause_identified':False,'native_execution':False,'apk_changed':False,'new_eas_builds':0,'production_changes':0}
O.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps({'status':report['status'],'builds':[{'version_code':v['version_code'],'uncovered_strong_import_count':v['uncovered_strong_import_count'],'affected_libraries':[r for r in v['libraries']if r['uncovered_strong_imports']]}for v in builds],'native_runtime_pass':False}))
