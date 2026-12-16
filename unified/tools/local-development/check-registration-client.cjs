'use strict';
// Execute the actual mobile TypeScript client against the isolated PHP/MariaDB.
// Fixed loopback, synthetic image, captured local email, no native/provider claim.
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict'),crypto=require('node:crypto');
const B=path.resolve(__dirname,'../..'),D=path.join(B,'docs/verification/local-development-20261210');
assert.ok(process.argv.length===2||['--diagnostic-r2','--localhost-continuation-r3','--private-storage-correction-r4'].includes(process.argv.slice(2).join(' ')));
const revision=process.argv.length===2?'r1':process.argv[2]==='--diagnostic-r2'?'r2':process.argv[2]==='--localhost-continuation-r3'?'r3':'r4';
if(revision==='r3'){
 const prior=JSON.parse(fs.readFileSync(path.join(D,'REGISTRATION-CLIENT-HTTP-r2.json')));
 assert.equal(prior.phase,'POLICY');assert.equal(prior.requests.length,0);
}
if(revision==='r4')assert.equal(JSON.parse(fs.readFileSync(path.join(D,'PRIVATE-IMAGE-STORAGE-CORRECTION.json'))).status,'LOCAL_PRIVATE_IMAGE_DENY_MARKER_CORRECTED');
const O=path.join(D,'REGISTRATION-CLIENT-HTTP-'+revision+'.json');
assert.ok(!fs.existsSync(O),'PRESERVE_PREVIOUS_REGISTRATION_ACCEPTANCE');
const state=JSON.parse(fs.readFileSync(path.join(D,'LOCAL-SERVICES.json')));
const root=path.resolve(state.private_root),tmp=path.resolve(process.env.TEMP);
assert.equal(path.dirname(root),tmp);assert.match(path.basename(root),/^oroconnect-unified-local-[a-f0-9]+$/);
const config=JSON.parse(fs.readFileSync(path.join(root,'configuration.json')));
assert.equal(config.environment,'isolated-development');assert.equal(config.db_host,'127.0.0.1');assert.equal(config.db_port,33975);
assert.equal(config.provider_dispatch_enabled,false);assert.equal(config.mail_transport,'fake');assert.equal(config.synthetic_approval.enabled,false);
const attempt=path.join(root,'registration-client-http-'+revision);fs.mkdirSync(attempt);
const email='client-'+crypto.randomBytes(8).toString('hex')+'@fixture.invalid',password=crypto.randomBytes(24).toString('hex');
fs.writeFileSync(path.join(attempt,'FICTIONAL-ACCOUNT.PRIVATE.json'),JSON.stringify({email,password}),{flag:'wx'});
const checks=[],requests=[];let phase='POLICY',cookie='';
const record=(name,ok)=>{checks.push({check:name,pass:!!ok});assert.ok(ok,name);};
const request=async(url,init={})=>{
 const u=new URL(url);assert.equal(u.origin,'http://127.0.0.1:33939');assert.ok(u.pathname.startsWith('/api/index.php/'));assert.equal(u.username,'');assert.equal(u.password,'');
 const headers={...init.headers,...(cookie?{Cookie:cookie}:{})};
 const r=await fetch(url,{...init,headers,redirect:'error',signal:init.signal??AbortSignal.timeout(20000)});
 for(const entry of r.headers.getSetCookie())cookie=entry.split(';')[0];
 const row={route:u.pathname.slice('/api/index.php/'.length),status:r.status};
 if((r.headers.get('content-type')||'').includes('application/json')){
  const raw=await r.clone().text();assert.ok(raw.length<=131072,'RESPONSE_BOUND');
  const body=JSON.parse(raw),code=body?.data?.code;
  if(typeof code==='string'&&/^[A-Z][A-Z0-9_]{1,100}$/.test(code))row.policy_code=code;
 }
 requests.push(row);
 return r;
};
async function main(){
 const load=require(path.join(B,'mobile/tests/helpers/loadTs.cjs'))({},{__DEV__:true,fetch:request,FormData,Blob});
 const {IntegrationClient}=load('src/features/module01aIntegration/client.ts');
 const m=load('src/features/registrationIntake/review/reviewModel.ts');
 const c=new IntegrationClient(true,request);
 await c.policy();record('explicit_synthetic_policy_and_cookie_csrf',c.syntheticOnly===true);
 phase='DRAFT';await c.start('national_id',true);record('consented_synthetic_draft',true);
 phase='FIXTURE_EXTRACTION';let s=await c.uploadAndExtract();record('mobile_multipart_fixture_extracted',s.details.first_name==='ANA'&&!!s.binding);
 s=m.editField(s,'first_name','ANNA');s.reasons.first_name='ocr_reading_error';
 s=m.editField(s,'email',email);s=m.editField(s,'phone_number','09000000000');
 s={...m.consent(s,'registration_submission',true),informationConfirmed:true};
 record('review_field_validation',Object.keys(m.validateReview(s,password,password,new Date().toISOString().slice(0,10))).length===0);
 phase='REVIEW';await c.confirm(s,password,password);record('server_review_bound_to_extraction',true);
 const before=new Set(fs.readdirSync(path.join(root,'inbox')));
 phase='EMAIL_OTP';await c.requestOtp(s);
 const messages=fs.readdirSync(path.join(root,'inbox')).filter(n=>!before.has(n)&&n.endsWith('.json')).map(n=>JSON.parse(fs.readFileSync(path.join(root,'inbox',n)))).filter(v=>v.email===email);
 record('one_captured_fictional_email_otp',messages.length===1&&/^[0-9]{6}$/.test(messages[0].code));
 await c.verify(s,messages[0].code);record('current_challenge_verified',true);
 phase='SUBMIT';const result=await c.submit(s,password);
 record('registration_pending_manual_review',result.registration_status==='pending'&&result.automatic_activation===false);
 let refused=false;try{await c.requestOtp(s);}catch{refused=true;}record('consumed_submission_cannot_issue_another_otp',refused);
}
main().then(()=>finish(null)).catch(e=>finish(e));
function finish(error){
 const pins={};for(const name of ['mobile/src/features/module01aIntegration/client.ts','mobile/src/config/localExpoGo.ts','backend/routes/api.php'])pins[name]=crypto.createHash('sha256').update(fs.readFileSync(path.join(B,name))).digest('hex');
 const report={status:error?'LOCAL_REGISTRATION_CLIENT_HTTP_STOP_PRESERVE':'LOCAL_REGISTRATION_CLIENT_HTTP_PASS',phase,checks,requests,
  error_class:error?.name??null,source_pins:pins,fictional_only:true,actual_mobile_typescript_client:true,actual_php_cookie_csrf_controller_service_mariadb:true,
  native_camera_or_biometric_execution:false,real_gmail_delivery:false,real_provider_requests:0,production_changes:0,automatic_retry:false,credentials_or_resident_values_printed:false};
 fs.writeFileSync(O,JSON.stringify(report,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(report));if(error)process.exitCode=1;
}
