"""Read original signed APK native headers/import names; no execution or repacking."""
from pathlib import Path
import hashlib,json,struct,zipfile
B=Path(__file__).resolve().parents[1]
A=B/'releases/android-20261209-r6/OroConnect-1.0.0-v11-arm64.apk'
O=B/'docs/verification/android-runtime-crash-20261209/EXACT-V11-NATIVE-ELF-AUDIT.json'
assert not O.exists(),'PRESERVE_PREVIOUS_NATIVE_AUDIT'
assert A.stat().st_size==76220255 and hashlib.file_digest(A.open('rb'),'sha256').hexdigest()=='a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925','ORIGINAL_APK_PIN_REQUIRED'
system={'libandroid.so','libc.so','libdl.so','libEGL.so','libGLESv1_CM.so','libGLESv2.so','libGLESv3.so',
 'libjnigraphics.so','liblog.so','libm.so','libz.so','libmediandk.so','libvulkan.so','libOpenSLES.so',
 'libaaudio.so','libnativewindow.so','libcamera2ndk.so'}
rows=[]
with zipfile.ZipFile(A) as archive:
 entries=[v for v in archive.infolist() if v.filename.startswith('lib/') and v.filename.endswith('.so')]
 assert entries and len(entries)<=100 and all(v.filename.startswith('lib/arm64-v8a/') and v.file_size<=64*1024**2 for v in entries)
 packaged={Path(v.filename).name for v in entries}
 for entry in entries:
  with archive.open(entry) as f:
   def at(offset,length):
    assert 0<=offset<=entry.file_size and 0<=length<=1048576 and offset+length<=entry.file_size,'BOUNDED_ELF_RANGE_REQUIRED'
    f.seek(offset);value=f.read(length);assert len(value)==length;return value
   header=at(0,64);assert header[:6]==b'\x7fELF\x02\x01','LITTLE_ENDIAN_ELF64_REQUIRED'
   machine=struct.unpack_from('<H',header,18)[0]
   offset=struct.unpack_from('<Q',header,32)[0]
   stride,count=struct.unpack_from('<HH',header,54);assert stride==56 and 1<=count<=128
   programs=[struct.unpack('<IIQQQQQQ',at(offset+i*stride,stride)) for i in range(count)]
   loads=[p for p in programs if p[0]==1];dynamic=[p for p in programs if p[0]==2]
   assert loads and len(dynamic)==1,'EXPECTED_DYNAMIC_LIBRARY_REQUIRED'
   tags=[];segment=dynamic[0];assert segment[5]<=262144
   for i in range(segment[5]//16):
    tag,value=struct.unpack('<qQ',at(segment[2]+i*16,16))
    if tag==0:break
    tags.append((tag,value))
   string_address=next(v for t,v in tags if t==5)
   string_size=next(v for t,v in tags if t==10);assert string_size<=1048576
   parent=next(p for p in loads if p[3]<=string_address and string_address+string_size<=p[3]+p[5])
   strings=at(parent[2]+string_address-parent[3],string_size)
   def name(index):
    assert 0<=index<len(strings)
    value=strings[index:].split(b'\0',1)[0].decode('ascii');assert value.endswith('.so') and len(value)<160 and '/' not in value
    return value
   needed=[name(v) for t,v in tags if t==1]
   rows.append({'library':Path(entry.filename).name,'bytes':entry.file_size,'elf_machine':machine,
    'load_alignment_bytes':[p[7] for p in loads],
    'all_load_segments_at_least_16k_aligned':all(p[7]>=16384 and (p[2]-p[3])%16384==0 for p in loads),
    'needed':needed,'unresolved_packaged_or_known_system_dependencies':[v for v in needed if v not in packaged|system],
    'system_library_api_availability_verified':False})
report={'status':'STATIC_ORIGINAL_NATIVE_HEADERS_INSPECTED_NOT_RUNTIME_ACCEPTANCE','package':'com.oroconnect.mobile','version_code':11,
 'apk_sha256':'a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925',
 'abi':'arm64-v8a','libraries_checked':len(rows),'all_aarch64':all(r['elf_machine']==183 for r in rows),
 'libraries_below_16k_alignment':[r['library'] for r in rows if not r['all_load_segments_at_least_16k_aligned']],
 'unknown_dependencies':sorted({v for r in rows for v in r['unresolved_packaged_or_known_system_dependencies']}),
 'libraries':rows,'dynamic_symbol_resolution_tested':False,'native_initialization_executed':False,
 'physical_crash_cause_identified':False,'production_changed':False,'new_eas_builds':0}
O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
print(json.dumps({k:v for k,v in report.items() if k!='libraries'}))
