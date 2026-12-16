'use strict';
// Actual mobile screen logic + Axios/CSRF + PHP/MariaDB. Native widgets alone
// are replaced with inert host components;this is not an Android runtime test.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),assert=require('node:assert/strict'),{createRequire}=require('node:module');
assert.ok(process.argv.length===2||process.argv.length===3&&['--document-only','--document-platform-correction-r2','--document-fee-contract-correction-r3','--document-isolation-r4','--v14-readiness-r5','--v14-policy-window-r6'].includes(process.argv[2]),'KNOWN_SCREEN_ACCEPTANCE_REQUIRED');
const documentOnly=!!process.argv[2],documentRevision=process.argv[2]==='--v14-policy-window-r6'?'r6':process.argv[2]==='--v14-readiness-r5'?'r5':process.argv[2]==='--document-isolation-r4'?'r4':process.argv[2]==='--document-fee-contract-correction-r3'?'r3':process.argv[2]==='--document-platform-correction-r2'?'r2':'r1';
const v14=['--v14-readiness-r5','--v14-policy-window-r6'].includes(process.argv[2]);
const B=path.resolve(__dirname,'../..'),D=path.join(B,'docs/verification/local-development-20261210'),O=path.join(D,documentOnly?'MOBILE-DOCUMENT-SCREEN-HTTP-'+documentRevision+'.json':'MOBILE-SCREEN-HTTP-r1.json');
if(documentRevision==='r2')assert.equal(JSON.parse(fs.readFileSync(path.join(D,'DOCUMENT-SCREEN-PLATFORM-PROBE.json'))).application_source_changed,false);
if(documentRevision==='r3'){
 const previous=JSON.parse(fs.readFileSync(path.join(D,'MOBILE-DOCUMENT-SCREEN-HTTP-r2.json')));assert.ok(previous.requests.every(r=>r.route!=='document/create'));
 assert.match(fs.readFileSync(path.join(B,'mobile/src/types/document.ts'),'utf8'),/fee\?: \{ id: string;/);
}
assert.ok(!fs.existsSync(O),'PRESERVE_MOBILE_SCREEN_ACCEPTANCE');
if(documentRevision==='r6'){
 const stopped=JSON.parse(fs.readFileSync(path.join(D,'MOBILE-DOCUMENT-SCREEN-HTTP-r5.json')));
 assert.ok(stopped.requests.every(r=>r.route!=='document/create'));
 assert.equal(JSON.parse(fs.readFileSync(path.join(D,'DOCUMENT-V14-FICTIONAL-WINDOW.json'))).only_changed_field,'document_service_policy.expires_at');
}
const state=JSON.parse(fs.readFileSync(path.join(D,'LOCAL-SERVICES.json'))),root=path.resolve(state.private_root);
assert.ok((v14?['LOCALHOST_ONLY_READY','LOCALHOST_ONLY_RUNNING_READINESS_PENDING']:['LOCALHOST_ONLY_READY']).includes(state.status));assert.equal(path.dirname(root),path.resolve(process.env.TEMP));assert.match(path.basename(root),/^oroconnect-unified-local-[a-f0-9]+$/);
const configuration=JSON.parse(fs.readFileSync(path.join(root,'configuration.json'))),accounts=JSON.parse(fs.readFileSync(path.join(root,'accounts.json')));
assert.equal(configuration.environment,'isolated-development');assert.equal(configuration.production_enabled,false);assert.equal(configuration.provider_dispatch_enabled,false);assert.equal(configuration.mail_transport,'fake');assert.equal(configuration.db_host,'127.0.0.1');assert.equal(configuration.db_port,33975);
for(const role of ['admin','resident'])assert.equal(accounts[role].email,role+'@fixture.invalid');
const residentAccount=v14||documentRevision==='r4'?JSON.parse(fs.readFileSync(path.join(root,v14?'DOCUMENT-V14-SCREEN-ACCOUNT.PRIVATE.json':'DOCUMENT-SCREEN-ACCOUNT.PRIVATE.json'))):accounts.resident;
if(v14||documentRevision==='r4'){assert.equal(residentAccount.fictional_only,true);assert.equal(residentAccount.synthetic_verified_transaction_fixture_not_kyc_acceptance,true);assert.match(residentAccount.email,/^document-screen-[a-f0-9]+@fixture\.invalid$/);assert.notEqual(residentAccount.id,accounts.resident.id);}
const requireMobile=createRequire(path.join(B,'mobile/package.json')),React=requireMobile('react'),renderer=requireMobile('react-test-renderer'),axios=requireMobile('axios');
global.IS_REACT_ACT_ENVIRONMENT=true;
const checks=[],requests=[],alerts=[],responses={};let phase='NORMAL_RESIDENT_LOGIN',tree;
let lastDocumentPayload;
function record(check,pass){checks.push({check,pass:!!pass});assert.ok(pass,check);}
const pin=file=>crypto.createHash('sha256').update(fs.readFileSync(file)).digest('hex'),privatePins={};for(const n of ['accounts.json','configuration.json'])privatePins[n]=pin(path.join(root,n));
function session(){let cookie='';return async(route,method='GET',body,extra={})=>{
 assert.ok(typeof route==='string'&&route.startsWith('/')&&!route.startsWith('//')&&!route.includes('..'));
 const url=new URL('http://127.0.0.1:33939/api/index.php'+route);assert.equal(url.origin,'http://127.0.0.1:33939');
 const headers=new Headers(extra.headers||{});headers.set('Accept','application/json');if(cookie)headers.set('Cookie',cookie);
 if(body instanceof FormData)headers.delete('Content-Type');else if(body!==undefined&&!headers.has('Content-Type'))headers.set('Content-Type','application/json');
 const r=await fetch(url,{method,body:body===undefined?undefined:typeof body==='string'||body instanceof FormData?body:JSON.stringify(body),headers,redirect:'error',signal:AbortSignal.timeout(15000)});
 for(const item of r.headers.getSetCookie())cookie=item.split(';')[0];
 const raw=await r.text();assert.ok(raw.length<1048576);let data=JSON.parse(raw);
 requests.push({route:url.pathname.slice('/api/index.php/'.length),method,http_status:r.status});
 if(r.status===200&&['/appointment/create','/complaint/create','/document/create','/documents/types'].includes(route))responses[route]=data;
 return{status:r.status,raw,data};
};}
const resident=session(),admin=session();
async function post(client,route,body){const proof=await client('/csrf-token');assert.equal(proof.status,200);assert.match(proof.data?.data?.csrf_token||'',/^[a-f0-9]{64}$/);return client(route,'POST',body,{headers:{'X-CSRF-Token':proof.data.data.csrf_token}});}
const native={StyleSheet:{create:v=>v,hairlineWidth:1},Platform:{OS:'android',select:v=>v.android??v.default},Alert:{alert:(title)=>alerts.push(title)},ActivityIndicator:'ActivityIndicator',Image:'Image',Pressable:'Pressable',Text:'Text',View:'View'};
const mocks={'react-native':native,'@expo/vector-icons':{Ionicons:'Ionicons'},'expo-image-picker':{},'expo-image-manipulator':{},
 '@/src/config/api':{getApiBaseUrl:()=> 'http://127.0.0.1:33939/api/index.php',isValidApiBaseUrl:()=>true},
 '@/src/context/AuthContext':{useAuth:()=>({user:currentUser,sessionEpoch:load('src/utils/sessionBoundary.ts').getSessionEpoch(),signOut:async()=>{throw Error('UNEXPECTED_SIGNOUT')}})},
 '@react-navigation/native':{useFocusEffect:callback=>React.useEffect(callback,[callback])},
 '@/src/components/services/DatePickerModal':{DatePickerModal:'DatePickerModal',formatHumanDate:v=>v}};
for(const [sub,name]of [['','AppHeader'],['','Card'],['','FormField'],['forms/','FormNotice'],['forms/','ReviewRow'],['','PrimaryButton'],['','StepIndicator'],['services/','ServiceScreenShell']])mocks['@/src/components/'+sub+name]={[name]:name};
let currentUser;
const load=require(path.join(B,'mobile/tests/helpers/loadTs.cjs'))(mocks,{__DEV__:false,FormData,Blob,crypto:crypto.webcrypto});
const api=load('src/services/api.ts').default;
api.defaults.adapter=async c=>{
 assert.equal(c.baseURL,'http://127.0.0.1:33939/api/index.php');let route=c.url;
 if(c.params){const params=new URLSearchParams();for(const[k,v]of Object.entries(c.params))if(v!==undefined&&v!==null)params.set(k,String(v));route+='?'+params;}
 if(route==='/document/create'&&c.method==='post')lastDocumentPayload=typeof c.data==='string'?JSON.parse(c.data):c.data;
 const r=await resident(route,(c.method||'get').toUpperCase(),c.data,{headers:c.headers.toJSON()});
 const response={status:r.status,statusText:'LOCAL',data:r.raw,headers:{'content-type':'application/json'},config:c};
 if(r.status>=400)throw new axios.AxiosError('Local request rejected',undefined,c,undefined,response);
 return response;
};
const act=renderer.act,delay=ms=>new Promise(resolve=>setTimeout(resolve,ms));
async function until(predicate){for(let i=0;i<100;i++){await act(async()=>{await delay(30)});if(predicate())return;}throw Error('SCREEN_STATE_NOT_REACHED');}
const button=label=>tree.root.findByProps({label});
const visible=text=>JSON.stringify(tree.toJSON()).includes(text);
async function main(){
 const login=await api.post('/login',{email:residentAccount.email,password:residentAccount.password});record('actual_mobile_axios_normal_resident_login',login.status===200&&login.data?.data?.user?.role==='resident');
 const me=await api.get('/me');currentUser=me.data.data.user;record('server_returned_resident_and_capabilities',Number(currentUser.id)===residentAccount.id&&currentUser.verification_status==='verified');
 if(documentOnly){await documentScenario();return;}
 phase='APPOINTMENT_SCREEN';const Screen=load('src/screens/AppointmentScreen.tsx').AppointmentScreen;
 await act(async()=>{tree=renderer.create(React.createElement(Screen,{navigation:{navigate(){},goBack(){}}}));});
 await until(()=>tree.root.findAllByProps({accessibilityLabel:'Choose appointment official'}).length===1);
 await act(async()=>tree.root.findByProps({accessibilityLabel:'Choose appointment official'}).props.onPress());
 const officials=tree.root.findAll(n=>n.type==='Pressable'&&n.props.accessibilityRole==='radio');record('real_eligible_officials_loaded',officials.length>0);
 await act(async()=>officials[0].props.onPress());
 await act(async()=>tree.root.findByProps({label:'Reason for visit'}).props.onChangeText('FICTIONAL MOBILE SCREEN ACCEPTANCE - NO REAL VISIT'));
 const date=new Date();date.setUTCDate(date.getUTCDate()+10);if(date.getUTCDay()===0)date.setUTCDate(date.getUTCDate()+1);const day=date.toISOString().slice(0,10);
 await act(async()=>tree.root.findByType('DatePickerModal').props.onSelect(day));
 await until(()=>button('Continue').props.disabled===false);record('actual_screen_loaded_server_capacity',true);
 await act(async()=>button('Continue').props.onPress());
 const before=requests.filter(r=>r.route==='appointment/create'&&r.method==='POST').length;
 await act(async()=>{const submit=button('Submit Appointment').props.onPress;submit();submit();});
 await until(()=>visible('Appointment Confirmed'));record('mobile_screen_confirmed_actual_automatic_booking',responses['/appointment/create']?.data?.appointment?.status==='approved');
 record('rapid_duplicate_screen_submit_sends_one_mutation',requests.filter(r=>r.route==='appointment/create'&&r.method==='POST').length===before+1);
 const appointment=responses['/appointment/create'].data.appointment;await act(async()=>tree.unmount());tree=null;
 phase='COMPLAINT_SCREEN';const Complaint=load('src/screens/ComplaintScreen.tsx').ComplaintScreen;
 await act(async()=>{tree=renderer.create(React.createElement(Complaint,{navigation:{navigate(){},goBack(){},setParams(){}},route:{params:{}}}));});
 await act(async()=>{tree.root.findByProps({label:'Subject (optional)'}).props.onChangeText('FICTIONAL MOBILE SCREEN ONLY');tree.root.findByProps({label:'Describe the issue'}).props.onChangeText('FICTIONAL LOCAL CONCERN FOR SCREEN ACCEPTANCE. NOT A REAL BARANGAY COMPLAINT.');});
 record('actual_complaint_form_validates_before_review',button('Continue').props.disabled===false);
 await act(async()=>button('Continue').props.onPress());await act(async()=>{const submit=button('Submit Complaint').props.onPress;submit();submit();});
 await until(()=>visible('Complaint Received'));record('actual_mobile_multipart_complaint_acknowledged_received',responses['/complaint/create']?.data?.complaint?.status==='received');
 record('complaint_screen_duplicate_event_sends_one_mutation',requests.filter(r=>r.route==='complaint/create'&&r.method==='POST').length===1);
 const complaint=responses['/complaint/create'].data.complaint;await act(async()=>tree.unmount());tree=null;
 phase='ADMIN_VISIBILITY';const inbox=new Set(fs.readdirSync(path.join(root,'inbox')));const loginAdmin=await post(admin,'/login',{email:accounts.admin.email,password:accounts.admin.password});
 record('administrator_requires_normal_captured_otp',loginAdmin.data?.data?.pending_2fa===true);
 const codes=fs.readdirSync(path.join(root,'inbox')).filter(n=>!inbox.has(n)&&n.endsWith('.json')).map(n=>JSON.parse(fs.readFileSync(path.join(root,'inbox',n)))).filter(v=>v.email===accounts.admin.email);
 assert.equal(codes.length,1);assert.match(codes[0].code,/^[0-9]{6}$/);const verified=await post(admin,'/admin/auth/verify-otp',{otp:codes[0].code});record('administrator_otp_verified_normally',verified.status===200&&verified.data?.data?.user?.role==='admin');
 const a=await admin('/appointments'),c=await admin('/complaints');record('screen_booking_visible_in_actual_admin_api',a.status===200&&a.data?.data?.appointments?.some(v=>Number(v.id)===Number(appointment.id)));
 record('screen_complaint_visible_in_actual_admin_api',c.status===200&&c.data?.data?.complaints?.some(v=>Number(v.id)===Number(complaint.id)));
 phase='FICTIONAL_BOOKING_CANCELLATION';const cancelled=await api.post('/appointment/cancel',{id:appointment.id});record('fictional_screen_booking_cancelled_without_deletion',cancelled.status===200);
 const history=await api.get('/appointment/user/'+currentUser.id);record('cancelled_status_reflected_in_resident_history',history.data?.data?.appointments?.some(v=>Number(v.id)===Number(appointment.id)&&v.status==='cancelled'));
 record('private_credentials_and_configuration_unchanged',Object.entries(privatePins).every(([n,p])=>pin(path.join(root,n))===p));
 record('no_unexpected_error_alerts',alerts.length===0);
}
async function administratorLogin(){
 const inbox=new Set(fs.readdirSync(path.join(root,'inbox')));const login=await post(admin,'/login',{email:accounts.admin.email,password:accounts.admin.password});
 record('administrator_requires_normal_captured_otp',login.data?.data?.pending_2fa===true);
 const codes=fs.readdirSync(path.join(root,'inbox')).filter(n=>!inbox.has(n)&&n.endsWith('.json')).map(n=>JSON.parse(fs.readFileSync(path.join(root,'inbox',n)))).filter(v=>v.email===accounts.admin.email);
 assert.equal(codes.length,1);assert.match(codes[0].code,/^[0-9]{6}$/);const verified=await post(admin,'/admin/auth/verify-otp',{otp:codes[0].code});
 record('administrator_otp_verified_normally',verified.status===200&&verified.data?.data?.user?.role==='admin');
}
async function documentScenario(){
 phase='ACTUAL_DOCUMENT_SCREENS';const Screen=load('src/screens/RequestDocumentScreen.tsx').RequestDocumentScreen,created=[];
 for(const name of ['Barangay Business Clearance','Barangay Certification','Certificate of Indigency']){
  await act(async()=>{tree=renderer.create(React.createElement(Screen,{navigation:{navigate(){},goBack(){}}}));});
  await until(()=>tree.root.findAllByProps({accessibilityLabel:name}).length===1);
  const catalog=responses['/documents/types'].data.document_types,entry=catalog.find(v=>v.name===name);
  record(name+'_approved_fictional_policy_and_fee_available',entry?.policy?.configured===true&&/^[a-f0-9]{64}$/.test(entry.policy.sha256)&&typeof entry.fee?.id==='string'&&/^[a-f0-9]{32}$/.test(entry.fee.id));
  await act(async()=>tree.root.findByProps({accessibilityLabel:name}).props.onPress());
  const purpose=entry.purpose_options.find(p=>p.custom===true);assert.ok(purpose,'CUSTOM_FICTIONAL_PURPOSE_REQUIRED');
  await act(async()=>tree.root.find(n=>n.type==='Pressable'&&String(n.props.accessibilityLabel||'').startsWith('Purpose,')).props.onPress());
  await act(async()=>tree.root.findByProps({accessibilityRole:'radio',accessibilityLabel:purpose.label}).props.onPress());
  await act(async()=>tree.root.findByProps({label:'Specify purpose'}).props.onChangeText('FICTIONAL LOCAL MOBILE SCREEN ONLY '+crypto.randomUUID()));
  if(name==='Barangay Business Clearance')for(const label of ['Business Name','Business Location','Owner / Manager','Postal Address'])await act(async()=>tree.root.findByProps({label}).props.onChangeText('FICTIONAL LOCAL TEST ONLY'));
  record(name+'_actual_form_ready_for_review',button('Continue').props.disabled===false);
  await act(async()=>button('Continue').props.onPress());const before=requests.filter(r=>r.route==='document/create'&&r.method==='POST').length;
  await act(async()=>{const submit=button('Submit Request').props.onPress;submit();submit();});await until(()=>visible('Request Submitted'));
  const result=responses['/document/create'];record(name+'_actual_payload_acknowledgements_and_auto_approval',result?.data?.request?.status==='approved');
  record(name+'_duplicate_event_sends_one_request',requests.filter(r=>r.route==='document/create'&&r.method==='POST').length===before+1);
  created.push(Number(result.data.request.id));await act(async()=>tree.unmount());tree=null;
 }
 phase='DUPLICATE_REQUEST_NEGATIVE_CASE';let duplicateGuard=false;
 try{await api.post('/document/create',{...lastDocumentPayload,request_key:'negative-duplicate-'+crypto.randomUUID()});}
 catch(error){const body=typeof error.response?.data==='string'?JSON.parse(error.response.data):error.response?.data;duplicateGuard=error.response?.status===409&&body?.message==='You already requested this document type in the last 24 hours.';}
 record('repeat_document_with_valid_policy_and_fee_gets_expected_24h_409',duplicateGuard);
 phase='ACTUAL_ADMIN_DOCUMENT_VISIBILITY';await administratorLogin();const queue=await admin('/admin/documents/queue?page=1&per_page=20');
 record('all_three_mobile_screen_requests_visible_in_admin_queue',queue.status===200&&created.length===3&&created.every(id=>queue.data?.data?.requests?.some(r=>Number(r.id)===id)));
 record('private_credentials_and_configuration_unchanged',Object.entries(privatePins).every(([n,p])=>pin(path.join(root,n))===p));record('no_unexpected_error_alerts',alerts.length===0);
}
async function finish(error){if(tree)await act(async()=>tree.unmount());
 const sourceNames=[...(documentOnly?['mobile/src/screens/RequestDocumentScreen.tsx','mobile/src/utils/documentPurposeWorkflow.ts','mobile/src/utils/documentAvailability.ts']:['mobile/src/screens/AppointmentScreen.tsx','mobile/src/screens/ComplaintScreen.tsx']),'mobile/src/services/api.ts','mobile/src/services/csrf.ts','mobile/src/hooks/useVerificationAccess.ts'];
 const report={status:error?'MOBILE_SCREEN_HTTP_STOP_PRESERVE':'ACTUAL_MOBILE_SCREENS_AXIOS_PHP_DATABASE_ACCEPTANCE_PASS',scope:documentOnly?'THREE_DOCUMENT_TYPES_FICTIONAL_POLICY':'APPOINTMENT_AND_COMPLAINT',phase,checks,requests,
 error_class:error?.name??null,native_widgets:'INERT_HOST_SUBSTITUTES;DATE_PICKER_CALLBACK_SELECTED_EXPLICIT_FUTURE_DATE',actual_mobile_screen_logic:true,actual_mobile_axios_csrf:true,actual_php_mariadb:true,
 attachment_capture_or_upload_tested:false,admin_browser_render_tested:false,native_android_runtime_tested:false,physical_device_tested:false,real_email_model_biometric_calls:0,production_connections:0,credentials_or_record_values_printed:false,automatic_retry:false,
 source_pins:Object.fromEntries(sourceNames.map(n=>[n,pin(path.join(B,n))]))};
 fs.writeFileSync(O,JSON.stringify(report,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(report));if(error)process.exitCode=1;
}
main().then(()=>finish(null)).catch(error=>finish(error));
