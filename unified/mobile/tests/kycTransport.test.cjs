const {test}=require('node:test');const assert=require('node:assert/strict');const loadTs=require('./helpers/loadTs.cjs');
function fixture(overrides={}){const calls=[];let token='a'.repeat(64);const attempt={attempt_id:'b'.repeat(32),state:'capture_pending',registration_status:'pending',automatic_activation:false,synthetic_only:true,biometric_verified:false,expires_at:Math.floor(Date.now()/1000)+180};
 const notices=Object.fromEntries(['facial_capture','facial_processing'].map(p=>[p,{version:'synthetic-v1',sha256:'c'.repeat(64),body:'SYNTHETIC ONLY'}]));
 const fetcher=async(url,init={})=>{assert.ok(url.startsWith('http://127.0.0.1:33939/api/index.php/registration/kyc/'));calls.push({path:url.split('/kyc/')[1],init});
  assert.equal(init.credentials,'include');assert.equal(init.redirect,'error');const route=calls.at(-1).path;
  let data;if(route==='csrf-token')data={csrf_token:token};else if(route==='login'){token='d'.repeat(64);data={scope:'registration_kyc_only',intake_id:'e'.repeat(32),registration_status:'pending'};}
  else if(route==='policy')data={intake_id:'e'.repeat(32),synthetic_only:true,automatic_activation:false,notices};
  else if(route==='current')data={attempt:null};else if(route==='session')data={capture_mode:'synthetic',credentials:null};else if(route==='logout')data={logged_out:true};
  else if(route==='assess')data={...attempt,state:'manual_review_required',...overrides};else data=attempt;
  if(init.method==='POST')assert.equal(init.headers['X-CSRF-Token'],route==='login'?'a'.repeat(64):'d'.repeat(64));
  return new Response(JSON.stringify({success:true,data}));};
 const {KycClient}=loadTs({}, {__DEV__:true})('src/features/kycFoundation/client.ts');return{client:new KycClient(true,fetcher),calls};}
test('cookie/CSRF rotation, purpose consent and synthetic result never approve',async()=>{const h=fixture();await h.client.login('fictional@fixture.invalid','synthetic-only');await h.client.policy();assert.equal(await h.client.current(),null);
 await assert.rejects(h.client.begin(false,true));assert.equal(h.calls.filter(x=>x.path==='begin').length,0);await h.client.begin(true,true);
 const body=JSON.parse(h.calls.find(x=>x.path==='begin').init.body);assert.deepEqual(Object.keys(body.consents),['facial_capture','facial_processing']);assert.equal(Object.hasOwn(body,'user_id'),false);
 const v=await h.client.syntheticAssessment();assert.equal(v.biometric_verified,false);await assert.rejects(h.client.begin(true,true));assert.throws(()=>h.client.nativeBackend(),/GENUINE/);await h.client.logout();await assert.rejects(h.client.policy());});
test('synthetic verification/activation injection is rejected',async()=>{for(const override of [{biometric_verified:true},{synthetic_only:false,biometric_verified:true},{automatic_activation:true},{attempt_id:'f'.repeat(32)}]){const h=fixture(override);await h.client.login('f@fixture.invalid','synthetic');await h.client.policy();await h.client.begin(true,true);await assert.rejects(h.client.syntheticAssessment(),/UNTRUSTED/);}});
test('retired or disabled clients cannot issue new requests',async()=>{const {KycClient}=loadTs({}, {__DEV__:false})('src/features/kycFoundation/client.ts');assert.throws(()=>new KycClient(true),/DISABLED/);const h=fixture();h.client.retire();await assert.rejects(h.client.login('x','y'));assert.equal(h.calls.length,0);});
