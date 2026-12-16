const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const { act, create } = require('react-test-renderer');
const createLoader = require('./helpers/loadTs.cjs');

global.IS_REACT_ACT_ENVIRONMENT = true;
const util = createLoader()('src/utils/residentNotifications.ts');
const body = rows => ({ success: true, data: { notifications: rows } });
const row = (id = 1, created_at = '2026-11-26 08:00:00') => ({ id, title: 'Synthetic update ' + id, message: 'Synthetic message ' + id, created_at });
const plain = value => JSON.parse(JSON.stringify(value));

test('notification contract accepts PDO string ids, orders newest first and strips unsupported destinations/read state', () => {
  const input = [row('2'), { ...row(3, '2026-11-25 08:00:00'), request_id: 777, url: 'https://example.invalid', is_read: false }, row(1)];
  const result = plain(util.residentNotificationRows(body(input)));
  assert.deepEqual(result.map(r => r.id), [2, 1, 3]);
  assert.deepEqual(Object.keys(result[2]).sort(), ['created_at', 'id', 'message', 'title']);
  assert.equal(input[0].id, '2');
});

test('malformed, unsuccessful, duplicate and over-limit feeds fail closed', () => {
  for (const input of [null, {}, { success: false, data: { notifications: [] } }, body(null), body([null]), body([row(0)]), body([row('1x')]), body([{ ...row(), message: null }]), body([row(), row()]), body(Array.from({ length: 51 }, (_, i) => row(i + 1)))]) {
    assert.throws(() => util.residentNotificationRows(input));
  }
  assert.deepEqual(plain(util.residentNotificationRows(body([]))), []);
  assert.equal(util.residentNotificationRows(body(Array.from({ length: 50 }, (_, i) => row(i + 1)))).length, 50);
});

test('MariaDB, ISO and missing dates display without crashing; equal timestamps use newest id', () => {
  assert.notEqual(util.notificationWhen('2026-11-26 08:00:00'), 'Date unavailable');
  assert.notEqual(util.notificationWhen('2026-11-26T08:00:00Z'), 'Date unavailable');
  for (const value of ['', '  ', 'unknown']) assert.equal(util.notificationWhen(value), 'Date unavailable');
  assert.deepEqual(plain(util.residentNotificationRows(body([row(1, ''), row(2, ''), row(3)]))).map(r => r.id), [3, 2, 1]);
});

async function setup({ signedIn = true, width = 320, fontScale = 2 } = {}) {
  let view, focused = true, user = signedIn ? { id: 101 } : null, epoch = 0;
  const requests = [], navigation = [];
  const native = Object.fromEntries(['Text', 'View', 'Pressable', 'ActivityIndicator', 'ScrollView', 'RefreshControl', 'KeyboardAvoidingView'].map(name => [name, name]));
  native.StyleSheet = { create: x => x };
  native.Platform = { OS: 'android' };
  native.useWindowDimensions = () => ({ width, fontScale });
  const useFocused = (callback, enabled) => React.useEffect(() => enabled ? callback() : undefined, [callback, enabled]);
  const load = createLoader({
    'react-native': native,
    '@expo/vector-icons': { Ionicons: 'Icon' },
    '@react-navigation/native': { useFocusEffect: callback => useFocused(callback, focused) },
    'react-native-safe-area-context': { SafeAreaView: 'SafeAreaView', useSafeAreaInsets: () => ({ top: 24, bottom: 34, left: 0, right: 0 }) },
    '@/src/context/AuthContext': { useAuth: () => ({ user, sessionEpoch: epoch }) },
    '@/src/services/api': { get: (url, options) => new Promise((resolve, reject) => requests.push({ url, options, resolve, reject })) },
  });
  const boundary = load('src/utils/sessionBoundary.ts');
  const { NotificationsScreen } = load('src/screens/NotificationsScreen.tsx');
  const element = () => React.createElement(NotificationsScreen, { navigation: { goBack: () => navigation.push('back') } });
  await act(async () => { view = create(element()); });
  return {
    requests, navigation,
    get root() { return view.root; },
    text: () => view.root.findAllByType('Text').flatMap(n => n.children.filter(c => typeof c === 'string')).join(' '),
    async resolve(rows, index = requests.length - 1) { await act(async () => requests[index].resolve({ data: body(rows) })); },
    async reject(index = requests.length - 1) { await act(async () => requests[index].reject(new Error('Synthetic private server error'))); },
    async press(label) { await act(async () => view.root.findByProps({ accessibilityLabel: label }).props.onPress()); },
    async refresh() { await act(async () => view.root.findByType('ScrollView').props.refreshControl.props.onRefresh()); },
    async focus(value) { focused = value; await act(async () => view.update(element())); },
    async switchAccount(id) { epoch = boundary.advanceSession(); user = id ? { id } : null; await act(async () => view.update(element())); },
    async advanceWithoutRender() { epoch = boundary.advanceSession(); },
    async rerender() { await act(async () => view.update(element())); },
    async close() { await act(async () => view.unmount()); },
  };
}

