const test = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const root = path.resolve(__dirname, '../..');
const configure = require(path.join(root, 'reports/module01b-apk-completion/configuration/app.config.js'));
function scope(values, action) {
  const keys = ['OROCONNECT_KYC_DEVELOPMENT_BUILD', 'OROCONNECT_RELEASE_BUILD', 'OROCONNECT_STAGING_BUILD', 'OROCONNECT_CLOUD_STAGING_BUILD', 'EAS_BUILD_PROFILE'];
  const old = Object.fromEntries(keys.map(k => [k, process.env[k]]));
  try { for (const k of keys) delete process.env[k]; Object.assign(process.env, values); return action(); }
  finally { for (const k of keys) { if (old[k] === undefined) delete process.env[k]; else process.env[k] = old[k]; } }
}
const base = { scheme: 'oroconnect', android: { package: 'com.oroconnect.mobile' }, extra: { apiBase: 'http://10.31.121.32/oroconnect/backend/index.php' } };
test('handoff replaces stale LAN bootstrap only for private development', () => scope({ OROCONNECT_KYC_DEVELOPMENT_BUILD: '1', EAS_BUILD_PROFILE: 'kyc-development' }, () => {
  const c = configure({ config: base });
  assert.equal(c.extra.apiBase, 'http://127.0.0.1:33961/oroconnect/backend/index.php');
  assert.equal(c.extra.genuineBiometricCallsAuthorized, false);
  assert.equal(c.android.package, 'com.oroconnect.mobile.kycdev');
  assert.equal(c.scheme, 'oroconnect-kycdev');
  assert.equal(base.extra.apiBase, 'http://10.31.121.32/oroconnect/backend/index.php');
}));
test('ordinary base config is not rewritten', () => scope({}, () => assert.equal(configure({ config: base }), base)));
test('release and staging conflicts remain rejected', () => {
  for (const flag of ['OROCONNECT_RELEASE_BUILD','OROCONNECT_STAGING_BUILD','OROCONNECT_CLOUD_STAGING_BUILD']) {
    scope({ OROCONNECT_KYC_DEVELOPMENT_BUILD: '1', [flag]: '1' }, () => assert.throws(() => configure({ config: base }), /cannot share/));
  }
});
test('new resource profile preserves desugaring and the native SDK versions', () => {
  const gradle = fs.readFileSync(path.join(root, '.build/kyc-recovery-host/android/app/build.gradle'), 'utf8');
  assert.match(gradle, /coreLibraryDesugaringEnabled true/);
  assert.match(gradle, /desugar_jdk_libs:2\.1\.5/);
  const native = fs.readFileSync(path.join(root, '.build/kyc-recovery-host/modules/oroconnect-kyc/android/build.gradle'), 'utf8');
  assert.match(native, /liveness:1\.13\.0/);
});
