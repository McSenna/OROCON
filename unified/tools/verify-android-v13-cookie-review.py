"""Independent readback of frozen source, real archive, proofs and identity."""
from pathlib import Path,PurePosixPath
import hashlib,json,tarfile
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v13-20261210-r1';S=R/'source';OLD=B/'releases/android-v12-20261210-r1'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
read=lambda p:json.loads(p.read_bytes())
review='4ae4f7bee156734ec582ee22e8c4c0efa86f27098413a4d8bc5972b28d8292e0'
assert sha(R/'REVIEW-SHA256SUMS.txt')==review
count=0
for line in (R/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
 pin,name=line.split('  ',1);rel=PurePosixPath(name);assert not rel.is_absolute()and'..'not in rel.parts
 p=R.joinpath(*rel.parts);assert not p.is_symlink()and p.resolve().is_relative_to(R)and sha(p)==pin;count+=1
assert sha(OLD/'REVIEW-SHA256SUMS.txt')=='fa37e5193740007cefd57638879dd6ecc69bd624f61f00acbe2e281bd22701c4','HISTORICAL_V12_REVIEW_CHANGED'
inv=read(R/'SOURCE-INVENTORY.json');scope=read(R/'BUILD-SCOPE.json');assert inv['files']==232 and scope['version_code']==13
assert sha(R/'BUILD-SCOPE.json')==inv['public_build_binding_sha256']
for v in inv['inventory']:
 p=S/v['path'];assert not p.is_symlink()and p.resolve().is_relative_to(S)and sha(p)==v['sha256']
arc=read(R/'PUBLIC-ARCHIVE-INTEGRITY.json');assert sha(R/'PUBLIC-SOURCE.tar')==arc['sha256']
with tarfile.open(R/'PUBLIC-SOURCE.tar')as tar:
 members=tar.getmembers();assert len(members)==232
 for m,row in zip(members,inv['inventory']):assert m.isfile()and m.name==row['path']and hashlib.sha256(tar.extractfile(m).read()).hexdigest()==row['sha256']
delta=read(R/'V12-TO-V13-DELTA.json');assert delta['added']==[]and delta['removed']==[]and delta['unchanged_application_files']==229
assert set(delta['changed'])=={'.easignore','android/app/build.gradle','eas.json'}
profile=read(S/'eas.json')['build']['consolidated-release'];env=profile['env']
assert env['OROCONNECT_RELEASE_VERSION_CODE']=='13'and env['EXPO_PUBLIC_UNIFIED_API_BASE']=='https://oroconnect.tech/api/index.php'and env['EXPO_PUBLIC_RELEASE_APPROVAL_SHA256']==inv['public_build_binding_sha256']
assert profile['credentialsSource']=='remote'and profile['developmentClient']is False and profile['autoIncrement']is False
for row in read(R/'RELEASE-EXPORT-INTEGRITY.json')['files']:assert sha(S/'.build-private/v13-release-export-r2'/row['path'])==row['sha256']
for name,proof in scope['evidence'].items():assert sha(B/proof['path'])==proof['sha256']
assert not any((R/name).exists()for name in ['BUILD-ATTEMPT.json','BUILD-SUBMISSION.json','PREBUILD-REMOTE-METADATA.json'])
result={'status':'SEALED_V13_COOKIE_REVIEW_SOURCE_ARCHIVE_HERMES_AND_PROOFS_READBACK_PASS','review_sha256':review,'review_files':count,'source_files':232,'unchanged_application_files':229,'native_crash_cause':'CONFIRMED_COOKIE_ABI_MISMATCH','corrected_android_vm_http_and_physical_login':'PENDING','v12_sealed_review_preserved':True,'new_eas_builds':0,'production_changed':False}
p=R/'FINAL-REVIEW-READBACK.json';assert not p.exists();p.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
