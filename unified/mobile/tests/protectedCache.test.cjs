const { test } = require('node:test');
const assert = require('node:assert/strict');
const load = require('./helpers/loadTs.cjs')();
const { createProtectedCache } = load('src/utils/protectedCache.ts');
const { createCachedResource } = load('src/utils/cachedResource.ts');
const deferred = () => { let resolve; const promise = new Promise((yes) => { resolve = yes; }); return { promise, resolve }; };
function storage() {
  const values = new Map();
  return { values, getAllKeys: async () => [...values.keys()], multiRemove: async (keys) => keys.forEach((key) => values.delete(key)),
    setItem: async (key, value) => { values.set(key, value); }, getItem: async (key) => values.get(key) ?? null, removeItem: async (key) => { values.delete(key); } };
}
test('logout cleanup follows a write already inside device storage and blocks resurrection', async () => {
  const disk = storage(), gate = deferred(), entered = deferred();
  const original = disk.setItem; disk.setItem = async (...args) => { entered.resolve(); await gate.promise; await original(...args); };
  const cache = createProtectedCache(disk), scope = cache.startSession(101);
  const writing = cache.write(scope, 'dashboard', { count: 7 }); await entered.promise;
  cache.startSession(null); gate.resolve(); await writing;
  await cache.write(scope, 'dashboard', { count: 99 }); await cache.whenIdle();
  assert.equal(disk.values.size, 0); assert.equal(await cache.read(scope, 'dashboard'), null);
});
test('account switch during a delayed disk read never returns the old account payload', async () => {
  const disk = storage(), cache = createProtectedCache(disk), scope = cache.startSession(101);
  await cache.write(scope, 'dashboard', { count: 7 });
  const entered = deferred(), gate = deferred(), original = disk.getItem;
  disk.getItem = async (key) => { const value = await original(key); entered.resolve(); await gate.promise; return value; };
  const reading = cache.read(scope, 'dashboard'); await entered.promise; cache.startSession(202); gate.resolve();
  assert.equal(await reading, null); await cache.whenIdle(); assert.equal(disk.values.size, 0);
});
test('authenticated cold restore retains only this account namespace and removes legacy private keys', async () => {
  const disk = storage(), cache = createProtectedCache(disk); let scope = cache.startSession(101);
  await cache.write(scope, 'dashboard', { count: 3 }); disk.values.set('dashboard:202', 'old'); disk.values.set('preferences:theme', 'dark');
  scope = cache.startSession(101, true); await cache.whenIdle();
  assert.equal((await cache.read(scope, 'dashboard')).count, 3); assert.equal(disk.values.has('dashboard:202'), false);
  assert.equal(disk.values.get('preferences:theme'), 'dark');
});
test('a same-account new login cannot reuse a preceding login scope', async () => {
  const disk = storage(), cache = createProtectedCache(disk), old = cache.startSession(101);
  await cache.write(old, 'profile', { count: 1 }); const next = cache.startSession(101);
  await cache.whenIdle(); assert.equal(await cache.read(next, 'profile'), null); assert.equal(cache.isCurrent(old), false);
});
test('device cache write failure cannot erase a successful online result', async () => {
  const disk = storage(); disk.setItem = async () => { throw new Error('Synthetic storage failure'); };
  const cache = createProtectedCache(disk), scope = cache.startSession(101);
  const resource = createCachedResource(cache, scope, 'dashboard', async () => ({ count: 9 })); resource.activate(); await resource.refresh();
  assert.equal(resource.getSnapshot().data.count, 9); assert.equal(resource.getSnapshot().error, ''); resource.deactivate();
});
test('cache schema validation rejects a foreign document even inside an owned envelope', async () => {
  const disk = storage(), cache = createProtectedCache(disk), scope = cache.startSession(101);
  await cache.write(scope, 'requests', [{ user_id: 202 }]);
  const resource = createCachedResource(cache, scope, 'requests', async () => { throw { code: 'ERR_NETWORK' }; },
    (rows) => Array.isArray(rows) && rows.every((row) => row.user_id === 101) ? rows : null);
  resource.activate(); await resource.refresh(); assert.equal(resource.getSnapshot().data, null); assert.equal(resource.getSnapshot().offline, false);
});
