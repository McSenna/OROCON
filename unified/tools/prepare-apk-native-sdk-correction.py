"""Freeze a minimal correction of the consumed R3 CMake failure. No remote actions."""
from pathlib import Path
import hashlib, json, shutil

BASE = Path(__file__).resolve().parents[1]
OLD = BASE / 'releases/android-20261209-r3'
NEW = BASE / 'releases/android-20261209-r4'
OLD_REVIEW = '70186c1e0516e73aa0720140ce5e02641505daee6f636b4e2c90c36b39213c93'

def digest(raw):
    return hashlib.sha256(raw).hexdigest()

def encode(value):
    return (json.dumps(value, indent=2) + '\n').encode()

def main():
    if NEW.exists():
        raise RuntimeError('PRESERVE_EXISTING_CORRECTION')
    assert digest((OLD / 'REVIEW-SHA256SUMS.txt').read_bytes()) == OLD_REVIEW
    for line in (OLD / 'REVIEW-SHA256SUMS.txt').read_text().splitlines():
        pin, name = line.split('  ', 1)
        assert digest((OLD / name).read_bytes()) == pin
    inventory = json.loads((OLD / 'SOURCE-INVENTORY.json').read_bytes())
    assert inventory['files'] == 230
    for item in inventory['inventory']:
        assert digest((OLD / 'source' / item['path']).read_bytes()) == item['sha256']
    failure = json.loads((BASE / 'docs/verification/official-local-integration-20261208-r1/android-r3-failure/SANITIZED-RESULT.json').read_bytes())
    assert failure['build_id'] == '1a8ea5e0-35be-43d2-ad7a-bec72a06a575'
    assert any("CMake '3.22.1' was not found" in item['message'] for item in failure['findings'])
    NEW.mkdir()
    source = NEW / 'source'
    for item in inventory['inventory']:
        target = source / item['path']
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(OLD / 'source' / item['path'], target)
    scope = json.loads((OLD / 'BUILD-SCOPE.json').read_bytes())
    scope.update(transformation='Exact frozen R3 application; replace only its EAS SDK hook to admit the exact CMake 3.22.1 and NDK 27.1.12297006 prerequisites together with SDK36. Update only eas.json public scope digest. No application, native identity, signing, endpoint, dependency-version or security-gate changes.',
                 supersedes_candidate=failure['build_id'],
                 sdk_packages=['build-tools;36.0.0', 'platforms;android-36', 'cmake;3.22.1', 'ndk;27.1.12297006'],
                 public_website_access='EXTERNAL_HTTPS_200_VERIFIED_AFTER_EXACT_LEGACY_NFT_TCP_HOLD_REMOVAL',
                 hosted_release_and_physical_android_acceptance='PUBLIC_ROOT_AND_ANONYMOUS_AUTH_REJECTION_VERIFIED; AUTHENTICATED_AND_PHYSICAL_ANDROID_ACCEPTANCE_PENDING')
    binding = encode(scope)
    pin = digest(binding)
    (NEW / 'BUILD-SCOPE.json').write_bytes(binding)
    profile = json.loads((source / 'eas.json').read_bytes())
    profile['build']['consolidated-release']['env']['EXPO_PUBLIC_RELEASE_APPROVAL_SHA256'] = pin
    (source / 'eas.json').write_bytes(encode(profile))
    shutil.copyfile(BASE / 'tools/ensure-android-native-sdk.cjs', source / 'eas-ensure-android-sdk.cjs')
    final = []
    changed = []
    for item in inventory['inventory']:
        raw = (source / item['path']).read_bytes()
        final.append({'path': item['path'], 'bytes': len(raw), 'sha256': digest(raw)})
        if digest(raw) != item['sha256']:
            changed.append(item['path'])
    assert changed == ['eas-ensure-android-sdk.cjs', 'eas.json'], changed
    (NEW / 'SOURCE-INVENTORY.json').write_bytes(encode({'files': len(final), 'bytes': sum(x['bytes'] for x in final),
        'public_build_binding_sha256': pin, 'source_uploaded': False, 'build_started': False, 'inventory': final}))
    (NEW / 'SOURCE-SHA256SUMS.txt').write_text(''.join(x['sha256'] + '  ' + x['path'] + '\n' for x in final), encoding='utf-8', newline='\n')
    for name in ('start-build.cjs', 'remote-metadata.cjs'):
        shutil.copyfile(OLD / name, NEW / name)
    notes = '''ANDROID VERSION11 NATIVE BUILD PREREQUISITE CORRECTION -- ONE BUILD REQUIRES APPROVAL
Consumed R3 failed: required CMake3.22.1 absent from the disposable EAS worker.
Only two uploaded files change: existing SDK hook and eas.json public scope digest.
The hook checks SDK36 Build Tools/platform, exact CMake3.22.1 and NDK27.1.12297006
together, installs only missing packages with the existing sdkmanager, then checks
the actual CMake and Ninja executables. No automated license acceptance.
All 228 other uploaded files are byte-identical to the reviewed R3 application.
The existing app/project, com.oroconnect.mobile, version11, original signer,
official HTTPS API, security restrictions and 230-file archive remain preserved.
Retain Free subscription, medium resources, public internal links, remote signer
and --freeze-credentials. Recheck allowance and active builds before submission.
No paid fallback, new project/key, automatic retry, benchmark or VPS change.
No build is submitted by preparation or local archive review.
A completed APK must pass package/version/original signer/checksum/official API
verification before the existing website Download APK button is updated.
Real biometric processing and missing-policy document actions remain restricted.
'''
    (NEW / 'APPROVAL-NOTES.txt').write_text(notes, encoding='utf-8', newline='\n')
    (NEW / 'TOOLCHAIN-REVIEW.json').write_bytes(encode({'status': 'EXACT_NATIVE_PREREQUISITE_CORRECTION_PREPARED_NOT_SUBMITTED',
        'failed_build_id': failure['build_id'], 'failed_task': 'react-native-worklets:configureCMakeRelWithDebInfo[arm64-v8a]',
        'actual_error': "[CXX1300] CMake '3.22.1' was not found in SDK, PATH, or by cmake.dir property.",
        'changed_uploaded_leaves': changed, 'other_uploaded_leaves_byte_identical': 228,
        'hook_sha256': digest((source / 'eas-ensure-android-sdk.cjs').read_bytes()),
        'sdk_package_versions_changed': False, 'app_dependency_versions_changed': False,
        'source_uploaded': False, 'build_submitted': False, 'credentials_changed': False,
        'production_changed': False, 'automatic_retry': False}))
    print(json.dumps({'status': 'NATIVE_SDK_CORRECTED_SOURCE_READY_NOT_SUBMITTED', 'files': len(final),
        'changed_uploaded_leaves': changed, 'build_submitted': False}))

if __name__ == '__main__':
    main()
