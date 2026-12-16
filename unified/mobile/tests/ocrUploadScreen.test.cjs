const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const renderer = require('react-test-renderer');
const loadTs = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;

async function harness({ failPreparationOnce = false, prepareDeferred = false } = {}) {
  const alerts = [], calls = [], navigations = []; let pending;
  let preparations = 0;
  let finishPreparation;
  const context = { idType: 'national_id', name: 'Synthetic Resident', setIdType() {}, setIdImageUri() {}, setOcrData() {} };
  const native = Object.fromEntries(['ActivityIndicator', 'Image', 'Pressable', 'ScrollView', 'Text', 'View'].map(key => [key, key]));
  native.Alert = { alert: (...args) => alerts.push(args) }; native.StyleSheet = { create: value => value };
  const route = { params: { capturedImageUri: 'file://synthetic-id.png' } };
  const load = loadTs({
    'react-native': native, '@expo/vector-icons': { Ionicons: 'Icon' }, 'expo-image-picker': {},
    'react-native-safe-area-context': { SafeAreaView: 'SafeAreaView' }, 'expo-status-bar': { StatusBar: 'StatusBar' },
    '@/src/context/AuthContext': { useAuth: () => ({ user: null }) }, '@/src/context/RegistrationContext': { useRegistration: () => context },
    '@/src/services/identityImages': { prepareIdentityUpload: async () => {
      if (failPreparationOnce && preparations++ === 0) throw new Error('Could not prepare this image. Please retake a clear photo.');
      if (prepareDeferred) await new Promise(resolve => { finishPreparation = resolve; });
      return { uri: 'file://prepared.jpg', name: 'id.jpg', type: 'image/jpeg', bytes: 1000 };
    } },
    '@/src/services/identityUpload': { postIdentityMultipart: (...args) => { calls.push(args); return new Promise((resolve, reject) => { pending = { resolve, reject }; }); } },
  }, { Error });
  const Screen = load('src/screens/OcrUploadScreen.tsx').OcrUploadScreen;
  let tree;
  await renderer.act(async () => { tree = renderer.create(React.createElement(Screen, { route, navigation: { setParams: params => Object.assign(route.params, params), navigate: (...args) => navigations.push(args), goBack() {} } })); });
  return { tree, calls, alerts, context, navigations, finish: () => pending, finishPreparation: () => finishPreparation() };
}
test('scan refuses duplicate presses, retains registration context after 500 and permits an explicit retry', async () => {
  const h = await harness();
  await renderer.act(async () => {
    const button = h.tree.root.findByProps({ accessibilityLabel: 'Extract ID details' });
    button.props.onPress(); button.props.onPress(); await Promise.resolve();
  });
  assert.equal(h.calls.length, 1);
  await renderer.act(async () => { h.finish().reject({ response: { status: 500, data: { message: 'SQL secret diagnostic' } } }); });
  assert.equal(h.context.name, 'Synthetic Resident');
  assert.doesNotMatch(h.alerts.at(-1)[1], /SQL|secret/);
  assert.equal(h.tree.root.findAllByProps({ accessibilityLabel: 'Use this data' }).length, 0);
  await renderer.act(async () => { h.tree.root.findByProps({ accessibilityLabel: 'Extract ID details' }).props.onPress(); await Promise.resolve(); });
  assert.equal(h.calls.length, 2);
  await renderer.act(async () => { h.finish().resolve({ data: { success: true, data: { full_name: 'Synthetic Resident', address: '', birthdate: '2000-01-01', id_number: '1234-5678-9012-3456' }, confidence: 'high', document_validation: { outcome: 'content_recognized', recognized_type: 'national_id', authenticity_verified: false } } }); });
  assert.equal(h.tree.root.findAllByProps({ accessibilityLabel: 'Use this data' }).length, 1);
  await renderer.act(async () => h.tree.unmount());
});
test('a response after leaving the scan screen is discarded and the request is aborted', async () => {
  const h = await harness();
  await renderer.act(async () => { h.tree.root.findByProps({ accessibilityLabel: 'Extract ID details' }).props.onPress(); await Promise.resolve(); });
  await renderer.act(async () => h.tree.unmount());
  assert.equal(h.calls[0][4].aborted, true);
  await renderer.act(async () => { h.finish().resolve({ data: { success: true, data: { full_name: 'Stale', address: '', birthdate: '', id_number: '' } } }); });
  assert.equal(h.navigations.length, 0); assert.equal(h.alerts.length, 0);
});

test('preparation refusal sends no upload, retains registration details, and unlocks explicit retry', async () => {
  const h = await harness({ failPreparationOnce: true });
  await renderer.act(async () => { h.tree.root.findByProps({ accessibilityLabel: 'Extract ID details' }).props.onPress(); });
  assert.equal(h.calls.length, 0);
  assert.equal(h.context.name, 'Synthetic Resident');
  assert.deepEqual(h.alerts[0], ['Scan failed', 'Could not prepare this image. Please retake a clear photo.']);
  assert.equal(h.tree.root.findAllByProps({ accessibilityLabel: 'Use this data' }).length, 0);
  await renderer.act(async () => { h.tree.root.findByProps({ accessibilityLabel: 'Extract ID details' }).props.onPress(); await Promise.resolve(); });
  assert.equal(h.calls.length, 1);
  await renderer.act(async () => { h.finish().resolve({ data: { success: false } }); h.tree.unmount(); });
});

