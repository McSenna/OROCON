const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const renderer = require('react-test-renderer');
const createLoader = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;
async function harness(development = true) {
  let tree, listener, focused = true, removed = 0, network = 0;
  const events = [];
  const native = Object.fromEntries(['Pressable', 'ScrollView', 'Text', 'TextInput', 'View'].map(x => [x, x]));
  native.AppState = { currentState: 'active', addEventListener(_, fn) { listener = fn; return { remove() { removed++; } }; } };
  const load = createLoader({
    'react-native': native, '@react-navigation/native': { useIsFocused: () => focused },
    '@/src/components/PrimaryButton': { PrimaryButton: props => React.createElement('Button', props) },
  }, { __DEV__: development, fetch() { network++; throw Error('NETWORK_FORBIDDEN'); } });
  const Screen = load('src/features/registrationIntake/review/RegistrationDetailsReviewScreen.tsx').RegistrationDetailsReviewScreen;
  const element = () => React.createElement(Screen, { navigation: { goBack() { events.push('BACK'); } }, route: {} });
  await renderer.act(async () => { tree = renderer.create(element()); });
  const press = async label => renderer.act(async () => {
    const found = tree.root.findAll(x => x.type === 'Button' && x.props.label === label || x.type === 'Pressable' && x.props.accessibilityLabel === label)[0];
    assert.ok(found, label); if (!found.props.disabled) found.props.onPress();
  });
  const input = label => tree.root.findAllByType('TextInput').find(x => x.props.accessibilityLabel === label);
  return { tree, press, input, events, counts: () => ({ removed, network }), text: () => JSON.stringify(tree.toJSON()),
    async edit(label, value) { await renderer.act(async () => input(label).props.onChangeText(value)); },
    async status(value) { await renderer.act(async () => listener(value)); },
    async focus(value) { focused = value; await renderer.act(async () => tree.update(element())); },
    async unmount() { await renderer.act(async () => tree.unmount()); },
  };
}
const upload = 'Development permission for future evidence upload/OCR';
const final = 'Separate development acknowledgment for future final submission';
const information = 'I reviewed and confirm the current information';
async function sample(h) { await h.press('Use synthetic development notices'); await h.press(upload); await h.press('Load synthetic OCR sample (no upload)'); }
test('D screen notices and both consent purposes default denied; no network', async () => {
  const h = await harness(); assert.match(h.text(), /Permissions are unavailable by default/);
  const boxes = h.tree.root.findAll(x => x.type === 'Pressable' && x.props.accessibilityRole === 'checkbox');
  assert.ok(boxes.every(x => !x.props.accessibilityState.checked));
  await h.press('Load synthetic OCR sample (no upload)'); assert.equal(h.input('First name *').props.value, '');
  await h.press('Use synthetic development notices'); assert.ok(h.tree.root.findAll(x => x.type === 'Pressable').every(x => !x.props.accessibilityState.checked));
  assert.equal(h.counts().network, 0); await h.unmount();
});
test('D screen maps actual C fixture while preserving manual corrections and original provenance', async () => {
  const h = await harness(); await h.edit('First name *', '李'); await sample(h);
  assert.equal(h.input('First name *').props.value, '李'); assert.match(h.text(), /Original OCR: /); assert.match(h.text(), /ANA/);
  await h.press('first_name: ocr_reading_error'); await h.press('Load synthetic OCR sample (no upload)');
  assert.equal(h.input('First name *').props.value, '李'); assert.equal(h.counts().network, 0); await h.unmount();
});
test('D screen field errors, Unicode password, explicit acknowledgment, no submission and duplicate prevention', async () => {
  const h = await harness(); await sample(h); await h.press('Validate local review (no submission)');
  assert.match(h.text(), /email/i); assert.match(h.text(), /8 Unicode/);
  await h.edit('Email *', 'synthetic@fixture.invalid'); await h.edit('Philippine mobile number *', '09000000000');
  assert.ok(h.input('New password').props.secureTextEntry); assert.ok(h.input('Confirm password').props.secureTextEntry);
  await h.edit('New password', '李'.repeat(8)); await h.edit('Confirm password', '李'.repeat(8));
  await h.press(information); await h.press(final); await h.press('Validate local review (no submission)');
  assert.match(h.text(), /Local review prepared/);
  assert.equal(h.tree.root.findByProps({ label: 'Validate local review (no submission)' }).props.disabled, true);
  await h.edit('First name *', 'ANNA'); assert.equal(h.tree.root.findByProps({ label: 'Validate local review (no submission)' }).props.disabled, false);
  const acks = h.tree.root.findAll(x => x.type === 'Pressable' && [final, information].includes(x.props.accessibilityLabel));
  assert.ok(acks.every(x => !x.props.accessibilityState.checked)); assert.equal(h.counts().network, 0); await h.unmount();
});
test('D screen background/resume, focus loss and back clear sensitive memory; native snapshots untested', async () => {
  const h = await harness(); await sample(h); await h.edit('New password', 'synthetic-password');
  await h.status('background'); assert.match(h.text(), /Private review hidden/); await h.status('active');
  assert.equal(h.input('New password').props.value, ''); assert.equal(h.input('First name *').props.value, '');
  await sample(h); await h.focus(false); await h.focus(true); assert.equal(h.input('First name *').props.value, '');
  await sample(h); await h.press('Return to capture (clears this review)'); assert.deepEqual(h.events, ['BACK']);
  assert.equal(h.input('First name *').props.value, ''); await h.unmount(); assert.equal(h.counts().removed, 1);
});
test('D production screen is unavailable; fresh mount restores no private data', async () => {
  const closed = await harness(false); assert.match(closed.text(), /Development review is unavailable/); assert.equal(closed.tree.root.findAllByType('TextInput').length, 0); await closed.unmount();
  const h = await harness(); assert.equal(h.input('First name *').props.value, ''); assert.equal(h.input('New password').props.value, ''); await h.unmount();
});
