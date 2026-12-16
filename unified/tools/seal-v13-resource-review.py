"""Seal the tested metadata-only follow-up; never upload or submit."""
from pathlib import Path
import hashlib,json,tarfile
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v13-20261210-r2';S=R/'source';OLD=B/'releases/android-v13-20261210-r1'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert not(R/'REVIEW-SHA256SUMS.txt').exists()
scope=read(R/'BUILD-SCOPE.json');inv=read(R/'SOURCE-INVENTORY.json');delta=read(R/'V13-R1-TO-R2-DELTA.json')
assert inv['files']==232 and delta['unchanged_uploaded_files']==230 and set(delta['changed'])=={'android/app/build.gradle','eas.json'}
for v in inv['inventory']:assert sha(S/v['path'])==v['sha256']
for proof in scope['evidence'].values():assert sha(B/proof['path'])==proof['sha256']
assert sha(OLD/'REVIEW-SHA256SUMS.txt')=='4ae4f7bee156734ec582ee22e8c4c0efa86f27098413a4d8bc5972b28d8292e0'
assert read(R/'PREFLIGHT-RESOURCE.json')['status']=='PASS'and read(R/'PREBUILD-SOURCE-CHECKS.json')['status']=='PASS'
assert read(R/'EXPORT-R2-RESOURCE.json')['status']=='PASS'
assert read(R/'OPERATOR-GUARD-TEST-r2.json')['status']=='PASS'and len(read(R/'OPERATOR-GUARD-TEST-r2.json')['checks'])==15
meta=read(R/'ACCOUNT-SIGNER-ALLOWANCE.json');assert meta['signer_matches_preserved_apk']and meta['build_allowance']['subscription']=='Free'
allowance=next(v['platformBreakdown']['android']for v in meta['build_allowance']['plan_metrics']if v['serviceMetric']=='BUILDS'and v.get('platformBreakdown',{}).get('android'))
assert allowance['value']<allowance['limit']
failed='a5682066-a23c-4352-8c9b-1a9090ba15a0';assert any(v['id']==failed and v['status']=='ERRORED'for v in meta['recent_android_builds'])
for v in meta['recent_android_builds']:
 assert v['status']in ['FINISHED','ERRORED','CANCELED']
 assert not(v.get('appIdentifier')=='com.oroconnect.mobile'and str(v.get('appBuildVersion','')).isdigit()and int(v['appBuildVersion'])>=13)or(v['id']==failed and v['status']=='ERRORED'and str(v['appBuildVersion'])=='13')
export=S/'.build-private/v13-release-export-r2';files=[{'path':p.relative_to(export).as_posix(),'bytes':p.stat().st_size,'sha256':sha(p)}for p in sorted(export.rglob('*'))if p.is_file()]
bundles=[v for v in files if v['path'].endswith('.hbc')];assert len(bundles)==1
body=(export/bundles[0]['path']).read_bytes();assert body[:8].hex()=='c61fbc03c103191f'and b'https://oroconnect.tech/api/index.php'in body and inv['public_build_binding_sha256'].encode()in body
with tarfile.open(R/'PUBLIC-SOURCE.tar')as t:
 assert len(t.getmembers())==232
 for m,row in zip(t.getmembers(),inv['inventory']):assert m.isfile()and m.name==row['path']and hashlib.sha256(t.extractfile(m).read()).hexdigest()==row['sha256']
def put(name,value):
 raw=value if isinstance(value,bytes)else(json.dumps(value,indent=2)+'\n').encode()
 with(R/name).open('xb')as f:f.write(raw)
put('RELEASE-EXPORT-INTEGRITY.json',{'status':'PASS','files':files,'hermes_header_verified':True,'official_api_and_new_binding_embedded':True,'android_runtime_execution':False})
a=read(OLD/'AVAILABLE-PREBUILD-ACCEPTANCE.json');a.update(tested_candidate_inventory_sha256=sha(R/'SOURCE-INVENTORY.json'),source_config_archive_checks=len(read(R/'PREBUILD-SOURCE-CHECKS.json')['checks']),actual_agp_resource_merge_negative_and_positive=True,resource_merge_receipt=scope['evidence']['actual_agp_resource_merge'],typecheck='Exact unchanged TypeScript source; prior successful typecheck reused',release_metro_hermes_export='New binding exported and checked',native_custom_module_compile='Existing successful custom module compile reused unchanged;whole signed APK pending',full_signed_v13_apk='NOT_BUILT',build_submitted=False)
put('AVAILABLE-PREBUILD-ACCEPTANCE.json',a)
put('NATIVE-NETWORK-ACCEPTANCE.json',{'status':'COOKIE_FIX_PRESERVED_REAL_AGP_RESOURCE_MERGE_CORRECTED','proof':scope['evidence'],'prior_native_cookie_php_and_dex_proofs_reused_for_identical_dependencies':True,'actual_agp_negative_and_positive_resource_merge':True,'android_vm_http_tested':False,'physical_device_tested':False,'full_signed_apk_tested':False})
for name in ['PHYSICAL-ACCEPTANCE.txt','REGISTRATION-AND-RESIDENT-ACCEPTANCE.txt']:
 put(name,(OLD/name).read_bytes())