test('dedicated screen fetches only the session endpoint and distinguishes loading, empty and error/retry', async () => {
  const h = await setup();
  assert.equal(h.requests.length, 1);
  assert.equal(h.requests[0].url, '/notifications/my');
  assert.deepEqual(Object.keys(h.requests[0].options), ['signal']);
  assert.match(h.text(), /Loading notifications/);
  assert.doesNotMatch(h.text(), /No notifications yet/);
  await h.resolve([]);
  assert.match(h.text(), /No notifications yet/);
  await h.refresh();
  await h.reject();
  assert.match(h.text(), /Notifications could not be loaded/);
  assert.doesNotMatch(h.text(), /No notifications yet|Synthetic private server error/);
  await h.press('Retry notifications');
  assert.equal(h.requests.length, 3);
  await h.resolve([row()]);
  assert.match(h.text(), /Synthetic update 1/);
  await h.close();
});

test('full readable messages and dates have no truncation, fake unread filters or request-link actions', async () => {
  const h = await setup();
  await h.resolve([{ ...row(1), message: 'Synthetic long message '.repeat(20), request_id: 777, is_read: false }, row(2)]);
  const titles = h.root.findAllByType('Text').filter(n => n.children.some(c => typeof c === 'string' && c.startsWith('Synthetic update')));
  assert.deepEqual(titles.map(n => n.children[0]), ['Synthetic update 2', 'Synthetic update 1']);
  for (const n of h.root.findAllByType('Text')) assert.equal(n.props.numberOfLines, undefined);
  const buttons = h.root.findAllByType('Pressable');
  assert.deepEqual(buttons.map(n => n.props.accessibilityLabel), ['Go back']);
  const style = Object.assign({}, ...[buttons[0].props.style].flat(Infinity));
  assert.ok(style.width >= 48 && style.height >= 48);
  const scroll = h.root.findByType('ScrollView');
  assert.equal(scroll.props.contentContainerStyle[1].paddingBottom, 24 + 34);
  await h.press('Go back');
  assert.deepEqual(h.navigation, ['back']);
  await h.close();
});

test('blur aborts old requests; refocus refreshes and ignores late out-of-order results', async () => {
  const h = await setup();
  await h.focus(false);
  assert.equal(h.requests[0].options.signal.aborted, true);
  await h.focus(true);
  assert.equal(h.requests.length, 2);
  await h.resolve([row(2)], 1);
  await h.resolve([row(1)], 0);
  assert.match(h.text(), /Synthetic update 2/);
  assert.doesNotMatch(h.text(), /Synthetic update 1/);
  await h.close();
});

