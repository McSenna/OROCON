const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const { act, create } = require('react-test-renderer');
const createLoader = require('./helpers/loadTs.cjs');

global.IS_REACT_ACT_ENVIRONMENT = true;
// All transport/platform boundaries are substituted before loading the screen.
global.fetch = async () => { throw new Error('Network disabled in recovery tests.'); };
const challenge = '0123456789abcdef0123456789abcdef';
const token = 'a'.repeat(64);
const requestResult = { success: true, data: { challenge_id: challenge } };
const verifyResult = { success: true, data: { reset_token: token } };
const deferred = () => {
  let resolve, reject;
  const promise = new Promise((yes, no) => { resolve = yes; reject = no; });
  return { promise, resolve, reject };
};

async function setup() {
  let view, focused = true;
  const calls = [], alerts = [], navigation = [];
  const native = Object.fromEntries(['View', 'Text', 'TextInput', 'Pressable', 'ScrollView', 'ActivityIndicator', 'KeyboardAvoidingView'].map(name => [name, name]));
  native.StyleSheet = { create: value => value };
  native.Platform = { OS: 'android' };
  native.Alert = { alert: (...args) => alerts.push(args) };
  const useFocused = (callback, enabled) => React.useEffect(() => enabled ? callback() : undefined, [callback, enabled]);
  const load = createLoader({
    'react-native': native,
    'react-native-safe-area-context': { SafeAreaView: 'SafeAreaView' },
    '@react-navigation/native': { useFocusEffect: callback => useFocused(callback, focused) },
    '@/src/services/api': { post: (path, payload) => {
      const pending = deferred(); calls.push({ path, payload, ...pending }); return pending.promise;
    } },
  });
  const { PasswordRecoveryScreen } = load('src/screens/PasswordRecoveryScreen.tsx');
  const element = () => React.createElement(PasswordRecoveryScreen, { navigation: { navigate: route => navigation.push(route) } });
  await act(async () => { view = create(element()); });
  const h = {
    calls, alerts, navigation,
    button(label) { return view.root.findAllByType('Pressable').find(node => node.findAllByType('Text').some(text => text.children.includes(label))).props.onPress; },
    async press(label) { await act(async () => h.button(label)()); },
    async change(index, value) { await act(async () => view.root.findAllByType('TextInput')[index].props.onChangeText(value)); },
    async resolve(data) { await act(async () => calls.at(-1).resolve({ data })); },
    async reject(message) { await act(async () => calls.at(-1).reject({ response: { data: { message } } })); },
    async blur() { focused = false; await act(async () => view.update(element())); },
    async focus() { focused = true; await act(async () => view.update(element())); },
    async close() { await act(async () => view.unmount()); },
    text() { return view.root.findAllByType('Text').flatMap(node => node.children.filter(child => typeof child === 'string')).join(' '); },
    async request() { await h.change(0, 'synthetic@example.invalid'); await h.press('Send recovery instructions'); },
    async verify() { await h.request(); await h.resolve(requestResult); await h.change(0, '123456'); await h.press('Verify code'); },
    async complete() { await h.verify(); await h.resolve(verifyResult); await h.change(0, 'SyntheticNext123'); await h.change(1, 'SyntheticNext123'); await h.press('Update password'); },
  };
  return h;
}

test('Android completes the existing three API stages without automatic login or token display', async () => {
  const h = await setup();
  try {
    await h.complete();
    assert.deepEqual(JSON.parse(JSON.stringify(h.calls.map(({ path, payload }) => ({ path, payload })))), [
      { path: '/password/recovery/request', payload: { email: 'synthetic@example.invalid' } },
      { path: '/password/recovery/verify', payload: { challenge_id: challenge, otp: '123456' } },
      { path: '/password/recovery/complete', payload: { challenge_id: challenge, reset_token: token, password: 'SyntheticNext123', password_confirmation: 'SyntheticNext123' } },
    ]);
    assert.ok(!h.text().includes(token));
    await h.resolve({ success: true });
    assert.match(h.text(), /Password updated/);
    assert.match(h.text(), /does not sign you in automatically/);
    assert.equal(h.navigation.length, 0);
    await h.press('Return to sign in'); assert.deepEqual(h.navigation, ['Login']);
  } finally { await h.close(); }
});

