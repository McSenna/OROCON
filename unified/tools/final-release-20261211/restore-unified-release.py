"""Withdraw the unsubmitted parallel defense routing; retain exact evidence."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[2];O=B/'docs/verification/defense-expansion-withdrawn-20261211-r1'
assert not O.exists(),'PRESERVE_WITHDRAWAL_EVIDENCE'
M=B/'releases/android-v15-20261210-r1/source'
W=B/'releases/final-runtime-integration-20261211-r1/review-source'
mobile=['App.tsx','src/config/registrationRelease.ts','src/config/api.ts','src/features/module01aIntegration/client.ts',
 'src/features/module01aIntegration/BasicRegistrationEntry.tsx','src/features/module01aIntegration/CapturedRegistrationScreen.tsx',
 'src/features/module01aIntegration/AuthorizedTrialCapture.tsx']
backend=['backend/config/UnifiedDevelopment.php','backend/config/RegistrationHttpAdmission.php','backend/unified-router.php','backend/integration/router.php','backend/helpers/security.php']
pairs=[(B/'mobile'/n,M/n)for n in mobile]+[(B/n,W/n)for n in backend]
removed=[B/n for n in ['backend/config/DefenseEnvironment.php','backend/tests/DefenseEnvironmentTest.php','mobile/src/config/defenseRelease.ts']]
sha=lambda raw:hashlib.sha256(raw).hexdigest()
for p,old in pairs:
 assert p.is_file()and old.is_file()and not p.is_symlink()and b'defense' in p.read_bytes().lower()
 assert b'DefenseEnvironment'not in old.read_bytes()and b'defenseApplicationEnabled'not in old.read_bytes()
for p in removed:assert p.is_file()and p.resolve().is_relative_to(B)and not p.is_symlink()
O.mkdir();rows=[]
for p,old in pairs:
 raw=p.read_bytes();rel=p.relative_to(B).as_posix();backup=O/'withdrawn-source'/(rel+'.withdrawn.txt');backup.parent.mkdir(parents=True,exist_ok=True);backup.write_bytes(raw)
 restored=old.read_bytes();p.write_bytes(restored);assert p.read_bytes()==restored
 rows.append({'path':rel,'withdrawn_sha256':sha(raw),'restored_sha256':sha(restored),'restored_from':old.relative_to(B).as_posix()})
for p in removed:
 raw=p.read_bytes();rel=p.relative_to(B).as_posix();backup=O/'withdrawn-source'/(rel+'.withdrawn.txt');backup.parent.mkdir(parents=True,exist_ok=True);backup.write_bytes(raw)
 p.unlink();rows.append({'path':rel,'withdrawn_sha256':sha(raw),'removed_from_active_source':True})
r={'status':'ORIGINAL_UNIFIED_RELEASE_SOURCE_RESTORED','files_restored':len(pairs),'defense_only_active_files_removed':len(removed),'files':rows,
 'preserved_useful_corrections':['Basic production registration composition and manual review','Native PHP cURL TextBee transport and post-commit notifications','Administrator basic-only presentation restriction','Resident service history and document PDF workflows'],
 'official_api':'https://oroconnect.tech/api/index.php','production_database':'oro_live_v2','package':'com.oroconnect.mobile',
 'defense_apk_built':False,'defense_backend_deployed':False,'defense_database_created':False,'cloud_builds_submitted':0,
 'production_changed':False,'existing_local_fictional_test_database_preserved':True,'archived_source_is_inactive':True}
(O/'RESULT.json').write_text(json.dumps(r,indent=2)+'\n');print(json.dumps({k:v for k,v in r.items()if k!='files'}))
