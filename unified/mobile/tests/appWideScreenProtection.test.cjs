const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(require.resolve('../package.json'), '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');

// Source composition checks only; these do NOT execute Android window APIs.
test('host owns FLAG_SECURE before first content and on resume without clearing it', () => {
  const host = read('android/app/src/main/java/com/oroconnect/mobile/kycdev/MainActivity.kt');
  assert.match(host, /import android\.view\.WindowManager/);
  const create = host.slice(host.indexOf('override fun onCreate'), host.indexOf('override fun onResume'));
  assert.ok(create.indexOf('FLAG_SECURE') < create.indexOf('super.onCreate'));
  const resume = host.slice(host.indexOf('override fun onResume'), host.indexOf('override fun getMainComponentName'));
  assert.ok(resume.indexOf('FLAG_SECURE') < resume.indexOf('super.onResume'));
  assert.doesNotMatch(host, /clearFlags/);
});
test('lease restoration respects host secure baseline; KYC has its own secure activity', () => {
  const window = read('modules/oroconnect-kyc/android/src/main/java/expo/modules/oroconnectkyc/SensitiveWindow.kt');
  assert.match(window, /baseline\[next\] = next\.attributes\.flags and WindowManager\.LayoutParams\.FLAG_SECURE != 0/);
  assert.match(window, /if \(!wasSecure\) ownedWindow\.clearFlags/);
  const capture = read('modules/oroconnect-kyc/android/src/main/java/expo/modules/oroconnectkyc/KycCaptureActivity.kt');
  assert.ok(capture.indexOf('FLAG_SECURE') < capture.indexOf('super.onCreate'));
  assert.match(capture, /GestureCamera/); assert.match(capture, /FaceLivenessDetector/);
});
test('no print protection bypass and official host uses same reviewed sources', () => {
  const print = read('modules/oroconnect-kyc/android/src/main/java/expo/modules/oroconnectkyc/PaymentPdfPrint.kt');
  assert.match(print, /manager\.print/); assert.doesNotMatch(print, /clearFlags|FLAG_SECURE/);
  const build = read('android/app/build.gradle');
  assert.match(build, /com\.oroconnect\.mobile/);
  assert.match(build, /OROCONNECT_OFFICIAL_RELEASE_BUILD/);
  assert.match(read('app.config.js'), /updates: \{ enabled: false \}/);
});
