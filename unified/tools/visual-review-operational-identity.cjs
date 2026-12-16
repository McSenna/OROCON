'use strict';
// Private local browser rendering with synthetic fixtures. No live authentication,
// production API requests, external assets, writes, app installation or key access.
const fs=require('node:fs'),path=require('node:path'),{spawn}=require('node:child_process');
const {pathToFileURL}=require('node:url');
const base=path.resolve(__dirname,'..'),root=path.join(base,'frontend');
const attempt='identity-r2';if(attempt!=='identity-r2')throw Error('EXACT_LOCAL_VISUAL_ATTEMPT_REQUIRED');
const out=path.join(base,'docs/verification/official-local-integration-20261208-r1/admin-visual-review-'+attempt);
const wait=ms=>new Promise(r=>setTimeout(r,ms));
function check(v,c){if(!v)throw Error(c)}
async function main(){
  check(!fs.existsSync(out),'PRESERVE_EXISTING_VISUAL_REVIEW');fs.mkdirSync(out);
  const privateRoot=path.join(root,'.build-private/admin-visual-review-'+attempt);fs.mkdirSync(privateRoot);
  const fixture=`import React,{useState} from 'react';import{createRoot}from'react-dom/client';import{MemoryRouter,Routes,Route}from'react-router-dom';
import '/src/index.css';import api from '/src/api/axios.js';import{AuthContext}from'/src/context/authContextValue.js';import Layout from'/src/components/Layout.jsx';
import OcrAnalytics from'/src/admin/ocr/OcrAnalytics.jsx';import IdentityVerification from'/src/pages/IdentityVerification.jsx';import VerificationQueuePage from'/src/pages/VerificationQueuePage.jsx';import RegistrationIntakeReview from'/src/pages/RegistrationIntakeReview.jsx';
import Dashboard from'/src/pages/Dashboard.jsx';import ServiceAnalytics from'/src/pages/ServiceAnalytics.jsx';import DocumentFinance from'/src/pages/DocumentFinance.jsx';import ResidentRecords from'/src/admin/residents/ResidentRecords.jsx';import Schedule from'/src/pages/AppointmentScheduleControls.jsx';import{analyticsFixture}from'/src/test/analyticsFixture.js';
const fixture=analyticsFixture();for(const key of ['accounts_created','intake_states','payment_states'])fixture.details[key]=[];fixture.details.documents.status=[];fixture.details.services.appointments=[];fixture.details.services.complaints=[];
window.__visualRequests=[];api.defaults.adapter=async c=>{window.__visualRequests.push({method:c.method,route:c.url});if(c.method!=='get')throw Error('LOCAL_VISUAL_WRITES_FORBIDDEN');let d;
if(c.url==='/admin/services/analytics')d=fixture;else if(c.url==='/services/transactions')d={transactions:[],pagination:{pages:1,total:0}};else if(c.url==='/admin/documents/queue')d={requests:[]};else if(c.url==='/appointments')d={by_date:[]};else if(c.url==='/admin/announcements')d={announcements:[]};else if(c.url==='/admin/alerts')d={alerts:[],unread_count:0};else if(c.url==='/services/fees')d={can_configure:false,services:['Barangay Business Clearance','Barangay Certification','Certificate of Indigency'].map(document_type=>({document_type,fee:null}))};else if(c.url==='/services/receipts')d={receipts:[]};else if(c.url==='/admin/services/resident-activity')d={profile:{first_name:'VISUAL FIXTURE'},activity:[],pagination:{pages:1,total:0}};else throw Error('UNEXPECTED_LOCAL_VISUAL_ROUTE');return{data:{success:true,data:d},status:200,statusText:'OK',headers:{},config:c};};
function ScheduleFixture(){const[policy,set]=useState({working_days:[1,2,3,4,5],closed:false,holiday:false,duration_minutes:30,slot_capacity:1,daily_capacity:12,breaks:[{start:'12:00',end:'13:00'}],instructions:'LOCAL SYNTHETIC FIXTURE'});return <Schedule policy={policy} scope="date" onEdit={v=>v.policy&&set(v.policy)} disabled={false}/>}
const view=new URLSearchParams(location.search).get('view')||'dashboard';const parts={ocr:<OcrAnalytics/>,verification:<IdentityVerification/>,queue:<VerificationQueuePage/>,intake:<RegistrationIntakeReview/>,dashboard:<Dashboard/>,reports:<ServiceAnalytics/>,finance:<DocumentFinance/>,authorizedFinance:<DocumentFinance/>,schedule:<ScheduleFixture/>,resident:<ResidentRecords residentId={1}/>};
const paths={ocr:'/ocr',verification:'/identity-verification',queue:'/verification-queue',intake:'/registration-intake',dashboard:'/dashboard',reports:'/service-analytics',finance:'/document-finance',authorizedFinance:'/document-finance',schedule:'/appointment-settings',resident:'/residents'};
createRoot(document.getElementById('root')).render(<MemoryRouter initialEntries={[paths[view]]}><AuthContext.Provider value={{user:{id:1,role:'admin',name:'LOCAL FIXTURE ADMIN',verification_status:view==='authorizedFinance'?'verified':'unverified'},loading:false,logout:async()=>{}}}><Routes><Route element={<Layout/>}><Route path="*" element={parts[view]}/></Route></Routes><div style={{position:'fixed',bottom:0,right:0,zIndex:9999,background:'#fef3c7',padding:6,fontSize:11}}>LOCAL SYNTHETIC VISUAL FIXTURE — NOT PRODUCTION DATA</div></AuthContext.Provider></MemoryRouter>);`;
  fs.writeFileSync(path.join(privateRoot,'fixture.jsx'),fixture,{flag:'wx'});
  fs.writeFileSync(path.join(privateRoot,'index.html'),'<meta name="viewport" content="width=device-width, initial-scale=1.0"><div id="root"></div><script type="module" src="./fixture.jsx"></script>',{flag:'wx'});
  for(const k of Object.keys(process.env))if(k.startsWith('VITE_'))delete process.env[k];
  Object.assign(process.env,{VITE_API_BASE_URL:'http://127.0.0.1:33939/api/index.php',VITE_RELEASE_SCOPE:'core-services-kyc-disabled'});
  const {createServer}=await import(pathToFileURL(path.join(root,'node_modules/vite/dist/node/index.js')));
  let server,browser,ws;let next=0;const pending=new Map();
  try{
    server=await createServer({root,mode:'unified',envDir:privateRoot,server:{host:'127.0.0.1',port:33940,strictPort:true}});
    server.middlewares.use('/__visual_review',(_q,r)=>{r.setHeader('Content-Type','text/html');r.end('<div id="root"></div><script type="module" src="/.build-private/admin-visual-review/fixture.jsx"></script>')});await server.listen();
    const profile=path.join(privateRoot,'edge-private-profile');
    browser=spawn('C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',['--headless=new','--no-first-run','--disable-background-networking','--disable-extensions','--disable-sync','--disable-component-update','--remote-debugging-address=127.0.0.1','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{windowsHide:true,stdio:'ignore'});
    const active=path.join(profile,'DevToolsActivePort');for(let n=0;n<100&&!fs.existsSync(active);n++)await wait(200);check(fs.existsSync(active),'OWNED_HEADLESS_BROWSER_UNAVAILABLE');
    const port=Number(fs.readFileSync(active,'utf8').split('\n')[0]);const targets=await(await fetch('http://127.0.0.1:'+port+'/json')).json();const page=targets.find(t=>t.type==='page');check(page,'OWNED_BROWSER_PAGE_REQUIRED');
    ws=new WebSocket(page.webSocketDebuggerUrl);await new Promise((ok,bad)=>{ws.onopen=ok;ws.onerror=bad});
    function call(method,params={}){return new Promise((resolve,reject)=>{const id=++next;const timer=setTimeout(()=>{pending.delete(id);reject(Error('BROWSER_COMMAND_TIMEOUT_'+method))},45000);pending.set(id,{resolve,reject,timer});ws.send(JSON.stringify({id,method,params}))})}
    const exceptions=[];ws.onmessage=event=>{const m=JSON.parse(event.data);if(m.id){const p=pending.get(m.id);if(p){clearTimeout(p.timer);pending.delete(m.id);m.error?p.reject(Error('BROWSER_PROTOCOL_ERROR')):p.resolve(m.result)}}else if(m.method==='Fetch.requestPaused'){const q=m.params;void call(q.request.url.startsWith('http://127.0.0.1:33940/')?'Fetch.continueRequest':'Fetch.failRequest',q.request.url.startsWith('http://127.0.0.1:33940/')?{requestId:q.requestId}:{requestId:q.requestId,errorReason:'BlockedByClient'});}else if(m.method==='Runtime.exceptionThrown')exceptions.push('LOCAL_BROWSER_RENDER_EXCEPTION');};
    await call('Page.enable');await call('Runtime.enable');await call('Fetch.enable',{patterns:[{urlPattern:'http://*'},{urlPattern:'https://*'}]});
    const results=[];
    const views=[['ocr',1440,1100],['ocr',390,844],['verification',1440,1100],['verification',390,844],['queue',1440,1100],['queue',390,844],['intake',1440,1100],['intake',390,844]];
    for(const [view,width,height]of views){
      await call('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:width<600});await call('Page.navigate',{url:'http://127.0.0.1:33940/.build-private/admin-visual-review-'+attempt+'/index.html?view='+view});
      for(let n=0;n<100;n++){await wait(200);const r=await call('Runtime.evaluate',{expression:'!!document.querySelector("fieldset[disabled]")',returnByValue:true});if(r.result?.value)break;}
      if(view==='reports')await call('Runtime.evaluate',{expression:'[...document.querySelectorAll("button")].find(b=>b.textContent==="Load database aggregates")?.click()'});
      await wait(900);
      const metrics=await call('Runtime.evaluate',{returnByValue:true,expression:`JSON.stringify({locked:!!document.querySelector('fieldset[disabled]'),headings:[...document.querySelectorAll('h1,h2,h3')].map(e=>e.textContent),demo_navigation_visible:!![...document.querySelectorAll('nav a')].find(e=>e.textContent.includes('DEMO Linked Accounts')),controls_enabled:[...document.querySelectorAll('fieldset input,fieldset select,fieldset textarea,fieldset button')].filter(e=>!e.matches(':disabled')).length,identity_requests:(window.__visualRequests||[]).filter(r=>/ocr|face|registration|verification/.test(r.route)).length,writes:(window.__visualRequests||[]).filter(r=>r.method!=='get').length,body_overflow:document.documentElement.scrollWidth>innerWidth})`});
      const data=JSON.parse(metrics.result.value);fs.writeFileSync(path.join(out,view+'-'+width+'-metrics.json'),JSON.stringify({view,...data,exceptions},null,2)+'\n',{flag:'wx'});check(data.locked&&data.writes===0&&data.identity_requests===0&&data.controls_enabled===0&&!data.demo_navigation_visible&&!data.body_overflow,'LOCKED_IDENTITY_VISUAL_SCOPE_FAILED');
      const screenshot=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});const file=view+'-'+width+'.png';fs.writeFileSync(path.join(out,file),Buffer.from(screenshot.data,'base64'),{flag:'wx'});results.push({view,width,height,screenshot:file,...data});
    }
    check(!exceptions.length,'LOCAL_BROWSER_RENDER_ERRORS');fs.writeFileSync(path.join(out,'RESULT.json'),JSON.stringify({status:'LOCAL_SYNTHETIC_VISUAL_RENDER_PASS',results,external_requests_blocked:true,production_authentication_used:false,production_writes:0,does_not_replace_live_visual_acceptance:true},null,2)+'\n',{flag:'wx'});
    console.log(JSON.stringify({status:'LOCAL_SYNTHETIC_VISUAL_RENDER_PASS',screenshots:results.length,unhandled_render_errors:exceptions.length,production_requests:0,results:results.map(({view,width,statistics_visible,body_overflow})=>({view,width,statistics_visible,body_overflow}))}));
    await call('Browser.close');
  }finally{if(ws?.readyState===1)ws.close();if(server)await server.close();if(browser&&browser.exitCode===null)browser.kill();}
}
main().catch(e=>{console.error('LOCAL_VISUAL_REVIEW_STOP '+e.message);process.exitCode=1});
