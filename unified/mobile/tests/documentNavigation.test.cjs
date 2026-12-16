const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const { act, create } = require('react-test-renderer');
const createLoader = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;
function deferred() { let resolve, reject; const promise = new Promise((yes, no) => { resolve = yes; reject = no; }); return { promise, resolve, reject }; }
const documentPolicy = { policy: { configured: true, version: 'FICTIONAL', sha256: 'a'.repeat(64), supporting_requirements: [] }, fee: { id: 'f'.repeat(32), amount_centavos: 12500 } };
async function setup({ pendingTypes, pendingSubmit, eligible = true, feeAmount = 12500, submissionStatus = 'pending' } = {}) {
  const alerts = [], posts = []; let focused = true, view;
  const quote = { ...documentPolicy, fee: { ...documentPolicy.fee, amount_centavos: feeAmount }, applicant: { state: 'available', fields: { full_name: 'FICTIONAL SAMPLE', address: 'FICTIONAL TEST ADDRESS' }, correction_instructions: 'Ask authorized staff to correct your resident profile.' } };
  const useFocused = (callback, isFocused) => React.useEffect(() => isFocused ? callback() : undefined, [callback, isFocused]);
  const mocks = {
    'react-native': { View: 'View', Text: 'Text', Pressable: 'Pressable', ActivityIndicator: 'ActivityIndicator', StyleSheet: { create: (styles) => styles }, Alert: { alert: (...args) => alerts.push(args) } },
    '@react-navigation/native': { useFocusEffect: (callback) => useFocused(callback, focused) },
    '@/src/context/AuthContext': { useAuth: () => ({ user: { id: 101 }, sessionEpoch: 0, signOut: async () => {} }) },
    '@/src/hooks/useVerificationAccess': { useVerificationAccess: () => ({ canRequestDocuments: eligible, gateMessage: 'Additional verification required.' }) },
    '@/src/services/api': { get: () => pendingTypes?.promise ?? Promise.resolve({ data: { success: true, data: { document_types: [
      { ...quote, id: 1, name: 'Barangay Business Clearance', purpose_options: [
        { value: 'new_business_registration', label: 'New Business Registration' },
        { value: 'other', label: 'Other (Specify)', custom: true },
      ], purposes_provisional: true },
      { ...quote, id: 2, name: 'Barangay Certification', purpose_options: [{ value: 'employment_requirement', label: 'Employment Requirement' }] },
    ] } } }),
      post: (...args) => { posts.push(args); return pendingSubmit?.promise ?? Promise.resolve({ data: { success: true, data: { request: { id: 7, status: submissionStatus } } } }); } },
    '@/src/theme/styles': { globalStyles: {} },
  };
  for (const component of ['AppHeader', 'Card', 'FormField', 'PrimaryButton', 'StepIndicator']) mocks['@/src/components/' + component] = { [component]: component };
  mocks['@/src/components/services/ServiceScreenShell'] = { ServiceScreenShell: 'ServiceScreenShell' };
  const { RequestDocumentScreen } = createLoader(mocks)('src/screens/RequestDocumentScreen.tsx');
  const element = () => React.createElement(RequestDocumentScreen, { navigation: { navigate: () => {}, goBack: () => {} } });
  await act(async () => { view = create(element()); });
  return { alerts, posts, get root() { return view.root; },
    async submit() {
      await act(async () => view.root.findByProps({ accessibilityLabel: 'Barangay Certification' }).props.onPress());
      await act(async () => view.root.findAllByType('Pressable').find((node) => String(node.props.accessibilityLabel || '').startsWith('Purpose,')).props.onPress());
      await act(async () => view.root.findByProps({ accessibilityLabel: 'Employment Requirement' }).props.onPress());
      await act(async () => view.root.findByType('PrimaryButton').props.onPress());
      await act(async () => {
        const button = view.root.findByType('PrimaryButton');
        button.props.onPress(); button.props.onPress();
      });
    },
    async blur() { focused = false; await act(async () => view.update(element())); },
    async unmount() { await act(async () => view.unmount()); } };
}
for (const cleanup of ['unmount', 'blur']) test(`late document types failure after ${cleanup} cannot alert another screen`, async () => {
  const pending = deferred(), h = await setup({ pendingTypes: pending }); await h[cleanup]();
  await act(async () => { pending.reject(new Error('Synthetic unavailable')); await pending.promise.catch(() => {}); });
  assert.equal(h.alerts.length, 0); if (cleanup === 'blur') await h.unmount();
});
for (const cleanup of ['unmount', 'blur']) test(`late document submission failure after ${cleanup} cannot alert another screen`, async () => {
  const pending = deferred(), h = await setup({ pendingSubmit: pending }); await h.submit();
  assert.equal(h.posts.length, 1); assert.equal(h.posts[0][1].user_id, 101); await h[cleanup]();
  assert.equal(h.posts[0][1].purpose_code, 'employment_requirement');
  assert.equal(h.posts[0][1].purpose, undefined);
  await act(async () => { pending.reject(new Error('Synthetic unavailable')); await pending.promise.catch(() => {}); });
  assert.equal(h.alerts.length, 0); if (cleanup === 'blur') await h.unmount();
});
test('document eligibility denial disables navigation to submission and prevents a POST', async () => {
  const h = await setup({ eligible: false }); assert.equal(h.root.findByType('PrimaryButton').props.disabled, true);
  await h.submit(); assert.equal(h.posts.length, 0); await h.unmount();
});
for (const amount of [12500, 0]) test(`document shows saved-price terms and submits without payment for fee ${amount}`, async () => {
  const h = await setup({ feeAmount: amount });
  const text = h.root.findAllByType('Text').map(n => n.children.filter(x => typeof x === 'string').join('')).join('\n');
  assert.match(text, /Payment method: Pay upon pickup/);
  assert.match(text, /Payment location: Barangay Hall/);
  assert.ok(text.includes(`Total amount due: PHP ${(amount / 100).toFixed(2)}`));
  if (amount === 0) assert.match(text, /No payment confirmation is required/);
  await h.submit(); assert.equal(h.posts.length, 1);
  const [route, body] = h.posts[0]; assert.equal(route, '/document/create');
  assert.equal(body.expected_fee_version, 'f'.repeat(32));
  for (const key of ['amount_centavos', 'price', 'paid', 'payment_reference', 'checkout_token']) assert.equal(body[key], undefined);
  for (const key of ['applicant', 'resident_fields', 'full_name', 'first_name', 'address', 'verified', 'approved']) assert.equal(body[key], undefined);
  await h.unmount();
});
test('registered identity is displayed read only and cannot be edited through the request form', async () => {
  const h = await setup();
  await act(async () => h.root.findByProps({ accessibilityLabel: 'Barangay Certification' }).props.onPress());
  const text = h.root.findAllByType('Text').map(n => n.children.filter(x => typeof x === 'string').join('')).join('\n');
  assert.match(text, /Registered applicant information \(read only\)/);
  assert.match(text, /FICTIONAL SAMPLE/); assert.match(text, /FICTIONAL TEST ADDRESS/);
  assert.match(text, /Ask authorized staff/);
  assert.equal(h.root.findAllByType('FormField').some(n => /first.name|last.name|birth|civil.status|nationality/i.test(n.props.label || '')), false);
  await h.unmount();
});
for (const status of ['approved', 'pending']) test(`submission displays the actual server decision ${status} without claiming release`, async () => {
  const h = await setup({ submissionStatus: status }); await h.submit();
  const text = h.root.findAllByType('Text').map(n => n.children.filter(x => typeof x === 'string').join('')).join('\n');
  if (status === 'approved') { assert.match(text, /Automatically approved for document preparation/); assert.match(text, /not issuance or release/); }
  else assert.match(text, /Approval has not been granted/);
  assert.match(text, /Reference #7/); await h.unmount();
});
