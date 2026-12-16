const { test } = require('node:test'), assert = require('node:assert/strict');
const React = require('react'), renderer = require('react-test-renderer'), loadTs = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;
async function setup() {
  let now = 100000, next = 0, listener, flow, retired = 0, clears = 0, tree;
  const timers = new Map();
  class Clock extends Date { static now() { return now; } }
  const files = { initialize() {}, clear() { clears++; }, ownsForUpload() { return true; } };
  const load = loadTs({
    '../../config/registrationRelease': { registrationRuntimeAllowed: () => true },
    './captureFiles': { nativeStorage() { throw Error('NATIVE_WIDGET_SUBSTITUTED'); } },
    'react-native': { AppState: { currentState: 'active', addEventListener(_, fn) { listener = fn; return { remove() { listener = null; } }; } } },
  }, { Date: Clock, setTimeout(fn, ms) { const id = ++next; timers.set(id, { fn, due: now + ms }); return id; }, clearTimeout(id) { timers.delete(id); } });
  const { CaptureDraftProvider, useCaptureDraft } = load('src/features/registrationIntake/CaptureDraftProvider.tsx');
  function Probe() { flow = useCaptureDraft(); return null; }
  await renderer.act(async () => { tree = renderer.create(React.createElement(CaptureDraftProvider, { files, onPrivacyRetire() { retired++; } }, React.createElement(Probe))); });
  return { get flow() { return flow; }, get retired() { return retired; }, get clears() { return clears; },
    async event(state) { await renderer.act(async () => listener(state)); },
    async advance(ms) { await renderer.act(async () => { now += ms; for (const [id, timer] of [...timers]) if (timer.due <= now) { timers.delete(id); timer.fn(); } }); },
    async close() { await renderer.act(async () => tree.unmount()); assert.equal(timers.size, 0); } };
}
test('permission handoff tolerates Android permission activity but forbids upload while backgrounded', async () => {
  const h = await setup(); try {
    await renderer.act(async () => h.flow.permissionActivity(true)); await h.event('background');
    assert.equal(h.retired, 0); assert.equal(h.flow.ownsForUpload({}), false); assert.equal(h.flow.allowsPermissionHandoff(), true);
    await renderer.act(async () => h.flow.permissionActivity(false)); await h.event('active'); await h.advance(1000);
    assert.equal(h.retired, 0); assert.equal(h.flow.active, true);
    await h.event('background'); assert.equal(h.retired, 1);
  } finally { await h.close(); }
});
test('permission timeout retires private data and cannot authorize a delayed native result', async () => {
  const h = await setup(); try {
    await renderer.act(async () => h.flow.permissionActivity(true)); await h.event('background'); await h.advance(60000);
    assert.equal(h.retired, 1); assert.ok(h.clears > 0); assert.equal(h.flow.ownsForUpload({}), false); assert.equal(h.flow.allowsPermissionHandoff(), false);
  } finally { await h.close(); }
});
test('permission promise has only a one-second resume allowance', async () => {
  const h = await setup(); try {
    await renderer.act(async () => h.flow.permissionActivity(true)); await h.event('background');
    await renderer.act(async () => h.flow.permissionActivity(false)); await h.advance(1000);
    assert.equal(h.retired, 1); assert.equal(h.flow.ownsForUpload({}), false);
  } finally { await h.close(); }
});
