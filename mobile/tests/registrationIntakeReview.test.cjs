const { test } = require('node:test');
const assert = require('node:assert/strict');
const createLoader = require('./helpers/loadTs.cjs');
const load = createLoader({}, { fetch() { throw Error('NETWORK_FORBIDDEN'); } });
const m = load('src/features/registrationIntake/review/reviewModel.ts');
const f = load('src/features/registrationIntake/review/syntheticReviewFixture.ts');
const clone = x => JSON.parse(JSON.stringify(x));
const merge = state => m.mergeAutofill(state, f.SYNTHETIC_AUTOFILL, f.SYNTHETIC_BINDING);
function valid() {
  let s = merge(m.consent(m.setNotices(m.initialReview(), f.SYNTHETIC_NOTICES), 'upload_ocr', true));
  s = m.editField(s, 'email', 'synthetic@fixture.invalid'); s = m.editField(s, 'phone_number', '09000000000');
  return { ...m.consent(s, 'registration_submission', true), informationConfirmed: true };
}
const validate = s => m.validateReview(s, 'synthetic-password', 'synthetic-password', '2026-11-29');
test('D01 exact C-to-form mapping preserves optional emptiness and provenance', () => {
  const s = merge(m.initialReview()); assert.equal(s.details.first_name, 'ANA'); assert.equal(s.details.middle_name, '');
  assert.equal(s.details.email, ''); assert.equal(s.source.observations.first_name.source.line, 3);
  assert.equal(Object.isFrozen(s.source.observations.first_name), true); assert.equal(s.informationConfirmed, false);
});
test('D02 late OCR never overwrites an edited field', () => {
  const s = merge(m.editField(m.initialReview(), 'first_name', '李')); assert.equal(s.details.first_name, '李'); assert.equal(s.source.observations.first_name.value, 'ANA');
});
test('D03 immutable repeated OCR is a no-op after corrections', () => {
  const s = m.editField(merge(m.initialReview()), 'first_name', 'Ñ'); assert.equal(merge(s), s); assert.equal(s.details.first_name, 'Ñ');
});
test('D04 conflicting same-generation OCR is rejected', () => {
  const source = clone(f.SYNTHETIC_AUTOFILL); source.suggested_values.first_name = 'OTHER'; source.observations.first_name.value = 'OTHER';
  assert.throws(() => m.mergeAutofill(merge(m.initialReview()), source, f.SYNTHETIC_BINDING), /CONFLICTING_OCR_RESULT/);
});
test('D05 stale intake/revision/evidence/extraction/digest is rejected', () => {
  for (const key of ['intake_id', 'revision', 'evidence_id', 'extraction_id', 'result_sha256']) {
    const bad = clone(f.SYNTHETIC_AUTOFILL); bad[key] = key === 'revision' ? 2 : 'f'.repeat(key === 'result_sha256' ? 64 : 32);
    assert.throws(() => m.parseAutofill(bad, f.SYNTHETIC_BINDING), /STALE/);
  }
});
test('D06 forged provenance, privileged status and suggestions fail closed', () => {
  for (const key of ['role', 'approved', 'verified', 'livenessPassed', 'raw_text']) assert.throws(() => m.parseAutofill({ ...f.SYNTHETIC_AUTOFILL, [key]: true }, f.SYNTHETIC_BINDING));
  const bad = clone(f.SYNTHETIC_AUTOFILL); bad.observations.first_name.source.evidence_id = 'f'.repeat(32); assert.throws(() => m.parseAutofill(bad, f.SYNTHETIC_BINDING));
  const changed = clone(f.SYNTHETIC_AUTOFILL); changed.suggested_values.first_name = 'FORGED'; assert.throws(() => m.parseAutofill(changed, f.SYNTHETIC_BINDING), /FORGED/);
});
test('D07 missing/ambiguous fields stay empty, not invented', () => {
  const source = clone(f.SYNTHETIC_AUTOFILL); source.observations.first_name.value = null; source.observations.first_name.quality = 'ambiguous'; delete source.suggested_values.first_name; source.review_fields.push('first_name');
  const s = m.mergeAutofill(m.initialReview(), source, f.SYNTHETIC_BINDING); assert.equal(s.details.first_name, ''); assert.equal(s.source.observations.first_name.quality, 'ambiguous');
});
test('D08 UTF-8/code-point password boundaries match A1 policy', () => {
  for (const good of ['12345678', 'a'.repeat(72), '界'.repeat(8), '😀'.repeat(8), '😀'.repeat(18)]) assert.equal(m.passwordError(good), null);
  for (const bad of ['a'.repeat(7), 'a'.repeat(73), '😀'.repeat(3), '😀'.repeat(19), '\ud800', '1234567\n', null, 12345678]) assert.notEqual(m.passwordError(bad), null);
});
test('D09 Unicode single-character names and optional fields validate', () => {
  let s = valid(); s = m.editField(s, 'first_name', '李'); s = m.editField(s, 'last_name', 'Ñ'); s.reasons.first_name = 'ocr_reading_error'; s.reasons.last_name = 'ocr_reading_error';
  s = { ...m.consent(s, 'registration_submission', true), informationConfirmed: true }; assert.deepEqual(clone(validate(s)), {});
});
test('D10 required field completion never creates accounts', () => {
  for (const key of ['first_name', 'last_name', 'email', 'phone_number']) assert.ok(validate(m.editField(valid(), key, ''))[key]);
  assert.deepEqual(clone(validate(valid())), {}); assert.equal(valid().source.automatic_activation, false);
});
test('D11 real dates/nonfuture/optional DOB', () => {
  for (const value of ['2026-02-30', '2027-01-01', '01/02/1990', '0000-01-01']) assert.ok(validate(m.editField(valid(), 'birthdate', value)).birthdate);
  assert.equal(validate(m.editField(valid(), 'birthdate', '')).birthdate, undefined);
  assert.equal(validate(m.editField(valid(), 'birthdate', '2000-02-29')).birthdate, undefined);
});
test('D12 PCN rules prohibit PSN and unsupported IDs', () => {
  assert.ok(validate(m.editField(valid(), 'id_number', '123456789012')).id_number);
  assert.throws(() => m.parseAutofill(f.SYNTHETIC_AUTOFILL, { ...f.SYNTHETIC_BINDING, idType: 'postal_id' }));
});
test('D13 semantic corrections require explicit reasons', () => {
  const s = m.editField(valid(), 'first_name', 'MANUAL'); assert.ok(validate(s)['corrections.first_name']);
  s.reasons.first_name = 'not_on_id'; assert.equal(validate(s)['corrections.first_name'], undefined);
});
test('D14 case/spacing is not falsely classified as a semantic correction', () => {
  assert.equal(m.changedIdentity(m.editField(valid(), 'first_name', ' ana '), 'first_name'), false);
});
test('D15 local history keeps original and latest edit without logging keystrokes', () => {
  let s = m.editField(valid(), 'first_name', 'A'); s = m.editField(s, 'first_name', 'Ana');
  const entries = s.history.filter(h => h.field === 'first_name'); assert.equal(entries.length, 1); assert.equal(entries[0].previous, 'ANA'); assert.equal(entries[0].value, 'Ana');
  assert.equal(Object.hasOwn(s, 'password'), false);
});
test('D16 default consent is denied and purposes are distinct', () => {
  const empty = m.initialReview(); assert.equal(empty.uploadAccepted, false); assert.equal(empty.finalAccepted, false); assert.throws(() => m.consent(empty, 'upload_ocr', true));
  const s = m.consent(m.setNotices(empty, f.SYNTHETIC_NOTICES), 'upload_ocr', true); assert.equal(s.finalAccepted, false);
});
test('D17 notice changes invalidate BOTH prior purposes and confirmation', () => {
  const notices = clone(f.SYNTHETIC_NOTICES); notices.upload_ocr.version = 'new-synthetic-version';
  const s = m.setNotices(valid(), notices); assert.equal(s.uploadAccepted, false); assert.equal(s.finalAccepted, false); assert.equal(s.informationConfirmed, false);
  assert.throws(() => m.setNotices(s, { upload_ocr: notices.upload_ocr }));
});
test('D18 any edit or credential change invalidates prior acknowledgment', () => {
  for (const s of [m.editField(valid(), 'email', 'other@fixture.invalid'), m.invalidateReview(valid())]) { assert.equal(s.finalAccepted, false); assert.equal(s.informationConfirmed, false); }
});
test('D19 duplicate local preparation is blocked', () => { assert.ok(validate({ ...valid(), prepared: true }).duplicate); });
test('D20 forged detail fields and nontext values are not accepted', () => {
  const s = valid(); s.details.role = 'admin'; assert.ok(validate(s)._request); assert.throws(() => m.editField(valid(), 'role', 'admin'));
  assert.ok(validate(m.editField(valid(), 'middle_name', '\ud800')).middle_name);
});
test('D21 configured notice is not an authorization or server receipt', () => {
  const s = valid(); assert.equal(Object.hasOwn(s, 'accepted_at'), false); assert.equal(Object.hasOwn(s, 'submission_receipt'), false);
  assert.equal(s.source.resident_confirmation_required, true);
});
