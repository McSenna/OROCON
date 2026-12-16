"""Record bounded local-profile regression evidence without starting providers."""
from pathlib import Path
import datetime, hashlib, json, os, subprocess
B = Path(__file__).resolve().parents[2]
D = B / 'docs/verification/local-development-20261210'
O = D / 'LOCAL-PROFILE-CHECKPOINT.json'
assert not O.exists(), 'PRESERVE_EXISTING_LOCAL_PROFILE_CHECKPOINT'
checks = []
env = {k: v for k, v in os.environ.items() if not k.startswith(('OROCONNECT_', 'EXPO_PUBLIC_', 'VITE_', 'EAS_', 'AWS_'))
       and k not in ['NODE_OPTIONS', 'EXPO_TOKEN']}
env['NODE_OPTIONS'] = '--max-old-space-size=256 --require "' + (B / 'tools/tests/forbid-test-network.cjs').as_posix() + '"'
for name, args, cwd in [
    ('local_mobile_profile_and_security', ['C:/Program Files/nodejs/node.exe', '--test', 'tests/localExpoGo.test.cjs',
      'tests/unifiedSecurity.test.cjs', 'tests/releaseBuildConfig.test.cjs'], B / 'mobile'),
    ('local_lan_admission', ['C:/xampp/php/php.exe', '-n', str(B / 'backend/tests/LocalLanDevelopmentTest.php')], B),
]:
    p = subprocess.run(args, cwd=cwd, env=env, capture_output=True, timeout=90)
    raw = p.stdout + p.stderr
    (D / (name + '.txt')).write_bytes(raw)
    checks.append(dict(check=name, exit_code=p.returncode, passed=p.returncode == 0,
                       output_sha256=hashlib.sha256(raw).hexdigest()))
types = json.loads((B / 'docs/verification/local-baseline-20261209/mobile-types-full-regression-r1/RESULT.json').read_text())
stale = [p for p, pin in types.get('source_pins', {}).items()
         if not (B / p).is_file() or hashlib.sha256((B / p).read_bytes()).hexdigest() != pin]
checks.append(dict(check='current_typescript_source_matches_passed_compilation', passed=types['status'] == 'PASS' and not stale,
                   mismatched_source_paths=stale))
report = dict(status='LOCAL_PROFILE_CHECKPOINT_PASS' if all(r['passed'] for r in checks) else 'LOCAL_PROFILE_CHECKPOINT_REQUIRES_REVIEW',
              recorded_at_utc=datetime.datetime.now(datetime.timezone.utc).isoformat(), checks=checks,
              mobile_baseline_scope='505 tests passed before local-profile delta;targeted tests and TypeScript verify the delta.',
              frontend_baseline_scope='311 tests passed before local fictional banner;actual local frontend compilation/readiness verify later source.',
              expo_bundle_receipt='EXPO-GO-BUNDLE-r2.json', native_runtime_acceptance=False,
              production_changed=False, new_eas_builds=0, providers_invoked=False)
report['source_sha256'] = {p: hashlib.sha256((B / p).read_bytes()).hexdigest() for p in [
    'mobile/App.tsx', 'mobile/app.config.js', 'mobile/src/UnifiedApplication.tsx', 'mobile/src/config/api.ts',
    'mobile/src/config/localExpoGo.ts', 'mobile/src/features/security/expoGoProtection.ts',
    'mobile/src/features/security/SensitiveScreen.tsx', 'backend/config/LocalLanDevelopment.php',
    'backend/config/RegistrationHttpAdmission.php', 'backend/helpers/security.php', 'frontend/src/App.jsx']}
O.write_text(json.dumps(report, indent=2) + '\n')
print(json.dumps(report))
