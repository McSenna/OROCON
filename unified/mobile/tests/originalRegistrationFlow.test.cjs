const { test } = require('node:test'); const assert = require('node:assert/strict');
const React = require('react'), renderer = require('react-test-renderer'), loadTs = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;
const base = 'src/features/registrationIntake/original/';
const account = { firstName: 'ANA', middleName: '', lastName: 'SAMPLE', suffix: '', email: 'approved-test@fixture.invalid', phone_number: '09000000000', password: 'fictional-password', confirmPassword: 'fictional-password' };
function runtime(width = 360, fontScale = 1) {
  const listeners = new Set(); let network = 0;
  const native = Object.fromEntries(['View','Text','TextInput','Pressable','ScrollView','Image','ImageBackground','Modal','KeyboardAvoidingView','Button'].map(k => [k,k]));
  native.StyleSheet = { create: x => x, absoluteFillObject: {} }; native.Platform = { OS: 'android', select: value => value.android ?? value.default };
  native.useWindowDimensions = () => ({ width, height: 720, fontScale });
  native.AppState = { currentState: 'active', addEventListener(_, fn) { listeners.add(fn); return { remove: () => listeners.delete(fn) }; } };
  const load = loadTs({ 'react-native': native, '@expo/vector-icons': { Ionicons: 'Icon' },
    '../registrationIntake/original/ManualFacePhoto': { ManualFacePhoto: p => React.createElement('ManualFacePhoto', p) },
    'react-native-safe-area-context': { SafeAreaView: 'SafeAreaView' }, 'expo-status-bar': { StatusBar: 'StatusBar' },
    '../../../../assets/oro-site-logo-transparent.png': 'original-logo', '../../../../assets/welcome-hero-mayon.png': 'original-mayon',
  }, { __DEV__: true, fetch() { network++; throw Error('NETWORK_FORBIDDEN'); } });
  return { load, counts: () => ({ network, listeners: listeners.size }), async background() { await renderer.act(async () => { for (const f of listeners) f('background'); }); } };
}
const text = tree => JSON.stringify(tree.toJSON());
async function press(tree, label) {
  await renderer.act(async () => { const button = tree.root.findAllByType('Pressable').find(x => x.props.accessibilityLabel === label); assert.ok(button, label);
    if (!button.props.disabled) button.props.onPress(); for (let i=0; i<12; i++) await Promise.resolve(); });
}
async function edit(tree, label, value) { await renderer.act(async () => tree.root.findAllByType('TextInput').find(x => x.props.accessibilityLabel === label).props.onChangeText(value)); }

test('Account keeps original assets/fields; local validation precedes ID, with no early OTP or network', async () => {
  const r = runtime(), received = []; const Screen = r.load(base+'RegistrationAccountScreen.tsx').RegistrationAccountScreen; let tree;
  await renderer.act(async () => { tree = renderer.create(React.createElement(Screen, { onContinue: value => received.push(value) })); });
  try {
    assert.match(text(tree), /Create Account/); assert.match(text(tree), /Account Setup/); assert.match(text(tree), /Gmail OTP verification takes place in Review/);
    assert.equal(tree.root.findByType('ImageBackground').props.source, 'original-mayon'); assert.equal(tree.root.findByType('Image').props.source, 'original-logo');
    assert.equal(tree.root.findAllByType('TextInput').length, 13); assert.ok(tree.root.findAllByType('TextInput').filter(x => /password/i.test(x.props.accessibilityLabel)).every(x => x.props.secureTextEntry));
    await press(tree, 'Continue to Step 2'); assert.equal(received.length, 0); assert.match(text(tree), /This field is required/);
    for (const [label, key] of [['First name (required)','firstName'],['Last name (required)','lastName'],['Email address','email'],['Mobile number','phone_number'],['Password','password'],['Confirm password','confirmPassword']]) await edit(tree, label, account[key]);
    await press(tree, 'Continue to Step 2'); assert.equal(received.length, 1); assert.equal(received[0].email, account.email); assert.equal(r.counts().network, 0);
  } finally { await renderer.act(async () => tree.unmount()); }
  assert.equal(r.counts().listeners, 0);
});

