const { test } = require('node:test'), assert = require('node:assert/strict'), loadTs = require('./helpers/loadTs.cjs');
const photoPolicy = { schema: 'oroconnect.manual-registration-photo.v1', required: true, manual_review_only: true, automated_processing: false,
  synthetic_only: true, notice_version: 'FICTIONAL-v1', notice_body: 'Fictional local manual review only.', notice_sha256: 'e'.repeat(64) };
const image = { uri: 'file:///private/owned.jpg', side: 'front', source: 'camera', bytes: 1000, width: 800, height: 800 };
class Multipart { constructor() { this.entries = []; } append(k,v) { this.entries.push([k,v]); } }
function setup({ uncertain = false, policy = photoPolicy, savedPhoto = null } = {}) {
  let fixture; const calls = [];
  const ok = data => ({ ok: true, text: async () => JSON.stringify({ success: true, data }) });
  const request = async (url, init) => {
    const route = url.split('/api/index.php/')[1]; calls.push({ route, init });
    if (route === 'csrf-token') return ok({ csrf_token: 'f'.repeat(64) });
    if (route === 'register/intake-policy') return ok({ synthetic_only: true, notices: fixture.SYNTHETIC_NOTICES,
      profiles: [{ id_type: 'national_id', profile_id: 'synthetic-national-front', required_sides: ['front'] }] });
    if (route === 'register/manual-photo-policy') return ok({ manual_photo: policy });
    if (route === 'register/intake') return ok({ intake_id: 'a'.repeat(32), revision: 1 });
    if (route === 'register/intake/evidence') return ok({ evidence_id: 'b'.repeat(32) });
    if (route === 'register/intake/extract') return ok({ autofill: fixture.SYNTHETIC_AUTOFILL });
    if (route.startsWith('register/intake/review?')) return ok({ manual_photo: savedPhoto });
    if (route === 'register/intake/manual-photo') {
      if (uncertain) throw Error('NETWORK_OUTCOME_UNCONFIRMED');
      return ok({ photo_id: 'c'.repeat(32), intake_id: 'a'.repeat(32), revision: 1, manual_review_only: true, automated_processing: false });
    }
    throw Error('UNEXPECTED_ROUTE');
  };
  const load = loadTs({}, { __DEV__: true, FormData: Multipart, URL });
  fixture = load('src/features/registrationIntake/review/syntheticReviewFixture.ts');
  const Client = load('src/features/module01aIntegration/client.ts').IntegrationClient;
  const client = new Client(true, request);
  return { client, calls, async id() { await client.policy(); await client.start('national_id', true); await client.uploadCaptured(image, true, () => true); } };
}
test('manual photo client sends owned camera bytes as multipart with current policy and CSRF; no biometric route', async () => {
  const h = setup(); await h.id(); const p = await h.client.manualPhotoPolicy(); await h.client.uploadManualPhoto(image, () => true, p);
  const sent = h.calls.find(v => v.route === 'register/intake/manual-photo'); assert.ok(sent);
  assert.equal(sent.init.credentials, 'include'); assert.equal(sent.init.redirect, 'error'); assert.equal(sent.init.headers['X-CSRF-Token'], 'f'.repeat(64));
  assert.equal(sent.init.headers['Content-Type'], undefined); const fields = Object.fromEntries(sent.init.body.entries);
  assert.equal(fields.image.uri, image.uri); assert.equal(fields.capture_source, 'camera'); assert.equal(fields.notice_sha256, photoPolicy.notice_sha256); assert.equal(fields.intake_id, 'a'.repeat(32));
  assert.equal(h.calls.some(v => /face\/|kyc\/|biometric|liveness/.test(v.route)), false);
});
test('uncertain manual photo send cannot dispatch a duplicate POST', async () => {
  const h = setup({ uncertain: true }); await h.id(); const p = await h.client.manualPhotoPolicy();
  await assert.rejects(h.client.uploadManualPhoto(image, () => true, p), /NETWORK_OUTCOME_UNCONFIRMED/);
  await assert.rejects(h.client.uploadManualPhoto(image, () => true, p), /RECONCILIATION_REQUIRED/);
  assert.equal(h.calls.filter(v => v.route === 'register/intake/manual-photo').length, 1);
});
test('read-only stored photo reconciliation blocks duplicate upload without retrieving image bytes', async () => {
  const h = setup({ savedPhoto: { photo_id: 'c'.repeat(32), manual_review_only: true, retention_state: 'retained' } });
  await h.id(); assert.equal(await h.client.manualPhotoStatus(), true);
  await assert.rejects(h.client.uploadManualPhoto(image, () => true, photoPolicy), /RECONCILIATION_REQUIRED/);
  assert.equal(h.calls.filter(v => v.route === 'register/intake/manual-photo').length, 0);
  assert.equal(h.calls.filter(v => v.route.includes('review?')).length, 1);
});
test('missing stored photo allows first capture; purged or malformed receipt cannot authorize continuation', async () => {
  const h = setup(); await h.id(); assert.equal(await h.client.manualPhotoStatus(), false);
  await h.client.uploadManualPhoto(image, () => true, photoPolicy);
  for (const photo of [{ photo_id: 'c'.repeat(32), manual_review_only: true, retention_state: 'purged' }, { photo_id: 'invalid', manual_review_only: true, retention_state: 'retained' }]) {
    const bad = setup({ savedPhoto: photo }); await bad.id(); await assert.rejects(bad.client.manualPhotoStatus(), /RECEIPT_UNCONFIRMED/);
  }
});
test('unowned or gallery photo cannot reach the manual camera-photo transport', async () => {
  const h = setup(); await h.id(); const p = await h.client.manualPhotoPolicy();
  await assert.rejects(h.client.uploadManualPhoto(image, () => false, p));
  await assert.rejects(h.client.uploadManualPhoto({ ...image, source: 'gallery' }, () => true, p));
  assert.equal(h.calls.filter(v => v.route === 'register/intake/manual-photo').length, 0);
});
test('manual photo client rejects automated processing and environment mismatches in capabilities', async () => {
  for (const patch of [{ automated_processing: true }, { manual_review_only: false }, { synthetic_only: false }, { notice_sha256: 'wrong' }]) {
    const h = setup({ policy: { ...photoPolicy, ...patch } }); await assert.rejects(h.client.manualPhotoPolicy(), /MANUAL_PHOTO_POLICY_INVALID/);
  }
  const h = setup({ policy: null }); assert.equal(await h.client.manualPhotoPolicy(), null);
});
test('updated client explicitly admits an ordinary photo requirement while frozen v16 parser refuses it', () => {
  const fs = require('node:fs'), path = require('node:path'), vm = require('node:vm'), ts = require('typescript');
  const baseline = { schema: 'oroconnect.basic-registration.v1', mode: 'ocr-assisted-manual', version: 'FICTIONAL', synthetic_only: true,
    selfie_required: true, manual_photo_only: true, minimum_registration_client: 17, facial_comparison_required: false, automatic_identity_approval: false,
    accepted_id_types: ['national_id'], capabilities: { registration: true, email_otp: true, masterlist_matching: true, identity_document_capture: true, tesseract_ocr: true, manual_review: true, enhanced_facial_comparison: false } };
  const parse = loadTs()('src/features/module01aIntegration/basicCapabilities.ts').parseBasicRegistrationCapabilities;
  assert.ok(parse(baseline, true)); assert.equal(parse({ ...baseline, manual_photo_only: false }, true), null);
  const old = path.resolve(__dirname, '../../releases/android-final-v16-20261211-r2/source/src/features/module01aIntegration/basicCapabilities.ts');
  const module = { exports: {} }; vm.runInNewContext(ts.transpileModule(fs.readFileSync(old,'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS } }).outputText, { module, exports: module.exports });
  assert.equal(module.exports.parseBasicRegistrationCapabilities(baseline, true), null);
});
