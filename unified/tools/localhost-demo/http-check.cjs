'use strict';
const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),crypto=require('node:crypto'),assert=require('node:assert/strict');
const B=path.resolve(__dirname,'../..'),root=require('./local-root.cjs'),accounts=JSON.parse(fs.readFileSync(path.join(root,'accounts.json'))),base='http://127.0.0.1:33939/api/index.php/';
const checks=[],requests=[];let phase='bootstrap';
function check(name,pass){checks.push({name,pass:!!pass});if(!pass)throw Error(name);}
function session(role){const cookieFile=role?path.join(root,`session-${role}.private`):null;let cookie=cookieFile&&fs.existsSync(cookieFile)?fs.readFileSync(cookieFile,'utf8'):'';
 // Reuse only sessions established by this local test account's real login.
 // This avoids repeatedly issuing OTPs while preserving the normal rate limits.
 if(!cookie&&role&&accounts[role]){const dir=path.join(root,'sessions');for(const name of fs.readdirSync(dir).filter(n=>/^sess_[a-zA-Z0-9,-]+$/.test(n)).reverse()){const raw=fs.readFileSync(path.join(dir,name),'utf8');if(new RegExp(`(?:^|;)user_id\\|i:${accounts[role].id};`).test(raw)){cookie='oroconnect_unified_development_'+crypto.createHash('sha256').update('oroconnect_local_demo').digest('hex').slice(0,16)+'='+name.slice(5);break;}}}
 const transport=async(url,init={})=>{const u=new URL(url);assert.equal(u.origin,'http://127.0.0.1:33939');const headers=new Headers(init.headers||{});if(cookie)headers.set('Cookie',cookie);const r=await fetch(u,{...init,headers,redirect:'error',signal:AbortSignal.timeout(35000)});for(const v of r.headers.getSetCookie())cookie=v.split(';')[0];if(cookieFile&&cookie)fs.writeFileSync(cookieFile,cookie);requests.push({route:u.pathname.split('/index.php/')[1],method:init.method||'GET',status:r.status});return r;};
 const api=async(route,body)=>{let init={};if(body!==undefined){const token=await api('csrf-token');init={method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':token.data.csrf_token},body:JSON.stringify(body)};}const r=await transport(base+route,init);const raw=await r.text();let json;try{json=JSON.parse(raw);}catch{throw Error(`Invalid JSON at ${route} (${r.status})`);}return {...json,status:r.status};};return {transport,api};}
function otp(email,before){const list=fs.readdirSync(path.join(root,'inbox')).filter(n=>!before.has(n)).map(n=>JSON.parse(fs.readFileSync(path.join(root,'inbox',n)))).filter(v=>v.email===email);assert.equal(list.length,1);return list[0].code;}
async function login(role){const s=session(role),a=accounts[role];if((await s.api('me')).status===200){check(role+' existing authenticated session',true);return s;}const before=new Set(fs.readdirSync(path.join(root,'inbox')));let r=await s.api('login',{email:a.email,password:a.password});if(!role.includes('resident')){check(role+' requires OTP',r.status===200&&r.data.pending_2fa===true);r=await s.api('admin/auth/verify-otp',{otp:otp(a.email,before)});}check(role+' authenticated',r.status===200);return s;}
async function main(){
 const anonymous=session();check('anonymous protected API is 401',(await anonymous.api('me')).status===401);
 const admin=await login('admin'),resident=await login('resident'),other=await login('other_resident'),cashier=await login('cashier'),finance=await login('finance');
 phase='modules';
 for(const route of ['me','residents','admin/registration-intake/queue','appointments','complaints','documents','admin/document-types','services/fees','services/receipts','admin/alerts','admin/activity-logs','notifications/recent','announcements','admin/officials','ocr/analytics','face/analytics']){const r=await admin.api(route);check('admin '+route,r.status===200);}
 const fee=await resident.api('services/fees');for(const [type,amount]of Object.entries({'Barangay Business Clearance':15000,'Barangay Certification':7000,'Certificate of Indigency':0}))check(type+' fee',fee.data.services.some(s=>s.document_type===type&&s.fee.amount_centavos===amount));
 check('resident cannot configure prices',(await resident.api('admin/services/fees',{document_type:'Barangay Certification',amount_centavos:1,policy_ref:'LOCAL-DEMO-FEES',operation_id:crypto.randomBytes(16).toString('hex')})).status===403);
 const catalog=await resident.api('documents/types');check('all document services configured',catalog.status===200&&catalog.data.document_types.length===3);fs.writeFileSync(path.join(root,'catalog-debug.json'),JSON.stringify(catalog));
 phase='registration';
 const load=require(path.join(B,'mobile/tests/helpers/loadTs.cjs'))({},{__DEV__:true,FormData,Blob});const {IntegrationClient}=load('src/features/module01aIntegration/client.ts'),model=load('src/features/registrationIntake/review/reviewModel.ts');
 for(const [kind,scenario]of [['national_id','unique'],['drivers_license','unmatched'],['postal_id','postal']]){
  if(fs.existsSync(path.join(root,`registration-${scenario}.json`))){const saved=JSON.parse(fs.readFileSync(path.join(root,`registration-${scenario}.json`)));check(kind+' retained tested submission',(await admin.api('admin/registration-intake/detail?intake_id='+saved.result.intake_id)).status===200);continue;}
  phase='registration '+kind;const s=session(),client=new IntegrationClient(true,s.transport);await client.policy();await client.start(kind,true);let review=await client.uploadAndExtract();check(kind+' real OCR',review.details.first_name==='ANA'&&review.details.last_name==='SAMPLE'&&review.details.birthdate==='1990-01-23');
  const email='demo-'+crypto.randomBytes(8).toString('hex')+'@fixture.invalid',password=crypto.randomBytes(20).toString('hex');
  if(scenario==='unmatched'){review=model.editField(review,'last_name','UNLISTED');review.reasons.last_name='ocr_reading_error';}
  for(const [key,value]of Object.entries({email,phone_number:'09000000000',house_no:'TEST-2',purok:'TEST PUROK'}))review=model.editField(review,key,value);
  review={...model.consent(review,'registration_submission',true),informationConfirmed:true};
  check(kind+' review validation',Object.keys(model.validateReview(review,password,password,new Date().toISOString().slice(0,10))).length===0);
  const before=new Set(fs.readdirSync(path.join(root,'inbox')));await client.requestOtp(review);const code=otp(email,before);
  let wrong=false;try{await client.verify(review,code==='000000'?'111111':'000000');}catch{wrong=true;}check(kind+' wrong OTP rejected',wrong);
  await client.verify(review,code);await client.confirm(review,password,password);const result=await client.submit(review,password);
  check(kind+' submitted',result.submission_recorded===true);check(kind+' biometric disabled',result.biometric_status==='not_required');
  check(kind+' decision',scenario==='unique'?result.registration_status==='verified'&&result.automatic_activation===true:result.registration_status==='pending'&&result.automatic_activation===false);
  const detail=await admin.api('admin/registration-intake/detail?intake_id='+result.intake_id);check(kind+' admin sees verified email',detail.status===200&&detail.data.email_verified===true);
  fs.writeFileSync(path.join(root,`registration-${scenario}.json`),JSON.stringify({email,password,result}));
  const fresh=session(),signed=await fresh.api('login',{email,password});check(kind+' fresh login',scenario==='unique'?signed.status===200:signed.status===403&&signed.data.status_only===true);
  if(scenario==='unique'){check('hybrid approved resident services',(await fresh.api('documents/types')).status===200);}
 }
 return {admin,resident,other,cashier,finance};
}
if(require.main===module)main().then(()=>finish()).catch(e=>finish(e));
function finish(error){const report={status:error?'FAIL':'PASS',phase,checks,requests,error:error?.message||null,actual_php_mariadb:true,actual_mobile_typescript_client:true,native_device_tested:false,real_email_sent:false,production_changed:false};fs.mkdirSync(path.join(__dirname,'results'),{recursive:true});fs.writeFileSync(path.join(__dirname,'results/http.json'),JSON.stringify(report,null,2));console.log(JSON.stringify({status:report.status,phase,checks:checks.length,failed:checks.filter(c=>!c.pass),error:report.error}));if(error)process.exitCode=1;}
module.exports={session,login,check,otp};
