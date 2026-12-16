const { test } = require('node:test'), assert = require('node:assert/strict');
const React = require('react'), renderer = require('react-test-renderer');
const loader = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;
async function setup({ missing = false, late = false, broken = false } = {}) {
  let focus = true, listener, tree, finish; const acquired = [], released = [];
  const native = { async protectScreen() { const token = '12345678-1234-1234-1234-' + String(acquired.length).padStart(12, '0'); acquired.push(token); return late ? new Promise(r => { finish = () => r(token); }) : token; }, async releaseScreen(t) { released.push(t); } };
  const load = loader({ 'react-native': { Platform: { OS: 'android' }, Text: 'Text', View: 'View', AppState: { currentState: 'active', addEventListener(_, f) { listener = f; return { remove() {} }; } } }, '@react-navigation/native': { useIsFocused: () => focus }, 'expo-modules-core': { requireOptionalNativeModule: () => { if (broken) throw Error('Native module unavailable'); return missing ? null : native; } } });
  const Screen = load('src/features/security/SensitiveScreen.tsx').SensitiveScreen;
  const element = () => React.createElement(Screen, null, React.createElement('Private', {}, 'SYNTHETIC-PRIVATE'));
  await renderer.act(async () => { tree = renderer.create(element()); });
  return { acquired, released, text: () => JSON.stringify(tree.toJSON()), hidden: () => tree.root.findAllByType('View').some(v => v.props.style?.display === 'none'), async focus(v) { focus = v; await renderer.act(async () => tree.update(element())); }, async state(v) { await renderer.act(async () => listener(v)); }, async finish() { await renderer.act(async () => finish()); }, async close() { await renderer.act(async () => tree.unmount()); } };
}
test('synchronous native-loader failure remains hidden instead of crashing', async () => {
  const h = await setup({ broken: true }); assert.doesNotMatch(h.text(), /SYNTHETIC-PRIVATE/); assert.match(h.text(), /hidden/); await h.close();
});
test('sensitive content only appears after actual native lease; blurring retires own lease', async () => {
  const h = await setup(); assert.match(h.text(), /SYNTHETIC-PRIVATE/); await h.focus(false); assert.doesNotMatch(h.text(), /SYNTHETIC-PRIVATE/); assert.equal(h.released.length, 1);
  await h.focus(true); assert.equal(h.acquired.length, 2); assert.match(h.text(), /SYNTHETIC-PRIVATE/); await h.close(); assert.equal(h.released.length, 2);
});
test('background hides content while retaining native task-snapshot lease', async () => {
  const h = await setup(); await h.state('background'); assert.equal(h.hidden(), true); assert.match(h.text(), /SYNTHETIC-PRIVATE/); assert.equal(h.released.length, 0);
  await h.state('active'); assert.equal(h.hidden(), false); assert.match(h.text(), /SYNTHETIC-PRIVATE/); assert.equal(h.acquired.length, 1); await h.close();
});
test('missing native module fails closed', async () => { const h = await setup({ missing: true }); assert.doesNotMatch(h.text(), /SYNTHETIC-PRIVATE/); await h.close(); });
test('late acquired lease after blur is released and cannot expose content', async () => { const h = await setup({ late: true }); await h.focus(false); await h.finish(); assert.equal(h.released.length, 1); assert.doesNotMatch(h.text(), /SYNTHETIC-PRIVATE/); await h.close(); });
