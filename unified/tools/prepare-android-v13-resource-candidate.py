"""Freeze a separately reviewed resource-only correction; never submits a build."""
from pathlib import Path
import hashlib,io,json,re,subprocess,tarfile
B=Path(__file__).resolve().parents[1];OLD=B/'releases/android-v13-20261210-r1';R=B/'releases/android-v13-20261210-r2';M=B/'mobile';E=B/'docs/verification/android-cookie-crash-20261210'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
encode=lambda v:(json.dumps(v,indent=2)+'\n').encode()
proofs=list(E.glob('regression-runs/*/AGP-JAVA-RESOURCE-MERGE-REGRESSION.json'));assert len(proofs)==1
merge=json.loads(proofs[0].read_bytes());assert merge['status']=='REAL_AGP_NEGATIVE_AND_CORRECTED_RESOURCE_MERGE_PASS'
failure=max(OLD.glob('BUILD-FAILURE-DIAGNOSTIC-*.json'));f=json.loads(failure.read_bytes());assert f['build_status']=='ERRORED'and any(':app:mergeReleaseJavaResource'in d for d in f['diagnostics'])
assert sha(OLD/'REVIEW-SHA256SUMS.txt')=='4ae4f7bee156734ec582ee22e8c4c0efa86f27098413a4d8bc5972b28d8292e0'
inventory=json.loads((OLD/'SOURCE-INVENTORY.json').read_bytes());assert inventory['files']==232
original=(OLD/'source/android/app/build.gradle').read_text(encoding='utf-8');current=(M/'android/app/build.gradle').read_text(encoding='utf-8')
for a,z in {"applicationId oroOfficialRelease ? 'com.oroconnect.mobile' : 'com.oroconnect.mobile.kycdev'":"applicationId 'com.oroconnect.mobile'","versionCode oroOfficialRelease ? Integer.parseInt(System.getenv('OROCONNECT_RELEASE_VERSION_CODE') ?: '0') : 1":"versionCode 13"}.items():current=current.replace(a,z)
block=re.search(r'        resources \{.*?\n        \}\n',current,re.S).group(0)
assert current.replace(block,'')==original,'ONLY_EXACT_RESOURCE_EXCLUSION_MAY_CHANGE_NATIVE_SOURCE'
assert merge['source_sha256']==sha(M/'android/app/build.gradle')
R.mkdir(exist_ok=False)
scope=json.loads((OLD/'BUILD-SCOPE.json').read_bytes());scope.update(status='CORRECTED_RESOURCE_MERGE_CANDIDATE_NOT_AUTHORIZED',previous_failed_build='a5682066-a23c-4352-8c9b-1a9090ba15a0',previous_review_sha256=sha(OLD/'REVIEW-SHA256SUMS.txt'),additional_root_cause=f['diagnostics'],additional_correction='Exclude only META-INF/versions/9/OSGI-INF/MANIFEST.MF;actual AGP negative and positive merge tested;cookie classes,ordinary resources and service descriptors retained.',new_eas_build_authorized=False,automatic_retry=False,publication_authorized=False)
scope['evidence']['actual_agp_resource_merge']={'path':proofs[0].relative_to(B).as_posix(),'sha256':sha(proofs[0])};scope['evidence']['cloud_failure']={'path':failure.relative_to(B).as_posix(),'sha256':sha(failure)}
(R/'BUILD-SCOPE.json').write_bytes(encode(scope));pin=sha(R/'BUILD-SCOPE.json')
for row in inventory['inventory']:
 p=OLD/'source'/row['path'];assert sha(p)==row['sha256'];dest=R/'source'/row['path'];dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes(p.read_bytes())
S=R/'source';(S/'android/app/build.gradle').write_text(current,encoding='utf-8',newline='\n')
eas=json.loads((S/'eas.json').read_bytes());eas['build']['consolidated-release']['env']['EXPO_PUBLIC_RELEASE_APPROVAL_SHA256']=pin;(S/'eas.json').write_bytes(encode(eas))
rows=[{'path':v['path'],'bytes':(S/v['path']).stat().st_size,'sha256':sha(S/v['path'])}for v in inventory['inventory']]
oldpins={v['path']:v['sha256']for v in inventory['inventory']};changed=[v['path']for v in rows if v['sha256']!=oldpins[v['path']]];assert set(changed)=={'android/app/build.gradle','eas.json'}
(R/'SOURCE-INVENTORY.json').write_bytes(encode({'files':232,'inventory':rows,'public_build_binding_sha256':pin,'source_uploaded':False,'build_started':False}))
(R/'SOURCE-SHA256SUMS.txt').write_text(''.join(v['sha256']+'  '+v['path']+'\n'for v in rows))
(R/'V13-R1-TO-R2-DELTA.json').write_bytes(encode({'changed':changed,'added':[],'removed':[],'unchanged_uploaded_files':230,'all_js_ts_camera_security_dependencies_identical':True,'version_code':13,'prior_v13_failed_no_artifact':True,'old_sealed_review_preserved':True}))
with tarfile.open(R/'PUBLIC-SOURCE.tar','x',format=tarfile.USTAR_FORMAT)as t:
 for v in rows:
  i=tarfile.TarInfo(v['path']);i.size=v['bytes'];i.uid=i.gid=i.mtime=0;i.mode=0o755 if v['path']=='android/gradlew'else 0o644;t.addfile(i,io.BytesIO((S/v['path']).read_bytes()))
