const { test } = require('node:test'); const assert = require('node:assert/strict');
const React = require('react'), renderer = require('react-test-renderer'), loadTs = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;
const receipt = { intake_id: 'a'.repeat(32), revision: 1, registration_status: 'pending', automatic_activation: false,
  submission_recorded: true, requires_fresh_login: true, workflow_state: 'admin_review', biometric_status: 'not_required' };
const capability = { schema: 'oroconnect.basic-registration.v1', mode: 'ocr-assisted-manual', synthetic_only: true, version: 'fixture-r1',
  selfie_required: false, facial_comparison_required: false, automatic_identity_approval: false, accepted_id_types: ['national_id'],
  capabilities: { registration: true, email_otp: true, masterlist_matching: true, identity_document_capture: true, tesseract_ocr: true, manual_review: true, enhanced_facial_comparison: false } };
test('basic server admission requires explicit independent capabilities and the correct data environment', () => {
  const parse = loadTs()('src/features/module01aIntegration/basicCapabilities.ts').parseBasicRegistrationCapabilities;
  assert.equal(parse(capability, true).mode, 'ocr-assisted-manual'); assert.equal(parse(capability, false), null);
  for (const patch of [{ automatic_identity_approval: true }, { facial_comparison_required: true }, { selfie_required: true }, { accepted_id_types: [] }, { accepted_id_types: ['unknown'] }, { accepted_id_types: ['national_id', 'national_id'] }, { version: '' }, { mode: 'automatic' }]) assert.equal(parse({ ...capability, ...patch }, true), null);
  for (const key of ['registration','email_otp','masterlist_matching','identity_document_capture','tesseract_ocr','manual_review']) assert.equal(parse({ ...capability, capabilities: { ...capability.capabilities, [key]: false } }, true), null);
});
test('future basic build blocks enhanced routes while accepted core v14 remains restricted', () => {
  const base = { EXPO_PUBLIC_REGISTRATION_MODE: 'official-release', EXPO_PUBLIC_RELEASE_APPROVAL_SHA256: 'a'.repeat(64), EXPO_PUBLIC_UNIFIED_API_BASE: 'https://oroconnect.tech/api/index.php' };
  const policy = scope => loadTs({}, { __DEV__: false, process: { env: { ...base, EXPO_PUBLIC_RELEASE_SCOPE: scope } } })('src/config/registrationRelease.ts');
  const current = policy('core-services-kyc-disabled'); assert.equal(current.officialRegistrationEnabled(), false); assert.equal(current.basicRegistrationBuildEnabled(), false); assert.equal(current.enhancedFacialRegistrationRestricted(), true);
  const basic = policy('basic-ocr-manual-review'); assert.equal(basic.officialRegistrationEnabled(), true); assert.equal(basic.basicRegistrationBuildEnabled(), true); assert.equal(basic.enhancedFacialRegistrationRestricted(), true);
  const full = policy('full-registration'); assert.equal(full.officialRegistrationEnabled(), true); assert.equal(full.basicRegistrationBuildEnabled(), false); assert.equal(full.enhancedFacialRegistrationRestricted(), true);
  const authorized = loadTs({}, { __DEV__: false, process: { env: { ...base, EXPO_PUBLIC_RELEASE_SCOPE: 'full-registration', EXPO_PUBLIC_AUTOMATED_BIOMETRICS_AUTHORIZED: '1' } } })('src/config/registrationRelease.ts');
  assert.equal(authorized.enhancedFacialRegistrationRestricted(), false);
  assert.equal(policy('full-registration').registrationRuntimeAllowed(), true);
});
test('consolidated release profile never authorizes automated biometrics', () => {
  const eas = JSON.parse(require('node:fs').readFileSync(require('node:path').join(__dirname, '..', 'eas.json'), 'utf8'));
  assert.equal(eas.build['consolidated-release'].env.EXPO_PUBLIC_AUTOMATED_BIOMETRICS_AUTHORIZED, undefined);
});
async function entry(request) {
  const calls = []; let tree;
  const native = Object.fromEntries(['ActivityIndicator', 'Text', 'View'].map(x => [x, x]));
  const load = loadTs({ 'react-native': native, '@/src/services/api': { default: { get: (...args) => { calls.push(args); return request(...args); } }, __esModule: true },
    '@/src/components/PrimaryButton': { PrimaryButton: p => React.createElement('Button', p) }, '@/src/components/services/IdentityPolicyNotice': { IdentityPolicyNotice: () => React.createElement('Notice') } }, { __DEV__: true });
  const Gate = load('src/features/module01aIntegration/BasicRegistrationEntry.tsx').BasicRegistrationEntry;
  await renderer.act(async () => { tree = renderer.create(React.createElement(Gate, null, React.createElement('Capture'))); });
  return { tree, calls, async unmount() { await renderer.act(async () => tree.unmount()); } };
}
test('actual entry mounts no capture until a successful current server capability response', async () => {
  let resolve; const h = await entry(() => new Promise(r => { resolve = r; }));
  assert.equal(h.tree.root.findAllByType('Capture').length, 0); assert.equal(h.calls[0][0], '/register/basic-capabilities');
  await renderer.act(async () => resolve({ data: { success: true, data: capability } })); assert.equal(h.tree.root.findAllByType('Capture').length, 1); await h.unmount();
});
test('entry denial does not mount camera or invent processing authority, and refresh is explicit', async () => {
  const h = await entry(async () => { throw Error('PRIVATE'); });
  assert.equal(h.tree.root.findAllByType('Capture').length, 0); assert.equal(h.tree.root.findAllByType('Notice').length, 1);
  assert.doesNotMatch(JSON.stringify(h.tree.toJSON()), /PRIVATE/); assert.equal(h.calls.length, 1);
  await renderer.act(async () => h.tree.root.findByType('Button').props.onPress()); assert.equal(h.calls.length, 2); await h.unmount();
});
test('manual receipt requires the complete pending commit contract; facial flow remains distinct', () => {
  const parse = loadTs()('src/features/module01aIntegration/submissionOutcome.ts').registrationSubmissionOutcome;
  assert.equal(parse(receipt), 'manual');
  assert.equal(parse({ ...receipt, workflow_state: 'awaiting_biometrics', biometric_status: 'pending' }), 'enhanced');
  for (const patch of [{ automatic_activation: true }, { registration_status: 'verified' }, { submission_recorded: false }, { requires_fresh_login: false }, { revision: 0 }, { revision: '1' }, { intake_id: 'unbound' }, { workflow_state: 'admin_review', biometric_status: 'pending' }, { workflow_state: 'awaiting_biometrics', biometric_status: 'not_required' }, { workflow_state: 'unknown' }]) assert.equal(parse({ ...receipt, ...patch }), null);
  for (const value of [null, false, 'pending', []]) assert.equal(parse(value), null);
});
async function screen(result) {
  const events = [], calls = []; let tree;
  const initial = () => ({ details: {}, reasons: {}, notices: null, informationConfirmed: false });
  const model = { initialReview: initial, DETAIL_FIELDS: [], REASONS: [], validateReview: () => ({}), changedIdentity: () => false };
  const client = { syntheticOnly: true, isCorrection: false, reset() {}, async submit() { calls.push('submit'); return result; } };
  const native = Object.fromEntries(['Button', 'ScrollView', 'Text', 'TextInput', 'View'].map(x => [x, x]));
  native.AppState = { addEventListener() { return { remove() {} }; } };
  const load = loadTs({ ...require('./helpers/registrationPresentation.cjs'), 'react-native': native, './client': { IntegrationClient: class {} }, '../registrationIntake/review/reviewModel': model }, { __DEV__: true, fetch() { throw Error('NO_NETWORK'); } });
  const Component = load('src/features/module01aIntegration/IntegrationScreen.tsx').IntegrationScreen;
  await renderer.act(async () => { tree = renderer.create(React.createElement(Component, { enabled: true, configuredClient: client, onContinueKyc: m => events.push(m) })); });
  const button = text => tree.root.findAllByType('Button').find(b => b.props.title === text);
  async function submit() { await renderer.act(async () => { const b = button('Submit exactly one PENDING synthetic account'); if (!b.props.disabled) await b.props.onPress(); }); }
  return { tree, events, calls, button, submit, async unmount() { await renderer.act(async () => tree.unmount()); } };
}
test('actual screen sends a basic pending applicant to status login without mandatory facial KYC', async () => {
  const h = await screen(receipt); await h.submit();
  const next = h.button('View manual-review status — sign in'); assert.ok(next);
  assert.equal(h.button('Continue pending applicant KYC — fresh login'), undefined);
  assert.match(JSON.stringify(h.tree.toJSON()), /PENDING authorized manual review/);
  await renderer.act(async () => next.props.onPress()); assert.deepEqual(h.events, ['manual']);
  await h.submit(); assert.equal(h.calls.length, 1); await h.unmount();
});
test('actual screen retains the enhanced continuation only for its distinct receipt', async () => {
  const h = await screen({ ...receipt, workflow_state: 'awaiting_biometrics', biometric_status: 'pending' }); await h.submit();
  const next = h.button('Continue pending applicant KYC — fresh login'); assert.ok(next);
  await renderer.act(async () => next.props.onPress()); assert.deepEqual(h.events, ['enhanced']); await h.unmount();
});
test('a malformed or inconsistent commit receipt cannot expose either continuation', async () => {
  const h = await screen({ ...receipt, automatic_activation: true }); await h.submit();
  assert.equal(h.button('Continue pending applicant KYC — fresh login'), undefined);
  assert.equal(h.button('View manual-review status — sign in'), undefined);
  assert.match(JSON.stringify(h.tree.toJSON()), /Submission receipt unconfirmed/); assert.deepEqual(h.events, []); await h.unmount();
});
