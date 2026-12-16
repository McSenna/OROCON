const {test}=require('node:test'),assert=require('node:assert/strict');
const loadTs=require('./helpers/loadTs.cjs');
const base='http://10.120.27.32:33939/api/index.php';
function setup(development=true,enabled='1'){
 const load=loadTs({}, {__DEV__:development,URL,process:{env:{EXPO_PUBLIC_LOCAL_EXPO_GO:enabled,EXPO_PUBLIC_UNIFIED_API_BASE:base}}});
 return{IntegrationClient:load('src/features/module01aIntegration/client.ts').IntegrationClient,KycClient:load('src/features/kycFoundation/client.ts').KycClient,
  fixture:load('src/features/registrationIntake/review/syntheticReviewFixture.ts')};
}
const ok=data=>new Response(JSON.stringify({success:true,data}),{headers:{'Content-Type':'application/json'}});
test('explicit fictional registration uses selected LAN with cookies,CSRF and synthetic policy',async()=>{
 const {IntegrationClient,fixture}=setup(),calls=[];
 const client=new IntegrationClient(true,async(url,init)=>{
  calls.push({url,init});assert.ok(url.startsWith(base+'/'));assert.equal(init.credentials,'include');assert.equal(init.headers.Origin,'http://10.120.27.32:33939');
  if(url.endsWith('/csrf-token'))return ok({csrf_token:'a'.repeat(64)});
  if(url.endsWith('/register/intake-policy'))return ok({synthetic_only:true,notices:fixture.SYNTHETIC_NOTICES,profiles:[{id_type:'national_id',profile_id:'synthetic-national-front',required_sides:['front']}]});
  return ok({intake:null});
 });
 await client.policy();assert.equal(client.syntheticOnly,true);assert.ok(calls.length>=2);
});
test('local registration refuses a non-synthetic policy and conflicting genuine endpoint before sending',async()=>{
 const {IntegrationClient}=setup();let calls=0;
 const client=new IntegrationClient(true,async url=>{calls++;return ok(url.endsWith('csrf-token')?{csrf_token:'a'.repeat(64)}:{synthetic_only:false});});
 await assert.rejects(client.policy(),/mode mismatch/);assert.equal(calls,2);
 assert.throws(()=>new IntegrationClient(true,()=>{calls++;},{apiBase:'https://registration-lab.school.edu.ph/api/index.php',genuineDevelopmentApproved:true,trialGrant:'a.'+'b'.repeat(64)}),/ENDPOINT_CONFLICT/);assert.equal(calls,2);
});
test('local KYC selects the same LAN and rejects real-processing policy',async()=>{
 const {KycClient}=setup();let calls=0;
 const client=new KycClient(true,async(url,init)=>{calls++;assert.equal(url,base+'/registration/kyc/policy');assert.equal(init.headers.Origin,'http://10.120.27.32:33939');return ok({intake_id:'a'.repeat(32),synthetic_only:false,automatic_activation:false});});
 await assert.rejects(client.policy(),/SYNTHETIC_POLICY_REQUIRED/);assert.equal(calls,1);
 assert.throws(()=>new KycClient(true,undefined,{apiBase:'https://registration-lab.school.edu.ph/api/index.php/registration/kyc/',genuineDevelopmentApproved:true}),/ENDPOINT_CONFLICT/);
});

test('synthetic extraction fixture follows the selected LAN instead of fixed loopback',async()=>{
 const {IntegrationClient,fixture}=setup();let fixtureUrl;
 const client=new IntegrationClient(true,async url=>{
  if(url.endsWith('/csrf-token'))return ok({csrf_token:'a'.repeat(64)});
  if(url.endsWith('/register/intake-policy'))return ok({synthetic_only:true,notices:fixture.SYNTHETIC_NOTICES,profiles:[{id_type:'national_id',profile_id:'synthetic-national-front',required_sides:['front']}]});
  if(url.endsWith('/register/intake'))return ok({intake_id:'a'.repeat(32),revision:1});
  fixtureUrl=url;throw Error('FIXTURE_TRANSPORT_CAPTURED');
 });
 await client.policy();await client.start('national_id',true);
 await assert.rejects(client.uploadAndExtract(),/FIXTURE_TRANSPORT_CAPTURED/);
 assert.equal(fixtureUrl,base+'/register/intake/synthetic-fixture?kind=national');
});
test('local KYC accepts only an explicitly synthetic consent policy without activation',async()=>{
 const {KycClient}=setup();
 const client=new KycClient(true,async(url,init)=>{
  assert.equal(url,base+'/registration/kyc/policy');assert.equal(init.credentials,'include');
  return ok({intake_id:'a'.repeat(32),synthetic_only:true,automatic_activation:false,notices:Object.fromEntries(['facial_capture','facial_processing'].map(k=>[k,{version:'fixture-v1',sha256:'b'.repeat(64),body:'FICTIONAL TEST NOTICE'}]))});
 });
 const policy=await client.policy();assert.equal(policy.synthetic_only,true);assert.equal(policy.automatic_activation,false);
});
test('unflagged development preserves fixed loopback and release cannot select LAN identity clients',async()=>{
 const {IntegrationClient}=setup(true,'0');let target;
 const client=new IntegrationClient(true,async url=>{target=url;return ok({csrf_token:'bad'});});await assert.rejects(client.policy());assert.ok(target.startsWith('http://127.0.0.1:33939/'));
 const release=setup(false);assert.throws(()=>new release.IntegrationClient(true),/disabled/i);assert.throws(()=>new release.KycClient(true),/DISABLED/);
});
