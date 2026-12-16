/* global __dirname */
const {test}=require('node:test'),assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const loader=require('./helpers/loadTs.cjs');
const env={EXPO_PUBLIC_REGISTRATION_MODE:'official-release',EXPO_PUBLIC_RELEASE_APPROVAL_SHA256:'a'.repeat(64),EXPO_PUBLIC_UNIFIED_API_BASE:'https://oroconnect.tech/api/index.php'};
const extras={localKycCaptureAuthorized:true,localCaptureApprovalSha256:'b'.repeat(64)};
const id='c'.repeat(32),nonce='d'.repeat(64),image={uri:'file:///owned/selfie.jpg',source:'camera',side:'front',width:1200,height:800,bytes:1000};
function load(mocks={},extra={}){return loader(mocks,{__DEV__:false,process:{env},URL,...extra});}
function resolve(vars){const module={exports:{}};vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../app.config.js'),'utf8'),{module,process:{env:vars},URL});return module.exports({config:JSON.parse(fs.readFileSync(path.join(__dirname,'../app.json'),'utf8')).expo});}
function transport(patch={}){
 const calls=[];class Form{constructor(){this.parts=[];}append(...args){this.parts.push(args);}}
 const request=async(url,init)=>{const route=url.split('/kyc/')[1];calls.push({route,url,init});let data;
  if(route==='csrf-token')data={csrf_token:'e'.repeat(64)};
  else if(route==='login')data={scope:'registration_kyc_only',intake_id:'f'.repeat(32),registration_status:'pending'};
  else if(route==='policy')data={intake_id:'f'.repeat(32),synthetic_only:false,automatic_activation:false,capture_mode:'local_advisory',notices:Object.fromEntries(['facial_capture','facial_processing'].map(p=>[p,{version:'test-policy',sha256:'e'.repeat(64),body:'TEST NOTICE, NOT INSTITUTIONAL APPROVAL'}]))};
  else if(route==='begin')data={attempt_id:id,state:'capture_pending',registration_status:'pending',automatic_activation:false,biometric_verified:false,synthetic_only:false,challenge_nonce:nonce,expires_at:Math.floor(Date.now()/1000)+120};
  else if(route==='local-session')data={attempt_id:id,capture_mode:'local_advisory',synthetic_only:false,automatic_activation:false,expected_version:1,expires_at:Math.floor(Date.now()/1000)+120,...patch};
  else if(route==='local-capture')data={attempt_id:id,state:'manual_review_required',registration_status:'pending',automatic_activation:false,biometric_verified:false,synthetic_only:false};
  else throw Error('UNEXPECTED_ROUTE');
  return new Response(JSON.stringify({success:true,data}));};
 const {KycClient}=load({}, {FormData:Form})('src/features/kycFoundation/client.ts');
 const client=new KycClient(true,request,{apiBase:env.EXPO_PUBLIC_UNIFIED_API_BASE+'/registration/kyc/',genuineDevelopmentApproved:false,officialRelease:true});
 return{client,calls,ready:async()=>{await client.login('fictional@fixture.invalid','TEST ONLY');await client.policy();await client.begin(true,true);return client.localBackend(true);}};
}

test('official local camera requires independent capture review and keeps official identity, release pin and no OTA',()=>{
 const base={...env,OROCONNECT_OFFICIAL_RELEASE_BUILD:'1',EAS_BUILD_PROFILE:'consolidated-release',OROCONNECT_RELEASE_VERSION_CODE:'11',OROCONNECT_LOCAL_CAPTURE_BUILD:'1'};
 assert.throws(()=>resolve(base),/LOCAL_CAPTURE_BUILD_REVIEW_REQUIRED/);
 const c=resolve({...base,OROCONNECT_LOCAL_CAPTURE_APPROVAL_SHA256:'b'.repeat(64)});
 assert.equal(c.android.package,'com.oroconnect.mobile');assert.equal(c.extra.eas.projectId,'611892ec-c705-455a-99dd-8983f07c95ae');
 assert.equal(c.extra.apiBase,env.EXPO_PUBLIC_UNIFIED_API_BASE);assert.equal(c.updates.enabled,false);
 assert.equal(c.extra.localCaptureApprovalSha256,'b'.repeat(64));assert.equal(c.extra.genuineBiometricCallsAuthorized,false);
 assert.throws(()=>resolve({...base,OROCONNECT_LOCAL_CAPTURE_APPROVAL_SHA256:'b'.repeat(64),EXPO_PUBLIC_RELEASE_APPROVAL_SHA256:'UNAPPROVED'}),/OFFICIAL_CONSOLIDATED_RELEASE_APPROVAL_REQUIRED/);
});

test('client local-capture gate cannot substitute for official release admission',()=>{
 const policy=load()('src/config/registrationRelease.ts');assert.equal(policy.localCaptureBuildAuthorized(extras),true);
 for(const extra of [undefined,{}, {...extras,localKycCaptureAuthorized:false},{...extras,localCaptureApprovalSha256:'bad'}])assert.equal(policy.localCaptureBuildAuthorized(extra),false);
 const bad=loader({}, {__DEV__:false,process:{env:{...env,EXPO_PUBLIC_UNIFIED_API_BASE:'http://oroconnect.tech/api/index.php'}}})('src/config/registrationRelease.ts');
 assert.equal(bad.localCaptureBuildAuthorized(extras),false);
});

test('official local transport binds pending policy, nonce, version and cookies without sending client scores or calling AWS',async()=>{
 const h=transport(),b=await h.ready();assert.throws(()=>h.client.nativeBackend(),/GENUINE_MODE_REQUIRED/);
 const session=await b.begin();assert.equal(session.synthetic_only,false);
 const r=await b.uploadOwned(session,image);assert.equal(r.registration_status,'pending');assert.equal(r.biometric_verified,false);
 const capture=h.calls.find(v=>v.route==='local-capture');assert.equal(capture.url,env.EXPO_PUBLIC_UNIFIED_API_BASE+'/registration/kyc/local-capture');
 assert.equal(capture.init.credentials,'include');assert.equal(capture.init.headers['X-CSRF-Token'],'e'.repeat(64));
 assert.equal(capture.init.headers['Content-Type'],undefined);
 assert.deepEqual(capture.init.body.parts.map(v=>v[0]),['attempt_id','challenge_nonce','expected_version','request_id','selfie']);
 assert.equal(h.calls.some(v=>['session','assess'].includes(v.route)),false);
});

test('local session cannot switch between genuine and synthetic modes',async()=>{
 const h=transport({synthetic_only:true}),b=await h.ready();await assert.rejects(b.begin(),/LOCAL_SESSION_INVALID/);
 assert.equal(h.calls.some(v=>v.route==='local-capture'),false);
});

test('upload rejects forged session scope or version before multipart dispatch',async()=>{
 const h=transport(),b=await h.ready(),s=await b.begin();
 for(const patch of [{synthetic_only:true},{attempt_id:'0'.repeat(32)},{challenge_nonce:'0'.repeat(64)},{expected_version:undefined}])await assert.rejects(b.uploadOwned({...s,...patch},image));
 assert.equal(h.calls.some(v=>v.route==='local-capture'),false);
});

test('capture flow requires explicitly matching scope and still retains pending-only result and cleanup',async()=>{
 const {LocalKycCaptureFlow}=load({'expo-image-picker':{}})('src/features/kycFoundation/localCaptureFlow.ts');
 let writes=0,clears=0;const files={prepare:async()=>image,ownsForUpload:()=>true,clear:()=>clears++};
 const backend={begin:async()=>({attempt_id:id,challenge_nonce:nonce,synthetic_only:false,expires_at:Math.floor(Date.now()/1000)+120}),uploadOwned:async()=>{writes++;return{attempt_id:id,state:'manual_review_required',registration_status:'pending',automatic_activation:false,biometric_verified:false};},cancel:async()=>{}};
 await assert.rejects(new LocalKycCaptureFlow(files,backend,async()=>image.uri,true).run());assert.equal(writes,0);
 const flow=new LocalKycCaptureFlow(files,backend,async()=>image.uri,true,undefined,false);assert.equal((await flow.run()).registration_status,'pending');
 await assert.rejects(flow.run());assert.equal(writes,1);assert.equal(clears,2);
});

test('mounted non-debug official screen reaches existing local native flow with pending-only messaging',async()=>{
 const React=require('react'),renderer=require('react-test-renderer');global.IS_REACT_ACT_ENVIRONMENT=true;let tree;const events=[];
 const view={attempt_id:id,state:'capture_pending',synthetic_only:false,biometric_verified:false,automatic_activation:false,registration_status:'pending'};
 class Client{async login(){}async policy(){return{synthetic_only:false,capture_mode:'local_advisory',notices:{facial_capture:{body:'TEST NOTICE'},facial_processing:{body:'TEST NOTICE'}}};}async current(){return null;}async begin(){return view;}localBackend(approved){assert.equal(approved,true);return{};}retire(){}}
 const Native={AppState:{addEventListener(){return{remove(){}};}}};for(const n of ['Button','Text','TextInput','ScrollView'])Native[n]=n;
 const Screen=load({'react-native':Native,'expo-constants':{expoConfig:{extra:extras}},'expo-camera':{useCameraPermissions:()=>[{granted:true},async()=>({granted:true})]},'./client':{KycClient:Client},'./nativeProvider':{NativeKycFlow:class{constructor(){throw Error('AWS_MUST_NOT_START');}}},'./localGuidedCapture':{createLocalGuidedCapture:(backend,admitted,synthetic)=>{assert.equal(admitted,true);assert.equal(synthetic,false);return{nativeCaptureActive:false,run:async()=>{events.push('local-camera');return{...view,state:'manual_review_required'};},cancel:async()=>{}};}}})('src/features/kycFoundation/KycScreen.tsx').KycScreen;
 const press=async title=>renderer.act(async()=>{const b=tree.root.findAllByType('Button').find(v=>v.props.title===title);assert.ok(b,title);assert.equal(!!b.props.disabled,false);b.props.onPress();for(let i=0;i<16;i++)await Promise.resolve();});
 await renderer.act(async()=>{tree=renderer.create(React.createElement(Screen,{enabled:true}));});
 await press('Authenticate pending applicant');await press('[ ] facial_capture');await press('[ ] facial_processing');await press('Bind current owned ID evidence and consent');await press('Start private local facial capture once');
 assert.deepEqual(events,['local-camera']);assert.match(JSON.stringify(tree.toJSON()),/Account remains pending/);await renderer.act(async()=>tree.unmount());
});
