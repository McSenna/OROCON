"""Keep original v11 DEX/resources/JS and replace only the ABI for offline diagnosis.

Uses existing compiled x86 libraries and an existing development signer. Never
modifies the original APK or reads its production signing key. Not publishable.
"""
from pathlib import Path
import hashlib,json,re,shutil,subprocess,zipfile
B=Path(__file__).resolve().parents[1];D=B.parents[2]/'.build-exact-v11-x86'
E=B/'docs/verification/android-runtime-crash-20261209'
original=B/'releases/android-20261209-r6/OroConnect-1.0.0-v11-arm64.apk'
root=B/'.build-private/v11-x86-apk-repack-r1'
assert not root.exists() and not (E/'VERIFIED-V11-X86-DIAGNOSTIC-APK.json').exists(),'PRESERVE_PREVIOUS_DIAGNOSTIC'
def sha_file(path):
 value=hashlib.sha256()
 with path.open('rb') as f:
  while block:=f.read(1024*1024):value.update(block)
 return value.hexdigest()
assert sha_file(original)=='a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925'
for name in ['STANDALONE-REANIMATED-ADMITTED','STANDALONE-APPMODULES']:
 r=json.loads((E/f'EXACT-V11-X86-{name}-COMPILE-RESULT.json').read_bytes())
 assert r['exit_code']==0 and not r['application_started']
libs=D/'android/app/build/intermediates/stripped_native_libs/runtimeDiagnostic/stripRuntimeDiagnosticDebugSymbols/out/lib/x86_64'
native={p.name:p for p in libs.glob('*.so')};assert len(native)==26
signature=lambda n:n.upper()=='META-INF/MANIFEST.MF' or bool(re.fullmatch(r'META-INF/[^/]+\.(SF|RSA|DSA|EC)',n,re.I))
root.mkdir();(root/'.htaccess').write_text('Require all denied\n',encoding='ascii')
unsigned=root/'unsigned.apk';aligned=root/'aligned.apk';apk=root/'v11-original-dex-x86-diagnostic.apk'
native_inventory=[];preserved=[]
with zipfile.ZipFile(original) as source,zipfile.ZipFile(unsigned,'x',allowZip64=False) as target:
 assert {Path(n).name for n in source.namelist() if n.startswith('lib/') and n.endswith('.so')}==set(native),'EXACT_NATIVE_LIBRARY_SET_REQUIRED'
 for entry in source.infolist():
  if entry.is_dir() or signature(entry.filename) or entry.filename.startswith('lib/'):continue
  digest=hashlib.sha256()
  with source.open(entry) as read,target.open(entry,'w') as write:
   while block:=read.read(1024*1024):digest.update(block);write.write(block)
  preserved.append({'path':entry.filename,'sha256':digest.hexdigest()})
 for name,path in sorted(native.items()):
  with path.open('rb') as f:header=f.read(20)
  assert header[:4]==b'\x7fELF' and header[4]==2 and int.from_bytes(header[18:20],'little')==62,'X86_64_ELF_REQUIRED'
  info=zipfile.ZipInfo('lib/x86_64/'+name);info.compress_type=zipfile.ZIP_STORED
  with path.open('rb') as read,target.open(info,'w') as write:shutil.copyfileobj(read,write,1024*1024)
  native_inventory.append({'name':name,'bytes':path.stat().st_size,'sha256':sha_file(path)})
sdk=Path('C:/Users/USER/AppData/Local/Android/Sdk');tools=sdk/'build-tools/36.0.0'
subprocess.run([str(tools/'zipalign.exe'),'-P','16','-f','4',str(unsigned),str(aligned)],capture_output=True,timeout=45,check=True)
jdk=json.loads((E/'ISOLATED-JDK17-VERIFICATION.json').read_bytes());java=D/jdk['java_home']/'bin/java.exe'
key=D/'android/app/debug.keystore';assert key.stat().st_size==2257
subprocess.run([str(java),'-Xmx96m','-jar',str(tools/'lib/apksigner.jar'),'sign','--ks',str(key),
 '--ks-key-alias','androiddebugkey','--ks-pass','stdin','--key-pass','stdin','--out',str(apk),str(aligned)],
 input='android\nandroid\n',capture_output=True,text=True,timeout=45,check=True)
sign=subprocess.run([str(java),'-Xmx96m','-jar',str(tools/'lib/apksigner.jar'),'verify','--print-certs',str(apk)],
 capture_output=True,text=True,timeout=45,check=True).stdout
cert=re.search(r'Signer #1 certificate SHA-256 digest: ([a-f0-9]{64})',sign);assert cert
assert cert[1]!='f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b'
subprocess.run([str(tools/'zipalign.exe'),'-c','-P','16','4',str(apk)],capture_output=True,timeout=45,check=True)
badging=subprocess.run([str(tools/'aapt2.exe'),'dump','badging',str(apk)],capture_output=True,text=True,timeout=30,check=True).stdout
assert re.search(r"^package: name='com.oroconnect.mobile' versionCode='11'",badging,re.M)
assert re.search(r"^native-code: 'x86_64'\s*$",badging,re.M)
activity=re.search(r"^launchable-activity: name='([^']+)'",badging,re.M)
assert activity and activity[1]=='com.oroconnect.mobile.kycdev.MainActivity'
with zipfile.ZipFile(apk) as z:
 for row in preserved:
  digest=hashlib.sha256()
  with z.open(row['path']) as f:
   while block:=f.read(1024*1024):digest.update(block)
  assert digest.hexdigest()==row['sha256'],'EXACT_ORIGINAL_NON_NATIVE_ENTRY_REQUIRED'
 assert hashlib.sha256(z.read('assets/index.android.bundle')).hexdigest()=='4b6ef313d54ef07f2ebd3e5bc5af632adcc12476b02a91f06d0e409b6087df7a'
 assert hashlib.sha256(z.read('assets/app.config')).hexdigest()=='801300ef4d4fd490adf1eb122d286db5faab7b74b9cd97259290c4d4ff41ede2'
report={'status':'LOCAL_DIAGNOSTIC_APK_VERIFIED_RUNTIME_PENDING','diagnostic_method':'ORIGINAL_DEX_RESOURCES_JS_WITH_COMPILED_X86_LIBRARIES',
 'apk_relative_to_unified':apk.relative_to(B).as_posix(),'package':'com.oroconnect.mobile','version_code':11,
 'abi':'x86_64','activity':activity[1],'apk_sha256':sha_file(apk),'bytes':apk.stat().st_size,
 'signer_sha256':cert[1],'original_production_signer':False,'existing_development_key':True,
 'exact_published_v11_hermes_bundle':True,'exact_published_v11_public_expo_config':True,
 'all_original_dex_manifest_resources_preserved':True,'preserved_entry_count':len(preserved),
 'native_libraries':native_inventory,'native_optimization':'O0_g0_DIAGNOSTIC_ONLY_NOT_RELEASE_ACCEPTANCE',
 'publishable':False,'application_started':False,'physical_crash_cause':'UNCONFIRMED','production_changed':False,'eas_builds':0}
with(E/'VERIFIED-V11-X86-DIAGNOSTIC-APK.json').open('x') as f:json.dump(report,f,indent=2)
with(root/'ORIGINAL-NON-NATIVE-ENTRY-PINS.json').open('x') as f:json.dump(preserved,f,indent=2)
print(json.dumps({k:v for k,v in report.items() if k!='native_libraries'}),flush=True)
