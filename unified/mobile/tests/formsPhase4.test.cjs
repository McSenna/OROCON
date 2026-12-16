const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const { act, create } = require('react-test-renderer');
const createLoader = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;

const flat = styles => Object.assign({}, ...[styles].flat(Infinity).filter(Boolean));
const text = root => root.findAllByType('Text').map(node => node.children.filter(child => typeof child === 'string').join('')).join(' ');
const deferred = () => { let resolve, reject; const promise = new Promise((yes, no) => { resolve = yes; reject = no; }); return { promise, resolve, reject }; };
const date = '2099-02-09';
const official = { id: 3, full_name: 'Synthetic Official', position: 'Synthetic position' };
const documentPolicy = { policy: { configured: true, version: 'FICTIONAL', sha256: 'a'.repeat(64), supporting_requirements: [] }, fee: { id: 'f'.repeat(32), amount_centavos: 12500 } };
const documents = [
  { ...documentPolicy, id: 1, name: 'Barangay Business Clearance', purpose_options: [{ value: 'synthetic_business', label: 'Synthetic server business purpose' }], purposes_provisional: true },
  { ...documentPolicy, id: 2, name: 'Barangay Certification', purpose_options: [{ value: 'synthetic_cert', label: 'Synthetic server certification purpose' }, { value: 'other', label: 'Other (Specify)', custom: true }] },
];
const availability = { date, timezone: 'Asia/Manila', duration_minutes: 30, auto_assign: true, available_count: 1,
  settings: { date, is_unavailable: false, unavailable_note: '', start_working_time: '08:00:00', end_working_time: '17:00:00' },
  announcements: [], slots: [{ start: '09:00:00', end: '09:30:00', available: true }] };
class Multipart { constructor() { this.fields = []; } append(key, value) { this.fields.push([key, value]); } }

