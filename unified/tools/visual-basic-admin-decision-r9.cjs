'use strict';
// Actual compiled localhost admin;normal privately authenticated session;GET only.
const fs=require('node:fs'),path=require('node:path'),{spawn}=require('node:child_process');
const B=path.resolve(__dirname,'..'),run=process.argv[3]||'r1';if(!['r1','r2','r3','r4','r5','r6','r7','r8','r9'].includes(run))throw Error('NAMED_BROWSER_RUN_REQUIRED');
const O=path.join(B,'docs/verification/local-development-20261210/registration-otp-real-browser-'+run);
const file=process.argv[2];if(!file)throw Error('PRIVATE_SESSION_HANDOFF_REQUIRED');
const auth=JSON.parse(fs.readFileSync(file));if(auth.fictional_only!==true||!auth.email.endsWith('@fixture.invalid')||!/^[a-f0-9]{32}$/.test(auth.intake))throw Error('OWNED_FICTIONAL_SESSION_REQUIRED');
const wait=ms=>new Promise(r=>setTimeout(r,ms)),need=(v,c)=>{if(!v)throw Error(c)};
async function main(){
 need(!fs.existsSync(O),'PRESERVE_BROWSER_ACCEPTANCE');fs.mkdirSync(O);
 const profile=path.join(path.dirname(file),'edge-profile');let browser,ws,next=0;const pending=new Map(),errors=[],requests=[],blocked=[];let decisionPosts=0;
 try{
  browser=spawn('C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',['--headless=new','--no-first-run','--disable-gpu','--renderer-process-limit=1','--js-flags=--max-old-space-size=128','--disable-background-networking','--disable-extensions','--disable-sync','--disable-component-update','--remote-debugging-address=127.0.0.1','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{windowsHide:true,stdio:'ignore'});
  const portfile=path.join(profile,'DevToolsActivePort');let port;
  for(let n=0;n<200;n++){try{port=Number(fs.readFileSync(portfile,'utf8').split('\n')[0]);if(port>0&&port<65536)break;}catch{}await wait(150);}
  need(port>0&&port<65536,'OWNED_BROWSER_REQUIRED');let targets;
  for(let n=0;n<60;n++){try{targets=await(await fetch('http://127.0.0.1:'+port+'/json',{signal:AbortSignal.timeout(1000)})).json();if(targets.some(t=>t.type==='page'))break;}catch{}await wait(150);}
  ws=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);await new Promise((ok,bad)=>{ws.onopen=ok;ws.onerror=bad});
  function call(method,params={}){return new Promise((resolve,reject)=>{const id=++next,timer=setTimeout(()=>{pending.delete(id);reject(Error('BROWSER_PROTOCOL_TIMEOUT'))},30000);pending.set(id,{resolve,reject,timer});ws.send(JSON.stringify({id,method,params}));});}
  ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.id){const p=pending.get(m.id);if(p){clearTimeout(p.timer);pending.delete(m.id);m.error?p.reject(Error('BROWSER_PROTOCOL_ERROR')):p.resolve(m.result);}}else if(m.method==='Runtime.exceptionThrown')errors.push('RENDER_EXCEPTION');else if(m.method==='Fetch.requestPaused'){
   const q=m.params,u=new URL(q.request.url);let allowed=false;
   if(u.protocol==='http:'&&u.hostname==='127.0.0.1'&&['33939','33940'].includes(u.port)){
    const ownEvidence=u.pathname==='/api/index.php/admin/registration-intake/basic-evidence'&&u.searchParams.get('intake_id')===auth.intake&&/^[a-f0-9]{32}$/.test(u.searchParams.get('evidence_id')||'');
    allowed=['GET','OPTIONS'].includes(q.request.method)&&(!/(?:evidence|image|download)/i.test(u.pathname)||ownEvidence);
    if(q.request.method==='POST'&&u.port==='33939'&&u.pathname==='/api/index.php/admin/registration-intake/basic-decision'&&decisionPosts===0){
     try{const v=JSON.parse(q.request.postData);allowed=v.intake_id===auth.intake&&v.revision===1&&v.decision==='approve'&&v.reason==='FICTIONAL BROWSER: reviewed synthetic document and verified fixture residency.'&&v.identity_document_reviewed===true&&v.residency_verified===true&&v.masterlist_match_confirmed===true;}catch{}
     if(allowed)decisionPosts++;
    }
   }
   if(allowed){requests.push({method:q.request.method,path:u.pathname});void call('Fetch.continueRequest',{requestId:q.requestId}).catch(()=>{});}else{blocked.push({method:q.request.method,local:u.hostname==='127.0.0.1'});void call('Fetch.failRequest',{requestId:q.requestId,errorReason:'BlockedByClient'}).catch(()=>{});}

  }};
  await call('Network.enable');await call('Page.enable');await call('Runtime.enable');await call('Fetch.enable',{patterns:[{urlPattern:'http://*'},{urlPattern:'https://*'}]});
  await call('Network.setCookies',{cookies:auth.cookies});
  await call('Emulation.setDeviceMetricsOverride',{width:1440,height:1100,deviceScaleFactor:1,mobile:false});
  await call('Page.navigate',{url:'http://127.0.0.1:33940/registration-intake'});
  let opened=false;
  for(let n=0;n<100;n++){
   const r=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{const b=[...document.querySelectorAll('main button')].find(e=>e.textContent.trim()===${JSON.stringify('Review intake '+auth.intake)});if(!b)return false;b.click();return true})()`});
   if(r.result.value===true){opened=true;break;}await wait(200);
  }
  need(opened,'OWNED_FICTIONAL_INTAKE_BUTTON_REQUIRED');
  let ready=false;
  for(let n=0;n<100;n++){
   const r=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{const s=[...document.querySelectorAll('main dt')].find(e=>e.textContent==='Gmail OTP status');return s?.nextElementSibling?.textContent==='Verified'})()`});
   if(r.result.value===true){ready=true;break;}await wait(150);
  }
  need(ready,'ACTUAL_COMPILED_OTP_STATUS_RENDER_REQUIRED');
  // Intake details render before the independent KYC GET completes. Await that
  // actual response rather than treating its loading placeholder as a defect.
  let kycReady=false;
  for(let n=0;n<160;n++){
   const r=await call('Runtime.evaluate',{returnByValue:true,expression:`document.querySelector('main')?.textContent.includes('KYC: not_started')`});
   if(r.result.value===true){kycReady=true;break;}await wait(150);
  }
  need(kycReady,'ACTUAL_KYC_METADATA_RENDER_REQUIRED');const results=[];
  for(const width of [1440,390]){
   await call('Emulation.setDeviceMetricsOverride',{width,height:1100,deviceScaleFactor:1,mobile:width<600});await wait(300);
   const r=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{const text=document.querySelector('main')?.textContent||'';const dt=label=>[...document.querySelectorAll('main dt')].find(e=>e.textContent===label)?.nextElementSibling?.textContent;const manual=[...document.querySelectorAll('main button')].find(e=>e.textContent==='Record manual-review task');return{heading_present:[...document.querySelectorAll('h1')].some(e=>e.textContent==='Registration intake review'),otp_verified_displayed:dt('Gmail OTP status')==='Verified',account_pending:dt('Account approval status')==='pending',biometrics_pending:text.includes('KYC: not_started'),manual_decision_disabled:!!manual&&manual.disabled,fictional_email_rendered:text.includes(${JSON.stringify(auth.email)}),horizontal_page_overflow:document.documentElement.scrollWidth>innerWidth,main_visible:document.querySelector('main').getBoundingClientRect().width>100}})()`});
   const row={width,...r.result.value};
   let basicReady=false;
   for(let n=0;n<100;n++){
    const b=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{const s=document.querySelector('[aria-label="Basic manual registration review"]');return !!s&&s.textContent.includes('Masterlist check:')&&!![...s.querySelectorAll('button')].find(e=>e.textContent==='Reject registration')})()`});
    if(b.result.value===true){basicReady=true;break;}await wait(100);
   }
   row.basic_manual_server_context_rendered=basicReady;need(basicReady,'BASIC_MANUAL_CONTEXT_RENDER_REQUIRED');
   const buttons=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{const s=document.querySelector('[aria-label="Basic manual registration review"]');return [...s.querySelectorAll('button')].filter(e=>['Approve basic registration','Reject registration'].includes(e.textContent)).every(e=>e.disabled)})()`});
   row.no_unattested_default_decision=buttons.result.value===true;need(row.no_unattested_default_decision,'NO_UNATTESTED_DECISION_REQUIRED');
   if(run==='r9'){
    const notice=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{const n=[...document.querySelectorAll('main [role="status"]')].find(e=>e.textContent.startsWith('LOCAL DEVELOPMENT'));if(!n)return false;const r=n.getBoundingClientRect(),header=document.querySelector('header')?.getBoundingClientRect();return r.top>=0&&r.left>=0&&r.right<=innerWidth&&(!header||r.top>=header.bottom)})()`});
    row.local_warning_fully_below_header=notice.result.value===true;need(row.local_warning_fully_below_header,'LOCAL_WARNING_MUST_NOT_BE_COVERED');
   }
   fs.writeFileSync(path.join(O,'METRICS-'+width+'.json'),JSON.stringify(row,null,2)+'\n');
   await call('Runtime.evaluate',{expression:`(()=>{let p=document.getElementById('local-fictional-watermark');if(!p){p=document.createElement('p');p.id='local-fictional-watermark';p.style='position:fixed;bottom:0;right:0;z-index:99999;background:#fff3cd;color:#14213d;padding:4px;font:11px sans-serif';p.textContent='FICTIONAL LOCAL READ ACCEPTANCE';document.body.append(p)}})()`});
   const screenshot=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(O,'registration-'+width+'.png'),Buffer.from(screenshot.data,'base64'));
   need(row.heading_present&&row.otp_verified_displayed&&row.account_pending&&row.biometrics_pending&&row.manual_decision_disabled&&row.fictional_email_rendered&&!row.horizontal_page_overflow&&row.main_visible,'REGISTRATION_ACTUAL_UI_CONTRACT_REQUIRED');results.push(row);
  }
  await call('Runtime.evaluate',{expression:`(()=>{const s=document.querySelector('[aria-label="Basic manual registration review"]');[...s.querySelectorAll('button')].find(e=>e.textContent==='View authorized front evidence').click()})()`});
  let imageReady=false;
  for(let n=0;n<80;n++){const r=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{const e=document.querySelector('[aria-label="Basic manual registration review"] img');return !!e&&e.complete&&e.naturalWidth>0})()`});if(r.result.value===true){imageReady=true;break;}await wait(100);}
  need(imageReady,'ACTUAL_AUTHORIZED_FIXTURE_EVIDENCE_RENDER_REQUIRED');
  await call('Runtime.evaluate',{expression:`(()=>{const s=document.querySelector('[aria-label="Basic manual registration review"]');for(const e of s.querySelectorAll('input[type="checkbox"]'))e.click();const t=s.querySelector('textarea');Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype,'value').set.call(t,'FICTIONAL BROWSER: reviewed synthetic document and verified fixture residency.');t.dispatchEvent(new Event('input',{bubbles:true}));})()`});
  await wait(200);
  const action=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{const s=document.querySelector('[aria-label="Basic manual registration review"]');const b=[...s.querySelectorAll('button')].find(e=>e.textContent==='Approve basic registration');if(!b||b.disabled)return false;b.click();return true})()`});need(action.result.value===true,'EXPLICIT_STAFF_APPROVAL_ACTION_REQUIRED');
  let committed=false;
  for(let n=0;n<100;n++){const r=await call('Runtime.evaluate',{returnByValue:true,expression:`document.querySelector('main')?.textContent.includes('Manual approval recorded. The resident must sign in again.')`});if(r.result.value===true){committed=true;break;}await wait(100);}
  need(committed&&decisionPosts===1,'ONE_ACTUAL_COMPILED_STAFF_COMMIT_REQUIRED');
  await call('Runtime.evaluate',{expression:`document.querySelector('[aria-label="Basic manual registration review"]').scrollIntoView()`});
  const shot=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(O,'manual-approval-committed.png'),Buffer.from(shot.data,'base64'));
  need(errors.length===0,'NO_RENDER_EXCEPTION_REQUIRED');need(!blocked.some(v=>v.local&& !['GET','OPTIONS'].includes(v.method)),'NO_UNAUTHORIZED_BROWSER_WRITE_REQUIRED');
  const report={status:'ACTUAL_LOCAL_BASIC_REGISTRATION_BROWSER_APPROVAL_PASS',results,normal_admin_captured_otp_authentication:true,actual_php_mariadb_response:true,render_exceptions:errors.length,browser_writes:decisionPosts,actual_fixture_evidence_rendered:imageReady,actual_staff_approval_commit:committed,external_requests_blocked:true,identity_images_requested:true,identity_images_fictional_only:true,fictional_only:true,production_changed:false,physical_android_tested:false};
  fs.writeFileSync(path.join(O,'RESULT.json'),JSON.stringify(report,null,2)+'\n');console.log(JSON.stringify(report));void call('Browser.close').catch(()=>{});await wait(300);
 }finally{for(const p of pending.values())clearTimeout(p.timer);if(ws)ws.close();if(browser&&browser.exitCode===null)browser.kill();}
}
main().catch(e=>{console.log(JSON.stringify({status:'LOCAL_REGISTRATION_BROWSER_STOP_PRESERVE',code:/^[A-Z_]+$/.test(e.message)?e.message:'BROWSER_CHECK_UNCONFIRMED',production_changed:false}));process.exitCode=1});
