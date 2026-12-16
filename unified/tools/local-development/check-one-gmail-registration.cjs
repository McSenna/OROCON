'use strict';
// One real registration email, fictional identity, isolated loopback API only.
// The OTP comes from the owner's Gmail inbox through a hidden local input helper.
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict'),crypto=require('node:crypto');
const B=path.resolve(__dirname,'../..'),O=path.join(B,'docs/verification/v15-integration-20261210-r1');
const state=JSON.parse(fs.readFileSync(path.join(B,'docs/verification/local-development-20261210/LOCAL-SERVICES.json'))),root=path.resolve(state.private_root);
assert.equal(path.dirname(root),path.resolve(process.env.TEMP));assert.match(path.basename(root),/^oroconnect-unified-local-[a-f0-9]{16}$/);
const config=JSON.parse(fs.readFileSync(path.join(root,'configuration.json'))),accounts=JSON.parse(fs.readFileSync(path.join(root,'accounts.json')));
const ref=config.registration_mail_acceptance,raw=fs.readFileSync(ref.path);assert.equal(crypto.createHash('sha256').update(raw).digest('hex'),ref.sha256);
const policy=JSON.parse(raw),directory=path.resolve(policy.private_directory),fixture=JSON.parse(fs.readFileSync(path.join(directory,'MASTERLIST.PRIVATE.json')));
assert.equal(directory,path.join(root,'genuine-registration-mail-r1'));assert.equal(config.environment,'isolated-development');assert.equal(config.production_enabled,false);assert.equal(config.provider_dispatch_enabled,false);assert.equal(config.mail_transport,'fake');assert.equal(config.db_port,33975);
assert.equal(policy.max_messages,1);assert.equal(policy.automatic_retry,false);assert.equal(fixture.fictional_identity_only,true);
const email=fs.readFileSync(path.join(B,'tools/smtp-one-email-test.php'),'utf8').match(/const ORO_SMTP_ADDRESS = '([^']+)';/)[1];
assert.equal(crypto.createHash('sha256').update(email.toLowerCase()).digest('hex'),policy.mailbox_sha256);
assert.ok(!fs.existsSync(path.join(O,'GMAIL-REGISTRATION-RESULT.json')));assert.ok(!fs.existsSync(path.join(directory,'DISPATCH-RESERVED.json')));
let phase='NORMAL_ADMIN_LOGIN',safeCode=null,issued=false;const checks=[],requests=[];
function record(check,pass){checks.push({check,pass:!!pass});assert.ok(pass,check);}
function session(){let cookie='';return async(url,init={})=>{
 const u=new URL(url);assert.equal(u.origin,'http://127.0.0.1:33939');assert.ok(u.pathname.startsWith('/api/index.php/'));
 const headers=new Headers(init.headers||{});if(cookie)headers.set('Cookie',cookie);
 const response=await fetch(u,{...init,headers,redirect:'error',signal:AbortSignal.timeout(40000)});
 for(const v of response.headers.getSetCookie())cookie=v.split(';')[0];requests.push({route:u.pathname.slice('/api/index.php/'.length),method:init.method||'GET',status:response.status});return response;
};}
const base='http://127.0.0.1:33939/api/index.php/',admin=session();
async function json(client,route,body,token){const response=await client(base+route,body===undefined?{}:{method:'POST',headers:{'Content-Type':'application/json',...(token?{'X-CSRF-Token':token}:{})},body:JSON.stringify(body)});const raw=await response.text();assert.ok(raw.length<=1048576);const result=JSON.parse(raw);safeCode=/^[A-Z_]+$/.test(result?.data?.code||'')?result.data.code:null;return{status:response.status,body:result};}
async function post(client,route,body){const p=await json(client,'csrf-token');assert.match(p.body?.data?.csrf_token||'',/^[a-f0-9]{64}$/);return json(client,route,body,p.body.data.csrf_token);}
async function main(){
 const before=new Set(fs.readdirSync(path.join(root,'inbox')));let r=await post(admin,'login',{email:accounts.admin.email,password:accounts.admin.password});record('normal_admin_login_requires_otp',r.body?.data?.pending_2fa===true);
 const codes=fs.readdirSync(path.join(root,'inbox')).filter(n=>!before.has(n)&&n.endsWith('.json')).map(n=>JSON.parse(fs.readFileSync(path.join(root,'inbox',n)))).filter(v=>v.email===accounts.admin.email);assert.equal(codes.length,1);
 r=await post(admin,'admin/auth/verify-otp',{otp:codes[0].code});record('normal_local_admin_otp_verified',r.status===200);
 phase='FICTIONAL_OCR_REVIEW';const transport=session(),load=require(path.join(B,'mobile/tests/helpers/loadTs.cjs'))({},{__DEV__:true,fetch:transport,FormData,Blob});
 const {IntegrationClient}=load('src/features/module01aIntegration/client.ts'),model=load('src/features/registrationIntake/review/reviewModel.ts'),client=new IntegrationClient(true,transport);
 const password=crypto.randomBytes(24).toString('hex');fs.writeFileSync(path.join(directory,'ACCOUNT.PRIVATE.json'),JSON.stringify({email,password,fictional_identity_only:true}),{flag:'wx'});
 await client.policy();await client.start('national_id',true);let s=await client.uploadAndExtract();record('genuine_tesseract_on_authorized_fictional_png',s.details.first_name==='ANA'&&!!s.binding);
 s=model.editField(s,'last_name',fixture.last_name);s.reasons.last_name='ocr_reading_error';s=model.editField(s,'email',email);s=model.editField(s,'phone_number','09000000000');s={...model.consent(s,'registration_submission',true),informationConfirmed:true};
 record('confirmed_information_and_current_consent_valid',Object.keys(model.validateReview(s,password,password,new Date().toISOString().slice(0,10))).length===0);await client.confirm(s,password,password);
 phase='ONE_REAL_GMAIL_OTP_REQUEST';await client.requestOtp(s);issued=true;
 const smtp=JSON.parse(fs.readFileSync(path.join(directory,'SMTP-RESULT.json')));record('actual_registration_gmail_tls_auth_data_accepted',smtp.status==='REGISTRATION_GMAIL_SMTP_ACCEPTED_INBOX_PENDING'&&smtp.tls_confirmed&&smtp.smtp_authentication_confirmed&&smtp.smtp_data_acceptance_confirmed&&smtp.message_attempts===1);
 record('dispatch_handoff_code_removed',!fs.existsSync(path.join(directory,'DISPATCH-INPUT.PRIVATE.json')));
 fs.writeFileSync(path.join(O,'GMAIL-OTP-WAITING.json'),JSON.stringify({status:'OWNER_GMAIL_INBOX_CODE_REQUIRED',reference:policy.reference,issued_at_utc:new Date().toISOString(),automatic_retry:false,code_printed:false},null,2)+'\n',{flag:'wx'});
 console.log(JSON.stringify({status:'OWNER_GMAIL_INBOX_CODE_REQUIRED',reference:policy.reference,automatic_retry:false}));
 phase='OWNER_PRIVATE_INBOX_CODE';const input=path.join(directory,'OWNER-INBOX-CODE.PRIVATE.txt'),started=Date.now();
 while(!fs.existsSync(input)){if(Date.now()-started>480000)throw Error('OWNER_INBOX_CODE_NOT_RECEIVED');await new Promise(resolve=>setTimeout(resolve,500));}
 const meta=fs.lstatSync(input);assert.ok(meta.isFile()&&!meta.isSymbolicLink()&&meta.nlink===1&&meta.size===6);let code=fs.readFileSync(input,'ascii');assert.match(code,/^[0-9]{6}$/);fs.unlinkSync(input);
 await client.verify(s,code);code=null;record('genuine_received_registration_code_verified_once',true);
 phase='SUBMISSION_AND_MANUAL_REVIEW';const receipt=await client.submit(s,password);record('persisted_manual_pending_without_biometrics_or_autoapproval',receipt.registration_status==='pending'&&receipt.workflow_state==='admin_review'&&receipt.biometric_status==='not_required'&&receipt.automatic_activation===false);
 const id=receipt.intake_id;fs.writeFileSync(path.join(directory,'INTAKE.PRIVATE.json'),JSON.stringify({intake_id:id,revision:receipt.revision,fictional_identity_only:true}),{flag:'wx'});
 const pending=session();r=await post(pending,'login',{email,password});record('pending_registration_cannot_use_resident_services',r.status===403&&r.body?.data?.status_only===true);
 r=await json(admin,'admin/registration-intake/queue');record('normal_admin_queue_contains_gmail_verified_submission',r.status===200&&r.body?.data?.some(v=>v.intake_id===id));
 r=await json(admin,'admin/registration-intake/detail?intake_id='+id);record('sealed_intake_email_proof_and_same_address',r.status===200&&r.body?.data?.email_verified===true&&r.body.data.revisions[0].details.email===email);
 r=await json(admin,'admin/registration-intake/basic-context?intake_id='+id);const context=r.body?.data;record('masterlist_match_and_assigned_staff_context',r.status===200&&context.candidate.id===fixture.resident_id&&context.manual_review_available===true&&context.evidence.length===1);
 const image=await admin(base+'admin/registration-intake/basic-evidence?intake_id='+id+'&evidence_id='+context.evidence[0].evidence_id);const bytes=Buffer.from(await image.arrayBuffer());record('authorized_encrypted_fixture_evidence_retrieval',image.status===200&&image.headers.get('cache-control').includes('no-store')&&bytes.subarray(0,8).equals(Buffer.from([137,80,78,71,13,10,26,10])));
 r=await post(admin,'admin/registration-intake/basic-decision',{intake_id:id,revision:receipt.revision,request_id:crypto.randomBytes(16).toString('hex'),decision:'approve',reason:'OWNER AUTHORIZED FICTIONAL IDENTITY GMAIL END TO END ACCEPTANCE',resident_id:fixture.resident_id,identity_document_reviewed:true,residency_verified:true,masterlist_match_confirmed:true});
 record('explicit_staff_decision_activates_fictional_account',r.status===200&&r.body?.data?.registration_status==='verified'&&r.body.data.automatic_activation===false&&r.body.data.biometric_verification_performed===false);
 const fresh=session();r=await post(fresh,'login',{email,password});record('fresh_normal_login_after_manual_activation',r.status===200&&r.body?.data?.user?.verification_status==='verified');r=await json(fresh,'me');record('authenticated_resident_session',r.status===200&&r.body?.data?.user?.role==='resident');
}
function finish(error){const report={status:error?'GMAIL_REGISTRATION_STOP_PRESERVE_NO_RETRY':'GMAIL_REGISTRATION_END_TO_END_PASS',phase,reference:policy.reference,checks,requests,safe_policy_code:error?safeCode:null,error_class:error?.name??null,real_gmail_request_completed:issued,physical_native_camera_tested:false,fictional_identity_only:true,automatic_identity_approvals:0,biometric_provider_calls:0,production_changed:false,automatic_retry:false,secrets_printed:false};fs.writeFileSync(path.join(O,'GMAIL-REGISTRATION-RESULT.json'),JSON.stringify(report,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(report));if(error)process.exitCode=1;}
main().then(()=>finish(null)).catch(error=>finish(error));
