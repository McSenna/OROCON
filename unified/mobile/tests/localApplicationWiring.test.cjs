/* global __dirname */
const {test}=require('node:test'),assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const loader=require('./helpers/loadTs.cjs');
function transport(patch={}){
 const calls=[];let csrf='a'.repeat(64);const id='b'.repeat(32),nonce='c'.repeat(64);
 class Form{constructor(){this.parts=[];}append(...args){this.parts.push(args);}}
 const fetch=async(url,init={})=>{const route=url.split('/kyc/')[1];calls.push({route,init});let data;
  if(route==='csrf-token')data={csrf_token:csrf};
  else if(route==='login'){csrf='d'.repeat(64);data={scope:'registration_kyc_only',intake_id:'e'.repeat(32),registration_status:'pending'};}
  else if(route==='policy')data={intake_id:'e'.repeat(32),synthetic_only:true,automatic_activation:false,capture_mode:'local_advisory',notices:Object.fromEntries(['facial_capture','facial_processing'].map(p=>[p,{version:'synthetic-v1',sha256:'f'.repeat(64),body:'SYNTHETIC ONLY'}]))};
  else if(route==='begin')data={attempt_id:id,state:'capture_pending',registration_status:'pending',automatic_activation:false,biometric_verified:false,synthetic_only:true,challenge_nonce:nonce,expires_at:Math.floor(Date.now()/1000)+120};
  else if(route==='local-session')data={attempt_id:id,capture_mode:'local_advisory',synthetic_only:true,automatic_activation:false,expected_version:1,expires_at:Math.floor(Date.now()/1000)+120};
  else if(route==='local-capture')data={attempt_id:id,state:'manual_review_required',registration_status:'pending',automatic_activation:false,biometric_verified:false,synthetic_only:true,...patch};
  else data={attempt_id:id,state:'cancelled',registration_status:'pending',automatic_activation:false,biometric_verified:false,synthetic_only:true};
  return new Response(JSON.stringify({success:true,data}));};
 const {KycClient}=loader({}, {__DEV__:true,FormData:Form})('src/features/kycFoundation/client.ts');
 const client=new KycClient(true,fetch);
 const ready=async()=>{await client.login('fictional@fixture.invalid','not-a-real-password');await client.policy();await client.begin(true,true);return client.localBackend(true);};
 return{client,ready,calls};
}
const image={uri:'file:///cache/owned.jpg',width:640,height:480,bytes:1000,source:'camera',side:'front'};
test('local authenticated multipart keeps CSRF/cookies, closed fields and no client score',async()=>{
 const h=transport();const backend=await h.ready();const session=await backend.begin();const result=await backend.uploadOwned(session,image);
 assert.equal(result.registration_status,'pending');const call=h.calls.find(v=>v.route==='local-capture');
 assert.equal(call.init.credentials,'include');assert.equal(call.init.headers['X-CSRF-Token'],'d'.repeat(64));assert.equal(call.init.headers['Content-Type'],undefined);
 assert.deepEqual(Array.from(call.init.body.parts,p=>p[0]),['attempt_id','challenge_nonce','expected_version','request_id','selfie']);
 assert.equal(call.init.body.parts.at(-1)[1].uri,image.uri);assert.equal(h.calls.some(v=>v.route==='session'||v.route==='assess'),false);
 await assert.rejects(h.client.syntheticAssessment());
});
test('local capture requires explicit admission and current in-memory nonce',async()=>{
 const h=transport();assert.throws(()=>h.client.localBackend(true));await h.ready();assert.throws(()=>h.client.localBackend(false));h.client.retire();assert.throws(()=>h.client.localBackend(true));
});
test('wrong session, gallery and unsafe image rejected before upload',async()=>{
 const h=transport();const b=await h.ready();const s=await b.begin();
 for(const [session,img]of [[{...s,attempt_id:'0'.repeat(32)},image],[s,{...image,source:'gallery'}],[s,{...image,uri:'https://not-owned.invalid/x.jpg'}]])await assert.rejects(b.uploadOwned(session,img));
 assert.equal(h.calls.filter(v=>v.route==='local-capture').length,0);
});
test('server activation or biometric claims are not accepted as local advisory results',async()=>{
 for(const patch of [{automatic_activation:true},{biometric_verified:true},{registration_status:'verified'}]){const h=transport(patch);const b=await h.ready();await assert.rejects(b.uploadOwned(await b.begin(),image));}
});
test('private native local capture releases exact original after preparing upload copy',async()=>{
 const events=[];const native={captureLocal:async input=>{events.push('native');assert.equal(input.attempt_id,'a'.repeat(32));return{status:'local_capture_complete',uri:'file:///cache/native.jpg',gesture_detection:'completed_guidance_only'};},discardLocalCapture:async uri=>{assert.equal(uri,'file:///cache/native.jpg');events.push('discard-native');return true;},cancel:async()=>events.push('cancel-native')};
 class Files{initialize(){events.push('initialize');}async prepare(){events.push('prepare');return image;}ownsForUpload(){return true;}clear(){events.push('clear');}}
 const {createLocalGuidedCapture}=loader({'expo-modules-core':{requireOptionalNativeModule:()=>native},'../registrationIntake/captureFiles':{CaptureFiles:Files,nativeStorage:()=>({})},'expo-image-picker':{}},{__DEV__:true})('src/features/kycFoundation/localGuidedCapture.ts');
 const backend={begin:async()=>({attempt_id:'a'.repeat(32),challenge_nonce:'b'.repeat(64),expires_at:Math.floor(Date.now()/1000)+120,synthetic_only:true}),uploadOwned:async()=>{events.push('upload');return{attempt_id:'a'.repeat(32),registration_status:'pending',automatic_activation:false,biometric_verified:false,state:'manual_review_required'};},cancel:async()=>{}};
 const f=createLocalGuidedCapture(backend,true);await f.run();assert.deepEqual(events,['initialize','native','prepare','discard-native','upload','clear']);await assert.rejects(f.run());
 assert.throws(()=>createLocalGuidedCapture(backend,false),/AUTHORIZED/);
});
test('native source local branch never starts AWS and retains secure Activity/session guards',()=>{
 const base=path.join(__dirname,'../modules/oroconnect-kyc/android/src/main/java/expo/modules/oroconnectkyc');
 const bridge=fs.readFileSync(path.join(base,'OroConnectKycModule.kt'),'utf8'),activity=fs.readFileSync(path.join(base,'KycCaptureActivity.kt'),'utf8'),camera=fs.readFileSync(path.join(base,'GestureCamera.kt'),'utf8');
 const local=bridge.split('AsyncFunction("captureLocal")')[1].split('AsyncFunction("discardLocalCapture")')[0];
 assert.match(local,/kycBuildAdmitted/);assert.match(local,/challenge_nonce/);assert.match(local,/localOnly = true/);assert.doesNotMatch(local,/createAWSCredentials|FaceLivenessDetector/);
 assert.match(activity,/FLAG_SECURE/);assert.match(activity,/if \(local.localOnly\) retireOwned\(local, "local_capture_complete"\) else startAws/);
 assert.match(camera,/ImageCapture.OutputFileOptions/);assert.match(camera,/listOfNotNull\(preview, analysis, photograph\)/);
});
test('mounted pending screen selects local capture rather than mocked or AWS verification',async()=>{
 const React=require('react'),renderer=require('react-test-renderer');global.IS_REACT_ACT_ENVIRONMENT=true;
 let tree;const events=[];const view={attempt_id:'a'.repeat(32),state:'capture_pending',synthetic_only:true,biometric_verified:false,automatic_activation:false,registration_status:'pending'};
 class Client{async login(){}async policy(){return{synthetic_only:true,capture_mode:'local_advisory',notices:{facial_capture:{body:'SYNTHETIC ONLY'},facial_processing:{body:'SYNTHETIC ONLY'}}};}async current(){return null;}async begin(){return view;}localBackend(approved){assert.equal(approved,true);events.push('local-backend');return{};}retire(){}async logout(){}async cancel(){}async status(){return view;}}
 const Native={AppState:{addEventListener(){return{remove(){}};}}};for(const name of ['Button','Text','TextInput','ScrollView'])Native[name]=name;
 const load=loader({'react-native':Native,'expo-constants':{expoConfig:{extra:{localKycCaptureAuthorized:true,genuineBiometricCallsAuthorized:false}}},'expo-camera':{useCameraPermissions:()=>[{granted:true},async()=>({granted:true})]},'./client':{KycClient:Client},'./nativeProvider':{NativeKycFlow:class{constructor(){throw Error('AWS-MUST-NOT-START');}}},'./localGuidedCapture':{createLocalGuidedCapture:()=>({nativeCaptureActive:false,async run(){events.push('local-capture');return{...view,state:'manual_review_required'};},async cancel(){}})}},{__DEV__:true});
 const Screen=load('src/features/kycFoundation/KycScreen.tsx').KycScreen;
 const press=async title=>renderer.act(async()=>{const b=tree.root.findAllByType('Button').find(b=>b.props.title===title);assert.ok(b,title);assert.equal(!!b.props.disabled,false,title);b.props.onPress();for(let i=0;i<16;i++)await Promise.resolve();});
 await renderer.act(async()=>{tree=renderer.create(React.createElement(Screen,{enabled:true}));});
 await press('Authenticate pending applicant');await press('[ ] facial_capture');await press('[ ] facial_processing');await press('Bind current owned ID evidence and consent');
 assert.equal(tree.root.findAllByType('Button').some(b=>b.props.title.includes('MOCKED')),false);
 await press('Start private local facial capture once');assert.deepEqual(events,['local-backend','local-capture']);
 assert.match(JSON.stringify(tree.toJSON()),/Account remains pending/);await renderer.act(async()=>tree.unmount());
});
test('local capture build flag requires its own pin and retains existing Expo identity',()=>{
 const configure=require('../app.config.js'),before={...process.env};
 try{
  for(const k of ['OROCONNECT_GENUINE_DEVELOPMENT_BUILD','OROCONNECT_OFFICIAL_RELEASE_BUILD','OROCONNECT_RELEASE_BUILD','OROCONNECT_STAGING_BUILD','OROCONNECT_CLOUD_STAGING_BUILD','EXPO_PUBLIC_GENUINE_DEVELOPMENT'])delete process.env[k];
  Object.assign(process.env,{OROCONNECT_KYC_DEVELOPMENT_BUILD:'1',EAS_BUILD_PROFILE:'module01b-development',OROCONNECT_LOCAL_CAPTURE_BUILD:'1'});
  delete process.env.OROCONNECT_LOCAL_CAPTURE_APPROVAL_SHA256;
  const base={owner:'ianjames123',slug:'oroconnect-mobile',extra:{eas:{projectId:'611892ec-c705-455a-99dd-8983f07c95ae'}},android:{package:'com.oroconnect.mobile'}};
  assert.throws(()=>configure({config:base}),/LOCAL_CAPTURE_BUILD_REVIEW_REQUIRED/);
  process.env.OROCONNECT_LOCAL_CAPTURE_APPROVAL_SHA256='a'.repeat(64);const result=configure({config:base});
  assert.equal(result.extra.localKycCaptureAuthorized,true);assert.equal(result.extra.genuineBiometricCallsAuthorized,false);assert.equal(result.extra.eas.projectId,base.extra.eas.projectId);assert.equal(result.android.package,'com.oroconnect.mobile.kycdev');
 }finally{for(const k of Object.keys(process.env))if(!Object.hasOwn(before,k))delete process.env[k];Object.assign(process.env,before);}
});
