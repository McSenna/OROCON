// Explicit live-loopback harness; node --test discovers but does not execute main without a lab argument.
const fs = require('node:fs'); const path = require('node:path'); const assert = require('node:assert/strict');
const loadTs = require('./helpers/loadTs.cjs');
async function main() {
  const lab = path.resolve(process.argv[2] || '');
  assert.match(lab.replaceAll('\\', '/'), /\/\.codex-tmp\/module01a-browser-fix-20261130-r1\/lab-(acceptance|confirmation|release-check|safety-check)$/);
  let cookie = '';
  const request = async (url, init = {}) => {
    assert.ok(url.startsWith('http://127.0.0.1:33939/api/index.php/'));
    const r = await fetch(url, { ...init, redirect: 'error', headers: { ...init.headers, ...(cookie ? { Cookie: cookie } : {}) } });
    // Synthetic test-owned session only; never extracts a production/APK cookie.
    for (const item of r.headers.getSetCookie()) cookie = item.split(';')[0]; return r;
  };
  const load = loadTs({}, { __DEV__: true, fetch: request, FormData, Blob });
  const { IntegrationClient } = load('src/features/module01aIntegration/client.ts');
  const m = load('src/features/registrationIntake/review/reviewModel.ts');
  const c = new IntegrationClient(true, request); await c.policy(); await c.start('national_id', true);
  let s = await c.uploadAndExtract(); assert.equal(s.details.first_name, 'ANA');
  s = m.editField(s, 'first_name', 'ANNA'); s.reasons.first_name = 'ocr_reading_error';
  s = m.editField(s, 'email', 'mobile-client@fixture.invalid'); s = m.editField(s, 'phone_number', '09000000000');
  s = { ...m.consent(s, 'registration_submission', true), informationConfirmed: true };
  const password = 'synthetic-client-password'; assert.deepEqual(Object.keys(m.validateReview(s, password, password, '2026-11-29')), []);
  await c.confirm(s, password, password); await c.requestOtp(s);
  const codes = fs.readdirSync(path.join(lab, 'inbox')).map(f => ({ f, t: fs.statSync(path.join(lab, 'inbox', f)).mtimeMs })).sort((a, b) => b.t-a.t).map(v => JSON.parse(fs.readFileSync(path.join(lab, 'inbox', v.f)))).filter(v => v.email === s.details.email);
  assert.ok(codes.length); await c.verify(s, codes[0].code);
  const result = await c.submit(s, password); assert.equal(result.registration_status, 'pending'); assert.equal(result.automatic_activation, false);
  await assert.rejects(c.requestOtp(s)); console.log('SDK54_SHARED_CLIENT_REAL_HTTP_OCR_PENDING_PASS');
}
if (process.argv[2]) main().catch(() => { console.error('SDK54_SHARED_CLIENT_INTEGRATION_FAILED'); process.exitCode = 1; });
