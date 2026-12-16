const { test } = require('node:test'), assert = require('node:assert/strict');
const React = require('react'), renderer = require('react-test-renderer'), loadTs = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;
async function harness({ granted = true, failCapture = false } = {}) {
  let tree, captures = 0, prepares = 0, clears = 0, submitted = 0;
  const listeners = new Set(), deleted = [], handoff = [];
  const state = { currentState: 'active', addEventListener(_, f) { listeners.add(f); return { remove() { listeners.delete(f); } }; } };
  const image = { uri: 'file:///cache/owned.jpg', source: 'camera', side: 'front', mime: 'image/jpeg', bytes: 1000, width: 800, height: 800 };
  let owned = false;
  const CameraView = React.forwardRef((props, ref) => { React.useImperativeHandle(ref, () => ({ async takePictureAsync() { captures++; if (failCapture) throw Error('PRIVATE'); return { uri: 'file:///cache/Camera/owned-source.jpg' }; } })); return React.createElement('Camera', props); });
  const load = loadTs({
    'react-native': { AppState: state, Button: 'Button', Image: 'Image', Text: 'Text', View: 'View' },
    'expo-camera': { CameraView, useCameraPermissions: () => [{ granted }, async () => { granted = true; }] },
    'expo-file-system': { Paths: { cache: { uri: 'file:///cache/' } }, File: class { constructor(uri) { this.uri = uri; this.exists = true; } delete() { deleted.push(this.uri); } } },
    '../captureFiles': { nativeStorage: () => ({}), CaptureFiles: class { initialize() {} clear() { owned = false; clears++; } ownsForUpload(v) { return owned && v === image; } async prepare() { prepares++; owned = true; return image; } } },
  });
  const Component = load('src/features/registrationIntake/original/ManualFacePhoto.tsx').ManualFacePhoto;
  await renderer.act(async () => { tree = renderer.create(React.createElement(Component, { busy: false, onNativeActivity: v => handoff.push(v),
    onUse: async (value, owns, clear) => { assert.equal(owns(value), true); submitted++; clear(); } })); });
  const button = title => tree.root.findAllByType('Button').find(x => x.props.title === title);
  async function capture() { await renderer.act(async () => tree.root.findByType('Camera').props.onCameraReady()); await renderer.act(async () => button('Capture face photo').props.onPress()); }
  return { tree, button, capture, counts: () => ({ captures, prepares, clears, submitted, deleted, handoff }),
    async background() { state.currentState = 'background'; await renderer.act(async () => { for (const f of listeners) f('background'); }); },
    async close() { await renderer.act(async () => tree.unmount()); assert.equal(listeners.size, 0); } };
}
test('ordinary photo controller previews, retakes and submits only owned prepared bytes; camera/filesystem are substituted', async () => {
  const h = await harness(); try {
    assert.equal(h.button('Capture face photo').props.disabled, true); await h.capture();
    assert.equal(h.tree.root.findByType('Image').props.accessibilityLabel, 'Face photo preview');
    await renderer.act(async () => h.button('Retake face photo').props.onPress()); assert.equal(h.tree.root.findAllByType('Image').length, 0);
    await h.capture(); await renderer.act(async () => h.button('Use photo for manual staff review').props.onPress());
    assert.equal(h.counts().submitted, 1); assert.equal(h.counts().captures, 2); assert.equal(h.counts().prepares, 2);
    assert.deepEqual(h.counts().deleted, ['file:///cache/Camera/owned-source.jpg', 'file:///cache/Camera/owned-source.jpg']);
  } finally { await h.close(); }
});
test('ordinary photo controller clears its preview on background and never submits automatically', async () => {
  const h = await harness(); try { await h.capture(); await h.background(); assert.equal(h.tree.root.findAllByType('Image').length, 0); assert.equal(h.counts().submitted, 0); } finally { await h.close(); }
});
test('camera failure remains sanitized and keeps the review submission unavailable', async () => {
  const h = await harness({ failCapture: true }); try { await h.capture(); assert.match(JSON.stringify(h.tree.toJSON()), /Photo capture failed/); assert.doesNotMatch(JSON.stringify(h.tree.toJSON()), /PRIVATE/); assert.equal(h.counts().prepares, 0); assert.equal(h.counts().submitted, 0); } finally { await h.close(); }
});
test('camera permission uses a bounded parent handoff and performs no capture', async () => {
  const h = await harness({ granted: false }); try { await renderer.act(async () => h.button('Allow camera for face photo').props.onPress()); assert.deepEqual(h.counts().handoff, [true, false]); assert.equal(h.counts().captures, 0); } finally { await h.close(); }
});
