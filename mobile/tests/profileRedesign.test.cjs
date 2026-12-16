const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const { act, create } = require('react-test-renderer');
const createLoader = require('./helpers/loadTs.cjs');

global.IS_REACT_ACT_ENVIRONMENT = true;
const defaultConfig = { version: '3.4.5-config', android: { package: 'com.oroconnect.mobile' } };
const nativeMetadata = { applicationId: 'com.oroconnect.mobile', nativeApplicationVersion: '2.3.4', nativeBuildVersion: '42' };
const plainStyles = styles => Object.assign({}, ...[styles].flat(Infinity).filter(Boolean));

async function setup({ width = 412, fontScale = 1, metadata = nativeMetadata, environment = 'bare', pendingLogout } = {}) {
  let view, focused = true, signouts = 0;
  let user = { id: 101, name: 'Synthetic Resident With A Long Name', email: 'synthetic@example.invalid', phone_number: 'synthetic-phone', verification_status: 'verified', profile_photo: null,
    service_capabilities: { identity_assurance: 'name_only' } };
  const profile = { user: { id: 101 }, resident: { address: 'Synthetic private address', purok: 'Synthetic purok' }, latest_ocr: { extracted_birthdate: '2000-02-29' }, identity_assurance: 'name_only' };
  const routes = [];
  const useFocused = (callback, enabled) => React.useEffect(() => enabled ? callback() : undefined, [callback, enabled]);
  const native = Object.fromEntries(['Text', 'View', 'Pressable', 'ScrollView', 'RefreshControl', 'ActivityIndicator'].map(name => [name, name]));
  native.Modal = function MockModal({ visible, children, ...props }) { return React.createElement('Modal', props, visible ? children : null); };
  native.StyleSheet = { create: value => value, hairlineWidth: 1 };
  native.Platform = { OS: 'android', select: values => values.android ?? values.default };
  native.Alert = { alert() {} };
  native.useWindowDimensions = () => ({ width, height: 700, fontScale });
  const load = createLoader({
    'react-native': native,
    '@expo/vector-icons': { Ionicons: 'Icon' },
    'expo-constants': { expoConfig: defaultConfig, executionEnvironment: environment },
    'expo': { requireOptionalNativeModule: () => metadata },
    'react-native-safe-area-context': { useSafeAreaInsets: () => ({ top: 24, bottom: 34, left: 0, right: 0 }) },
    '@react-navigation/native': { useFocusEffect: callback => useFocused(callback, focused) },
    '@/src/context/AuthContext': { useAuth: () => ({ user, sessionEpoch: boundary.getSessionEpoch(), setUser() {}, signOut: async () => { signouts++; await pendingLogout; } }) },
    '@/src/hooks/useRefreshVerification': { useRefreshVerification: () => async () => {} },
    '@/src/hooks/useCachedApi': { useCachedApi: (_key, _loader, validate) => ({ data: validate(profile), refresh: async () => {}, offline: false, refreshing: false }) },
    '@/src/services/api': { get: async () => ({ data: { success: true, data: profile } }) },
    '@/src/components/services/ServiceScreenShell': { ServiceScreenShell: 'ServiceScreenShell' },
    '@/src/components/profile/ProfilePhotoImage': { ProfilePhotoImage: ({ fallback }) => fallback },
    '@/src/components/profile/ProfilePhotoSheet': { ProfilePhotoSheet: 'ProfilePhotoSheet' },
  });
  const boundary = load('src/utils/sessionBoundary.ts');
  const { ProfileScreen } = load('src/screens/ProfileScreen.tsx');
  const element = () => React.createElement(ProfileScreen, { navigation: { navigate: route => routes.push(route) } });
  await act(async () => { view = create(element()); });
  const press = async label => act(async () => view.root.findByProps({ accessibilityLabel: label }).props.onPress());
  return {
    get root() { return view.root; }, routes, press, signouts: () => signouts,
    text: () => view.root.findAllByType('Text').flatMap(node => node.children.filter(child => typeof child === 'string')).join(' '),
    close: () => act(async () => view.unmount()),
    async refocus() { focused = false; await act(async () => view.update(element())); focused = true; await act(async () => view.update(element())); },
    async switchAccount() { boundary.advanceSession(); user = { ...user, id: 202, name: 'Synthetic Second Resident' }; await act(async () => view.update(element())); },
  };
}

