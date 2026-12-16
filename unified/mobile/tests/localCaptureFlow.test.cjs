const {test}=require('node:test'),assert=require('node:assert/strict');
const load=require('./helpers/loadTs.cjs');
function setup(change={}){
 let uploads=0,cancels=0,clears=0,prepares=0,captures=0;
 const session={attempt_id:'a'.repeat(32),challenge_nonce:'b'.repeat(64),expires_at:Math.floor(Date.now()/1000)+120,synthetic_only:true,...change.session};
 const image={uri:'file:///fictional-owned/a.jpg',bytes:12,width:32,height:32,source:'camera',side:'front'};
 const files={prepare:async()=>{prepares++;return image;},ownsForUpload:()=>!change.unowned,clear:()=>{clears++;}};
 const backend={begin:async()=>{if(change.beginGate)await change.beginGate;return session;},uploadOwned:async(s,i)=>{uploads++;assert.equal(s,session);assert.equal(i,image);return {attempt_id:session.attempt_id,state:'manual_review_required',registration_status:'pending',automatic_activation:false,biometric_verified:false,...change.result};},cancel:async()=>{cancels++;}};
 const {LocalKycCaptureFlow,captureLocalFrontPhoto}=load({'expo-image-picker':{
   CameraType:{front:'front'},requestCameraPermissionsAsync:async()=>({granted:!change.denied}),launchCameraAsync:async(o)=>{assert.equal(o.cameraType,'front');assert.equal(o.exif,false);return change.cancel?{canceled:true}:{canceled:false,assets:[{uri:image.uri}]};}
 }})('src/features/kycFoundation/localCaptureFlow.ts');
 const capture=async()=>{captures++;return captureLocalFrontPhoto();};
 return {flow:new LocalKycCaptureFlow(files,backend,capture,change.admitted!==false),counts:()=>({uploads,cancels,clears,prepares,captures})};
}
test('front camera synthetic flow returns pending and clears owned temporary files',async()=>{const h=setup();assert.equal((await h.flow.run()).registration_status,'pending');assert.equal(h.counts().uploads,1);assert.equal(h.counts().clears,1);await assert.rejects(h.flow.run());assert.equal(h.counts().uploads,1);});
test('permission denial and cancellation do not upload',async()=>{for(const c of [{denied:true},{cancel:true}]){const h=setup(c);await assert.rejects(h.flow.run());assert.equal(h.counts().uploads,0);assert.equal(h.counts().clears,1);}});
test('unowned capture is refused',async()=>{const h=setup({unowned:true});await assert.rejects(h.flow.run());assert.equal(h.counts().uploads,0);});
test('disabled, wrong nonce, expired and genuine-data sessions are refused',async()=>{for(const c of [{admitted:false},{session:{challenge_nonce:'bad'}},{session:{expires_at:1}},{session:{synthetic_only:false}}]){const h=setup(c);await assert.rejects(h.flow.run());assert.equal(h.counts().uploads,0);}});
test('background cancellation retires attempt and future capture',async()=>{const h=setup();await h.flow.cancel();await assert.rejects(h.flow.run());assert.equal(h.counts().captures,0);});
test('background during session admission prevents opening camera when response arrives',async()=>{let release;const gate=new Promise(r=>{release=r;});const h=setup({beginGate:gate});const pending=h.flow.run();await h.flow.cancel();release();await assert.rejects(pending);assert.equal(h.counts().captures,0);assert.equal(h.counts().uploads,0);assert.equal(h.counts().cancels,1);});
test('server result cannot activate or assert biometric verification',async()=>{for(const result of [{automatic_activation:true},{biometric_verified:true},{registration_status:'verified'},{attempt_id:'c'.repeat(32)}]){const h=setup({result});await assert.rejects(h.flow.run());assert.equal(h.counts().cancels,1);}});
