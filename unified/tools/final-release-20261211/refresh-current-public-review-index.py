"""Refresh editable public index;never modifies a sealed release manifest."""
from pathlib import Path,PurePosixPath
import hashlib,json
B=Path(__file__).resolve().parents[2];D=B/'docs';index=D/'PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt'
names={line.split('  ',1)[1]for line in index.read_text(encoding='utf-8-sig').splitlines()}
withdrawn={'backend/config/DefenseEnvironment.php','backend/tests/DefenseEnvironmentTest.php','mobile/src/config/defenseRelease.ts'}
removed=[]
for name in list(names):
    if name in withdrawn and not(B/name).exists():names.remove(name);removed.append(name)
for p in (B/'tools/final-release-20261211').glob('*'):
    if p.is_file()and p.suffix in {'.py','.cjs','.php','.txt'}:names.add(p.relative_to(B).as_posix())
for directory in ['releases/final-runtime-integration-20261211-r3','releases/registration-restoration-review-20261211-r1','releases/registration-restoration-review-20261211-r2']:
    for p in (B/directory).rglob('*'):
        if p.is_file():names.add(p.relative_to(B).as_posix())
android=B/'releases/android-final-v15-20261211-r3'
for line in (android/'REVIEW-SHA256SUMS.txt').read_text().splitlines():names.add((android/line.split('  ',1)[1]).relative_to(B).as_posix())
for name in ['REVIEW-SHA256SUMS.txt','BUILD-SUBMISSION.json','APK-DOWNLOAD.json','APK-VERIFICATION.json','APK-NATIVE-PRESENCE.json','APK-COOKIE-LINKAGE.json','OWNER-PHONE-TEST-DOWNLOAD.json','OroConnect-1.0.0-v15-arm64.apk']:
    names.add((android/name).relative_to(B).as_posix())
