const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.join(path.dirname(require.resolve('../package.json')), 'modules/oroconnect-kyc/android/src/main/java/expo/modules/oroconnectkyc');
// Source-integration regression, NOT execution of Android package-manager/SDK APIs.
test('bridge and private Activity share one build admission check', () => {
  const bridge = fs.readFileSync(path.join(root, 'OroConnectKycModule.kt'), 'utf8');
  const activity = fs.readFileSync(path.join(root, 'KycCaptureActivity.kt'), 'utf8');
  assert.match(bridge, /activity == null \|\| !kycBuildAdmitted\(activity\)/);
  assert.match(activity, /!kycBuildAdmitted\(this\)/);
  assert.doesNotMatch(activity, /packageName != "com\.oroconnect\.mobile\.kycdev"/);
  assert.equal((bridge.match(/internal fun kycBuildAdmitted/g) || []).length, 1);
});
test('shared admission retains official signer, nondebug and release-pin checks', () => {
  const source = fs.readFileSync(path.join(root, 'OroConnectKycModule.kt'), 'utf8');
  assert.match(source, /packageName == "com\.oroconnect\.mobile\.kycdev"\) return debug/);
  assert.match(source, /packageName != "com\.oroconnect\.mobile" \|\| debug\) return false/);
  assert.match(source, /oroconnect\.registration\.releasePin/);
  assert.match(source, /Regex\("\[a-f0-9\]\{64\}"\)\.matches\(pin\)/);
  assert.match(source, /signatures\?\.singleOrNull\(\)/);
  assert.match(source, /f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b/);
  assert.match(source, /catch \(_: Exception\) \{ false \}/);
});
test('Activity still rejects recreation, missing memory, wrong handle and expiry', () => {
  const source = fs.readFileSync(path.join(root, 'KycCaptureActivity.kt'), 'utf8');
  assert.match(source, /savedInstanceState != null \|\| local == null/);
  assert.match(source, /getStringExtra\("handle"\) != KycCaptureMemory\.handle/);
  assert.match(source, /local\.deadline <= System\.currentTimeMillis\(\) \/ 1000/);
  assert.match(source, /KycCaptureMemory\.retire\("interrupted"\); finish\(\); return/);
  assert.match(source, /window\.addFlags\(WindowManager\.LayoutParams\.FLAG_SECURE\)/);
});
