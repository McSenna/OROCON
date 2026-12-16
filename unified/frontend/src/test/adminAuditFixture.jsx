// LOCAL FICTIONAL FIXTURES ONLY. Never imported by the production entry point.
import React from 'react';import{createRoot}from'react-dom/client';import{MemoryRouter,Routes,Route}from'react-router-dom';
import '/src/index.css';import api from '/src/api/axios.js';import{AuthContext}from'/src/context/authContextValue.js';import Layout from'/src/components/Layout.jsx';
import Dashboard from'/src/pages/Dashboard.jsx';import Documents from'/src/pages/Documents.jsx';import DocumentTypes from'/src/pages/DocumentTypes.jsx';
import Residents from'/src/pages/Residents.jsx';import Appointments from'/src/pages/Appointments.jsx';import AppointmentSettings from'/src/pages/AppointmentSettings.jsx';
import AppointmentAnnouncements from'/src/pages/AppointmentAnnouncements.jsx';import BarangayOfficials from'/src/pages/BarangayOfficials.jsx';
import Announcements from'/src/pages/Announcements.jsx';import Complaints from'/src/pages/Complaints.jsx';import Notifications from'/src/admin/notifications/NotificationAnalytics.jsx';
import Ocr from'/src/admin/ocr/OcrAnalytics.jsx';import Verification from'/src/pages/IdentityVerification.jsx';import Queue from'/src/pages/VerificationQueuePage.jsx';
import Intake from'/src/pages/RegistrationIntakeReview.jsx';import Scheduled from'/src/pages/ScheduledNotifications.jsx';import Activity from'/src/pages/ActivityLogs.jsx';
import Finance from'/src/pages/DocumentFinance.jsx';import Reports from'/src/pages/ServiceAnalytics.jsx';import{analyticsFixture}from'/src/test/analyticsFixture.js';
const views={dashboard:[Dashboard,'/dashboard'],documents:[Documents,'/documents'],types:[DocumentTypes,'/document-types'],residents:[Residents,'/residents'],appointments:[Appointments,'/appointments'],settings:[AppointmentSettings,'/appointment-settings'],appointmentAnnouncements:[AppointmentAnnouncements,'/appointment-announcements'],officials:[BarangayOfficials,'/barangay-officials'],announcements:[Announcements,'/announcements'],complaints:[Complaints,'/complaints'],notifications:[Notifications,'/notifications'],ocr:[Ocr,'/ocr'],verification:[Verification,'/identity-verification'],queue:[Queue,'/verification-queue'],intake:[Intake,'/registration-intake'],scheduled:[Scheduled,'/scheduled-notifications'],activity:[Activity,'/activity-logs'],finance:[Finance,'/document-finance'],reports:[Reports,'/service-analytics']};
let empty=false;
const today=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Manila',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
const stamp=today+' 08:00:00',pagination={page:1,limit:20,per_page:20,total:empty?0:1,pages:1,total_pages:1};
const resident={id:900001,user_id:900001,first_name:'FICTIONAL',last_name:'VISUAL FIXTURE',full_name:'FICTIONAL VISUAL FIXTURE',name:'FICTIONAL VISUAL FIXTURE',display_name:'FICTIONAL VISUAL FIXTURE',account_name:'FICTIONAL VISUAL FIXTURE',email:'fixture@example.invalid',purok:'FIXTURE ONLY',status:'active',verification_status:'unverified',created_at:stamp,gender:'Other',birthdate:'1990-01-01'};
const types=['Barangay Business Clearance','Barangay Certification','Certificate of Indigency'].map((name,i)=>({id:i+1,name,is_active:1,description:'',is_supported:true,is_requestable:true,fee:null}));
const appointment={id:900001,user_id:900001,resident_id:900001,resident_name:resident.name,user_name:resident.name,full_name:resident.name,purpose:'FICTIONAL LOCAL VISUAL REVIEW',date:today,appointment_date:today,start_time:'08:00:00',end_time:'08:30:00',status:'approved',revision:'fixture',created_at:stamp};
const doc={id:900001,resident_name:resident.name,full_name:resident.name,user_name:resident.name,document_type:'Barangay Certification',document_type_name:'Barangay Certification',status:'pending',created_at:stamp,document_actions_available:false};
const announcement={id:900001,title:'FICTIONAL LOCAL NOTICE',message:'Local visual fixture only.',content:'Local visual fixture only.',body:'Local visual fixture only.',is_active:1,created_at:stamp,date:today,announcement_date:today,type:'general'};
const policy={working_days:[1,2,3,4,5,6],closed:false,holiday:false,duration_minutes:30,slot_capacity:1,daily_capacity:1000,breaks:[],instructions:''};
const list=v=>empty?[]:[v];window.__visualRequests=[];window.__unexpectedVisualRoutes=[];
export function installAdminFixture(isEmpty=false){empty=isEmpty;window.__visualRequests=[];window.__unexpectedVisualRoutes=[];api.defaults.adapter=async c=>{
 window.__visualRequests.push({method:c.method,route:c.url});if(c.method!=='get')throw Error('LOCAL_VISUAL_WRITES_FORBIDDEN');let d;const u=c.url;
 if(u==='/admin/services/analytics'){
 d=analyticsFixture();if(empty){const r=d.details;
 for(const group of ['accounts_created','intake_states','purok_distribution','payment_states'])r[group]={};
 for(const group of ['residents','registration_backlog','expected_fees','physical_payments'])for(const k of Object.keys(r[group]))if(typeof r[group][k]==='number')r[group][k]=0;
 r.documents={...r.documents,total:0,automatically_approved:0,preparation:0,status:{},types:{}};r.services={appointments:{},complaints:{}};r.upcoming_appointments=0;
 for(const k of Object.keys(r.trends))r.trends[k]=[];
 }
 }
 else if(u==='/admin/alerts')d={alerts:[],unread_count:0,snapshot:'a'.repeat(64)};
 else if(u==='/residents')d={residents:list(resident),pagination};
 else if(u==='/admin/documents/queue')d={requests:list(doc),document_policy_configured:false,counts:{all:empty?0:1,pending:empty?0:1,approved:0,rejected:0,in_progress:0,completed:0},pagination};
 else if(u==='/admin/document-types')d={document_types:types,supported_services:types.map(x=>x.name)};
 else if(u==='/appointments')d={appointments:list(appointment),by_date:empty?{}:{[today]:[appointment]}};
 else if(u==='/appointment/settings'){const date=c.params?.date||today;d={settings:{date,start_working_time:'08:00:00',end_working_time:'17:00:00',revision:'a'.repeat(64),uses_default:true,existing_bookings:0,is_unavailable:new Date(date+'T00:00:00Z').getUTCDay()===0,policy_configured:true,policy_source:'preserved_legacy',policy,policy_scope:'weekly'}};}
 else if(u==='/appointment/availability'){const date=c.params?.date||today;d={date,timezone:'Asia/Manila',duration_minutes:30,available_count:18,settings:{is_unavailable:false},slots:Array.from({length:18},(_,i)=>({start:String(8+Math.floor(i/2)).padStart(2,'0')+':'+(i%2?'30':'00')+':00',end:String(8+Math.floor((i+1)/2)).padStart(2,'0')+':'+((i+1)%2?'30':'00')+':00',available:true}))};}
 else if(u==='/appointment/announcements'||u==='/admin/announcements')d={announcements:list(announcement)};
 else if(u==='/admin/officials')d={officials:list({id:900001,full_name:'FICTIONAL LOCAL OFFICIAL',position:'LOCAL FIXTURE',is_active:1,appointment_eligible:1,revision:'a'.repeat(64)})};
 else if(u==='/complaints')d={complaints:list({id:900001,user_id:900001,resident_name:resident.name,user_name:resident.name,full_name:resident.name,subject:'FICTIONAL LOCAL COMPLAINT',title:'FICTIONAL LOCAL COMPLAINT',description:'Local UI review only.',category:'Other',status:'pending',created_at:stamp,revision:'fixture'})};
 else if(u==='/notifications/analytics')d={analytics:{total_notifications:0,total_email:0,total_sms:0,failed:0,successful:0,delivery_success_percent:0,today_count:0,daily_trend:[]}};
 else if(u==='/notifications/scheduled/email')d=new URLSearchParams(location.search).get('emailQueue')==='enabled'
 ?{configuration_available:true,enrollment_available:true,states:['pending','accepted','unknown'].map((state,i)=>({id:900001+i,dispatch_state:state,due_at_utc:stamp,can_cancel:state==='pending',delivery_confirmed:false,automatic_retry_available:false})),next_after_id:900003,page_full:false,automatic_retry_available:false,delivery_confirmed:false}
 :{configuration_available:false,enrollment_available:false,states:null};
 else if(u==='/notifications'||u==='/notifications/recent'||u==='/notifications/scheduled')d={notifications:[],pagination};
 else if(u==='/admin/activity-logs')d={items:list({id:900001,action:'local_fixture',module:'system',result:'recorded',description:'FICTIONAL LOCAL VISUAL EVENT',actor:{name:'LOCAL FIXTURE ADMIN'},created_at:stamp}),pagination};
 else if(u==='/admin/activity-logs/summary')d={summary:{total:empty?0:1,today:empty?0:1,last_seven_days:empty?0:1}};
 else if(u==='/services/transactions')d={transactions:[],pagination};
 else if(u==='/services/fees')d=new URLSearchParams(location.search).get('financeAccess')==='verified'
 ?{can_configure:true,services:types.map((t,i)=>({document_type:t.name,fee:i===0?null:{amount_centavos:i===1?0:12500,policy_ref:'FICTIONAL-VISUAL-ONLY'}}))}
 :{can_configure:false,services:types.map(t=>({document_type:t.name,fee:null}))};
 else if(u==='/services/receipts')d={receipts:empty?[]:[{id:'a'.repeat(32),receipt_number:'FICTIONAL-PAYMENT-ONLY',request_id:900001,amount_centavos:12500,status:'issued'}]};
 else{window.__unexpectedVisualRoutes.push(u);throw Error('UNEXPECTED_LOCAL_VISUAL_ROUTE');}
 return{data:{success:true,data:d},status:200,statusText:'OK',headers:{},config:c};
};
}
export function AdminAuditFixture({view='dashboard'}){const[Component,route]=views[view];
return (<MemoryRouter initialEntries={[route]}><AuthContext.Provider value={{user:{id:900001,role:'admin',name:'LOCAL FIXTURE ADMIN',verification_status:new URLSearchParams(location.search).get('financeAccess')==='verified'?'verified':'unverified'},loading:false,logout:async()=>{}}}><Routes><Route element={<Layout/>}><Route path="*" element={<Component autoLoad/>}/></Route></Routes><div style={{position:'fixed',bottom:0,right:0,zIndex:9999,background:'#fef3c7',padding:4,fontSize:10}}>LOCAL FICTIONAL FIXTURE â€” NOT PRODUCTION</div></AuthContext.Provider></MemoryRouter>);
}
