const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const renderer = require('react-test-renderer');
const loadTs = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;

async function harness({ verifySuccess = true, deferIssue = false, verifyOnMount = true } = {}) {
  const calls = [], otpCalls = []; let pending, pendingIssue, resets = 0, cleared = 0;
  const context = { selfieUri: 'file://synthetic-selfie.jpg', idImageUri: 'file://synthetic-id.jpg', idType: 'national_id',
    ocrData: { full_name: 'Synthetic Resident', address: '', birthdate: '', id_number: '' }, setIdType() {}, setOcrData() {}, resetRegistration() { resets++; } };
  const native = Object.fromEntries(['ActivityIndicator','Image','ImageBackground','KeyboardAvoidingView','Modal','Pressable','ScrollView','Text','TextInput','View'].map(key=>[key,key]));
  native.StyleSheet = { create: value=>value }; native.Platform = { OS: 'android', select: values => values.android ?? values.default };
  native.useWindowDimensions = () => ({ width: 400, height: 800 });
  native.Animated = { Value: class {}, View: 'Animated.View', timing: () => ({ start() {} }) };
  const load = loadTs({
    'react-native': native, '@expo/vector-icons': { Ionicons: 'Icon' }, 'expo-status-bar': { StatusBar: 'StatusBar' },
    'react-native-safe-area-context': { SafeAreaView: 'SafeAreaView', useSafeAreaInsets: () => ({ top: 0, right: 0, bottom: 24, left: 0 }) },
    '@/src/context/RegistrationContext': { useRegistration: () => context },
    '@/src/components/PrimaryButton': { PrimaryButton: props => React.createElement('PrimaryButton', props) },
    '../../assets/oro-site-logo-transparent.png': 1, '../../assets/welcome-hero-mayon.png': 2,
    '@/src/services/api': { post: async (endpoint, payload) => {
      otpCalls.push([endpoint,payload]);
      if (deferIssue && endpoint.endsWith('/request')) return new Promise((resolve,reject) => { pendingIssue = { resolve,reject }; });
      return { data: endpoint.endsWith('/request') ? { success: true, data: { registration_challenge_id: '12', registration_attempt_id: 'a'.repeat(64), expires_in: 600 } } : { success: verifySuccess } };
    } },
    '@/src/services/identityImages': { prepareIdentityUpload: async uri => ({ uri, name: 'identity-photo.jpg', type: 'image/jpeg', bytes: 1000 }), clearPreparedIdentityImages: () => { cleared++; } },
    '@/src/services/identityUpload': { postIdentityMultipart: (...args) => { calls.push(args); return new Promise((resolve,reject) => { pending = { resolve,reject }; }); } },
  }, { Error, setInterval: () => 1, clearInterval() {}, setTimeout: () => 1, clearTimeout() {} });
  const Screen = load('src/screens/RegisterScreen.tsx').RegisterScreen;
  let tree;
  const route = { params: {} };
  const navigation = { setOptions() {}, setParams(params) { Object.assign(route.params, params); }, navigate() {}, canGoBack: () => false };
  await renderer.act(async () => { tree = renderer.create(React.createElement(Screen, { route, navigation })); });
  const change = async (placeholder,value) => renderer.act(async () => { tree.root.findByProps({ placeholder }).props.onChangeText(value); });
  const press = async label => renderer.act(async () => { tree.root.findByProps({ accessibilityLabel: label }).props.onPress(); });
  for (const [placeholder,value] of [['Juan','Synthetic'],['Dela Cruz','Resident'],['09XXXXXXXXX','09000000000'],['you@example.com','synthetic@example.invalid'],['At least 8 characters','synthetic-password'],['Re-enter your password','synthetic-password']]) await change(placeholder,value);
  if (verifyOnMount) { await press('Send email verification code'); await change('6-digit code','123456'); await press('Verify email code'); }
  const submit = async () => {
    await renderer.act(async () => { tree.root.findByProps({ label: 'Submit Registration' }).props.onPress(); });
    await renderer.act(async () => {
      const button = tree.root.findAllByType('Modal').at(-1).findAllByType('Pressable').at(-1);
      button.props.onPress(); button.props.onPress(); await Promise.resolve(); await Promise.resolve();
    });
  };
  const applyOcr = async ocr => renderer.act(async () => {
    route.params.ocrAutofill = ocr;
    tree.update(React.createElement(Screen, { route, navigation }));
  });
  return { tree, calls, otpCalls, press, change, applyOcr, submit, pending: () => pending, pendingIssue: () => pendingIssue, resets: () => resets, cleared: () => cleared };
}

