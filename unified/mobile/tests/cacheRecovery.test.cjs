const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const { act, create } = require('react-test-renderer');
const createLoader = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;

function deferred() { let resolve, reject; const promise = new Promise((yes, no) => { resolve = yes; reject = no; }); return { promise, resolve, reject }; }
function storage() {
  const values = new Map();
  return { values, getItem: async (key) => values.get(key) ?? null,
    setItem: async (key, value) => { values.set(key, value); }, removeItem: async (key) => { values.delete(key); },
    getAllKeys: async () => [...values.keys()], multiRemove: async (keys) => keys.forEach((key) => values.delete(key)) };
}
async function harness(loader) {
  const disk = storage();
  let focused = true, context = { user: { id: 101 }, sessionEpoch: 1 }, latest, view;
  const useFocused = (callback, isFocused) => React.useEffect(() => isFocused ? callback() : undefined, [callback, isFocused]);
  const load = createLoader({ '@react-native-async-storage/async-storage': disk,
    '@/src/context/AuthContext': { useAuth: () => context },
    '@react-navigation/native': { useFocusEffect: (callback) => useFocused(callback, focused) } });
  // The same cache manager is shared with session lifecycle in the application.
  let cache;
  try { cache = load('src/services/protectedCache.ts').protectedCache; context.cacheSession = cache.startSession(101); } catch (error) {
    if (!String(error.message).includes('ENOENT')) throw error;
  }
  const { useCachedApi } = load('src/hooks/useCachedApi.ts');
  function Probe() { latest = useCachedApi('dashboard:' + context.user.id, loader); return React.createElement('snapshot', null, JSON.stringify(latest)); }
  await act(async () => { view = create(React.createElement(Probe)); });
  return { disk, cache, get state() { return latest; },
    async refresh() { await act(async () => { await latest.refresh(); }); },
    async switchTo(id) { context = { user: { id }, sessionEpoch: context.sessionEpoch + 1, cacheSession: cache?.startSession(id) }; await act(async () => view.update(React.createElement(Probe))); },
    async blur() { focused = false; await act(async () => view.update(React.createElement(Probe))); },
    async unmount() { await act(async () => view.unmount()); } };
}

test('successful dashboard load displays and persists only this account data', async () => {
  const h = await harness(async () => ({ requests: 3 })); await h.refresh();
  assert.equal(h.state.data.requests, 3); assert.equal(h.state.offline, false); assert.equal(h.state.loading, false);
  assert.equal(h.disk.values.size, 1); await h.unmount();
});
for (const status of [401, 403, 500]) test(`HTTP ${status} never falls back to protected dashboard statistics`, async () => {
  let failure = false;
  const h = await harness(async () => { if (failure) throw { isAxiosError: true, response: { status } }; return { requests: 7 }; });
  await h.refresh(); failure = true; await h.refresh();
  assert.equal(h.state.data, null); assert.equal(h.state.offline, false); assert.notEqual(h.state.error, '');
  await h.unmount();
});
for (const code of ['ERR_NETWORK', 'ECONNABORTED']) test(`${code} permits account-specific offline fallback`, async () => {
  let failure = false;
  const h = await harness(async () => { if (failure) throw { isAxiosError: true, code, request: {} }; return { requests: 4 }; });
  await h.refresh(); failure = true; await h.refresh();
  assert.equal(h.state.data.requests, 4); assert.equal(h.state.offline, true); await h.unmount();
});
test('nontransport errors cannot masquerade as offline', async () => {
  let failure = false;
  const h = await harness(async () => { if (failure) throw new Error('Malformed synthetic payload'); return { requests: 4 }; });
  await h.refresh(); failure = true; await h.refresh();
  assert.equal(h.state.data, null); assert.equal(h.state.offline, false); await h.unmount();
});
test('switching synthetic accounts immediately removes old statistics', async () => {
  const h = await harness(async () => ({ requests: 5 })); await h.refresh(); await h.switchTo(202);
  assert.equal(h.state.data, null); await h.unmount();
});
for (const cleanup of ['unmount', 'blur']) test(`${cleanup} cancels pending dashboard work and prevents cache writes`, async () => {
  const pending = deferred(); let signal;
  const h = await harness((nextSignal) => { signal = nextSignal; return pending.promise; });
  let work; await act(async () => { work = h.state.refresh(); }); await h[cleanup]();
  await act(async () => { pending.resolve({ requests: 99 }); await work; });
  assert.equal(signal?.aborted, true); assert.equal(h.disk.values.size, 0);
  if (cleanup !== 'unmount') { assert.equal(h.state.data, null); await h.unmount(); }
});
test('late A cannot overwrite B or prevent B refreshing', async () => {
  const a = deferred(), b = deferred(); let n = 0;
  const h = await harness(() => (++n === 1 ? a.promise : b.promise));
  let first, second;
  await act(async () => { first = h.state.refresh(); }); await h.switchTo(202);
  await act(async () => { second = h.state.refresh(); b.resolve({ requests: 2 }); await second; });
  await act(async () => { a.resolve({ requests: 1 }); await first; });
  assert.equal(h.state.data.requests, 2); assert.equal(h.state.refreshing, false); await h.unmount();
});
