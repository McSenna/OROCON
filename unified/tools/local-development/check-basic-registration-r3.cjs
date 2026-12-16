'use strict';
// Real TypeScript intake client/Tesseract/PHP/MariaDB/admin sessions. No native camera or real email claim.
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict'),crypto=require('node:crypto');
const B=path.resolve(__dirname,'../..'),D=path.join(B,'docs/verification/local-development-20261210'),O=path.join(D,'BASIC-REGISTRATION-ACTUAL-HTTP-r3.json');
assert.ok(!fs.existsSync(O));const state=JSON.parse(fs.readFileSync(path.join(D,'LOCAL-SERVICES.json'))),root=path.resolve(state.private_root);
assert.equal(path.dirname(root),path.resolve(process.env.TEMP));assert.match(path.basename(root),/^oroconnect-unified-local-[a-f0-9]{16}$/);
const config=JSON.parse(fs.readFileSync(path.join(root,'configuration.json'))),accounts=JSON.parse(fs.readFileSync(path.join(root,'accounts.json'))),fixtures=JSON.parse(fs.readFileSync(path.join(root,'BASIC-MASTERLIST-FIXTURES-r2.PRIVATE.json')));
assert.equal(config.environment,'isolated-development');assert.equal(config.production_enabled,false);assert.equal(config.provider_dispatch_enabled,false);assert.equal(config.db_port,33975);assert.equal(config.mail_transport,'fake');assert.equal(config.basic_registration.synthetic_only,true);assert.equal(config.basic_registration.capabilities.enhanced_facial_comparison,false);
const checks=[],requests=[],created=[];let phase='NORMAL_ADMIN_AUTH',currentCode=null;
function record(check,pass){checks.push({check,pass:!!pass});assert.ok(pass,check);}
function session(){let cookie='';return async(url,init={})=>{
 const u=new URL(url);assert.equal(u.origin,'http://127.0.0.1:33939');assert.ok(u.pathname.startsWith('/api/index.php/'));
 const h=new Headers(init.headers||{});if(cookie)h.set('Cookie',cookie);
 const response=await fetch(u,{...init,headers:h,redirect:'error',signal:AbortSignal.timeout(20000)});
 for(const value of response.headers.getSetCookie())cookie=value.split(';')[0];
 requests.push({route:u.pathname.slice('/api/index.php/'.length),method:init.method||'GET',status:response.status});return response;
};}
const base='http://127.0.0.1:33939/api/index.php/',admin=session();
async function json(client,route,body,token){
 const response=await client(base+route,body===undefined?{}:{method:'POST',headers:{'Content-Type':'application/json',...(token?{'X-CSRF-Token':token}:{})},body:JSON.stringify(body)});
 const raw=await response.text();assert.ok(raw.length<=1048576);const result=JSON.parse(raw);currentCode=/^[A-Z_]+$/.test(result?.data?.code||'')?result.data.code:null;return {status:response.status,body:result};
}
async function post(client,route,body){const proof=await json(client,'csrf-token');assert.match(proof.body?.data?.csrf_token||'',/^[a-f0-9]{64}$/);return json(client,route,body,proof.body.data.csrf_token);}
function latestOtp(email,before){return fs.readdirSync(path.join(root,'inbox')).filter(n=>!before.has(n)&&n.endsWith('.json')).map(n=>JSON.parse(fs.readFileSync(path.join(root,'inbox',n)))).filter(v=>v.email===email);}
async function adminLogin(){const before=new Set(fs.readdirSync(path.join(root,'inbox')));const response=await post(admin,'login',{email:accounts.admin.email,password:accounts.admin.password});record('normal_admin_login_requires_otp',response.body?.data?.pending_2fa===true);const codes=latestOtp(accounts.admin.email,before);assert.equal(codes.length,1);const verified=await post(admin,'admin/auth/verify-otp',{otp:codes[0].code});record('normal_captured_admin_otp_verified',verified.status===200);}
async function main(){
 await adminLogin();let r=await json(admin,'admin/registration-intake/basic-capabilities');record('basic_server_capabilities_independent_of_faces',r.status===200&&r.body?.data?.selfie_required===false&&r.body?.data?.facial_comparison_required===false&&r.body?.data?.capabilities?.enhanced_facial_comparison===false);
 const resident=session();r=await post(resident,'login',{email:accounts.resident.email,password:accounts.resident.password});assert.equal(r.status,200);
 r=await json(resident,'admin/registration-intake/basic-capabilities');record('resident_cannot_read_manual_review_capability',r.status===403);
 const attempt=path.join(root,'basic-registration-http-r3');fs.mkdirSync(attempt);
 for(const scenario of ['approve','reject']){
  phase=scenario.toUpperCase()+'_INTAKE';const transport=session();
  const load=require(path.join(B,'mobile/tests/helpers/loadTs.cjs'))({},{__DEV__:true,fetch:transport,FormData,Blob});
  const {IntegrationClient}=load('src/features/module01aIntegration/client.ts'),model=load('src/features/registrationIntake/review/reviewModel.ts'),client=new IntegrationClient(true,transport);
  const email='basic-'+crypto.randomBytes(8).toString('hex')+'@fixture.invalid',password=crypto.randomBytes(24).toString('hex');
  fs.writeFileSync(path.join(attempt,scenario+'-ACCOUNT.PRIVATE.json'),JSON.stringify({email,password}),{flag:'wx'});
  await client.policy();await client.start('national_id',true);let s=await client.uploadAndExtract();record(scenario+'_genuine_tesseract_fixture_and_encrypted_intake',s.details.first_name==='ANA'&&!!s.binding);
  s=model.editField(s,'last_name',fixtures[scenario].last_name);s.reasons.last_name='ocr_reading_error';s=model.editField(s,'email',email);s=model.editField(s,'phone_number','09000000000');s={...model.consent(s,'registration_submission',true),informationConfirmed:true};
  record(scenario+'_review_field_validation',Object.keys(model.validateReview(s,password,password,new Date().toISOString().slice(0,10))).length===0);
  await client.confirm(s,password,password);const before=new Set(fs.readdirSync(path.join(root,'inbox')));await client.requestOtp(s);const codes=latestOtp(email,before);record(scenario+'_one_captured_email_otp',codes.length===1);
  let denied=false;try{await client.verify(s,codes[0].code==='000000'?'111111':'000000');}catch{denied=true;}record(scenario+'_wrong_otp_rejected',denied);
  await client.verify(s,codes[0].code);const result=await client.submit(s,password);record(scenario+'_submitted_pending_no_autoactivation',result.registration_status==='pending'&&result.automatic_activation===false);record(scenario+'_submission_enters_manual_queue',result.workflow_state==='admin_review'&&result.biometric_status==='not_required');created.push({scenario,intake:result.intake_id});
  const fresh=session();r=await post(fresh,'login',{email,password});record(scenario+'_pending_cannot_access_resident_services',r.status===403&&r.body?.data?.status_only===true);
  let queue=await json(admin,'admin/registration-intake/queue');record(scenario+'_normal_admin_queue_contains_submission',queue.status===200&&queue.body.data.some(v=>v.intake_id===result.intake_id));
  const detail=await json(admin,'admin/registration-intake/detail?intake_id='+result.intake_id);record(scenario+'_admin_otp_proof_and_sealed_information_visible',detail.status===200&&detail.body.data.email_verified===true&&detail.body.data.revisions[0].details.email===email);
  r=await json(fresh,'registration/status');record(scenario+'_pending_manual_review_not_mandatory_face',r.status===200&&r.body?.data?.next_action==='manual_review');
  const context=await json(admin,'admin/registration-intake/basic-context?intake_id='+result.intake_id),review=context.body?.data;
  record(scenario+'_assigned_context_and_server_masterlist',context.status===200&&review.intake_id===result.intake_id&&review.revision===1&&review.manual_review_available===true&&review.candidate.id===fixtures[scenario].resident_id&&review.evidence.length===1);
  r=await json(resident,'admin/registration-intake/basic-context?intake_id='+result.intake_id);record(scenario+'_resident_denied_staff_context',r.status===403);
  const evidenceId=review.evidence[0].evidence_id;
  let image=await admin(base+'admin/registration-intake/basic-evidence?intake_id='+result.intake_id+'&evidence_id='+evidenceId);
  const imageBytes=Buffer.from(await image.arrayBuffer());record(scenario+'_actual_authenticated_evidence_decrypt',image.status===200&&image.headers.get('content-type')==='image/png'&&image.headers.get('cache-control').includes('no-store')&&imageBytes.subarray(0,8).equals(Buffer.from([137,80,78,71,13,10,26,10])));
  r=await json(resident,'admin/registration-intake/basic-evidence?intake_id='+result.intake_id+'&evidence_id='+evidenceId);record(scenario+'_resident_denied_staff_evidence',r.status===403);
  r=await json(admin,'admin/registration-intake/basic-evidence?intake_id='+result.intake_id+'&evidence_id='+('f'.repeat(32)));record(scenario+'_unbound_evidence_denied',r.status===404);
  const request={intake_id:result.intake_id,revision:1,request_id:crypto.randomBytes(16).toString('hex'),decision:scenario,reason:'FICTIONAL BASIC MANUAL REVIEW ACCEPTANCE ONLY',resident_id:scenario==='approve'?fixtures[scenario].resident_id:null,identity_document_reviewed:scenario==='approve',residency_verified:scenario==='approve',masterlist_match_confirmed:scenario==='approve'};
  r=await post(resident,'admin/registration-intake/basic-decision',request);record(scenario+'_unauthorized_resident_decision_denied',r.status===403);
  r=await post(admin,'admin/registration-intake/basic-decision',{...request,revision:2});record(scenario+'_stale_revision_denied',r.status===409);
  if(scenario==='approve'){
   r=await post(admin,'admin/registration-intake/basic-decision',{...request,masterlist_match_confirmed:false});record('approval_requires_explicit_staff_attestations',r.status===422);
   r=await post(admin,'admin/registration-intake/basic-decision',{...request,resident_id:fixtures.reject.resident_id});record('unrelated_masterlist_cannot_be_selected',r.status===409);
  }
  phase=scenario.toUpperCase()+'_MANUAL_DECISION';r=await post(admin,'admin/registration-intake/basic-decision',request);
  record(scenario+'_actual_manual_decision_committed',r.status===200&&r.body?.data?.registration_status===(scenario==='approve'?'verified':'rejected')&&r.body.data.automatic_activation===false&&r.body.data.biometric_verification_performed===false);
  r=await post(admin,'admin/registration-intake/basic-decision',request);record(scenario+'_exact_replay_no_second_decision',r.status===200&&r.body?.data?.replayed===true);
  r=await post(admin,'admin/registration-intake/basic-decision',{...request,reason:'CHANGED FICTIONAL REASON'});record(scenario+'_same_key_changed_payload_denied',r.status===409);
  const final=session();r=await post(final,'login',{email,password});
  record(scenario+'_normal_fresh_login_matches_staff_decision',scenario==='approve'?r.status===200&&r.body?.data?.user?.verification_status==='verified':r.status===403);
  r=await json(final,'me');record(scenario+'_resident_session_only_after_approval',scenario==='approve'?r.status===200&&r.body?.data?.user?.role==='resident':r.status===401);
  queue=await json(admin,'admin/registration-intake/queue');record(scenario+'_decided_registration_removed_from_pending_queue',queue.status===200&&!queue.body.data.some(v=>v.intake_id===result.intake_id));
 }
}
function finish(error){const report={status:error?'BASIC_REGISTRATION_HTTP_STOP_PRESERVE':'ACTUAL_BASIC_MANUAL_REGISTRATION_HTTP_PASS',phase,checks,requests,error_class:error?.name??null,safe_policy_code:error?currentCode:null,new_fictional_registrations:created.length,actual_typescript_client:true,actual_tesseract:true,actual_php_mariadb:true,normal_admin_cookie_csrf_and_captured_otp:true,native_camera_tested:false,real_gmail_delivery:false,biometric_provider_calls:0,automatic_identity_approvals:0,production_changed:false,automatic_retry:false,credentials_or_resident_values_printed:false};fs.writeFileSync(O,JSON.stringify(report,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(report));if(error)process.exitCode=1;}
main().then(()=>finish(null)).catch(e=>finish(e));
