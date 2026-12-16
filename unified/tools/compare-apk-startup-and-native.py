"""Compare exact original APKs and existing compiled-symbol receipts.

No APK execution,arbitrary bytecode constants,keystore operation or rebuild.
"""
from pathlib import Path
import collections,hashlib,json,re,zipfile
B=Path(__file__).resolve().parents[1];E=B/'docs/verification/android-runtime-crash-20261209';O=E/'V10-V11-COMPILED-STARTUP-NATIVE-COMPARISON.json'
assert not O.exists(),'PRESERVE_COMPILED_STARTUP_COMPARISON'
specs={10:(Path('C:/Users/USER/Downloads/application-f61f832c-1db6-423b-9612-970c4abfc81e.apk'),'ea57c366ee733b2a9ca67d52beabf52ecedda14c425a908d7eb9ed79dd5b7bb9'),
       11:(B/'releases/android-20261209-r6/OroConnect-1.0.0-v11-arm64.apk','a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925')}
libs={};versions={};dex={}
for code,(apk,pin)in specs.items():
 with apk.open('rb')as f:assert hashlib.file_digest(f,'sha256').hexdigest()==pin
 dex[code]=json.loads((E/f'EXACT-V{code}-STARTUP-DEX-AUDIT.json').read_text())
 libs[code]={};versions[code]={}
 with zipfile.ZipFile(apk)as z:
  for info in z.infolist():
   if info.filename.startswith('lib/arm64-v8a/')and info.filename.endswith('.so'):
    raw=z.read(info);name=info.filename.rsplit('/',1)[1];libs[code][name]=dict(bytes=len(raw),sha256=hashlib.sha256(raw).hexdigest())
    if name in ['libreanimated.so','libworklets.so']:
     pattern=rb'(?<![0-9.])4\.1\.[0-9]{1,3}(?![0-9.])'if name=='libreanimated.so'else rb'(?<![0-9.])0\.5\.[0-9]{1,3}(?![0-9.])'
     versions[code][name]=sorted({v.decode('ascii')for v in re.findall(pattern,raw)})
def symbols(code,kind):
 namespace='com.oroconnect.mobile.kycdev'if code==11 else'com.oroconnect.mobile'
 key=namespace+'.'+kind if kind in ['MainApplication','MainActivity']else kind
 row=dex[code]['compiled_startup_classes'][key];out=[]
 for line in row['symbolic_calls']:
  value=re.sub(r'^invoke-[\w/-]+\s+\{[^}]*\},\s*','',line).split(' // ')[0]
  out.append(value.replace('com/oroconnect/mobile/kycdev/','com/oroconnect/mobile/'))
 return out
classes=[]
for name in ['MainApplication','MainActivity','com.facebook.react.ReactNativeApplicationEntryPoint','com.facebook.react.PackageList']:
 old,new=symbols(10,name),symbols(11,name);a,b=collections.Counter(old),collections.Counter(new)
 classes.append(dict(compiled_class=name,same_ordered_external_call_symbols=old==new,
  v10_only_symbols=sorted((a-b).elements()),v11_only_symbols=sorted((b-a).elements()),
  normalization='Only app namespace,DEX registers and method-table offsets normalized;no claim of control-flow equivalence.'))
common=sorted(libs[10].keys()&libs[11].keys())
shared=[dict(library=name,byte_identical=libs[10][name]['sha256']==libs[11][name]['sha256'],v10=libs[10][name],v11=libs[11][name])for name in common]
candidate=B.parents[2]/'release-candidates/mobile-hybrid-phase4-20261126/metro-source'
older=json.loads((candidate/'package.json').read_text());current=json.loads((B/'mobile/package.json').read_text())
dependency_changes=[dict(package=name,older_candidate=older['dependencies'].get(name),current_local=current['dependencies'].get(name))
 for name in sorted(older['dependencies'].keys()|current['dependencies'].keys())if older['dependencies'].get(name)!=current['dependencies'].get(name)]
report=dict(status='EXACT_APK_COMPILED_STARTUP_AND_ARM64_LIBRARIES_COMPARED',compiled_startup=classes,
 common_arm64_libraries=shared,v10_only_arm64_libraries=sorted(libs[10].keys()-libs[11].keys()),
 v11_only_arm64_libraries=sorted(libs[11].keys()-libs[10].keys()),fixed_native_version_tokens=versions,
 older_candidate_vs_current_dependency_declarations=dependency_changes,
 exact_older_source_archive_binding_verified=False,physical_crash_cause='UNCONFIRMED',
 preserved_original_package='com.oroconnect.mobile',preserved_original_signer_sha256='f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b',
 interpretation='A shared library or call difference narrows review;it does not establish a startup failure. Do not remove KYC/security functions or downgrade dependencies solely from this report.',
 arbitrary_constants_printed=False,production_changed=False,eas_builds=0)
O.write_text(json.dumps(report,indent=2)+'\n')
print(json.dumps(dict(status=report['status'],startup_classes=[dict(name=v['compiled_class'],same_ordered_symbols=v['same_ordered_external_call_symbols'],v10_only=v['v10_only_symbols'],v11_only=v['v11_only_symbols'])for v in classes],
 shared_arm64_libraries=len(shared),byte_identical_shared_libraries=sum(v['byte_identical']for v in shared),
 changed_shared_libraries=[v['library']for v in shared if not v['byte_identical']],added_arm64_libraries=report['v11_only_arm64_libraries'],
 native_version_tokens=versions,physical_crash_cause='UNCONFIRMED',eas_builds=0)))