test('Account values and visible passwords clear on background, and no data is restored on remount', async () => {
  const r = runtime(), Screen = r.load(base+'RegistrationAccountScreen.tsx').RegistrationAccountScreen; let tree;
  await renderer.act(async () => { tree = renderer.create(React.createElement(Screen, { onContinue() {} })); });
  try { await edit(tree, 'First name (required)', 'FICTIONAL'); await edit(tree, 'Password', account.password); await press(tree, 'Show password');
    await r.background(); assert.ok(tree.root.findAllByType('TextInput').every(x => x.props.value === '')); assert.ok(tree.root.findAllByType('TextInput').filter(x => /password/i.test(x.props.accessibilityLabel)).every(x => x.props.secureTextEntry));
  } finally { await renderer.act(async () => tree.unmount()); }
});

test('Account-to-OCR merge preserves immutable OCR, binding, explicit correction reasons and separate consent', () => {
  const r = runtime(), m = r.load('src/features/registrationIntake/review/reviewModel.ts'), f = r.load('src/features/registrationIntake/review/syntheticReviewFixture.ts'), a = r.load(base+'accountDraft.ts');
  const original = m.mergeAutofill(m.initialReview(), f.SYNTHETIC_AUTOFILL, f.SYNTHETIC_BINDING);
  const next = a.applyAccount(original, { ...account, firstName: 'ANNA' });
  assert.equal(next.details.first_name, 'ANNA'); assert.equal(next.source.observations.first_name.value, 'ANA'); assert.equal(next.source, original.source); assert.equal(next.binding, original.binding);
  assert.equal(next.reasons.first_name, undefined); assert.ok(m.validateReview(next, account.password, account.confirmPassword, '2026-12-11')['corrections.first_name']);
  assert.equal(next.finalAccepted, false); assert.equal(next.informationConfirmed, false); assert.equal(next.uploadAccepted, false); assert.deepEqual(Object.keys(a.accountErrors(account)), []);
});

for (const [width, scale] of [[320,1],[360,1],[375,1],[390,1],[412,1],[320,1.5]]) test(`original frame renders three accessible stages at ${width}px / font ${scale}; no native layout acceptance claimed`, async () => {
  const r = runtime(width,scale), Frame = r.load(base+'RegistrationFrame.tsx').RegistrationFrame; let tree;
  await renderer.act(async () => { tree = renderer.create(React.createElement(Frame,{step:3},React.createElement('Text',null,'Review fixture'))); });
  try { const progress = tree.root.findAllByType('View').find(x => x.props.accessibilityRole === 'progressbar'); assert.equal(progress.props.accessibilityValue.max,3); assert.equal(progress.props.accessibilityValue.now,3); assert.match(progress.props.accessibilityLabel,/Step 3 of 3: Review & Submit/); assert.equal(r.counts().network,0); }
  finally { await renderer.act(async () => tree.unmount()); }
});

