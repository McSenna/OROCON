"""Independent readback of the sealed v12 packet. No build or source mutation."""
from pathlib import Path,PurePosixPath
import hashlib,json,tarfile
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v12-20261210-r1';S=R/'source'
sha=lambda v:hashlib.sha256(v).hexdigest()
expected='fa37e5193740007cefd57638879dd6ecc69bd624f61f00acbe2e281bd22701c4'
raw=(R/'REVIEW-SHA256SUMS.txt').read_bytes();assert sha(raw)==expected,'SEALED_MANIFEST_CHANGED'
review_count=0
for line in raw.decode().splitlines():
 pin,name=line.split('  ',1);rel=PurePosixPath(name);assert not rel.is_absolute()and'..'not in rel.parts
 p=R.joinpath(*rel.parts);assert p.resolve().is_relative_to(R)and not p.is_symlink()and sha(p.read_bytes())==pin,name
 review_count+=1
inv=json.loads((R/'SOURCE-INVENTORY.json').read_bytes());scope=json.loads((R/'BUILD-SCOPE.json').read_bytes())
assert scope['version_code']==12 and scope['android_package']=='com.oroconnect.mobile'and scope['api']=='https://oroconnect.tech/api/index.php'
assert inv['files']==232 and inv['public_build_binding_sha256']==sha((R/'BUILD-SCOPE.json').read_bytes())
for item in inv['inventory']:
 p=S/item['path'];assert p.resolve().is_relative_to(S)and not p.is_symlink()and sha(p.read_bytes())==item['sha256'],item['path']
arc=json.loads((R/'PUBLIC-ARCHIVE-INTEGRITY.json').read_bytes());assert sha((R/'PUBLIC-SOURCE.tar').read_bytes())==arc['sha256']
with tarfile.open(R/'PUBLIC-SOURCE.tar')as tar:
 members=tar.getmembers();assert len(members)==232
 for m,item in zip(members,inv['inventory']):assert m.isfile()and m.name==item['path']and sha(tar.extractfile(m).read())==item['sha256']
export=json.loads((R/'RELEASE-EXPORT-INTEGRITY.json').read_bytes())
for item in export['files']:assert sha((S/'.build-private/v12-release-export-r2'/item['path']).read_bytes())==item['sha256']
assert not any((R/n).exists()for n in ['BUILD-ATTEMPT.json','BUILD-SUBMISSION.json','PREBUILD-REMOTE-METADATA.json']),'BUILD_ALREADY_STARTED'
accepted=json.loads((R/'AVAILABLE-PREBUILD-ACCEPTANCE.json').read_bytes())
assert accepted['mobile_distinct_regression_checks']==514 and accepted['actual_mobile_screen_checks_reused']==37
assert json.loads((R/'OPERATOR-GUARD-TEST.json').read_bytes())['actual_eas_builds']==0
result={'status':'SEALED_V12_REVIEW_SOURCE_ARCHIVE_AND_HERMES_READBACK_PASS_NO_BUILD','review_sha256':expected,'review_files':review_count,'source_files':232,'export_files_verified':len(export['files']),'source_archive_sha256':arc['sha256'],'start_script_sha256':sha((R/'start-build.cjs').read_bytes()),'exact_crash_cause':'UNCONFIRMED','physical_acceptance':'PENDING','source_uploaded':False,'build_submitted':False,'production_changed':False}
out=R/'FINAL-REVIEW-READBACK.json';assert not out.exists(),'PRESERVE_REVIEW_READBACK'
with out.open('x',encoding='utf-8')as f:json.dump(result,f,indent=2)
print(json.dumps(result))
