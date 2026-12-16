// Automated private HTTP fixture only. Never run as browser/manual acceptance.
const fs=require('node:fs');const path=require('node:path');const assert=require('node:assert/strict');
const fixture=process.argv[2];const host=path.resolve(__dirname,'../.build/kyc-recovery-host');
const loader=require(path.join(host,'tests/helpers/loadTs.cjs'));
const accounts=JSON.parse(fs.readFileSync(path.join(fixture,'synthetic-accounts.json')));
const base='http://127.0.0.1:33961/oroconnect/backend/kyc/';let checks=0,lastCheck='start';const trace=[];
function check(value,name){lastCheck=name;checks++;assert.ok(value,name);}
function connection(){let cookie='',token='';
  const transport=async(url,init={})=>{assert.ok(url.startsWith(base));const response=await fetch(url,{...init,headers:{...init.headers,...(cookie?{Cookie:cookie}:{})}});
    const set=response.headers.get('set-cookie');if(set)cookie=set.split(';')[0];
    const copy=await response.clone().json();trace.push({route:url.slice(base.length),status:response.status,code:copy.data?.code??null});return response;};
  const load=loader({}, {__DEV__:true,fetch:transport});const {KycClient}=load('src/features/kycFoundation/client.ts');
  return {client:new KycClient(true,transport),async raw(route,body,options={}){
    if(!token){const r=await transport(base+'csrf-token');token=(await r.json()).data.csrf_token;}
    const r=await transport(base+route,{method:body===undefined?'GET':'POST',headers:{Origin:options.origin??'http://127.0.0.1:33961',...(body===undefined?{}:{'Content-Type':'application/json','X-CSRF-Token':options.csrf===false?'':token})},body:body===undefined?undefined:typeof body==='string'?body:JSON.stringify(body)});
    return {status:r.status,value:await r.json()};
  },async auth(id){await this.client.login(accounts[id].email,accounts[id].password);const p=await this.client.policy();token='';return p;}};
}
(async()=>{
  const guest=connection();check((await guest.raw('policy')).status===401,'guest cannot read owned policy');
  check((await guest.raw('login',{...accounts[5],user_id:5})).status===422,'client identity injection denied');
  check((await guest.raw('login',accounts[5],{csrf:false})).status===403,'login requires CSRF');
  check((await guest.raw('login',accounts[5],{origin:'https://evil.invalid'})).status===403,'foreign origin denied');
  check((await guest.raw('login','{"email":"x","email":"y","password":"z"}')).status===400,'duplicate JSON denied before authentication');
  const a=connection();const policy=await a.auth(5);check(policy.synthetic_only===true&&policy.automatic_activation===false,'explicit synthetic policy');
  check(await a.client.current()===null,'no prior attempt');
  await assert.rejects(a.client.begin(false,true));checks++;const attempt=await a.client.begin(true,true);check(attempt.registration_status==='pending'&&!attempt.biometric_verified,'consented owned draft remains pending');
  const b=connection();await b.auth(6);check((await b.raw('status/'+attempt.attempt_id)).status===404,'other owner cannot read attempt');
  check((await a.raw('assess',{attempt_id:attempt.attempt_id,similarity:100})).status===422,'client score injection denied');
  const result=await a.client.syntheticAssessment();check(result.state==='manual_review_required'&&!result.biometric_verified&&!result.automatic_activation,'all mocked passes cannot approve');
  check((await a.raw('session',{attempt_id:attempt.attempt_id})).status===409,'provider session replay denied');
  check((await a.client.current()).attempt_id===attempt.attempt_id,'read-only current-attempt reconciliation');
  await a.client.logout();check((await a.raw('policy')).status===401,'logout revokes KYC scope');
  const failed=connection();await failed.auth(7);await failed.client.begin(true,true);const failure=await failed.client.syntheticAssessment();check(failure.state==='manual_review_required'&&!failure.biometric_verified,'provider failure remains manual');
  const expired=connection();await expired.auth(8);await expired.client.begin(true,true);await new Promise(r=>setTimeout(r,1200));check((await expired.client.status()).state==='expired','server expiry visible without restarting');await assert.rejects(expired.client.syntheticAssessment());checks++;
  const tampered=connection();await tampered.auth(9);await tampered.client.begin(true,true);const t=await tampered.client.syntheticAssessment();check(t.state==='manual_review_required'&&!t.biometric_verified,'tampered owned image fails closed');
  const cancelled=connection();await cancelled.auth(10);const c=await cancelled.client.begin(true,true);
  const calls=await Promise.all([cancelled.raw('session',{attempt_id:c.attempt_id}),cancelled.raw('session',{attempt_id:c.attempt_id})]);check(calls.filter(r=>r.status===200).length===1&&calls.filter(r=>r.status===409).length===1,'simultaneous requests yield exactly one session');
  const cancelledView=await cancelled.client.cancel();check(cancelledView.state==='cancelled'&&!cancelledView.biometric_verified,'cancel terminal');check((await cancelled.raw('assess',{attempt_id:c.attempt_id})).status===409,'cancel cannot be assessed');
  console.log(JSON.stringify({checks,failures:0,transport:'actual mobile TypeScript client -> loopback PHP -> disposable MariaDB',provider:'mocked only',genuine_verification:'NOT TESTED',automatic_approval:false}));
})().catch(e=>{console.error(JSON.stringify({safe_error:'KYC_HTTP_E2E_FAILED',last_completed_check:lastCheck,error_code:/^[A-Z_]+$/.test(e.message)?e.message:'MASKED',trace}));process.exitCode=1;});
