const { test } = require('node:test'); const assert = require('node:assert/strict');
const React = require('react'), renderer = require('react-test-renderer'), loadTs = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;
for (const sides of [['front'], ['front', 'back']]) test(`successful ${sides.join('/')} cleanup preserves the mounted evidence-bound review; background still hides it`, async () => {
  let tree, captured, owned = true, permission = false;
  const image = side => ({ side, uri: `file:///fixture/${side}.jpg` });
  const images = Object.fromEntries(sides.map(side => [side, image(side)]));
  const flow = { active: true, state: { confirmed: true, idType: 'national_id', image: images[sides.at(-1)] }, canReview: () => true,
    profiles: { national_id: { key: 'fixture', sides } }, ownsForUpload: () => owned,
    allowsPermissionHandoff: () => permission,
    reset() { owned = false; this.state = { confirmed: false, idType: null, image: null }; } };
  const load = loadTs({
    '../../config/registrationRelease': { registrationRuntimeAllowed: () => true, officialRegistrationEnabled: () => true },
    'react-native': { Text: 'Text', Button: 'Button', View: 'View' }, 'expo-constants': { default: {}, __esModule: true },
    '@react-navigation/native': {}, '@react-navigation/native-stack': { createNativeStackNavigator: () => ({}) },
    '../registrationIntake/CaptureDraftProvider': { useCaptureDraft: () => flow },
    '../registrationIntake/IdSelectionScreen': {}, '../registrationIntake/IdCaptureScreen': {}, './AuthorizedTrialCapture': {},
    '../registrationIntake/original/RegistrationAccountScreen': {},
    './IntegrationScreen': { IntegrationScreen: props => { captured = props.captured; return React.createElement('Review'); } },
  });
  const Screen = load('src/features/module01aIntegration/CapturedRegistrationScreen.tsx').CapturedReview;
  const props = { kept: { current: { type: 'national_id', images: { ...images } } }, back() {} };
  const element = () => React.createElement(Screen, props);
  try {
    await renderer.act(async () => { tree = renderer.create(element()); }); assert.equal(tree.root.findAllByType('Review').length, 1);
    await renderer.act(async () => { captured.clear(); tree.update(element()); });
    assert.equal(tree.root.findAllByType('Review').length, 1, 'successful cleanup must not unmount the live review/OTP controller');
    permission = true; flow.active = false; await renderer.act(async () => tree.update(element())); assert.equal(tree.root.findAllByType('Review').length, 1, 'the explicit permission dialog must not unmount and erase the live controller');
    permission = false; await renderer.act(async () => tree.update(element())); assert.equal(tree.root.findAllByType('Review').length, 0);
  } finally { if (tree) await renderer.act(async () => tree.unmount()); }
});
