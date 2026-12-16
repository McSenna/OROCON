const { test } = require('node:test');
const assert = require('node:assert/strict');
const createLoader = require('./helpers/loadTs.cjs');
const axios = require('axios');
const baseURL='https://api.synthetic.invalid/index.php';
const preparedImages = { prepareIdentityUpload: async uri => ({ uri, name: 'selfie.jpg', type: 'image/jpeg', bytes: 1000 }) };
test('native mutations bootstrap proof with credentials without losing synchronous epoch ownership', async () => {
  const load=createLoader({ '@/src/config/api':{getApiBaseUrl:()=>baseURL,isValidApiBaseUrl:()=>true} });
  const api=load('src/services/api.ts').default;const calls=[];
  api.defaults.adapter=async config=>{ calls.push(config);return {config,status:200,headers:{},data:config.url==='/csrf-token'?JSON.stringify({success:true,data:{csrf_token:'a'.repeat(64)}}):{success:true}}; };
  await api.post('/login',{});
  assert.equal(calls.length,2);assert.equal(calls[0].url,'/csrf-token');assert.equal(calls[0].withCredentials,true);
  assert.equal(calls[1].headers.get('X-CSRF-Token'),'a'.repeat(64));
});
test('missing or malformed bootstrap never dispatches a mutation', async()=>{
  const load=createLoader({'@/src/config/api':{getApiBaseUrl:()=>baseURL,isValidApiBaseUrl:()=>true}});
  const api=load('src/services/api.ts').default;const urls=[];
  api.defaults.adapter=async config=>{urls.push(config.url);return {config,status:200,headers:{},data:{success:true,data:{}}};};
  await assert.rejects(api.post('/login',{}));assert.deepEqual(urls,['/csrf-token']);
});
test('account replacement during bootstrap cancels the old mutation',async()=>{
  const load=createLoader({'@/src/config/api':{getApiBaseUrl:()=>baseURL,isValidApiBaseUrl:()=>true}});
  const api=load('src/services/api.ts').default;const boundary=load('src/utils/sessionBoundary.ts');let resolve;const wait=new Promise(yes=>{resolve=yes});const urls=[];
  api.defaults.adapter=async config=>{urls.push(config.url);await wait;return {config,status:200,headers:{},data:{success:true,data:{csrf_token:'a'.repeat(64)}}};};
  const request=api.post('/protected',{}).catch(error=>error);
  await Promise.resolve(); boundary.advanceSession();resolve();
  const result=await request;assert.ok(axios.isCancel(result));assert.deepEqual(urls,['/csrf-token']);
});

test('multipart mutations keep session credentials and proof without reporting bootstrap as image upload progress', async () => {
  const load = createLoader({ '@/src/config/api': { getApiBaseUrl: () => baseURL, isValidApiBaseUrl: () => true } }, { FormData: globalThis.FormData });
  const api = load('src/services/api.ts').default; const calls = []; const progress = () => {};
  api.defaults.adapter = async config => {
    calls.push(config);
    return { config, status: 200, headers: {}, data: config.url === '/csrf-token' ? { success: true, data: { csrf_token: 'a'.repeat(64) } } : { success: true } };
  };
  const form = new globalThis.FormData(); form.append('id_type', 'national_id');
  await api.post('/ocr/register-extract-id', form, { headers: { 'Content-Type': 'multipart/form-data' }, onUploadProgress: progress });
  assert.equal(calls.length, 2); assert.equal(calls[0].onUploadProgress, undefined);
  assert.equal(calls[1].onUploadProgress, progress); assert.equal(calls[1].withCredentials, true);
  assert.equal(calls[1].headers.get('X-CSRF-Token'), 'a'.repeat(64));
  assert.equal(calls[1].data, form);
});
test('native face fetch uses the same session proof and credentials',async()=>{
  let sent=null;
  const load=createLoader({'@/src/config/api':{getApiBaseUrl:()=>baseURL,isValidApiBaseUrl:()=>true,buildApiUrl:path=>baseURL+path},
    '@/src/services/identityImages': preparedImages,
    './api':{get:async()=>({data:{success:true,data:{csrf_token:'a'.repeat(64)}}})}},
    {FormData:class {append(){}},fetch:async(url,config)=>{sent={url,config};return {status:200,json:async()=>({success:true,data:{}})};}});
  const result=await load('src/services/faceVerify.ts').uploadFaceVerification('file://synthetic.jpg',{livenessPassed:true});
  assert.equal(result.ok,true);assert.equal(sent.config.credentials,'include');assert.equal(sent.config.headers['X-CSRF-Token'],'a'.repeat(64));assert.ok(!sent.url.includes('a'.repeat(64)));
});
test('native face upload cannot send if proof bootstrap fails',async()=>{
  let calls=0;
  const load=createLoader({'@/src/config/api':{getApiBaseUrl:()=>baseURL,isValidApiBaseUrl:()=>true,buildApiUrl:path=>baseURL+path},
    '@/src/services/identityImages': preparedImages,
    './api':{get:async()=>({data:{success:true,data:{}}})}},
    {FormData:class {append(){}},fetch:async()=>{calls++;throw new Error('Unexpected transport');}});
  const result=await load('src/services/faceVerify.ts').uploadFaceVerification('file://synthetic.jpg',{livenessPassed:true});
  assert.equal(result.ok,false);assert.equal(calls,0);
});

test('native face upload reports a current-session 401 through the shared authentication boundary', async () => {
  const load = createLoader({ '@/src/config/api': { getApiBaseUrl: () => baseURL, isValidApiBaseUrl: () => true, buildApiUrl: path => baseURL + path },
    '@/src/services/identityImages': preparedImages,
    './api': { get: async () => ({ data: { success: true, data: { csrf_token: 'a'.repeat(64) } } }) } },
    { FormData: class { append() {} }, fetch: async () => ({ status: 401, json: async () => ({ success: false }) }) });
  let invalidations = 0;
  const stop = load('src/utils/sessionBoundary.ts').subscribeAuthenticationFailure(() => { invalidations++; });
  const result = await load('src/services/faceVerify.ts').uploadFaceVerification('file://synthetic.jpg', { livenessPassed: true });
  assert.equal(result.ok, false);
  assert.equal(invalidations, 1);
  stop();
});
