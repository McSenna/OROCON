/* global __dirname */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const ts = require('typescript');
const output = { exports: {} };
vm.runInNewContext(ts.transpileModule(fs.readFileSync(path.join(__dirname, '../src/config/apiResolution.ts'), 'utf8'), {
  compilerOptions: { module: ts.ModuleKind.CommonJS },
}).outputText, { exports: output.exports, module: output, URL });
const { resolveApiBaseUrl, STAGING_API_BASE } = output.exports;

test('staging profile pins the exact HTTPS endpoint and rejects overrides', () => {
  assert.equal(resolveApiBaseUrl({ stagingProfile: 'staging-v1', extraApiBase: STAGING_API_BASE, development: true }), STAGING_API_BASE);
  for (const value of ['', 'http://oroconnect-staging.test:8443/index.php', 'https://evil.test/index.php', 'https://user:pass@oroconnect-staging.test:8443/index.php']) {
    assert.throws(() => resolveApiBaseUrl({ stagingProfile: 'staging-v1', extraApiBase: value, development: true }));
  }
  assert.throws(() => resolveApiBaseUrl({ stagingProfile: 'staging-v1', extraApiBase: STAGING_API_BASE, envApiBaseUrl: 'https://evil.test', development: true }));
});

test('ordinary app API precedence and development HTTP compatibility remain intact', () => {
  assert.equal(resolveApiBaseUrl({ envApiBase: 'http://localhost/test/index.php', extraApiBase: STAGING_API_BASE, development: true }), 'http://localhost/test/index.php');
  assert.equal(resolveApiBaseUrl({ extraApiBase: 'https://api.example.test/index.php', development: false }), 'https://api.example.test/index.php');
});

test('staging Expo config refuses an unexpected API origin and uses a separate app identity', () => {
  const appConfig = require('../app.config.js');
  const originalFlag = process.env.OROCONNECT_STAGING_BUILD;
  const originalUrl = process.env.EXPO_PUBLIC_API_BASE_URL;
  try {
    process.env.OROCONNECT_STAGING_BUILD = '1';
    delete process.env.EXPO_PUBLIC_API_BASE_URL;
    assert.throws(() => appConfig({ config: { extra: {}, android: {} } }));
    process.env.EXPO_PUBLIC_API_BASE_URL = STAGING_API_BASE;
    const staging = appConfig({ config: { extra: {}, android: { package: 'com.oroconnect.mobile' } } });
    assert.equal(staging.extra.apiBase, STAGING_API_BASE);
    assert.equal(staging.extra.stagingProfile, 'staging-v1');
    assert.equal(staging.android.package, 'com.oroconnect.mobile.staging');
    assert.ok(staging.plugins.includes('./plugins/withStagingNetworkSecurity'));
    process.env.EXPO_PUBLIC_API_BASE_URL = 'https://evil.test/index.php';
    assert.throws(() => appConfig({ config: { extra: {}, android: {} } }));
  } finally {
    if (originalFlag === undefined) delete process.env.OROCONNECT_STAGING_BUILD; else process.env.OROCONNECT_STAGING_BUILD = originalFlag;
    if (originalUrl === undefined) delete process.env.EXPO_PUBLIC_API_BASE_URL; else process.env.EXPO_PUBLIC_API_BASE_URL = originalUrl;
  }
});

test('development-only network security trusts user CA only for the staging hostname and denies cleartext', () => {
  const xml = fs.readFileSync(path.join(__dirname, '../staging-network-security-config.xml'), 'utf8');
  assert.match(xml, /<base-config cleartextTrafficPermitted="false">/);
  assert.match(xml, /<domain includeSubdomains="false">oroconnect-staging\.test<\/domain>/);
  assert.match(xml, /<certificates src="user"\s*\/>/);
  assert.equal((xml.match(/<certificates src="user"/g) || []).length, 1);
});
