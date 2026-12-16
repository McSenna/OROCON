const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const { act, create } = require('react-test-renderer');
const createLoader = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;
function deferred() { let resolve, reject; const promise = new Promise((yes, no) => { resolve = yes; reject = no; }); return { promise, resolve, reject }; }
async function setup({ pendingTypes, pendingSubmit, eligible = true } = {}) {
  const alerts = [], posts = []; let focused = true, view;
  const useFocused = (callback, isFocused) => React.useEffect(() => isFocused ? callback() : undefined, [callback, isFocused]);
  const mocks = {
    'react-native': { View: 'View', Text: 'Text', Pressable: 'Pressable', ActivityIndicator: 'ActivityIndicator', StyleSheet: { create: (styles) => styles }, Alert: { alert: (...args) => alerts.push(args) } },
    '@react-navigation/native': { useFocusEffect: (callback) => useFocused(callback, focused) },
    '@/src/context/AuthContext': { useAuth: () => ({ user: { id: 101 }, sessionEpoch: 0, signOut: async () => {} }) },
    '@/src/hooks/useVerificationAccess': { useVerificationAccess: () => ({ canRequestDocuments: eligible, gateMessage: 'Additional verification required.' }) },
    '@/src/services/api': { get: () => pendingTypes?.promise ?? Promise.resolve({ data: { success: true, data: { document_types: [
      { id: 1, name: 'Barangay Business Clearance', purpose_options: [
        { value: 'new_business_registration', label: 'New Business Registration' },
        { value: 'other', label: 'Other (Specify)', custom: true },
      ], purposes_provisional: true },
      { id: 2, name: 'Barangay Certification', purpose_options: [{ value: 'employment_requirement', label: 'Employment Requirement' }] },
    ] } } }),
      post: (...args) => { posts.push(args); return pendingSubmit?.promise ?? Promise.resolve({ data: { success: true, data: { request: { id: 7, status: 'pending' } } } }); } },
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
