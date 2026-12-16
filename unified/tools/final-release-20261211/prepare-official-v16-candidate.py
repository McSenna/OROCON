"""Prepare the existing official app's next review candidate. No cloud operation."""
from pathlib import Path
import hashlib, io, json, shutil, subprocess, tarfile

B = Path(__file__).resolve().parents[2]
OLD = B / 'releases/android-final-v15-20261211-r3'
RESTORED = B / 'releases/registration-restoration-review-20261211-r2'
R = B / 'releases/android-final-v16-20261211-r1'
M = B / 'mobile'
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
read = lambda p: json.loads(p.read_bytes())
encoded = lambda value: (json.dumps(value, indent=2) + '\n').encode()

assert not R.exists(), 'PRESERVE_CANDIDATE_NO_REPREPARATION'
assert sha(OLD / 'REVIEW-SHA256SUMS.txt') == 'c9b7121e0557dd48eddf9cae3487a2d727889cca8e70d85d5ddaeacce3985150'
assert sha(RESTORED / 'REVIEW-SHA256SUMS.txt') == '062eacb0cbbd72e9eb05195508b87902f80d1468f014a67b99e3ec717d93515f'
for root in (OLD, RESTORED):
    for line in (root / 'REVIEW-SHA256SUMS.txt').read_text().splitlines():
        pin, name = line.split('  ', 1)
        p = root / name
        assert p.resolve().is_relative_to(root) and p.is_file() and not p.is_symlink()
        assert sha(p) == pin, 'REVIEWED_MEMBER_CHANGED'

accepted = read(B / 'docs/verification/original-registration-restoration-current-20261211.json')
assert accepted['regression_tests'] == 95 and accepted['regression_failed'] == 0
assert accepted['actual_form_client_php_tesseract_mariadb_admin_checks'] == 18
assert accepted['typescript'] == 'PASS' and accepted['android_hermes'].startswith('PASS')
rows = read(RESTORED / 'SOURCE-INVENTORY.json')['inventory']
assert len(rows) == 244
inputs = {}
for row in rows:
    name = row['path']
    p = RESTORED / 'source' / name
    assert sha(p) == row['sha256'] and sha(M / name) == row['sha256'], 'ACCEPTED_SOURCE_CHANGED'
    inputs[name] = p.read_bytes()

old_rows = read(OLD / 'SOURCE-INVENTORY.json')['inventory']
old_pins = {v['path']: v['sha256'] for v in old_rows}
for name, raw in inputs.items():
    if name.startswith(('android/', 'modules/')) and name != 'android/app/build.gradle':
        assert hashlib.sha256(raw).hexdigest() == old_pins[name], 'ACCEPTED_NATIVE_SOURCE_CHANGED'
for name in ('package.json', 'package-lock.json'):
    actual, previous = json.loads(inputs[name]), read(OLD / 'source' / name)
    fields = ('dependencies', 'devDependencies', 'overrides') if name == 'package.json' else ('packages',)
    for field in fields:
        assert actual.get(field) == previous.get(field), 'DEPENDENCY_GRAPH_CHANGED'

gradle = (OLD / 'source/android/app/build.gradle').read_text()
assert gradle.count('versionCode 15') == 1
assert "applicationId 'com.oroconnect.mobile'" in gradle
inputs['android/app/build.gradle'] = gradle.replace('versionCode 15', 'versionCode 16').encode()

