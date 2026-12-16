const { test } = require('node:test');
const assert = require('node:assert/strict');
const loadTs = require('./helpers/loadTs.cjs');

function service(status, body, overrides = {}) {
  const calls = [];
  const load = loadTs({
    '@/src/config/api': { getApiBaseUrl: () => 'https://api.synthetic.invalid/index.php', isValidApiBaseUrl: () => true, buildApiUrl: route => 'https://api.synthetic.invalid/index.php' + route },
    '@/src/services/identityImages': { prepareIdentityUpload: async () => ({ uri: 'file://synthetic.jpg', name: 'selfie.jpg', type: 'image/jpeg', bytes: 1000 }) },
    './api': { get: async () => ({ data: { success: true, data: { csrf_token: 'a'.repeat(64) } } }) },
  }, { FormData: class { append() {} }, Error, fetch: async (url, options) => { calls.push({ url, options }); return { status, json: async () => body }; }, ...overrides });
  return { upload: load('src/services/faceVerify.ts').uploadFaceVerification, calls };
}
test('face upload requires a successful HTTP status and a boolean server confirmation', async () => {
  for (const [status, success] of [[500, true], [422, true], [200, false], [200, 'false']]) {
    const s = service(status, { success, message: 'Synthetic response' });
    assert.equal((await s.upload('file://synthetic.jpg', { livenessPassed: false })).ok, false);
  }
  const s = service(200, { success: true, data: { verification_status: 'pending' } });
  const result = await s.upload('file://synthetic.jpg', { livenessPassed: false });
  assert.equal(result.ok, true); assert.equal(result.data.verification_status, 'pending');
  assert.equal(s.calls[0].options.credentials, 'include');
  assert.equal(s.calls[0].options.headers['X-CSRF-Token'], 'a'.repeat(64));
});
test('face 413 and server failures produce safe upload messages', async () => {
  for (const status of [413, 500, 503]) {
    const s = service(status, { success: false, message: 'SQL private credential path /srv/private' });
    const result = await s.upload('file://synthetic.jpg', { livenessPassed: false });
    assert.equal(result.ok, false); assert.doesNotMatch(result.message, /SQL|private|credential/);
  }
});
test('face fetch timeout aborts and cannot confirm verification', async () => {
  const s = service(200, {}, {
    setTimeout: callback => { callback(); return 1; }, clearTimeout() {},
    fetch: async (url, options) => {
      assert.equal(options.signal.aborted, true);
      const error = new Error('Synthetic abort'); error.name = 'AbortError'; throw error;
    },
  });
  const result = await s.upload('file://synthetic.jpg', { livenessPassed: false });
  assert.equal(result.ok, false); assert.match(result.message, /timed out/);
});
