const { test } = require('node:test');
const assert = require('node:assert/strict');
const createLoader = require('./helpers/loadTs.cjs');
const { Buffer } = require('node:buffer');
const jpeg = size => Buffer.concat([Buffer.from([255, 216, 255]), Buffer.alloc(size - 5), Buffer.from([255, 217])]).toString('base64');
const load = () => createLoader({}, { Error })('src/utils/identityImage.ts');
const encoded = bytes => ({ uri: 'file://prepared.jpg', width: 1600, height: 1000, base64: jpeg(bytes) });

test('oversized camera input uses at most two attempts from the original and checks encoded bytes', async () => {
  const policy = load(); const calls = [];
  const image = await policy.prepareIdentityImage('file://original-12mb.jpg', async (...args) => { calls.push(args); return encoded(calls.length === 1 ? 5_500_000 : 2_000_000); });
  assert.equal(image.bytes, 2_000_000); assert.equal(image.type, 'image/jpeg');
  assert.deepEqual(JSON.parse(JSON.stringify(calls)), [['file://original-12mb.jpg', 2400, 0.88], ['file://original-12mb.jpg', 2000, 0.8]]);
});
test('valid under-limit JPEG uses one pass and counts padding exactly', async () => {
  const policy = load(); let calls = 0;
  const image = await policy.prepareIdentityImage('content://synthetic/1', async () => { calls++; return encoded(1025); });
  assert.equal(image.bytes, 1025); assert.equal(calls, 1);
  assert.equal(policy.jpegByteLength(jpeg(1024)), 1024);
  assert.equal(policy.jpegByteLength(jpeg(1026)), 1026);
});
test('four-megabyte registration boundary is enforced even below the OCR five-megabyte limit', async () => {
  const policy = load(); let calls = 0;
  await assert.rejects(policy.prepareIdentityImage('file://large.jpg', async () => { calls++; return encoded(4_000_001); }), /still too large/);
  assert.equal(calls, 2);
  assert.equal((await policy.prepareIdentityImage('file://boundary.jpg', async () => encoded(4_000_000))).bytes, 4_000_000);
});
test('missing, remote, malformed and unsupported images cannot produce upload metadata', async () => {
  const policy = load();
  for (const uri of ['', 'https://example.test/id.jpg', 'data:image/jpeg;base64,abc']) await assert.rejects(policy.prepareIdentityImage(uri, async () => encoded(50)), /Select/);
  for (const result of [{ ...encoded(50), base64: 'aW52YWxpZA==' }, { ...encoded(50), width: 0 }, { ...encoded(50), uri: '' }, { ...encoded(50), base64: 'invalid' }]) {
    await assert.rejects(policy.prepareIdentityImage('file://bad', async () => result));
  }
  await assert.rejects(policy.prepareIdentityImage('file://unsupported.heic', async () => { throw new Error('Native decoder private path'); }), /Choose a JPEG or PNG/);
});
test('resize preserves aspect ratio without upscaling or guessing sensor rotation', () => {
  const policy = load();
  assert.equal(JSON.stringify(policy.resizeIdentityImage({ width: 6000, height: 4000 }, 2400)), '[{"resize":{"width":2400}}]');
  assert.equal(JSON.stringify(policy.resizeIdentityImage({ width: 3000, height: 6000 }, 2400)), '[{"resize":{"height":2400}}]');
  assert.equal(policy.resizeIdentityImage({ width: 1600, height: 1000 }, 2400).length, 0);
});
test('combined multipart budget includes both encoded photos and UTF-8 fields', () => {
  const policy = load(); const image = { uri: 'file://synthetic.jpg', name: 'id.jpg', type: 'image/jpeg', bytes: 4_000_000 };
  const total = policy.identityMultipartBytes([image, image], { name: 'Synthetic É', ocr_data: '{}' });
  assert.ok(total > 8_000_000 && total < 8 * 1024 * 1024);
  assert.throws(() => policy.identityMultipartBytes([image], { ocr_data: 'x'.repeat(128 * 1024 + 1) }), /too large/);
  assert.throws(() => policy.identityMultipartBytes([{ ...image, bytes: 5_000_001 }], {}), /too large/);
});
test('safe messages distinguish 413, 422, 500, timeout and network errors without leaking diagnostics', () => {
  const policy = load();
  assert.match(policy.identityUploadError({ response: { status: 413 } }), /too large/);
  assert.equal(policy.identityUploadError({ response: { status: 422, data: { message: 'Retake the photo.' } } }), 'Retake the photo.');
  const privateFailure = { response: { status: 500, data: { message: 'SQL secret-password C:/private/ids' } } };
  assert.doesNotMatch(policy.identityUploadError(privateFailure), /secret|private|SQL/);
  assert.match(policy.identityUploadError(privateFailure, true), /Check whether you can sign in/);
  assert.match(policy.identityUploadError({ code: 'ECONNABORTED' }), /timed out/);
  assert.match(policy.identityUploadError({ code: 'ETIMEDOUT' }, true), /signing in/);
  assert.match(policy.identityUploadError({ isAxiosError: true }), /internet connection/);
  assert.match(policy.identityUploadError({ response: { status: 403, data: { data: { code: 'CSRF_INVALID' } } } }), /secure session/);
});
test('multipart service preserves fields, uses a bounded timeout and sends no automatic retry', async () => {
  const calls = []; const parts = [];
  const loader = createLoader({ './api': { post: async (...args) => { calls.push(args); return { data: { success: true } }; } } },
    { FormData: class { append(...args) { parts.push(args); } }, Error });
  const service = loader('src/services/identityUpload.ts'); let progress = null;
  await service.postIdentityMultipart('/register', { registration_attempt_id: 'synthetic', email: 'synthetic@example.test' },
    { government_id: { uri: 'file://prepared.jpg', name: 'id.jpg', type: 'image/jpeg', bytes: 1500 } }, value => { progress = value; });
  assert.equal(calls.length, 1); assert.equal(calls[0][2].timeout, 90_000);
  assert.equal(calls[0][2].headers['Content-Type'], 'multipart/form-data');
  assert.ok(parts.some(([key]) => key === 'registration_attempt_id'));
  calls[0][2].onUploadProgress({ loaded: 4, total: 10 }); assert.equal(progress, 40);
  calls[0][2].onUploadProgress({ loaded: 20, total: 10 }); assert.equal(progress, 100);
});
test('timeout rejects once and does not clear caller registration fields or replay the upload', async () => {
  let calls = 0; const fields = { email: 'synthetic@example.test', first_name: 'Synthetic' };
  const loader = createLoader({ './api': { post: async () => { calls++; throw { code: 'ECONNABORTED' }; } } }, { FormData: class { append() {} }, Error });
  await assert.rejects(loader('src/services/identityUpload.ts').postIdentityMultipart('/register', fields, {}));
  assert.equal(calls, 1); assert.equal(fields.first_name, 'Synthetic');
});