async function setup(screen, { width = 320, fontScale = 2, post, get, guest = false, photoBytes = 3, hasIdentity = false, cameraGranted = true, identityResponse, denyLibraryPermission = false, cancelPhoto = false } = {}) {
  let view;
  const calls = [], routes = [], alerts = [], authenticated = [], photos = [], faceUploads = [];
  const pickerCalls = {permissions:0,launches:0};
  const user = guest ? null : { id: 101 };
  const navigation = { navigate: (...args) => routes.push(args), goBack: () => routes.push(['BACK']), replace: (...args) => routes.push(['REPLACE', ...args]), setOptions() {}, setParams() {}, canGoBack: () => true };
  const registration = { selfieUri: hasIdentity ? 'file:///synthetic-face.jpg' : null, idImageUri: hasIdentity ? 'file:///synthetic-id.jpg' : null, idType: 'national_id',
    ocrData: hasIdentity ? { full_name: 'Synthetic Resident', address: 'Synthetic address', birthdate: '2000-01-01', id_number: 'SYNTHETIC' } : null,
    setIdType() {}, setOcrData() {}, resetRegistration() {}, setIdImageUri() {}, setSelfieUri: uri => photos.push(uri), setLivenessPassed() {} };
  const native = Object.fromEntries(['View', 'Text', 'TextInput', 'Pressable', 'ScrollView', 'KeyboardAvoidingView', 'RefreshControl', 'ActivityIndicator', 'ImageBackground'].map(n => [n, n]));
  native.Modal = function MockModal({ visible, children, ...props }) { return React.createElement('Modal', props, visible ? children : null); };
  native.Image = function MockImage(props) { return React.createElement('Image', props); };
  native.Image.getSize = (_uri, done) => done(800, 600);
  native.Platform = { OS: 'android', select: values => values.android ?? values.default };
  native.StyleSheet = { create: value => value, hairlineWidth: 1, absoluteFillObject: { position: 'absolute', top: 0, left: 0, right: 0, bottom: 0 } };
  native.useWindowDimensions = () => ({ width, height: 680, fontScale });
  native.Animated = { Value: class Value { constructor(value) { this.value = value; } }, View: 'AnimatedView', timing: () => ({ start() {} }) };
  native.Alert = { alert: (...args) => alerts.push(args) };
  const Camera = React.forwardRef(function MockCamera(props, ref) {
    React.useImperativeHandle(ref, () => ({ takePictureAsync: async () => ({ uri: 'file:///new-synthetic-face.jpg' }) }));
    return React.createElement('Camera', props);
  });
  const api = {
    get: async (...args) => {
      calls.push(['GET', ...args]); if (get) return get(...args);
      const [url] = args;
      if (url === '/documents/types') return { data: { success: true, data: { document_types: documents } } };
      if (url === '/appointment/officials') return { data: { success: true, data: { officials: [official] } } };
      if (url === '/appointment/availability') {
        const month=args[1]?.params?.month;
        if(month){const [y,m]=month.split('-').map(Number);return {data:{success:true,data:{month,timezone:'Asia/Manila',days:Array.from({length:new Date(y,m,0).getDate()},(_,i)=>({date:month+'-'+String(i+1).padStart(2,'0'),available:true}))}}};}
        return { data: { success: true, data: availability } };
      }
      if (url === '/registration/status') return { data: { success: true, data: { registration_status: 'pending', message: 'Synthetic manual review pending.', can_resubmit: false, requires_fresh_login: false, updated_at: null } } };
      throw new Error('Unexpected GET');
    },
    post: async (...args) => {
      calls.push(['POST', ...args]); if (post) return post(...args);
      const [url, body] = args;
      if (url === '/document/create') return { data: { success: true, data: { request: { id: 7, status: 'pending' } } } };
      if (url === '/appointment/create') return { data: { success: true, data: { appointment: { id: 7, user_id: 101, reason: body.reason, appointment_date: body.date, start_time: '10:00:00', end_time: '10:30:00', status: 'approved' } } } };
      if (url === '/complaint/create') return { data: { success: true, data: { complaint: { id: 7, reference:'C-00000007',user_id: 101, category: 'Noise', complaint_text: 'Synthetic issue', image: 'complaint/image/7', revision: 'a'.repeat(64), response: null, status: 'received' } } } };
      if (url === '/register/email-otp/request') return { data: { success: true, data: { registration_challenge_id: '7', registration_attempt_id: 'a'.repeat(64), expires_in: 600, retry_after: 0 } } };
      if (url === '/register/email-otp/verify') return { data: { success: true } };
      if (url === '/login') return { status: 200, data: { success: true, data: { user: { id: 101, role: 'resident', verification_status: 'verified' } } } };
      throw new Error('Unexpected POST');
    },
  };
  const useFocused = callback => React.useEffect(callback, [callback]);
  const load = createLoader({
    'react-native': native, '@expo/vector-icons': { Ionicons: 'Icon' },
    'react-native-safe-area-context': { SafeAreaView: 'SafeAreaView', useSafeAreaInsets: () => ({ top: 24, bottom: 34, left: 0, right: 0 }) },
    '@react-navigation/native': { useFocusEffect: useFocused }, 'expo-status-bar': { StatusBar: 'StatusBar' },
    'expo-constants': { expoConfig: { extra: { apiBase: 'https://synthetic.invalid/index.php' } } },
    'expo-camera': { CameraView: Camera, useCameraPermissions: () => [{ granted: cameraGranted, status: cameraGranted ? 'granted' : 'denied', canAskAgain: true }, async () => {}] },
    'expo-image-picker': { MediaTypeOptions: { Images: 'Images' }, requestMediaLibraryPermissionsAsync: async () => {pickerCalls.permissions++; return { granted: !denyLibraryPermission }}, launchImageLibraryAsync: async () => {pickerCalls.launches++;return cancelPhoto ? {canceled:true,assets:null} : { canceled: false, assets: [{ uri: 'file:///synthetic-gallery.png' }] }} },
    'expo-image-manipulator': { SaveFormat: { JPEG: 'jpeg' }, manipulateAsync: async () => ({ uri: 'file:///prepared.jpg', width: 800, height: 600, base64: 'A'.repeat(photoBytes * 4 / 3) }) },
    '@/src/services/api': api,
    '@/src/context/AuthContext': { useAuth: () => ({ user, sessionEpoch: 0, signOut: async () => {}, setUser: value => authenticated.push(value) }) },
    '@/src/context/RegistrationContext': { useRegistration: () => registration },
    '@/src/hooks/useVerificationAccess': { useVerificationAccess: () => ({ canRequestDocuments: true, canRequestAppointments: true, canFileComplaints: true }) },
    '@/src/hooks/useRefreshVerification': { useRefreshVerification: () => async () => {} },
    '@/src/services/identityImages': { clearPreparedIdentityImages() {}, prepareIdentityUpload: async uri => ({ uri, width: 800, height: 600, mimeType: 'image/jpeg' }) },
    '@/src/services/identityUpload': { postIdentityMultipart: async (...args) => { calls.push(['IDENTITY', ...args]); return identityResponse ?? { data: { success: true } }; } },
    '@/src/services/faceVerify': { uploadFaceVerification: async (...args) => { faceUploads.push(args); return { ok: false }; } },
    '../../assets/oro-site-logo-transparent.png': 1, '../../assets/welcome-hero-mayon.png': 2,
  }, { FormData: Multipart, setInterval, clearInterval, Error });
  const exports = load('src/screens/' + screen + '.tsx');
  const Screen = exports[screen] ?? exports.default;
  await act(async () => { view = create(React.createElement(Screen, { navigation, route: { params: screen === 'FaceVerificationScreen' ? { flow: 'registration' } : {} } })); });
  return { load, calls, routes, alerts, authenticated, photos, faceUploads, pickerCalls, get root() { return view.root; },
    text: () => text(view.root),
    async press(label) { await act(async () => { void view.root.findByProps({ accessibilityLabel: label }).props.onPress(); }); },
    async enter(label, value) { await act(async () => view.root.findByProps({ accessibilityLabel: label }).props.onChangeText(value)); },
    close: () => act(async () => view.unmount()),
  };
}