for (const stage of ['request', 'verify', 'complete']) {
  test(`Android suppresses same-turn repeated ${stage} dispatch`, async () => {
    const h = await setup();
    try {
      if (stage === 'request') await h.change(0, 'synthetic@example.invalid');
      if (stage === 'verify') { await h.request(); await h.resolve(requestResult); await h.change(0, '123456'); }
      if (stage === 'complete') { await h.verify(); await h.resolve(verifyResult); await h.change(0, 'SyntheticNext123'); await h.change(1, 'SyntheticNext123'); }
      const handler = h.button({ request: 'Send recovery instructions', verify: 'Verify code', complete: 'Update password' }[stage]);
      const before = h.calls.length;
      await act(async () => { handler(); handler(); });
      assert.equal(h.calls.length, before + 1);
    } finally { await h.close(); }
  });
  for (const outcome of ['success', 'error']) {
    test(`Android ignores late ${stage} ${outcome} after leaving recovery`, async () => {
      const h = await setup();
      try {
        await h[stage](); const before = h.alerts.length;
        await h.blur(); await h.focus();
        if (outcome === 'error') await h.reject('Synthetic unavailable');
        else await h.resolve({ request: requestResult, verify: verifyResult, complete: { success: true } }[stage]);
        assert.equal(h.alerts.length, before);
        assert.match(h.text(), /Forgot password\?/);
        assert.equal(h.calls.length, { request: 1, verify: 2, complete: 3 }[stage]);
      } finally { await h.close(); }
    });
  }
}

test('Android suppresses a recovery alert after unmount', async () => {
  const h = await setup(); await h.request(); await h.close();
  await h.resolve(requestResult); assert.equal(h.alerts.length, 0);
});

test('an old request completion cannot unlock or replace a new visit request', async () => {
  const h = await setup();
  try {
    await h.request(); const old = h.calls[0];
    await h.blur(); await h.focus();
    const repeat = h.button('Send recovery instructions');
    await h.request();
    await act(async () => old.resolve({ data: requestResult }));
    assert.equal(h.alerts.length, 0);
    await act(async () => repeat()); assert.equal(h.calls.length, 2);
    await h.resolve({ success: true, data: { challenge_id: 'b'.repeat(32) } });
    await h.change(0, '123456'); await h.press('Verify code');
    assert.equal(h.calls[2].payload.challenge_id, 'b'.repeat(32));
  } finally { await h.close(); }
});

test('Android request confirmation ignores account-existence claims in server copy', async () => {
  const h = await setup();
  try { await h.request(); await h.resolve({ ...requestResult, message: 'Account exists' });
    assert.equal(h.alerts.at(-1)[1], 'If an account matches that address, recovery instructions have been sent.');
  } finally { await h.close(); }
});

test('Android refuses malformed challenge and reset proof responses', async () => {
  const h = await setup();
  try {
    await h.request(); await h.resolve({ success: true, data: { challenge_id: 123 } });
    assert.match(h.text(), /Forgot password\?/);
    await h.request(); await h.resolve(requestResult); await h.change(0, '123456'); await h.press('Verify code');
    await h.resolve({ success: true, data: { reset_token: 'short' } });
    assert.match(h.text(), /Verify your email/); assert.ok(!h.text().includes('Choose a new password'));
  } finally { await h.close(); }
});

test('Android displays invalid/expired OTP guidance and keeps reset unavailable', async () => {
  const h = await setup();
  try { await h.verify(); await h.reject('The recovery code is invalid or expired. Request a new code.');
    assert.match(h.alerts.at(-1)[1], /invalid or expired/); assert.match(h.text(), /Verify your email/);
  } finally { await h.close(); }
});

test('Android does not claim an unchanged password after an uncertain reset', async () => {
  const h = await setup();
  try { await h.complete(); await h.reject('Password reset could not be confirmed. Try signing in or request a new code.');
    assert.notEqual(h.alerts.at(-1)[0], 'Password not updated');
    assert.match(h.alerts.at(-1)[1], /could not be confirmed/); assert.ok(!h.text().includes('Password updated'));
  } finally { await h.close(); }
});
