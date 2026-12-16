/* global __dirname */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const app = JSON.parse(fs.readFileSync(path.join(__dirname, '../app.json'), 'utf8')).expo;
const eas = JSON.parse(fs.readFileSync(path.join(__dirname, '../eas.json'), 'utf8'));
const source = fs.readFileSync(path.join(__dirname, '../app.config.js'), 'utf8');

// Only the config function runs, with a synthetic environment; Expo/EAS are never launched.
function resolve(env, config = app) {
  const module = { exports: {} };
  vm.runInNewContext(source, { module, process: { env }, URL });
  return module.exports({ config: structuredClone(config) });
}

test('production build fails at config evaluation without a public HTTPS API endpoint', () => {
  assert.throws(() => resolve({ EAS_BUILD_PROFILE: 'production' }), /release|production/i);
  assert.throws(() => resolve({ OROCONNECT_RELEASE_BUILD: '1' }), /release|production/i);
});

test('release config embeds the explicit public endpoint and keeps production identity separate from staging', () => {
  const result = resolve({
    OROCONNECT_RELEASE_BUILD: '1',
    EXPO_PUBLIC_API_BASE_URL: 'https://api.resident-portal.ph/oroconnect/backend/index.php',
  });
  assert.equal(result.extra.apiBase, 'https://api.resident-portal.ph/oroconnect/backend/index.php');
  assert.equal(result.extra.stagingProfile, undefined);
  assert.equal(result.android.package, 'com.oroconnect.mobile');
  assert.ok(!result.plugins.includes('./plugins/withStagingNetworkSecurity'));
});

test('release config rejects insecure, local, reserved, ambiguous and conflicting endpoints', () => {
  for (const endpoint of [
    'http://api.resident-portal.ph/oroconnect/backend/index.php',
    'https://localhost/index.php', 'https://127.0.0.1/index.php',
    'https://10.0.0.8/index.php', 'https://192.168.1.2/index.php',
    'https://172.16.0.8/index.php', 'https://[::1]/index.php',
    'https://api.example.com/index.php', 'https://api.invalid/index.php',
    'https://api.<OWNER_DOMAIN>/oroconnect/backend/index.php',
    'https://oroconnect-staging.test:8443/index.php',
    'https://user:password@api.resident-portal.ph/index.php',
    'https://api.resident-portal.ph/index.php?token=synthetic',
    'https://api.resident-portal.ph/index.php#synthetic',
    'https://api.resident-portal.ph',
  ]) {
    assert.throws(() => resolve({ OROCONNECT_RELEASE_BUILD: '1', EXPO_PUBLIC_API_BASE_URL: endpoint }), /release|production/i, endpoint);
  }
  assert.throws(() => resolve({
    OROCONNECT_RELEASE_BUILD: '1', OROCONNECT_STAGING_BUILD: '1',
    EXPO_PUBLIC_API_BASE_URL: 'https://oroconnect-staging.test:8443/index.php',
  }), /release|production/i);
  assert.throws(() => resolve({
    OROCONNECT_RELEASE_BUILD: '1',
    EXPO_PUBLIC_API_BASE_URL: 'https://api.resident-portal.ph/index.php',
    EXPO_PUBLIC_API_BASE: 'https://other.resident-portal.ph/index.php',
  }), /release|production/i);
});

test('ordinary development keeps existing LAN configuration', () => {
  assert.equal(resolve({}).extra.apiBase, 'http://10.31.121.32/oroconnect/backend/index.php');
});

test('release profiles select the guard and explicit AAB or standalone APK outputs', () => {
  assert.equal(eas.build.production.env?.OROCONNECT_RELEASE_BUILD, '1');
  assert.equal(eas.build.production.android.buildType, 'app-bundle');
  assert.equal(eas.build.production.developmentClient, false);
  assert.equal(eas.build.preview.extends, 'production');
  assert.equal(eas.build.preview.android.buildType, 'apk');
  assert.equal(eas.build.preview.distribution, 'internal');
});

test('photo-only app config removes inherited microphone permission from native manifest', () => {
  const { addBlockedPermissions } = require('@expo/config-plugins/build/android/Permissions');
  const manifest = { manifest: { 'uses-permission': [
    { $: { 'android:name': 'android.permission.CAMERA' } },
    { $: { 'android:name': 'android.permission.RECORD_AUDIO' } },
  ] } };
  addBlockedPermissions(manifest, app.android.blockedPermissions || []);
  const permissions = manifest.manifest['uses-permission'];
  const microphone = permissions.find((entry) => entry.$['android:name'] === 'android.permission.RECORD_AUDIO');
  assert.equal(microphone.$['tools:node'], 'remove');
  assert.equal(permissions.find((entry) => entry.$['android:name'] === 'android.permission.CAMERA').$['tools:node'], undefined);
  assert.equal(app.plugins.find((plugin) => Array.isArray(plugin) && plugin[0] === 'expo-image-picker')?.[1].microphonePermission, false);
});