with tarfile.open(R/'PUBLIC-SOURCE.tar')as t:
 assert len(t.getmembers())==232
 for member,row in zip(t.getmembers(),rows):assert member.isfile()and member.name==row['path']and hashlib.sha256(t.extractfile(member).read()).hexdigest()==row['sha256']
(R/'PUBLIC-ARCHIVE-INTEGRITY.json').write_bytes(encode({'status':'PASS','files':232,'bytes':(R/'PUBLIC-SOURCE.tar').stat().st_size,'sha256':sha(R/'PUBLIC-SOURCE.tar'),'credentials_included':False,'build_started':False}))
p=subprocess.run(['cmd.exe','/d','/c','mklink','/J',str(S/'node_modules'),str(M/'node_modules')],capture_output=True,text=True);assert p.returncode==0
for name in ['check-android-v13-candidate.cjs','run-android-v13-check.py','read-v13-account-allowance.py']:
 raw=(B/'tools'/name).read_text(encoding='utf-8').replace('android-v13-20261210-r1','android-v13-20261210-r2');dest=name.replace('v13','v13-r2')
 if name.startswith('check-'):
  marker=" check('okhttp_aligned_bom',"
  assert marker in raw;raw=raw.replace(marker," check('exact_osgi_metadata_exclusion',gradle.includes(\"excludes += 'META-INF/versions/9/OSGI-INF/MANIFEST.MF'\"));\n"+marker)
 if name.startswith('run-'):raw=raw.replace('tools/check-android-v13-candidate.cjs','tools/check-android-v13-r2-candidate.cjs')
 (B/'tools'/dest).write_text(raw,encoding='utf-8')
operator=(OLD/'start-build.cjs').read_text(encoding='utf-8')
old="Number(x.appBuildVersion)>=13)";new="Number(x.appBuildVersion)>=13&&!(x.id==='a5682066-a23c-4352-8c9b-1a9090ba15a0'&&x.status==='ERRORED'&&String(x.appBuildVersion)==='13'))"
assert operator.count(old)==1;operator=operator.replace(old,new)
needle="  const profile=JSON.parse(fs.readFileSync(path.join(source,'eas.json'),'utf8')).build['consolidated-release'];"
operator=operator.replace(needle,"  check(acceptance.actual_agp_resource_merge_negative_and_positive===true,'ACTUAL_RESOURCE_MERGE_REGRESSION_REQUIRED');\n"+needle)
(R/'start-build.cjs').write_text(operator,encoding='utf-8');(R/'remote-metadata.cjs').write_bytes((OLD/'remote-metadata.cjs').read_bytes())
test=(B/'tools/test-android-v13-operator.cjs').read_text(encoding='utf-8').replace('android-v13-20261210-r1','android-v13-20261210-r2').replace('network_dex_no_legacy_util:true','network_dex_no_legacy_util:true,actual_agp_resource_merge_negative_and_positive:true')
needle=" await scenario('one valid simulated request retains freeze credentials and attempt receipt',()=>{},1);"
assert needle in test
extra=""" await scenario('only pinned errored v13 permits separately authorized correction',c=>{c.metadata.recent_android_builds.unshift({id:'a5682066-a23c-4352-8c9b-1a9090ba15a0',status:'ERRORED',appIdentifier:'com.oroconnect.mobile',appBuildVersion:'13'});},1);
 await scenario('pinned v13 finished blocks duplicate',c=>{c.metadata.recent_android_builds.unshift({id:'a5682066-a23c-4352-8c9b-1a9090ba15a0',status:'FINISHED',appIdentifier:'com.oroconnect.mobile',appBuildVersion:'13'});},0);
 await scenario('another errored v13 blocks unreviewed retry',c=>{c.metadata.recent_android_builds.unshift({id:'unreviewed',status:'ERRORED',appIdentifier:'com.oroconnect.mobile',appBuildVersion:'13'});},0);
"""
test=test.replace(needle,extra+needle);(B/'tools/test-android-v13-r2-operator.cjs').write_text(test,encoding='utf-8')
# TypeScript and runtime sources did not change; bind prior completed checks explicitly.
assert all(sha(S/v['path'])==v['sha256']for v in inventory['inventory']if v['path']not in changed)
(R/'UNCHANGED-CHECKS-REUSED.json').write_bytes(encode({'status':'EXACT_UNCHANGED_JS_TYPES_AND_NETWORK_PROOFS_REUSED','unchanged_files':230,'typescript_receipt':{'path':(OLD/'TYPES-R2-RESOURCE.json').relative_to(B).as_posix(),'sha256':sha(OLD/'TYPES-R2-RESOURCE.json')},'prior_636_source_checks_not_reused_as_new_preflight':True,'new_binding_hermes_export_required':True,'new_actual_archive_preflight_required':True,'native_cookie_tests_and_php_auth_unchanged':True,'physical_device_acceptance':False}))
print(json.dumps({'status':'RESOURCE_CORRECTION_FROZEN_NOT_AUTHORIZED','root':str(R),'source_files':232,'changed_uploaded_files':changed,'cloud_builds':0,'production_changed':False}))
