'use strict';
/* global __dirname */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const loadTs = require('./helpers/loadTs.cjs');
const ok = data => new Response(JSON.stringify({success:true,data}));
function receiverTransport() {
  const calls=[];
  const loadFixture=loadTs();
  const {SYNTHETIC_NOTICES,SYNTHETIC_AUTOFILL}=loadFixture('src/features/registrationIntake/review/syntheticReviewFixture.ts');
  // Models the browser receiver rejection; injected adapters must not hide this test.
  async function request(url, init={}) {
    assert.equal(this, undefined, 'fetch must be called as a global function, never a client method');
    calls.push({url,init});
    const route=url.split('/api/index.php/')[1];
    if(route==='csrf-token')return ok({csrf_token:'f'.repeat(64)});
    if(route==='register/intake-policy')return ok({synthetic_only:true,notices:SYNTHETIC_NOTICES,profiles:[{id_type:'national_id',profile_id:'synthetic-national-front',required_sides:['front']}]});
    if(route==='register/intake')return ok({intake_id:'a'.repeat(32),revision:1});
    if(route.startsWith('register/intake/synthetic-fixture'))return new Response(new Blob(['SYNTHETIC'],{type:'image/png'}));
    if(route==='register/intake/evidence')return ok({evidence_id:'b'.repeat(32)});
    if(route==='register/intake/extract')return ok({autofill:SYNTHETIC_AUTOFILL});
    throw Error('UNEXPECTED_TEST_ROUTE');
  }
  const load=loadTs({}, {__DEV__:true,fetch:request,FormData,Blob});
  const {IntegrationClient}=load('src/features/module01aIntegration/client.ts');
  return {c:new IntegrationClient(true),calls,request};
}
test('default adapter preserves global fetch receiver for notices and CSRF',async()=>{
  const t=receiverTransport();await assert.rejects(t.request.call({},'unused'));
  await t.c.policy();assert.equal(t.calls.length,2);
  for(const c of t.calls){assert.equal(c.init.method,'GET');assert.equal(c.init.credentials,'include');assert.equal(c.init.headers.Origin,'http://127.0.0.1:33939');assert.equal(c.init.body,undefined);assert.equal(c.init.headers['X-CSRF-Token'],undefined);assert.ok(c.init.signal instanceof AbortSignal);}
});
test('default adapter also covers direct fixture fetch and multipart without header/body changes',async()=>{
  const t=receiverTransport();await t.c.policy();await t.c.start('national_id',true);await t.c.uploadAndExtract();
  const fixture=t.calls.find(c=>c.url.includes('synthetic-fixture'));assert.equal(fixture.init.credentials,'include');assert.ok(fixture.init.signal instanceof AbortSignal);
  const draft=t.calls.find(c=>c.url.endsWith('/intake'));assert.equal(draft.init.method,'POST');assert.equal(draft.init.headers['X-CSRF-Token'],'f'.repeat(64));assert.equal(draft.init.headers['Content-Type'],'application/json');assert.equal(JSON.parse(draft.init.body).id_type,'national_id');
  const upload=t.calls.find(c=>c.url.endsWith('/evidence'));assert.ok(upload.init.body instanceof FormData);assert.equal(upload.init.headers['Content-Type'],undefined);assert.equal(upload.init.headers['X-CSRF-Token'],'f'.repeat(64));
});
test('explicit adapter remains injectable; safe error and timer cleanup preserved',async()=>{
  let count=0;const load=loadTs({}, {__DEV__:true,fetch:()=>{throw Error('DEFAULT_NOT_EXPECTED');}});const {IntegrationClient}=load('src/features/module01aIntegration/client.ts');
  const c=new IntegrationClient(true,async()=>{count++;return new Response(JSON.stringify({success:false,data:{code:'SAFE_DENIAL'}}),{status:403});});
  await assert.rejects(c.policy(),/^Error: SAFE_DENIAL$/);await assert.rejects(c.policy(),/^Error: SAFE_DENIAL$/);assert.equal(count,2);
});
test('correction changes only the default receiver adapter in shared source',()=>{
  const repository=process.env.OROCONNECT_TEST_REPOSITORY_ROOT || path.resolve(__dirname,'../../../../..');
  const old=fs.readFileSync(path.join(repository,'release-candidates/oroconnect-defense2-module01a-integration-20261129-r1/mobile/src/features/module01aIntegration/client.ts'),'utf8').replaceAll('\r\n','\n');
  const current=fs.readFileSync(path.join(repository,'release-candidates/oroconnect-defense2-module01a-browser-fix-20261130-r1/mobile/src/features/module01aIntegration/client.ts'),'utf8').replaceAll('\r\n','\n');
  assert.equal(current,old.replace('private readonly request: Fetcher = fetch','private readonly request: Fetcher = (url, init) => fetch(url, init)'));
});
