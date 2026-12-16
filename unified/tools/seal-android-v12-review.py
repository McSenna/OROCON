"""Seal evidence-bound v12 review only after available checks pass. No upload."""
from pathlib import Path
import hashlib,json,re,tarfile,io
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v12-20261210-r1';S=R/'source'
def sha(v):return hashlib.sha256(v).hexdigest()
def load(p):return json.loads(p.read_bytes())
pending={}
def put(n,v):
 assert not(R/n).exists()and n not in pending,'PRESERVE_REVIEW_LEAF:'+n
 pending[n]=(json.dumps(v,indent=2)+'\n').encode()if not isinstance(v,bytes)else v
def main():
 assert not(R/'REVIEW-SHA256SUMS.txt').exists(),'PRESERVE_SEALED_V12_REVIEW'
 inventory=load(R/'SOURCE-INVENTORY.json')
 for entry in inventory['inventory']:assert sha((S/entry['path']).read_bytes())==entry['sha256'],entry['path']
 for n in ['PREFLIGHT-R4','MOBILE-TESTS-FOLLOWUP','TYPES-R2','SDK-TESTS','EXPORT-R2','LOCK-INSTALL']:
  assert load(R/(n+'-RESOURCE.json'))['status']=='PASS',n
 original=(R/'MOBILE-TESTS.log').read_text(encoding='utf-8');follow=(R/'MOBILE-TESTS-FOLLOWUP.log').read_text(encoding='utf-8')
 pattern=r'^(ok|not ok) \d+ - (.+)$'
 first=[{'name':name,'passed':status=='ok'}for status,name in re.findall(pattern,original,re.M)]
 second={name:status=='ok'for status,name in re.findall(pattern,follow,re.M)}
 failed=[v['name']for v in first if not v['passed']]
 assert len(first)==514 and len(failed)==6 and len(second)==22
 assert all(second.get(n)is True for n in failed)and all(second.values())
 for row in first:
  if not row['passed']:
   assert sum(v['name']==row['name']for v in first)==1,'AMBIGUOUS_FAILURE_MAPPING'
   row['passed']=second.get(row['name'])is True
 assert len(first)==514 and all(v['passed']for v in first)
 put('MOBILE-REGRESSION-RECONCILED.json',{'status':'PASS','distinct_checks':len(first),'initial_passed':508,'initial_failed':6,'focused_followup_passed':22,'double_counted':0,'same_named_positive_test_cases':'identityPreparation.test.cjs uses two different file URI fixtures under the same display name;each original test ID counted once. Only uniquely named failures are reconciled from followup.','cause':'Runner supplied candidate release environment to profile-isolation tests;corrected runner clears those flags. Application source unchanged.','initial_failures':failed,'native_runtime_tested':False})
 evidence={}
 local=B/'docs/verification/local-development-20261210'
 for n in ['MOBILE-SCREEN-HTTP-r1.json','MOBILE-DOCUMENT-SCREEN-HTTP-r4.json']:
  receipt=load(local/n);assert receipt['status']=='ACTUAL_MOBILE_SCREENS_AXIOS_PHP_DATABASE_ACCEPTANCE_PASS'
  for name,pin in receipt['source_pins'].items():
   assert name.startswith('mobile/')and sha((S/name.removeprefix('mobile/')).read_bytes())==pin,name
  evidence[str((local/n).relative_to(B)).replace('\\','/')]=sha((local/n).read_bytes())
 assert load(local/'ACTUAL-MOBILE-SCREEN-INTEGRATION.json')['executed_checks']==37
 output=S/'.build-private/v12-release-export-r2';files=[]
 for p in sorted(output.rglob('*')):
  if p.is_file():files.append({'path':p.relative_to(output).as_posix(),'bytes':p.stat().st_size,'sha256':sha(p.read_bytes())})
 bundles=[v for v in files if v['path'].endswith('.hbc')or v['path'].endswith('.js')]
 assert bundles,'HERMES_OR_RELEASE_JS_BUNDLE_REQUIRED'
 hbc=[v for v in bundles if v['path'].endswith('.hbc')];assert len(hbc)==1
 assert(output/hbc[0]['path']).read_bytes()[:8]==bytes.fromhex('c61fbc03c103191f'),'ACTUAL_HERMES_BYTECODE_HEADER_REQUIRED'
 body=b''.join((output/v['path']).read_bytes()for v in bundles)
 assert b'https://oroconnect.tech/api/index.php'in body and inventory['public_build_binding_sha256'].encode()in body,'FROZEN_OFFICIAL_API_AND_BINDING_REQUIRED'
 put('RELEASE-EXPORT-INTEGRITY.json',{'status':'PASS','files':files,'actual_hermes_bytecode_header_verified':True,'official_api_and_public_binding_embedded':True,'runtime_execution_tested':False,'earlier_windows_compiler_failure_preserved':'EXPORT.log/EXPORT-RESOURCE.json;bounded1GiB warm-cache export passed without source change'})
 doctor=(R/'DOCTOR.log').read_text(encoding='utf-8',errors='replace')
 assert '17/18 checks passed'in doctor or '18/18 checks passed'in doctor,'DOCTOR_REVIEW_REQUIRED'
 # The single known failure is explicitly maintained native configuration; do
 # not suppress it or mislabel 17/18 as a clean Doctor result.
 if '17/18'in doctor:assert 'app config fields'in doctor.lower()and 'non-cng'in doctor.lower()
 put('EXPO-DOCTOR-REVIEW.json',{'status':'REVIEWED_INTENTIONAL_MAINTAINED_NATIVE_WARNING'if'17/18'in doctor else'PASS','result':'17/18'if'17/18'in doctor else'18/18','warning_suppressed':False,'native_project':'Maintained Android with custom CameraX/MLKit module;no CNG deletion','synchronization_evidence':'PREBUILD-SOURCE-CHECKS.json and NATIVE-CONFIGURATION-SOURCE-REVIEW.json','all_other_doctor_failures':False})
 review={'status':'AVAILABLE_V12_PREBUILD_CHECKS_PASS_PHYSICAL_ACCEPTANCE_PENDING',
  'tested_candidate_inventory_sha256':sha((R/'SOURCE-INVENTORY.json').read_bytes()),'upload_files':inventory['files'],
  'source_config_archive_checks':len(load(R/'PREBUILD-SOURCE-CHECKS.json')['checks']),
  'mobile_distinct_regression_checks':514,'actual_mobile_screen_checks_reused':37,'actual_mobile_screen_source_pins_match':True,
  'typecheck':'PASS','release_metro_hermes_export':'PASS','npm_ci_offline_dry_run':'PASS','sdk_hook_offline_checks':'PASS',
  'native_custom_camera_compile':'Prior real Kotlin compile reused;all custom-module source and dependencies byte-identical',
  'full_signed_native_compile':'NOT_YET_PERFORMED;will run on ONE explicitly authorized EAS worker',
  'crash_root_cause':'UNCONFIRMED;known dependency mismatch and bootstrap/config corrections included;no runtime success claimed',
  'physical_startup':'PENDING_OWNER_TEST','document_registration_policy_gates':'RETAINED;no institutional policies inferred',
  'production_release':'R11_PRESERVED','official_download_replaced':False,'build_submitted':False,'evidence_pins':evidence}
 put('AVAILABLE-PREBUILD-ACCEPTANCE.json',review)
 # Public-only, portable frozen archive; no dependency links or credential files.
 archive=R/'PUBLIC-SOURCE.tar'
 with tarfile.open(archive,'x',format=tarfile.USTAR_FORMAT)as tar:
  for entry in inventory['inventory']:
   raw=(S/entry['path']).read_bytes();info=tarfile.TarInfo(entry['path']);info.size=len(raw);info.mode=0o755 if entry['path']=='android/gradlew'else 0o644;info.mtime=0;info.uid=0;info.gid=0;tar.addfile(info,io.BytesIO(raw))
 with tarfile.open(archive,'r')as tar:
  members=tar.getmembers();assert len(members)==inventory['files']
  for m,v in zip(members,inventory['inventory']):assert m.name==v['path']and sha(tar.extractfile(m).read())==v['sha256']
 put('PUBLIC-ARCHIVE-INTEGRITY.json',{'status':'PASS','files':inventory['files'],'bytes':archive.stat().st_size,'sha256':sha(archive.read_bytes()),'credentials_included':False,'build_started':False})
 notes='''VERSION12: ONE FREE-PLAN EAS BUILD REQUIRES OWNER AUTHORIZATION
Current source frozen;package com.oroconnect.mobile;original Expo project/key;
official https://oroconnect.tech/api/index.php;versionCode12/name1.0.0;arm64.
Corrected navigation7/screens4 compatibility,actual Expo/native theme/config,
square icon,Metro option and complete upload allowlist. Existing camera,MLKit,
Guava,Hermes,New Architecture,FLAG_SECURE and original signing guards retained.
514 distinct mobile regression assertions;37 actual screen/Axios/CSRF/PHP/MariaDB
checks reused with exact candidate source pins. TypeScript,release Hermes export,
actual EAS parser,autolinking,232-file archive and offline npm-ci dryrun pass.
Doctor17/18:the maintained-native config warning is intentional and reviewed;
native sync is inspected explicitly. No native folder deletion or suppression.
No exact v11 physical fatal trace exists. These are compatibility corrections,
not a proven crash fix. Full release compilation and device runtime are pending.
Owner revised the gate to allow one controlled build after available checks.
Real registration/identity capture remains policy-restricted. All three document
forms and automatic processing remain subject to server-approved policies;
fictional local successes do not activate real fees,staff or identity processing.
Existing signer fingerprint and Free plan verified;no active duplicate build.
Operator rechecks signer,allowance,history,source and full config before upload,
freezes credentials and admits only one persisted submission attempt. No paid
fallback,new key/project,automatic retry,website change or publication is included.
After build:verify APK signer/package/code12/checksum/API,then owner physical
startup/login/services acceptance. Keep R11 and official download unchanged
until successful physical acceptance and authorized publication.
'''
 put('APPROVAL-NOTES.txt',notes.encode())
 names=['APPROVAL-NOTES.txt','PHYSICAL-ACCEPTANCE.txt','BUILD-SCOPE.json','SOURCE-INVENTORY.json','SOURCE-SHA256SUMS.txt','V11-TO-V12-SOURCE-DELTA.json','start-build.cjs','remote-metadata.cjs','ARCHIVE-INSPECTION.json','PREBUILD-SOURCE-CHECKS.json','ACCOUNT-SIGNER-ALLOWANCE.json','AVAILABLE-PREBUILD-ACCEPTANCE.json','MOBILE-REGRESSION-RECONCILED.json','RELEASE-EXPORT-INTEGRITY.json','EXPO-DOCTOR-REVIEW.json','NATIVE-CONFIGURATION-SOURCE-REVIEW.json','PUBLIC-ARCHIVE-INTEGRITY.json','OPERATOR-GUARD-TEST.json']
 names+=[n+'-RESOURCE.json'for n in ['PREFLIGHT-R4','MOBILE-TESTS-FOLLOWUP','TYPES-R2','SDK-TESTS','EXPORT-R2','LOCK-INSTALL','DOCTOR']]
 manifest=''.join(sha(pending[n]if n in pending else(R/n).read_bytes())+'  '+n+'\n'for n in sorted(names))
 put('REVIEW-SHA256SUMS.txt',manifest.encode())
 for n,raw in pending.items():
  with(R/n).open('xb')as f:f.write(raw)
 print(json.dumps({'status':'V12_ONE_BUILD_REVIEW_SEALED_NOT_SUBMITTED','files':inventory['files'],'review_sha256':sha(manifest.encode()),'start_script_sha256':sha((R/'start-build.cjs').read_bytes()),'physical_acceptance_pending':True,'production_changed':False}))
if __name__=='__main__':main()
