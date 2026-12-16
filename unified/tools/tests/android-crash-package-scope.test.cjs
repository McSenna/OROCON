'use strict';
const { test } = require('node:test');
const assert = require('node:assert/strict');
const { packageCrashes } = require('../collect-android-crash.cjs');
const fatal = name => `FATAL EXCEPTION: main\nProcess: ${name}, PID: 321\njava.lang.IllegalStateException: PRIVATE_APPLICATION_MESSAGE\n at com.example.Startup.open(MainActivity.kt:24)\n`;
test('production and diagnostic package crashes stay separate', () => {
  const logs = fatal('com.example.unrelated') + fatal('com.oroconnect.mobile') + fatal('com.oroconnect.mobile.kycdev');
  const production = packageCrashes(logs), diagnostic = packageCrashes(logs, 'com.oroconnect.mobile.kycdev');
  assert.equal(production.length, 1); assert.equal(diagnostic.length, 1);
  assert.notEqual(production[0].raw_text_sha256, diagnostic[0].raw_text_sha256);
  assert.equal(JSON.stringify([...production, ...diagnostic]).includes('PRIVATE_APPLICATION_MESSAGE'), false);
});
test('native diagnostic crash is retained without unrelated or suffix packages', () => {
  const logs = '*** *** ***\nCmdline: com.oroconnect.mobile.kycdev\nFatal signal 6 (SIGABRT)\n#00 pc 001122 /data/app/libhermes.so\n';
  assert.equal(packageCrashes(logs).length, 0);
  const results = packageCrashes(logs, 'com.oroconnect.mobile.kycdev');
  assert.equal(results.length, 1); assert.deepEqual(results[0].native_backtrace_libraries, ['libhermes.so']);
  assert.equal(packageCrashes(fatal('com.oroconnect.mobile.kycdev.unrelated'), 'com.oroconnect.mobile.kycdev').length, 0);
});
test('unreviewed package selectors are rejected', () => {
  assert.throws(() => packageCrashes('', '.*'), /KNOWN_ANDROID_PACKAGE_REQUIRED/);
});
