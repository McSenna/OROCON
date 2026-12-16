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

test('release accepts HTTPS and refuses HTTP API endpoints', () => {
  const policy = api(false)
  assert.equal(policy.isValidApiBaseUrl('https://api.example.test/index.php'), true)
  assert.equal(policy.isValidApiBaseUrl('http://192.168.1.20/index.php'), false)
  assert.throws(() => policy.getApiBaseUrl(), /HTTPS/)
})

test('development keeps local Apache and LAN HTTP available', () => {
  const policy = api(true, {}, { apiBase: 'http://localhost/oroconnect/backend/func_test.php' })
  assert.equal(policy.isValidApiBaseUrl('http://localhost/oroconnect/backend/func_test.php'), true)
  assert.equal(policy.getApiBaseUrl(), 'http://localhost/oroconnect/backend/func_test.php')
})

test('release refuses an HTTP environment override instead of falling back to it', () => {
  const policy = api(false, { EXPO_PUBLIC_API_BASE: 'http://10.0.0.5/index.php' })
  assert.throws(() => policy.getApiBaseUrl(), /HTTPS/)
})

test('app permissions describe photo review and request no microphone access', () => {
  const config = JSON.parse(fs.readFileSync(path.resolve(__dirname, '../app.json'), 'utf8')).expo
  assert.match(config.ios.infoPlist.NSCameraUsageDescription, /administrator review/i)
  assert.doesNotMatch(config.ios.infoPlist.NSCameraUsageDescription, /AI-assisted identity verification/i)
  assert.deepEqual(config.android.permissions, ['android.permission.CAMERA'])
  assert.equal(config.plugins.find((plugin) => Array.isArray(plugin) && plugin[0] === 'expo-camera')[1].recordAudioAndroid, false)
})