notes=f'''VERSION13 CORRECTED RESOURCE-MERGE PACKET R2 - NOT AUTHORIZED OR SUBMITTED
Prior approved build {failed} failed in :app:mergeReleaseJavaResource.
Exact error:four JARs duplicate META-INF/versions/9/OSGI-INF/MANIFEST.MF.
The corrected OkHttp family guard passed on the EAS worker before this failure.
No APK was produced. The previous approval is consumed and is not reused.

This packet changes only android/app/build.gradle and the public source-binding
digest in eas.json. All230 other uploaded files remain identical to R1.
The Gradle change excludes only that OSGi supplemental manifest path. It does
not remove native classes,service descriptors,camera,MLKit,Amplify or features.
Actual Android Gradle Plugin8.11.0/Gradle8.14.3 negative test reproduces the exact
four-file conflict. The corrected real merge task passes and its output retains
ordinary resources and service descriptors. This focused task is not full app
assembly or Android runtime testing.

{len(read(R/'PREBUILD-SOURCE-CHECKS.json')['checks'])} source/config/dependency/autolink/exact232-file archive checks pass.
Fresh Hermes release export embeds the official API and current source binding.
TypeScript,514JS checks,37actual form/API/database checks,corrected dependency
graph,13JVM HTTP checks,10actual PHP session checks and Android cookie/D8linkage
proofs are reused only for identical relevant source/dependencies.
15inert operator tests pass. The exact prior errored build is the only allowed
version13 history exception. An active build,other version13 build,changed
signer,exhausted allowance,paid plan or recorded attempt stops submission.
Observed Free Android allowance:{allowance['value']}/{allowance['limit']}.

Preserve existing Expo project,package com.oroconnect.mobile,version13,
original signer and https://oroconnect.tech/api/index.php. One separately
authorized Free build only;freeze credentials;no paid fallback or automatic
retry. This packet alone grants no build authorization.

Full signed APK,cookie transport on Android,cold-process session persistence
and physical device workflows remain untested. Verify signer/package/code/API/
checksum and cookie DEX linkage after a successful build,then obtain owner
physical acceptance. Do not publish on the official website before acceptance.
ProductionR11,database,website download,Qwen safeguards and identity/document
policy gates remain unchanged. Real registration and KYC restrictions remain.
'''
put('APPROVAL-NOTES.txt',notes.encode())
names=['APPROVAL-NOTES.txt','PHYSICAL-ACCEPTANCE.txt','REGISTRATION-AND-RESIDENT-ACCEPTANCE.txt','BUILD-SCOPE.json','SOURCE-INVENTORY.json','SOURCE-SHA256SUMS.txt','V13-R1-TO-R2-DELTA.json','PUBLIC-ARCHIVE-INTEGRITY.json','ARCHIVE-INSPECTION.json','PREBUILD-SOURCE-CHECKS.json','NATIVE-NETWORK-ACCEPTANCE.json','AVAILABLE-PREBUILD-ACCEPTANCE.json','RELEASE-EXPORT-INTEGRITY.json','ACCOUNT-SIGNER-ALLOWANCE.json','PREFLIGHT-RESOURCE.json','EXPORT-R2-RESOURCE.json','OPERATOR-GUARD-TEST-r2.json','UNCHANGED-CHECKS-REUSED.json','start-build.cjs','remote-metadata.cjs']
manifest=''.join(sha(R/n)+'  '+n+'\n'for n in sorted(names));put('REVIEW-SHA256SUMS.txt',manifest.encode());pin=sha(R/'REVIEW-SHA256SUMS.txt')
for line in manifest.splitlines():digest,n=line.split('  ',1);assert sha(R/n)==digest
put('FINAL-REVIEW-READBACK.json',{'status':'RESOURCE_CORRECTION_REVIEW_SOURCE_ARCHIVE_HERMES_PROOFS_PASS','review_sha256':pin,'review_files':len(names),'source_files':232,'unchanged_files':230,'cloud_builds':0,'production_changed':False,'physical_acceptance_pending':True})
print(json.dumps({'status':'V13_RESOURCE_CORRECTION_REVIEW_SEALED_NOT_SUBMITTED','review_sha256':pin,'source_files':232,'cloud_builds':0,'production_changed':False}))