test('ordinary complaint gallery uses the system picker even without broad library permission; cancellation keeps the form', async () => {
  for (const cancelPhoto of [false,true]) {
    const h = await setup('ComplaintScreen',{denyLibraryPermission:true,cancelPhoto});
    await h.enter('Describe the issue','Fictional concern retained after the picker');
    await h.press('Choose photo from gallery');
    assert.equal(h.pickerCalls.permissions,0);
    assert.equal(h.pickerCalls.launches,1);
    assert.equal(h.root.findAllByProps({accessibilityLabel:'Remove photo'}).length,cancelPhoto?0:1);
    assert.match(h.text(),/Photo \(Optional\)/);
    assert.equal(h.root.findByProps({accessibilityLabel:'Continue'}).props.disabled,false);
    assert.equal(h.calls.filter(row=>row[0]==='POST').length,0);
    await h.close();
  }
});

test('business document review retains all required information and exact server purpose payload', async () => {
  const h = await setup('RequestDocumentScreen');
  await h.press('Purpose, not selected'); await h.press('Synthetic server business purpose');
  for (const field of ['Business Name', 'Business Location', 'Owner / Manager', 'Postal Address']) await h.enter(field, 'Synthetic ' + field);
  await h.press('Continue');
  for (const field of ['Business Name', 'Business Location', 'Owner / Manager', 'Postal Address']) assert.ok(h.text().includes('Synthetic ' + field));
  assert.equal(h.root.findAllByProps({ accessibilityLabel: 'Barangay Certification' }).length, 0);
  await h.press('Submit Request');
  const call = h.calls.find(row => row[1] === '/document/create');
  assert.equal(call[2].purpose_code, 'synthetic_business'); assert.equal(call[2].purpose, undefined);
  assert.equal(call[2].business_name, 'Synthetic Business Name'); assert.equal(call[2].application_type, 'new');
  assert.equal(call[2].user_id, 101); assert.ok(call[2].request_key);
  assert.match(h.text(), /Request Submitted/);
  assert.equal(h.root.findAllByProps({ accessibilityLabel: 'Barangay Business Clearance' }).length, 0);
  await h.close();
});

