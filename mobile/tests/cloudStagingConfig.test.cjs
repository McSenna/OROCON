/* global __dirname, Buffer */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const crypto = require('node:crypto');
const ts = require('typescript');
const cloud = require('../cloud-staging.cjs');
const config = JSON.parse(fs.readFileSync(path.join(__dirname, '../app.json'), 'utf8')).expo;
const eas = JSON.parse(fs.readFileSync(path.join(__dirname, '../eas.json'), 'utf8'));
const env = { EXPO_PUBLIC_API_BASE: cloud.API, EXPO_PUBLIC_API_BASE_URL: cloud.API };
const output = { exports: {} };
vm.runInNewContext(ts.transpileModule(fs.readFileSync(path.join(__dirname, '../src/config/apiResolution.ts'), 'utf8'), {
  compilerOptions: { module: ts.ModuleKind.CommonJS },
}).outputText, { exports: output.exports, module: output, URL });
const resolve = output.exports.resolveApiBaseUrl;

test('cloud plan pins standalone identity, endpoint and system CA trust without modifying production config', () => {
  const plan = cloud.plannedConfig(structuredClone(config), env);
  assert.equal(plan.android.package, 'com.oroconnect.mobile.staging');
  assert.equal(plan.scheme, 'oroconnect-cloud-staging');
  assert.equal(plan.extra.apiBase, cloud.API);
  assert.equal(plan.extra.stagingProfile, cloud.PROFILE);
  assert.equal(plan.updates.enabled, false);
  assert.equal(plan.plugins.includes('./plugins/withStagingNetworkSecurity'), false);
  assert.equal(config.android.package, 'com.oroconnect.mobile');
  assert.equal(eas.build['cloud-staging'].developmentClient, false);
  assert.equal(eas.build['cloud-staging'].android.buildType, 'apk');
  assert.equal(eas.build['cloud-staging'].extends, undefined);
});

test('independent build evidence is cryptographic, source/run bound and expires; ephemeral keys stay in test memory', () => {
  const {publicKey,privateKey}=crypto.generateKeyPairSync('ed25519');
  const pem=publicKey.export({type:'spki',format:'pem'});
  const digest='a'.repeat(64), now=1000000;
  const value={api:cloud.API,package:cloud.PACKAGE,database:'oro_staging',source_sha256:digest,
    run_id:'b'.repeat(32),server_manifest_sha256:'c'.repeat(64),issued_at:now-1,expires_at:now+600000,
    checks:Object.fromEntries(cloud.CHECKS.map(key=>[key,true]))};
  const sign=value=>{const payload=JSON.stringify(value);return {payload,signature:crypto.sign(null,Buffer.from(payload),privateKey).toString('base64')};};
  assert.deepEqual(cloud.verifyEvidence(sign(value),pem,digest,now),value);
  for (const change of [{api:'https://oroconnect.tech/api/index.php'},{database:'oro_live_v2'},{package:'com.oroconnect.mobile'},
    {source_sha256:'f'.repeat(64)},{run_id:''},{issued_at:now+1},{expires_at:now},{expires_at:now+3600001},
    ...cloud.CHECKS.map(key=>({checks:{...value.checks,[key]:false}}))]) {
    assert.throws(()=>cloud.verifyEvidence(sign({...value,...change}),pem,digest,now));
  }
  const altered=sign(value);altered.payload=altered.payload.replace('oro_staging','oro_live_v2');
  assert.throws(()=>cloud.verifyEvidence(altered,pem,digest,now));
  assert.throws(()=>cloud.verifyEvidence(sign(value),crypto.generateKeyPairSync('ed25519').publicKey.export({type:'spki',format:'pem'}),digest,now));
  assert.match(cloud.sourceDigest(),/^[a-f0-9]{64}$/);
});

test('planned config rejects absent, production, HTTP, reserved, mixed or conflicting values', () => {
  for (const value of [undefined, '', 'https://oroconnect.tech/api/index.php', 'http://staging.oroconnect.tech/api/index.php', 'https://a.test/index.php']) {
    assert.throws(() => cloud.plannedConfig(config, { ...env, EXPO_PUBLIC_API_BASE_URL: value }));
    assert.throws(() => cloud.plannedConfig(config, { ...env, EXPO_PUBLIC_API_BASE: value }));
  }
  for (const flag of ['OROCONNECT_RELEASE_BUILD', 'OROCONNECT_STAGING_BUILD']) {
    assert.throws(() => cloud.plannedConfig(config, { ...env, [flag]: '1' }));
  }
});

test('API resolver pins both environment aliases and never falls back to production or LAN', () => {
  const options = { stagingProfile: cloud.PROFILE, extraApiBase: cloud.API, development: true };
  assert.equal(resolve(options), cloud.API);
  assert.equal(resolve({ ...options, envApiBase: cloud.API, envApiBaseUrl: cloud.API }), cloud.API);
  for (const value of ['https://oroconnect.tech/api/index.php', 'http://localhost/index.php', 'https://a.test/index.php', ' ']) {
    assert.throws(() => resolve({ ...options, envApiBase: value }));
    assert.throws(() => resolve({ ...options, envApiBase: cloud.API, envApiBaseUrl: value }));
  }
  assert.throws(() => resolve({ ...options, extraApiBase: undefined }));
});

test('environment flags and forged evidence cannot unlock the cloud build gate', () => {
  assert.throws(() => cloud.requireVerifiedRuntime(), /blocked/);
  const appConfig = require('../app.config.js');
  const keys = [...Object.keys(env), 'EAS_BUILD_PROFILE', 'OROCONNECT_CLOUD_STAGING_BUILD', 'OROCONNECT_STAGING_VERIFIED'];
  const saved = Object.fromEntries(keys.map((key) => [key, process.env[key]]));
  try {
    Object.assign(process.env, env, { EAS_BUILD_PROFILE: 'cloud-staging', OROCONNECT_CLOUD_STAGING_BUILD: '1', OROCONNECT_STAGING_VERIFIED: '1' });
    assert.throws(() => appConfig({ config }), /blocked/);
  } finally {
    for (const key of keys) {
      if (saved[key] === undefined) delete process.env[key]; else process.env[key] = saved[key];
    }
  }
});
