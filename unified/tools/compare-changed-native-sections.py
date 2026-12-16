"""Read exact ELF code/data sections for changed common APK libraries only.
No executable loading or removal of native/privacy functionality.
"""
from pathlib import Path
import hashlib,json,struct,zipfile
B=Path(__file__).resolve().parents[1];D=B/'docs/verification/android-runtime-crash-20261209';O=D/'V10-V11-CHANGED-LIBRARY-SECTIONS.json'
assert not O.exists(),'PRESERVE_NATIVE_SECTION_COMPARISON'
comparison=json.loads((D/'V10-V11-COMPILED-STARTUP-NATIVE-COMPARISON.json').read_text());names=[v['library']for v in comparison['common_arm64_libraries']if not v['byte_identical']]
apks={10:Path('C:/Users/USER/Downloads/application-f61f832c-1db6-423b-9612-970c4abfc81e.apk'),11:B/'releases/android-20261209-r6/OroConnect-1.0.0-v11-arm64.apk'}
pins={10:'ea57c366ee733b2a9ca67d52beabf52ecedda14c425a908d7eb9ed79dd5b7bb9',11:'a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925'}
values={}
for code,apk in apks.items():
 with apk.open('rb')as f:assert hashlib.file_digest(f,'sha256').hexdigest()==pins[code]
 values[code]={}
 with zipfile.ZipFile(apk)as z:
  for name in names:
   raw=z.read('lib/arm64-v8a/'+name);assert raw[:6]==b'\x7fELF\x02\x01';assert struct.unpack_from('<H',raw,18)[0]==183
   shoff=struct.unpack_from('<Q',raw,40)[0];size,count,strings=struct.unpack_from('<HHH',raw,58);assert size==64 and count<1024 and strings<count and shoff+count*size<=len(raw)
   rows=[struct.unpack_from('<IIQQQQIIQQ',raw,shoff+i*size)for i in range(count)];sr=rows[strings];table=raw[sr[4]:sr[4]+sr[5]];out={}
   for row in rows:
    start=row[0];end=table.find(b'\0',start);assert 0<=start<len(table)and end>=start
    section=table[start:end].decode('ascii')
    if section in ['.text','.rodata','.data','.init_array','.fini_array','.eh_frame','.dynstr','.note.gnu.build-id']:
     offset,length=row[4:6];assert offset+length<=len(raw);out[section]={'bytes':length,'sha256':hashlib.sha256(raw[offset:offset+length]).hexdigest()}
   values[code][name]=out
results=[]
for name in names:
 old,new=values[10][name],values[11][name];results.append({'library':name,'section_comparison':[{'section':section,'byte_identical':old.get(section)==new.get(section),'v10':old.get(section),'v11':new.get(section)}for section in sorted(old.keys()|new.keys())]})
report={'status':'CHANGED_COMMON_ARM64_ELF_SECTIONS_COMPARED','libraries':results,'physical_startup_crash_cause':'UNCONFIRMED','scope':'Section identity distinguishes code/data differences from container hashes;it does not validate loading,relocations,constructors,JNI or JavaScript execution.','production_changes':0,'eas_builds':0,'native_execution':False}
O.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps({'status':report['status'],'libraries':[{'library':v['library'],'identical_sections':[s['section']for s in v['section_comparison']if s['byte_identical']],'different_sections':[s['section']for s in v['section_comparison']if not s['byte_identical']]}for v in results],'crash_cause':report['physical_startup_crash_cause']}))
