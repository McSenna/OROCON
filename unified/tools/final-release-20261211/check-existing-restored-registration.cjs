'use strict';
// Current local backend check of one previously accepted fictional case.
// Normal authentication/CSRF and captured local admin OTP remain enforced.
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict'),cp=require('node:child_process');
const B=path.resolve(__dirname,'../..'),O=path.join(B,'docs/verification/existing-restored-registration-current-20261211-r1.json');
assert.ok(!fs.existsSync(O),'PRESERVE_CURRENT_EXISTING_ACCEPTANCE');
const state=JSON.parse(fs.readFileSync(path.join(B,'docs/verification/local-development-20261210/LOCAL-SERVICES.json'))),root=path.resolve(state.private_root);
assert.equal(path.dirname(root),path.resolve(process.env.TEMP));assert.match(path.basename(root),/^oroconnect-unified-local-[a-f0-9]{16}$/);
const c=JSON.parse(fs.readFileSync(path.join(root,'configuration.json')));
assert.equal(c.environment,'isolated-development');assert.equal(c.production_enabled,false);assert.equal(c.provider_dispatch_enabled,false);assert.equal(c.mail_transport,'fake');assert.equal(c.db_host,'127.0.0.1');assert.equal(c.db_port,33975);assert.equal(c.basic_registration.synthetic_only,true);
const accounts=JSON.parse(fs.readFileSync(path.join(root,'accounts.json'))),account=JSON.parse(fs.readFileSync(path.join(root,'restored-registration-ui-20261211-r1/ACCOUNT.PRIVATE.json')));
assert.equal(accounts.admin.email,'admin@fixture.invalid');assert.match(account.email,/@fixture\.invalid$/);
const env=Object.fromEntries(Object.entries(process.env).filter(([k])=>!k.startsWith('OROCONNECT_')&&!k.startsWith('AWS_')&&!['EXPO_TOKEN','NODE_OPTIONS'].includes(k)));
env.OROCONNECT_UNIFIED_CONFIG=path.join(root,'configuration.json');
const read=cp.spawnSync('C:/xampp/php/php.exe',['-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=mbstring','-d','zend.exception_ignore_args=1','-d','display_errors=0','-d','log_errors=0',path.join(__dirname,'check-existing-restored-registration.php')],{env,encoding:'utf8',windowsHide:true,timeout:15000,maxBuffer:32768});
assert.equal(read.status,0,'EXISTING_FICTIONAL_DATABASE_CHECK');const existing=JSON.parse(read.stdout);assert.match(existing.intake_id,/^[a-f0-9]{32}$/);
const checks=[],requests=[],base='http://127.0.0.1:33939/api/index.php/';
const record=(name,ok)=>{assert.ok(ok,name);checks.push({check:name,pass:true});};
function session(){let cookie='';return async(route,body,csrf)=>{const url=new URL(base+route);assert.equal(url.origin,'http://127.0.0.1:33939');
 const response=await fetch(url,{method:body===undefined?'GET':'POST',headers:{...(cookie?{Cookie:cookie}:{}),...(body?{'Content-Type':'application/json'}:{}),...(csrf?{'X-CSRF-Token':csrf}:{})},...(body?{body:JSON.stringify(body)}:{}),redirect:'error',signal:AbortSignal.timeout(15000)});
 for(const h of response.headers.getSetCookie())cookie=h.split(';')[0];const raw=await response.text();assert.ok(raw.length<1048576);requests.push({route:route.split('?')[0],status:response.status});return{status:response.status,value:JSON.parse(raw)};};}
async function post(client,route,body){const r=await client('csrf-token');assert.match(r.value.data.csrf_token,/^[a-f0-9]{64}$/);return client(route,body,r.value.data.csrf_token);}
async function main(){
 record('existing_sealed_intake_and_manual_masterlist_activation_persist',existing.verified_masterlist_link_and_sealed_revision);
 const guest=session();let r=await guest('admin/registration-intake/detail?intake_id='+existing.intake_id);record('unauthenticated_admin_detail_denied',[401,403].includes(r.status));
 const before=new Set(fs.readdirSync(path.join(root,'inbox'))),admin=session();r=await post(admin,'login',{email:accounts.admin.email,password:accounts.admin.password});record('normal_admin_login_still_requires_otp',r.status===200&&r.value.data.pending_2fa===true);
 const codes=fs.readdirSync(path.join(root,'inbox')).filter(n=>!before.has(n)&&n.endsWith('.json')).map(n=>JSON.parse(fs.readFileSync(path.join(root,'inbox',n)))).filter(v=>v.email===accounts.admin.email);
 assert.equal(codes.length,1,'ONE_LOCAL_CAPTURED_ADMIN_CHALLENGE');r=await post(admin,'admin/auth/verify-otp',{otp:codes[0].code});record('local_admin_otp_authenticates_normally',r.status===200);
 r=await admin('admin/registration-intake/detail?intake_id='+existing.intake_id);record('current_admin_api_reads_existing_registration',r.status===200&&r.value.data.email_verified===true);
 const resident=session();r=await post(resident,'login',{email:account.email,password:account.password});record('previously_manually_activated_resident_fresh_login',r.status===200&&r.value.data.user.verification_status==='verified');
 r=await resident('me');record('fresh_resident_cookie_session_persists',r.status===200&&r.value.data.user.role==='resident');
 r=await resident('admin/registration-intake/detail?intake_id='+existing.intake_id);record('resident_cannot_use_admin_review_endpoint',[401,403].includes(r.status));
 return{status:'CURRENT_EXISTING_FICTIONAL_REGISTRATION_BACKEND_ACCEPTANCE_PASS',checks,requests,prior_complete_workflow:'docs/verification/restored-registration-http-20261211-r1.json',
  new_registrations:0,new_masterlist_records:0,new_manual_decisions:0,actual_php_mariadb_http:true,captured_local_admin_otp:true,genuine_email_sent:0,sms_sent:0,production_changed:false,credentials_printed:false};
}
main().then(r=>{fs.writeFileSync(O,JSON.stringify(r,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify({status:r.status,checks_passed:checks.length,new_registrations:0,genuine_email_sent:0,sms_sent:0,production_changed:false}));}).catch(e=>{fs.writeFileSync(O,JSON.stringify({status:'CURRENT_EXISTING_REGISTRATION_STOP_PRESERVE',checks,requests,error_class:e.name,failed_check:String(e.message).slice(0,120),production_changed:false,credentials_printed:false},null,2)+'\n',{flag:'wx'});console.error('CURRENT_EXISTING_REGISTRATION_STOP_PRESERVE');process.exitCode=1;});