scope = {
    'schema': 'oroconnect.android-build-scope.v4', 'date': '2026-12-11',
    'status': 'REVIEW_CANDIDATE_PREBUILD_PENDING_NO_BUILD_AUTHORIZATION',
    'project_id': '611892ec-c705-455a-99dd-8983f07c95ae',
    'project': '@ianjames123/oroconnect-mobile', 'android_package': 'com.oroconnect.mobile',
    'version_code': 16, 'version_name': '1.0.0',
    'signer_sha256': 'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b',
    'api': 'https://oroconnect.tech/api/index.php', 'release_scope': 'basic-ocr-manual-review',
    'source_review_sha256': sha(RESTORED / 'REVIEW-SHA256SUMS.txt'),
    'prior_signed_v15_apk_sha256': '1b59f3523a55596fb5c206d75852792d2c7a90210bbaf49928ae5d617a983844',
    'subscription': 'Free_REQUIRED_FRESH_CHECK_BEFORE_SEPARATELY_AUTHORIZED_SUBMISSION',
    'current_source_inputs': rows,
    'changes': ['Restored original Account/ID/optional Face/Review presentation',
                'Evidence-bound Gmail OTP in Review, as selected by owner',
                'Prevent successful OCR cleanup from unmounting the Review controller',
                'Complete strict public source allowlist; original SDK post-install hook retained'],
    'prior_native_camera_cookie_dependencies_unchanged': True,
    'local_acceptance': {'affected_regressions': 95, 'actual_form_api_ocr_database_admin_checks': 18,
                         'native_widgets_substituted': True, 'captured_local_otp': True,
                         'prior_genuine_gmail_acceptance_preserved': True},
    'new_eas_build_authorized': False, 'prior_v15_build_authorization_consumed': True,
    'cloud_builds_submitted': 0, 'automatic_retry': False, 'paid_fallback': False,
    'production_changed': False, 'publication_authorized': False,
    'real_identity_processing_authorized': False, 'facial_processing_mandatory': False,
    'native_restored_registration_acceptance': 'PENDING_SIGNED_APK_PHYSICAL_TEST',
    'production_registration_runtime': 'NOT_ACTIVATED_NOT_ACCEPTED',
    'production_sms_service_runtime': 'NOT_ACTIVATED_NOT_ACCEPTED',
}
R.mkdir()
(R / 'BUILD-SCOPE.json').write_bytes(encoded(scope))
binding = sha(R / 'BUILD-SCOPE.json')
eas = read(OLD / 'source/eas.json')
eas['build']['consolidated-release']['env'].update(
    OROCONNECT_RELEASE_VERSION_CODE='16', EXPO_PUBLIC_RELEASE_APPROVAL_SHA256=binding,
    EXPO_PUBLIC_RELEASE_SCOPE='basic-ocr-manual-review')
inputs['eas.json'] = encoded(eas)
source = R / 'source'
for name, raw in inputs.items():
    p = source / name
    p.parent.mkdir(parents=True, exist_ok=True)
    p.write_bytes(raw)
inventory = [{'path': name, 'bytes': len(raw), 'sha256': hashlib.sha256(raw).hexdigest()}
             for name, raw in sorted(inputs.items())]
(R / 'SOURCE-INVENTORY.json').write_bytes(encoded({'files': len(inventory), 'inventory': inventory,
    'public_build_binding_sha256': binding, 'source_uploaded': False, 'build_started': False}))
(R / 'SOURCE-SHA256SUMS.txt').write_text(''.join(v['sha256'] + '  ' + v['path'] + '\n' for v in inventory), encoding='ascii')
with tarfile.open(R / 'PUBLIC-SOURCE.tar', 'x', format=tarfile.USTAR_FORMAT) as archive:
    for row in inventory:
        info = tarfile.TarInfo(row['path'])
        info.size = row['bytes']; info.mode = 0o755 if row['path'] == 'android/gradlew' else 0o644
        info.uid = info.gid = info.mtime = 0
        archive.addfile(info, io.BytesIO(inputs[row['path']]))
with tarfile.open(R / 'PUBLIC-SOURCE.tar') as archive:
    members = archive.getmembers()
    assert len(members) == 244
    for member, row in zip(members, inventory):
        assert member.isfile() and member.name == row['path']
        assert hashlib.sha256(archive.extractfile(member).read()).hexdigest() == row['sha256']
(R / 'PUBLIC-ARCHIVE-INTEGRITY.json').write_bytes(encoded({'status': 'PASS', 'files': 244,
    'sha256': sha(R / 'PUBLIC-SOURCE.tar'), 'credentials_included': False, 'source_uploaded': False, 'build_started': False}))
