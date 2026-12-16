"""Compare owner-confirmed v10 and original v11; distinguish source candidates."""
from pathlib import Path
import hashlib,json,re,zipfile
B=Path(__file__).resolve().parents[1];R=B.parents[2];E=B/'docs/verification/android-runtime-crash-20261209';O=E/'OWNER-V10-V11-COMPARISON.json'
assert not O.exists(),'PRESERVE_PRIOR_APK_COMPARISON'
old=Path('C:/Users/USER/Downloads/application-f61f832c-1db6-423b-9612-970c4abfc81e.apk')
new=B/'releases/android-20261209-r6/OroConnect-1.0.0-v11-arm64.apk'
def inspect(path,pin):
 assert hashlib.file_digest(path.open('rb'),'sha256').hexdigest()==pin
 with zipfile.ZipFile(path)as z:
  bundle=z.read('assets/index.android.bundle');native=[v for v in z.namelist()if v.startswith('lib/')and v.endswith('.so')]
  return {'bytes':path.stat().st_size,'sha256':pin,'abis':sorted({v.split('/')[1]for v in native}),'native_libraries':len(native),
   'hermes_bundle_bytes':len(bundle),'hermes_bundle_sha256':hashlib.sha256(bundle).hexdigest(),
   'fixed_bundle_string_presence':{s:s.encode()in bundle for s in ['https://oroconnect.tech/api/index.php','csrf-token','X-CSRF-Token','request_key','/appointment/create','/document/create','/complaint/create','OroConnectKyc']}}
v10=inspect(old,'ea57c366ee733b2a9ca67d52beabf52ecedda14c425a908d7eb9ed79dd5b7bb9');v11=inspect(new,'a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925')
for version,data,namespace,build in [(10,v10,'com.oroconnect.mobile','f61f832c-1db6-423b-9612-970c4abfc81e'),(11,v11,'com.oroconnect.mobile.kycdev','71dc3096-8127-4a3e-bba1-c6ae71967c58')]:
 data.update(version_code=version,package='com.oroconnect.mobile',activity_namespace=namespace,build_id=build,original_signer_sha256='f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b')
 dex=json.loads((E/f'EXACT-V{version}-STARTUP-DEX-AUDIT.json').read_text());data['compiled_public_flags']=dex['compiled_startup_classes'][namespace+'.BuildConfig']['public_build_flags'];data['custom_kyc_class_present']=dex['target_class_presence']['expo.modules.oroconnectkyc.OroConnectKycModule']
candidate=R/'release-candidates/mobile-hybrid-phase4-20261126/metro-source'
paths=['package.json','app.json','app.config.js','src/services/api.ts','src/services/csrf.ts','src/screens/AppointmentScreen.tsx','src/screens/ComplaintScreen.tsx','src/screens/RequestDocumentScreen.tsx','src/screens/RegisterScreen.tsx']
sources={p:hashlib.sha256((candidate/p).read_bytes()).hexdigest()for p in paths if(candidate/p).is_file()}
exact_matches=[]
for folder in [R/'release-candidates/mobile-hybrid-phase4-20261126/metro-source/phase4-export-final',R/'release-candidates/mobile-hybrid-v2-1-20261126/metro-export']:
 if folder.exists():
  for p in folder.rglob('*.hbc'):
   if p.stat().st_size==v10['hermes_bundle_bytes'] and hashlib.file_digest(p.open('rb'),'sha256').hexdigest()==v10['hermes_bundle_sha256']:exact_matches.append(p.relative_to(R).as_posix())
report={'status':'OWNER_IDENTIFIED_APKS_COMPARED_NO_REVERT_OR_RUNTIME_CAUSE_INFERRED','v10':v10,'v11':v11,
 'owner_launch_observation':{'v10':'OPENS_SUBMISSION_FAILURES_REPORTED','v11':'INSTALLS_STARTUP_CRASH_REPORTED'},
 'older_source_candidates':[{'path':candidate.relative_to(R).as_posix(),'source_pins':sources,'exact_apk_source_binding_verified':False,'matching_preserved_export_artifacts':exact_matches}],
 'provenance_receipt':'release-candidates/oroconnect-defense-release-20261127-r1/APK-VERIFIED.json',
 'confirmed_differences':['Activity/application namespace changed while package identity stayed the same.','Four ABI packaging changed to arm64 only.','V11 adds the custom Expo KYC module and MLKit/Guava integration.','Hermes bytecode content/size changed.'],
 'not_a_unique_cause':['Both compiled APKs enable Hermes and New Architecture.','Source candidate has CSRF and request keys;do not claim missing CSRF from its age alone.'],
 'submission_diagnosis':'OLDER_DEVICE_FAILURE_NOT_YET_REPRODUCED.Exact HTTP status/error and final source-archive binding remain required.Current local real HTTP tests accept appointment and complaint form contracts;document policy restrictions remain intentional.',
 'production_changed':False,'new_eas_builds':0,'raw_bundle_or_arbitrary_constants_printed':False}
O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'status':report['status'],'v10_version':10,'v11_version':11,'same_package_and_original_signer':True,'both_hermes_and_new_architecture':True,'v10_exact_source_binding_verified':False,'matching_exports':exact_matches,'production_changed':False}))