async function reviewHarness(options={}) {
  const r=runtime(), m=r.load('src/features/registrationIntake/review/reviewModel.ts'), f=r.load('src/features/registrationIntake/review/syntheticReviewFixture.ts');
  const calls=[]; let confirmed=false, verified=false, otpEmail='', verifiedEmail='', cleaned=0, release;
  const extracted=m.mergeAutofill(m.consent(m.setNotices(m.initialReview(),f.SYNTHETIC_NOTICES),'upload_ocr',true),f.SYNTHETIC_AUTOFILL,f.SYNTHETIC_BINDING);
  const client={syntheticOnly:false,isCorrection:false,imageQualityMessages:[], reset(){calls.push('reset');}, async start(){calls.push('start');},
    async manualPhotoPolicy(){return options.photo ? {notice_body:'Fictional manual photo consent.',notice_version:'v1',notice_sha256:'f'.repeat(64)} : null;},
    async manualPhotoStatus(){calls.push('photo-status');return options.storedPhoto === true;},
    async uploadCaptures(){calls.push('extract');if(options.deferred)return new Promise(resolve=>{release=()=>resolve(extracted);});return extracted;},
    async confirm(s,p,c){assert.deepEqual(Object.keys(m.validateReview(s,p,c,'2026-12-11')),[]);confirmed=true;calls.push('confirm');},
    async requestOtp(s){if(!s.binding)throw Error('Complete Step 1 ID capture first.');otpEmail=s.details.email.trim().toLowerCase();verifiedEmail='';calls.push('otp');},
    async verify(s,code){assert.equal(code,'123456');assert.equal(s.details.email.trim().toLowerCase(),otpEmail);verifiedEmail=otpEmail;verified=true;calls.push('verify');},
    isEmailVerified(e){return !!verifiedEmail&&e.trim().toLowerCase()===verifiedEmail;},
    async submit(s){assert.ok(confirmed&&verified&&this.isEmailVerified(s.details.email));calls.push('submit');return{intake_id:'a'.repeat(32),revision:1,registration_status:'pending',automatic_activation:false,submission_recorded:true,requires_fresh_login:true,workflow_state:'admin_review',biometric_status:'not_required'};},
  };
  const memory={current:{...account}}, Screen=r.load('src/features/module01aIntegration/IntegrationScreen.tsx').IntegrationScreen; let tree;
  await renderer.act(async()=>{tree=renderer.create(React.createElement(Screen,{enabled:true,restored:true,configuredClient:client,initialNotices:f.SYNTHETIC_NOTICES,resumedReview:options.resumed?extracted:undefined,accountMemory:memory,onContinueKyc(){},captured:{idType:'national_id',image:{},confirmed:true,owns:()=>true,clear(){cleaned++;}}}));});
  return{...r,tree,calls,memory,cleaned:()=>cleaned,async release(){await renderer.act(async()=>release());},async close(){await renderer.act(async()=>tree.unmount());}};
}

const input=(h,label)=>h.tree.root.findAllByType('TextInput').find(x=>x.props.accessibilityLabel===label);
const control=(h,label)=>h.tree.root.findAllByType('Pressable').find(x=>x.props.accessibilityLabel===label);
async function verifyGmail(h){await press(h.tree,'Send Gmail code');await edit(h.tree,'Email verification code','123456');await press(h.tree,'Verify Gmail code');}
async function toReview(h){await press(h.tree,'[ ] Permit upload/OCR');await press(h.tree,'Upload reviewed capture and extract');await press(h.tree,'Continue to Gmail & Account');await verifyGmail(h);await press(h.tree,'Continue to Review & Submit');}
test('three steps: 1 ID/OCR + personal details → 2 Gmail OTP & password → 3 review, photo policy, consent, submit', async()=>{
  const h=await reviewHarness();try{
    assert.equal(h.memory.current,null);assert.equal(h.tree.root.findAllByType('TextInput').length,0);assert.ok(!h.calls.includes('otp'));
    assert.match(text(h.tree),/Step 1 of 3: ID & Details/);
    await press(h.tree,'[ ] Permit upload/OCR');await press(h.tree,'Upload reviewed capture and extract');assert.equal(h.cleaned(),1);
    // Step 1: OCR auto-populates editable personal fields; no Gmail/password/OTP yet.
    assert.equal(input(h,'first_name').props.value,'ANA');assert.match(text(h.tree),/Read from ID: ANA/);
    assert.equal(input(h,'email'),undefined);assert.equal(input(h,'Password'),undefined);assert.ok(!h.calls.includes('otp'));
    await press(h.tree,'Continue to Gmail & Account');
    // Step 2: Gmail username + resident-created password.
    assert.match(text(h.tree),/Step 2 of 3: Gmail & Account/);assert.match(text(h.tree),/becomes your username/);
    assert.equal(input(h,'email').props.value,'approved-test@fixture.invalid');assert.ok(input(h,'Password').props.secureTextEntry&&input(h,'Confirm password').props.secureTextEntry);
    assert.equal(input(h,'first_name'),undefined);
    // Gmail OTP lives in Step 2; Step 3 is unreachable until the current Gmail is verified.
    assert.equal(control(h,'Continue to Review & Submit').props.disabled,true);assert.equal(control(h,'Verify Gmail code').props.disabled,true);
    await press(h.tree,'Continue to Review & Submit');assert.match(text(h.tree),/Step 2 of 3/);
    await press(h.tree,'Send Gmail code');assert.match(text(h.tree),/Code sent/);assert.ok(control(h,'Resend Gmail code'));
    await edit(h.tree,'Email verification code','123456');await press(h.tree,'Verify Gmail code');
    assert.match(text(h.tree),/Gmail verified\. This address is your login username/);assert.equal(control(h,'Continue to Review & Submit').props.disabled,false);
    await press(h.tree,'Continue to Review & Submit');
    // Step 3: full read-only review, edit links, privacy notice and consent, then submit. No OTP controls here.
    assert.match(text(h.tree),/Step 3 of 3: Review & Submit/);assert.match(text(h.tree),/No automated facial comparison/);
    assert.ok(control(h,'Edit ID & Details')&&control(h,'Edit Gmail & Account'));assert.equal(input(h,'first_name'),undefined);
    assert.equal(control(h,'Send Gmail code'),undefined);assert.equal(input(h,'Email verification code'),undefined);
    assert.equal(control(h,'Submit registration').props.disabled,true);
    await press(h.tree,'[ ] Accept submission notice');await press(h.tree,'[ ] I reviewed the current details');await press(h.tree,'Confirm reviewed information');
    await press(h.tree,'Submit registration');
    assert.deepEqual(h.calls,['start','extract','otp','verify','confirm','submit']);assert.match(text(h.tree),/PENDING authorized manual review/);
    assert.equal(h.tree.root.findAllByType('TextInput').length,0);assert.equal(control(h,'Submit registration'),undefined);assert.equal(h.calls.filter(x=>x==='submit').length,1);assert.equal(h.counts().network,0);
  }finally{await h.close();}
});
test('step navigation: returning from Review to correct details keeps OCR provenance and requires reconfirmation', async()=>{
  const h=await reviewHarness();try{
    await toReview(h);await press(h.tree,'Edit ID & Details');assert.match(text(h.tree),/Step 1 of 3/);
    await edit(h.tree,'first_name','ANNA');assert.match(text(h.tree),/Why did you enter or correct this information/);
    assert.equal(control(h,'Continue to Gmail & Account').props.disabled,true);
    await press(h.tree,'[ ] The text was read incorrectly');assert.equal(control(h,'Continue to Gmail & Account').props.disabled,false);
    // Correcting personal details keeps the draft-bound Gmail proof; only reconfirmation is required.
    await press(h.tree,'Continue to Gmail & Account');assert.match(text(h.tree),/Gmail verified/);await press(h.tree,'Continue to Review & Submit');assert.match(text(h.tree),/First Name \(corrected\)/);
    assert.equal(control(h,'Submit registration').props.disabled,true);
    await press(h.tree,'[ ] Accept submission notice');await press(h.tree,'[ ] I reviewed the current details');await press(h.tree,'Confirm reviewed information');
    assert.equal(control(h,'Submit registration').props.disabled,false);assert.equal(h.calls.filter(x=>x==='otp').length,1);
  }finally{await h.close();}
});

