const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const { act, create } = require('react-test-renderer');
const createLoader = require('./helpers/loadTs.cjs');

global.IS_REACT_ACT_ENVIRONMENT = true;
const native = Object.fromEntries(['View', 'Text', 'TextInput', 'Pressable', 'ActivityIndicator'].map(name => [name, name]));
native.StyleSheet = { create: value => value };
const load = createLoader({ 'react-native': native, '@expo/vector-icons': { Ionicons: 'Icon' } });
const { verificationPresentation } = load('src/utils/verificationPresentation.ts');
const { homeLayout, tabMetrics } = load('src/navigation/layout.ts');
const { VerificationStatusCard } = load('src/components/VerificationStatusCard.tsx');
const { PrimaryButton } = load('src/components/PrimaryButton.tsx');
const { FormField } = load('src/components/FormField.tsx');
const flatten = style => Object.assign({}, ...[style].flat(Infinity).filter(Boolean));
const text = view => view.root.findAllByType('Text').map(node => node.props.children).flat().join(' ');

test('approval with name-only assurance never claims verified identity or unrestricted access', () => {
  const value = verificationPresentation('verified', 'name_only');
  assert.equal(value.label, 'Account approved');
  assert.match(value.subtitle, /Additional identity verification.*documents and appointments/);
  assert.equal(value.tone, 'warning');
});

test('full assurance describes identity separately without implying linkage or login', () => {
  const value = verificationPresentation('verified', 'full');
  assert.equal(value.label, 'Account approved');
  assert.match(value.subtitle, /Identity verified/);
  assert.doesNotMatch(JSON.stringify(value), /linked|login|all services|account is active/i);
});

for (const assurance of [undefined, 'unavailable', 'restricted', 'unexpected']) {
  test(`missing or restricted assurance (${assurance}) never becomes identity verified`, () => {
    const value = verificationPresentation('verified', assurance);
    assert.equal(value.tone, 'warning');
    assert.doesNotMatch(value.subtitle, /Identity verified/);
  });
}

test('pending, rejected, suspended and unknown statuses have distinct safe labels', () => {
  assert.equal(verificationPresentation('pending', 'full').label, 'Awaiting review');
  assert.equal(verificationPresentation('rejected', 'full').label, 'Submission rejected');
  assert.equal(verificationPresentation('suspended', 'full').label, 'Account suspended');
  assert.equal(verificationPresentation('unexpected', 'full').label, 'Verification needed');
});

test('compact and expanded verification cards communicate identical approval and assurance', async () => {
  for (const compact of [true, false]) {
    let view;
    await act(async () => { view = create(React.createElement(VerificationStatusCard, { status: 'verified', identityAssurance: 'name_only', compact })); });
    assert.match(text(view), /Account approved/);
    assert.match(text(view), /Additional identity verification/);
    assert.doesNotMatch(text(view), /Account Verified|account is active/);
    await act(async () => view.unmount());
  }
});

test('verification card is actionable only with a real destination; text is not line-capped', async () => {
  let view, presses = 0;
  await act(async () => { view = create(React.createElement(VerificationStatusCard, { status: 'pending', compact: true })); });
  assert.equal(view.root.findByType('Pressable').props.accessibilityRole, undefined);
  await act(async () => view.update(React.createElement(VerificationStatusCard, { status: 'pending', compact: true, onPress: () => presses++ })));
  const button = view.root.findByType('Pressable');
  assert.equal(button.props.accessibilityRole, 'button');
  await act(async () => button.props.onPress());
  assert.equal(presses, 1);
  assert.ok(view.root.findAllByType('Text').every(node => node.props.numberOfLines === undefined));
  await act(async () => view.unmount());
});

test('Home adapts for 320dp devices and enlarged fonts without losing actions', () => {
  assert.equal(homeLayout(320, 1).singleColumn, true);
  assert.equal(homeLayout(412, 1).singleColumn, false);
  assert.equal(homeLayout(412, 1.5).singleColumn, true);
  assert.equal(homeLayout(412, 2).stackedHeader, true);
  assert.equal(homeLayout(320, 2).singleOverview, true);
});

test('tab bar reserves scalable label space and adds the complete bottom inset', () => {
  const base = tabMetrics(1, 0, 320);
  const enlarged = tabMetrics(2, 0, 320);
  const inset = tabMetrics(2, 34, 320);
  assert.ok(base.height >= 48);
  assert.ok(enlarged.height > base.height);
  assert.equal(inset.height - enlarged.height, 34);
  assert.equal(inset.paddingBottom - enlarged.paddingBottom, 34);
  assert.ok(tabMetrics(3, 0, 320).height > enlarged.height);
});

test('busy primary button keeps its accessible name and provides a growing 48dp target', async () => {
  let view;
  await act(async () => { view = create(React.createElement(PrimaryButton, { label: 'Continue', onPress() {}, loading: true })); });
  const button = view.root.findByType('Pressable');
  assert.equal(button.props.accessibilityLabel, 'Continue');
  assert.equal(button.props.disabled, true);
  assert.equal(button.props.accessibilityState.busy, true);
  const style = flatten(button.props.style({ pressed: false }));
  assert.ok(style.minHeight >= 48 && style.minWidth >= 48);
  assert.equal(style.height, undefined);
  await act(async () => view.unmount());
});

test('shared input preserves caller behavior and exposes validation to assistive technology', async () => {
  let view, focused = 0;
  await act(async () => { view = create(React.createElement(FormField, { label: 'Email', value: 'synthetic@example.invalid', error: 'Check email', onFocus: () => focused++ })); });
  const input = view.root.findByType('TextInput');
  assert.equal(input.props.accessibilityLabel, 'Email');
  assert.equal(input.props.value, 'synthetic@example.invalid');
  assert.ok(flatten(input.props.style).minHeight >= 48);
  await act(async () => input.props.onFocus({}));
  assert.equal(focused, 1);
  assert.equal(view.root.findByProps({ accessibilityRole: 'alert' }).props.accessibilityLiveRegion, 'polite');
  await act(async () => view.unmount());
});
