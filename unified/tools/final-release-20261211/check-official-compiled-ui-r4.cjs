'use strict';
// Actual official compiled assets;all HTTP fulfilled locally with fictional DTOs.
// This is browser/transport-selection acceptance,not authentication/backend proof.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),{spawn}=require('node:child_process');
const B=path.resolve(__dirname,'../..'),O=path.join(B,'docs/verification/final-official-ui-20261211-r4');
const receipt=JSON.parse(fs.readFileSync(path.join(B,'docs/verification/final-official-basic-20261211-r3/COMPILE.json')));
const root=path.join(B,receipt.output_directory),origin='https://oroconnect.tech';
const need=(v,c)=>{if(!v)throw Error(c)},wait=ms=>new Promise(r=>setTimeout(r,ms));
async function main(){
 need(!fs.existsSync(O),'PRESERVE_BROWSER_RESULT');fs.mkdirSync(O);
 const profile=path.join(O,'owned-browser-profile');let browser,ws,id=0,queueMode='empty';const pending=new Map(),errors=[],api=[],denied=[];
 try{
  browser=spawn('C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless=new','--no-first-run','--disable-gpu','--renderer-process-limit=1','--js-flags=--max-old-space-size=128','--disable-background-networking','--disable-extensions','--disable-sync','--disable-component-update','--remote-debugging-address=127.0.0.1','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{windowsHide:true,stdio:'ignore'});
  let port;for(let n=0;n<150;n++){try{port=Number(fs.readFileSync(path.join(profile,'DevToolsActivePort'),'utf8').split('\n')[0]);if(port>0)break}catch{}await wait(100)}need(port>0,'OWNED_BROWSER_REQUIRED');
  let pages;for(let n=0;n<60;n++){try{pages=await(await fetch('http://127.0.0.1:'+port+'/json',{signal:AbortSignal.timeout(1500)})).json();if(pages.some(p=>p.type==='page'))break}catch{}await wait(100)}need(pages?.some(p=>p.type==='page'),'BROWSER_TARGET_REQUIRED');
  ws=new WebSocket(pages.find(p=>p.type==='page').webSocketDebuggerUrl);await new Promise((r,j)=>{ws.onopen=r;ws.onerror=j});
  const call=(method,params={})=>new Promise((resolve,reject)=>{const n=++id,timer=setTimeout(()=>{pending.delete(n);reject(Error('CDP_TIMEOUT'))},15000);pending.set(n,{resolve,reject,timer});ws.send(JSON.stringify({id:n,method,params}))});
  ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.id){const p=pending.get(m.id);if(p){clearTimeout(p.timer);pending.delete(m.id);m.error?p.reject(Error('CDP_ERROR')):p.resolve(m.result)}return}
   if(m.method==='Runtime.exceptionThrown')errors.push('RENDER_EXCEPTION');
   if(m.method==='Fetch.requestPaused')void(async()=>{
    const q=m.params,u=new URL(q.request.url);let body,content='application/json';
    if(u.origin!==origin||q.request.method!=='GET'){denied.push({method:q.request.method,official_origin:u.origin===origin});await call('Fetch.failRequest',{requestId:q.requestId,errorReason:'BlockedByClient'});return}
    if(u.pathname.startsWith('/api/index.php/')){
     api.push(u.pathname);let data={};
     if(u.pathname.endsWith('/me'))data={user:{id:1,role:'admin',name:'Fictional administrator',email:'admin@fixture.invalid',verification_status:'verified'}};
     else if(u.pathname.endsWith('/admin/registration-intake/queue'))data=queueMode==='invalid'?{}:[];
     else if(u.pathname.endsWith('/admin/alerts/unread-count')||u.pathname.endsWith('/notifications/unread-count'))data={count:0,unread_count:0};
     else data=[];
     body=Buffer.from(JSON.stringify({success:true,message:'Fictional compiled browser response',data}));
    }else{
     const name=u.pathname.replace(/^\//,'');const p=u.pathname.startsWith('/assets/')?path.resolve(root,name):path.resolve(B,'frontend/public',name);
     if((p.startsWith(root+path.sep)||p.startsWith(path.join(B,'frontend/public')+path.sep))&&fs.existsSync(p)&&fs.statSync(p).isFile()){
      body=fs.readFileSync(p);content=p.endsWith('.js')?'application/javascript':p.endsWith('.css')?'text/css':p.endsWith('.svg')?'image/svg+xml':p.endsWith('.png')?'image/png':p.endsWith('.jpg')?'image/jpeg':'application/octet-stream';
     }else{body=fs.readFileSync(path.join(root,'index.html'));content='text/html'}
    }
    await call('Fetch.fulfillRequest',{requestId:q.requestId,responseCode:200,responseHeaders:[{name:'Content-Type',value:content}],body:body.toString('base64')});
   })().catch(()=>errors.push('INTERCEPTION_UNCONFIRMED'));
  };
  await call('Page.enable');await call('Runtime.enable');await call('Fetch.enable',{patterns:[{urlPattern:'http://*'},{urlPattern:'https://*'}]});
  const rows=[];
  for(const width of [1440,390]){
   await call('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:false});
   for(const route of ['/registration-intake','/ocr','/verification-queue']){
    const before=api.length;await call('Page.navigate',{url:origin+route});let row;
    for(let n=0;n<100;n++){
     const r=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>({heading:document.querySelector('main h1')?.textContent||'',locked:document.querySelector('fieldset[aria-label="Identity workflow locked pending authorization"]')?.disabled===true,overflow:document.documentElement.scrollWidth>innerWidth,queueEmpty:document.body.textContent.includes('No registration submissions are available for this review queue.'),queueError:!!document.querySelector('[role=alert]'),fixtureWarning:document.body.textContent.includes('LOCAL DEVELOPMENT')}))()`});row=r.result.value;
     if(row?.heading&&(route==='/registration-intake'?row.queueEmpty:row.locked))break;await wait(100);
    }
    need(row?.heading,'PAGE_HEADING_REQUIRED');need(!row.overflow,'NO_PAGE_OVERFLOW_REQUIRED');need(!row.fixtureWarning,'NO_LOCAL_BUILD_NOTICE_IN_OFFICIAL_ASSETS');
    if(route==='/registration-intake')need(!row.locked&&row.heading.toLowerCase().includes('registration')&&row.queueEmpty&&!row.queueError,'BASIC_MANUAL_INTAKE_EMPTY_STATE_REQUIRED');
    else{need(row.locked,'ENHANCED_INTERFACE_MUST_STAY_LOCKED');need(!api.slice(before).some(p=>/\/(ocr|face)\//.test(p)),'NO_ENHANCED_RECORD_REQUEST_REQUIRED')}
    const picture=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(O,width+'-'+route.slice(1)+'.png'),Buffer.from(picture.data,'base64'));
    rows.push({width,route,heading_present:true,locked:row.locked,horizontal_overflow:row.overflow});
    if(route==='/registration-intake'){
     queueMode='invalid';await call('Page.navigate',{url:origin+route});let errorState;
     for(let n=0;n<100;n++){
      const v=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>({error:document.querySelector('[role=alert]')?.textContent.includes('Registration queue unavailable')===true,empty:document.body.textContent.includes('No registration submissions are available'),overflow:document.documentElement.scrollWidth>innerWidth}))()`});errorState=v.result.value;
      if(errorState?.error)break;await wait(100);
     }
     need(errorState?.error&&!errorState.empty&&!errorState.overflow,'MALFORMED_QUEUE_MUST_NOT_LOOK_EMPTY');
     const failed=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(O,width+'-registration-intake-invalid.png'),Buffer.from(failed.data,'base64'));
     const requestsBefore=api.length;queueMode='empty';
     const clicked=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{const b=[...document.querySelectorAll('button')].find(e=>e.textContent.trim()==='Refresh registration queue');if(!b||b.disabled)return false;b.click();return true})()`});
     need(clicked.result.value===true,'QUEUE_REFRESH_ACTION_AVAILABLE');let recovered=false;
     for(let n=0;n<100;n++){
      const v=await call('Runtime.evaluate',{returnByValue:true,expression:`document.body.textContent.includes('No registration submissions are available for this review queue.')&&!document.querySelector('[role=alert]')`});
      if(v.result.value){recovered=true;break}await wait(100);
     }
     need(recovered&&api.slice(requestsBefore).filter(p=>p==='/api/index.php/admin/registration-intake/queue').length===1,'EXPLICIT_QUEUE_REFRESH_READ_ONLY_RECOVERY');
     rows.push({width,route,malformed_queue_error_present:true,false_empty_state_absent:true,explicit_refresh_recovered:true,refresh_get_requests:1,horizontal_overflow:false});
    }

   }
  }
  need(errors.length===0,'NO_BROWSER_RENDER_EXCEPTION');need(denied.length===0,'ONLY_OFFICIAL_GET_REQUESTS');need(api.some(p=>p==='/api/index.php/admin/registration-intake/queue'),'OFFICIAL_INTAKE_ENDPOINT_REQUESTED');
  const result={status:'OFFICIAL_COMPILED_QUEUE_STATES_PASS_FICTIONAL_RESPONSES_ONLY',rows,official_api:'https://oroconnect.tech/api/index.php',api_requests:api.length,queue_refresh_clicks:2,real_network_requests:0,real_authentication_tested:false,real_backend_tested:false,write_requests:0,render_exceptions:errors.length,production_changed:false};
  fs.writeFileSync(path.join(O,'RESULT.json'),JSON.stringify(result,null,2)+'\n');console.log(JSON.stringify(result));void call('Browser.close').catch(()=>{});await wait(200);
 }finally{for(const p of pending.values())clearTimeout(p.timer);if(ws)ws.close();if(browser&&browser.exitCode===null)browser.kill()}
}
main().catch(e=>{console.log(JSON.stringify({status:'OFFICIAL_BROWSER_STOP_PRESERVE',code:/^[A-Z_]+$/.test(e.message)?e.message:'BROWSER_UNCONFIRMED',error_type:e.name,diagnostic_message:typeof e.message==='string'&&!e.message.includes('http')?e.message.slice(0,180):'NO_RESPONSE_CONTENT',production_changed:false}));process.exitCode=1});
