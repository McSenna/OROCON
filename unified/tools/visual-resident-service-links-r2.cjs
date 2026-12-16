'use strict';
const fs=require('node:fs'),path=require('node:path'),{spawn}=require('node:child_process'),WebSocket=require('../mobile/node_modules/ws');
const B=path.resolve(__dirname,'..'),O=path.join(B,'docs/verification/resident-service-history-links-20261211/compiled-browser-r2');
const file=process.argv[2],auth=JSON.parse(fs.readFileSync(file));if(auth.fictional_only!==true||auth.fixtures.length!==2)throw Error('FIXED_FICTIONAL_SCOPE_REQUIRED');
const wait=ms=>new Promise(r=>setTimeout(r,ms)),need=(v,c)=>{if(!v)throw Error(c)};
async function main(){
 need(!fs.existsSync(O),'PRESERVE_EXISTING_BROWSER_ACCEPTANCE');fs.mkdirSync(O);let browser,ws,next=0;const pending=new Map(),errors=[],blocked=[];let getCount=0;
 const profile=path.join(path.dirname(file),'browser-profile');
 try{
  browser=spawn('C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless=new','--no-first-run','--disable-gpu','--disable-software-rasterizer','--disable-gpu-compositing','--renderer-process-limit=1','--js-flags=--max-old-space-size=128','--disable-background-networking','--disable-extensions','--disable-sync','--disable-component-update','--remote-debugging-address=127.0.0.1','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{windowsHide:true,stdio:['ignore','ignore',fs.openSync(path.join(path.dirname(file),'STARTUP.PRIVATE.log'),'wx')]});
  const portfile=path.join(profile,'DevToolsActivePort');let port;
  for(let n=0;n<120;n++){try{port=Number(fs.readFileSync(portfile,'utf8').split('\n')[0]);if(port>0&&port<65536)break;}catch{}await wait(150);}need(port>0&&port<65536,'OWNED_BROWSER_START_REQUIRED');
  const targets=await(await fetch('http://127.0.0.1:'+port+'/json',{signal:AbortSignal.timeout(3000)})).json();const target=targets.find(t=>t.type==='page');need(target,'OWNED_PAGE_REQUIRED');
  ws=new WebSocket(target.webSocketDebuggerUrl);await new Promise((ok,bad)=>{ws.onopen=ok;ws.onerror=bad});
  function call(method,params={}){return new Promise((resolve,reject)=>{const id=++next,timer=setTimeout(()=>{pending.delete(id);reject(Error('BROWSER_PROTOCOL_TIMEOUT'))},20000);pending.set(id,{resolve,reject,timer});ws.send(JSON.stringify({id,method,params}));});}
  ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.id){const p=pending.get(m.id);if(p){clearTimeout(p.timer);pending.delete(m.id);m.error?p.reject(Error('BROWSER_PROTOCOL_ERROR')):p.resolve(m.result);}}else if(m.method==='Runtime.exceptionThrown')errors.push('RENDER_EXCEPTION');else if(m.method==='Fetch.requestPaused'){
   const q=m.params,u=new URL(q.request.url);const allowed=u.protocol==='http:'&&u.hostname==='127.0.0.1'&&['33939','33940'].includes(u.port)&&['GET','OPTIONS'].includes(q.request.method)&&!/(?:evidence|\/image|assistant)/i.test(u.pathname);
   if(allowed){getCount++;void call('Fetch.continueRequest',{requestId:q.requestId}).catch(()=>{});}else{blocked.push({method:q.request.method,local:u.hostname==='127.0.0.1'});void call('Fetch.failRequest',{requestId:q.requestId,errorReason:'BlockedByClient'}).catch(()=>{});}
  }};
  await call('Page.enable');await call('Runtime.enable');await call('Fetch.enable',{patterns:[{urlPattern:'http://*'},{urlPattern:'https://*'}]});await call('Storage.setCookies',{cookies:auth.cookies});
  const evaluate=async expression=>{const r=await call('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true,userGesture:true});need(!r.exceptionDetails,'DOM_EVALUATION_REQUIRED');return r.result.value;};
  const until=async(expression,code)=>{for(let n=0;n<100;n++){if(await evaluate(expression))return;await wait(120);}throw Error(code);};
  const click=async(name,scope='document')=>{const ok=await evaluate(`(()=>{const root=${scope};const b=[...root.querySelectorAll('button')].find(e=>e.textContent.trim()===${JSON.stringify(name)}&&!e.disabled);if(!b)return false;b.click();return true})()`);need(ok,'ENABLED_CONTROL_REQUIRED');};
  const scope=`document.querySelector('[aria-label="Resident service usage"]')`;
  async function openFixture(fixture){
   await call('Page.navigate',{url:'http://127.0.0.1:33940/residents'});
   await until(`!!document.querySelector('input[aria-label="Search residents"]')`,'RESIDENT_LIST_REQUIRED');
   await evaluate(`(()=>{const e=document.querySelector('input[aria-label="Search residents"]');Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set.call(e,${JSON.stringify(fixture.display_name)});e.dispatchEvent(new Event('input',{bubbles:true}))})()`);
   await until(`(()=>{const b=[...document.querySelectorAll('button')].find(e=>e.getAttribute('aria-label')===${JSON.stringify('View resident '+fixture.display_name)});if(!b)return false;b.click();return true})()`,'FIXED_FICTIONAL_RESIDENT_REQUIRED');
   await until(`!!${scope}`,'RESIDENT_HISTORY_SECTION_REQUIRED');await click('Load service history',scope);
   await until(`!!${scope}?.querySelector('tbody tr')`,'ACTUAL_HISTORY_ROWS_REQUIRED');
  }
  const results=[];
  for(const fixture of auth.fixtures){
   for(const kind of ['appointments','complaints','documents']){
    const tx=fixture.transactions.find(t=>t.service===kind);if(!tx)continue;
    await call('Emulation.setDeviceMetricsOverride',{width:1440,height:1100,deviceScaleFactor:1,mobile:false});
    await openFixture(fixture);
    await click('View '+tx.reference,scope);
    const route={appointments:'/appointments',complaints:'/complaints',documents:'/documents'}[kind]+'?transaction='+tx.transaction_id;
    const valid=await evaluate(`(()=>{const a=[...document.querySelectorAll('[role="dialog"] a')].find(a=>a.getAttribute('href')===${JSON.stringify(route)});if(!a)return false;a.click();return true})()`);
    need(valid,'EXACT_SAVED_TRANSACTION_LINK_REQUIRED');
    const detail=kind==='documents'
     ?`[...document.querySelectorAll('h3')].some(h=>h.textContent==='Request Details'&&h.parentElement.textContent.includes(${JSON.stringify('Request #'+tx.transaction_id)}))`
     :kind==='appointments'
      ?`[...document.querySelectorAll('[role="dialog"]')].some(d=>d.textContent.includes('Appointment details')&&d.textContent.includes(${JSON.stringify('Appointment #'+tx.transaction_id)}))`
      :`[...document.querySelectorAll('[role="dialog"]')].some(d=>d.textContent.includes(${JSON.stringify('Complaint '+tx.reference)}))`;
    await until(detail,'EXACT_FULL_SERVICE_DETAILS_REQUIRED');
    need(await evaluate(`location.pathname+location.search===${JSON.stringify(route)}`),'LINK_ROUTE_MATCH_REQUIRED');
    for(const width of [1440,390]){
     await call('Emulation.setDeviceMetricsOverride',{width,height:1100,deviceScaleFactor:1,mobile:width<600});await wait(150);
     need(await evaluate('document.documentElement.scrollWidth<=innerWidth'),'FULL_DETAILS_PAGE_FITS_REQUIRED');
     const shot=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});
     fs.writeFileSync(path.join(O,`fixture-${fixture.resident_id}-${kind}-${width}.png`),Buffer.from(shot.data,'base64'));
    }
    results.push({resident_id:fixture.resident_id,service:kind,transaction_id:tx.transaction_id,exact_link_clicked:true,full_saved_record_opened:true,responsive_widths:[1440,390]});
   }
  }
  need(errors.length===0&&!blocked.some(r=>r.local&&!['GET','OPTIONS'].includes(r.method)),'NO_RENDER_EXCEPTION_OR_UNEXPECTED_WRITE_REQUIRED');
  const result={status:'ACTUAL_COMPILED_RESIDENT_EXACT_LINKS_MARIADB_PASS',results,render_exceptions:errors.length,normal_authorized_gets:getCount,browser_write_requests:0,external_requests_blocked:true,fixture_only:true,production_changed:false};
  fs.writeFileSync(path.join(O,'RESULT.json'),JSON.stringify(result,null,2)+'\n');console.log(JSON.stringify(result));void call('Browser.close').catch(()=>{});await wait(250);
 }finally{for(const p of pending.values())clearTimeout(p.timer);if(ws)ws.close();if(browser&&browser.exitCode===null)browser.kill();}
}
main().catch(e=>{console.log(JSON.stringify({status:'RESIDENT_HISTORY_BROWSER_STOP_PRESERVE',code:/^[A-Z_]+$/.test(e.message)?e.message:'UNCONFIRMED',production_changed:false}));process.exitCode=1});