test('Profile starts with four collapsed sections and no unnecessary personal fields mounted', async () => {
  const h = await setup();
  for (const label of ['Personal Information', 'Account & Security', 'Help & Support', 'Legal & About']) {
    assert.equal(h.root.findByProps({ accessibilityLabel: label }).props.accessibilityState.expanded, false);
  }
  assert.match(h.text(), /Synthetic Resident With A Long Name/);
  assert.match(h.text(), /Barangay 34 Oro Site/);
  assert.match(h.text(), /Account approved/);
  assert.match(h.text(), /Additional identity verification/);
  assert.doesNotMatch(h.text(), /synthetic@example|Synthetic private address|synthetic-phone|Feb 29|Account Verified/);
  await h.close();
});

test('Personal Information expands and collapses all supported fields without truncation', async () => {
  const h = await setup();
  await h.press('Personal Information');
  assert.equal(h.root.findByProps({ accessibilityLabel: 'Personal Information' }).props.accessibilityState.expanded, true);
  assert.match(h.text(), /Personal details are read-only/);
  assert.match(h.text(), /visit the barangay office/);
  assert.equal(h.root.findAllByType('TextInput').length, 0);
  for (const content of ['Full Name', 'Email Address', 'Mobile Number', 'Address', 'Purok', 'Birthdate', 'synthetic@example.invalid', 'Synthetic private address', 'Feb 29, 2000', 'Verification details']) assert.ok(h.text().includes(content), content);
  for (const node of h.root.findAllByType('Text').filter(node => node.children.includes('synthetic@example.invalid'))) assert.equal(node.props.numberOfLines, undefined);
  await h.press('Personal Information');
  assert.doesNotMatch(h.text(), /synthetic@example|Synthetic private address|Feb 29/);
  await h.close();
});

test('Profile hides expanded personal content after refocus or account replacement', async () => {
  for (const reset of ['refocus', 'switchAccount']) {
    const h = await setup();
    await h.press('Personal Information');
    assert.match(h.text(), /Synthetic private address/);
    await h[reset]();
    assert.equal(h.root.findByProps({ accessibilityLabel: 'Personal Information' }).props.accessibilityState.expanded, false);
    assert.doesNotMatch(h.text(), /Synthetic private address/);
    await h.close();
  }
});

test('security and assistance actions navigate only to existing screens', async () => {
  const h = await setup();
  await h.press('Account & Security');
  await h.press('Change Password');
  await h.press('Verification Center');
  assert.deepEqual(h.routes, ['ChangePassword', 'VerificationCenter']);
  await h.press('Account & Security');
  await h.press('Help & Support');
  assert.match(h.text(), /Visit the barangay office/);
  await h.press('Verification Center');
  assert.equal(h.routes.at(-1), 'VerificationCenter');
  await h.close();
});

test('unsupported settings, help portals, policy links and ID assets are not exposed', async () => {
  const h = await setup();
  for (const label of ['Personal Information', 'Account & Security', 'Help & Support', 'Legal & About']) await h.press(label);
  const labels = h.root.findAllByType('Pressable').map(node => node.props.accessibilityLabel);
  for (const excluded of ['Notification Settings', 'Help Center', 'Contact Support', 'Support Requests', 'Privacy Policy', 'Terms and Conditions']) assert.ok(!labels.includes(excluded));
  assert.doesNotMatch(h.text(), /ID number|ID image|document image|session token/i);
  await h.close();
});