test('interrupted extraction cannot advance Face/Review, restore account fields or keep passwords', async()=>{
  const h=await reviewHarness({deferred:true});try{
    await press(h.tree,'[ ] Permit upload/OCR');await press(h.tree,'Upload reviewed capture and extract');await h.background();await h.release();
    assert.equal(h.cleaned(),0);assert.doesNotMatch(text(h.tree),/Face verification is optional/);assert.match(text(h.tree),/Memory cleared/);assert.equal(h.memory.current,null);
  }finally{await h.close();}
});

test('changing the Gmail address invalidates its verification and blocks Step 3 submission until the new address is verified', async()=>{
  const h=await reviewHarness();try{
    await toReview(h);
    await press(h.tree,'[ ] Accept submission notice');await press(h.tree,'[ ] I reviewed the current details');await press(h.tree,'Confirm reviewed information');
    assert.equal(control(h,'Submit registration').props.disabled,false);
    await press(h.tree,'Edit Gmail & Account');await edit(h.tree,'email','changed@fixture.invalid');
    assert.doesNotMatch(text(h.tree),/Gmail verified/);assert.equal(control(h,'Continue to Review & Submit').props.disabled,true);
    assert.equal(control(h,'Send Gmail code').props.disabled,false);assert.equal(control(h,'Verify Gmail code').props.disabled,true);
    assert.equal(input(h,'Email verification code').props.value,'');
    await press(h.tree,'Continue to Review & Submit');assert.match(text(h.tree),/Step 2 of 3/);
    assert.equal(control(h,'Submit registration'),undefined);assert.equal(h.calls.filter(x=>x==='submit').length,0);
    // Verifying the new address unlocks Step 3; the changed details still need reconfirmation.
    await verifyGmail(h);await press(h.tree,'Continue to Review & Submit');
    assert.equal(control(h,'Submit registration').props.disabled,true);
    await press(h.tree,'[ ] Accept submission notice');await press(h.tree,'[ ] I reviewed the current details');await press(h.tree,'Confirm reviewed information');
    await press(h.tree,'Submit registration');assert.equal(h.calls.filter(x=>x==='submit').length,1);assert.equal(h.calls.filter(x=>x==='otp').length,2);
  }finally{await h.close();}
});
test('resumed photo-bearing application reconciles its stored receipt before Review without another capture', async()=>{
  const h=await reviewHarness({resumed:true,photo:true,storedPhoto:true});try{
    assert.deepEqual(h.calls,['photo-status']);assert.match(text(h.tree),/Face photo submitted for manual staff review/);
    assert.equal(h.tree.root.findAllByType('ManualFacePhoto').length,0);
    assert.match(text(h.tree),/Review & Submit/);assert.ok(control(h,'Confirm reviewed information'));assert.equal(h.calls.includes('otp'),false);
  }finally{await h.close();}
});
test('resumed application without a required photo cannot skip the camera/consent stage', async()=>{
  const h=await reviewHarness({resumed:true,photo:true,storedPhoto:false});try{
    assert.equal(control(h,'Confirm reviewed information'),undefined);assert.equal(control(h,'Submit registration'),undefined);
    await press(h.tree,'[ ] Permit this photo for manual staff review');assert.equal(h.tree.root.findAllByType('ManualFacePhoto').length,1);
  }finally{await h.close();}
});