test('a success flag with empty OCR fields cannot enable Use This Data', async () => {
  const h = await harness();
  await renderer.act(async () => { h.tree.root.findByProps({ accessibilityLabel: 'Extract ID details' }).props.onPress(); await Promise.resolve(); });
  await renderer.act(async () => { h.finish().resolve({ data: { success: true, data: { full_name: '', address: '', birthdate: '', id_number: '' } } }); });
  assert.equal(h.tree.root.findAllByProps({ accessibilityLabel: 'Use this data' }).length, 0);
  assert.equal(h.context.name, 'Synthetic Resident');
  await renderer.act(async () => h.tree.unmount());
});

test('malformed OCR fields never render objects or enable acceptance', async () => {
  for (const data of [undefined, { full_name: { private: 'value' }, address: '', birthdate: '', id_number: '' }, { full_name: 'Synthetic', address: null, birthdate: '', id_number: '' }]) {
    const h = await harness();
    await renderer.act(async () => { h.tree.root.findByProps({ accessibilityLabel: 'Extract ID details' }).props.onPress(); await Promise.resolve(); });
    await renderer.act(async () => { h.finish().resolve({ data: { success: true, data } }); });
    assert.equal(h.tree.root.findAllByProps({ accessibilityLabel: 'Use this data' }).length, 0);
    assert.match(h.alerts.at(-1)[1], /Invalid server response/);
    await renderer.act(async () => h.tree.unmount());
  }
});

test('leaving during native preparation suppresses the upload and stale result', async () => {
  const h = await harness({ prepareDeferred: true });
  await renderer.act(async () => { h.tree.root.findByProps({ accessibilityLabel: 'Extract ID details' }).props.onPress(); await Promise.resolve(); });
  await renderer.act(async () => h.tree.unmount());
  await renderer.act(async () => h.finishPreparation());
  assert.equal(h.calls.length, 0); assert.equal(h.alerts.length, 0); assert.equal(h.navigations.length, 0);
});

test('legacy success, wrong type, claimed authenticity and incomplete fields cannot enable Use This Data', async () => {
  for (const validation of [undefined, { outcome: 'content_recognized', recognized_type: 'postal_id', authenticity_verified: false },
    { outcome: 'content_recognized', recognized_type: 'national_id', authenticity_verified: true },
    { outcome: 'document_ambiguous', recognized_type: 'national_id', authenticity_verified: false }]) {
    const h = await harness();
    await renderer.act(async () => { h.tree.root.findByProps({ accessibilityLabel: 'Extract ID details' }).props.onPress(); await Promise.resolve(); });
    await renderer.act(async () => { h.finish().resolve({ data: { success: true, data: { full_name: 'Synthetic Resident', address: '', birthdate: '2000-01-01', id_number: '1234-5678-9012-3456' }, document_validation: validation } }); });
    assert.equal(h.tree.root.findAllByProps({ accessibilityLabel: 'Use this data' }).length, 0);
    assert.match(h.alerts.at(-1)[1], /did not confirm readable content/);
    assert.equal(h.context.name, 'Synthetic Resident');
    await renderer.act(async () => h.tree.unmount());
  }
});

test('422 type mismatch and ambiguous document messages allow retry without losing entered details', async () => {
  for (const message of ['This appears to be National ID. Select National ID or photograph the selected ID.',
    'ID headings or required fields are unclear. Retake the full ID or ask barangay staff for assistance.']) {
    const h = await harness();
    await renderer.act(async () => { h.tree.root.findByProps({ accessibilityLabel: 'Extract ID details' }).props.onPress(); await Promise.resolve(); });
    await renderer.act(async () => h.finish().reject({ response: { status: 422, data: { message } } }));
    assert.equal(h.alerts.at(-1)[1], message);
    assert.equal(h.context.name, 'Synthetic Resident');
    assert.equal(h.tree.root.findAllByProps({ accessibilityLabel: 'Use this data' }).length, 0);
    await renderer.act(async () => { h.tree.root.findByProps({ accessibilityLabel: 'Extract ID details' }).props.onPress(); await Promise.resolve(); });
    assert.equal(h.calls.length, 2);
    await renderer.act(async () => h.tree.unmount());
  }
});

test('recognized content with a missing required field still cannot enable acceptance', async () => {
  for (const field of ['full_name', 'birthdate', 'id_number']) {
    const h = await harness();
    await renderer.act(async () => { h.tree.root.findByProps({ accessibilityLabel: 'Extract ID details' }).props.onPress(); await Promise.resolve(); });
    const data = { full_name: 'Synthetic Resident', address: '', birthdate: '2000-01-01', id_number: '1234-5678-9012-3456', [field]: '' };
    await renderer.act(async () => h.finish().resolve({ data: { success: true, data, document_validation: { outcome: 'content_recognized', recognized_type: 'national_id', authenticity_verified: false } } }));
    assert.equal(h.tree.root.findAllByProps({ accessibilityLabel: 'Use this data' }).length, 0);
    assert.match(h.alerts.at(-1)[1], /did not confirm readable content/);
    await renderer.act(async () => h.tree.unmount());
  }
});
