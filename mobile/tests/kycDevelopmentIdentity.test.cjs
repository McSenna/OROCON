const test = require('node:test');
const assert = require('node:assert/strict');
const configure = require('../app.config.js');
function withEnvironment(values, action) {
  const keys = ['OROCONNECT_KYC_DEVELOPMENT_BUILD', 'EAS_BUILD_PROFILE', 'OROCONNECT_RELEASE_BUILD', 'OROCONNECT_STAGING_BUILD', 'OROCONNECT_CLOUD_STAGING_BUILD'];
  const old = Object.fromEntries(keys.map(k => [k, process.env[k]]));
  try { for (const k of keys) { delete process.env[k]; } Object.assign(process.env, values); return action(); }
  finally { for (const k of keys) { if (old[k] === undefined) delete process.env[k]; else process.env[k] = old[k]; } }
}
const base = { name: 'Synthetic base', scheme: 'oroconnect', android: { package: 'com.oroconnect.mobile' }, extra: {} };
test('KYC development identity cannot register the production URI scheme', () => withEnvironment({ OROCONNECT_KYC_DEVELOPMENT_BUILD: '1', EAS_BUILD_PROFILE: 'kyc-development' }, () => {
  const c = configure({ config: base });
  assert.equal(c.scheme, 'oroconnect-kycdev');
  assert.equal(c.android.package, 'com.oroconnect.mobile.kycdev');
  assert.equal(c.extra.genuineBiometricCallsAuthorized, false);
  assert.equal(base.scheme, 'oroconnect');
}));
test('development and production profile collision remains rejected', () => withEnvironment({ OROCONNECT_KYC_DEVELOPMENT_BUILD: '1', EAS_BUILD_PROFILE: 'production' }, () => {
  assert.throws(() => configure({ config: base }), /cannot share/);
}));
test('normal base configuration and original identity remain unchanged', () => withEnvironment({}, () => {
  assert.equal(configure({ config: base }), base);
  assert.equal(base.android.package, 'com.oroconnect.mobile');
}));