test('registration keeps entered fields and OTP binding through server failure, refuses duplicate submits, then resets only after success', async () => {
  const h = await harness();
  await h.press('Continue to Step 2'); await h.press('Continue to Face Verification'); await h.press('Continue to Review');
  await h.press('I confirm that the information above is correct'); await h.submit();
  assert.equal(h.calls.length,1); assert.equal(h.calls[0][0],'/register');
  const fields = h.calls[0][1];
  assert.equal(fields.first_name,'Synthetic'); assert.equal(fields.last_name,'Resident');
  assert.equal(fields.registration_challenge_id,'12'); assert.equal(fields.registration_attempt_id,'a'.repeat(64));
  assert.equal(h.resets(),0);
  await renderer.act(async () => h.pending().reject({ response: { status: 500, data: { message: 'PRIVATE backend failure' } } }));
  assert.equal(h.resets(),0); assert.equal(h.cleared(),0);
  assert.doesNotMatch(JSON.stringify(h.tree.toJSON()),/PRIVATE/);
  await h.submit(); assert.equal(h.calls.length,2);
  assert.equal(JSON.stringify(h.calls[1][1]),JSON.stringify(fields));
  await renderer.act(async () => h.pending().resolve({ data: { success: true, data: { user: { verification_status: 'pending' } } } }));
  assert.equal(h.resets(),1); assert.equal(h.cleared(),1);
  for (const placeholder of ['you@example.com','At least 8 characters','Re-enter your password']) assert.equal(h.tree.root.findByProps({ placeholder }).props.value,'');
  assert.equal(h.tree.root.findByProps({ placeholder: 'At least 8 characters' }).props.secureTextEntry,true);
  await renderer.act(async () => h.tree.unmount());
});

test('twenty taps in one frame issue one request; mounting and rendering never issue OTP automatically', async () => {
  const h = await harness({ deferIssue:true, verifyOnMount:false });
  assert.equal(h.otpCalls.length,0);
  await renderer.act(async () => {
    const button=h.tree.root.findByProps({ accessibilityLabel:'Send email verification code' });
    for(let n=0;n<20;n++)button.props.onPress();
  });
  assert.equal(h.otpCalls.length,1);
  await renderer.act(async () => h.pendingIssue().reject({ isAxiosError:true,response:{status:429,data:{message:'Wait before retrying.',data:{retry_after:90}}} }));
  assert.equal(h.otpCalls.length,1);
  assert.equal(h.tree.root.findByProps({ placeholder:'you@example.com' }).props.value,'synthetic@example.invalid');
  assert.equal(h.tree.root.findByProps({ accessibilityLabel:'Send email verification code' }).props.disabled,true);
  await h.change('you@example.com','next@example.invalid');
  assert.equal(h.tree.root.findByProps({ accessibilityLabel:'Send email verification code' }).props.disabled,false);
  assert.equal(h.otpCalls.length,1); // Email edits never issue a network request.
  assert.equal(h.calls.length,0);
  await renderer.act(async () => h.tree.unmount());
});

test('an old-email success cannot leak OTP proof to the next resident email', async () => {
  const h = await harness({ deferIssue:true,verifyOnMount:false });
  await renderer.act(async () => { h.tree.root.findByProps({ accessibilityLabel:'Send email verification code' }).props.onPress(); });
  await h.change('you@example.com','next@example.invalid');
  await renderer.act(async () => h.pendingIssue().resolve({data:{success:true,data:{registration_challenge_id:'12',registration_attempt_id:'a'.repeat(64),expires_in:600,retry_after:60}}}));
  assert.equal(h.tree.root.findAllByProps({placeholder:'6-digit code'}).length,0);
  assert.equal(h.calls.length,0);
  assert.equal(h.tree.root.findByProps({ placeholder:'you@example.com' }).props.value,'next@example.invalid');
  await renderer.act(async () => h.tree.unmount());
});

test('nonboolean OTP success cannot mark email ownership verified in the registration UI', async () => {
  const h = await harness({ verifySuccess: 'false' });
  await h.press('Continue to Step 2');
  assert.equal(h.tree.root.findAllByProps({ accessibilityLabel: 'Continue to Face Verification' }).length,0);
  assert.equal(h.calls.length,0);
  await renderer.act(async () => h.tree.unmount());
});

test('rescanning preserves user-entered names, address, birthdate and ID number', async () => {
  const h = await harness();
  await h.applyOcr({ full_name: 'OCR SAMPLE PERSON', address: '1 First Synthetic Street', birthdate: '2000-01-01', id_number: '1234-5678-9012-3456', id_type: 'national_id' });
  for (const [placeholder, value] of [['Street, Barangay, City', '2 User Reviewed Street'], ['YYYY-MM-DD', '2001-02-03'], ['As printed on your ID', '4321-8765-2109-6543']]) await h.change(placeholder, value);
  await h.applyOcr({ full_name: 'DIFFERENT OCR PERSON', address: '3 Uncertain OCR Road', birthdate: '1999-02-02', id_number: '9999-9999-9999-9999', id_type: 'national_id' });
  for (const [placeholder, value] of [['Street, Barangay, City', '2 User Reviewed Street'], ['YYYY-MM-DD', '2001-02-03'], ['As printed on your ID', '4321-8765-2109-6543']]) {
    assert.equal(h.tree.root.findByProps({ placeholder }).props.value, value);
  }
  await h.press('Continue to Face Verification'); await h.press('Continue to Review');
  await h.press('I confirm that the information above is correct'); await h.submit();
  assert.equal(h.calls[0][1].first_name, 'Synthetic'); assert.equal(h.calls[0][1].last_name, 'Resident');
  assert.equal(h.calls[0][1].address, '2 User Reviewed Street'); assert.equal(h.calls[0][1].birthdate, '2001-02-03');
  await renderer.act(async () => h.tree.unmount());
});
