"""Verify a development-signed diagnostic; never classify it as publishable."""
from pathlib import Path
import hashlib,json,re,subprocess,zipfile
B=Path(__file__).resolve().parents[1];D=B.parents[2]/'.build-exact-v11-x86'
E=B/'docs/verification/android-runtime-crash-20261209'
receipt=json.loads((E/'EXACT-V11-X86-ISOLATED-JDK17-ASSEMBLY-COMPILE-RESULT.json').read_bytes())
assert receipt['exit_code']==0 and not receipt['application_started']
p=D/'android/app/build/outputs/apk/runtimeDiagnostic/app-runtimeDiagnostic.apk'
digest=hashlib.sha256(p.read_bytes()).hexdigest();assert digest==receipt['apk_sha256']
sdk=Path('C:/Users/USER/AppData/Local/Android/Sdk')
badging=subprocess.run([str(sdk/'build-tools/36.0.0/aapt2.exe'),'dump','badging',str(p)],capture_output=True,text=True,timeout=30,check=True).stdout
package=re.search(r"^package: name='([^']+)' versionCode='(\d+)'",badging,re.M)
assert package and package.groups()==('com.oroconnect.mobile','11')
abi=re.search(r'^native-code: (.+)$',badging,re.M);assert abi and abi[1].strip()=="'x86_64'"
activity=re.search(r"^launchable-activity: name='([^']+)'",badging,re.M);assert activity and re.fullmatch(r'com\.oroconnect\.mobile\.kycdev\.MainActivity',activity[1])
tool=json.loads((E/'ISOLATED-JDK17-VERIFICATION.json').read_bytes())
assert tool['sha256']=='eafba0944f777abdc74d5aad16049c9b5a1275b6ce99e2939ba9f7f3e6f08c87'
java=D/tool['java_home']/'bin/java.exe'
sign=subprocess.run([str(java),'-Xmx96m','-jar',str(sdk/'build-tools/36.0.0/lib/apksigner.jar'),'verify','--print-certs',str(p)],capture_output=True,text=True,timeout=40,check=True).stdout
cert=re.search(r'Signer #1 certificate SHA-256 digest: ([a-f0-9]{64})',sign);assert cert
assert cert[1]!='f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b'
with zipfile.ZipFile(p) as z:
 bundle=z.read('assets/index.android.bundle');public=z.read('assets/app.config')
 assert hashlib.sha256(bundle).hexdigest()=='4b6ef313d54ef07f2ebd3e5bc5af632adcc12476b02a91f06d0e409b6087df7a'
 assert hashlib.sha256(public).hexdigest()=='801300ef4d4fd490adf1eb122d286db5faab7b74b9cd97259290c4d4ff41ede2'
 assert all(n.startswith('lib/x86_64/')for n in z.namelist()if n.startswith('lib/')and n.endswith('.so'))
 for required in ['libhermes.so','libreactnative.so','libreanimated.so','libworklets.so','libappmodules.so']:
  native=z.read('lib/x86_64/'+required);assert native[:4]==b'\x7fELF' and int.from_bytes(native[18:20],'little')==62
report={'status':'LOCAL_DIAGNOSTIC_APK_VERIFIED_RUNTIME_PENDING','package':package[1],'version_code':11,
 'abi':'x86_64','activity':activity[1],'apk_sha256':digest,'bytes':p.stat().st_size,
 'signer_sha256':cert[1],'original_production_signer':False,'existing_development_key':True,
 'exact_published_v11_hermes_bundle':True,'exact_published_v11_public_expo_config':True,
 'native_optimization':'O0_g0_DIAGNOSTIC_ONLY','publishable':False,'application_started':False,
 'physical_crash_cause':'UNCONFIRMED','production_changed':False,'eas_builds':0}
with(E/'VERIFIED-V11-X86-DIAGNOSTIC-APK.json').open('x') as f:json.dump(report,f,indent=2)
print(json.dumps(report))