test('refresh replaces the old snapshot and ignores both late successes and errors', async () => {
  for (const late of ['resolve', 'reject']) {
    const h = await setup();
    await h.refresh();
    assert.equal(h.requests[0].options.signal.aborted, true);
    await h.resolve([row(2)], 1);
    if (late === 'resolve') await h.resolve([row(1)], 0); else await h.reject(0);
    assert.match(h.text(), /Synthetic update 2/);
    assert.doesNotMatch(h.text(), /Synthetic update 1|Notifications could not be loaded/);
    await h.close();
  }
});

test('account change and logout hide previous messages and reject late responses', async () => {
  for (const id of [202, null]) {
    const h = await setup();
    await h.resolve([row(1)]);
    await h.refresh();
    await h.switchAccount(id);
    assert.doesNotMatch(h.text(), /Synthetic update 1/);
    await h.resolve([row(9)], 1);
    assert.doesNotMatch(h.text(), /Synthetic update 9/);
    if (id) { await h.resolve([row(2)]); assert.match(h.text(), /Synthetic update 2/); }
    else assert.equal(h.requests.length, 2);
    await h.close();
  }
});

test('session epoch guard rejects a response before React has rendered the account transition', async () => {
  const h = await setup();
  await h.advanceWithoutRender();
  await h.resolve([row(9)], 0);
  assert.doesNotMatch(h.text(), /Synthetic update 9/);
  await h.close();
});

test('unmount cancels the fetch and a signed-out screen never requests a feed', async () => {
  const h = await setup();
  await h.close();
  assert.equal(h.requests[0].options.signal.aborted, true);
  await h.resolve([row(1)], 0);
  const guest = await setup({ signedIn: false });
  assert.equal(guest.requests.length, 0);
  await guest.close();
});

test('Notifications is registered only in the authenticated navigator', async () => {
  for (const user of [null, { id: 101 }]) {
    const native = { ActivityIndicator: 'ActivityIndicator', View: 'View', StyleSheet: { create: x => x } };
    const mocks = {
      'react-native': native,
      '@react-navigation/native': { NavigationContainer: 'NavigationContainer', DefaultTheme: { colors: {} } },
      '@react-navigation/native-stack': { createNativeStackNavigator: () => ({ Navigator: 'Navigator', Screen: 'Screen' }) },
      '@/src/context/AuthContext': { useAuth: () => ({ user, sessionEpoch: 0, isReady: true }) },
      './ResidentTabNavigator': { __esModule: true, default: 'Tabs' },
      '@/src/screens/AuthenticatedCameraScreen': { AuthenticatedCameraScreen: 'ServiceCamera' },
      '@/src/components/services/IdentityPolicyNotice': { IdentityPolicyNotice: 'IdentityPolicyNotice' },
      '@/src/features/orobot/OroBotFloatingButton': { OroBotFloatingButton: 'UnrelatedOroBotButton' },
      '../features/security/SensitiveScreen': { SensitiveScreen: props => props.children },
      '@/src/features/registrationIntake/CaptureDraftProvider': { CaptureDraftProvider: props => props.children },
    };
    for (const name of ['IdSelectionScreen', 'IdCaptureScreen', 'IdCaptureReviewScreen']) {
      mocks['@/src/features/registrationIntake/' + name] = { [name]: name };
    }
    for (const name of ['Camera', 'Login', 'Notifications', 'PasswordRecovery', 'OcrUpload', 'Register', 'RegistrationStatus', 'Welcome']) {
      mocks['@/src/screens/' + name + 'Screen'] = { [name + 'Screen']: name + 'Screen' };
    }
    for (const name of ['FaceVerification', 'LivenessCheck']) mocks['@/src/screens/' + name + 'Screen'] = { __esModule: true, default: name + 'Screen' };
    const App = createLoader(mocks)('src/navigation/AppNavigator.tsx').default;
    let view;
    await act(async () => { view = create(React.createElement(App)); });
    const names = view.root.findAllByType('Screen').map(n => n.props.name);
    assert.equal(names.includes('Notifications'), !!user);
    assert.equal(names.includes('MainTabs'), !!user);
    assert.equal(names.includes('Login'), !user);
    await act(async () => view.unmount());
  }
});
