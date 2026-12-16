/* global __dirname */
const { test } = require('node:test'); const assert = require('node:assert/strict');
const fs = require('node:fs'); const path = require('node:path'); const loadTs = require('./helpers/loadTs.cjs');
const root = path.resolve(__dirname, '..');
function setup(request, enabled = true) {
  const load = loadTs({}, { __DEV__: enabled, fetch: request, FormData, Blob });
  return { ...load('src/features/module01aIntegration/client.ts'), m: load('src/features/registrationIntake/review/reviewModel.ts'), fixture: load('src/features/registrationIntake/review/syntheticReviewFixture.ts') };
}
const ok = data => new Response(JSON.stringify({ success: true, data }), { headers: { 'Content-Type': 'application/json' } });
function transport() {
  let fixture; const calls = []; let nonce = 0;
  const request = async (url, init = {}) => {
    assert.ok(url.startsWith('http://127.0.0.1:33939/api/index.php/')); assert.equal(init.credentials, 'include'); calls.push({ url, init });
    const route = url.split('/api/index.php/')[1];
    if (route === 'csrf-token') return ok({ csrf_token: 'f'.repeat(64) });
    if (route === 'register/intake-policy') return ok({ synthetic_only: true, notices: fixture.SYNTHETIC_NOTICES, profiles: [{ id_type: 'national_id', profile_id: 'synthetic-national-front', required_sides: ['front'] }, { id_type: 'drivers_license', profile_id: 'synthetic-driver-front', required_sides: ['front'] }] });
    if (route === 'register/intake') return ok({ intake_id: 'a'.repeat(32), revision: 1 });
    if (route.startsWith('register/intake/synthetic-fixture')) return new Response(new Blob(['SYNTHETIC'], { type: 'image/png' }));
    assert.equal(init.headers['X-CSRF-Token'], 'f'.repeat(64));
    if (route === 'register/intake/evidence') { assert.ok(init.body instanceof FormData); return ok({ evidence_id: 'b'.repeat(32) }); }
    if (route === 'register/intake/extract') return ok({ autofill: fixture.SYNTHETIC_AUTOFILL });
    if (route === 'register/intake/review') return ok({ review_id: (++nonce).toString(16).padStart(32,'0'), extraction_result_sha256: 'd'.repeat(64) });
    if (route === 'register/email-otp/request') return ok({ registration_challenge_id: '1', registration_attempt_id: 'e'.repeat(64), expires_in: 600 });
    if (route === 'register/email-otp/verify') return ok({ ok: true });
    if (route === 'register/intake/submit') return ok({ intake_id: 'a'.repeat(32), revision: 1, registration_status: 'pending', automatic_activation: false, submission_recorded: true, requires_fresh_login: true, workflow_state: 'admin_review', biometric_status: 'not_required' });
    throw Error('Unexpected path');
  };
  const parts = setup(request); fixture = parts.fixture; return { ...parts, calls, c: new parts.IntegrationClient(true, request) };
}
async function review(t) {
  await t.c.policy(); await t.c.start('national_id', true); let s = await t.c.uploadAndExtract();
  s = t.m.editField(s, 'email', 'fixture@fixture.invalid'); s = t.m.editField(s, 'phone_number', '09000000000');
  return { ...t.m.consent(s, 'registration_submission', true), informationConfirmed: true };
}
test('integration disabled without explicit development opt-in', () => {
  let calls = 0; const request = () => { calls++; throw Error('NETWORK_FORBIDDEN'); };
  assert.throws(() => new (setup(request, false).IntegrationClient)(true, request)); assert.throws(() => new (setup(request).IntegrationClient)(false, request)); assert.equal(calls, 0);
});
test('unsupported candidate and absent consent fail before draft request', async () => {
  const t = transport(); await t.c.policy(); await assert.rejects(t.c.start('postal_id', true)); await assert.rejects(t.c.start('national_id', false)); assert.equal(t.calls.length, 2);
});
test('same SDK54 client carries CSRF, real multipart shape and pending-only result', async () => {
  const t = transport(); const s = await review(t); await t.c.confirm(s, 'synthetic-password', 'synthetic-password'); await t.c.requestOtp(s); await t.c.verify(s, '123456');
  assert.equal((await t.c.submit(s, 'synthetic-password')).registration_status, 'pending'); await assert.rejects(t.c.submit(s, 'synthetic-password'));
  const final = JSON.parse(t.calls.find(v => v.url.endsWith('/submit')).init.body); assert.equal(final.extraction_result_sha256, 'd'.repeat(64)); assert.equal(final.verification_status, undefined);
});
test('repeat upload denied locally; cached OCR is a server operation, never a reupload', async () => { const t = transport(); await review(t); const before = t.calls.length; await assert.rejects(t.c.uploadAndExtract()); assert.equal(t.calls.length, before); });
const ack = (t, s) => ({ ...t.m.consent(s, 'registration_submission', true), informationConfirmed: true });
test('Step 2 Gmail OTP precedes final review; an email change invalidates the proof and blocks submission', async () => {
  const t = transport(); const s = await review(t); await t.c.requestOtp(s); await t.c.verify(s, '123456'); assert.equal(t.c.isEmailVerified(s.details.email), true);
  const changed = ack(t, t.m.editField(s, 'email', 'changed@fixture.invalid')); assert.equal(t.c.isEmailVerified(changed.details.email), false);
  await assert.rejects(t.c.verify(changed, '123456')); await t.c.confirm(changed, 'synthetic-password', 'synthetic-password');
  const before = t.calls.length; await assert.rejects(t.c.submit(changed, 'synthetic-password'), /Verify the current draft email/); assert.equal(t.calls.length, before);
  const bad = t.m.editField(s, 'email', 'not-an-email'); await assert.rejects(t.c.requestOtp(bad), /valid Gmail/); assert.equal(t.calls.length, before);
});
test('Step 2 OTP requires Step 1 extraction; personal edits keep proof but require reconfirmation', async () => {
  const t0 = transport(); await t0.c.policy(); await assert.rejects(t0.c.requestOtp({ ...t0.m.initialReview(), details: { ...t0.m.initialReview().details, email: 'x@fixture.invalid' } }), /Step 1/);
  const t = transport(); const s = await review(t); await t.c.requestOtp(s); await t.c.verify(s, '123456'); await t.c.confirm(s, 'synthetic-password', 'synthetic-password');
  const edited = ack(t, t.m.editField(s, 'house_no', '99')); assert.equal(t.c.isEmailVerified(edited.details.email), true);
  const before = t.calls.length; await assert.rejects(t.c.submit(edited, 'synthetic-password'), /Confirm the latest review/); assert.equal(t.calls.length, before);
  await t.c.confirm(edited, 'synthetic-password', 'synthetic-password'); assert.equal((await t.c.submit(edited, 'synthetic-password')).registration_status, 'pending');
});
test('submission cannot precede actual server OTP verification', async () => { const t = transport(); const s = await review(t); await t.c.confirm(s, 'synthetic-password', 'synthetic-password'); await t.c.requestOtp(s); await assert.rejects(t.c.submit(s, 'synthetic-password')); });
test('review updates bind previous immutable review receipt', async () => {
  const t = transport(); const s = await review(t); await t.c.confirm(s, 'synthetic-password', 'synthetic-password'); await t.c.confirm(s, 'synthetic-password', 'synthetic-password');
  const requests = t.calls.filter(v => v.url.endsWith('/review')).map(v => JSON.parse(v.init.body)); assert.equal(requests[0].previous_review_id, null); assert.equal(requests[1].previous_review_id, '1'.padStart(32,'0'));
});
test('overlapping step is rejected, not sent twice', async () => {
  let release; const { IntegrationClient } = setup(() => new Promise(r => { release = r; })); const c = new IntegrationClient(true, () => new Promise(r => { release = r; }));
  const pending = c.policy(); await assert.rejects(c.policy(), /already running/); c.reset(); release(ok({ csrf_token: 'a'.repeat(64) })); await assert.rejects(pending, /Interrupted/);
});
test('reset rejects late responses and clears proof after app interruption', async () => { const t = transport(); const s = await review(t); await t.c.confirm(s, 'synthetic-password', 'synthetic-password'); await t.c.requestOtp(s); await t.c.verify(s, '123456'); t.c.reset(); const before = t.calls.length; await assert.rejects(t.c.submit(s, 'synthetic-password')); assert.equal(t.calls.length, before); });
test('candidate boot has no legacy auth/provider import or production fallback', () => {
  const boot = fs.readFileSync(path.join(root, 'App.tsx'), 'utf8'); assert.ok(boot.includes('unifiedApiBase(process.env.EXPO_PUBLIC_UNIFIED_LAB')); assert.ok(!/AuthProvider|AppNavigator|getApiBaseUrl/.test(boot));
  const client = fs.readFileSync(path.join(root, 'src/features/module01aIntegration/client.ts'), 'utf8'); assert.ok(!/oroconnect\.tech|AsyncStorage|localStorage|console\.log/.test(client));
});
