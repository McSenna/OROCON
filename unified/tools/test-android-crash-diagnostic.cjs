'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const { summarize, packageCrashes } = require('./collect-android-crash.cjs');

test('native exception structural evidence retains type failure and frame without account text', () => {
  const report = summarize('java.lang.ClassCastException: java.lang.String cannot be cast to java.lang.Boolean\n'
    + ' at com.swmansion.rnscreens.ScreenViewManager.setEnabled(ScreenViewManager.kt:24)\n'
    + 'private.person@example.invalid cookie=DO_NOT_PRINT_SECRET');
  assert.deepEqual(report.exceptions, ['java.lang.ClassCastException']);
  assert.ok(report.indicators.includes('STRING_TO_BOOLEAN_CAST'));
  assert.equal(report.stack_frames[0], 'com.swmansion.rnscreens.ScreenViewManager.setEnabled(ScreenViewManager.kt:24)');
  assert.doesNotMatch(JSON.stringify(report), /private.person|DO_NOT_PRINT|cookie=/);
});
test('other application Java crash is excluded', () => {
  const buffer = 'FATAL EXCEPTION: main\nProcess: another.private.application, PID: 2\njava.lang.SecurityException\n'
    + 'FATAL EXCEPTION: main\nProcess: com.oroconnect.mobile, PID: 3\ncom.facebook.react.common.JavascriptException: ReferenceError: Property \'codeName\' doesn\'t exist\n';
  const result = packageCrashes(buffer);
  assert.equal(result.length, 1);
  assert.deepEqual(result[0].reference_properties, ['codeName']);
  assert.doesNotMatch(JSON.stringify(result), /SecurityException|another.private.application/);
});
test('native process tombstone is included without device paths', () => {
  const buffer = '*** *** ***\nCmdline: com.oroconnect.mobile\nsignal 6 (SIGABRT)\n'
    + '#00 pc 000001 /data/app/PRIVATE_ID/lib/arm64/libreactnative.so\n';
  const result = packageCrashes(buffer);
  assert.equal(result.length, 1);
  assert.deepEqual(result[0].native_backtrace_libraries, ['libreactnative.so']);
  assert.ok(result[0].indicators.includes('NATIVE_FATAL_SIGNAL'));
  assert.doesNotMatch(JSON.stringify(result), /PRIVATE_ID|\/data\/app/);
});
test('no matching records does not report a successful runtime test', () => {
  assert.deepEqual(packageCrashes('FATAL EXCEPTION: main\nProcess: unrelated.app, PID: 2\n'), []);
});
