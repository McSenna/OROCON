/* Offline security/contract checks. No HTTP, device or production action. */
'use strict';
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict'),crypto=require('node:crypto');
const B=path.resolve(__dirname,'../..'),D=path.join(B,'.build-private/native-registration-acceptance-v16-r1/project');
const ts=require(path.join(B,'mobile/node_modules/typescript'));
function load(file,context={}) {
  const result=ts.transpileModule(fs.readFileSync(file,'utf8'),{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2022},reportDiagnostics:true});
  assert.equal(result.diagnostics.length,0);
  const module={exports:{}};vm.runInNewContext(result.outputText,{module,exports:module.exports,URL,Set,...context});return module.exports;
}
const t=load(path.join(__dirname,'transport.ts')),passed=[];
function check(name,fn){fn();passed.push(name);}
const valid={nativeRegistrationAcceptance:true,fictionalOnly:true,apiBase:t.LOCAL_API.slice(0,-1),registrationDevelopmentMode:'synthetic-only',genuineBiometricCallsAuthorized:false,localKycCaptureAuthorized:false};
check('release_and_non_android_entries_denied',()=>{assert.equal(t.harnessAllowed(false,'android',valid),false);assert.equal(t.harnessAllowed(true,'web',valid),false);});
for(const [key,value] of Object.entries(valid))check('required_harness_binding_'+key,()=>assert.equal(t.harnessAllowed(true,'android',{...valid,[key]:typeof value==='boolean'?!value:'wrong'}),false));
check('explicit_android_synthetic_context_admitted',()=>assert.equal(t.harnessAllowed(true,'android',valid),true));
for(const url of ['https://oroconnect.tech/api/index.php/register/intake','http://10.120.27.32:33939/api/index.php/register/intake','http://localhost:33939/api/index.php/register/intake','http://127.0.0.1:33940/api/index.php/register/intake','http://x@127.0.0.1:33939/api/index.php/register/intake',t.LOCAL_API+'admin/registration-intake/basic-decision',t.LOCAL_API+'register/intake?bypass=1',t.LOCAL_API+'register/intake#x',t.LOCAL_API+'register/intake/review?intake_id=bad'])check('denied_transport_'+passed.length,()=>assert.equal(t.admittedUrl(url),false));
check('real_client_submission_routes_admitted',()=>{
  const source=fs.readFileSync(path.join(D,'src/features/module01aIntegration/client.ts'),'utf8');
  const routes=[...source.matchAll(/this\.call\('(register\/[^']+|csrf-token)'/g)].map(v=>v[1]);
  for(const r of routes.filter(v=>!['register/intake/correction-begin','register/intake/retake','register/intake/resubmit'].includes(v)))assert.equal(t.admittedUrl(t.LOCAL_API+r),true,r);
  assert.equal(t.admittedUrl(t.LOCAL_API+'register/intake/review?intake_id='+'a'.repeat(32)),true);
});
check('loopback_override_refuses_release_and_other_hosts',()=>{
  const c=load(path.join(__dirname,'localExpoGo.ts'));
  assert.equal(c.localExpoGoBase(false,'1',valid.apiBase),null);
  assert.equal(c.localExpoGoBase(true,'1','https://oroconnect.tech/api/index.php'),null);
  assert.equal(c.localExpoGoBase(true,'1',valid.apiBase),valid.apiBase);
});
check('cloud_and_native_build_profiles_refused',()=>{
  const config=require('./app.config.cjs'),before={...process.env};
  try {
    for(const k of Object.keys(process.env))if(k.startsWith('OROCONNECT_')||k.startsWith('EAS_'))delete process.env[k];
    Object.assign(process.env,{EXPO_PUBLIC_NATIVE_REGISTRATION_ACCEPTANCE:'1',EXPO_PUBLIC_LOCAL_EXPO_GO:'1',EXPO_PUBLIC_UNIFIED_API_BASE:valid.apiBase});
    assert.equal(config({config:{}}).extra.fictionalOnly,true);
    process.env.EAS_BUILD='true';assert.throws(()=>config({config:{}}),/NO_BUILD/);delete process.env.EAS_BUILD;
    process.env.OROCONNECT_OFFICIAL_RELEASE_BUILD='1';assert.throws(()=>config({config:{}}),/NO_BUILD/);
  } finally {for(const k of Object.keys(process.env))if(!(k in before))delete process.env[k];Object.assign(process.env,before);}
});
(async()=>{
  let calls=0;const fetcher=t.localFetcher(async()=>{calls++;return {redirected:false,url:t.LOCAL_API+'register/intake'};});
  for(const init of [{},{method:'POST',credentials:'omit',redirect:'error'},{method:'DELETE',credentials:'include',redirect:'error'},{method:'POST',credentials:'include',redirect:'follow'}])await assert.rejects(fetcher(t.LOCAL_API+'register/intake',init),/TRANSPORT_DENIED/);
  assert.equal(calls,0);passed.push('denied_requests_never_reach_transport');
  await fetcher(t.LOCAL_API+'register/intake',{method:'POST',credentials:'include',redirect:'error'});assert.equal(calls,1);passed.push('admitted_request_dispatched_once_without_retry');
  for(const result of [{redirected:true,url:t.LOCAL_API+'register/intake'},{redirected:false,url:'https://oroconnect.tech/api/index.php/register/intake'}])await assert.rejects(t.localFetcher(async()=>result)(t.LOCAL_API+'register/intake',{credentials:'include',redirect:'error'}),/REDIRECT_DENIED/);
  passed.push('redirects_rejected');
  const inventory=JSON.parse(fs.readFileSync(path.join(B,'releases/android-final-v16-20261211-r2/SOURCE-INVENTORY.json'),'utf8')).inventory;
  const delta=new Set(['app.config.js','eas.json','index.js','package.json','src/config/localExpoGo.ts']);
  for(const row of inventory)if(!delta.has(row.path))assert.equal(crypto.createHash('sha256').update(fs.readFileSync(path.join(D,row.path))).digest('hex'),row.sha256,row.path);
  passed.push('239_frozen_application_native_and_security_members_identical');
  assert.equal(fs.readFileSync(path.join(D,'NativeRegistrationAcceptance.tsx'),'utf8'),fs.readFileSync(path.join(__dirname,'NativeRegistrationAcceptance.tsx'),'utf8'));
  const receipt={status:'NATIVE_TEST_HARNESS_OFFLINE_CHECKS_PASS',checks:passed,checks_passed:passed.length,native_tests_executed:false,http_requests:0,backend_or_database_tests_repeated:false,gmail_sent:0,sms_sent:0,production_changed:false,new_builds:0};
  fs.writeFileSync(path.join(B,'docs/verification/native-registration-harness-offline-20261211-r1.json'),JSON.stringify(receipt,null,2)+'\n');
  console.log(JSON.stringify(receipt));
})().catch(()=>{console.error('NATIVE_HARNESS_OFFLINE_CHECK_STOP');process.exitCode=1;});
