const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const renderer = require('react-test-renderer');
const loadTs = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;

test('resident appointment screen confirms cancellation, disables repeats, posts and refreshes history', async () => {
  const alerts = [];
  const calls = [];
  const appointment = { id: 42, user_id: 7, reason: 'Visit', appointment_date: '2090-04-08', start_time: '10:30:00', end_time: '11:00:00', status: 'pending' };
  let status = 'pending';
  let finishPost;
  const api = {
    get: async () => ({ data: { success: true, data: { appointments: [{ ...appointment, status }] } } }),
    post: (...args) => { calls.push(args); return new Promise((resolve) => { finishPost = () => { status = 'cancelled'; resolve({ data: { success: true, data: { id: 42, status: 'cancelled' } } }); }; }); },
  };
  const native = {
    ActivityIndicator: 'ActivityIndicator', FlatList: ({ data, renderItem, ListHeaderComponent, ListFooterComponent }) => React.createElement('FlatList', null,
      ListHeaderComponent, ...data.map((item) => renderItem({ item })), ListFooterComponent),
    Alert: { alert: (...args) => alerts.push(args) }, Pressable: 'Pressable', RefreshControl: 'RefreshControl',
    StyleSheet: { create: (styles) => styles }, Text: 'Text', View: 'View',
  };
  const load = loadTs({
    '@react-navigation/native': { useFocusEffect: (callback) => React.useEffect(callback, [callback]) },
    '@react-navigation/native-stack': {}, axios: { isAxiosError: () => false }, 'react-native': native,
    '@/src/components/services/AppointmentReschedule': { AppointmentReschedule: 'AppointmentReschedule' },
    '@/src/components/AppHeader': { AppHeader: 'AppHeader' }, '@/src/components/EmptyState': { EmptyState: 'EmptyState' },
    '@/src/components/PrimaryButton': { PrimaryButton: 'PrimaryButton' }, '@/src/components/RequestCard': { RequestCard: 'RequestCard' },
    '@/src/context/AuthContext': { useAuth: () => ({ user: { id: 7 }, signOut: async () => {} }) },
    '@/src/navigation/layout': { TAB_BAR_SCROLL_PADDING: 24 }, '@/src/navigation/types': {}, '@/src/services/api': { __esModule: true, default: api },
    '@/src/theme/colors': { accent: '#000', backgroundPrimary: '#fff', border: '#ddd', textPrimary: '#111', textSecondary: '#555' },
    '@/src/theme/styles': { globalStyles: { containerCentered: {}, hint: {}, loadingText: {}, buttonPrimary: {}, buttonPrimaryText: {} } },
  });
  const { MyAppointmentsScreen } = load('src/screens/MyAppointmentsScreen.tsx');
  let tree;
  await renderer.act(async () => { tree = renderer.create(React.createElement(MyAppointmentsScreen, { navigation: { navigate() {} } })); await new Promise((resolve) => setImmediate(resolve)); });
  const button = tree.root.findByProps({ accessibilityLabel: 'Cancel appointment 42' });
  await renderer.act(async () => { button.props.onPress(); });
  assert.equal(alerts.at(-1)[0], 'Cancel appointment?');
  const choices = alerts.at(-1)[2];
  assert.equal(choices[1].style, 'destructive');
  await renderer.act(async () => { choices[1].onPress(); await Promise.resolve(); });
  assert.equal(JSON.stringify(calls), JSON.stringify([['/appointment/cancel', { id: 42 }]]));
  assert.equal(tree.root.findByProps({ accessibilityLabel: 'Cancel appointment 42' }).props.disabled, true);
  assert.equal(tree.root.findAllByType('ActivityIndicator').length, 1);
  await renderer.act(async () => { finishPost(); await new Promise((resolve) => setImmediate(resolve)); });
  assert.equal(tree.root.findAllByProps({ accessibilityLabel: 'Cancel appointment 42' }).length, 0);
  assert.equal(alerts.at(-1)[0], 'Appointment cancelled');
  await renderer.act(async () => tree.unmount());
});

async function cancellationHarness() {
  const alerts = [], posts = [];
  let view, focused = true, finish;
  const pending = new Promise((resolve, reject) => { finish = { resolve, reject }; });
  const item = { id: 42, user_id: 7, reason: 'Synthetic visit', appointment_date: '2090-04-08', start_time: '10:30:00', end_time: '11:00:00', status: 'pending' };
  const native = Object.fromEntries(['ActivityIndicator', 'Pressable', 'RefreshControl', 'Text', 'View'].map(name => [name, name]));
  native.FlatList = function FlatListStub({ data, renderItem, ListHeaderComponent, ListFooterComponent }) {
    return React.createElement('FlatList', null, ListHeaderComponent, ...data.map(row => renderItem({ item: row })), ListFooterComponent);
  };
  native.Alert = { alert: (...args) => alerts.push(args) };
  native.StyleSheet = { create: value => value };
  const useFocused = (callback, enabled) => React.useEffect(() => enabled ? callback() : undefined, [callback, enabled]);
  const mocks = {
    'react-native': native, '@react-navigation/native': { useFocusEffect: callback => useFocused(callback, focused) },
    '@/src/context/AuthContext': { useAuth: () => ({ user: { id: 7 } }) },
    '@/src/services/api': { get: async () => ({ data: { success: true, data: { appointments: [item] } } }), post: (...args) => { posts.push(args); return pending; } },
    '@/src/theme/styles': { globalStyles: {} },
  };
  mocks['@/src/components/services/AppointmentReschedule'] = { AppointmentReschedule: 'AppointmentReschedule' };
  for (const name of ['AppHeader', 'EmptyState', 'PrimaryButton', 'RequestCard']) mocks['@/src/components/' + name] = { [name]: name };
  mocks['@/src/components/services/AppointmentReschedule'] = { AppointmentReschedule: 'AppointmentReschedule' };
  const load = loadTs(mocks);
  const Screen = load('src/screens/MyAppointmentsScreen.tsx').MyAppointmentsScreen;
  const element = () => React.createElement(Screen, { navigation: {} });
  await renderer.act(async () => { view = renderer.create(element()); });
  return { alerts, posts, boundary: load('src/utils/sessionBoundary.ts'),
    async confirm() {
      await renderer.act(async () => view.root.findByProps({ accessibilityLabel: 'Cancel appointment 42' }).props.onPress());
      return alerts.at(-1)[2][1].onPress;
    },
    async blur() { focused = false; await renderer.act(async () => view.update(element())); },
    async close() { await renderer.act(async () => view.unmount()); },
    async complete(success) { await renderer.act(async () => success ? finish.resolve({ data: { success: true, data: { id: 42, status: 'cancelled' } } }) : finish.reject(new Error('Synthetic cancellation failed'))); },
  };
}
for (const success of [true, false]) test(`late cancellation ${success ? 'success' : 'failure'} after blur cannot alert another screen`, async () => {
  const h = await cancellationHarness();
  const cancel = await h.confirm();
  await renderer.act(async () => { cancel(); });
  await h.blur();
  const count = h.alerts.length;
  await h.complete(success);
  assert.equal(h.alerts.length, count);
  await h.close();
});
test('a cancellation confirmation cannot dispatch after session replacement', async () => {
  const h = await cancellationHarness();
  const cancel = await h.confirm();
  h.boundary.advanceSession();
  await renderer.act(async () => { cancel(); });
  assert.equal(h.posts.length, 0);
  await h.close();
});
