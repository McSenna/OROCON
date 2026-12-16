const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const { act, create } = require('react-test-renderer');
const createLoader = require('./helpers/loadTs.cjs');

global.IS_REACT_ACT_ENVIRONMENT = true;
const bundle = (id = 101) => ({ user: { id, verification_status: 'verified' }, resident: { address: 'Synthetic address' }, latest_ocr: null, latest_face: null, timeline: [] });
async function setup(screen, response, { interactive = false, pending } = {}) {
  let loader, validate, view, boundary, focused = true;
  let user = { id: 101, name: 'Synthetic', email: 'synthetic@example.invalid', verification_status: 'verified' };
  const calls = [], posts = [], alerts = [], updates = [];
  const refresh = async () => {};
  const native = Object.fromEntries(['View', 'Text', 'Pressable', 'Modal', 'RefreshControl', 'ScrollView'].map(name => [name, name]));
  native.StyleSheet = { create: value => value };
  native.Platform = { OS: 'android' };
  native.useWindowDimensions = () => ({ width: 400, height: 800, fontScale: 1 });
  native.Alert = { alert: (...args) => alerts.push(args) };
  const useFocused = (callback, enabled) => React.useEffect(() => enabled ? callback() : undefined, [callback, enabled]);
  const mocks = {
    'react-native': native, '@expo/vector-icons': { Ionicons: 'Icon' }, 'expo-constants': { expoConfig: {} },
    'expo': { requireOptionalNativeModule: () => null },
    'react-native-safe-area-context': { useSafeAreaInsets: () => ({ top: 24, bottom: 24, left: 0, right: 0 }) },
    '@react-navigation/native': { useFocusEffect: callback => useFocused(callback, interactive && focused) },
    '@/src/context/AuthContext': { useAuth: () => ({ user, sessionEpoch: boundary.getSessionEpoch(), setUser: update => { updates.push(update); user = update(user); } }) },
    '@/src/hooks/useCachedApi': { useCachedApi: (_key, nextLoader, nextValidate) => { loader = nextLoader; validate = nextValidate; return { data: null, loading: false, refresh }; } },
    '@/src/hooks/useRefreshVerification': { useRefreshVerification: () => async () => {} },
    '@/src/hooks/useVerificationAccess': { useVerificationAccess: () => ({}) },
    '@/src/theme/styles': { globalStyles: {} },
    '@/src/services/api': { get: async (...args) => { calls.push(args); return { data: response }; },
      post: (...args) => { posts.push(args); return pending?.promise ?? Promise.resolve({ data: { success: true, data: { profile_photo: 'synthetic-photo.jpg' } } }); } },
  };
  for (const [directory, names] of Object.entries({ '': ['AppHeader', 'Card', 'VerificationStatusCard'], 'ui/': ['ErrorState', 'OfflineBanner', 'SkeletonCard'], 'profile/': ['ProfilePhotoImage', 'ProfilePhotoSheet'], 'services/': ['ServiceScreenShell'] })) {
    for (const name of names) mocks['@/src/components/' + directory + name] = { [name]: name };
  }
  const load = createLoader(mocks, { FormData: class { fields = []; append(...args) { this.fields.push(args); } } });
  boundary = load('src/utils/sessionBoundary.ts');
  const Component = load('src/screens/' + screen + '.tsx')[screen];
  const element = () => React.createElement(Component, { navigation: {} });
  await act(async () => { view = create(element()); });
  return { calls, posts, alerts, updates, load: signal => loader(signal), validate: value => validate?.(value), close: async () => act(async () => view.unmount()),
    async openPhotos() { await act(async () => view.root.findByProps({ accessibilityLabel: 'Change profile photo' }).props.onPress()); },
    get photoCallbacks() { return view.root.findByType('ProfilePhotoSheet').props; },
    async removeConfirmation() { await this.openPhotos(); await act(async () => this.photoCallbacks.onRemovePhoto()); return alerts.at(-1)[2][1].onPress; },
    async replaceSession() { boundary.advanceSession(); user = { ...user, id: 202 }; await act(async () => view.update(element())); },
    async refocus() { focused = false; await act(async () => view.update(element())); focused = true; await act(async () => view.update(element())); },
  };
}

