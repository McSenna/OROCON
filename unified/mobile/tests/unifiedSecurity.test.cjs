/* global __dirname */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const load = require('./helpers/loadTs.cjs')();
const { ScreenProtectionLease } = load('src/features/security/screenProtection.ts');
const { unifiedApiBase, UNIFIED_LAB_API } = load('src/config/unifiedApi.ts');
const token = '12345678-1234-1234-1234-123456789012';
test('sensitive-screen own lease released exactly once', async () => {
  const releases = []; const lease = new ScreenProtectionLease({ protectScreen: async () => token, releaseScreen: async v => releases.push(v) });
  assert.equal(await lease.acquire(), true); await lease.release(); await lease.release(); assert.deepEqual(releases, [token]);
});
test('unmount during native acquisition cannot leak a protection lease', async () => {
  let finish; const releases = []; const lease = new ScreenProtectionLease({ protectScreen: () => new Promise(r => { finish = r; }), releaseScreen: async v => releases.push(v) });
  const acquiring = lease.acquire(); await lease.release(); finish(token); assert.equal(await acquiring, false); assert.deepEqual(releases, [token]);
});
test('native error and missing/invalid token never produce readiness', async () => {
  await assert.rejects(new ScreenProtectionLease({ protectScreen: async () => { throw Error('native unavailable'); } }).acquire());
  await assert.rejects(new ScreenProtectionLease({ protectScreen: async () => '' }).acquire());
});
test('a screen lease cannot be acquired twice or after retirement', async () => {
  const lease = new ScreenProtectionLease({ protectScreen: async () => token, releaseScreen: async () => {} });
  await lease.acquire(); await assert.rejects(lease.acquire()); await lease.release(); await assert.rejects(lease.acquire());
});
test('unified API needs both explicit flag and exact synthetic endpoint', () => {
  assert.equal(unifiedApiBase('1', UNIFIED_LAB_API), UNIFIED_LAB_API);
  for (const enabled of [undefined, '', 'true', true]) assert.equal(unifiedApiBase(enabled, UNIFIED_LAB_API), null);
  for (const base of ['https://oroconnect.tech/api/index.php', 'http://localhost:33939/api/index.php', `${UNIFIED_LAB_API}?redirect=x`, 'http://127.0.0.1:3306/index.php']) assert.equal(unifiedApiBase('1', base), null);
});
test('unified navigation provides one registration-to-KYC-to-fresh-login path', () => {
  const source = fs.readFileSync(path.join(__dirname, '../src/navigation/AppNavigator.tsx'), 'utf8');
  assert.match(source, /CapturedRegistrationScreen enabled embedded/); assert.match(source, /navigation\.navigate\('PendingKyc'\)/); assert.match(source, /navigation\.replace\('Login'\)/);
  assert.match(source, /name="PaymentRecords"/); assert.match(source, /name="ServiceAssistant"/);
});
