"""Refresh changed registration evidence only; preserve sealed source manifests."""
from pathlib import Path,PurePosixPath
import hashlib,json,re
B=Path(__file__).resolve().parents[2];D=B/'docs';index=D/'PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt'
rows={}
for line in index.read_text(encoding='utf-8-sig').splitlines():
 digest,name=line.split('  ',1);rel=PurePosixPath(name)
 assert re.fullmatch('[a-f0-9]{64}',digest)and not rel.is_absolute()and'..'not in rel.parts and name not in rows
 rows[name]=digest
names={'docs/REGISTRATION-V16-ACTIVATION-DECISION-20261211.txt','docs/V16-REGISTRATION-ACTIVATION-STATUS-20261211.txt',
 'docs/BASIC-REGISTRATION-ACTIVATION-CHECKLIST.txt','docs/OFFICIAL-RELEASE-ACTIVATION-DECISIONS.txt',
 'docs/COORDINATED-RELEASE-READINESS-20261211-r2.txt','docs/FINAL-RELEASE-COMPOSITION.json',
 'docs/FINAL-MODULE-ACCEPTANCE.json','docs/PRODUCTION-ISSUE-TRACKER.json',
 'docs/verification/coordinated-release-readiness-current-20261211.json',
 'docs/verification/v16-registration-followup-current-20261211.json',
 'docs/verification/official-coordinated-release-current-20261211.json',
 'docs/REGISTRATION-GATE-MAP-20261211.txt','docs/verification/registration-gate-audit-current-20261211.json',
 'docs/REGISTRATION-POLICY-RECOMMENDATIONS-20261211.txt','docs/NATIVE-REGISTRATION-ACCEPTANCE-SETUP-20261211.txt',
 'docs/REGISTRATION-ACTIVATION-VERIFICATION-CHECKLIST-20261211.txt','docs/OFFICIAL-COORDINATED-CUTOVER-RUNBOOK-20261211.txt',
 'docs/verification/native-registration-preparation-current-20261211.json',
 'docs/verification/native-registration-prerequisites-20261211-r1.json',
 'docs/verification/native-registration-workspace-20261211-r1.json',
 'docs/verification/native-registration-harness-offline-20261211-r1.json',
 'docs/REGISTRATION-OFFICIAL-DECISION-ONE-PAGE-20261211.txt',
 'docs/REGISTRATION-CURRENT-IMPLEMENTATION-20261211.txt',
 'docs/verification/registration-retention-release-current-20261211.json',
 'docs/verification/basic-retention-backend-review-20261211-r5.json',
 'docs/verification/registration-retention-binding-20261211-r4.json',
 'backend/services/BasicRegistrationRetentionWorker.php','backend/services/BasicRegistrationProductionRuntime.php',
 'backend/services/RegistrationRetentionWorker.php','backend/services/RegistrationRetention.php',
 'backend/services/RegistrationIntakeMetadataAsset.php','backend/jobs/basic-registration-retention.php',
 'backend/tests/BasicRegistrationRetentionWorkerTest.php','backend/tests/BasicRegistrationRecoveryPreflightTest.php',
 'backend/tests/RegistrationRetentionWorkerTest.php',
 'backend/services/OfficialStaffCompatibility.php','backend/services/BasicRegistrationProductionPolicy.php',
 'backend/tests/BasicStaffCompatibilityScopeTest.php','backend/tests/BasicRegistrationProductionPolicyTest.php',
 'docs/verification/basic-preserved-staff-reproduction-20261211.log','docs/verification/basic-staff-backend-review-20261211-r4.json'}
for directory in ['releases/registration-activation-v16-20261211-r1','releases/registration-activation-v16-20261211-r2','releases/registration-activation-v16-20261211-r3','releases/registration-activation-v16-20261211-r4','releases/official-coordinated-deployment-20261211-r4','releases/official-coordinated-deployment-20261211-r5','docs/verification/basic-staff-scope-correction-20261211-r1','docs/verification/coordinated-production-payload-20261211-r5','docs/verification/coordinated-production-payload-20261211-r6','docs/verification/basic-retention-correction-20261211-r1']:
 for p in(B/directory).rglob('*'):
  if p.is_file():names.add(p.relative_to(B).as_posix())
for p in(B/'tools/final-release-20261211').iterdir():
 if p.is_file()and p.suffix in{'.py','.cjs','.php','.txt'}:names.add(p.relative_to(B).as_posix())
for p in(B/'tools/native-registration-acceptance').iterdir():
 if p.is_file()and p.suffix in{'.py','.cjs','.ts','.tsx','.txt'}:names.add(p.relative_to(B).as_posix())
for pattern in ['v16-registration-admission-contract-20261211-*.json',
 'basic-retention-http-20261211-*.json',
 'existing-restored-registration-*-20261211-r1.json','public-basic-registration-*.json','registration-deployed-source-*.json',
 'registration-activation-*-20261211*.json','registration-runtime-binding*-20261211*.json','registration-corrected-backend-binding-20261211-r3.json']:
 for p in(D/'verification').glob(pattern):names.add(p.relative_to(B).as_posix())
for name in names:
 p=B/name;assert p.is_file()and not p.is_symlink()and p.resolve().is_relative_to(B)
 rows[name]=hashlib.sha256(p.read_bytes()).hexdigest()
assert index.relative_to(B).as_posix()not in rows
index.write_text(''.join(rows[n]+'  '+n+'\n'for n in sorted(rows)),encoding='utf-8',newline='\n')
print(json.dumps({'status':'REGISTRATION_FOLLOWUP_PUBLIC_INDEX_UPDATED','files_rehashed':len(names),'total_files':len(rows),
 'unchanged_previous_digests_retained':True,'sealed_manifests_changed':False,'production_changed':False}))
