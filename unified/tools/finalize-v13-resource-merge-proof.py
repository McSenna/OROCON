"""Inspect already completed AGP output; do not rerun either merge task."""
from pathlib import Path
import hashlib,json,re,zipfile
B=Path(__file__).resolve().parents[1];ROOT=B/'docs/verification/android-cookie-crash-20261210';E=ROOT/'regression-runs/android-user-home';P=B/'.build-private/v13-java-resource-merge-android-user-home'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
negative=read(E/'AGP-JAVA-RESOURCE-MERGE-negative.json');positive=read(E/'AGP-JAVA-RESOURCE-MERGE-corrected.json')
assert negative['exit_code']!=0 and negative['exact_duplicate_reproduced']and not negative['safe_stop']
assert positive['exit_code']==0 and positive['build_successful']and not positive['safe_stop']
source=B/'mobile/android/app/build.gradle';text=source.read_text(encoding='utf-8');block=re.search(r'    packagingOptions \{\n(        resources \{.*?\n        \})',text,re.S).group(1)
assert block in(P/'app/build.gradle').read_text(encoding='utf-8')
target='META-INF/versions/9/OSGI-INF/MANIFEST.MF';paths=[B/'.build-private/cookie-network-20261210'/(n+'-5.4.0.jar')for n in ['okhttp-urlconnection','okhttp-java-net-cookiejar','okhttp-coroutines']]
paths+=list((B.parent/'.build/kyc-recovery-gradle/caches/modules-2/files-2.1/org.jspecify/jspecify/1.0.0').glob('*/*.jar'));assert len(paths)==4
inventory=[]
for p in paths:
 with zipfile.ZipFile(p)as z:assert target in z.namelist();inventory.append({'filename':p.name,'sha256':sha(p),'conflicting_resource_sha256':hashlib.sha256(z.read(target)).hexdigest()})
merged=[]
for p in(P/'app/build/intermediates').rglob('*.jar'):
 with zipfile.ZipFile(p)as z:
  names=set(z.namelist())
  if 'oroconnect-regression.txt'not in names:continue
  assert target not in names
  for n in ['oroconnect-regression.txt','META-INF/services/oroconnect.packaging.RegressionMarker']:assert z.read(n)==(P/'app/src/main/resources'/n).read_bytes()
  merged.append({'file':p.relative_to(P).as_posix(),'sha256':sha(p),'ordinary_resource_preserved':True,'service_descriptor_preserved':True,'conflicting_osgi_metadata_absent':True})
assert merged
result={'status':'REAL_AGP_NEGATIVE_AND_CORRECTED_RESOURCE_MERGE_PASS','agp':'8.11.0','gradle':'8.14.3','exact_source_packaging_block_sha256':hashlib.sha256(block.encode()).hexdigest(),'source_sha256':sha(source),'excluded_path':target,'jars':inventory,'runs':[negative,positive],'merged_outputs':merged,'native_classes_removed':False,'full_application_assembly_tested':False,'android_runtime_tested':False,'cloud_builds':0,'production_changes':0,'harness_corrections':'Initial Android user directory redirected into workspace; output assertion now compares exact input bytes including Windows newline. Successful merge tasks reused without rerunning.'}
for p in [E/'AGP-JAVA-RESOURCE-MERGE-REGRESSION.json',ROOT/'AGP-JAVA-RESOURCE-MERGE-REGRESSION.json']:
 with p.open('x',encoding='utf-8')as f:json.dump(result,f,indent=2)
print(json.dumps(result))