current_path=D/'verification/coordinated-release-readiness-current-20261211.json'
if current_path.exists():
    current=json.loads(current_path.read_bytes())
    for root_name in [current['android_review'],current['website_backend_review']]:
        root=B/root_name
        for line in(root/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
            names.add((root/line.split('  ',1)[1]).relative_to(B).as_posix())
        names.add((root/'REVIEW-SHA256SUMS.txt').relative_to(B).as_posix())
    latest_android=B/current['android_review']
    for name in ['OWNER-V16-ONE-BUILD-AUTHORIZATION.json','BUILD-ATTEMPT.json',
                 'BUILD-SUBMISSION.json','SUBMISSION-RUNNER-ATTEMPT.json','SUBMISSION-RUNNER-RESULT.json',
                 'PREBUILD-REMOTE-METADATA.json','ARTIFACT-VERIFICATION-ATTEMPT.json',
                 'APK-DOWNLOAD.json','APK-VERIFICATION.json','APK-NATIVE-PRESENCE.json',
                 'APK-COOKIE-LINKAGE.json','OWNER-PHONE-TEST-DOWNLOAD.json',
                 'OroConnect-1.0.0-v16-arm64.apk']:
        p=latest_android/name
        if p.is_file():names.add(p.relative_to(B).as_posix())
    for p in latest_android.glob('BUILD-STATUS-LIGHT-*.json'):
        names.add(p.relative_to(B).as_posix())
    names.update([current['report'],current_path.relative_to(B).as_posix(),
        'docs/V16-REGISTRATION-ACTIVATION-STATUS-20261211.txt',
        'docs/REGISTRATION-V16-ACTIVATION-DECISION-20261211.txt',
        'docs/verification/v16-registration-followup-current-20261211.json',
        'docs/V16-PHYSICAL-ACCEPTANCE-CHECKLIST.txt',
        'docs/verification/official-v16-artifact-tools-20261211.json',
        'docs/OFFICIAL-COORDINATED-CUTOVER-RUNBOOK-20261211.txt',
        'docs/verification/COORDINATED-CANDIDATES-SEALED-20261211-r1.json',
        'docs/verification/COORDINATED-CANDIDATES-SEALED-20261211-r2.json',
        'docs/verification/SEALED-COORDINATED-CANDIDATES-INTEGRITY-20261211-r2.json',
        'docs/verification/local-registration-policy-after-bootstrap-fix-20261211.json',
        'backend/integration/router.php','backend/integration/Authorization.php',
        'backend/services/scheduled/ScheduledEmailRuntime.php',
        'backend/tests/IntegrationAdminOtpDeliveryTest.php','backend/tests/IntegrationFixtureIsolationTest.php',
        'backend/tests/ScheduledEmailRuntimePolicyTest.php',
        'tools/check-android-v16-candidate.cjs','tools/run-android-v16-check.py',
        'tools/run-android-v16-tail-check.py','tools/run-android-v16-sequential-doctor.py'])
    for pattern in ['v16-registration-admission-contract-20261211-*.json',
                    'existing-restored-registration-*-20261211-r1.json',
                    'public-basic-registration-*.json','registration-deployed-source-*.json']:
        for p in(D/'verification').glob(pattern):
            if p.is_file():names.add(p.relative_to(B).as_posix())
    for directory in ['basic-admin-mail-correction-20261211-r1','basic-scheduled-mail-regression-20261211-r1',
                      'coordinated-production-payload-20261211-r1','coordinated-production-payload-20261211-r2',
                      'coordinated-production-payload-20261211-r3','coordinated-production-payload-20261211-r4']:
        for p in(D/'verification'/directory).glob('*'):
            if p.is_file()and p.suffix in{'.json','.log','.php'}:names.add(p.relative_to(B).as_posix())
for directory in ['docs/verification/basic-existing-storage-20261211-r1','docs/verification/final-migration-preflight-20261211-r1','docs/verification/final-admin-queue-states-20261211-r2','docs/verification/final-official-basic-20261211-r3','docs/verification/final-official-ui-20261211-r4']:
    for p in (B/directory).glob('*'):
        if p.is_file()and p.suffix in {'.json','.png','.sql'}:names.add(p.relative_to(B).as_posix())
for p in (B/'mobile/src/features/registrationIntake/original').glob('*'):
    if p.is_file()and p.suffix in {'.ts','.tsx'}:names.add(p.relative_to(B).as_posix())
for pattern in ['original-registration-*','restored-registration-*','registration-cleanup-*','production-native-schema-owner-read-20261211.json','v15-owner-physical-acceptance-20261211.json','REGISTRATION-RESTORATION-REVIEW-20261211-*.json','registration-restoration-review-integrity-20261211-*.json','verified-v15-build-hook-retained-20261211.json']:
    for p in (D/'verification').glob(pattern):
        if p.is_file()and p.suffix in {'.json','.log'}:names.add(p.relative_to(B).as_posix())
for directory in ['docs/verification/original-registration-preview-20261211-r2','docs/verification/restored-registration-export-20261211-r2']:
    for p in (B/directory).glob('*'):
        if p.is_file()and p.suffix in {'.json','.png','.log'}:names.add(p.relative_to(B).as_posix())
names.update(['docs/ORIGINAL-REGISTRATION-RESTORATION-20261211.txt','docs/BASIC-REGISTRATION-ACTIVATION-CHECKLIST.txt','docs/OFFICIAL-RELEASE-ACTIVATION-DECISIONS.txt',
 'mobile/.easignore','mobile/package.json','mobile/eas-ensure-android-sdk.cjs',
 'mobile/tests/originalRegistrationFlow.test.cjs','mobile/tests/registrationCaptureHandoff.test.cjs','mobile/tests/helpers/registrationPresentation.cjs',
 'tools/run-restored-registration-export.py'])
names.update([
 'frontend/src/pages/RegistrationIntakeReview.jsx','frontend/src/pages/RegistrationIntakeQueue.test.jsx','frontend/vitest.config.js',
 'backend/services/BasicRegistrationProductionRuntime.php','backend/helpers/paths.php',
 'backend/migrations/DocumentPdfMigrationPreflight.php','backend/tests/DocumentPdfMigrationPreflightTest.php','backend/tests/BasicRegistrationStorageBindingTest.php',
 'tools/build-final-official-basic-r3.cjs','tools/local-development/run-final-official-basic-compile-r3.py',
 'docs/FINAL-COORDINATED-RELEASE-PROGRESS-20261211.txt','docs/FINAL-OFFICIAL-V15-BUILD-CONTINUATION-20261211.txt',
 'docs/verification/official-coordinated-release-current-20261211.json',
 'docs/verification/FINAL-RUNTIME-INTEGRATION-REVIEW-20261211-r3.json',
 'docs/verification/official-v15-preflight-path-stop-20261211-r1.json',
 'docs/verification/final-official-build-tooling-r3-sealed-20261211.json',
 'docs/verification/final-official-build-tooling-r3-sealed-gate-20261211.json',
 'docs/verification/final-native-schema-inventory-prepared-20261211.json',
 'docs/verification/official-v15-completed-build-extra-elevated-invocation-20261211.json',
])
assert index.relative_to(B).as_posix()not in names,'NO_MANIFEST_SELF_REFERENCE'
rows=[]
for name in sorted(names):
    rel=PurePosixPath(name);p=B/name
    assert not rel.is_absolute()and'..'not in rel.parts and p.is_file()and not p.is_symlink()and p.resolve().is_relative_to(B),'PUBLIC_INDEX_MEMBER_CUSTODY_REQUIRED'
    h=hashlib.sha256()
    with p.open('rb')as f:
        for block in iter(lambda:f.read(1024*1024),b''):h.update(block)
    rows.append(h.hexdigest()+'  '+name+'\n')
index.write_text(''.join(rows),encoding='utf-8',newline='\n')
print(json.dumps({'status':'EDITABLE_PUBLIC_INDEX_REFRESHED','indexed_files':len(rows),'known_withdrawn_entries_removed':removed,'sealed_manifests_modified':False,'production_changed':False,'new_builds':0,'new_sms':0}))