delta = {'changed': [v['path'] for v in inventory if v['path'] in old_pins and v['sha256'] != old_pins[v['path']]],
    'added': [v['path'] for v in inventory if v['path'] not in old_pins], 'removed': [],
    'native_dependencies_unchanged': True, 'version_only_native_gradle_change': True,
    'prior_signed_v15_preserved': True, 'production_changed': False}
(R / 'V15-TO-V16-DELTA.json').write_bytes(encoded(delta))
link = subprocess.run(['cmd.exe', '/d', '/c', 'mklink', '/J', str(source / 'node_modules'), str(M / 'node_modules')], capture_output=True)
assert link.returncode == 0, 'LOCAL_DEPENDENCY_JUNCTION_REQUIRED'

# Reuse the established real Expo/EAS parser, dependency and archive checker.
checker = (B / 'tools/check-android-v15-candidate.cjs').read_text()
for old, new in [
    ('android-v15-20261210-r1', 'android-final-v16-20261211-r1'),
    ('versionCode===15', 'versionCode===16'),
    ("context.flavor))==='15'", "context.flavor))==='16'"),
    ('ORO_V15_CHECK_LABEL', 'ORO_V16_CHECK_LABEL'), ('V15', 'V16')]:
    assert old in checker, 'CHECKER_ADAPTATION_ANCHOR_REQUIRED'
    checker = checker.replace(old, new)
check_path = B / 'tools/check-android-v16-candidate.cjs'
assert not check_path.exists(); check_path.write_text(checker, encoding='utf-8')
runner = (B / 'tools/run-android-v15-check.py').read_text()
for old, new in [('android-v15-20261210-r1', 'android-final-v16-20261211-r1'),
                 ('check-android-v15-candidate.cjs', 'check-android-v16-candidate.cjs'),
                 ('v15-release-export', 'v16-release-export'), ('ORO_V15_CHECK_LABEL', 'ORO_V16_CHECK_LABEL'),
                 ('VERSION15', 'VERSION16')]:
    assert old in runner; runner = runner.replace(old, new)
runner_path = B / 'tools/run-android-v16-check.py'
assert not runner_path.exists(); runner_path.write_text(runner, encoding='utf-8')
(R / 'REVIEW-NOTES.txt').write_text('''OFFICIAL OROCONNECT V16 - CANDIDATE REVIEW, NO CLOUD BUILD AUTHORIZATION
This updates the same existing application/package/project/API, not a defense app.
The signed v15 and its physical acceptance remain preserved. Code16 supports an
in-place update over15 with the original signing certificate; do not uninstall.

Restored Account/ID/optional Face/Review presentation retains the secure client,
genuine OCR and evidence-bound Gmail OTP in Review. Successful temporary-image
cleanup no longer unmounts Review. Facial comparison is not a basic prerequisite.
No native module/dependency upgrade or working appointment backend change.

The public-build binding is a source-review digest, NOT institutional permission,
cloud-build authorization or production admission. The maintained mobile/eas.json
still has its unapproved sentinel; only this inactive candidate freezes code16.
Do not invoke EAS until candidate checks pass and a separate one-build approval is
recorded. The prior ONE-build authorization was consumed by successful v15.

Native restored registration remains untested. Local95 affected cases and18 real
form/PHP/Tesseract/MariaDB/admin checks use fictional records and substituted native
widgets/captured local OTP. Prior genuine Gmail and physical camera/SMS evidence
are preserved, not relabeled as a new end-to-end native registration acceptance.
Real production registration/document issuance remains gated by approved policies.
No SMS, paid fallback, automatic retry, deployment or publication is included.
''', encoding='utf-8')
print(json.dumps({'status': 'OFFICIAL_V16_REVIEW_SOURCE_PREPARED_PREFLIGHT_PENDING',
    'files': 244, 'changed_from_v15': len(delta['changed']), 'added': len(delta['added']),
    'build_binding_sha256': binding, 'source_archive_sha256': sha(R / 'PUBLIC-SOURCE.tar'),
    'new_builds': 0, 'production_changed': False}))
