/* global __dirname */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const ts = require('typescript');
const themeLoader = require('./helpers/loadTs.cjs')();

function fixtures(userId = 101) {
  const documents = ['pending', 'in_progress', 'released'].map((status, id) => ({ id: id + 1, user_id: userId, document_type: 'Synthetic document', purpose: 'Synthetic purpose', status }));
  const appointments = ['pending', 'completed'].map((status, id) => ({ id: id + 1, user_id: userId, reason: 'Synthetic reason', appointment_date: '2026-10-19', start_time: '09:00:00', end_time: '09:30:00', status }));
  const complaints = ['pending', 'in_progress', 'resolved', 'rejected'].map((status, id) => ({ id: id + 1, user_id: userId, category: 'Synthetic category', complaint_text: 'Synthetic report', status, image: null, response: null, revision: 'a'.repeat(64) }));
  return { requests: documents, appointments, complaints };
}
function dashboard(cacheOverrides = {}, dimensions = { width: 360, height: 800, fontScale: 1 }) {
  let loader;
  let refreshes = 0;
  const callbacks = [];
  const requests = [];
  const state = [];
  let cursor = 0;
  let userId = 101;
  let sessionEpoch = 1;
  const navigation = [];
  const alerts = [];
  let transport = async url => {
    const rows = fixtures();
    return { data: { success: true, data: url.startsWith('/document') ? { requests: rows.requests } : url.startsWith('/appointment') ? { appointments: rows.appointments } : { complaints: rows.complaints } } };
  };
  const cache = { data: null, loading: false, refreshing: false, error: 'Synthetic access failure', offline: false, refresh: async () => { refreshes++; }, ...cacheOverrides };
  const moduleCache = {};
  function load(relative) {
    const file = path.resolve(__dirname, '../src', relative);
    if (moduleCache[file]) return moduleCache[file].exports;
    const module = { exports: {} }; moduleCache[file] = module;
    const requireMock = name => {
      if (name === 'react/jsx-runtime') return { jsx: (type, props) => ({ type, props }), jsxs: (type, props) => ({ type, props }) };
      if (name === 'react') return { useCallback: fn => fn, useEffect: () => {}, useRef: value => ({ current: value }), useState: value => { const index = cursor++; if (!(index in state)) state[index] = value; return [state[index], next => { state[index] = typeof next === 'function' ? next(state[index]) : next; }]; } };
      if (name === '@react-navigation/native') return { useIsFocused: () => true, useFocusEffect: callback => callbacks.push(callback) };
      if (name === 'expo-status-bar') return { StatusBar: 'StatusBar' };
      if (name === '@/src/features/orobot/OroBotFloatingButton') return { OroBotFloatingButton: 'OroBotEntry' };
      if (name === '@expo/vector-icons') return { Ionicons: 'Icon' };
      if (name === 'react-native-safe-area-context') return { useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }) };
      if (name === 'react-native') return { useWindowDimensions: () => dimensions, StyleSheet: { create: value => value }, Alert: { alert: (...args) => alerts.push(args) }, ActivityIndicator: 'ActivityIndicator', Pressable: 'Pressable', ScrollView: 'ScrollView', Text: 'Text', View: 'View', RefreshControl: 'RefreshControl' };
      if (name.endsWith('/context/AuthContext')) return { useAuth: () => ({ user: { id: userId, name: 'Synthetic Resident', verification_status: 'verified' }, sessionEpoch }) };
      if (name.endsWith('/utils/sessionBoundary')) return { getSessionEpoch: () => sessionEpoch };
      if (name.endsWith('/hooks/useCachedApi')) return { useCachedApi: (_key, fn) => { loader = fn; return cache; } };
      if (name.endsWith('/hooks/useRefreshVerification')) return { useRefreshVerification: () => async () => {} };
      if (name.endsWith('/hooks/useVerificationAccess')) return { useVerificationAccess: () => ({ canRequestDocuments: true, canRequestAppointments: true, canFileComplaints: false }) };
      if (name.endsWith('/services/api')) return { default: { get: (url, options) => { requests.push({ url, options }); return transport(url); } } };
      if (name.endsWith('/navigation/layout')) return load('navigation/layout.ts');
      if (name.includes('/theme/')) return themeLoader('src/' + name.slice(6) + '.ts');
      if (name.includes('/components/')) return {};
      if (name.startsWith('@/src/')) return load(name.slice(6) + '.ts');
      throw new Error(`Unexpected import ${name}`);
    };
    vm.runInNewContext(ts.transpileModule(fs.readFileSync(file, 'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020, jsx: ts.JsxEmit.ReactJSX } }).outputText, { module, exports: module.exports, require: requireMock, AbortController, Date, __DEV__: false });
    return module.exports;
  }
  const { DashboardScreen } = load('screens/DashboardScreen.tsx');
  const render = () => { cursor = 0; callbacks.length = 0; return DashboardScreen({ navigation: { navigate: (...args) => navigation.push(args) } }); };
  render();
  return { render, load: signal => loader(signal), transport: value => { transport = value; }, requests, focus: () => callbacks.map(callback => callback()), refreshes: () => refreshes, loadModule: load,
    state, navigation, alerts, switchAccount(id) { userId = id; sessionEpoch++; } };
}
function elements(value, predicate, output = []) {
  if (Array.isArray(value)) value.forEach(item => elements(item, predicate, output));
  else if (value && typeof value === 'object') {
    if (predicate(value)) output.push(value);
    elements(value.props?.children, predicate, output);
  }
  return output;
}

test('successful dashboard load totals owned rows and counts canonical complaint pending/in_progress', async () => {
  const app = dashboard();
  assert.deepEqual(JSON.parse(JSON.stringify(await app.load())), { requests: 3, appointments: 2, complaints: 4, pending: 5 });
});

test('unsuccessful or malformed API envelopes fail instead of becoming zero statistics', async () => {
  for (const data of [{ success: false, data: {} }, { success: true, data: {} }, { success: true, data: { requests: 'invalid', appointments: [], complaints: [] } }]) {
    const app = dashboard(); app.transport(async () => ({ data }));
    await assert.rejects(app.load());
  }
});

test('foreign or malformed service rows fail dashboard parsing', async () => {
  for (const rows of [fixtures(202), { ...fixtures(), complaints: [{ ...fixtures().complaints[0], revision: undefined }] }]) {
    const app = dashboard(); app.transport(async () => ({ data: { success: true, data: rows } }));
    await assert.rejects(app.load());
  }
});

test('failed dashboard statistics render unknown values with no perpetual loading spinner', () => {
  const app = dashboard();
  const overview = elements(app.render(), element => element.type?.name === 'OverviewCard');
  assert.equal(overview.length, 4);
  for (const card of overview) {
    assert.equal(card.props.value, null);
    const rendered = card.type(card.props);
    assert.equal(elements(rendered, element => element.type === 'ActivityIndicator').length, 0);
  }
});

test('returning to dashboard immediately triggers refresh without focus debounce', () => {
  const app = dashboard();
  const cleanups = app.focus(); cleanups.forEach(cleanup => cleanup?.()); app.focus();
  assert.equal(app.refreshes(), 2);
});

test('dashboard forwards request cancellation signal to every statistics endpoint', async () => {
  const app = dashboard(); const signal = new AbortController().signal;
  await app.load(signal);
  assert.equal(app.requests.length, 3);
  for (const request of app.requests) assert.equal(request.options?.signal, signal);
});

test('HTTP authorization and server errors retain their identity for cache recovery handling', async () => {
  for (const status of [401, 403, 500]) {
    const app = dashboard(); const failure = { response: { status } };
    app.transport(async () => { throw failure; });
    await assert.rejects(app.load(), error => error === failure);
  }
});

test('aborted dashboard refresh never launches service requests and cached values require valid totals', async () => {
  const app = dashboard(); const controller = new AbortController(); controller.abort();
  await assert.rejects(app.load(controller.signal));
  assert.equal(app.requests.length, 0);
  const { validateDashboardStats } = app.loadModule('utils/dashboardStats.ts');
  assert.equal(validateDashboardStats({ requests: 1, appointments: 0, complaints: 0, pending: 2 }), null);
  assert.equal(validateDashboardStats({ requests: -1, appointments: 0, complaints: 0, pending: 0 }), null);
  assert.equal(validateDashboardStats({ requests: 0, appointments: 0, complaints: 0, pending: '0' }), null);
  assert.equal(validateDashboardStats({ requests: 0, appointments: 0, complaints: 0, pending: 0 }).pending, 0);
});

test('notification focus cleanup aborts transport and rejects a late account-specific result', async () => {
  const app = dashboard(); let complete;
  app.transport(() => new Promise(resolve => { complete = resolve; }));
  const cleanup = app.focus();
  const request = app.requests.find(row => row.url === '/notifications/my');
  assert.equal(request.options.signal.aborted, false);
  cleanup.forEach(stop => stop?.());
  assert.equal(request.options.signal.aborted, true);
  complete({ data: { success: true, data: { notifications: [{ id: 1, title: 'Synthetic private update', message: 'Synthetic', created_at: '2026-10-19' }] } } });
  await Promise.resolve(); await Promise.resolve();
  assert.equal(elements(app.render(), element => element.props?.children === 'Synthetic private update').length, 0);
});

test('notification preview hides previous account data in the account-switch render', async () => {
  const app = dashboard();
  app.transport(async () => ({ data: { success: true, data: { notifications: [{ id: 1, title: 'Synthetic private update', message: 'Synthetic', created_at: '2026-10-19' }] } } }));
  app.focus(); await Promise.resolve(); await Promise.resolve();
  assert.equal(elements(app.render(), element => element.props?.children === 'Synthetic private update').length, 1);
  app.switchAccount(202);
  assert.equal(elements(app.render(), element => element.props?.children === 'Synthetic private update').length, 0);
});

test('complaint quick action uses capability denial instead of navigating', () => {
  const app = dashboard();
  const action = elements(app.render(), element => element.props?.title === 'File a Complaint')[0];
  action.props.onPress();
  assert.equal(app.navigation.length, 0);
  assert.equal(app.alerts.length, 1);
});

test('all Quick Services remain readable and actionable at narrow widths and large text', () => {
  for (const dimensions of [{ width: 320, fontScale: 1 }, { width: 412, fontScale: 2 }, { width: 412, fontScale: 1 }]) {
    const app = dashboard({}, dimensions);
    const actions = elements(app.render(), element => element.type?.name === 'QuickServiceCard');
    assert.equal(actions.length, 4);
    for (const action of actions) {
      const rendered = action.type(action.props);
      const title = elements(rendered, element => element.type === 'Text')[0];
      assert.equal(title.props.numberOfLines, undefined);
      assert.equal(rendered.props.accessibilityLabel, action.props.title);
      assert.equal(action.props.fullWidth, dimensions.width < 360 || dimensions.fontScale > 1.2);
    }
    actions[0].props.onPress();
    actions[1].props.onPress();
    actions[3].props.onPress();
    assert.deepEqual(app.navigation.map(args => args[0]), ['DocumentsTab', 'AppointmentsTab', 'RequestsTab']);
  }
});

test('resident bell and empty preview never advertise an unsupported unread count', () => {
  const app = dashboard();
  const tree = app.render();
  const bell = elements(tree, element => element.props?.accessibilityLabel === 'Open notifications');
  assert.equal(bell.length, 1);
  bell[0].props.onPress();
  assert.deepEqual(app.navigation.at(-1), ['Notifications']);
  const viewAll = elements(tree, element => element.props?.title === 'Recent Notifications' && element.props?.actionLabel === 'View all');
  assert.equal(viewAll.length, 1);
  viewAll[0].props.onAction();
  assert.deepEqual(app.navigation.at(-1), ['Notifications']);
  assert.equal(elements(tree, element => typeof element.props?.children === 'string' && /all caught up|unread/i.test(element.props.children)).length, 0);
});
