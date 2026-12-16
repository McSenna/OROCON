/* global __dirname */
const { test } = require('node:test')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const createLoader = require('./helpers/loadTs.cjs')

function api(dev, env = {}, extra = {}) {
  return createLoader({ 'expo-constants': { expoConfig: { extra: { apiBase: extra.apiBase } } } }, {
    __DEV__: dev,
    process: { env },
    URL,
  })('src/config/api.ts')
}

test('legacy HTTPS validator remains available but unified candidate has no release endpoint', () => {
  const policy = api(false)
  assert.equal(policy.isValidApiBaseUrl('https://api.example.test/index.php'), true)
  assert.equal(policy.isValidApiBaseUrl('http://192.168.1.20/index.php'), false)
  assert.equal(policy.getApiBaseUrl(), 'https://unconfigured.invalid/index.php')
})

test('unified candidate refuses inherited local Apache configuration', () => {
  const policy = api(true, {}, { apiBase: 'http://localhost/oroconnect/backend/func_test.php' })
  assert.equal(policy.isValidApiBaseUrl('http://localhost/oroconnect/backend/func_test.php'), true)
  assert.equal(policy.getApiBaseUrl(), 'https://unconfigured.invalid/index.php')
})

test('unified candidate ignores legacy environment endpoint overrides', () => {
  const policy = api(false, { EXPO_PUBLIC_API_BASE: 'http://10.0.0.5/index.php' })
  assert.equal(policy.getApiBaseUrl(), 'https://unconfigured.invalid/index.php')
})

test('app permissions describe photo review and request no microphone access', () => {
  const config = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../app.json'), 'utf8')).expo
  assert.match(config.ios.infoPlist.NSCameraUsageDescription, /administrator review/i)
  assert.doesNotMatch(config.ios.infoPlist.NSCameraUsageDescription, /AI-assisted identity verification/i)
  assert.deepEqual(config.android.permissions, ['android.permission.CAMERA'])
  assert.equal(config.plugins.find((plugin) => Array.isArray(plugin) && plugin[0] === 'expo-camera')[1].recordAudioAndroid, false)
})

