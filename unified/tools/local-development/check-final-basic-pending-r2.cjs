'use strict';
// Actual TS intake/OCR/OTP flow on the existing fictional localhost database.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),assert=require('node:assert/strict');
const B=path.resolve(__dirname,'../..'),D=path.join(B,'docs/verification/local-development-20261210'),O=path.join(D,'FINAL-BASIC-UI-PENDING-r2.json');assert.ok(!fs.existsSync(O));
const state=JSON.parse(fs.readFileSync(path.join(D,'LOCAL-SERVICES.json'))),root=path.resolve(state.private_root),c=JSON.parse(fs.readFileSync(path.join(root,'configuration.json')));
assert.equal(path.dirname(root),path.resolve(process.env.TEMP));assert.equal(c.environment,'isolated-development');assert.equal(c.db_port,33975);assert.equal(c.production_enabled,false);assert.equal(c.provider_dispatch_enabled,false);assert.equal(c.mail_transport,'fake');
let cookie='',csrf=null;const checks=[];let accountCreated=false;
const transport=async(url,init={})=>{const u=new URL(url);assert.equal(u.origin,'http://127.0.0.1:33939');const headers=new Headers(init.headers||{});if(cookie)headers.set('Cookie',cookie);const response=await fetch(u,{...init,headers,redirect:'error',signal:AbortSignal.timeout(20000)});for(const value of response.headers.getSetCookie())cookie=value.split(';')[0];return response;};
const load=require(path.join(B,'mobile/tests/helpers/loadTs.cjs'))({},{__DEV__:true,fetch:transport,FormData,Blob});const {IntegrationClient}=load('src/features/module01aIntegration/client.ts'),model=load('src/features/registrationIntake/review/reviewModel.ts');
function check(name,pass){checks.push({check:name,pass:!!pass});assert.ok(pass,name);}
async function main(){
 const client=new IntegrationClient(true,transport);await client.policy();await client.start('national_id',true);let s=await client.uploadAndExtract();check('actual_tesseract_fixture_and_encrypted_intake',s.details.first_name==='ANA'&&!!s.binding);
 const email='final-basic-ui-'+crypto.randomBytes(8).toString('hex')+'@fixture.invalid',password=crypto.randomBytes(24).toString('hex');
 s=model.editField(s,'last_name','FIXTURE'+crypto.randomBytes(6).toString('hex').replace(/[0-9a-f]/g,n=>String.fromCharCode(65+parseInt(n,16))));s.reasons.last_name='other';s=model.editField(s,'email',email);s=model.editField(s,'phone_number','09000000000');s={...model.consent(s,'registration_submission',true),informationConfirmed:true};check('actual_review_model_valid',Object.keys(model.validateReview(s,password,password,new Date().toISOString().slice(0,10))).length===0);
 await client.confirm(s,password,password);const before=new Set(fs.readdirSync(path.join(root,'inbox')));await client.requestOtp(s);
 const messages=fs.readdirSync(path.join(root,'inbox')).filter(name=>!before.has(name)&&name.endsWith('.json')).map(name=>JSON.parse(fs.readFileSync(path.join(root,'inbox',name)))).filter(message=>message.email===email);check('one_captured_local_challenge',messages.length===1);
 let denied=false;try{await client.verify(s,messages[0].code==='000000'?'111111':'000000');}catch{denied=true;}check('wrong_code_denied',denied);
 await client.verify(s,messages[0].code);check('correct_bound_code_verified',true);
 const result=await client.submit(s,password);check('fixture_submission_pending_manual_review',result.registration_status==='pending'&&result.workflow_state==='admin_review'&&result.biometric_status==='not_required'&&result.automatic_activation===false);accountCreated=true;const p=path.join(root,'final-basic-ui-pending-r1');fs.mkdirSync(p);fs.writeFileSync(path.join(p,'ACCOUNT.PRIVATE.json'),JSON.stringify({fictional_only:true,email,password,intake_id:result.intake_id}),{flag:'wx'});
}
main().then(()=>finish(null)).catch(finish);
function finish(error){const result={status:error?'BASIC_OTP_LOCAL_REGRESSION_STOP_PRESERVE':'ACTUAL_TS_TESSERACT_PHP_MARIADB_CAPTURED_OTP_REGRESSION_PASS',checks,error_class:error?.name??null,real_email_sent:0,new_accounts:accountCreated?1:0,service_records_created:0,production_changed:false,native_camera_tested:false,basic_production_transport_tested:false};fs.writeFileSync(O,JSON.stringify(result,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(result));if(error)process.exitCode=1;}