test('custom purposes stay gated and document changes clear the previous purpose', async () => {
  const h = await setup('RequestDocumentScreen');
  await h.press('Barangay Certification'); await h.press('Purpose, not selected'); await h.press('Other (Specify)');
  assert.equal(h.root.findByProps({ accessibilityLabel: 'Continue' }).props.disabled, true);
  await h.enter('Specify purpose', 'Synthetic custom purpose');
  assert.equal(h.root.findByProps({ accessibilityLabel: 'Continue' }).props.disabled, false);
  await h.press('Barangay Business Clearance');
  assert.equal(h.root.findByProps({ accessibilityLabel: 'Continue' }).props.disabled, true);
  assert.ok(h.root.findAllByProps({ accessibilityLabel: 'Purpose, not selected' }).length > 0);
  await h.close();
});

test('appointment review keeps official ID and preferred date while only the backend assigns time', async () => {
  const h = await setup('AppointmentScreen');
  await h.press('Choose appointment official');
  const choice = h.root.findAllByType('Pressable').find(node => node.props.accessibilityRole === 'radio');
  assert.ok(flat(choice.props.style).minHeight >= 48);
  await act(async () => choice.props.onPress());
  await h.enter('Reason for visit', 'Synthetic reason');
  const picker = h.root.findByType(h.load('src/components/services/DatePickerModal.tsx').DatePickerModal);
  await act(async () => picker.props.onSelect(date));
  await h.press('Continue');
  assert.match(h.text(), /To be assigned automatically/);
  assert.match(h.text(), /Synthetic Official/);
  await h.press('Submit Appointment');
  const call = h.calls.find(row => row[1] === '/appointment/create');
  assert.equal(call[2].date, date); assert.equal(call[2].official_id, 3); assert.equal(call[2].reason, 'Synthetic reason');
  assert.equal(call[2].start_time, undefined); assert.equal(call[2].end_time, undefined);
  assert.match(h.text(), /Appointment Confirmed/);
  await h.close();
});

test('appointment UI cannot continue after a failed availability response', async () => {
  const h = await setup('AppointmentScreen', { get: async url => url === '/appointment/officials' ? { data: { success: true, data: { officials: [official] } } } : { data: { success: false, message: 'Synthetic availability unavailable.' } } });
  await h.press('Choose appointment official');
  await act(async () => h.root.findAllByType('Pressable').find(node => node.props.accessibilityRole === 'radio').props.onPress());
  await h.enter('Reason for visit', 'Synthetic reason');
  await act(async () => h.root.findByType(h.load('src/components/services/DatePickerModal.tsx').DatePickerModal).props.onSelect(date));
  assert.equal(h.root.findByProps({ accessibilityLabel: 'Continue' }).props.disabled, true);
  assert.match(h.text(), /Synthetic availability unavailable/);
  assert.equal(h.calls.filter(row => row[0] === 'POST').length, 0);
  await h.close();
});

test('complaint gallery prepares JPEG, previews it, and submits the existing multipart fields', async () => {
  const h = await setup('ComplaintScreen');
  await h.press('Noise'); await h.enter('Describe the issue', 'Synthetic issue'); await h.press('Choose photo from gallery');
  assert.ok(h.root.findAllByType('Image').some(image => image.props.accessibilityLabel === 'Selected complaint photo' && image.props.resizeMode === 'contain'));
  await h.press('Continue'); assert.match(h.text(), /Review Complaint/);
  await h.press('Submit Complaint');
  const fields = Object.fromEntries(h.calls.find(row => row[1] === '/complaint/create')[2].fields);
  assert.equal(fields.user_id, '101'); assert.equal(fields.category, 'Noise'); assert.equal(fields.complaint_text, 'Synthetic issue');
  assert.equal(fields.image.type, 'image/jpeg'); assert.equal(fields.image.name, 'complaint-evidence.jpg'); assert.ok(fields.request_key);
  assert.match(h.text(), /Complaint Received/); await h.close();
});

