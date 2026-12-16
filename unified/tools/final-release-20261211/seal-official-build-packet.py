"""Seal reviewed official build inputs and bind a one-shot resource-limited runner."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[2];R=B/'releases/android-final-v15-20261211-r2'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert not(R/'REVIEW-SHA256SUMS.txt').exists(),'PRESERVE_SEALED_FINAL_CANDIDATE'
g=json.loads((R/'OPERATOR-GUARD-TEST.json').read_bytes());assert g['status']=='PASS'and len(g['checks'])==15 and g['actual_eas_builds']==0
inv=json.loads((R/'SOURCE-INVENTORY.json').read_bytes())
files=[R/x['path']for x in []]  # only explicit regular members,never node_modules
names=['BUILD-SCOPE.json','SOURCE-INVENTORY.json','SOURCE-SHA256SUMS.txt','PUBLIC-SOURCE.tar','PREBUILD-SOURCE-CHECKS.json','PUBLIC-ARCHIVE-INTEGRITY.json','ARCHIVE-INSPECTION.json','EXPO-AUTOLINKING-PREFLIGHT.json','V14-TO-V15-DELTA.json','AVAILABLE-PREBUILD-ACCEPTANCE.json','remote-metadata.cjs','start-build.cjs','OWNER-ONE-BUILD-AUTHORIZATION.json','REVIEW-NOTES.txt','OPERATOR-GUARD-TEST.json']
files=[R/n for n in names]+[R/'source'/x['path']for x in inv['inventory']]
for row in inv['inventory']:assert sha(R/'source'/row['path'])==row['sha256']
for p in files:assert p.is_file()and not p.is_symlink()
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p)+'  '+p.relative_to(R).as_posix()+'\n'for p in sorted(files)),encoding='utf-8',newline='\n')
review=sha(R/'REVIEW-SHA256SUMS.txt');operator=sha(R/'start-build.cjs')
s=(B/'tools/submit-authorized-android-v14.py').read_text()
s=s.replace("parents[1]","parents[2]").replace("android-v14-20261210-r1","android-final-v15-20261211-r2")
s=s.replace('36cc8ea7961b74e335ebafbaa3039e9f6331e6964966ebff633d2ee8b6affa97',review).replace('6ef44afe03d7f04d2b7a333fd7bece96d4926b528594d9943130fa945e85e9d8',operator)
start=s.index("authorization={'status':")
end=s.index("with(R/'SUBMISSION-RUNNER-ATTEMPT.json')",start)
s=s[:start]+"authorization=json.loads((R/'OWNER-ONE-BUILD-AUTHORIZATION.json').read_bytes());assert authorization['one_build']is True and authorization['production_changes']is False,'EXISTING_ONE_OFFICIAL_BUILD_AUTHORIZATION_REQUIRED'\n"+s[end:]
s=s.replace('AUTHORIZED_V14','AUTHORIZED_OFFICIAL_V15').replace('version14','version15')
runner=B/'tools/final-release-20261211/submit-official-v15-once.py';assert not runner.exists();runner.write_text(s,encoding='utf-8')
receipt={'status':'OFFICIAL_V15_REVIEW_SEALED_OWNER_ONE_BUILD_AUTHORIZATION_UNUSED','path':R.relative_to(B).as_posix(),
 'review_manifest_sha256':review,'public_archive_sha256':sha(R/'PUBLIC-SOURCE.tar'),'runner_sha256':sha(runner),'operator_sha256':operator,
 'version_code':15,'public_source_files':240,'preflight_checks_reused_exact_source':653,'operator_simulation_checks':15,
 'api':'https://oroconnect.tech/api/index.php','package':'com.oroconnect.mobile',
 'signer_sha256':'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b',
 'native_production_registration_acceptance':False,'fresh_remote_checks':'REQUIRED_INSIDE_OPERATOR_BEFORE_ONE_BUILD',
 'production_registration_activation_authorized':False,'production_deployment_authorized':False,'publication_authorized':False,
 'cloud_builds_started':0,'production_changed':False,'automatic_retry':False,'paid_fallback':False}
O=B/'docs/verification/final-official-build-sealed-20261211-r2.json';assert not O.exists();O.write_text(json.dumps(receipt,indent=2)+'\n');print(json.dumps(receipt))