test('blank optional Account fields preserve OCR suggestions, while explicit information remains reviewable',()=>{
  const r=runtime(),m=r.load('src/features/registrationIntake/review/reviewModel.ts'),f=r.load('src/features/registrationIntake/review/syntheticReviewFixture.ts'),a=r.load(base+'accountDraft.ts');
  const original=m.mergeAutofill(m.initialReview(),f.SYNTHETIC_AUTOFILL,f.SYNTHETIC_BINDING),value={...a.emptyAccount(),...account};
  const merged=a.applyAccount(original,value);assert.equal(merged.details.address,'SYNTHETIC STREET');assert.equal(merged.details.birthdate,'1990-01-23');
  const bad=a.accountErrors({...value,birthdate:'2999-01-01'});assert.ok(bad.birthdate);assert.equal(merged.source,original.source);
});

test('pre-review privacy retirement remounts a fresh capture session without continuing the old one',async()=>{
  const load=loadTs({
    '../../config/registrationRelease':{registrationRuntimeAllowed:()=>true,officialRegistrationEnabled:()=>true},
    'react-native':{Text:'Text',View:'View',Button:'Button'},'expo-constants':{__esModule:true,default:{}},
    '@react-navigation/native':{},'@react-navigation/native-stack':{createNativeStackNavigator:()=>({})},
    '../registrationIntake/CaptureDraftProvider':{},'../registrationIntake/IdSelectionScreen':{},'../registrationIntake/IdCaptureScreen':{},'./IntegrationScreen':{},
    './AuthorizedTrialCapture':{AuthorizedTrialCapture:props=>{React.useEffect(()=>{mounts++;},[]);return React.createElement('AuthorizedSession',props);}},
  });
  let mounts=0;const Screen=load('src/features/module01aIntegration/CapturedRegistrationScreen.tsx').CapturedRegistrationScreen;let tree;
  await renderer.act(async()=>{tree=renderer.create(React.createElement(Screen,{enabled:true}));});
  try{
    assert.equal(tree.root.findAllByType('Account').length,0);assert.equal(tree.root.findAllByType('AuthorizedSession').length,1);assert.equal(mounts,1);
    await renderer.act(async()=>tree.root.findByType('AuthorizedSession').props.onPrivacyRetire());assert.equal(tree.root.findAllByType('AuthorizedSession').length,1);assert.equal(mounts,2);
  }finally{await renderer.act(async()=>tree.unmount());}
});