test('complaint photo removal and camera destination remain available', async () => {
  const h = await setup('ComplaintScreen');
  await h.press('Take photo with camera');
  assert.equal(JSON.stringify(h.routes[0]), JSON.stringify(['Camera', { returnTo: 'Complaint', complaintUserId: 101 }]));
  await h.press('Choose photo from gallery'); await h.press('Remove photo');
  assert.equal(h.root.findAllByProps({ accessibilityLabel: 'Remove photo' }).length, 0);
  assert.match(h.text(), /5 MiB/); await h.close();
});
test('complaint optional subject is reviewed and receipt is explicitly not allegation validation',async()=>{
 const h=await setup('ComplaintScreen');await h.enter('Subject (optional)','FICTIONAL subject');await h.enter('Describe the issue','SYNTHETIC issue');await h.press('Continue');assert.match(h.text(),/FICTIONAL subject/);await h.press('Submit Complaint');const body=Object.fromEntries(h.calls.find(r=>r[1]==='/complaint/create')[2].fields);assert.equal(body.subject,'FICTIONAL subject');assert.match(h.text(),/Complaint Received/);assert.match(h.text(),/C-00000007/);assert.match(h.text(),/does not validate allegations/);await h.close();
});
test('old pending-only response cannot masquerade as confirmed automatic receipt',async()=>{
 const h=await setup('ComplaintScreen',{post:async()=>({data:{success:true,data:{complaint:{id:7,user_id:101,category:'Noise',complaint_text:'Synthetic',image:null,status:'pending',response:null,revision:'a'.repeat(64)}}}})});await h.enter('Describe the issue','Synthetic');await h.press('Continue');await h.press('Submit Complaint');assert.doesNotMatch(h.text(),/Complaint Received/);assert.ok(h.alerts.length);await h.close();
});

test('an oversized JPEG remains rejected before complaint submission', async () => {
  const h = await setup('ComplaintScreen', { photoBytes: 6 * 1024 * 1024 });
  await h.press('Choose photo from gallery');
  assert.ok(h.alerts.some(args => String(args[1]).includes('5 MiB')));
  assert.equal(h.root.findAllByProps({ accessibilityLabel: 'Remove photo' }).length, 0);
  assert.equal(h.calls.filter(row => row[0] === 'POST').length, 0); await h.close();
});

test('login preserves validation, password visibility, POST payload and authenticated transition', async () => {
  const h = await setup('LoginScreen', { guest: true });
  await h.press('Sign In'); assert.equal(h.calls.length, 0); assert.ok(h.alerts.length > 0);
  await h.enter('Email address', ' synthetic@example.invalid '); await h.enter('Password', 'Synthetic-password');
  await h.press('Show password'); assert.equal(h.root.findByProps({ accessibilityLabel: 'Password' }).props.secureTextEntry, false);
  await h.press('Sign In');
  assert.equal(JSON.stringify(h.calls[0].slice(0, 3)), JSON.stringify(['POST', '/login', { email: 'synthetic@example.invalid', password: 'Synthetic-password' }]));
  assert.equal(h.authenticated.length, 1);
  await h.close();
});

test('login announces loading and preserves server failure handling', async () => {
  const pending = deferred(); const h = await setup('LoginScreen', { guest: true, post: () => pending.promise });
  await h.enter('Email address', 'synthetic@example.invalid'); await h.enter('Password', 'Synthetic-password'); await h.press('Sign In');
  assert.match(h.text(), /Signing in/); assert.equal(h.root.findByProps({ accessibilityLabel: 'Sign In' }).props.accessibilityState.busy, true);
  await act(async () => pending.resolve({ data: { success: false, message: 'Synthetic login failure.' } }));
  assert.ok(h.alerts.some(args => args[1] === 'Synthetic login failure.')); assert.equal(h.authenticated.length, 0); await h.close();
});

