"""Freeze final build-review inputs without changing historical v15 or building."""
from pathlib import Path
import hashlib,json,shutil
B=Path(__file__).resolve().parents[2];OLD=B/'releases/android-v15-20261210-r1';R=B/'releases/android-final-v15-20261211-r1'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert not R.exists(),'PRESERVE_FINAL_ANDROID_REVIEW'
assert sha(OLD/'REVIEW-SHA256SUMS.txt')=='336c0f326fcf35547ebd8f6d769e3e38d6f84e62f3d9b7efa7a9aa7d55e2c13c'
assert sha(OLD/'PUBLIC-SOURCE.tar')=='a38ac22a908a53e23715ad6f11cab36386f52902a90ea4b7ea5d3794a2b74dd8'
inventory=json.loads((OLD/'SOURCE-INVENTORY.json').read_bytes())['inventory'];assert len(inventory)==240
for row in inventory:assert sha(OLD/'source'/row['path'])==row['sha256'],'FROZEN_SOURCE_CHANGED'
preflight=json.loads((OLD/'PREBUILD-SOURCE-CHECKS.json').read_bytes());assert preflight['status']=='PASS'and len(preflight['checks'])==653
R.mkdir()
for row in inventory:
 p=R/'source'/row['path'];p.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(OLD/'source'/row['path'],p)
for name in ['PUBLIC-SOURCE.tar','SOURCE-INVENTORY.json','SOURCE-SHA256SUMS.txt','BUILD-SCOPE.json','PREBUILD-SOURCE-CHECKS.json','PUBLIC-ARCHIVE-INTEGRITY.json','ARCHIVE-INSPECTION.json','V14-TO-V15-DELTA.json','EXPO-AUTOLINKING-PREFLIGHT.json']:
 shutil.copyfile(OLD/name,R/name)
receipt={'status':'FINAL_ANDROID_V15_SOURCE_REVIEW_PREPARED_BUILD_HELD','version_code':15,'package':'com.oroconnect.mobile',
 'signer_sha256':'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b','api':'https://oroconnect.tech/api/index.php',
 'public_source_files':240,'mobile_source_changed_from_frozen_v15':False,'native_stack_compatible_with_accepted_v14':True,
 'public_archive_sha256':sha(R/'PUBLIC-SOURCE.tar'),'preflight_checks_reused_unchanged_source':653,
 'one_signed_build_authorized_by_owner':True,'authorization_scope':'USER_FINAL_RELEASE_COMPLETION_CONDITIONAL_ON_ALL_APPLICABLE_PREBUILD_REQUIREMENTS',
 'build_attempts_consumed':0,'automatic_retry':False,'paid_fallback':False,'signing_key_change':False,
 'build_ready':False,'remaining_before_submission':['Existing production policy recovery and approved native basic runtime acceptance','Final source/dependency/security revalidation','Fresh original signer/Free allowance/remote version/zero active build check','Concrete one-attempt guarded build operator and preserved submission receipt'],
 'physical_basic_registration':'NOT_TESTED','production_deployment_authorized':False,'apk_publication_authorized':False,
 'historical_frozen_v15_preserved':True,'production_changed':False}
(R/'FINAL-REVIEW.json').write_text(json.dumps(receipt,indent=2)+'\n')
(R/'REVIEW-NOTES.txt').write_text('''FINAL ANDROID V15 REVIEW - BUILD HELD ON REMAINING PREBUILD REQUIREMENTS
The owner authorized preparation and ONE signed free-plan release build once all
applicable prebuild requirements pass. That authorization is recorded and unused;
do not ask for the same permission again unless its scope changes or is consumed.
This is a byte-identical240-file mobile candidate from the preserved historical
v15; current corrections are backend/web only. Code15 upgrades installed code14.
Existing package, original signer, data-preserving upgrade and accepted v14 native
OkHttp/resource/camera stack remain. Prior653 preflight checks are reused solely
because all source digests match. This is not fresh remote allowance verification.

No native Linux basic runtime acceptance, signed APK, checksum or download link is
claimed. Production policy recovery/native admission and fresh remote Free/signer/
version/build checks must pass before a guarded ONE-attempt submission. No paid
fallback, automatic retry, new project/key, public registration activation,
deployment or website download replacement. Physical acceptance still follows.

The earlier android-v15-20261210-r1 archive and review manifest are untouched.
No backend policies or credentials are included in this mobile source archive.
''',encoding='utf-8')
files=sorted(p for p in R.rglob('*')if p.is_file())
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p)+'  '+p.relative_to(R).as_posix()+'\n'for p in files),encoding='utf-8',newline='\n')
receipt.update(review_manifest_sha256=sha(R/'REVIEW-SHA256SUMS.txt'),path=R.relative_to(B).as_posix())
O=B/'docs/verification/final-android-v15-review-20261211-r1.json';assert not O.exists();O.write_text(json.dumps(receipt,indent=2)+'\n');print(json.dumps(receipt))
