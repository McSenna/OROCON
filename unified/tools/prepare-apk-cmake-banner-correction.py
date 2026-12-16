"""Prepare one review-only correction of the consumed CMake banner-check failure.

Does not upload source, start a build, change signing or modify production.
"""
from pathlib import Path
import hashlib
import json
import shutil
import subprocess

BASE = Path(__file__).resolve().parents[1]
OLD = BASE / 'releases/android-20261209-r4'
NEW = BASE / 'releases/android-20261209-r5'
OLD_REVIEW = '9503b3cd0fc29cab2edf2012a5f1ded1912cd53d80fdfda02b50fa6d20744a5a'


def digest(raw):
    return hashlib.sha256(raw).hexdigest()


def encode(value):
    return (json.dumps(value, indent=2) + '\n').encode()


def main():
    partial = NEW.exists()
    if partial:
        # Resume only the exact local copy interrupted before any metadata seal.
        # Never overwrite a review packet, build attempt or changed source leaf.
        assert sorted(p.name for p in NEW.iterdir()) == ['source']
    assert digest((OLD / 'REVIEW-SHA256SUMS.txt').read_bytes()) == OLD_REVIEW
    for line in (OLD / 'REVIEW-SHA256SUMS.txt').read_text().splitlines():
        pin, name = line.split('  ', 1)
        assert digest((OLD / name).read_bytes()) == pin
    previous = json.loads((OLD / 'SOURCE-INVENTORY.json').read_bytes())
    assert previous['files'] == 230
    submission = json.loads((OLD / 'CONTINUATION-BUILD-SUBMISSION.json').read_bytes())
    assert submission['builds'][0]['id'] == '82bfd6f0-a84e-42f3-868c-ebed91bab816'
    failure = json.loads((BASE / 'docs/verification/official-local-integration-20261208-r1/APK-R4-CMAKE-FAILURE-DIAGNOSIS.json').read_bytes())
    assert failure['actual_safe_error'] == 'ANDROID_CMAKE_EXECUTION_UNCONFIRMED'
    if not partial:
        NEW.mkdir()
    source = NEW / 'source'
    for item in previous['inventory']:
        raw = (OLD / 'source' / item['path']).read_bytes()
        assert digest(raw) == item['sha256']
        target = source / item['path']
        if partial:
            assert target.is_file() and target.read_bytes() == raw
        else:
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_bytes(raw)
    if partial:
        assert sorted(p.relative_to(source).as_posix() for p in source.rglob('*') if p.is_file()) == sorted(x['path'] for x in previous['inventory'])
    # Reuse the installed dependency tree before any full Expo config inspection.
    # This local-only junction is excluded by the existing EAS archive rules.
    deps = BASE / 'mobile/node_modules'
    assert (deps / 'expo-camera/package.json').is_file()
    if __import__('os').name == 'nt':
        # Directory junctions reuse dependencies without requiring symlink privilege.
        quoted = lambda p: "'" + str(p).replace("'", "''") + "'"
        command = "$ErrorActionPreference='Stop'; New-Item -ItemType Junction -Path " + quoted(source / 'node_modules') + ' -Target ' + quoted(deps) + ' | Out-Null'
        subprocess.run(['powershell.exe', '-NoProfile', '-Command', command], check=True, capture_output=True)
    else:
        (source / 'node_modules').symlink_to(deps, target_is_directory=True)
    scope = json.loads((OLD / 'BUILD-SCOPE.json').read_bytes())
    scope.update(
        transformation='Exact frozen R4 application; correct only the existing SDK hook to accept the official CMake3.22.1 g37088a8 commit suffix. Update eas.json public review digest only. All application/dependency/native identity/signing/API/security files unchanged.',
        supersedes_candidate='82bfd6f0-a84e-42f3-868c-ebed91bab816',
        hosted_release_and_physical_android_acceptance='OFFICIAL_WEBSITE_DEPLOYED; OWNER_ADMIN_GMAIL_OTP_PASS; 17_PROTECTED_GETS_PASS; TARGETED_READ_FIX_AUTHENTICATED_RECHECK_AND_PHYSICAL_ANDROID_PENDING',
    )
    binding = encode(scope)
    (NEW / 'BUILD-SCOPE.json').write_bytes(binding)
    profile = json.loads((source / 'eas.json').read_bytes())
    profile['build']['consolidated-release']['env']['EXPO_PUBLIC_RELEASE_APPROVAL_SHA256'] = digest(binding)
    (source / 'eas.json').write_bytes(encode(profile))
    shutil.copyfile(BASE / 'tools/ensure-android-native-sdk.cjs', source / 'eas-ensure-android-sdk.cjs')
    final, changed = [], []
    for item in previous['inventory']:
        raw = (source / item['path']).read_bytes()
        final.append({'path': item['path'], 'bytes': len(raw), 'sha256': digest(raw)})
        if digest(raw) != item['sha256']:
            changed.append(item['path'])
    assert changed == ['eas-ensure-android-sdk.cjs', 'eas.json'], changed
    (NEW / 'SOURCE-INVENTORY.json').write_bytes(encode({
        'files': 230, 'bytes': sum(x['bytes'] for x in final),
        'public_build_binding_sha256': digest(binding),
        'source_uploaded': False, 'build_started': False, 'inventory': final,
    }))
    (NEW / 'SOURCE-SHA256SUMS.txt').write_text(''.join(x['sha256'] + '  ' + x['path'] + '\n' for x in final), encoding='utf-8', newline='\n')
    start = (OLD / 'start-build.cjs').read_text(encoding='utf-8')
    anchor = "  const native=require(path.join(path.dirname(cli),'../build/project/android/applicationId'));"
    assert start.count(anchor) == 1
    preflight = """  check(fs.existsSync(path.join(source,'node_modules/expo-camera/package.json')),'EXISTING_LOCAL_CAMERA_PLUGIN_REQUIRED');
  const configEnv={...process.env,...profile.env,EAS_BUILD_PROFILE:'consolidated-release',EXPO_NO_DOTENV:'1',EXPO_NO_TELEMETRY:'1'};
  for(const key of ['OROCONNECT_KYC_DEVELOPMENT_BUILD','EXPO_PUBLIC_UNIFIED_LAB','EXPO_PUBLIC_GENUINE_DEVELOPMENT','OROCONNECT_LOCAL_CAPTURE_BUILD'])delete configEnv[key];
  const fullConfig=spawnSync(process.execPath,[path.join(source,'node_modules/expo/bin/cli'),'config','--type','public','--json'],{cwd:source,env:configEnv,encoding:'utf8',timeout:45000,maxBuffer:1048576,windowsHide:true});
  check(!fullConfig.error&&fullConfig.status===0,'FULL_EXPO_CONFIG_PLUGIN_RESOLUTION_REQUIRED_BEFORE_UPLOAD');
  const cfg=JSON.parse(fullConfig.stdout);
  check(cfg.android?.package==='com.oroconnect.mobile'&&cfg.android.versionCode===11
    &&cfg.extra?.eas?.projectId==='611892ec-c705-455a-99dd-8983f07c95ae'
    &&cfg.extra?.apiBase==='https://oroconnect.tech/api/index.php','FULL_EXPO_CONFIG_IDENTITY_REQUIRED');
"""
    (NEW / 'start-build.cjs').write_text(start.replace(anchor, preflight + anchor), encoding='utf-8', newline='\n')
    shutil.copyfile(OLD / 'remote-metadata.cjs', NEW / 'remote-metadata.cjs')
    (NEW / 'APPROVAL-NOTES.txt').write_text('''ONE FREE-PLAN APK BUILD REQUIRES FRESH OWNER APPROVAL -- NO SUBMISSION YET
R4 cloud build82bfd6f0 failed in the SDK hook, before Gradle, at its CMake banner
validator. Google package3.22.1 embeds3.22.1-g37088a8; installed local Windows
SDK executable reports3.22.1-g37088a8-dirty. The old regex rejects both valid
package banners. Linux package bytes were inspected, not executed locally.
Correct only this exact suffix allowance. Retain package source.properties3.22.1,
exit0 and error checks, exact SDK36/CMake/NDK package installation and no license
auto-acceptance.25 focused checks include official suffixes and wrong-version,
unexpected-commit and unsuccessful-execution rejection.
Only two uploaded files differ: existing SDK hook and eas.json review digest.
228 application/native/dependency files remain byte-identical to R4. Same230-file
archive, original signer, com.oroconnect.mobile, version11 and official HTTPS API.
Reused local dependencies and full Expo plugin configuration are verified before
upload, with another full config check in the one-build start command.
Retain Free allowance, medium resources, no active duplicate, frozen credentials,
no purchase/new project/new key or automatic retry. Prior attempts stay preserved.
No production change. Public website download stays pending until an actual
finished APK passes identity/signature/checksum/API checks. Physical test pending.
''', encoding='utf-8', newline='\n')
    (NEW / 'TOOLCHAIN-REVIEW.json').write_bytes(encode({
        'status': 'EXACT_CMAKE_BANNER_CORRECTION_PREPARED_NOT_SUBMITTED',
        'failed_build_id': scope['supersedes_candidate'],
        'actual_failure': failure['actual_safe_error'],
        'official_package': failure['official_linux_package'],
        'local_windows_sdk_execution': failure['existing_local_windows_sdk_execution'],
        'offline_checks': 25, 'changed_uploaded_leaves': changed,
        'other_uploaded_leaves_byte_identical': 228,
        'new_build_submitted': False, 'production_changed': False,
        'new_build_requires_owner_approval': True,
    }))
    print(json.dumps({'status': 'CMAKE_BANNER_CORRECTED_PACKET_PREPARED_NO_SUBMISSION', 'files': 230, 'changed_uploaded_leaves': changed}))


if __name__ == '__main__':
    main()