test('registration preserves Account-ID-Face-Review, optional names and email proof before review', async () => {
  const h = await setup('RegisterScreen', { guest: true, hasIdentity: true });
  assert.equal(h.root.findByProps({ accessibilityLabel: 'Middle name (optional)' }).props.value, '');
  for (const [label, value] of [['First name (required)', 'Synthetic'], ['Last name (required)', 'Resident'], ['Mobile number', '09170000000'], ['Email address', 'synthetic@example.invalid'], ['Password', 'Synthetic!Pass12'], ['Confirm password', 'Synthetic!Pass12']]) await h.enter(label, value);
  await h.press('Continue to Step 2'); assert.match(h.text(), /verify your email address again/);
  await h.press('Send email verification code'); await h.enter('Email verification code', '123456'); await h.press('Verify email code');
  await h.press('Continue to Step 2');
  assert.match(h.text(), /does not automatically approve your account/);
  await h.press('Continue to Face Verification'); assert.match(h.text(), /Face photo captured/);
  await h.press('Continue to Review'); assert.match(h.text(), /Review Your Information/);
  assert.match(h.text(), /Synthetic Resident/);
  assert.equal(h.root.findByProps({ accessibilityLabel: 'Submit Registration' }).props.disabled, true);
  await h.press('I confirm that the information above is correct'); await h.press('Submit Registration');
  assert.match(h.text(), /Submit registration\?/);
  const modal = h.root.findAllByType('Modal').find(node => text(node).includes('Submit registration?'));
  assert.ok(modal.findAllByType('ScrollView').length > 0);
  assert.equal(h.calls.filter(row => row[0] === 'IDENTITY').length, 0);
  await h.close();
});

test('email edits invalidate registration proof without resetting unrelated form data', async () => {
  const h = await setup('RegisterScreen', { guest: true });
  await h.enter('First name (required)', 'Synthetic'); await h.enter('Email address', 'synthetic@example.invalid');
  await h.press('Send email verification code'); await h.enter('Email verification code', '123456'); await h.press('Verify email code');
  assert.match(h.text(), /Email verified/);
  await h.enter('Email address', 'changed@example.invalid');
  assert.doesNotMatch(h.text(), /Email verified/);
  assert.equal(h.root.findByProps({ accessibilityLabel: 'First name (required)' }).props.value, 'Synthetic');
  await h.close();
});

test('registration face capture stays local until reviewed and does not call verification upload', async () => {
  const h = await setup('FaceVerificationScreen', { guest: true });
  assert.ok(h.root.findAllByType('ScrollView').length > 0);
  await act(async () => h.root.findByType('Camera').props.onCameraReady());
  await h.press('Take photo'); assert.match(h.text(), /Review your face photo/);
  assert.equal(h.faceUploads.length, 0); assert.equal(h.photos.length, 0);
  assert.ok(h.root.findAllByType('Pressable').some(node => text(node).includes('Use This Photo') || text(node).includes('Use this photo')));
  await h.close();
});

test('camera-permission instructions remain scrollable and do not claim automatic identity approval', async () => {
  const h = await setup('FaceVerificationScreen', { guest: true, cameraGranted: false });
  assert.ok(h.root.findAllByType('ScrollView').length > 0);
  assert.match(h.text(), /barangay staff review/);
  const button = h.root.findByProps({ accessibilityLabel: 'Allow camera access' });
  assert.ok(flat(button.props.style({ pressed: false })).minHeight >= 48);
  await h.close();
});

test('shared stepper adapts to large text and shared form shell preserves keyboard and inset clearance', async () => {
  const h = await setup('ComplaintScreen');
  const step = h.root.findByProps({ accessibilityRole: 'progressbar' });
  assert.match(step.props.accessibilityLabel, /Step 1 of 3/);
  assert.ok(step.findAllByType('Text').every(node => node.props.numberOfLines === undefined));
  const scroll = h.root.findByType('ScrollView');
  assert.equal(scroll.props.keyboardShouldPersistTaps, 'handled');
  assert.equal(scroll.props.keyboardDismissMode, 'on-drag');
  assert.ok(flat(scroll.props.contentContainerStyle).paddingBottom >= 58);
  assert.equal(h.root.findByType('KeyboardAvoidingView').props.behavior, undefined);
  await h.close();
});

