const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const { act, create } = require('react-test-renderer');
const axios = require('axios');
const createLoader = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;
const account = (id) => ({ id, name: 'Synthetic Account', email: 'synthetic@example.invalid', role: 'resident', verification_status: 'verified',
  service_capabilities: { document_requests: true, appointments: true, complaints: true, identity_assurance: 'full' } });
const deferred = () => { let resolve; const promise = new Promise((yes) => { resolve = yes; }); return { promise, resolve }; };
async function setup() {
  const values = new Map(); let status = 200, currentAccount = account(101), logout = null;
  const disk = { getAllKeys: async () => [...values.keys()], multiRemove: async (keys) => keys.forEach((key) => values.delete(key)),
    getItem: async (key) => values.get(key) ?? null, setItem: async (key, value) => { values.set(key, value); }, removeItem: async (key) => { values.delete(key); } };
  const load = createLoader({ '@react-native-async-storage/async-storage': disk,
    '@/src/config/api': { getApiBaseUrl: () => 'https://synthetic.invalid', isValidApiBaseUrl: () => true } });
  const api = load('src/services/api.ts').default;
  api.defaults.adapter = async (config) => {
    if (config.url==='/csrf-token') return {config,status:200,headers:{},data:{success:true,data:{csrf_token:'a'.repeat(64)}}};
    if (config.url === '/logout' && logout) await logout.promise;
    const response = { config, status, statusText: 'Synthetic', headers: {}, data: { success: status === 200, data: { user: currentAccount } } };
    if (status !== 200) throw new axios.AxiosError('Synthetic HTTP failure', 'ERR_BAD_RESPONSE', config, {}, response);
    return response;
  };
  const { AuthProvider, useAuth } = load('src/context/AuthContext.tsx'); let state, view;
  function Probe() { state = useAuth(); return null; }
  await act(async () => { view = create(React.createElement(AuthProvider, null, React.createElement(Probe))); });
  return { api, load, values, get state() { return state; }, setStatus: (value) => { status = value; },
    async switchTo(id) { currentAccount = account(id); await act(async () => state.setUser(currentAccount)); },
    holdLogout() { logout = deferred(); return logout; },
    async unmount() { await act(async () => view.unmount()); } };
}
test('current protected 401 invalidates the authenticated session', async () => {
  const h = await setup(); assert.equal(h.state.user.id, 101); h.setStatus(401);
  await act(async () => { await h.api.get('/protected').catch(() => {}); });
  assert.equal(h.state.user, null); await h.unmount();
});
test('403 is an access denial and preserves the valid session', async () => {
  const h = await setup(); h.setStatus(403);
  await act(async () => { await h.api.get('/protected').catch(() => {}); });
  assert.equal(h.state.user.id, 101); await h.unmount();
});
test('logout clears local authority and protected storage before delayed server completion', async () => {
  const h = await setup(); const delayed = h.holdLogout();
  h.values.set('dashboard:101', 'synthetic'); h.values.set('profile:101', 'synthetic'); h.values.set('preferences:theme', 'dark');
  let signingOut; await act(async () => { signingOut = h.state.signOut(); });
  assert.equal(h.state.user, null);
  // Permit queued storage operations; no timer sleeps or real network.
  if (h.state.cacheSession) assert.fail('Logout retained cache authority');
  await act(async () => { delayed.resolve(); await signingOut; });
  assert.equal(h.values.has('dashboard:101'), false); assert.equal(h.values.has('profile:101'), false);
  assert.equal(h.values.get('preferences:theme'), 'dark'); await h.unmount();
});
test('account switches change navigation/cache session ownership', async () => {
  const h = await setup(); const firstEpoch = h.state.sessionEpoch;
  assert.equal(typeof firstEpoch, 'number'); await h.switchTo(202);
  assert.equal(h.state.user.id, 202); assert.notEqual(h.state.sessionEpoch, firstEpoch);
  assert.equal(h.state.cacheSession.accountId, 202); await h.unmount();
});
test('an old account 401 cannot sign out the newer account', async () => {
  const h = await setup(); const pending = deferred(); const adapter = h.api.defaults.adapter;
  h.api.defaults.adapter = async (config) => { if (config.url === '/late') { await pending.promise; throw new axios.AxiosError('Synthetic old failure', 'ERR_BAD_RESPONSE', config, {}, { config, status: 401, headers: {}, data: {} }); } return adapter(config); };
  const old = h.api.get('/late').catch(() => {});
  await act(async () => { await Promise.resolve(); }); await h.switchTo(202);
  await act(async () => { pending.resolve(); await old; });
  assert.equal(h.state.user.id, 202); await h.unmount();
});
test('legacy current-password proof 401 preserves the session, while session 401 still clears it', async () => {
  const h = await setup(); let message = 'Current password is incorrect.';
  h.api.defaults.adapter = async (config) => {
    if (config.url==='/csrf-token') return {config,status:200,headers:{},data:{success:true,data:{csrf_token:'a'.repeat(64)}}};
    throw new axios.AxiosError('Synthetic proof failure', 'ERR_BAD_RESPONSE', config, {}, { config, status: 401, headers: {}, data: { message } });
  };
  await act(async () => { await h.api.post('/profile/change-password', {}).catch(() => {}); });
  assert.equal(h.state.user.id, 101);
  message = 'Unauthorized session.';
  await act(async () => { await h.api.post('/profile/change-password', {}).catch(() => {}); });
  assert.equal(h.state.user, null); await h.unmount();
});
