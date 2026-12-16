'use strict';
// Actual recovered Account and Review TSX + actual intake client + existing
// isolated PHP/Tesseract/MariaDB. Native widgets and camera are substituted.
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict'),crypto=require('node:crypto');
const B=path.resolve(__dirname,'../..'),M=path.join(B,'mobile'),O=path.join(B,'docs/verification/restored-registration-http-20261211-r1.json');
const React=require(path.join(M,'node_modules/react')),renderer=require(path.join(M,'node_modules/react-test-renderer'));
global.IS_REACT_ACT_ENVIRONMENT=true;
assert.ok(!fs.existsSync(O),'PRESERVE_ACCEPTANCE');
const state=JSON.parse(fs.readFileSync(path.join(B,'docs/verification/local-development-20261210/LOCAL-SERVICES.json'))),root=path.resolve(state.private_root);
assert.equal(path.dirname(root),path.resolve(process.env.TEMP));assert.match(path.basename(root),/^oroconnect-unified-local-[a-f0-9]{16}$/);
const config=JSON.parse(fs.readFileSync(path.join(root,'configuration.json'))),accounts=JSON.parse(fs.readFileSync(path.join(root,'accounts.json')));
assert.equal(config.environment,'isolated-development');assert.equal(config.production_enabled,false);assert.equal(config.provider_dispatch_enabled,false);assert.equal(config.db_port,33975);assert.equal(config.mail_transport,'fake');assert.equal(config.basic_registration.synthetic_only,true);
const directory=path.join(root,'restored-registration-ui-20261211-r1'),fixture=JSON.parse(fs.readFileSync(path.join(directory,'MASTERLIST.PRIVATE.json')));
assert.equal(fixture.fictional_only,true);
const checks=[],requests=[];let tree,phase='ACCOUNT_FORM',code=null;
const record=(name,pass)=>{checks.push({check:name,pass:!!pass});assert.ok(pass,name);};
function session(){let cookie='';return async(url,init={})=>{
 const u=new URL(url);assert.equal(u.origin,'http://127.0.0.1:33939');assert.ok(u.pathname.startsWith('/api/index.php/'));
 const headers=new Headers(init.headers||{});if(cookie)headers.set('Cookie',cookie);
 const response=await fetch(u,{...init,headers,redirect:'error',signal:init.signal??AbortSignal.timeout(25000)});
 for(const v of response.headers.getSetCookie())cookie=v.split(';')[0];requests.push({route:u.pathname.slice('/api/index.php/'.length),method:init.method||'GET',status:response.status});return response;
};}
const base='http://127.0.0.1:33939/api/index.php/',transport=session(),admin=session();
async function json(client,route,body,token){const r=await client(base+route,body===undefined?{}:{method:'POST',headers:{'Content-Type':'application/json',...(token?{'X-CSRF-Token':token}:{})},body:JSON.stringify(body)});const raw=await r.text();assert.ok(raw.length<=1048576);const value=JSON.parse(raw);code=/^[A-Z_]+$/.test(value?.data?.code||'')?value.data.code:null;return{status:r.status,body:value};}
async function post(client,route,body){const proof=await json(client,'csrf-token');assert.match(proof.body.data.csrf_token,/^[a-f0-9]{64}$/);return json(client,route,body,proof.body.data.csrf_token);}
function inbox(email,before){return fs.readdirSync(path.join(root,'inbox')).filter(n=>!before.has(n)&&n.endsWith('.json')).map(n=>JSON.parse(fs.readFileSync(path.join(root,'inbox',n)))).filter(v=>v.email===email);}
const native=Object.fromEntries(['View','Text','TextInput','Pressable','ScrollView','Modal','Button'].map(k=>[k,k]));
native.AppState={addEventListener(){return{remove(){}};}};
const frame={RegistrationFrame:({children,step})=>React.createElement('RegistrationFrame',{step},children)};
const load=require(path.join(M,'tests/helpers/loadTs.cjs'))({
 'react-native':native,'@expo/vector-icons':{Ionicons:'Icon'},'./registrationStyles':{styles:{},progStyles:{}},
 '../registrationIntake/original/registrationStyles':{styles:{}},'./RegistrationFrame':frame,'../registrationIntake/original/RegistrationFrame':frame,
 '@/src/theme/authStyles':{authStyles:{}},
},{__DEV__:true,fetch:transport,FormData,Blob});
const Client=load('src/features/module01aIntegration/client.ts').IntegrationClient,client=new Client(true,transport);
const Account=load('src/features/registrationIntake/original/RegistrationAccountScreen.tsx').RegistrationAccountScreen;
const Review=load('src/features/module01aIntegration/IntegrationScreen.tsx').IntegrationScreen;
let memory={current:null},notices,submitted=null;
const email='restored-'+crypto.randomBytes(8).toString('hex')+'@fixture.invalid',password=crypto.randomBytes(24).toString('hex');
fs.writeFileSync(path.join(directory,'ACCOUNT.PRIVATE.json'),JSON.stringify({email,password}),{flag:'wx'});
async function edit(label,value){await renderer.act(async()=>tree.root.findAllByType('TextInput').find(x=>x.props.accessibilityLabel===label).props.onChangeText(value));}
async function press(label){const button=tree.root.findAllByType('Pressable').find(x=>x.props.accessibilityLabel===label);assert.ok(button,'EXPECTED_CONTROL');assert.equal(!!button.props.disabled,false,'CONTROL_ENABLED');await renderer.act(async()=>{button.props.onPress();});}
async function waitFor(predicate){const deadline=Date.now()+35000;while(!predicate()){assert.ok(Date.now()<deadline,'LOCAL_UI_DEADLINE');await renderer.act(async()=>{await new Promise(r=>setTimeout(r,40));});}}
const text=()=>JSON.stringify(tree.toJSON());
async function main(){
 notices=await client.policy();record('existing_synthetic_policy_no_facial_requirement',client.syntheticOnly===true&&config.basic_registration.capabilities.enhanced_facial_comparison===false);
 await renderer.act(async()=>{tree=renderer.create(React.createElement(Account,{onContinue:value=>{memory.current=value;}}));});
 for(const[label,value]of[['First name (required)',fixture.first_name],['Last name (required)',fixture.last_name],['Mobile number','09000000000'],['Email address',email],['Password',password],['Confirm password',password]])await edit(label,value);
 const beforeAccount=requests.length;await press('Continue to Step 2');record('original_account_validation_collects_values_without_otp_or_identity_request',memory.current?.email===email&&requests.length===beforeAccount);
 await renderer.act(async()=>{tree.unmount();tree=renderer.create(React.createElement(Review,{enabled:true,restored:true,configuredClient:client,initialNotices:notices,accountMemory:memory,onContinueKyc(){}}));});
 phase='GENUINE_FIXTURE_OCR';await press('[ ] Permit synthetic upload/OCR');
 const fixtureControl=tree.root.findAllByType('Pressable').find(x=>x.props.accessibilityLabel?.startsWith('Fictional national_id'));
 assert.ok(fixtureControl);await press(fixtureControl.props.accessibilityLabel);await waitFor(()=>text().includes('Face verification is optional.'));
 record('actual_php_tesseract_upload_reaches_optional_manual_step',tree.root.findByType('RegistrationFrame').props.step===3&&requests.some(x=>x.route==='register/intake/extract'&&x.status===200));
 record('no_otp_before_review',!requests.some(x=>x.route==='register/email-otp/request'));
 await press('Continue with manual verification');record('original_account_values_survive_actual_ocr',tree.root.findAllByType('TextInput').find(x=>x.props.accessibilityLabel==='last_name').props.value===fixture.last_name);
 record('original_ocr_provenance_remains_visible',text().includes('Original OCR: ')&&text().includes('SAMPLE'));
 await press('[ ] The text was read incorrectly');await press('[ ] Accept synthetic submission notice');await press('[ ] I reviewed the current details');
 await press('Confirm reviewed information');await waitFor(()=>text().includes('Information confirmed. Email verification required.'));
 record('evidence_bound_review_accepted_by_actual_backend',requests.some(x=>x.route==='register/intake/review'&&x.status===200));
 phase='CAPTURED_LOCAL_OTP';const before=new Set(fs.readdirSync(path.join(root,'inbox')));await press('Issue fake local email OTP');await waitFor(()=>text().includes('Read private synthetic inbox'));
 const codes=inbox(email,before);record('one_captured_local_otp_no_real_email',codes.length===1);await edit('Synthetic OTP',codes[0].code);await press('Verify current test OTP');await waitFor(()=>text().includes('Email verified for the current reviewed information.'));
 phase='PENDING_SUBMISSION';await press('Submit for administrator review');await waitFor(()=>text().includes('Application submitted'));
 record('pending_submission_disables_further_form_writes',tree.root.findAllByType('TextInput').length===0&&text().includes('Pending authorized administrator review'));
 const beforeAdmin=new Set(fs.readdirSync(path.join(root,'inbox')));let r=await post(admin,'login',{email:accounts.admin.email,password:accounts.admin.password});record('normal_admin_requires_otp',r.body?.data?.pending_2fa===true);
 const adminCodes=inbox(accounts.admin.email,beforeAdmin);assert.equal(adminCodes.length,1);r=await post(admin,'admin/auth/verify-otp',{otp:adminCodes[0].code});record('normal_admin_otp_session',r.status===200);
 phase='ADMIN_QUEUE_AND_EVIDENCE';let queue=await json(admin,'admin/registration-intake/queue');assert.equal(queue.status,200);
 for(const row of queue.body.data){const detail=await json(admin,'admin/registration-intake/detail?intake_id='+row.intake_id);if(detail.body?.data?.revisions?.[0]?.details?.email===email){submitted={id:row.intake_id,detail:detail.body.data};break;}}
 record('mobile_form_submission_persisted_and_visible_to_normal_admin',!!submitted&&submitted.detail.email_verified===true);
 const ctx=await json(admin,'admin/registration-intake/basic-context?intake_id='+submitted.id),review=ctx.body.data;
 record('actual_masterlist_matches_fictional_resident',ctx.status===200&&review.candidate.id===fixture.resident_id&&review.evidence.length===1);
 const evidence=await admin(base+'admin/registration-intake/basic-evidence?intake_id='+submitted.id+'&evidence_id='+review.evidence[0].evidence_id);const bytes=Buffer.from(await evidence.arrayBuffer());
 record('authorized_admin_decrypts_stored_identity_fixture',evidence.status===200&&evidence.headers.get('cache-control').includes('no-store')&&bytes.subarray(0,8).equals(Buffer.from([137,80,78,71,13,10,26,10])));
 const fresh=session();r=await post(fresh,'login',{email,password});record('pending_account_cannot_access_services',r.status===403&&r.body?.data?.status_only===true);
 phase='MANUAL_APPROVAL_ACTIVATION_LOGIN';r=await post(admin,'admin/registration-intake/basic-decision',{intake_id:submitted.id,revision:review.revision,request_id:crypto.randomBytes(16).toString('hex'),decision:'approve',reason:'ISOLATED FICTIONAL RESTORED UI ACCEPTANCE ONLY',resident_id:fixture.resident_id,identity_document_reviewed:true,residency_verified:true,masterlist_match_confirmed:true});
 record('manual_staff_activation_no_automatic_biometric_approval',r.status===200&&r.body?.data?.registration_status==='verified'&&r.body.data.automatic_activation===false&&r.body.data.biometric_verification_performed===false);
 const activated=session();r=await post(activated,'login',{email,password});record('fresh_activated_resident_login',r.status===200&&r.body?.data?.user?.verification_status==='verified');r=await json(activated,'me');record('authenticated_resident_cookie_session',r.status===200&&r.body?.data?.user?.role==='resident');
}
async function finish(error){if(tree)await renderer.act(async()=>tree.unmount());const result={status:error?'RESTORED_REGISTRATION_HTTP_STOP_PRESERVE':'RESTORED_REGISTRATION_FORM_HTTP_ADMIN_ACCEPTANCE_PASS',phase,checks,requests,safe_code:error?code:null,error_class:error?.name??null,actual_account_and_review_tsx:true,actual_intake_client:true,actual_tesseract_php_mariadb:true,native_widgets_substituted:true,native_camera_tested:false,real_gmail_delivery:false,captured_local_otp:true,emails_sent:0,sms_sent:0,fictional_only:true,production_changed:false,automatic_retry:false,credentials_printed:false};fs.writeFileSync(O,JSON.stringify(result,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify({status:result.status,phase,checks_passed:checks.filter(x=>x.pass).length,checks_failed:checks.filter(x=>!x.pass).length,safe_code:result.safe_code,error_class:result.error_class,native_widgets_substituted:true,real_gmail_delivery:false,emails_sent:0,sms_sent:0,production_changed:false}));if(error)process.exitCode=1;}
main().then(()=>finish(null)).catch(error=>finish(error));