test('date picker preserves 48dp controls, canonical dates and cancellation on narrow/large text', async () => {
  const h = await setup('AppointmentScreen'); let view; const selected = [], closed = [];
  const { DatePickerModal } = h.load('src/components/services/DatePickerModal.tsx');
  const element = (visible, selectedYmd = date) => React.createElement(DatePickerModal, { visible, selectedYmd, onSelect: value => selected.push(value), onClose: () => closed.push(true) });
  await act(async () => { view = create(element(true)); });
  const days = view.root.findAllByType('Pressable').filter(node => node.props.accessibilityState?.selected !== undefined);
  assert.ok(days.length >= 28);
  assert.ok(days.every(node => flat(node.props.style).minHeight >= 48 && flat(node.props.style).width === '100%'));
  assert.ok(days.filter(node => String(node.props.accessibilityLabel).includes('closed on Sundays')).every(node => node.props.disabled));
  const chosen = days.find(node => !node.props.disabled && !node.props.accessibilityState.selected);
  await act(async () => chosen.props.onPress());
  await act(async () => view.root.findByProps({ accessibilityLabel: 'Cancel date selection' }).props.onPress());
  assert.equal(selected.length, 0);
  await act(async () => view.update(element(false))); await act(async () => view.update(element(true)));
  await act(async () => view.root.findByProps({ accessibilityLabel: 'Confirm date' }).props.onPress());
  assert.equal(selected[0], date);
  assert.ok(view.root.findAllByType('ScrollView').length > 0);
  await act(async () => view.unmount()); await h.close();
});

test('calendar uses backend closure reasons at five phone widths and three font scales without a full-page date list',async()=>{
 for(const width of [320,360,375,390,412])for(const fontScale of [1,1.5,2]){
  const month='2099-02',statuses=['available','blocked','no_slots','closed','holiday','unconfigured'];
  const h=await setup('ComplaintScreen',{width,fontScale,get:async(url)=>{
   assert.equal(url,'/appointment/availability');
   return {data:{success:true,data:{month,timezone:'Asia/Manila',days:Array.from({length:28},(_,i)=>({date:month+'-'+String(i+1).padStart(2,'0'),available:i%statuses.length===0,status:statuses[i%statuses.length]}))}}};
  }});let view;
  try{
   const selected=[],{DatePickerModal}=h.load('src/components/services/DatePickerModal.tsx');
   await act(async()=>{view=create(React.createElement(DatePickerModal,{visible:true,selectedYmd:month+'-01',onSelect:v=>selected.push(v),onClose(){}}));});
   const days=view.root.findAllByType('Pressable').filter(n=>n.props.accessibilityState?.selected!==undefined);
   assert.equal(days.length,28);assert.ok(days.every(n=>flat(n.props.style).minHeight>=Math.max(48,21*fontScale+16)));
   assert.ok(days.some(n=>n.props.accessibilityLabel.endsWith('Blocked date')&&n.props.disabled));
   assert.ok(days.some(n=>n.props.accessibilityLabel.endsWith('No slots for this selection')&&n.props.disabled));
   assert.ok(view.root.findAllByType('ScrollView').some(n=>n.props.horizontal===true&&n.props.contentContainerStyle.width>=336));
   await act(async()=>view.root.findByProps({accessibilityLabel:'Confirm date'}).props.onPress());assert.deepEqual(selected,[month+'-01']);
  }finally{if(view)await act(async()=>view.unmount());await h.close();}
 }
});