for (const screen of ['ProfileScreen', 'VerificationCenterScreen']) {
  test(`${screen} rejects foreign, missing-owner and unsuccessful profile responses`, async () => {
    for (const response of [{ success: true, data: bundle(202) }, { success: true, data: { resident: { address: 'Synthetic foreign address' } } }, { success: false, data: bundle() }]) {
      const h = await setup(screen, response);
      await assert.rejects(h.load(), /profile/i);
      await h.close();
    }
  });
  test(`${screen} accepts the owned PHP profile bundle and forwards cancellation`, async () => {
    const h = await setup(screen, { success: true, data: bundle() });
    const signal = new AbortController().signal;
    const result = await h.load(signal);
    assert.ok(result);
    assert.equal(h.calls[0][0], '/resident/profile/101');
    assert.equal(h.calls[0][1]?.signal, signal);
    await h.close();
  });
}
test('profile cache rejects foreign and malformed profile bundles', async () => {
  const h = await setup('ProfileScreen', { success: true, data: bundle() });
  assert.ok(h.validate(bundle()));
  assert.equal(h.validate(bundle(202)), null);
  assert.equal(h.validate({ resident: {} }), null);
  await h.close();
});

for (const cleanup of ['replaceSession', 'close', 'refocus']) {
  test(`old profile removal confirmation cannot dispatch after ${cleanup}`, async () => {
    const h = await setup('ProfileScreen', { success: true, data: bundle() }, { interactive: true });
    const confirm = await h.removeConfirmation();
    await h[cleanup]();
    await act(async () => confirm());
    assert.equal(h.posts.length, 0);
    if (cleanup !== 'close') await h.close();
  });
  test(`old selected-photo upload callback cannot dispatch after ${cleanup}`, async () => {
    const h = await setup('ProfileScreen', { success: true, data: bundle() }, { interactive: true });
    await h.openPhotos();
    const upload = h.photoCallbacks.onConfirmPhoto;
    await h[cleanup]();
    await act(async () => upload('file://synthetic.jpg'));
    assert.equal(h.posts.length, 0);
    if (cleanup !== 'close') await h.close();
  });
}

test('current profile removal confirmation dispatches once even if tapped twice synchronously', async () => {
  const h = await setup('ProfileScreen', { success: true, data: bundle() }, { interactive: true });
  const confirm = await h.removeConfirmation();
  await act(async () => { confirm(); confirm(); });
  assert.equal(h.posts.length, 1);
  assert.equal(h.posts[0][0], '/profile/photo/remove');
  assert.equal(h.updates.length, 1);
  await h.close();
});

for (const success of [true, false]) test(`late profile upload ${success ? 'success' : 'failure'} cannot update or alert after unmount`, async () => {
  let resolve, reject;
  const pending = { promise: new Promise((yes, no) => { resolve = yes; reject = no; }) };
  const h = await setup('ProfileScreen', { success: true, data: bundle() }, { interactive: true, pending });
  await h.openPhotos();
  await act(async () => h.photoCallbacks.onConfirmPhoto('file://synthetic.jpg'));
  assert.equal(h.posts.length, 1);
  await h.close();
  await act(async () => success ? resolve({ data: { success: true, data: { profile_photo: 'synthetic.jpg' } } }) : reject(new Error('Synthetic upload failure')));
  assert.equal(h.updates.length, 0);
  assert.equal(h.alerts.length, 0);
});

for (const success of [true, false]) test(`profile photo ${success ? 'save confirmation follows server success' : 'failure never claims a save'}`, async () => {
  let resolve;
  const pending = { promise: new Promise(yes => { resolve = yes; }) };
  const h = await setup('ProfileScreen', { success: true, data: bundle() }, { interactive: true, pending });
  await h.openPhotos();
  await act(async () => h.photoCallbacks.onConfirmPhoto('file://synthetic.jpg'));
  assert.equal(h.posts.length, 1);
  assert.equal(h.posts[0][0], '/profile/photo');
  assert.deepEqual(h.posts[0][1].fields.map(([name]) => name), ['photo']);
  assert.equal(h.alerts.length, 0);
  await act(async () => resolve({ data: { success, data: { profile_photo: 'synthetic.jpg' } } }));
  assert.equal(h.updates.length, success ? 1 : 0);
  assert.equal(h.alerts.at(-1)[0], success ? 'Profile photo updated' : 'Photo upload');
  if (success) assert.match(h.alerts.at(-1)[1], /identity-verification photos have not changed/);
  await h.close();
});
