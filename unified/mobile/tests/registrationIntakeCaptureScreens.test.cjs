const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const renderer = require('react-test-renderer');
const createLoader = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT = true;

async function harness(screen='IdCaptureScreen', options={}) {
  let flow, tree, listener, cameraCalls=0, pickerCalls=0, authCalls=0, removed=0, privacyRetirements=0;
  let granted=options.granted??true;const events=[], permissionCalls=[];
  const owned=new Set();let clearCalls=0,discards=0;
  const files={ failed:false,initialize(){if(options.initializeFail)throw Error('PRIVATE');},
    clear(){clearCalls++;owned.clear();},discard(uri){discards++;owned.delete(uri);},
    async prepare(uri,source){
      if(options.prepare)await options.prepare();
      if(options.prepareFail)throw Error('PRIVATE');
      const image={uri:'file:///cache/oroconnect-b1-synthetic/b1_'+'a'.repeat(24)+'_1.jpg',source,side:'front',bytes:3,width:100,height:80};
      owned.add(image.uri);return image;
    }};
  const native=Object.fromEntries(['ScrollView','Text','View','Image'].map(k=>[k,k]));
  native.StyleSheet={create:x=>x};native.useWindowDimensions=()=>({width:options.width??320,height:600});
  native.Platform={OS:'android',select:values=>values.android??values.default};
  native.AppState={currentState:'active',addEventListener(name,fn){listener=fn;return{remove(){removed++;}};}};
  const Camera=React.forwardRef(function Camera(props,ref){
    const ready=React.useRef(props.onCameraReady);
    React.useImperativeHandle(ref,()=>({takePictureAsync:async()=>{
      cameraCalls++;if(options.cameraFail)throw Error('PRIVATE');return{uri:'file:///cache/Camera/test.jpg'};
    }}));
    React.useEffect(()=>{ready.current();},[]);
    return React.createElement('Camera',props);
  });
  const navigation={navigate(name){events.push(name);},goBack(){events.push('BACK');},popToTop(){events.push('TOP');},
    addListener(){return()=>{};}};
  const load=createLoader({ ...require('./helpers/registrationPresentation.cjs'),
    'react-native':native,'react-native-safe-area-context':{SafeAreaView:'SafeAreaView'},
    'expo-file-system':{},'expo-image-manipulator':{},
    'expo-camera':{CameraView:Camera,useCameraPermissions:()=>[{granted,canAskAgain:options.canAskAgain??true},
      async()=>{permissionCalls.push(true);granted=options.grantOnRequest??false;return{granted};}]},
    'expo-image-picker':{launchImageLibraryAsync:async settings=>{
      pickerCalls++;assert.deepEqual(Array.from(settings.mediaTypes),['images']);
      assert.equal(settings.exif,false);assert.equal(settings.base64,false);
      if(options.waitForPicker)await options.waitForPicker();
      if(options.pickerFail)throw Error('PRIVATE gallery');
      return options.pickerCancel?{canceled:true}:{canceled:false,assets:[{uri:'content://picker/synthetic/1'}]};
    }},
    '@react-navigation/native':{useIsFocused:()=>true},
    '@/src/components/PrimaryButton':{PrimaryButton:props=>React.createElement('Button',props)},
  },{__DEV__:options.development??true,fetch(){authCalls++;throw Error('Network forbidden');}});
  const Provider=load('src/features/registrationIntake/CaptureDraftProvider.tsx');
  const Screen=load('src/features/registrationIntake/'+screen+'.tsx')[screen];
  function Probe(){flow=Provider.useCaptureDraft();return null;}
  const element=()=>React.createElement(Provider.CaptureDraftProvider,{files,onPrivacyRetire(){privacyRetirements++;}},
    React.createElement(Probe),React.createElement(Screen,{navigation,route:{}}));
  await renderer.act(async()=>{tree=renderer.create(element());});
  if(screen!=='IdSelectionScreen')await renderer.act(async()=>{flow.select('national_id');});
  const press=async label=>{
    let answer=false;
    await renderer.act(async()=>{
      const b=tree.root.findByProps({label});if(!b.props.disabled){answer=true;await b.props.onPress();}
      await Promise.resolve();
    });return answer;
  };
  return {tree,press,flow:()=>flow,events,files,owned,
    counts:()=>({cameraCalls,pickerCalls,authCalls,clearCalls,discards,removed,privacyRetirements}),
    async status(value){await renderer.act(async()=>{listener(value);});},
    async update(){await renderer.act(async()=>{tree.update(element());});},
    async unmount(){await renderer.act(async()=>{tree.unmount();});}};
}
const confirmation='I reviewed clear text, all corners and no glare';
test('B09 local review replaces or finishes without submitting and clears owned images',async()=>{
  const h=await harness('IdCaptureReviewScreen');
  assert.match(JSON.stringify(h.tree.toJSON()),/incomplete or was interrupted/);
  await renderer.act(async()=>{await h.flow().capture(async()=> 'content://picker/synthetic/1','gallery');h.flow().confirm(true);});
  assert.equal(h.tree.root.findAllByType('Image').length,1);
  assert.match(JSON.stringify(h.tree.toJSON()),/Nothing was uploaded/);
  await h.press('Replace local image');assert.equal(h.flow().state.image,null);
  await renderer.act(async()=>{await h.flow().capture(async()=> 'content://picker/synthetic/2','gallery');h.flow().confirm(true);});
  await h.press('Finish synthetic test and clear images');
  assert.equal(h.flow().state.image,null);assert.equal(h.owned.size,0);
  assert.deepEqual(h.events,['BACK','TOP']);assert.equal(h.counts().authCalls,0);
  await h.unmount();
});
test('B03 denied/non-askable camera keeps Gallery usable with settings guidance',async()=>{
  const h=await harness('IdCaptureScreen',{granted:false,canAskAgain:false});
  assert.match(JSON.stringify(h.tree.toJSON()),/Android Settings/);
  assert.equal(await h.press('Capture synthetic ID front'),false);
  assert.equal(await h.press('Choose synthetic image from Gallery'),true);
  assert.equal(h.flow().state.image.source,'gallery');
  assert.equal(h.counts().cameraCalls,0);await h.unmount();
});
test('B03 permission rejection and granted capture are separate honest states',async()=>{
  const denied=await harness('IdCaptureScreen',{granted:false});
  await denied.press('Allow camera');assert.equal(denied.flow().state.image,null);await denied.unmount();
  const h=await harness();
  await h.press('Capture synthetic ID front');
  assert.equal(h.flow().state.image.source,'camera');assert.equal(h.counts().cameraCalls,1);await h.unmount();
});
test('B04 picker cancel and inaccessible picker keep no image and sanitize errors',async()=>{
  for(const options of [{pickerCancel:true},{pickerFail:true}]) {
    const h=await harness('IdCaptureScreen',options);await h.press('Choose synthetic image from Gallery');
    assert.equal(h.flow().state.image,null);assert.doesNotMatch(JSON.stringify(h.tree.toJSON()),/PRIVATE/);await h.unmount();
  }
});
test('B06/B09 preview requires explicit manual confirmation and routes only to local review',async()=>{
  const h=await harness();
  assert.equal(await h.press('Review local capture'),false);
  await h.press('Choose synthetic image from Gallery');
  assert.equal(h.tree.root.findAllByType('Image').length,1);
  assert.equal(await h.press('Review local capture'),false);
  await h.press(confirmation);await h.press('Review local capture');
  assert.deepEqual(h.events,['RegistrationIdReview']);
  assert.equal(h.counts().authCalls,0);
  await h.press('Recapture unclear or cropped image');
  assert.equal(h.flow().state.image,null);assert.equal(h.flow().state.confirmed,false);
  assert.equal(h.tree.root.findAllByType('Image').length,0);await h.unmount();
});
test('B08/B10 delayed preparation discarded on background; duplicate tap starts once',async()=>{
  let resolve;const pending=new Promise(r=>{resolve=r;});
  const h=await harness('IdCaptureScreen',{prepare:()=>pending});
  await h.press('Choose synthetic image from Gallery');
  assert.equal(h.flow().state.busy,true);
  assert.equal(await h.press('Choose synthetic image from Gallery'),false);
  await h.status('background');resolve();
  await renderer.act(async()=>{await pending;await Promise.resolve();});
  assert.equal(h.flow().state.image,null);assert.equal(h.counts().discards,1);
  assert.equal(h.owned.size,0);assert.equal(h.tree.root.findAllByType('Image').length,0);
  await h.status('active');assert.equal(h.flow().state.image,null);await h.unmount();
});
test('B10 camera failure, decode failure and cleanup startup failure are safe',async()=>{
  for(const options of [{cameraFail:true},{prepareFail:true}]) {
    const h=await harness('IdCaptureScreen',options);await h.press('Capture synthetic ID front');
    assert.equal(h.flow().state.image,null);assert.doesNotMatch(JSON.stringify(h.tree.toJSON()),/PRIVATE/);await h.unmount();
  }
  const bad=await harness('IdSelectionScreen',{initializeFail:true});
  assert.equal(bad.flow().ready,false);assert.match(JSON.stringify(bad.tree.toJSON()),/cleanup failed/);await bad.unmount();
});
test('B10 delayed picker cancelled by background never enters image preparation',async()=>{
  let resolve;const pending=new Promise(r=>{resolve=r;});
  const h=await harness('IdCaptureScreen',{waitForPicker:()=>pending});
  await h.press('Choose synthetic image from Gallery');
  await h.status('background');resolve();
  await renderer.act(async()=>{await pending;await Promise.resolve();});
  assert.equal(h.flow().state.image,null);assert.equal(h.owned.size,0);
  await h.unmount();
});
test('B11 background hides image; unmount clears in-memory state and owned cache',async()=>{
  const h=await harness();await h.press('Choose synthetic image from Gallery');await h.press(confirmation);
  await h.status('inactive');assert.equal(h.flow().state.image,null);assert.equal(h.flow().state.confirmed,false);
  assert.equal(h.counts().privacyRetirements,1);
  assert.equal(h.owned.size,0);await h.unmount();assert.equal(h.counts().removed,1);
  const next=await harness();assert.equal(next.flow().state.image,null);await next.unmount();
});
test('native Gallery handoff can resume once without losing its own owned result',async()=>{
  let resolve;const pending=new Promise(r=>{resolve=r;});
  const h=await harness('IdCaptureScreen',{waitForPicker:()=>pending});
  await h.press('Choose synthetic image from Gallery');
  await h.status('background');assert.equal(h.tree.root.findAllByType('Image').length,0);
  assert.equal(h.counts().privacyRetirements,0);
  await h.status('active');resolve();
  await renderer.act(async()=>{await pending;await new Promise(r=>setTimeout(r,30));});
  assert.ok(h.flow().state.image);assert.equal(h.flow().state.image.source,'gallery');assert.equal(h.counts().pickerCalls,1);
  assert.equal(h.counts().authCalls,0);assert.equal(h.flow().state.confirmed,false);await h.unmount();assert.equal(h.owned.size,0);
  assert.equal(h.counts().privacyRetirements,0);
});
test('B01/B02/B09 three selection buttons, Postal cannot navigate or complete',async()=>{
  const h=await harness('IdSelectionScreen');
  await h.press('Philippine Postal ID');assert.equal(h.flow().state.idType,null);assert.equal(h.events.length,0);
  assert.match(JSON.stringify(h.tree.toJSON()),/not approved/);
  await h.press('Philippine National ID');assert.equal(h.events.at(-1),'RegistrationIdCapture');
  await h.press("Philippine Driver's License");assert.equal(h.events.at(-1),'RegistrationIdCapture');await h.unmount();
});
test('B15 narrow-screen controls expose readable labels and actual disabled props',async()=>{
  const h=await harness('IdCaptureScreen',{width:240,granted:false});
  const buttons=h.tree.root.findAllByType('Button');
  assert.ok(buttons.length>=5);
  for(const b of buttons)assert.equal(typeof b.props.label,'string');
  assert.match(JSON.stringify(h.tree.toJSON()),/not automatically established/i);await h.unmount();
});
test('B14 release guard prevents native initialization and capture action',async()=>{
  const h=await harness('IdSelectionScreen',{development:false,initializeFail:true});
  assert.equal(h.flow().ready,false);assert.match(JSON.stringify(h.tree.toJSON()),/unavailable/);
  await renderer.act(async()=>{await h.flow().capture(async()=>{throw Error('must not run');},'camera');});
  assert.equal(h.counts().cameraCalls,0);assert.equal(h.counts().authCalls,0);await h.unmount();
});
test('B09/B14 release navigation excludes B1 routes; development has exactly three new routes',async()=>{
  for(const development of [false,true]) {
    const passthrough=props=>React.createElement('Wrapper',null,props.children);
    const stack={Navigator:passthrough,Group:passthrough,Screen:props=>React.createElement('StackScreen',props)};
    const mocks={
      'react-native':{ActivityIndicator:'ActivityIndicator',View:'View',StyleSheet:{create:x=>x}},
      '@react-navigation/native':{NavigationContainer:passthrough,DefaultTheme:{colors:{}}},
      '@react-navigation/native-stack':{createNativeStackNavigator:()=>stack},
      '@/src/context/AuthContext':{useAuth:()=>({user:null,isReady:true,sessionEpoch:1})},
      '@/src/features/registrationIntake/CaptureDraftProvider':{CaptureDraftProvider:passthrough},
      './ResidentTabNavigator':{default:()=>null},
      '@/src/screens/AuthenticatedCameraScreen':{AuthenticatedCameraScreen:()=>null},
      '@/src/components/services/IdentityPolicyNotice':{IdentityPolicyNotice:()=>null},
      '@/src/features/orobot/OroBotFloatingButton':{OroBotFloatingButton:'UnrelatedOroBotButton'},
    };
    for(const name of ['CameraScreen','FaceVerificationScreen','LivenessCheckScreen','LoginScreen','NotificationsScreen','PasswordRecoveryScreen','OcrUploadScreen','RegisterScreen','RegistrationStatusScreen','WelcomeScreen']) {
      mocks['@/src/screens/'+name]={[name]:()=>null,default:()=>null};
    }
    for(const name of ['IdSelectionScreen','IdCaptureScreen','IdCaptureReviewScreen'])mocks['@/src/features/registrationIntake/'+name]={[name]:()=>null};
    const Nav=createLoader(mocks,{__DEV__:development})('src/navigation/AppNavigator.tsx').default;
    let tree;await renderer.act(async()=>{tree=renderer.create(React.createElement(Nav));});
    const names=tree.root.findAllByType('StackScreen').map(n=>n.props.name);
    const newRoutes=names.filter(n=>n.startsWith('RegistrationId'));
    assert.deepEqual(newRoutes,development?['RegistrationIdSelect','RegistrationIdCapture','RegistrationIdReview']:[]);
    assert.ok(names.includes('Register'));assert.ok(names.includes('OcrUpload'));
    await renderer.act(async()=>tree.unmount());
  }
});