test('unconfigured document catalogue blocks progression before collecting a complete request',async()=>{
 const h=await setup('RequestDocumentScreen',{get:async()=>({data:{success:true,data:{document_types:documents.map(d=>({...d,policy:{configured:false},fee:null}))}}})});
 try{
  await h.press('Barangay Business Clearance');
  assert.match(h.text(),/not configured|requirements|unavailable/i);
  const next=h.root.findAllByType('Pressable').find(n=>text(n).includes('Continue'));
  assert.ok(next?.props.disabled);assert.equal(h.calls.filter(r=>r[0]==='POST').length,0);
 }finally{await h.close();}
});

test('registration status remains a read-only manual-review view', async () => {
  const h = await setup('RegistrationStatusScreen');
  assert.match(h.text(), /Verification pending/); assert.match(h.text(), /Synthetic manual review pending/);
  assert.equal(h.authenticated.length, 0); assert.equal(h.calls.filter(row => row[0] !== 'GET').length, 0);
  await h.close();
});

test('a status-only login cannot enter resident services and clears the password before status navigation', async () => {
  const h = await setup('LoginScreen', { guest: true, post: async () => {
    const failure = new Error('Synthetic status-only response.');
    failure.isAxiosError = true;
    failure.response = { status: 403, data: { success: false, data: { status_only: true } } };
    throw failure;
  } });
  await h.enter('Email address', 'synthetic@example.invalid'); await h.enter('Password', 'Synthetic-password'); await h.press('Sign In');
  assert.equal(h.authenticated.length, 0);
  assert.equal(h.routes[0][0], 'RegistrationStatus');
  assert.equal(h.root.findByProps({ accessibilityLabel: 'Password' }).props.value, '');
  await h.close();
});

test('ID extraction remains an explicit reviewed action with the existing guest endpoint and metadata', async () => {
  const h = await setup('OcrUploadScreen', { guest: true, identityResponse: { data: {
    success: true, data: { full_name: 'Synthetic Resident', address: 'Synthetic address', birthdate: '2000-01-01', id_number: 'SYNTHETIC' },
    document_validation: { outcome: 'content_recognized', recognized_type: 'national_id', authenticity_verified: false }, confidence: 'high',
  } } });
  await h.press('Choose from gallery');
  assert.equal(h.calls.filter(row => row[0] === 'IDENTITY').length, 0);
  await h.press('Extract ID details');
  const call = h.calls.find(row => row[0] === 'IDENTITY');
  assert.equal(call[1], '/ocr/register-extract-id'); assert.equal(call[2].id_type, 'national_id');
  assert.match(h.text(), /Synthetic Resident/);
  assert.doesNotMatch(h.text(), /Identity verified|Account approved/);
  const use = h.root.findAllByType('Pressable').find(node => text(node).includes('Use This Data'));
  assert.ok(use); await act(async () => { void use.props.onPress(); });
  assert.equal(h.routes.at(-1)[0], 'Register');
  assert.equal(h.routes.at(-1)[1].ocrAutofill.id_type, 'national_id');
  await h.close();
});

test('wide calendar keeps full-cell grid controls, disables past dates, and never fabricates time slots', async () => {
  const h = await setup('AppointmentScreen', { width: 480, fontScale: 1 }); let view;
  const { DatePickerModal } = h.load('src/components/services/DatePickerModal.tsx');
  await act(async () => { view = create(React.createElement(DatePickerModal, { visible: true, selectedYmd: '', onSelect() {}, onClose() {} })); });
  const days = view.root.findAllByType('Pressable').filter(node => node.props.accessibilityState?.selected !== undefined);
  assert.ok(days.every(node => flat(node.props.style).width === '100%' && flat(node.props.style).minHeight >= 48));
  if (new Date().getDate() > 1) assert.equal(days[0].props.disabled, true);
  assert.doesNotMatch(text(view.root), /\d+ slots|\d+:\d+ AM|\d+:\d+ PM/);
  assert.equal(h.calls.filter(row => row[1] === '/appointment/availability').length, 1);
  assert.ok(h.calls.find(row => row[1] === '/appointment/availability')[2].params.month);
  await act(async () => view.unmount()); await h.close();
});