test('About displays installed native version and build, not configuration version', async () => {
  const h = await setup();
  await h.press('Legal & About');
  assert.match(h.text(), /Installed app version 2\.3\.4/);
  assert.match(h.text(), /Installed build 42/);
  assert.doesNotMatch(h.text(), /3\.4\.5-config|1\.0\.0/);
  await h.close();
});

for (const [name, options] of [
  ['missing native module', { metadata: null }],
  ['Expo Go host metadata', { environment: 'storeClient' }],
  ['different host application', { metadata: { ...nativeMetadata, applicationId: 'host.example' } }],
]) test(`About does not invent an installed version for ${name}`, async () => {
  const h = await setup(options);
  await h.press('Legal & About');
  assert.match(h.text(), /Installed app version Unavailable in this build/);
  assert.match(h.text(), /Configuration version 3\.4\.5-config/);
  assert.doesNotMatch(h.text(), /2\.3\.4|1\.0\.0/);
  await h.close();
});

test('avatar editing remains available without opening private information', async () => {
  const h = await setup();
  await h.press('Change profile photo');
  assert.equal(h.root.findByType('ProfilePhotoSheet').props.visible, true);
  assert.doesNotMatch(h.text(), /Synthetic private address/);
  await act(async () => h.root.findByType('ProfilePhotoSheet').props.onClose());
  assert.equal(h.root.findByType('ProfilePhotoSheet').props.visible, false);
  await h.close();
});

test('separate logout action supports cancel and one confirmed signOut dispatch', async () => {
  let finish;
  const h = await setup({ pendingLogout: new Promise(resolve => { finish = resolve; }) });
  assert.equal(h.root.findAllByProps({ accessibilityLabel: 'Log out of OroConnect' }).length, 1);
  await h.press('Log out of OroConnect');
  await h.press('Cancel logout');
  assert.equal(h.signouts(), 0);
  await h.press('Log out of OroConnect');
  const confirm = h.root.findByProps({ accessibilityLabel: 'Log out' }).props.onPress;
  await act(async () => { confirm(); confirm(); });
  assert.equal(h.signouts(), 1);
  await act(async () => finish());
  await h.close();
});

test('a logout confirmation from the previous session cannot sign out the next account', async () => {
  const h = await setup();
  await h.press('Log out of OroConnect');
  const confirm = h.root.findByProps({ accessibilityLabel: 'Log out' }).props.onPress;
  await h.switchAccount();
  await act(async () => confirm());
  assert.equal(h.signouts(), 0);
  await h.close();
});

test('320dp and enlarged text layouts stack the header and keep full labels/48dp controls', async () => {
  for (const options of [{ width: 320, fontScale: 1 }, { width: 412, fontScale: 2 }]) {
    const h = await setup(options);
    const avatar = h.root.findByProps({ accessibilityLabel: 'Change profile photo' });
    assert.equal(plainStyles(avatar.parent.props.style).flexDirection, 'column');
    assert.ok(plainStyles(avatar.props.style).width >= 48);
    const name = h.root.findAllByType('Text').find(node => node.children.includes('Synthetic Resident With A Long Name'));
    assert.equal(name.props.numberOfLines, undefined);
    for (const label of ['Personal Information', 'Account & Security', 'Help & Support', 'Legal & About', 'Log out of OroConnect']) {
      const control = h.root.findByProps({ accessibilityLabel: label });
      const style = typeof control.props.style === 'function' ? control.props.style({ pressed: false }) : control.props.style;
      assert.ok(plainStyles(style).minHeight >= 48);
      assert.ok(plainStyles(style).minWidth >= 48);
    }
    await h.press('Log out of OroConnect');
    const confirm = h.root.findByProps({ accessibilityLabel: 'Log out' });
    assert.equal(plainStyles(confirm.parent.props.style).flexDirection, 'column');
    assert.ok(h.root.findAllByType('ScrollView').length > 0);
    await h.close();
  }
});
