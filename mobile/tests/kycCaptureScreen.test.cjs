const { test } = require('node:test');
const assert = require('node:assert/strict');
const React = require('react');
const renderer = require('react-test-renderer');
const createLoader = require('./helpers/loadTs.cjs');
global.IS_REACT_ACT_ENVIRONMENT=true;
async function screen(options={}){
  let tree,listener,tick,network=0,cameraCalls=0,clears=0,removed=0;const deleted=[];
  const native=Object.fromEntries(['Button','Text','View','ScrollView','Image'].map(k=>[k,k]));
  native.AppState={currentState:'active',addEventListener(_,fn){listener=fn;return{remove(){removed++;}};}};
  const Camera=React.forwardRef(function Camera(props,ref){
    React.useImperativeHandle(ref,()=>({takePictureAsync:async settings=>{cameraCalls++;
      assert.equal(settings.exif,false);assert.equal(settings.base64,false);if(options.cameraFail)throw Error('PRIVATE');
      return{uri:'file:///cache/Camera/synthetic.jpg'};}}));
    const onReady=React.useRef(props.onCameraReady);React.useEffect(()=>onReady.current(),[]);
    return React.createElement('Camera',props);
  });
  class Files{initialize(){}clear(){clears++;}discard(){}async prepare(){return{uri:'file:///cache/owned.jpg',source:'camera',side:'front',bytes:3,width:100,height:100};}}
  const load=createLoader({'react-native':native,
    'expo-camera':{CameraView:Camera,useCameraPermissions:()=>[{granted:options.granted??true,canAskAgain:options.canAskAgain??true},async()=>({granted:false})]},
    'expo-file-system':{Paths:{cache:{uri:'file:///cache/'}},File:class{constructor(uri){this.uri=uri;this.exists=true;}delete(){deleted.push(this.uri);}}},
    '../registrationIntake/captureFiles':{CaptureFiles:Files,nativeStorage:()=>({})},
  },{__DEV__:options.development??true,setInterval(fn){tick=fn;return 1;},clearInterval(){},fetch(){network++;throw Error('NETWORK_FORBIDDEN');}});
  const Screen=load('src/features/kycFoundation/SyntheticKycCaptureScreen.tsx').SyntheticKycCaptureScreen;
  await renderer.act(async()=>{tree=renderer.create(React.createElement(Screen,{enabled:options.enabled??true}));});
  const press=async part=>renderer.act(async()=>{const b=tree.root.findAllByType('Button').find(b=>b.props.title.includes(part));
    assert.ok(b,part);if(!b.props.disabled)await b.props.onPress();await Promise.resolve();});
  return{tree,press,text:()=>JSON.stringify(tree.toJSON()),deleted,counts:()=>({network,cameraCalls,clears,removed}),
    async background(){await renderer.act(async()=>listener('background'));},
    async tick(){await renderer.act(async()=>tick());},async unmount(){await renderer.act(async()=>tree.unmount());}};
}
test('production/disabled screen cannot mount camera or send requests',async()=>{
  for(const options of [{development:false},{enabled:false}]){const h=await screen(options);
    assert.equal(h.tree.root.findAllByType('Camera').length,0);assert.match(h.text(),/disabled/);
    assert.equal(h.counts().network,0);await h.unmount();}
});
test('synthetic opt-in, front-only preview, honest guidance and no network',async()=>{
  const h=await screen();assert.equal(h.tree.root.findAllByType('Camera').length,0);
  await h.press('Only a fictional');await h.press('Begin 180-second');
  const camera=h.tree.root.findByType('Camera');assert.equal(camera.props.facing,'front');assert.equal(camera.props.mirror,false);
  for(let i=0;i<4;i++)await h.press('Acknowledge guidance');await h.press('Capture fictional');
  assert.equal(h.tree.root.findAllByType('Image').length,1);await h.press('Confirm local');
  assert.match(h.text(),/Liveness NOT PERFORMED/);assert.equal(h.counts().cameraCalls,1);assert.equal(h.counts().network,0);
  assert.deepEqual(h.deleted,['file:///cache/Camera/synthetic.jpg']);await h.background();
  assert.equal(h.tree.root.findAllByType('Image').length,0);assert.equal(h.tree.root.findAllByType('Camera').length,0);
  await h.unmount();assert.equal(h.counts().removed,1);
});
test('denied permission has no gallery fallback pretending to be live capture',async()=>{
  const h=await screen({granted:false,canAskAgain:false});assert.match(h.text(),/Permission denied/);
  await h.press('Only a fictional');await h.press('Begin 180-second');
  assert.equal(h.tree.root.findAllByType('Camera').length,0);assert.equal(h.counts().cameraCalls,0);await h.unmount();
});
test('native capture failure is sanitized and no image remains',async()=>{
  const h=await screen({cameraFail:true});await h.press('Only a fictional');await h.press('Begin 180-second');
  for(let i=0;i<4;i++)await h.press('Acknowledge guidance');await h.press('Capture fictional');
  assert.match(h.text(),/Capture failed/);assert.doesNotMatch(h.text(),/PRIVATE/);assert.equal(h.tree.root.findAllByType('Image').length,0);await h.unmount();
});
for(const [label,development,capture,oldIntegration,expected] of [
  ['capture is opt-in',true,'0','0','disabled'],
  ['production cannot enable capture',false,'1','0','disabled'],
  ['capture entry excludes registration lab even with both flags',true,'1','1','capture'],
])test(label,async()=>{
  let tree,captureMounts=0,integrationMounts=0;
  const load=createLoader({
    'react-native':{Button:'Button'},
    'react-native-safe-area-context':{SafeAreaProvider:'SafeAreaProvider'},
    './src/features/kycFoundation/KycScreen':{KycScreen:()=>{throw Error('Unexpected KYC transport entry');}},
    './src/features/module01aIntegration/IntegrationScreen':{IntegrationScreen:props=>{integrationMounts++;assert.equal(props.enabled,false);return React.createElement('Text',null,'disabled');}},
    './src/features/kycFoundation/SyntheticKycCaptureScreen':{SyntheticKycCaptureScreen:props=>{captureMounts++;assert.equal(props.enabled,true);return React.createElement('Text',null,'capture');}},
  },{__DEV__:development,process:{env:{EXPO_PUBLIC_MODULE01B_SYNTHETIC_CAPTURE:capture,EXPO_PUBLIC_MODULE01A_INTEGRATION:oldIntegration}}});
  const App=load('App.tsx').default;
  await renderer.act(async()=>{tree=renderer.create(React.createElement(App));});
  assert.match(JSON.stringify(tree.toJSON()),new RegExp(expected));assert.equal(captureMounts,expected==='capture'?1:0);
  assert.equal(integrationMounts,expected==='capture'?0:1);await renderer.act(async()=>tree.unmount());
});
